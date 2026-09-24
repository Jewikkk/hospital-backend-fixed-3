<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EmailOtpService;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Second step of login for MFA-enrolled users. The password has already
 * been verified (AuthenticatedSessionController stashed the user id in
 * `mfa:pending_user_id` and logged the session out); this step verifies
 * the enrolled method (TOTP or email code) or a recovery code, then
 * creates the real session.
 */
class MfaChallengeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $method = $user->mfa_method ?? MfaService::METHOD_TOTP;
        $mailError = null;
        $autoSent = false;

        // Guarantee an inbox code exists the moment the challenge renders:
        // login already auto-sends, but direct GETs / expired codes /
        // mail hiccups land here with nothing usable — issue on demand.
        // Throttle (recent usable code) simply reuses the inbox code.
        if ($method === MfaService::METHOD_EMAIL) {
            $latest = \App\Models\MfaEmailCode::where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->latest('id')
                ->first();
            if (! $latest || ! $latest->isUsable()) {
                try {
                    $autoSent = EmailOtpService::issue($user) !== null;
                } catch (\RuntimeException $e) {
                    $mailError = $e->getMessage();
                } catch (\Throwable $e) {
                    $mailError = 'We could not send the verification email. Use Resend code to try again.';
                }
            }
        }

        return view('mfa.challenge', [
            'email' => $user->email,
            'method' => $method,
            'maskedEmail' => self::maskEmail($user->email),
            'autoSent' => $autoSent,
            'mailError' => $mailError,
        ]);
    }

    /** Resend the email code (email-enrolled users only). */
    public function sendCode(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login');
        }
        if (($user->mfa_method ?? '') !== MfaService::METHOD_EMAIL) {
            return back()->withErrors(['code' => 'Email codes are not enabled for this account.']);
        }

        try {
            if (EmailOtpService::issue($user) === null) {
                return back()->withErrors(['code' => 'A code was just sent. Please wait a minute before requesting another.']);
            }
        } catch (\RuntimeException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        return back()->with('status', 'A new verification code was sent to your email.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $request->validate(['code' => ['required', 'string', 'max:16']]);

        $throttleKey = 'mfa-challenge:'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors(['code' => "Too many attempts. Try again in {$seconds} seconds."]);
        }

        $code = $request->string('code')->toString();
        $ok = $this->verifyCode($user, $code);

        if (! $ok) {
            RateLimiter::hit($throttleKey, 300);
            AuditLogger::log('Failed MFA challenge', 'Security', [], 'Warning', 'Failed', $user);

            return back()->withErrors(['code' => 'That code is not valid.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->forget('mfa:pending_user_id');

        Auth::guard('web')->loginUsingId($user->id);
        $request->session()->regenerate();
        $request->session()->put('mfa:verified_at', now()->toIso8601String());

        AuditLogger::log('Passed MFA challenge', 'Security', [
            'method' => $user->mfa_method ?? 'totp',
        ], 'Info', 'Success', $user);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function verifyCode(User $user, string $code): bool
    {
        // Recovery codes work for every method (XXXX-XXXX-XXXX).
        if (preg_match('/^[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}$/', trim($code))) {
            return MfaService::consumeRecoveryCode($user, $code);
        }

        if (($user->mfa_method ?? MfaService::METHOD_TOTP) === MfaService::METHOD_EMAIL) {
            return EmailOtpService::verify($user, $code);
        }

        $secret = MfaService::decryptSecret($user);
        if ($secret === null) {
            return false;
        }

        return TotpService::verify($secret, $code);
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get('mfa:pending_user_id');
        if (! is_numeric($id)) {
            return null;
        }

        $user = User::find($id);
        if (! $user || ! MfaService::hasEnabledMfa($user)) {
            $request->session()->forget('mfa:pending_user_id');

            return null;
        }

        return $user;
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return 'your email';
        }
        $name = $parts[0];
        $shown = strlen($name) <= 2 ? str_repeat('*', strlen($name)) : $name[0].str_repeat('*', strlen($name) - 2).substr($name, -1);

        return $shown.'@'.$parts[1];
    }
}
