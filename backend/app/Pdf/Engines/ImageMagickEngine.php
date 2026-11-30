<?php

namespace App\Pdf\Engines;

/** ImageMagick: image conversions, images to PDF (Phase 5). */
class ImageMagickEngine extends BinaryEngine
{
    public function name(): string
    {
        return 'imagemagick';
    }

    protected function binaryKey(): string
    {
        return 'imagemagick';
    }
}
