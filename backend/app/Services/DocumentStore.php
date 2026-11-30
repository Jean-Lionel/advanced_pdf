<?php

namespace App\Services;

use App\Enums\DocumentKind;
use App\Enums\ProcessingStatus;
use App\Jobs\InspectDocument;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Saves files produced by processing as documents of a user (private disk, same layout as uploads).
 */
class DocumentStore
{
    public static function directoryFor(User $user): string
    {
        return sprintf('documents/%d/%s', $user->id, now()->format('Y/m'));
    }

    /**
     * @param  string  $sourcePath  Local file to import (it is copied, not moved)
     */
    public function storeFromPath(User $user, string $sourcePath, string $name, ?string $folderId, ?string $taskId): Document
    {
        $disk = (string) config('pdf.disk');
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'pdf';
        $id = (string) Str::ulid();
        $storedFilename = "{$id}.{$extension}";
        $path = self::directoryFor($user).'/'.$storedFilename;

        $stream = fopen($sourcePath, 'rb');
        Storage::disk($disk)->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        $document = new Document([
            'folder_id' => $folderId,
            'source_task_id' => $taskId,
            'name' => $name,
            'original_filename' => $name,
            'stored_filename' => $storedFilename,
            'storage_disk' => $disk,
            'storage_path' => $path,
            'mime_type' => $extension === 'pdf' ? 'application/pdf' : (mime_content_type($sourcePath) ?: 'application/octet-stream'),
            'extension' => $extension,
            'kind' => DocumentKind::fromExtension($extension),
            'size_bytes' => (int) filesize($sourcePath),
            'checksum_sha256' => hash_file('sha256', $sourcePath),
            'status' => ProcessingStatus::Processing,
        ]);
        $document->id = $id;
        $document->user()->associate($user);
        $document->save();

        // Results are inspected right away so they show page counts and thumbnails immediately.
        InspectDocument::dispatchSync($document->id);

        return $document->refresh();
    }

    /**
     * Replaces a document's file with a new one. The previous file is kept as a version
     * (restorable from the document's history); the document keeps its id, name, folder and tags.
     */
    public function replaceContent(Document $document, string $sourcePath, ?string $taskId): Document
    {
        $disk = $document->disk();
        $id = (string) Str::ulid();
        $storedFilename = "{$id}.{$document->extension}";
        $path = self::directoryFor($document->user).'/'.$storedFilename;

        $stream = fopen($sourcePath, 'rb');
        $disk->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        DB::transaction(function () use ($document, $sourcePath, $taskId, $path, $storedFilename) {
            $document->versions()->create([
                'version' => ((int) $document->versions()->max('version')) + 1,
                'storage_path' => $document->storage_path,
                'size_bytes' => $document->size_bytes,
                'checksum_sha256' => $document->checksum_sha256,
                'created_by_task_id' => $taskId,
            ]);

            $document->forceFill([
                'storage_path' => $path,
                'stored_filename' => $storedFilename,
                'size_bytes' => (int) filesize($sourcePath),
                'checksum_sha256' => hash_file('sha256', $sourcePath),
                'status' => ProcessingStatus::Processing,
                'source_task_id' => $taskId,
            ])->save();
        });

        InspectDocument::dispatchSync($document->id);

        return $document->refresh();
    }

    /** Creates a sub-folder with a unique name ("Name", "Name (2)"…). */
    public function createFolder(User $user, string $name, ?string $parentId): DocumentFolder
    {
        $base = mb_substr($name, 0, 110);
        $candidate = $base;
        for ($i = 2; $user->folders()->where('parent_id', $parentId)->where('name', $candidate)->exists(); $i++) {
            $candidate = "{$base} ({$i})";
        }

        $folder = new DocumentFolder(['name' => $candidate, 'parent_id' => $parentId]);
        $folder->user()->associate($user);
        $folder->save();

        return $folder;
    }
}
