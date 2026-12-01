<?php

namespace App\Http\Requests\Pdf;

use App\Enums\DocumentKind;
use App\Enums\ProcessingStatus;
use App\Models\Document;
use App\Pdf\Engines\QpdfEngine;
use App\Pdf\PageRange;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Throwable;

/**
 * Base request for PDF tools: input documents must belong to the user, be in "My documents"
 * (not trashed), be readable PDFs, and not require a password.
 */
abstract class PdfToolRequest extends FormRequest
{
    /** @var array<string, Document> */
    private array $documentCache = [];

    /** @var array<string, int|null> */
    private array $pageCounts = [];

    /** Tool options to store on the task (validated data by default). */
    public function options(): array
    {
        return $this->validated();
    }

    /** @return list<string> Input document ids; the first is the primary input. */
    abstract public function documentIds(): array;

    /** Extra checks once the basic rules pass. */
    protected function checks(Validator $validator): void {}

    /** @return list<DocumentKind> */
    protected function acceptedKinds(): array
    {
        return [DocumentKind::Pdf];
    }

    protected function allowsEncryptedPdf(): bool
    {
        return false;
    }

    protected function allowsUnreadablePdf(): bool
    {
        return false;
    }

    protected function ownedDocument(): Exists
    {
        return Rule::exists('documents', 'id')
            ->where(fn (Builder $q) => $q->where('user_id', $this->user()->id)->whereNull('deleted_at'));
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->documentIds() as $id) {
                $document = $this->document($id);
                if ($document === null) {
                    $validator->errors()->add('document_id', __('processing.errors.document_missing'));
                } elseif (! in_array($document->kind, $this->acceptedKinds(), true)) {
                    $validator->errors()->add('document_id', __('processing.errors.not_pdf').' ('.$document->name.')');
                } elseif (
                    $document->kind === DocumentKind::Pdf
                    && $this->pageCount($document) === null
                    && ! ($this->allowsEncryptedPdf() && $this->isLocked($document))
                    && ! ($this->allowsUnreadablePdf() && ! $this->isLocked($document))
                ) {
                    $key = $this->isLocked($document) ? 'encrypted' : 'unreadable';
                    $validator->errors()->add('document_id', __("processing.errors.{$key}").' ('.$document->name.')');
                }
            }
            if ($validator->errors()->isEmpty()) {
                $this->checks($validator);
            }
        }];
    }

    public function document(string $id): ?Document
    {
        return $this->documentCache[$id] ??= Document::query()
            ->where('user_id', $this->user()->id)
            ->whereKey($id)
            ->first();
    }

    /** Page count, or null if the PDF cannot be opened without a password or is damaged. */
    public function pageCount(Document $document): ?int
    {
        if ($document->kind === DocumentKind::Image) {
            return 1;
        }
        if (array_key_exists($document->id, $this->pageCounts)) {
            return $this->pageCounts[$document->id];
        }
        if ($this->isLocked($document) || $document->status === ProcessingStatus::Failed) {
            return $this->pageCounts[$document->id] = null;
        }
        if ($document->page_count) {
            return $this->pageCounts[$document->id] = $document->page_count;
        }

        // Not inspected yet (just uploaded): ask qpdf directly.
        try {
            $qpdf = app(QpdfEngine::class);

            return $this->pageCounts[$document->id] = $qpdf->requiresPassword($document->absolutePath())
                ? null
                : $qpdf->pageCount($document->absolutePath());
        } catch (Throwable) {
            return $this->pageCounts[$document->id] = null;
        }
    }

    protected function isLocked(Document $document): bool
    {
        return (bool) data_get($document->metadata, 'pdf.encrypted') && ! $document->page_count;
    }

    /** Adds an error if $expression is not a valid page selection for the document. */
    protected function checkPages(Validator $validator, string $field, ?string $expression, Document $document): void
    {
        if ($expression === null || trim($expression) === '') {
            return;
        }
        $count = (int) $this->pageCount($document);
        if (! PageRange::isValid($expression, $count)) {
            $validator->errors()->add($field, __('processing.invalid_pages_detail', ['count' => $count]));
        }
    }
}
