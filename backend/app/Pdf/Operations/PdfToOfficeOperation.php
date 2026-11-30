<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\LibreOfficeEngine;
use App\Pdf\Engines\PopplerEngine;
use App\Pdf\Exceptions\ProcessingException;
use App\Support\PresentationWriter;

/** Imports a PDF in LibreOffice and exports it as an editable document. */
class PdfToOfficeOperation implements PdfOperation
{
    public function __construct(
        private readonly LibreOfficeEngine $office,
        private readonly PopplerEngine $poppler,
        private readonly PresentationWriter $presentations,
    ) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $extension = match ($context->task->tool) {
            'pdf-to-word' => 'docx',
            'pdf-to-powerpoint' => 'pptx',
            default => throw new ProcessingException('invalid_options'),
        };
        if ($extension === 'pptx') {
            $images = $this->poppler->renderPages($document->absolutePath(), $context->path('slide'), 'png', 150);
            $path = $context->path('converted.pptx');
            $this->presentations->write($images, $path);
            $context->progress(85);
        } else {
            $path = $this->office->convert($document->absolutePath(), $context->workDir, $extension, $context->workDir);
        }

        return new OperationResult([new OutputFile($path, $context->name('converted', ['name' => TaskContext::baseName($document)], $extension))]);
    }
}
