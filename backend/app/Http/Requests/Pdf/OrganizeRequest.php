<?php

namespace App\Http\Requests\Pdf;

use Illuminate\Contracts\Validation\Validator;

class OrganizeRequest extends PdfToolRequest
{
    public function rules(): array
    {
        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
            'pages' => ['required', 'array', 'min:1', 'max:5000'],
            'pages.*.document_id' => ['nullable', 'string', $this->ownedDocument()],
            'pages.*.page' => ['required_unless:pages.*.blank,true', 'nullable', 'integer', 'min:1'],
            'pages.*.blank' => ['nullable', 'boolean'],
            'pages.*.rotate' => ['nullable', 'integer', 'in:0,90,180,270'],
            'output_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function documentIds(): array
    {
        $ids = [$this->input('document_id')];
        foreach ($this->input('pages', []) as $page) {
            if (! empty($page['document_id'])) {
                $ids[] = $page['document_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    protected function checks(Validator $validator): void
    {
        foreach ($this->input('pages', []) as $i => $page) {
            if (! empty($page['blank'])) {
                continue;
            }
            $document = $this->document($page['document_id'] ?? $this->input('document_id'));
            if ((int) $page['page'] > (int) $this->pageCount($document)) {
                $validator->errors()->add("pages.{$i}.page", __('processing.errors.invalid_pages'));
            }
        }
    }

    public function options(): array
    {
        $data = $this->validated();
        unset($data['document_id']);

        return $data;
    }
}
