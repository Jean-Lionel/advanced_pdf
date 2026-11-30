<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\ProcessingException;
use Illuminate\Support\Facades\Storage;

/**
 * Applies the editor's work. The browser exports every added object (text, images, shapes,
 * highlights, white-out…) as a vector "overlay" PDF with one page per document page; it is stamped
 * on the original so existing content, links, forms and bookmarks are preserved.
 *
 * Options: overlay_path (private disk), mode (copy|replace), output_name.
 */
class EditOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $disk = Storage::disk((string) config('pdf.disk'));
        $overlayPath = (string) $context->option('overlay_path');

        if ($overlayPath === '' || ! $disk->exists($overlayPath)) {
            throw new ProcessingException('document_missing');
        }

        $overlay = $disk->path($overlayPath);
        if ($this->qpdf->pageCount($overlay) !== $this->pageCount($this->qpdf, $document)) {
            throw new ProcessingException('invalid_options');
        }
        $context->progress(40);

        $output = $context->path('edited.pdf');
        $this->qpdf->overlay($document->absolutePath(), $overlay, $output);

        $replace = $context->option('mode') === 'replace';

        return new OperationResult(
            [new OutputFile($output, $replace ? $document->name : $this->outputName($context, 'edited', ['name' => TaskContext::baseName($document)]))],
            ['objects' => (int) $context->option('objects', 0), 'mode' => $replace ? 'replace' : 'copy'],
            replacePrimary: $replace,
        );
    }
}
