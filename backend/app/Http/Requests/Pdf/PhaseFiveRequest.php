<?php

namespace App\Http\Requests\Pdf;

use App\Enums\DocumentKind;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Validation shared by Office, image, text and OCR conversions. */
class PhaseFiveRequest extends PdfToolRequest
{
    public function rules(): array
    {
        $max = $this->route('tool') === 'image-to-pdf' ? 30 : 1;
        $languages = config('pdf.ocr_languages', ['eng', 'fra', 'swa']);
        $languageChoices = [];
        foreach ($languages as $first) {
            $languageChoices[] = $first;
            foreach ($languages as $second) {
                if ($first !== $second) {
                    $languageChoices[] = $first.'+'.$second;
                }
            }
        }
        $languageChoices[] = implode('+', $languages);

        return [
            'document_ids' => ['required', 'array', 'min:1', "max:{$max}"],
            'document_ids.*' => ['required', 'string', $this->ownedDocument()],
            'dpi' => ['sometimes', 'integer', 'between:72,300'],
            'languages' => ['sometimes', 'string', Rule::in(array_unique($languageChoices))],
        ];
    }

    protected function ownedDocument(): Exists
    {
        return Rule::exists('documents', 'id')->where(fn (Builder $query) => $query
            ->where('user_id', $this->user()->id)->whereNull('deleted_at'));
    }

    protected function acceptedKinds(): array
    {
        return match ($this->route('tool')) {
            'image-to-pdf' => [DocumentKind::Image],
            'word-to-pdf' => [DocumentKind::Word],
            'excel-to-pdf' => [DocumentKind::Excel],
            'powerpoint-to-pdf' => [DocumentKind::PowerPoint],
            'html-to-pdf' => [DocumentKind::Other],
            default => [DocumentKind::Pdf],
        };
    }

    public function documentIds(): array
    {
        return array_values($this->input('document_ids', []));
    }

    public function options(): array
    {
        return array_intersect_key($this->validated(), array_flip(['dpi', 'languages']));
    }

    protected function checks(Validator $validator): void
    {
        if (count($this->documentIds()) !== count(array_unique($this->documentIds()))) {
            $validator->errors()->add('document_ids', __('processing.errors.invalid_options'));
        }

        $extensions = match ($this->route('tool')) {
            'word-to-pdf' => ['docx'], 'excel-to-pdf' => ['xlsx'],
            'powerpoint-to-pdf' => ['pptx'], 'html-to-pdf' => ['html', 'htm'],
            'image-to-pdf' => ['png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff'],
            default => null,
        };
        if ($extensions !== null) {
            foreach ($this->documentIds() as $id) {
                $document = $this->document($id);
                if ($document && ! in_array(strtolower($document->extension), $extensions, true)) {
                    $validator->errors()->add('document_ids', __('processing.errors.unsupported_format'));
                    break;
                }
            }
        }
    }
}
