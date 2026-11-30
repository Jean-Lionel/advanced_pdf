<?php

namespace App\Actions\Documents;

use App\Models\Document;
use App\Models\Favorite;

/**
 * Permanently deletes a document: database row, stored file, thumbnail and versions.
 */
class PurgeDocument
{
    public function handle(Document $document): void
    {
        $disk = $document->disk();

        $paths = array_filter([
            $document->storage_path,
            $document->thumbnail_path,
            ...$document->versions()->pluck('storage_path')->all(),
        ]);

        Favorite::query()
            ->where('favoritable_type', Favorite::TYPE_DOCUMENT)
            ->where('favoritable_id', $document->id)
            ->delete();

        $document->forceDelete();

        foreach ($paths as $path) {
            $disk->delete($path);
        }
    }
}
