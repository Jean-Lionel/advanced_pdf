<?php

namespace App\Actions\Documents;

use App\Enums\DocumentKind;
use App\Enums\ProcessingStatus;
use App\Jobs\InspectDocument;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\FileInspector;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores a validated upload on the private disk and records it as a Document.
 */
class StoreUploadedDocument
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(User $user, UploadedFile $file, ?DocumentFolder $folder = null): Document
    {
        $size = (int) $file->getSize();

        if ($user->storageUsedBytes() + $size > $user->storageQuotaBytes()) {
            throw ValidationException::withMessages(['file' => __('documents.quota_exceeded')]);
        }

        $extension = FileInspector::extension($file);
        $kind = DocumentKind::fromExtension($extension);
        $disk = (string) config('pdf.disk');
        $id = (string) Str::ulid();
        $storedFilename = "{$id}.{$extension}";
        $directory = sprintf('documents/%d/%s', $user->id, now()->format('Y/m'));

        $path = $file->storeAs($directory, $storedFilename, ['disk' => $disk]);
        if ($path === false) {
            throw new \RuntimeException('Unable to store the uploaded file.');
        }

        $displayName = FileInspector::displayName($file->getClientOriginalName());

        $document = new Document([
            'folder_id' => $folder?->id,
            'name' => $displayName,
            'original_filename' => $displayName,
            'stored_filename' => $storedFilename,
            'storage_disk' => $disk,
            'storage_path' => $path,
            'mime_type' => (string) $file->getMimeType(),
            'extension' => $extension,
            'kind' => $kind,
            'size_bytes' => $size,
            'checksum_sha256' => hash_file('sha256', $file->getRealPath()),
            'status' => in_array($kind, [DocumentKind::Pdf, DocumentKind::Image], true)
                ? ProcessingStatus::Processing
                : ProcessingStatus::Uploaded,
        ]);
        $document->id = $id;
        $document->user()->associate($user);
        $document->save();

        $this->activity->log($user, 'document.uploaded', $document, ['name' => $displayName, 'size' => $size]);

        if ($document->status === ProcessingStatus::Processing) {
            InspectDocument::dispatch($document->id);
        }

        return $document;
    }
}
