<?php

namespace App\Http\Requests\Pdf;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\Crypt;

class PasswordPdfRequest extends PdfToolRequest
{
    public function rules(): array
    {
        $protecting = $this->route('tool') === 'protect-pdf';

        return [
            'document_id' => ['required', 'string', $this->ownedDocument()],
            'password' => ['required', 'string', $protecting ? 'min:8' : 'min:1', 'max:127', 'not_regex:/[\x00-\x1F\x7F]/'],
            'password_confirmation' => $protecting ? ['required', 'same:password'] : ['prohibited'],
        ];
    }

    public function documentIds(): array
    {
        return [$this->input('document_id')];
    }

    public function options(): array
    {
        return ['password_ciphertext' => Crypt::encryptString($this->validated('password'))];
    }

    protected function allowsEncryptedPdf(): bool
    {
        return $this->route('tool') === 'unlock-pdf';
    }

    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator) {
                $password = $this->input('password');
                if (is_string($password) && strlen($password) > 127) {
                    $validator->errors()->add('password', __('validation.max.string', ['attribute' => 'password', 'max' => 127]));
                }
            },
        ];
    }
}
