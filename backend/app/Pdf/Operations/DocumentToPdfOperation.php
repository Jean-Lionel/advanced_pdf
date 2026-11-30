<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\LibreOfficeEngine;

class DocumentToPdfOperation implements PdfOperation
{
    public function __construct(private readonly LibreOfficeEngine $office) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $path = $this->office->convert($document->absolutePath(), $context->workDir, 'pdf', $context->workDir);

        return new OperationResult([new OutputFile($path, $context->name('converted', ['name' => TaskContext::baseName($document)]))]);
    }
}
