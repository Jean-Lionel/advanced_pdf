<?php

namespace App\Pdf\Operations;

use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\EngineException;
use App\Pdf\Exceptions\ProcessingException;
use Illuminate\Support\Facades\Crypt;

class UnlockPdfOperation implements PdfOperation
{
    use Concerns;

    public function __construct(private readonly QpdfEngine $qpdf) {}

    public function handle(TaskContext $context): OperationResult
    {
        $document = $context->primary();
        $password = Crypt::decryptString((string) $context->option('password_ciphertext'));
        $output = $context->path('unlocked.pdf');
        try {
            $this->qpdf->unlock($document->absolutePath(), $output, $password, $context->workDir);
        } catch (EngineException $exception) {
            $context->log($exception->getMessage(), level: 'error');
            throw new ProcessingException('unlock_failed');
        }

        return new OperationResult([
            new OutputFile($output, $context->name('unlocked', ['name' => TaskContext::baseName($document)])),
        ]);
    }
}
