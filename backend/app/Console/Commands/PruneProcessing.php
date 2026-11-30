<?php

namespace App\Console\Commands;

use App\Enums\ProcessingStatus;
use App\Models\PdfProcessingTask;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Housekeeping for processing tasks:
 * - marks tasks stuck in "processing" (worker crashed) as failed,
 * - removes orphaned temporary work directories,
 * - deletes old task records (their output documents are kept).
 */
class PruneProcessing extends Command
{
    protected $signature = 'processing:prune {--days=90 : Delete task records older than this}';

    protected $description = 'Clean up stale processing tasks and temporary files';

    public function handle(): int
    {
        $stale = PdfProcessingTask::query()
            ->whereIn('status', [ProcessingStatus::Pending, ProcessingStatus::Processing])
            ->where('updated_at', '<', now()->subHour())
            ->update([
                'status' => ProcessingStatus::Failed,
                'error_code' => 'timeout',
                'error_message' => __('processing.errors.timeout'),
                'finished_at' => now(),
            ]);

        $removedDirs = 0;
        $root = storage_path('app/processing');
        foreach (File::isDirectory($root) ? File::directories($root) : [] as $dir) {
            $task = PdfProcessingTask::find(basename($dir));
            if ($task === null || ! in_array($task->status, [ProcessingStatus::Pending, ProcessingStatus::Processing], true)) {
                File::deleteDirectory($dir);
                $removedDirs++;
            }
        }

        $deleted = PdfProcessingTask::where('created_at', '<', now()->subDays((int) $this->option('days')))->delete();

        $this->info("Stale tasks failed: {$stale}. Temp directories removed: {$removedDirs}. Old tasks deleted: {$deleted}.");

        return self::SUCCESS;
    }
}
