<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\GhostscriptEngine;

class GrayscaleOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly GhostscriptEngine $ghostscript) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $output = $context->path('grayscale.pdf');
        $this->ghostscript->compress($document->absolutePath(), $output, [
            'level' => 'low',
            'grayscale' => true,
        ]);

        return new OperationResult([
            new OutputFile($output, $this->outputName($context, 'grayscale', ['name' => TaskContext::baseName($document)])),
        ]);
    }
}
