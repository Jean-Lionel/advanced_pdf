<?php

namespace App\Pdf\Operations;

use InvalidArgumentException;

/** Maps implemented tool slugs to their operation class. */
final class OperationRegistry
{
    /** @var array<string, class-string<PdfOperation>> */
    public const OPERATIONS = [
        'merge-pdf' => MergeOperation::class,
        'split-pdf' => SplitOperation::class,
        'organize-pages' => OrganizeOperation::class,
        'rotate-pages' => RotateOperation::class,
        'delete-pages' => DeletePagesOperation::class,
        'extract-pages' => ExtractPagesOperation::class,
        'compress-pdf' => CompressOperation::class,
        'optimize-pdf' => OptimizeOperation::class,
        'repair-pdf' => RepairOperation::class,
        'protect-pdf' => ProtectPdfOperation::class,
        'unlock-pdf' => UnlockPdfOperation::class,
        'add-watermark' => WatermarkOperation::class,
        'edit-pdf' => EditOperation::class,
        'fill-forms' => ClientPdfOperation::class,
        'pdf-to-word' => PdfToOfficeOperation::class,
        'pdf-to-excel' => PdfToExcelOperation::class,
        'pdf-to-powerpoint' => PdfToOfficeOperation::class,
        'pdf-to-jpg' => PdfToImagesOperation::class,
        'pdf-to-png' => PdfToImagesOperation::class,
        'pdf-to-text' => PdfToTextOperation::class,
        'extract-text' => PdfToTextOperation::class,
        'word-to-pdf' => DocumentToPdfOperation::class,
        'excel-to-pdf' => DocumentToPdfOperation::class,
        'powerpoint-to-pdf' => DocumentToPdfOperation::class,
        'html-to-pdf' => DocumentToPdfOperation::class,
        'image-to-pdf' => ImagesToPdfOperation::class,
        'ocr-pdf' => OcrOperation::class,
        'grayscale-pdf' => GrayscaleOperation::class,
        'extract-images' => ExtractImagesOperation::class,
    ];

    public static function resolve(string $tool): PdfOperation
    {
        $class = self::OPERATIONS[$tool] ?? throw new InvalidArgumentException("No operation for tool [{$tool}].");

        return app($class);
    }
}
