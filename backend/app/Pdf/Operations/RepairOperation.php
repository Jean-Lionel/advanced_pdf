<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;

class RepairOperation implements PdfOperation
{
    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $output = $context->path('repaired.pdf');
        $this->qpdf->repair($document->absolutePath(), $output);

        return new OperationResult(
            [new OutputFile($output, $context->name('repaired', ['name' => TaskContext::baseName($document)]))],
            ['repaired' => true],
        );
    }
}
