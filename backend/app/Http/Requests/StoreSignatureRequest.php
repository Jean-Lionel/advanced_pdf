<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['typed', 'drawn', 'uploaded'])],
            'font' => ['nullable', 'string', 'max:80'],
            'image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=10,min_height=10,max_width=2400,max_height=1200'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
