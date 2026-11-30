<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\ProcessingException;
use App\Pdf\PageRange;

/**
 * Splits one PDF into several files.
 *
 * Modes: every_page, every_n (n pages per file), ranges (one file per range),
 * after (split after the given pages), size (files below a target size; approximate).
 */
class SplitOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $source = $document->absolutePath();
        $count = $this->pageCount($this->qpdf, $document);
        $base = TaskContext::baseName($document);

        $groups = match ($context->option('mode')) {
            'every_page' => array_map(fn (int $p) => [$p], range(1, $count)),
            'every_n' => array_chunk(range(1, $count), max(1, (int) $context->option('n', 1))),
            'ranges' => array_map(fn (string $r) => $this->pages($r, $count), $context->option('ranges', [])),
            'after' => $this->groupsAfter($this->pages($context->option('after'), $count), $count),
            'size' => $this->groupsBySize($context, $source, $count, (float) $context->option('max_size_mb', 5)),
            default => throw new ProcessingException('invalid_options'),
        };

        if (count($groups) < 1) {
            throw new ProcessingException('invalid_pages');
        }

        $context->progress(40);

        $files = [];
        foreach ($groups as $i => $pages) {
            $output = $context->path(sprintf('split-%04d.pdf', $i + 1));
            $this->qpdf->assemble([[$source, PageRange::toQpdf($pages)]], $output, primary: $source);
            $label = count($pages) === 1 ? (string) $pages[0] : $pages[0].'-'.end($pages);
            $files[] = new OutputFile($output, $context->name('split_part', ['name' => $base, 'pages' => $label]));
            $context->progress(40 + (int) (50 * ($i + 1) / count($groups)));
        }

        return new OperationResult(
            $files,
            ['parts' => count($files), 'mode' => $context->option('mode')],
            folderName: $context->name('split_folder', ['name' => $base], extension: ''),
        );
    }

    /**
     * @param  list<int>  $splitPoints
     * @return list<list<int>>
     */
    private function groupsAfter(array $splitPoints, int $count): array
    {
        $points = array_values(array_unique(array_filter($splitPoints, fn (int $p) => $p < $count)));
        sort($points);

        $groups = [];
        $start = 1;
        foreach ([...$points, $count] as $end) {
            $groups[] = range($start, $end);
            $start = $end + 1;
        }

        return $groups;
    }

    /**
     * Greedy grouping by measured single-page sizes. Shared resources (fonts, images reused
     * across pages) make the final sizes approximate.
     *
     * @return list<list<int>>
     */
    private function groupsBySize(TaskContext $context, string $source, int $count, float $maxMb): array
    {
        $limit = max(0.1, $maxMb) * 1024 * 1024;
        $dir = $context->path('measure');
        mkdir($dir);
        $sizes = array_map('filesize', $this->qpdf->splitEvery($source, $dir));

        $groups = [];
        $current = [];
        $currentSize = 0;
        foreach ($sizes as $i => $size) {
            if ($current !== [] && $currentSize + $size > $limit) {
                $groups[] = $current;
                [$current, $currentSize] = [[], 0];
            }
            $current[] = $i + 1;
            $currentSize += $size;
        }
        if ($current !== []) {
            $groups[] = $current;
        }

        return $groups;
    }
}
