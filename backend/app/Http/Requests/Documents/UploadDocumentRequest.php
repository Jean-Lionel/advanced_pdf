<?php

namespace App\Http\Requests\Documents;

use App\Models\DocumentFolder;
use App\Support\FileInspector;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UploadDocumentRequest extends FormRequest
{
    public function rules(): array
    {
        $maxKb = (int) floor($this->user()->maxFileSizeBytes() / 1024);

        return [
            'file' => ['required', 'file', "max:{$maxKb}", 'extensions:'.implode(',', array_keys(config('pdf.accepted_types')))],
            'folder_id' => ['nullable', 'string', Rule::exists('document_folders', 'id')->where('user_id', $this->user()->id)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('file')) {
                    return;
                }
                $file = $this->file('file');
                if (! FileInspector::contentMatchesExtension($file, FileInspector::extension($file))) {
                    $validator->errors()->add('file', __('documents.content_mismatch'));
                }
            },
        ];
    }

    public function folder(): ?DocumentFolder
    {
        $id = $this->validated('folder_id');

        return $id ? DocumentFolder::find($id) : null;
    }
}
