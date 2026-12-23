<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rejects temporary visitors on features that need a real account. */
class EnsureRegistered
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->isGuest() ?? true, 403, __('auth.account_required'));

        return $next($request);
    }
}
