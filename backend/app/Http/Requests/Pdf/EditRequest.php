<?php

namespace App\Http\Requests\Pdf;

use App\Pdf\Engines\QpdfEngine;
use Illuminate\Contracts\Validation\Validator;
use Throwable;

/**
 * Saving the editor's work: the overlay PDF exported by the browser (one page per document page).
 */
class EditRequest extends PdfToolRequest
{
    public function rules(): array
    {
        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
            'overlay' => ['required', 'file', 'mimetypes:application/pdf', 'max:51200'],
            'mode' => ['required', 'in:copy,replace'],
            'objects' => ['nullable', 'integer', 'min:0'],
            'output_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function documentIds(): array
    {
        return [$this->input('document_id')];
    }

    protected function checks(Validator $validator): void
    {
        $document = $this->document($this->input('document_id'));
        try {
            $overlayPages = app(QpdfEngine::class)->pageCount($this->file('overlay')->getRealPath());
        } catch (Throwable) {
            $overlayPages = -1;
        }
        if ($overlayPages !== $this->pageCount($document)) {
            $validator->errors()->add('overlay', __('processing.errors.invalid_options'));
        }
    }

    public function options(): array
    {
        return $this->safe()->only(['mode', 'objects', 'output_name']);
    }
}
