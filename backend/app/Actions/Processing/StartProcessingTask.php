<?php

namespace App\Actions\Processing;

use App\Enums\ProcessingStatus;
use App\Enums\ToolStatus;
use App\Jobs\RunPdfTask;
use App\Models\PdfProcessingTask;
use App\Models\User;
use App\Pdf\ToolRegistry;
use App\Services\ActivityLogger;
use Illuminate\Validation\ValidationException;

/**
 * Checks that a tool may run for this user, records the task and queues it.
 */
class StartProcessingTask
{
    public function __construct(private readonly ToolRegistry $tools, private readonly ActivityLogger $activity) {}

    /**
     * @param  array<string, mixed>  $options  Validated tool options
     * @param  list<string>  $documentIds  Input documents, first one is the primary input
     */
    public function handle(User $user, string $tool, array $options, array $documentIds, ?string $workflowId = null): PdfProcessingTask
    {
        if (! $this->tools->exists($tool) || $this->tools->status($tool) !== ToolStatus::Available) {
            throw ValidationException::withMessages(['tool' => __('processing.errors.tool_unavailable')]);
        }

        if ($user->isGuest() && $this->tools->accountOnly($tool)) {
            throw ValidationException::withMessages(['tool' => __('auth.account_required')]);
        }

        $limit = $user->activeSubscription?->daily_task_limit ?? $user->plan()->limits()['daily_task_limit'];
        if ($limit !== null && $user->processingTasks()->where('created_at', '>=', today())->count() >= $limit) {
            throw ValidationException::withMessages(['tool' => __('processing.errors.daily_limit')])->status(429);
        }

        $task = new PdfProcessingTask;
        $task->forceFill([
            'user_id' => $user->id,
            'workflow_id' => $workflowId,
            'tool' => $tool,
            'status' => ProcessingStatus::Pending,
            'progress' => 0,
            'options' => $options,
            'input_document_ids' => array_values(array_unique($documentIds)),
            'locale' => app()->getLocale(),
        ])->save();

        $this->activity->log($user, 'processing.started', $task, ['tool' => $tool]);

        RunPdfTask::dispatch($task->id);

        return $task->refresh();
    }
}
