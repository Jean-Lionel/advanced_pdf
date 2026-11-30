<?php

namespace App\Console\Commands;

use App\Actions\Documents\PurgeDocument;
use App\Models\Document;
use Illuminate\Console\Command;

/**
 * Permanently deletes documents that have been in the trash longer than the retention period.
 */
class PurgeTrash extends Command
{
    protected $signature = 'documents:purge-trash {--days= : Override the retention period}';

    protected $description = 'Permanently delete documents trashed longer than the retention period';

    public function handle(PurgeDocument $purge): int
    {
        $days = (int) ($this->option('days') ?? config('pdf.trash_retention_days'));
        $count = 0;

        Document::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->each(function (Document $document) use ($purge, &$count) {
                $purge->handle($document);
                $count++;
            });

        $this->info("Purged {$count} document(s) trashed more than {$days} day(s) ago.");

        return self::SUCCESS;
    }
}
