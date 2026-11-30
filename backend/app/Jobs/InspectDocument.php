<?php

namespace App\Jobs;

use App\Enums\DocumentKind;
use App\Enums\ProcessingStatus;
use App\Models\Document;
use App\Pdf\Engines\PopplerEngine;
use App\Pdf\Exceptions\EngineUnavailableException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads page count and metadata, and renders a thumbnail of the first page.
 */
class InspectDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly string $documentId) {}

    public function handle(PopplerEngine $poppler): void
    {
        $document = Document::withTrashed()->find($this->documentId);
        if ($document === null) {
            return;
        }

        try {
            match ($document->kind) {
                DocumentKind::Pdf => $this->inspectPdf($document, $poppler),
                DocumentKind::Image => $this->inspectImage($document),
                default => null,
            };
            $document->status = ProcessingStatus::Uploaded;
        } catch (EngineUnavailableException $e) {
            // The file is fine; we just cannot inspect it on this server.
            Log::warning('Document inspection skipped: '.$e->getMessage(), ['document' => $document->id]);
            $document->status = ProcessingStatus::Uploaded;
        } catch (Throwable $e) {
            Log::error('Document inspection failed', ['document' => $document->id, 'error' => $e->getMessage()]);
            $document->status = ProcessingStatus::Failed;
            $document->metadata = [...($document->metadata ?? []), 'inspection_error' => 'unreadable'];
        }

        $document->save();
    }

    private function inspectPdf(Document $document, PopplerEngine $poppler): void
    {
        $source = $document->absolutePath();
        $info = $poppler->info($source);

        $document->page_count = $info['pages'];
        $document->metadata = [...($document->metadata ?? []), 'pdf' => $info];

        if ($info['encrypted'] && $info['pages'] === null) {
            return; // password protected: nothing to render
        }

        $thumbnail = $this->thumbnailPath($document);
        $document->disk()->makeDirectory(dirname($thumbnail));
        $poppler->renderPage($source, $document->disk()->path($thumbnail), 1, (int) config('pdf.thumbnail_width'));
        $document->thumbnail_path = $thumbnail;
    }

    private function inspectImage(Document $document): void
    {
        $source = $document->absolutePath();
        [$width, $height] = getimagesize($source) ?: [0, 0];

        $document->page_count = 1;
        $document->metadata = [...($document->metadata ?? []), 'image' => ['width' => $width, 'height' => $height]];

        $image = @imagecreatefromstring((string) file_get_contents($source));
        if ($image === false || $width === 0) {
            return;
        }

        $targetWidth = min((int) config('pdf.thumbnail_width'), $width);
        $scaled = imagescale($image, $targetWidth);
        $thumbnail = $this->thumbnailPath($document);
        $document->disk()->makeDirectory(dirname($thumbnail));
        imagepng($scaled, $document->disk()->path($thumbnail));
        imagedestroy($image);
        imagedestroy($scaled);

        $document->thumbnail_path = $thumbnail;
    }

    private function thumbnailPath(Document $document): string
    {
        return sprintf('thumbnails/%d/%s.png', $document->user_id, $document->id);
    }
}
