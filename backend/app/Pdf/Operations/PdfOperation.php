<?php

namespace App\Pdf\Operations;

/**
 * One PDF tool. Runs inside a RunPdfTask job, works only in $context->workDir,
 * and returns the files to save as new documents.
 */
interface PdfOperation
{
    public function handle(TaskContext $context): OperationResult;
}
