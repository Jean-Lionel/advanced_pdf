<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\GhostscriptEngine;
use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\EngineException;

/**
 * Lossy compression with Ghostscript (image downsampling / JPEG re-encoding), followed by
 * lossless qpdf stream optimisation. If nothing is gained, no new document is created.
 */
class CompressOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly GhostscriptEngine $ghostscript, private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $source = $document->absolutePath();
        $original = (int) filesize($source);

        $distilled = $context->path('distilled.pdf');
        $this->ghostscript->compress($source, $distilled, [
            'level' => (string) $context->option('level', 'recommended'),
            'dpi' => (int) $context->option('dpi', 150),
            'quality' => (int) $context->option('quality', 75),
            'grayscale' => (bool) $context->option('grayscale', false),
            'strip_metadata' => (bool) $context->option('strip_metadata', false),
        ]);
        $context->progress(70);

        $output = $context->path('compressed.pdf');
        try {
            $this->qpdf->optimize($distilled, $output);
        } catch (EngineException $e) {
            $context->log('Lossless optimisation skipped: '.$e->getMessage(), level: 'warning');
            $output = $distilled;
        }
        clearstatcache();

        $compressed = (int) filesize($output);
        $data = [
            'original_bytes' => $original,
            'output_bytes' => min($compressed, $original),
            'reduction_percent' => $original > 0 ? round(max(0, ($original - $compressed) / $original * 100), 1) : 0,
            'level' => $context->option('level', 'recommended'),
            'already_optimized' => $compressed >= $original,
        ];

        if ($data['already_optimized']) {
            return new OperationResult([], $data);
        }

        return new OperationResult(
            [new OutputFile($output, $this->outputName($context, 'compressed', ['name' => TaskContext::baseName($document)]))],
            $data,
        );
    }
}
