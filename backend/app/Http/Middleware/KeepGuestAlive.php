<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pushes back a visitor's expiry while they are working (at most one write every 5 minutes). */
class KeepGuestAlive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->isGuest() && $user->guest_expires_at->lt(User::nextGuestExpiry()->subMinutes(5))) {
            $user->forceFill(['guest_expires_at' => User::nextGuestExpiry()])->save();
        }

        return $next($request);
    }
}
