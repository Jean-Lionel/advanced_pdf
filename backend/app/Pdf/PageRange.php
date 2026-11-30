<?php

namespace App\Pdf;

use InvalidArgumentException;

/**
 * Parses human page selections such as "1-3, 5, 8-end" into page numbers.
 *
 * Accepted tokens (comma or space separated): N, N-M (descending allowed), N-end / N-z / N-last / N-fin,
 * "end" / "last" / "fin" / "z" alone. Pages are 1-based and must exist in the document.
 */
final class PageRange
{
    /** @return list<int> */
    public static function parse(string $expression, int $pageCount): array
    {
        $expression = strtolower(trim($expression));
        if ($expression === '') {
            throw new InvalidArgumentException('empty');
        }

        $pages = [];
        foreach (preg_split('/[\s,;]+/', $expression, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            if (! preg_match('/^(\d+|z|end|last|fin)(?:-(\d+|z|end|last|fin))?$/', $token, $m)) {
                throw new InvalidArgumentException("invalid token [{$token}]");
            }
            $from = self::number($m[1], $pageCount);
            $to = isset($m[2]) ? self::number($m[2], $pageCount) : $from;

            foreach (range($from, $to) as $page) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    /** Whether the expression is valid for the given page count. */
    public static function isValid(string $expression, int $pageCount): bool
    {
        try {
            self::parse($expression, $pageCount);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * qpdf page-range syntax for a list of pages, compressing ascending runs ("1-3,7,9-10").
     *
     * @param  list<int>  $pages
     */
    public static function toQpdf(array $pages): string
    {
        $parts = [];
        $count = count($pages);
        for ($i = 0; $i < $count; $i++) {
            $start = $pages[$i];
            while ($i + 1 < $count && $pages[$i + 1] === $pages[$i] + 1) {
                $i++;
            }
            $parts[] = $start === $pages[$i] ? (string) $start : "{$start}-{$pages[$i]}";
        }

        return implode(',', $parts);
    }

    private static function number(string $token, int $pageCount): int
    {
        $page = in_array($token, ['z', 'end', 'last', 'fin'], true) ? $pageCount : (int) $token;
        if ($page < 1 || $page > $pageCount) {
            throw new InvalidArgumentException("page {$page} out of range 1-{$pageCount}");
        }

        return $page;
    }
}
