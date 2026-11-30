<?php

use Illuminate\Support\Facades\Route;

// The user interface is the Vue SPA (frontend/). This backend only serves the API.
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => url('/api'),
    'app' => config('app.frontend_url'),
]));
