<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the response language: the X-Locale header sent by the SPA, then the user's
 * preference, then the browser's Accept-Language, then the app default.
 */
class SetLocale
{
    private const SUPPORTED = ['fr', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $candidates = [
            $request->header('X-Locale'),
            $request->user()?->locale,
            $request->getPreferredLanguage(self::SUPPORTED),
        ];

        foreach ($candidates as $locale) {
            if (in_array($locale, self::SUPPORTED, true)) {
                app()->setLocale($locale);
                break;
            }
        }

        return $next($request);
    }
}
