<?php

namespace App\Http\Requests\Pdf;

class CompressRequest extends PdfToolRequest
{
    public function rules(): array
    {
        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
            'level' => ['required', 'in:low,recommended,strong,custom'],
            'dpi' => ['nullable', 'integer', 'min:36', 'max:600'],
            'quality' => ['nullable', 'integer', 'min:10', 'max:95'],
            'grayscale' => ['nullable', 'boolean'],
            'strip_metadata' => ['nullable', 'boolean'],
        ];
    }

    public function documentIds(): array
    {
        return [$this->input('document_id')];
    }

    public function options(): array
    {
        $data = $this->validated();
        unset($data['document_id']);

        return $data;
    }
}
