<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuditLogger;
use App\Services\EmailOtpService;
use App\Services\MfaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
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

        // Mandatory MFA flow: Admin registers user -> first login -> MFA setup
        // (Profile Security tab) -> MFA verification (challenge) -> role
        // permission check -> dashboard.
        // Password verified. MFA-enrolled users must still pass the second
        // step: park the id in the session, drop the just-created session
        // login, and send them to the challenge.
        $user = Auth::guard('web')->user();
        if ($user && MfaService::hasEnabledMfa($user)) {
            $request->session()->put('mfa:pending_user_id', $user->id);
            Auth::guard('web')->logout();
            $request->session()->regenerate();

            AuditLogger::log('Password verified, MFA challenge required', 'Authentication', [
                'email' => $user->email,
                'method' => $user->mfa_method ?? 'totp',
            ], 'Info', 'Success', $user);

            // Email-method users get their code immediately — no extra
            // "Resend" click needed. Throttled (recent usable code) or
            // mail failure never blocks the challenge; show() retries.
            if (($user->mfa_method ?? '') === MfaService::METHOD_EMAIL) {
                try {
                    $sent = EmailOtpService::issue($user);
                    if ($sent !== null) {
                        return redirect()->route('mfa.challenge')
                            ->with('status', 'A verification code was sent to your email.');
                    }
                } catch (\Throwable $e) {
                    Log::warning('Auto-send MFA code on login failed', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);

                    return redirect()->route('mfa.challenge')
                        ->withErrors(['code' => 'We could not send the verification email. Use Resend code to try again.']);
                }
            }

            return redirect()->route('mfa.challenge');
        }

        $request->session()->regenerate();

        // First login (no MFA yet): force enrollment before any module.
        // EnsureMfaEnrolled middleware keeps them pinned until enabled.
        if ($user && MfaService::requiresMfa($user)) {
            AuditLogger::log('First login, MFA setup required', 'Authentication', [
                'email' => $user->email,
            ], 'Info', 'Success', $user);

            return redirect()->route('profile.edit', ['tab' => 'security'])
                ->with('mfa_status', 'Welcome! Please set up multi-factor authentication to continue.');
        }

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

        // Belt-and-braces for the back-button privacy gap: Chrome, Edge
        // and Firefox wipe the origin's cached content as this response
        // lands. Safari ignores the header and is covered by the no-store
        // response policy plus the session-guard bfcache reload script.
        return redirect('/')->header('Clear-Site-Data', '"cache"');
    }
}
