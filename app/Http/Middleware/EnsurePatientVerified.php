<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portal email verification gate.
 *
 * Recovery runs on verified-email reset links, so the address on file
 * must be proven. Unverified accounts are held at the verification
 * notice instead of the dashboard.
 */
class EnsurePatientVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = Auth::guard('patient')->user();

        if ($account && ! $account->hasVerifiedEmail() && ! $request->routeIs('portal.verification.*')) {
            return redirect()->route('portal.verification.notice');
        }

        return $next($request);
    }
}
