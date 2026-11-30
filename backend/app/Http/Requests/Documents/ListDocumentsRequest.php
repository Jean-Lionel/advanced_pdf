<?php

namespace App\Http\Requests\Documents;

use App\Enums\DocumentKind;
use App\Services\DocumentSearch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListDocumentsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'kind' => ['nullable', Rule::in(DocumentKind::values())],
            'folder' => ['nullable', 'string', 'max:26'],
            'tag' => ['nullable', 'integer'],
            'favorites' => ['nullable', 'boolean'],
            'trashed' => ['nullable', 'boolean'],
            'recent' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sort' => ['nullable', Rule::in(DocumentSearch::SORTS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
