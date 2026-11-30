<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\PopplerEngine;
use App\Pdf\Engines\QpdfEngine;

class PdfToImagesOperation implements PdfOperation
{
    public function __construct(private readonly PopplerEngine $poppler, private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $format = $context->task->tool === 'pdf-to-jpg' ? 'jpg' : 'png';
        $files = $this->poppler->renderPages($document->absolutePath(), $context->path('page'), $format, (int) $context->option('dpi', 150));
        if ($files === []) {
            throw new \RuntimeException('Poppler produced no page images.');
        }
        $total = count($files);
        $outputs = [];
        foreach ($files as $index => $file) {
            $outputs[] = new OutputFile($file, $context->name('image_page', [
                'name' => TaskContext::baseName($document), 'page' => $index + 1,
            ], $format));
        }
        $context->progress(85);

        return new OperationResult($outputs, ['pages' => $total, 'format' => $format]);
    }
}
