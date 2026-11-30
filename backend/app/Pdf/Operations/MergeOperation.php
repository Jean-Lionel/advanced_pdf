<?php

namespace App\Pdf\Operations;

use App\Enums\DocumentKind;
use App\Pdf\Engines\QpdfEngine;
use App\Pdf\PageRange;
use App\Support\ImagePdfWriter;
use App\Support\SimplePdfWriter;

/**
 * Combines PDFs and images, in the given order, with optional page selection and rotation per file
 * and an optional generated cover page.
 */
class MergeOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf, private readonly ImagePdfWriter $images) {}

    public function handle(TaskContext $context): OperationResult
    {
        $selections = [];
        $rotations = [];
        $outputPage = 0;

        $coverTitle = trim((string) $context->option('cover_title', ''));
        if ($coverTitle !== '') {
            $cover = $context->path('cover.pdf');
            (new SimplePdfWriter)->addPage($coverTitle, [now()->locale($context->task->locale)->isoFormat('LL')])->save($cover);
            $selections[] = [$cover, '1'];
            $outputPage++;
        }

        $files = $context->option('files', []);
        foreach ($files as $index => $file) {
            $document = $context->document($file['document_id']);
            $path = $document->absolutePath();

            if ($document->kind === DocumentKind::Image) {
                $path = $context->path("image-{$index}.pdf");
                $this->images->write($document->absolutePath(), $path);
            }

            $pages = $this->pages($file['pages'] ?? null, $this->pageCount($this->qpdf, $document));
            $selections[] = [$path, PageRange::toQpdf($pages)];

            $angle = (int) ($file['rotate'] ?? 0);
            foreach ($pages as $_) {
                $outputPage++;
                if ($angle !== 0) {
                    $rotations[$outputPage] = $angle;
                }
            }

            $context->progress(10 + (int) (60 * ($index + 1) / max(1, count($files))));
        }

        $output = $context->path('merged.pdf');
        $this->qpdf->assemble($selections, $output, $rotations);

        $first = $context->document($files[0]['document_id']);

        return new OperationResult(
            [new OutputFile($output, $this->outputName($context, 'merged', ['name' => TaskContext::baseName($first)]))],
            ['pages' => $outputPage, 'files' => count($files)],
        );
    }
}
