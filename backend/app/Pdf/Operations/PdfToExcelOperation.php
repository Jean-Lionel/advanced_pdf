<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\PopplerEngine;
use App\Support\SpreadsheetWriter;

/** Extracts PDF text in reading order into rows and columns in an XLSX workbook. */
class PdfToExcelOperation implements PdfOperation
{
    public function __construct(private readonly PopplerEngine $poppler, private readonly SpreadsheetWriter $writer) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $textPath = $context->path('extracted.txt');
        $this->poppler->extractText($document->absolutePath(), $textPath);
        $rows = [];
        foreach (preg_split('/\R/u', (string) file_get_contents($textPath)) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $rows[] = preg_split('/\s{2,}/u', $line) ?: [$line];
            }
        }
        if ($rows === []) {
            $rows = [['No selectable text was found in this PDF.']];
        }
        $output = $context->path('converted.xlsx');
        $this->writer->write($rows, $output);

        return new OperationResult([new OutputFile($output, $context->name('converted', ['name' => TaskContext::baseName($document)], 'xlsx'))], ['rows' => count($rows)]);
    }
}
