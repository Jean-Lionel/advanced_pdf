<?php

namespace App\Http\Requests\Pdf;

class SinglePdfRequest extends PdfToolRequest
{
    public function rules(): array
    {
        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
        ];
    }

    public function documentIds(): array
    {
        return [$this->input('document_id')];
    }
}
