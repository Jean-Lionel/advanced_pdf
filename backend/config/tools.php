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
        'edit-pdf' => $tool('edit-sign', 3),
        'sign-pdf' => $tool('edit-sign', 4),
        'fill-forms' => $tool('edit-sign', 4),
        'annotate-pdf' => $tool('edit-sign', 3),
        'add-text' => $tool('edit-sign', 3),
        'add-images' => $tool('edit-sign', 3),
        'add-links' => $tool('edit-sign', 3),

        // Organize
        'merge-pdf' => $tool('organize', 2, ['qpdf']),
        'split-pdf' => $tool('organize', 2, ['qpdf']),
        'organize-pages' => $tool('organize', 2, ['qpdf']),
        'extract-pages' => $tool('organize', 2, ['qpdf']),
        'delete-pages' => $tool('organize', 2, ['qpdf']),
        'rotate-pages' => $tool('organize', 2, ['qpdf']),
        'crop-pdf' => $tool('organize', 3),

        // Convert
        'pdf-to-word' => $tool('convert', 5),
        'pdf-to-excel' => $tool('convert', 5),
        'pdf-to-powerpoint' => $tool('convert', 5),
        'pdf-to-jpg' => $tool('convert', 5, ['poppler']),
        'pdf-to-png' => $tool('convert', 5, ['poppler']),
        'pdf-to-text' => $tool('convert', 5, ['poppler']),
        'word-to-pdf' => $tool('convert', 5, ['libreoffice']),
        'excel-to-pdf' => $tool('convert', 5, ['libreoffice']),
        'powerpoint-to-pdf' => $tool('convert', 5, ['libreoffice']),
        'image-to-pdf' => $tool('convert', 5, ['imagemagick']),
        'html-to-pdf' => $tool('convert', 5, ['libreoffice']),

        // Optimize
        'compress-pdf' => $tool('optimize', 2, ['ghostscript']),
        'optimize-pdf' => $tool('optimize', 7, ['qpdf']),
        'repair-pdf' => $tool('optimize', 7, ['qpdf', 'ghostscript']),
        'ocr-pdf' => $tool('optimize', 5, ['ocrmypdf']),
        'flatten-pdf' => $tool('optimize', 6, ['ghostscript']),

        // Security
        'protect-pdf' => $tool('security', 2, ['qpdf']),
        'unlock-pdf' => $tool('security', 6, ['qpdf']),
        'redact-pdf' => $tool('security', 6),
        'add-watermark' => $tool('security', 6),
        'remove-annotations' => $tool('security', 6, ['qpdf']),

        // Other tools
        'add-page-numbers' => $tool('other', 7),
        'header-footer' => $tool('other', 7),
        'resize-pages' => $tool('other', 7, ['ghostscript']),
        'compare-pdf' => $tool('other', 7, ['poppler']),
        'extract-images' => $tool('other', 7, ['poppler']),
        'extract-text' => $tool('other', 7, ['poppler']),
        'edit-metadata' => $tool('other', 7),
        'grayscale-pdf' => $tool('other', 7, ['ghostscript']),
        'create-bookmarks' => $tool('other', 7),
        'bates-numbering' => $tool('other', 7),
        'n-up-pdf' => $tool('other', 7),
    ],
];
