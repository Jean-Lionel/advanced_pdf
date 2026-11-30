<?php

namespace App\Pdf\Engines;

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
}
