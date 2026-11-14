<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\EmailOtpService;
use App\Services\MfaService;
use App\Services\TotpService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * MFA enrollment, embedded in the user's Profile page (see
 * profile.partials.mfa-form). Every role — admins included — chooses
 * TOTP (authenticator app) or email (Gmail OTP) codes per the global
 * `mfa_allowed_methods` setting. Recovery codes are issued at
 * enrollment and shown once.
 *
 * Validation errors use the `mfa` bag and notices the `mfa_status` flash
 * key so sibling profile forms never cross-display messages here.
 */
class MfaSetupController extends Controller
{
    public const PENDING_TTL_MINUTES = 15;

    /** Start TOTP enrollment: generate a secret and show the QR code. */
    public function setupTotp(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! in_array(MfaService::METHOD_TOTP, MfaService::allowedMethodsFor($user), true)) {
            abort(403, 'Authenticator-app MFA is not available for your role.');
        }

        // Switching method while enrolled requires proving the password.
        if (MfaService::hasEnabledMfa($user)) {
            $request->validateWithBag('mfa', ['password' => ['required', 'current_password']]);
        }

        $request->session()->put('mfa:totp_secret', TotpService::generateSecret());
        $request->session()->put('mfa:totp_secret_at', now()->toIso8601String());

        return redirect()->route('profile.edit', ['tab' => 'security']);
    }

    /** Confirm TOTP enrollment by proving possession of the secret. */
    public function confirmTotp(Request $request): RedirectResponse
    {
        $request->validateWithBag('mfa', ['code' => ['required', 'string', 'size:6']]);

        $secret = $request->session()->get('mfa:totp_secret');
        if (! is_string($secret) || $secret === '') {
            return back()->withErrors(['code' => 'Enrollment expired. Please start again.'], 'mfa');
        }

        // Pending secrets expire after TTL so abandoned setups don't linger.
        try {
            $issuedAt = $request->session()->get('mfa:totp_secret_at');
            if (is_string($issuedAt) && now()->diffInMinutes(Carbon::parse($issuedAt)) > self::PENDING_TTL_MINUTES) {
                $request->session()->forget(['mfa:totp_secret', 'mfa:totp_secret_at']);

                return back()->withErrors(['code' => 'Enrollment expired. Please start again.'], 'mfa');
            }
        } catch (\Throwable) {
            // If timestamp unparseable, fall through to normal verification.
        }

        if (! TotpService::verify($secret, $request->string('code')->toString())) {
            AuditLogger::log('Failed MFA enrollment confirmation', 'Security', [
                'method' => 'totp',
            ], 'Warning', 'Failed', $request->user());

            return back()->withErrors(['code' => 'That code is not valid. Check your authenticator app time and try again.'], 'mfa');
        }

        $codes = MfaService::enableTotp($request->user(), $secret);
        $request->session()->forget(['mfa:totp_secret', 'mfa:totp_secret_at']);
        $request->session()->put('mfa:verified_at', now()->toIso8601String());
        $request->session()->flash('mfa:fresh_codes', $codes);

        return redirect()->route('profile.edit', ['tab' => 'security'])->with('mfa_status', 'Authenticator-app MFA is now enabled. Save your recovery codes.');
    }

    /** Send an email OTP to confirm email-method enrollment. */
    public function sendEmailCode(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! in_array(MfaService::METHOD_EMAIL, MfaService::allowedMethodsFor($user), true)) {
            abort(403, 'Email-code MFA is not available for your role. Administrators must use an authenticator app.');
        }

        if (MfaService::hasEnabledMfa($user)) {
            $request->validateWithBag('mfa', ['password' => ['required', 'current_password']]);
        }

        try {
            if (EmailOtpService::issue($user) === null) {
                return back()->withErrors(['code' => 'A code was just sent. Please wait a minute before requesting another.'], 'mfa');
            }
        } catch (\RuntimeException $e) {
            return back()->withErrors(['code' => $e->getMessage()], 'mfa');
        }

        return back()->with('mfa_status', 'A verification code was sent to your email.');
    }

    /** Confirm email-method enrollment with the emailed code. */
    public function confirmEmail(Request $request): RedirectResponse
    {
        $request->validateWithBag('mfa', ['code' => ['required', 'string', 'size:6']]);

        $user = $request->user();
        if (! in_array(MfaService::METHOD_EMAIL, MfaService::allowedMethodsFor($user), true)) {
            abort(403, 'Email-code MFA is not available for your role.');
        }

        if (! EmailOtpService::verify($user, $request->string('code')->toString())) {
            return back()->withErrors(['code' => 'That code is not valid or has expired.'], 'mfa');
        }

        $codes = MfaService::enableEmail($user);
        $request->session()->put('mfa:verified_at', now()->toIso8601String());
        $request->session()->flash('mfa:fresh_codes', $codes);

        return redirect()->route('profile.edit', ['tab' => 'security'])->with('mfa_status', 'Email-code MFA is now enabled. Save your recovery codes.');
    }

    /** Regenerate recovery codes (requires current password). */
    public function regenerateCodes(Request $request): RedirectResponse
    {
        $request->validateWithBag('mfa', ['password' => ['required', 'current_password']]);

        $codes = MfaService::regenerateRecoveryCodes($request->user());
        $request->session()->flash('mfa:fresh_codes', $codes);

        return redirect()->route('profile.edit', ['tab' => 'security'])->with('mfa_status', 'New recovery codes generated. The old ones no longer work.');
    }

    /** Disable MFA (requires current password). User must re-enroll (mandatory). */
    public function disable(Request $request): RedirectResponse
    {
        $request->validateWithBag('mfa', ['password' => ['required', 'current_password']]);

        MfaService::resetFor($request->user(), $request->user());
        $request->session()->forget(['mfa:totp_secret', 'mfa:totp_secret_at', 'mfa:verified_at']);

        return redirect()->route('profile.edit', ['tab' => 'security'])->with('mfa_status', 'MFA was disabled. Please enroll again to continue using the system.');
    }
}
