<?php

$mb = 1024 * 1024;

return [

    /*
    | Storage disk for user documents. Must be a private disk.
    */
    'disk' => env('PDF_STORAGE_DISK', 'local'),

    'upload_max_bytes' => (int) env('PDF_UPLOAD_MAX_MB', 100) * $mb,

    'trash_retention_days' => (int) env('PDF_TRASH_RETENTION_DAYS', 30),

    /*
    | Accepted uploads: extension => list of accepted MIME types (detected from content, not the client).
    */
    'accepted_types' => [
        'pdf' => ['application/pdf', 'application/x-pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
        'tif' => ['image/tiff'],
        'tiff' => ['image/tiff'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'html' => ['text/html', 'text/plain'],
        'htm' => ['text/html', 'text/plain'],
    ],

    /*
    | Plans. Payment is out of scope for the MVP; limits are enforced from these values.
    */
    'plans' => [
        'free' => [
            'storage_quota_bytes' => (int) env('PDF_QUOTA_FREE_MB', 1024) * $mb,
            'max_file_size_bytes' => 50 * $mb,
            'daily_task_limit' => 50,
        ],
        'premium' => [
            'storage_quota_bytes' => (int) env('PDF_QUOTA_PREMIUM_MB', 20480) * $mb,
            'max_file_size_bytes' => 200 * $mb,
            'daily_task_limit' => null,
        ],
        'enterprise' => [
            'storage_quota_bytes' => (int) env('PDF_QUOTA_ENTERPRISE_MB', 204800) * $mb,
            'max_file_size_bytes' => 500 * $mb,
            'daily_task_limit' => null,
        ],
    ],

    'thumbnail_width' => 360,

    'process_timeout' => (int) env('PDF_PROCESS_TIMEOUT', 120),

    'ocr_languages' => array_values(array_filter(array_map('trim', explode(',', (string) env('PDF_OCR_LANGUAGES', 'eng,fra,swa'))))),

    /*
    | External processing binaries. See `php artisan pdf:doctor`.
    */
    'binaries' => [
        'pdfinfo' => env('PDF_BIN_PDFINFO', 'pdfinfo'),
        'pdftoppm' => env('PDF_BIN_PDFTOPPM', 'pdftoppm'),
        'pdftotext' => env('PDF_BIN_PDFTOTEXT', 'pdftotext'),
        'pdfimages' => env('PDF_BIN_PDFIMAGES', 'pdfimages'),
        'tesseract' => env('PDF_BIN_TESSERACT', 'tesseract'),
        'qpdf' => env('PDF_BIN_QPDF', 'qpdf'),
        'ghostscript' => env('PDF_BIN_GHOSTSCRIPT', PHP_OS_FAMILY === 'Windows' ? 'gswin64c' : 'gs'),
        'libreoffice' => env('PDF_BIN_LIBREOFFICE', 'soffice'),
        'ocrmypdf' => env('PDF_BIN_OCRMYPDF', 'ocrmypdf'),
        'imagemagick' => env('PDF_BIN_IMAGEMAGICK', PHP_OS_FAMILY === 'Windows' ? 'magick' : 'convert'),
    ],
];
