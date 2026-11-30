<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\ProcessingException;
use App\Pdf\PageRange;

/** Removes the selected pages and keeps the rest in order. */
class DeletePagesOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $count = $this->pageCount($this->qpdf, $document);
        $remove = $this->pages($context->option('pages'), $count);
        $keep = array_values(array_diff(range(1, $count), $remove));

        if ($keep === []) {
            throw new ProcessingException('cannot_delete_all');
        }

        $source = $document->absolutePath();
        $output = $context->path('pages-removed.pdf');
        $this->qpdf->assemble([[$source, PageRange::toQpdf($keep)]], $output, primary: $source);

        return new OperationResult(
            [new OutputFile($output, $this->outputName($context, 'pages_removed', ['name' => TaskContext::baseName($document)]))],
            ['removed_pages' => $count - count($keep), 'pages' => count($keep)],
        );
    }
}
