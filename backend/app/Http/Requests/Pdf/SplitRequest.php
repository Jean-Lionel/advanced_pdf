<?php

namespace App\Http\Requests\Pdf;

use App\Pdf\PageRange;
use Illuminate\Contracts\Validation\Validator;

class SplitRequest extends PdfToolRequest
{
    public function rules(): array
    {
        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
            'mode' => ['required', 'in:every_page,every_n,ranges,after,size'],
            'n' => ['required_if:mode,every_n', 'integer', 'min:1', 'max:5000'],
            'ranges' => ['required_if:mode,ranges', 'array', 'min:1', 'max:500'],
            'ranges.*' => ['string', 'max:200'],
            'after' => ['required_if:mode,after', 'nullable', 'string', 'max:500'],
            'max_size_mb' => ['required_if:mode,size', 'numeric', 'min:0.1', 'max:2000'],
        ];
    }

    public function documentIds(): array
    {
        return [$this->input('document_id')];
    }

    protected function checks(Validator $validator): void
    {
        $document = $this->document($this->input('document_id'));
        $count = (int) $this->pageCount($document);

        if ($this->input('mode') === 'ranges') {
            foreach ($this->input('ranges', []) as $i => $range) {
                $this->checkPages($validator, "ranges.{$i}", $range, $document);
            }
        }
        if ($this->input('mode') === 'after') {
            $this->checkPages($validator, 'after', $this->input('after'), $document);
        }
        if (in_array($this->input('mode'), ['every_page', 'every_n', 'after'], true) && $count < 2) {
            $validator->errors()->add('mode', __('processing.single_page'));
        }
    }

    public function options(): array
    {
        $data = $this->validated();
        unset($data['document_id']);

        return $data;
    }
}
