<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\ProcessingException;
use App\Support\SimplePdfWriter;

/**
 * Rebuilds a document from an ordered list of pages: reordered, duplicated, rotated,
 * blank pages inserted, or pages imported from other documents.
 *
 * Option "pages": list of {document_id?, page?, blank?, rotate?}.
 */
class OrganizeOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $primary = $context->primary();
        $primaryPath = $primary->absolutePath();
        $pages = $context->option('pages', []);
        if ($pages === []) {
            throw new ProcessingException('invalid_pages');
        }

        $selections = [];
        $rotations = [];
        $blank = null;

        foreach ($pages as $index => $item) {
            if (! empty($item['blank'])) {
                $blank ??= $this->blankPage($context, $primary);
                $selections[] = [$blank, '1'];
            } else {
                $document = $context->document($item['document_id'] ?? $primary->id);
                $page = (int) $item['page'];
                if ($page < 1 || $page > $this->pageCount($this->qpdf, $document)) {
                    throw new ProcessingException('invalid_pages');
                }
                $selections[] = [$document->absolutePath(), (string) $page];
            }

            $angle = (int) ($item['rotate'] ?? 0);
            if ($angle % 360 !== 0) {
                $rotations[$index + 1] = $angle;
            }
        }

        $context->progress(50);
        $output = $context->path('organized.pdf');
        $this->qpdf->assemble($this->mergeRuns($selections), $output, $rotations, $primaryPath);

        return new OperationResult(
            [new OutputFile($output, $this->outputName($context, 'organized', ['name' => TaskContext::baseName($primary)]))],
            ['pages' => count($pages)],
        );
    }

    /** One blank page with the size of the document's first page (A4 if unknown). */
    private function blankPage(TaskContext $context, $document): string
    {
        $size = (string) data_get($document->metadata, 'pdf.page_size', '');
        [$w, $h] = preg_match('/([\d.]+)\s*x\s*([\d.]+)/', $size, $m) ? [(float) $m[1], (float) $m[2]] : [595.28, 841.89];

        $path = $context->path('blank.pdf');
        (new SimplePdfWriter($w, $h))->addPage()->save($path);

        return $path;
    }

    /**
     * Joins consecutive selections of the same file into one argument pair ("a.pdf 1,2,3" instead of three).
     *
     * @param  list<array{0: string, 1: string}>  $selections
     * @return list<array{0: string, 1: string}>
     */
    private function mergeRuns(array $selections): array
    {
        $merged = [];
        foreach ($selections as [$file, $range]) {
            $last = array_key_last($merged);
            if ($last !== null && $merged[$last][0] === $file) {
                $merged[$last][1] .= ','.$range;
            } else {
                $merged[] = [$file, $range];
            }
        }

        return $merged;
    }
}
