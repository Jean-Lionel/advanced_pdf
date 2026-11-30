<?php

namespace App\Support;

/**
 * Writes small, valid, uncompressed PDF files with plain text pages (Helvetica, WinAnsi).
 *
 * Used for demo data, tests, and later for inserting blank pages. It is not a general PDF library.
 */
class SimplePdfWriter
{
    /** @var list<array{title: string, lines: list<string>}> */
    private array $pages = [];

    public function __construct(private readonly float $width = 595.28, private readonly float $height = 841.89) {}

    /** @param  list<string>  $lines */
    public function addPage(string $title = '', array $lines = []): self
    {
        $this->pages[] = ['title' => $title, 'lines' => $lines];

        return $this;
    }

    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $next = 5;
        foreach ($this->pages as $page) {
            $pageId = $next++;
            $contentId = $next++;
            $kids[] = "{$pageId} 0 R";
            $stream = $this->contentStream($page['title'], $page['lines']);
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $this->width, $this->height, $contentId,
            );
            $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
        }
        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $kids), count($kids));
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    public function save(string $path): void
    {
        file_put_contents($path, $this->output());
    }

    /** @param  list<string>  $lines */
    private function contentStream(string $title, array $lines): string
    {
        $top = $this->height - 72;
        $ops = [];

        if ($title !== '') {
            $ops[] = sprintf('BT /F2 20 Tf 56 %.2F Td (%s) Tj ET', $top, $this->escape($title));
            $top -= 36;
        }

        foreach ($lines as $i => $line) {
            $ops[] = sprintf('BT /F1 11 Tf 56 %.2F Td (%s) Tj ET', $top - $i * 16, $this->escape($line));
        }

        return implode("\n", $ops);
    }

    private function escape(string $text): string
    {
        $encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }
}
