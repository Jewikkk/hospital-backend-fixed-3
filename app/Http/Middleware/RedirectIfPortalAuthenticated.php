<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portal guest gate.
 *
 * A signed-in patient visiting sign-in/registration is sent to their
 * dashboard (or the waiting room when still unverified/unlinked), never
 * to the staff default the stock `guest` middleware would use.
 */
class RedirectIfPortalAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('patient')->check()) {
            return redirect()->route('portal.dashboard');
        }

        return $next($request);
    }
}
