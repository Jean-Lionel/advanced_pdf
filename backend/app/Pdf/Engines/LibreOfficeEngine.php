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
}
