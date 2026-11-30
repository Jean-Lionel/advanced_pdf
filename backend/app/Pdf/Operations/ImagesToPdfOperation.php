<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\ImageMagickEngine;
use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\EngineUnavailableException;
use App\Support\ImagePdfWriter;
use Throwable;

class ImagesToPdfOperation implements PdfOperation
{
    public function __construct(private readonly ImagePdfWriter $writer, private readonly ImageMagickEngine $images, private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $selections = [];
        $inputs = $context->task->input_document_ids;
        foreach ($inputs as $index => $id) {
            $document = $context->document($id);
            $pdf = $context->path("page-{$index}.pdf");
            try {
                $this->writer->write($document->absolutePath(), $pdf);
            } catch (Throwable $error) {
                if (! $this->images->isAvailable()) {
                    throw new EngineUnavailableException('imagemagick');
                }
                $jpeg = $context->path("image-{$index}.jpg");
                $this->images->toJpeg($document->absolutePath(), $jpeg);
                $this->writer->write($jpeg, $pdf);
            }
            $selections[] = [$pdf, '1'];
            $context->progress(10 + (int) (60 * ($index + 1) / max(1, count($inputs))));
        }
        $output = $context->path('converted.pdf');
        $this->qpdf->assemble($selections, $output);
        $first = $context->document($inputs[0]);

        return new OperationResult([new OutputFile($output, $context->name('converted', ['name' => TaskContext::baseName($first)]))], ['images' => count($inputs)]);
    }
}
