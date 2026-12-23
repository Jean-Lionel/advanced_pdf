<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\DocumentDraftController;
use App\Http\Controllers\Api\DocumentVersionController;
use App\Http\Controllers\Api\FolderController;
use App\Http\Controllers\Api\PdfToolController;
use App\Http\Controllers\Api\ProcessingController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SignatureController;
use App\Http\Controllers\Api\SocialAuthController;
use App\Http\Controllers\Api\TagController;
use App\Http\Controllers\Api\ToolController;
use App\Http\Controllers\Api\WorkflowController;
use Illuminate\Support\Facades\Route;

/*
| Authentication (SPA session cookies via Sanctum). Fetch /sanctum/csrf-cookie first.
*/
Route::prefix('auth')->group(function () {
    Route::get('providers', [SocialAuthController::class, 'providers']);
    Route::post('guest', [AuthController::class, 'guest'])->middleware('throttle:guest');

    Route::middleware('throttle:auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('reset-password', [AuthController::class, 'resetPassword']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('user', [AuthController::class, 'user']);
    });
});

// Public: the home page shows the catalogue to everyone.
Route::get('tools', [ToolController::class, 'index'])->middleware('throttle:api');

/*
| Signed, short-lived download links (no session needed).
*/
Route::get('documents/{document}/signed-download', [DocumentController::class, 'signedDownload'])
    ->middleware(['signed:relative', 'throttle:60,1'])
    ->name('documents.signed-download');

/*
| Signed-in users and temporary visitors. 'registered' marks what needs a real account.
*/
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('dashboard', DashboardController::class)->middleware('registered');

    Route::patch('profile', [ProfileController::class, 'update'])->middleware('registered');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->middleware('registered');

    Route::get('signatures', [SignatureController::class, 'index']);
    Route::post('signatures', [SignatureController::class, 'store']);
    Route::get('signatures/{signature}/image', [SignatureController::class, 'image'])->name('signatures.image');
    Route::patch('signatures/{signature}', [SignatureController::class, 'update']);
    Route::put('signatures/{signature}/default', [SignatureController::class, 'makeDefault']);
    Route::delete('signatures/{signature}', [SignatureController::class, 'destroy']);

    Route::post('tools/{slug}/favorite', [ToolController::class, 'toggleFavorite'])->middleware('registered');

    // Documents
    Route::get('documents', [DocumentController::class, 'index']);
    Route::post('documents/upload', [DocumentController::class, 'store'])->middleware('throttle:uploads');
    Route::delete('documents/trash', [DocumentController::class, 'emptyTrash']);

    // These also resolve documents that are in the trash.
    Route::get('documents/{document}', [DocumentController::class, 'show'])->withTrashed();
    Route::post('documents/{document}/restore', [DocumentController::class, 'restore'])->withTrashed();
    Route::delete('documents/{document}/force', [DocumentController::class, 'forceDestroy'])->withTrashed();
    Route::get('documents/{document}/thumbnail', [DocumentController::class, 'thumbnail'])->withTrashed()->name('documents.thumbnail');

    Route::patch('documents/{document}', [DocumentController::class, 'update']);
    Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
    Route::get('documents/{document}/file', [DocumentController::class, 'file'])->name('documents.file');
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::post('documents/{document}/link', [DocumentController::class, 'temporaryLink']);
    Route::post('documents/{document}/opened', [DocumentController::class, 'markOpened']);
    Route::post('documents/{document}/favorite', [DocumentController::class, 'toggleFavorite']);
    Route::put('documents/{document}/tags', [DocumentController::class, 'syncTags'])->middleware('registered');

    // Editor autosave and version history
    Route::get('documents/{document}/draft', [DocumentDraftController::class, 'show']);
    Route::put('documents/{document}/draft', [DocumentDraftController::class, 'update']);
    Route::delete('documents/{document}/draft', [DocumentDraftController::class, 'destroy']);
    Route::get('documents/{document}/versions', [DocumentVersionController::class, 'index']);
    Route::get('documents/{document}/versions/{version}/download', [DocumentVersionController::class, 'download'])->name('documents.versions.download');
    Route::post('documents/{document}/versions/{version}/restore', [DocumentVersionController::class, 'restore']);

    // Folders & tags
    Route::get('folders', [FolderController::class, 'index']);
    Route::post('folders', [FolderController::class, 'store'])->middleware('registered');
    Route::patch('folders/{folder}', [FolderController::class, 'update'])->middleware('registered');
    Route::delete('folders/{folder}', [FolderController::class, 'destroy'])->middleware('registered');

    Route::get('tags', [TagController::class, 'index']);
    Route::delete('tags/{tag}', [TagController::class, 'destroy']);

    // PDF tools: each call queues a processing task (202 Accepted).
    Route::prefix('pdf')->middleware('throttle:pdf-tools')->group(function () {
        Route::post('merge', [PdfToolController::class, 'merge']);
        Route::post('split', [PdfToolController::class, 'split']);
        Route::post('organize', [PdfToolController::class, 'organize']);
        Route::post('compress', [PdfToolController::class, 'compress']);
        Route::post('optimize', [PdfToolController::class, 'optimize']);
        Route::post('repair', [PdfToolController::class, 'repair']);
        Route::post('edit', [PdfToolController::class, 'edit']);
        Route::post('add-watermark', [PdfToolController::class, 'watermark']);
        Route::post('protect-pdf', [PdfToolController::class, 'passwordTool'])->defaults('tool', 'protect-pdf');
        Route::post('unlock-pdf', [PdfToolController::class, 'passwordTool'])->defaults('tool', 'unlock-pdf');
        Route::post('forms', [PdfToolController::class, 'forms']);
        foreach ([
            'pdf-to-word', 'pdf-to-excel', 'pdf-to-powerpoint', 'pdf-to-jpg', 'pdf-to-png', 'pdf-to-text',
            'word-to-pdf', 'excel-to-pdf', 'powerpoint-to-pdf', 'image-to-pdf', 'html-to-pdf', 'ocr-pdf', 'extract-text',
        ] as $conversion) {
            Route::post($conversion, [PdfToolController::class, 'convert'])->defaults('tool', $conversion);
        }
        foreach (['grayscale-pdf', 'extract-images'] as $tool) {
            Route::post($tool, [PdfToolController::class, 'singlePdf'])->defaults('tool', $tool);
        }
        Route::post('{tool}', [PdfToolController::class, 'pages'])->whereIn('tool', ['rotate-pages', 'delete-pages', 'extract-pages']);
    });

    // Processing tasks
    Route::get('processing', [ProcessingController::class, 'index']);
    Route::post('processing/batch', [WorkflowController::class, 'batch'])->middleware(['registered', 'throttle:pdf-tools']);
    Route::get('processing/{task}', [ProcessingController::class, 'show']);
    Route::post('processing/{task}/cancel', [ProcessingController::class, 'cancel']);
    Route::post('processing/{task}/retry', [ProcessingController::class, 'retry'])->middleware('throttle:pdf-tools');
    Route::get('processing/{task}/download', [ProcessingController::class, 'download'])->name('processing.download');

    Route::apiResource('workflows', WorkflowController::class)->except(['show'])->middleware('registered');
    Route::post('workflows/{workflow}/steps/{position}/run', [WorkflowController::class, 'runStep'])
        ->whereNumber('position')->middleware(['registered', 'throttle:pdf-tools']);

    Route::middleware('can:admin')->prefix('admin')->group(function () {
        Route::get('/', [AdminController::class, 'index']);
        Route::patch('users/{user}', [AdminController::class, 'updateUser'])->whereNumber('user');
    });
});
