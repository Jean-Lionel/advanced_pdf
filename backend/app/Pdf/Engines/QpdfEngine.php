<?php

namespace App\Pdf\Engines;

use Illuminate\Support\Facades\Process;

/**
 * qpdf: lossless page-level operations (select, reorder, rotate, merge, split) and stream optimisation.
 *
 * Every command adds --warning-exit-0: qpdf exits with code 3 when it repaired minor
 * problems in the input, which still yields a valid output.
 */
class QpdfEngine extends BinaryEngine
{
    public function name(): string
    {
        return 'qpdf';
    }

    protected function binaryKey(): string
    {
        return 'qpdf';
    }

    /** True when the file can only be opened with a user password. */
    public function requiresPassword(string $path): bool
    {
        return Process::timeout(30)->run([$this->binary(), '--requires-password', $path])->exitCode() === 0;
    }

    public function pageCount(string $path): int
    {
        return (int) trim($this->run(['--warning-exit-0', '--show-npages', $path], timeout: 60)->output());
    }

    /**
     * Builds a new PDF from page selections of one or more files.
     *
     * @param  list<array{0: string, 1: string}>  $selections  [file, qpdf page range] pairs, in output order
     * @param  array<int, int>  $rotations  output page number => relative angle (90, 180, 270)
     * @param  string|null  $primary  file whose document-level data (outline, forms, metadata) is kept
     */
    public function assemble(array $selections, string $output, array $rotations = [], ?string $primary = null): void
    {
        $args = ['--warning-exit-0', $primary ?? '--empty', '--pages'];
        foreach ($selections as [$file, $range]) {
            $args[] = $file === $primary ? '.' : $file;
            $args[] = $range;
        }
        $args[] = '--';

        foreach ($this->rotationArguments($rotations) as $rotation) {
            $args[] = $rotation;
        }
        $args[] = $output;

        $this->run($args);
    }

    /**
     * Rotates pages in place (relative to their current rotation).
     *
     * @param  string  $range  qpdf page range, e.g. "1-z"
     */
    public function rotate(string $input, string $output, int $angle, string $range): void
    {
        $this->run(['--warning-exit-0', $input, "--rotate=+{$angle}:{$range}", $output]);
    }

    /**
     * Splits into files of $pagesPerFile pages. Returns the produced files in page order.
     *
     * @return list<string>
     */
    public function splitEvery(string $input, string $directory, int $pagesPerFile = 1): array
    {
        $this->run(['--warning-exit-0', $input, "--split-pages={$pagesPerFile}", $directory.'/part-%d.pdf']);

        $files = glob($directory.'/part-*.pdf') ?: [];
        natsort($files);

        return array_values($files);
    }

    /** Lossless optimisation: object streams + maximum Flate compression. */
    public function optimize(string $input, string $output): void
    {
        $this->run([
            '--warning-exit-0', $input,
            '--object-streams=generate', '--compress-streams=y', '--recompress-flate', '--compression-level=9',
            '--remove-unreferenced-resources=auto',
            $output,
        ]);
    }

    /**
     * Stamps page N of $overlay on page N of $input. qpdf fits each overlay page to the
     * displayed page (rotation included), so overlays are drawn in the orientation users see.
     * The input keeps its text, links, forms and outline.
     */
    public function overlay(string $input, string $overlay, string $output): void
    {
        $this->run(['--warning-exit-0', $input, '--overlay', $overlay, '--', $output]);
    }

    /**
     * @param  array<int, int>  $rotations
     * @return list<string>
     */
    private function rotationArguments(array $rotations): array
    {
        $byAngle = [];
        foreach ($rotations as $page => $angle) {
            $angle = (($angle % 360) + 360) % 360;
            if ($angle !== 0) {
                $byAngle[$angle][] = $page;
            }
        }

        $args = [];
        foreach ($byAngle as $angle => $pages) {
            sort($pages);
            $args[] = "--rotate=+{$angle}:".implode(',', $pages);
        }

        return $args;
    }
}
