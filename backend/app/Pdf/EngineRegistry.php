<?php

namespace App\Pdf;

use App\Pdf\Engines\BinaryEngine;
use App\Pdf\Engines\GhostscriptEngine;
use App\Pdf\Engines\ImageMagickEngine;
use App\Pdf\Engines\LibreOfficeEngine;
use App\Pdf\Engines\OcrMyPdfEngine;
use App\Pdf\Engines\PopplerEngine;
use App\Pdf\Engines\QpdfEngine;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Knows every processing engine and which ones are installed on this server.
 */
class EngineRegistry
{
    /** @var array<string, class-string<BinaryEngine>> */
    private const ENGINES = [
        'poppler' => PopplerEngine::class,
        'qpdf' => QpdfEngine::class,
        'ghostscript' => GhostscriptEngine::class,
        'libreoffice' => LibreOfficeEngine::class,
        'ocrmypdf' => OcrMyPdfEngine::class,
        'imagemagick' => ImageMagickEngine::class,
    ];

    /** @return list<string> */
    public function names(): array
    {
        return array_keys(self::ENGINES);
    }

    public function get(string $name): BinaryEngine
    {
        $class = self::ENGINES[$name] ?? throw new InvalidArgumentException("Unknown engine [{$name}].");

        return app($class);
    }

    /**
     * Availability of every engine, cached briefly to avoid probing PATH on every request.
     *
     * @return array<string, bool>
     */
    public function availability(): array
    {
        return Cache::remember('pdf.engine-availability', now()->addMinutes(10), function () {
            $map = [];
            foreach ($this->names() as $name) {
                $map[$name] = $this->get($name)->isAvailable();
            }

            return $map;
        });
    }

    public function isAvailable(string $name): bool
    {
        return $this->availability()[$name] ?? false;
    }

    public function flush(): void
    {
        Cache::forget('pdf.engine-availability');
    }
}
