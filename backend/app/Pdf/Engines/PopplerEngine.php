<?php

namespace App\Pdf\Engines;

use App\Pdf\Exceptions\EngineException;
use App\Pdf\Exceptions\EngineUnavailableException;
use App\Pdf\Exceptions\ProcessingException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Poppler utilities: inspection (pdfinfo) and page rendering (pdftoppm).
 */
class PopplerEngine extends BinaryEngine
{
    public function name(): string
    {
        return 'poppler';
    }

    protected function binaryKey(): string
    {
        return 'pdfinfo';
    }

    protected function versionArguments(): array
    {
        return ['-v'];
    }

    public function isAvailable(): bool
    {
        return parent::isAvailable()
            && $this->binaryAvailable($this->pdftoppmBinary())
            && $this->binaryAvailable((string) config('pdf.binaries.pdftotext'))
            && $this->binaryAvailable((string) config('pdf.binaries.pdfimages'));
    }

    /**
     * Inspect a PDF.
     *
     * @return array{pages: ?int, encrypted: bool, pdf_version: ?string, page_size: ?string, title: ?string, author: ?string, producer: ?string}
     *
     * @throws EngineException when the file cannot be parsed (other than being password protected)
     */
    public function info(string $path): array
    {
        try {
            $output = $this->run([$path], timeout: 30)->output();
        } catch (EngineException $e) {
            if (str_contains(strtolower($e->getMessage()), 'incorrect password')) {
                return $this->emptyInfo(encrypted: true);
            }

            throw $e;
        }

        $fields = [];
        foreach (preg_split('/\R/', $output) as $line) {
            if (preg_match('/^([^:]+):\s*(.*)$/', $line, $m)) {
                $fields[strtolower(trim($m[1]))] = trim($m[2]);
            }
        }

        $blankToNull = fn (?string $v) => ($v === null || $v === '') ? null : mb_substr($v, 0, 255);

        return [
            'pages' => isset($fields['pages']) ? (int) $fields['pages'] : null,
            'encrypted' => str_starts_with($fields['encrypted'] ?? 'no', 'yes'),
            'pdf_version' => $blankToNull($fields['pdf version'] ?? null),
            'page_size' => $blankToNull($fields['page size'] ?? null),
            'title' => $blankToNull($fields['title'] ?? null),
            'author' => $blankToNull($fields['author'] ?? null),
            'producer' => $blankToNull($fields['producer'] ?? null),
        ];
    }

    /**
     * Render one page to a PNG file.
     *
     * @param  string  $outputPath  Target file, must end in ".png".
     */
    public function renderPage(string $path, string $outputPath, int $page = 1, int $width = 360): void
    {
        $prefix = preg_replace('/\.png$/', '', $outputPath);

        $this->run([
            '-f', (string) $page, '-l', (string) $page,
            '-png', '-singlefile',
            '-scale-to-x', (string) $width, '-scale-to-y', '-1',
            $path, $prefix,
        ], timeout: 60, binary: $this->pdftoppmBinary());
    }

    /** @return list<string> Files produced in page order. */
    public function renderPages(string $path, string $outputPrefix, string $format, int $dpi = 150): array
    {
        $args = ['-r', (string) max(72, min(300, $dpi))];
        $binary = $this->pdftoppmBinary();
        if ($format === 'jpg') {
            $args[] = '-jpeg';
            $args[] = '-jpegopt';
            $args[] = 'quality=88';
        } else {
            $args[] = '-png';
        }
        $args[] = $path;
        $args[] = $outputPrefix;
        $this->run($args, timeout: max(120, (int) config('pdf.process_timeout')), binary: $binary);

        $files = glob($outputPrefix.'-*.'.($format === 'jpg' ? 'jpg' : 'png')) ?: [];
        natsort($files);

        return array_values($files);
    }

    public function extractText(string $path, string $outputPath): void
    {
        $binary = (string) config('pdf.binaries.pdftotext');
        $this->run(['-layout', '-enc', 'UTF-8', $path, $outputPath], timeout: max(120, (int) config('pdf.process_timeout')), binary: $binary);
    }

    /** @return list<string> Extracted raster images as PNGs, sorted in document order. */
    public function extractImages(string $path, string $outputPrefix): array
    {
        $binary = (string) config('pdf.binaries.pdfimages');
        if (! $this->binaryAvailable($binary)) {
            throw new EngineUnavailableException($this->name());
        }

        $listing = $this->run(['-list', $path], timeout: max(120, (int) config('pdf.process_timeout')), binary: $binary)->output();
        $this->assertImageExtractionWithinLimits($listing);
        $this->run(['-png', $path, $outputPrefix], timeout: max(120, (int) config('pdf.process_timeout')), binary: $binary);
        $files = glob($outputPrefix.'-*') ?: [];
        $files = array_values(array_filter($files, fn (string $file) => is_file($file) && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'png'));
        natsort($files);

        return array_values($files);
    }

    private function assertImageExtractionWithinLimits(string $listing): void
    {
        $imageCount = 0;
        $estimatedBytes = 0;
        $limit = 500 * 1024 * 1024;
        foreach (preg_split('/\R/', $listing) as $line) {
            if (! preg_match('/^\s*\d+\s+\d+\s+(?:image|mask|smask|stencil)\s+(\d+)\s+(\d+)\s+\S+\s+(\d+)\s+(\d+)/i', $line, $match)) {
                continue;
            }
            $width = (int) $match[1];
            $height = (int) $match[2];
            $components = max(1, (int) $match[3]);
            $bitsPerComponent = max(1, (int) $match[4]);
            $imageCount++;

            if ($width === 0 || $height === 0
                || $height > intdiv(PHP_INT_MAX, $width)
                || $components > intdiv(PHP_INT_MAX, $width * $height)
                || (int) ceil($bitsPerComponent / 8) > intdiv(PHP_INT_MAX, $width * $height * $components)) {
                throw new ProcessingException('output_limit');
            }
            $estimatedBytes += $width * $height * $components * max(1, (int) ceil($bitsPerComponent / 8));
            if ($imageCount > 300 || $estimatedBytes > $limit) {
                throw new ProcessingException('output_limit');
            }
        }
    }

    private function pdftoppmBinary(): string
    {
        return (string) config('pdf.binaries.pdftoppm');
    }

    private function binaryAvailable(string $binary): bool
    {
        return $binary !== '' && (str_contains($binary, DIRECTORY_SEPARATOR)
            ? is_executable($binary)
            : (new ExecutableFinder)->find($binary) !== null);
    }

    private function emptyInfo(bool $encrypted): array
    {
        return [
            'pages' => null, 'encrypted' => $encrypted, 'pdf_version' => null,
            'page_size' => null, 'title' => null, 'author' => null, 'producer' => null,
        ];
    }
}
