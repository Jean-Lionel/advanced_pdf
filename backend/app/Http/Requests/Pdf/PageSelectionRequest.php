<?php

namespace App\Http\Requests\Pdf;

use App\Pdf\PageRange;
use Illuminate\Contracts\Validation\Validator;

/**
 * Single document + page selection: rotate-pages, delete-pages, extract-pages.
 */
class PageSelectionRequest extends PdfToolRequest
{
    public function rules(): array
    {
        $tool = $this->route('tool');

        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
            // Rotation defaults to every page; deleting and extracting need an explicit selection.
            'pages' => [$tool === 'rotate-pages' ? 'nullable' : 'required', 'string', 'max:2000'],
            'angle' => [$tool === 'rotate-pages' ? 'required' : 'prohibited', 'integer', 'in:90,180,270'],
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
        $this->checkPages($validator, 'pages', $this->input('pages'), $document);

        if ($this->route('tool') === 'delete-pages' && $validator->errors()->isEmpty()) {
            $count = (int) $this->pageCount($document);
            $selected = array_unique(PageRange::parse($this->input('pages'), $count));
            if (count($selected) >= $count) {
                $validator->errors()->add('pages', __('processing.errors.cannot_delete_all'));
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
