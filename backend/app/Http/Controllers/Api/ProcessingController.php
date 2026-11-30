<?php

namespace App\Http\Controllers\Api;

use App\Actions\Processing\StartProcessingTask;
use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProcessingTaskResource;
use App\Models\Document;
use App\Models\PdfProcessingTask;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class ProcessingController extends Controller
{
    /** Processing history, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(ProcessingStatus::class)],
            'tool' => ['nullable', 'string', 'max:60'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tasks = $request->user()->processingTasks()
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['tool'] ?? null, fn ($q, $tool) => $q->where('tool', $tool))
            ->latest()
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20))
            ->withQueryString();

        return ProcessingTaskResource::collection($tasks);
    }

    public function show(Request $request, string $task): ProcessingTaskResource
    {
        return new ProcessingTaskResource($this->find($request, $task));
    }

    public function cancel(Request $request, string $task): ProcessingTaskResource
    {
        $model = $this->find($request, $task);

        if (! in_array($model->status, [ProcessingStatus::Pending, ProcessingStatus::Processing], true)) {
            throw ValidationException::withMessages(['task' => __('processing.errors.not_cancellable')])->status(409);
        }

        // A running job notices the cancellation at its next checkpoint and discards its work.
        $wasPending = $model->status === ProcessingStatus::Pending;
        $model->forceFill([
            'status' => ProcessingStatus::Cancelled,
            'error_code' => 'cancelled',
            'error_message' => __('processing.errors.cancelled'),
            'finished_at' => now(),
        ])->save();
        if ($wasPending) {
            $options = $model->options ?? [];
            unset($options['password_ciphertext']);
            if ($overlay = data_get($options, 'overlay_path')) {
                Storage::disk((string) config('pdf.disk'))->delete($overlay);
                unset($options['overlay_path']);
            }
            $model->forceFill(['options' => $options ?: null])->save();
        }

        return new ProcessingTaskResource($model);
    }

    /** Runs the same tool again with the same options and inputs. */
    public function retry(Request $request, string $task, StartProcessingTask $start): JsonResponse
    {
        $model = $this->find($request, $task);
        // Editor and form saves upload a one-off file that is deleted after use: they cannot be replayed.
        if (in_array($model->tool, ['edit-pdf', 'fill-forms', 'add-watermark', 'protect-pdf', 'unlock-pdf'], true)) {
            throw ValidationException::withMessages(['task' => __('processing.errors.not_retryable')]);
        }
        $available = Document::where('user_id', $request->user()->id)->whereIn('id', $model->input_document_ids ?? [])->count();

        if ($available !== count($model->input_document_ids ?? [])) {
            throw ValidationException::withMessages(['task' => __('processing.errors.document_missing')]);
        }

        $retry = $start->handle($request->user(), $model->tool, $model->options ?? [], $model->input_document_ids);

        return (new ProcessingTaskResource($retry))->response()->setStatusCode(202);
    }

    /** One output: the file itself. Several outputs: a ZIP archive. */
    public function download(Request $request, string $task, ActivityLogger $activity): BinaryFileResponse
    {
        $model = $this->find($request, $task);
        $outputs = Document::where('user_id', $request->user()->id)
            ->whereIn('id', $model->output_document_ids ?? [])
            ->get()
            ->sortBy(fn (Document $d) => array_search($d->id, $model->output_document_ids, true))
            ->values();

        abort_if($outputs->isEmpty(), 404, __('processing.errors.no_output'));
        $activity->log($request->user(), 'processing.downloaded', $model, ['files' => $outputs->count()]);

        if ($outputs->count() === 1) {
            $document = $outputs->first();

            return response()->download($document->absolutePath(), $document->downloadName(), [
                'Content-Type' => $document->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'apdf-zip-');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        $used = [];
        foreach ($outputs as $document) {
            $name = $document->downloadName();
            for ($i = 2; isset($used[mb_strtolower($name)]); $i++) {
                $name = preg_replace('/(\.\w+)$/', " ({$i})$1", $document->downloadName());
            }
            $used[mb_strtolower($name)] = true;
            $zip->addFile($document->absolutePath(), $name);
        }
        $zip->close();

        $source = Document::withTrashed()->find($model->input_document_ids[0] ?? null);
        $label = Str::slug(($source ? pathinfo($source->name, PATHINFO_FILENAME) : 'advanced-pdf').' '.$model->tool) ?: 'advanced-pdf';

        return response()->download($zipPath, "{$label}.zip", ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private function find(Request $request, string $id): PdfProcessingTask
    {
        return PdfProcessingTask::where('user_id', $request->user()->id)->findOrFail($id);
    }
}
