<?php

namespace App\Pdf\Operations;

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Pdf\Engines\QpdfEngine;
use App\Pdf\Exceptions\ProcessingException;
use App\Pdf\PageRange;
use InvalidArgumentException;

/**
 * Helpers shared by page-based operations.
 */
trait Concerns
{
    protected function pageCount(QpdfEngine $qpdf, Document $document): int
    {
        if ($document->kind === DocumentKind::Image) {
            return 1;
        }

        return $document->page_count ?: $qpdf->pageCount($document->absolutePath());
    }

    /** @return list<int> */
    protected function pages(?string $expression, int $pageCount): array
    {
        if ($expression === null || trim($expression) === '') {
            return range(1, $pageCount);
        }

        try {
            return PageRange::parse($expression, $pageCount);
        } catch (InvalidArgumentException) {
            throw new ProcessingException('invalid_pages');
        }
    }

    /** Output name chosen by the user, or a default. */
    protected function outputName(TaskContext $context, string $defaultKey, array $replace = []): string
    {
        $custom = trim((string) $context->option('output_name', ''));
        if ($custom !== '') {
            $custom = preg_replace('/\.pdf$/i', '', str_replace(['/', '\\'], '-', $custom));

            return mb_substr($custom, 0, 190).'.pdf';
        }

        return $context->name($defaultKey, $replace);
    }
}
