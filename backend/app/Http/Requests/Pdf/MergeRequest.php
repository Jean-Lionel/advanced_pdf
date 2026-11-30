<?php

namespace App\Http\Requests\Pdf;

use App\Enums\DocumentKind;
use Illuminate\Contracts\Validation\Validator;

class MergeRequest extends PdfToolRequest
{
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:2', 'max:50'],
            'files.*.document_id' => ['required', 'string', $this->ownedDocument()],
            'files.*.pages' => ['nullable', 'string', 'max:500'],
            'files.*.rotate' => ['nullable', 'integer', 'in:0,90,180,270'],
            'cover_title' => ['nullable', 'string', 'max:120'],
            'output_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    protected function acceptedKinds(): array
    {
        return [DocumentKind::Pdf, DocumentKind::Image];
    }

    public function documentIds(): array
    {
        return array_column($this->input('files', []), 'document_id');
    }

    protected function checks(Validator $validator): void
    {
        foreach ($this->input('files', []) as $i => $file) {
            $this->checkPages($validator, "files.{$i}.pages", $file['pages'] ?? null, $this->document($file['document_id']));
        }
    }
}
