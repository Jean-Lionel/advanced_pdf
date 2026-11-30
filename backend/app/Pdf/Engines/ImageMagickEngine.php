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

    public function toJpeg(string $input, string $output): void
    {
        $this->run([$input, '-auto-orient', '-background', 'white', '-alpha', 'remove', '-alpha', 'off', '-quality', '92', $output], timeout: 120);
    }
}
