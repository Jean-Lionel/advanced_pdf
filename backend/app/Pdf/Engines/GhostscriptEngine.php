<?php

namespace App\Pdf\Engines;

/** Ghostscript: compression, grayscale, flattening, fallback repair (Phase 2+). */
class GhostscriptEngine extends BinaryEngine
{
    public function name(): string
    {
        return 'ghostscript';
    }

    protected function binaryKey(): string
    {
        return 'ghostscript';
    }
}
