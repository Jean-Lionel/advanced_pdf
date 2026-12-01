<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;

class OptimizeOperation implements PdfOperation
{
    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $source = $document->absolutePath();
        $output = $context->path('optimized.pdf');
        $this->qpdf->optimize($source, $output, linearize: true);

        $original = (int) filesize($source);
        $optimized = (int) filesize($output);
        $result = [
            'original_bytes' => $original,
            'output_bytes' => $optimized,
            'reduction_percent' => $original > 0 ? round(max(0, ($original - $optimized) / $original * 100), 1) : 0,
            'already_optimized' => $optimized >= $original,
        ];

        return new OperationResult(
            [new OutputFile($output, $context->name('optimized', ['name' => TaskContext::baseName($document)]))],
            $result,
        );
    }
}
