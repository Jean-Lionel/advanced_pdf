<?php

namespace App\Pdf\Engines;

/**
 * Ghostscript: re-distils PDFs. Used for compression (image downsampling and JPEG re-encoding,
 * which is lossy), grayscale conversion and, later, flattening.
 */
class GhostscriptEngine extends BinaryEngine
{
    /** Preset => Ghostscript PDFSETTINGS (target image resolution in brackets). */
    public const PRESETS = [
        'low' => '/printer',        // ~300 dpi, best quality
        'recommended' => '/ebook',  // ~150 dpi
        'strong' => '/screen',      // ~72 dpi, smallest
    ];

    public function name(): string
    {
        return 'ghostscript';
    }

    protected function binaryKey(): string
    {
        return 'ghostscript';
    }

    /**
     * @param  array{level: string, dpi?: int, quality?: int, grayscale?: bool, strip_metadata?: bool}  $options
     */
    public function compress(string $input, string $output, array $options): void
    {
        $args = [
            '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.5',
            '-dNOPAUSE', '-dBATCH', '-dQUIET', '-dSAFER',
            '-dDetectDuplicateImages=true', '-dCompressFonts=true', '-dSubsetFonts=true',
            '-sOutputFile='.$output,
        ];

        $postscript = [];

        if ($options['level'] === 'custom') {
            $dpi = (int) ($options['dpi'] ?? 150);
            $args[] = '-dPDFSETTINGS=/default';
            foreach (['Color', 'Gray', 'Mono'] as $kind) {
                $args[] = "-dDownsample{$kind}Images=true";
                $args[] = "-d{$kind}ImageDownsampleType=/Bicubic";
                $args[] = "-d{$kind}ImageResolution=".($kind === 'Mono' ? max($dpi, 300) : $dpi);
            }

            // JPEG quality (10-95) mapped to a DCT QFactor (lower QFactor = better quality).
            $quality = max(10, min(95, (int) ($options['quality'] ?? 75)));
            $qFactor = round(0.1 + ((100 - $quality) / 100) * 1.6, 2);
            $args[] = '-dAutoFilterColorImages=false';
            $args[] = '-dAutoFilterGrayImages=false';
            $args[] = '-dColorImageFilter=/DCTEncode';
            $args[] = '-dGrayImageFilter=/DCTEncode';
            $dict = "<< /QFactor {$qFactor} /Blend 1 /HSamples [2 1 1 2] /VSamples [2 1 1 2] >>";
            $postscript[] = "<< /ColorImageDict {$dict} /GrayImageDict {$dict} >> setdistillerparams";
        } else {
            $args[] = '-dPDFSETTINGS='.(self::PRESETS[$options['level']] ?? self::PRESETS['recommended']);
        }

        if (! empty($options['grayscale'])) {
            $args[] = '-sColorConversionStrategy=Gray';
            $args[] = '-dProcessColorModel=/DeviceGray';
        }

        if ($postscript !== []) {
            $args[] = '-c';
            $args[] = implode(' ', $postscript);
        }
        $args[] = '-f';
        $args[] = $input;

        if (! empty($options['strip_metadata'])) {
            // Overrides the document information copied from the source.
            $args[] = '-c';
            $args[] = '[ /Title () /Author () /Subject () /Keywords () /Creator () /DOCINFO pdfmark';
        }

        $this->run($args, timeout: max(300, (int) config('pdf.process_timeout')));
    }
}
