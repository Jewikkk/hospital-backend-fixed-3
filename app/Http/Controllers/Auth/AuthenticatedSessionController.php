<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuditLogger;
use App\Services\MfaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Password verified. MFA-enrolled users must still pass the second
        // step: park the id in the session, drop the just-created session
        // login, and send them to the challenge. The Login event already
        // fired — the challenge audit makes the trail explicit.
        $user = Auth::guard('web')->user();
        if ($user && MfaService::hasEnabledMfa($user)) {
            $request->session()->put('mfa:pending_user_id', $user->id);
            Auth::guard('web')->logout();
            $request->session()->regenerate();

            AuditLogger::log('Password verified, MFA challenge required', 'Authentication', [
                'email' => $user->email,
                'method' => $user->mfa_method ?? 'totp',
            ], 'Info', 'Success', $user);

            return redirect()->route('mfa.challenge');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget(['mfa:pending_user_id', 'mfa:totp_secret']);
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
