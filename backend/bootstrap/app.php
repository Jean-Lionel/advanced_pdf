<?php

use App\Http\Middleware\EnsureRegistered;
use App\Http\Middleware\KeepGuestAlive;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First-party SPA authentication with session cookies + CSRF protection.
        $middleware->statefulApi();
        $middleware->api(append: [SetLocale::class, KeepGuestAlive::class]);
        $middleware->alias(['registered' => EnsureRegistered::class]);
        // Only the visitor's IP is taken from the proxies listed in config/trustedproxy.php.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR);

        // API clients get JSON 401s instead of a redirect to a login page.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : config('app.frontend_url').'/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API routes always answer in JSON. In production (APP_DEBUG=false) Laravel already
        // replaces 5xx messages with a generic "Server Error"; details stay in the logs.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
