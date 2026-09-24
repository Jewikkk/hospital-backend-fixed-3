<?php

namespace App\Http\Middleware;

use App\Services\MfaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mandatory MFA gate: Admin registers user -> first login -> MFA setup
 * (Profile Security tab) -> MFA verification (challenge) -> role
 * permission check -> dashboard.
 *
 * When MfaService::requiresMfa() is true (seeded mfa_required_all=1 in
 * prod) and the user hasn't enrolled yet, block every authenticated page
 * except the allowlist (profile, MFA setup, password, logout,
 * verification, notifications) and pin them to Profile Security tab.
 *
 * Missing settings (fresh test DB) mean "not required" so legacy tests
 * without MFA settings keep passing.
 */
class EnsureMfaEnrolled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && MfaService::requiresMfa($user) && ! MfaService::hasEnabledMfa($user->fresh())) {
            if (! $this->isAllowed($request)) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'message' => 'Multi-factor setup is required. Please enroll MFA via the web app first.',
                        'must_setup_mfa' => true,
                    ], 428);
                }

                return redirect()
                    ->route('profile.edit', ['tab' => 'security'])
                    ->with('mfa_status', 'Please set up multi-factor authentication to continue.');
            }
        }

        return $next($request);
    }

    private function isAllowed(Request $request): bool
    {
        // Allowlist: account setup + session teardown + verification.
        if ($request->routeIs([
            'profile.edit', 'profile.update', 'profile.destroy',
            'profile.appearance.update',
            'mfa.*',
            'password.update',
            'logout',
            'verification.*',
            'notifications.live',
            'csp.report',
        ])) {
            return true;
        }

        // Allow POST logout path explicitly (route name covers it).
        return false;
    }
}
