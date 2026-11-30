<?php

namespace App\Pdf\Engines;

/** qpdf: page selection, merge, split, rotation, encryption, repair (Phase 2+). */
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
}
