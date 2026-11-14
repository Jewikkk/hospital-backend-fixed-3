<?php

namespace App\Http\Middleware;

use App\Models\PatientAccount;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portal counterpart of EnsureUserIsActive.
 *
 * Locked patient accounts are signed out of the patient guard and sent
 * back to the portal login. Pending accounts are NOT logged out here —
 * they have their own waiting room (portal.pending) via EnsurePatientLinked.
 */
class EnsurePatientIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = Auth::guard('patient')->user();

        if ($account && $account->status === PatientAccount::STATUS_LOCKED) {
            Auth::guard('patient')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('portal.login')->withErrors([
                'email' => 'Your portal account has been locked. Please contact the hospital.',
            ]);
        }

        return $next($request);
    }
}
