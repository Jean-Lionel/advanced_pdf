<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Content-based checks for uploads. Never trust the client-provided MIME type or extension alone.
 */
class FileInspector
{
    /** Normalised lower-case extension from the client name. */
    public static function extension(UploadedFile $file): string
    {
        return strtolower((string) $file->getClientOriginalExtension());
    }

    /** Whether the file content matches the claimed extension. */
    public static function contentMatchesExtension(UploadedFile $file, string $extension): bool
    {
        $accepted = config("pdf.accepted_types.{$extension}");
        if ($accepted === null) {
            return false;
        }

        $detected = (string) $file->getMimeType(); // finfo on the file content
        if (! in_array($detected, $accepted, true)) {
            return false;
        }

        $head = (string) @file_get_contents($file->getRealPath(), false, null, 0, 1024);

        return match ($extension) {
            'pdf' => str_contains($head, '%PDF-'),
            'docx', 'xlsx', 'pptx' => str_starts_with($head, "PK\x03\x04"),
            'html', 'htm' => str_contains(strtolower($head), '<html') || str_contains(strtolower($head), '<!doctype html'),
            'png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff' => @getimagesize($file->getRealPath()) !== false,
            default => false,
        };
    }

    /**
     * Display name derived from the client file name: no path, no control characters, bounded length.
     */
    public static function displayName(string $clientName): string
    {
        $name = basename(str_replace('\\', '/', $clientName));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name, " .\t");

        if ($name === '') {
            return 'document';
        }

        return mb_substr($name, 0, 200);
    }
}
