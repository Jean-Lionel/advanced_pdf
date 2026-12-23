<?php

use App\Http\Controllers\Api\SocialAuthController;
use Illuminate\Support\Facades\Route;

// The user interface is the Vue SPA (frontend/). This backend only serves the API.
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => url('/api'),
    'app' => config('app.frontend_url'),
]));

// Full-page navigations to and from Google/GitHub. They need a session even when the browser arrives
// from another site, which stateful API routes do not start. The /api prefix keeps one proxy rule.
Route::prefix('api/auth/{provider}')->whereIn('provider', ['google', 'github'])->middleware('throttle:auth')->group(function () {
    Route::get('redirect', [SocialAuthController::class, 'redirect']);
    Route::get('callback', [SocialAuthController::class, 'callback']);
});
