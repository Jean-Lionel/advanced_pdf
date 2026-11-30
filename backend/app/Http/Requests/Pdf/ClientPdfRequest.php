<?php

namespace App\Http\Requests\Pdf;

use App\Pdf\Engines\QpdfEngine;
use Illuminate\Contracts\Validation\Validator;
use Throwable;

/**
 * A complete PDF rebuilt in the browser with pdf-lib (form values, new form fields, links,
 * flattening). It must be a readable PDF with the same number of pages as the document.
 */
class ClientPdfRequest extends PdfToolRequest
{
    public function rules(): array
    {
        $maxKb = (int) floor($this->user()->maxFileSizeBytes() / 1024);

        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
            'file' => ['required', 'file', 'mimetypes:application/pdf', "max:{$maxKb}"],
            'mode' => ['required', 'in:copy,replace'],
            'fields' => ['nullable', 'integer', 'min:0'],
            'links' => ['nullable', 'integer', 'min:0'],
            'flattened' => ['nullable', 'boolean'],
            'output_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function documentIds(): array
    {
        return [$this->input('document_id')];
    }

    protected function checks(Validator $validator): void
    {
        $qpdf = app(QpdfEngine::class);
        $path = $this->file('file')->getRealPath();
        try {
            $pages = $qpdf->requiresPassword($path) ? -1 : $qpdf->pageCount($path);
        } catch (Throwable) {
            $pages = -1;
        }
        if ($pages !== $this->pageCount($this->document($this->input('document_id')))) {
            $validator->errors()->add('file', __('processing.errors.invalid_options'));
        }
    }

    public function options(): array
    {
        return $this->safe()->only(['mode', 'fields', 'links', 'flattened', 'output_name']);
    }
}
