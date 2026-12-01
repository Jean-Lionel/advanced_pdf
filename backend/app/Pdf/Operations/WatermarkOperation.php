<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\ProcessingException;
use Illuminate\Support\Facades\Storage;

class WatermarkOperation implements PdfOperation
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

        $output = $context->path('watermarked.pdf');
        $this->qpdf->overlay($document->absolutePath(), $overlay, $output);

        return new OperationResult([
            new OutputFile($output, $context->name('watermarked', ['name' => TaskContext::baseName($document)])),
        ]);
    }
}
