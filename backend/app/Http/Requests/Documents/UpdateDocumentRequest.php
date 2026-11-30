<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:200', 'not_regex:/[\\\\\/\x00-\x1F]/'],
            'folder_id' => ['sometimes', 'nullable', 'string', Rule::exists('document_folders', 'id')->where('user_id', $this->user()->id)],
        ];
    }
}
