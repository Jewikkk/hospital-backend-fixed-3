<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idle session timeout for the Patient Portal.
 *
 * Mirrors the staff EnsureSessionTimeout semantics (same
 * idle_session_timeout setting, activity timestamp in the session) but
 * operates on the patient guard and returns to the portal login — the
 * staff middleware checks the default guard and would neither protect
 * nor correctly expire a patient session.
 */
class EnsurePatientSessionTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('patient')->check()) {
            $timeoutMinutes = (int) (\App\Models\Setting::where('setting_key', 'idle_session_timeout')->value('setting_value') ?? 2);
            $lastActivity = $request->session()->get('portal_last_activity');
            $now = time();

            if ($lastActivity && ($now - $lastActivity) > $timeoutMinutes * 60) {
                Auth::guard('patient')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('portal.login')->withErrors([
                    'email' => 'Session expired due to inactivity. Please sign in again.',
                ]);
            }

            $request->session()->put('portal_last_activity', $now);
        }

        return $next($request);
    }
}
