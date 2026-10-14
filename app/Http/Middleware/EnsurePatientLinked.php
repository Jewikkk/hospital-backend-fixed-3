<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Record-access gate for the Patient Portal.
 *
 * A portal account sees clinical and billing rows only when Active AND
 * linked to exactly one verified patient record. Anything else (Pending
 * verification, missing link) is redirected to the waiting room — which
 * itself requires only authentication, so no one is ever locked out of
 * an explanation of their own status.
 */
class EnsurePatientLinked
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = Auth::guard('patient')->user();

        if (! $account) {
            return redirect()->route('portal.login');
        }

        if (! $account->canAccessRecords() && ! $request->routeIs('portal.pending')) {
            return redirect()->route('portal.pending');
        }

        return $next($request);
    }
}
