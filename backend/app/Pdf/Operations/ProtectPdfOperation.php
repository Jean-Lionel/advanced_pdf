<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use Illuminate\Support\Facades\Crypt;

class ProtectPdfOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $password = Crypt::decryptString((string) $context->option('password_ciphertext'));
        $output = $context->path('protected.pdf');
        $this->qpdf->protect($document->absolutePath(), $output, $password, bin2hex(random_bytes(32)), $context->workDir);

        return new OperationResult([
            new OutputFile($output, $context->name('protected', ['name' => TaskContext::baseName($document)])),
        ]);
    }
}
