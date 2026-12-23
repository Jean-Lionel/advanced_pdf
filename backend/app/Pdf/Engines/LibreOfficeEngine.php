<?php

namespace App\Pdf\Engines;

/** LibreOffice headless: Office/HTML documents to PDF (Phase 5). */
class LibreOfficeEngine extends BinaryEngine
{
    public function name(): string
    {
        return 'libreoffice';
    }

    protected function binaryKey(): string
    {
        return 'libreoffice';
    }

    public function convert(string $input, string $outputDirectory, string $format, string $workDirectory): string
    {
        $filter = match ($format) {
            'docx' => 'Office Open XML Text',
            'pptx' => 'Impress MS PowerPoint 2007 XML',
            'pdf' => 'writer_pdf_Export',
            default => '',
        };
        $target = $filter === '' ? $format : $format.':'.$filter;
        $cache = $workDirectory.'/font-cache';
        if (! is_dir($cache) && ! mkdir($cache, 0700, true) && ! is_dir($cache)) {
            throw new \RuntimeException('Could not prepare the conversion workspace.');
        }
        $this->run([
            '--headless', '--nologo', '--nodefault', '--nolockcheck',
            '-env:UserInstallation=file://'.$workDirectory.'/lo-profile',
            // Without this filter PDFs open in Draw, which cannot write Word files.
            ...($format === 'docx' && strtolower(pathinfo($input, PATHINFO_EXTENSION)) === 'pdf' ? ['--infilter=writer_pdf_import'] : []),
            '--convert-to', $target, '--outdir', $outputDirectory, $input,
        ], workingDirectory: $workDirectory, timeout: 300, environment: ['XDG_CACHE_HOME' => $cache]);

        $output = rtrim($outputDirectory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.pathinfo($input, PATHINFO_FILENAME).'.'.$format;
        if (! is_file($output) || filesize($output) === 0) {
            throw new \RuntimeException('LibreOffice did not produce the requested output.');
        }

        return $output;
    }
}
