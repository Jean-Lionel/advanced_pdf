<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\PopplerEngine;

class PdfToTextOperation implements PdfOperation
{
    public function __construct(private readonly PopplerEngine $poppler) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $output = $context->path('extracted.txt');
        $this->poppler->extractText($document->absolutePath(), $output);

        return new OperationResult([new OutputFile($output, $context->name('converted', ['name' => TaskContext::baseName($document)], 'txt'))]);
    }
}
