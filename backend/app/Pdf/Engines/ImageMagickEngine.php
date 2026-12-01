<?php

namespace App\Pdf\Engines;

use Illuminate\Support\Facades\Process;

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

    public function isAvailable(): bool
    {
        if (! parent::isAvailable()) {
            return false;
        }

        $result = Process::timeout(5)->run([$this->binary(), '-version']);
        $output = $result->output().$result->errorOutput();

        return $result->successful() && str_contains($output, 'ImageMagick');
    }

    public function toJpeg(string $input, string $output): void
    {
        $this->run([$input, '-auto-orient', '-background', 'white', '-alpha', 'remove', '-alpha', 'off', '-quality', '92', $output], timeout: 120);
    }
}
