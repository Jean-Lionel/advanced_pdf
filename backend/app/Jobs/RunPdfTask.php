<?php

namespace App\Jobs;

use App\Enums\ProcessingStatus;
use App\Models\Document;
use App\Models\PdfProcessingTask;
use App\Models\UsageStatistic;
use App\Pdf\Exceptions\EngineUnavailableException;
use App\Pdf\Exceptions\ProcessingException;
use App\Pdf\Operations\OperationRegistry;
use App\Pdf\Operations\OperationResult;
use App\Pdf\Operations\TaskContext;
use App\Services\ActivityLogger;
use App\Services\DocumentStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Runs one PDF tool for a task: prepares an isolated work directory, calls the operation,
 * saves the produced files as documents and records the outcome. Never leaves temp files behind.
 */
class RunPdfTask implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly string $taskId) {}

    public function handle(DocumentStore $store, ActivityLogger $activity): void
    {
        $task = PdfProcessingTask::with('user')->find($this->taskId);
        if ($task === null || $task->status !== ProcessingStatus::Pending) {
            return; // deleted or cancelled before it started
        }

        $task->forceFill(['status' => ProcessingStatus::Processing, 'started_at' => now(), 'progress' => 5])->save();
        $workDir = storage_path('app/processing/'.$task->id);
        File::ensureDirectoryExists($workDir, 0700);

        try {
            $documents = Document::query()
                ->where('user_id', $task->user_id)
                ->whereIn('id', $task->input_document_ids ?? [])
                ->get()
                ->keyBy('id')
                ->all();

            $context = new TaskContext($task, $documents, $workDir);
            $result = OperationRegistry::resolve($task->tool)->handle($context);
            $context->progress(92);

            $outputs = $this->saveOutputs($task, $result, $documents, $store);

            $task->forceFill([
                'status' => ProcessingStatus::Completed,
                'progress' => 100,
                'output_document_ids' => array_map(fn (Document $d) => $d->id, $outputs),
                'result' => $result->data ?: null,
                'finished_at' => now(),
            ])->save();

            $this->recordUsage($task, $documents, $outputs);
            $activity->log($task->user, 'processing.completed', $task, ['tool' => $task->tool, 'outputs' => count($outputs)]);
        } catch (ProcessingException $e) {
            $this->fail($task, $e->errorCode, $e->errorCode === 'cancelled' ? ProcessingStatus::Cancelled : ProcessingStatus::Failed);
        } catch (EngineUnavailableException $e) {
            $task->logs()->create(['level' => 'error', 'message' => $e->getMessage()]);
            $this->fail($task, 'tool_unavailable');
        } catch (Throwable $e) {
            // Technical details stay server-side; the user gets a generic, translated message.
            $task->logs()->create(['level' => 'error', 'message' => mb_substr($e->getMessage(), 0, 4000), 'context' => ['exception' => $e::class]]);
            Log::error('PDF task failed', ['task' => $task->id, 'tool' => $task->tool, 'error' => $e->getMessage()]);
            $this->fail($task, 'processing_failed');
        } finally {
            File::deleteDirectory($workDir);
            // Files uploaded only for this task (e.g. the editor's overlay) are not kept.
            foreach (['overlay_path', 'upload_path'] as $key) {
                if ($upload = data_get($task->options, $key)) {
                    Storage::disk((string) config('pdf.disk'))->delete($upload);
                }
            }
            $this->forgetPassword($task);
        }
    }

    /** Called by the queue when the job times out or crashes outside handle(). */
    public function failed(?Throwable $exception): void
    {
        $task = PdfProcessingTask::find($this->taskId);
        if ($task && in_array($task->status, [ProcessingStatus::Pending, ProcessingStatus::Processing], true)) {
            $this->fail($task, 'timeout');
        }
        if ($task) {
            $this->forgetPassword($task);
        }
        File::deleteDirectory(storage_path('app/processing/'.$this->taskId));
    }

    private function forgetPassword(PdfProcessingTask $task): void
    {
        $options = $task->options ?? [];
        if (array_key_exists('password_ciphertext', $options)) {
            unset($options['password_ciphertext']);
            $task->forceFill(['options' => $options ?: null])->save();
        }
    }

    /**
     * @param  array<string, Document>  $inputs
     * @return list<Document>
     */
    private function saveOutputs(PdfProcessingTask $task, OperationResult $result, array $inputs, DocumentStore $store): array
    {
        if ($result->files === []) {
            return [];
        }

        $user = $task->user;
        $incoming = array_sum(array_map(fn ($f) => (int) filesize($f->path), $result->files));
        if ($user->storageUsedBytes() + $incoming > $user->storageQuotaBytes()) {
            throw new ProcessingException('quota_exceeded');
        }

        // Outputs go next to the first input document.
        $firstInput = $inputs[$task->input_document_ids[0] ?? ''] ?? null;
        $folderId = $firstInput?->folder_id;

        if ($result->replacePrimary && $firstInput !== null) {
            $this->ensureStillWanted($task);

            return [$store->replaceContent($firstInput, $result->files[0]->path, $task->id)];
        }

        return DB::transaction(function () use ($task, $result, $store, $user, $folderId) {
            if ($result->folderName !== null) {
                $folderId = $store->createFolder($user, $result->folderName, $folderId)->id;
            }

            $this->ensureStillWanted($task);

            return array_map(
                fn ($file) => $store->storeFromPath($user, $file->path, $file->name, $folderId, $task->id),
                $result->files,
            );
        });
    }

    /** Last chance to honour a cancel request before anything is saved. */
    private function ensureStillWanted(PdfProcessingTask $task): void
    {
        if ($task->newQuery()->whereKey($task->id)->value('status') === ProcessingStatus::Cancelled->value) {
            throw new ProcessingException('cancelled');
        }
    }

    private function fail(PdfProcessingTask $task, string $code, ProcessingStatus $status = ProcessingStatus::Failed): void
    {
        $task->forceFill([
            'status' => $status,
            'error_code' => $code,
            'error_message' => __("processing.errors.{$code}", [], $task->locale ?: 'fr'),
            'finished_at' => now(),
        ])->save();
    }

    /**
     * @param  array<string, Document>  $inputs
     * @param  list<Document>  $outputs
     */
    private function recordUsage(PdfProcessingTask $task, array $inputs, array $outputs): void
    {
        $stat = UsageStatistic::firstOrCreate(['user_id' => $task->user_id, 'date' => today()->toDateString(), 'tool' => $task->tool]);
        $stat->increment('tasks_count', 1, [
            'input_bytes' => $stat->input_bytes + array_sum(array_map(fn (Document $d) => $d->size_bytes, $inputs)),
            'output_bytes' => $stat->output_bytes + array_sum(array_map(fn (Document $d) => $d->size_bytes, $outputs)),
        ]);
    }
}
