<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\ProcessingException;
use Illuminate\Support\Facades\Storage;

/**
 * Saves a PDF rebuilt in the browser (forms filled or created, links added, form flattened).
 * The file is rewritten by qpdf, which validates and normalises its structure before it is kept.
 *
 * Options: upload_path (private disk), mode (copy|replace), output_name.
 */
class ClientPdfOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $disk = Storage::disk((string) config('pdf.disk'));
        $upload = (string) $context->option('upload_path');

        if ($upload === '' || ! $disk->exists($upload)) {
            throw new ProcessingException('document_missing');
        }

        $output = $context->path('normalized.pdf');
        $this->qpdf->normalize($disk->path($upload), $output);
        $context->progress(60);

        if ($this->qpdf->pageCount($output) !== $this->pageCount($this->qpdf, $document)) {
            throw new ProcessingException('invalid_options');
        }

        $replace = $context->option('mode') === 'replace';

        return new OperationResult(
            [new OutputFile($output, $replace ? $document->name : $this->outputName($context, 'form_saved', ['name' => TaskContext::baseName($document)]))],
            [
                'mode' => $replace ? 'replace' : 'copy',
                'fields' => (int) $context->option('fields', 0),
                'links' => (int) $context->option('links', 0),
                'flattened' => (bool) $context->option('flattened', false),
            ],
            replacePrimary: $replace,
        );
    }
}
