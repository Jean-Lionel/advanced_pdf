<?php

/*
|--------------------------------------------------------------------------
| Advanced PDF tool catalogue
|--------------------------------------------------------------------------
|
| Single source of truth for the tools shown in the UI.
|
| - implemented: true only once the tool processes real files end to end.
|   Tools that are not implemented are shown as "coming soon" and cannot be opened.
| - engines: engines (see App\Pdf\EngineRegistry) the tool needs. If one is missing on
|   the server, the tool is reported as "unavailable".
| - phase: roadmap phase in docs/ARCHITECTURE.md.
| - Names and descriptions are translated on the frontend (key = slug).
|
*/

$tool = fn (string $category, int $phase, array $engines = [], bool $implemented = false) => compact('category', 'phase', 'engines', 'implemented');

return [
    'categories' => ['edit-sign', 'organize', 'convert', 'optimize', 'security', 'other'],

    'disabled' => array_filter(explode(',', (string) env('PDF_DISABLED_TOOLS', ''))),

    'tools' => [
        // Edit & Sign
        'edit-pdf' => $tool('edit-sign', 3, ['qpdf'], implemented: true),
        'sign-pdf' => $tool('edit-sign', 4, ['qpdf'], implemented: true),
        'fill-forms' => $tool('edit-sign', 4, ['qpdf'], implemented: true),
        'annotate-pdf' => $tool('edit-sign', 3, ['qpdf'], implemented: true),
        'add-text' => $tool('edit-sign', 3, ['qpdf'], implemented: true),
        'add-images' => $tool('edit-sign', 3, ['qpdf'], implemented: true),
        'add-links' => $tool('edit-sign', 4, ['qpdf'], implemented: true),

        // Organize
        'merge-pdf' => $tool('organize', 2, ['qpdf'], implemented: true),
        'split-pdf' => $tool('organize', 2, ['qpdf'], implemented: true),
        'organize-pages' => $tool('organize', 2, ['qpdf'], implemented: true),
        'extract-pages' => $tool('organize', 2, ['qpdf'], implemented: true),
        'delete-pages' => $tool('organize', 2, ['qpdf'], implemented: true),
        'rotate-pages' => $tool('organize', 2, ['qpdf'], implemented: true),
        'crop-pdf' => $tool('organize', 7, implemented: true),

        // Convert
        'pdf-to-word' => $tool('convert', 5, ['libreoffice'], implemented: true),
        'pdf-to-excel' => $tool('convert', 5, ['poppler'], implemented: true),
        'pdf-to-powerpoint' => $tool('convert', 5, ['poppler'], implemented: true),
        'pdf-to-jpg' => $tool('convert', 5, ['poppler'], implemented: true),
        'pdf-to-png' => $tool('convert', 5, ['poppler'], implemented: true),
        'pdf-to-text' => $tool('convert', 5, ['poppler'], implemented: true),
        'word-to-pdf' => $tool('convert', 5, ['libreoffice'], implemented: true),
        'excel-to-pdf' => $tool('convert', 5, ['libreoffice'], implemented: true),
        'powerpoint-to-pdf' => $tool('convert', 5, ['libreoffice'], implemented: true),
        'image-to-pdf' => $tool('convert', 5, ['imagemagick', 'qpdf'], implemented: true),
        'html-to-pdf' => $tool('convert', 5, ['libreoffice'], implemented: true),

        // Optimize
        'compress-pdf' => $tool('optimize', 2, ['ghostscript', 'qpdf'], implemented: true),
        'optimize-pdf' => $tool('optimize', 7, ['qpdf'], implemented: true),
        'repair-pdf' => $tool('optimize', 7, ['qpdf'], implemented: true),
        'ocr-pdf' => $tool('optimize', 5, ['ocrmypdf'], implemented: true),
        'flatten-pdf' => $tool('optimize', 6, implemented: true),

        // Security
        'protect-pdf' => $tool('security', 6, ['qpdf'], implemented: true),
        'unlock-pdf' => $tool('security', 6, ['qpdf'], implemented: true),
        'redact-pdf' => $tool('security', 6, implemented: true),
        'add-watermark' => $tool('security', 6, ['qpdf'], implemented: true),
        'remove-annotations' => $tool('security', 6, implemented: true),

        // Other tools
        'add-page-numbers' => $tool('other', 7, implemented: true),
        'header-footer' => $tool('other', 7, implemented: true),
        'resize-pages' => $tool('other', 7, implemented: true),
        'compare-pdf' => $tool('other', 7, implemented: true),
        'extract-images' => $tool('other', 7, ['poppler'], implemented: true),
        'extract-text' => $tool('other', 7, ['poppler'], implemented: true),
        'edit-metadata' => $tool('other', 7, implemented: true),
        'grayscale-pdf' => $tool('other', 7, ['ghostscript'], implemented: true),
        'create-bookmarks' => $tool('other', 7, implemented: true),
        'bates-numbering' => $tool('other', 7, implemented: true),
        'n-up-pdf' => $tool('other', 7, implemented: true),
    ],
];
