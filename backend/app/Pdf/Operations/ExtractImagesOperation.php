<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\PopplerEngine;
use App\Pdf\Exceptions\ProcessingException;

class ExtractImagesOperation implements PdfOperation
{
    public function __construct(private readonly PopplerEngine $poppler) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $files = $this->poppler->extractImages($document->absolutePath(), $context->path('image'));
        if (count($files) > 300 || array_sum(array_map('filesize', $files)) > 500 * 1024 * 1024) {
            throw new ProcessingException('output_limit');
        }

        $outputs = [];
        foreach ($files as $index => $file) {
            $outputs[] = new OutputFile($file, $context->name('extracted_image', [
                'name' => TaskContext::baseName($document),
                'image' => $index + 1,
            ], pathinfo($file, PATHINFO_EXTENSION)));
        }

        return new OperationResult($outputs, ['images' => count($outputs)]);
    }
}
