<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user can authenticate (correct email + password) while still being
 * 'Pending' (fresh self-registration awaiting admin review) or 'Locked'.
 * Without this check, login alone was enough to start browsing modules —
 * this stops that and sends them to a holding page instead.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($user->hr3_monitor_only || ! $user->isActive()) && ! $request->routeIs('account.pending')) {
            // Monitor-only records (pulled HR3 accounts) never authenticate
            // into HIMS at any status — their login lives on HR3; HIMS
            // only mirrors/controls that account's HR3 lock state.
            $message = $user->hr3_monitor_only
                ? 'This is a monitor-only account synced from HR3. Please log in to HR3 directly.'
                : ($user->status === 'Pending'
                    ? 'Your account is awaiting administrator approval.'
                    : 'Your account has been locked. Contact a System Administrator.');

            // Stateful (web) requests get the session killed and a redirect to
            // the login screen. Stateless API requests (Sanctum tokens) have
            // no session to invalidate — calling $request->session() there
            // used to throw "Session store not set on request" and turn the
            // denial into a 500 instead of a clean 403.
            if (! $request->hasSession()) {
                return response()->json(['message' => $message], 403);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => $message,
            ]);
        }

        return $next($request);
    }
}
