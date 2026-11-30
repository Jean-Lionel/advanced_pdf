<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\PageRange;

/** Creates a new PDF from the selected pages, in the given order. */
class ExtractPagesOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $pages = $this->pages($context->option('pages'), $this->pageCount($this->qpdf, $document));

        $source = $document->absolutePath();
        $output = $context->path('extracted.pdf');
        $this->qpdf->assemble([[$source, PageRange::toQpdf($pages)]], $output, primary: $source);

        $label = PageRange::toQpdf($pages);

        return new OperationResult(
            [new OutputFile($output, $this->outputName($context, 'extracted', ['name' => TaskContext::baseName($document), 'pages' => mb_strimwidth($label, 0, 40, '…')]))],
            ['pages' => count($pages)],
        );
    }
}
