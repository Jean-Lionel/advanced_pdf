<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\OcrMyPdfEngine;

class OcrOperation implements PdfOperation
{
    public function __construct(private readonly OcrMyPdfEngine $ocr) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $output = $context->path('searchable.pdf');
        $this->ocr->searchablePdf($document->absolutePath(), $output, (string) $context->option('languages', 'fra+eng'), $context->workDir);

        return new OperationResult([new OutputFile($output, $context->name('ocr', ['name' => TaskContext::baseName($document)]))], [
            'languages' => (string) $context->option('languages', 'fra+eng'),
        ]);
    }
}
