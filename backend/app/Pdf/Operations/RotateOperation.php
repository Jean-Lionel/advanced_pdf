<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\PageRange;

/** Rotates all or some pages by 90, 180 or 270 degrees clockwise. */
class RotateOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $pages = $this->pages($context->option('pages'), $this->pageCount($this->qpdf, $document));
        sort($pages);
        $pages = array_values(array_unique($pages));

        $output = $context->path('rotated.pdf');
        $this->qpdf->rotate($document->absolutePath(), $output, (int) $context->option('angle'), PageRange::toQpdf($pages));

        return new OperationResult(
            [new OutputFile($output, $this->outputName($context, 'rotated', ['name' => TaskContext::baseName($document)]))],
            ['rotated_pages' => count($pages)],
        );
    }
}
