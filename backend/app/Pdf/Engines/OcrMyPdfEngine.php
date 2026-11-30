<?php

namespace App\Pdf\Engines;

use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

/** OCRmyPDF (+ Tesseract): searchable PDFs, deskew (Phase 5). */
class OcrMyPdfEngine extends BinaryEngine
{
    public function name(): string
    {
        return 'ocrmypdf';
    }

    protected function binaryKey(): string
    {
        return 'ocrmypdf';
    }

    public function isAvailable(): bool
    {
        if (! parent::isAvailable()) {
            return false;
        }
        $tesseract = (string) config('pdf.binaries.tesseract');
        $binary = str_contains($tesseract, DIRECTORY_SEPARATOR)
            ? (is_executable($tesseract) ? $tesseract : null)
            : (new ExecutableFinder)->find($tesseract);
        if ($binary === null) {
            return false;
        }
        $result = Process::timeout(10)->run([$binary, '--list-langs']);
        if ($result->failed()) {
            return false;
        }
        foreach (config('pdf.ocr_languages', ['eng', 'fra', 'swa']) as $language) {
            if (! preg_match('/^'.preg_quote($language, '/').'\s*$/m', $result->output())) {
                return false;
            }
        }

        return true;
    }

    public function searchablePdf(string $input, string $output, string $languages, string $workDirectory): void
    {
        $this->run([
            '--skip-text', '--rotate-pages', '--deskew', '--optimize', '1',
            '-l', $languages, $input, $output,
        ], workingDirectory: $workDirectory, timeout: max(300, (int) config('pdf.process_timeout')));
    }
}
