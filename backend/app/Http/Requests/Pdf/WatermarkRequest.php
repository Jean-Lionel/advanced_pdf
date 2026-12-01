<?php

namespace App\Http\Requests\Pdf;

use App\Pdf\Engines\QpdfEngine;
use Illuminate\Contracts\Validation\Validator;
use Throwable;

class WatermarkRequest extends PdfToolRequest
{
    public function rules(): array
    {
        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
            'overlay' => ['required', 'file', 'mimetypes:application/pdf', 'max:51200'],
        ];
    }

    public function documentIds(): array
    {
        return [$this->input('document_id')];
    }

    protected function checks(Validator $validator): void
    {
        try {
            $overlayPages = app(QpdfEngine::class)->pageCount($this->file('overlay')->getRealPath());
        } catch (Throwable) {
            $overlayPages = -1;
        }

        if ($overlayPages !== $this->pageCount($this->document($this->input('document_id')))) {
            $validator->errors()->add('overlay', __('processing.errors.invalid_options'));
        }
    }

    public function options(): array
    {
        return [];
    }
}
