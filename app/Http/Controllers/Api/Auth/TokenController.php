<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailOtpService;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Issues/revokes Sanctum personal access tokens for machine-to-machine
 * or mobile clients. Kept separate from the web session login so the
 * two auth flows (cookie-based Blade UI vs bearer-token API) don't
 * share code paths that could accidentally weaken either one.
 */
class TokenController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $throttleKey = strtolower($request->string('email')).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many login attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ]);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'email' => ['This account is not active. Contact a System Administrator.'],
            ]);
        }

        // MFA is mandatory: unenrolled API users must enroll via web first.
        // MFA-enrolled users must also pass the second step. Email-method
        // users call POST /api/mfa/send-code first (same credentials) to
        // receive their code, then include it here as `mfa_code`.
        if (! MfaService::hasEnabledMfa($user)) {
            throw ValidationException::withMessages([
                'mfa_code' => ['Multi-factor setup is required. Please enroll MFA via the web app first.'],
            ])->status(428);
        }

        if (MfaService::hasEnabledMfa($user)) {
            $mfaCode = (string) $request->input('mfa_code', '');
            if ($mfaCode === '') {
                throw ValidationException::withMessages([
                    'mfa_code' => ['Multi-factor authentication is required for this account.'],
                ]);
            }
            if (! self::verifyMfaCode($user, $mfaCode)) {
                RateLimiter::hit($throttleKey);
                throw ValidationException::withMessages([
                    'mfa_code' => ['The verification code is not valid.'],
                ]);
            }
        }

        RateLimiter::clear($throttleKey);

        $permissions = User::PERMISSIONS[$user->role] ?? [];
        $accessibleModules = array_keys(array_filter($permissions, fn ($level) => $level !== User::NONE));

        $token = $user->createToken(
            $request->device_name,
            ['module:'.implode(',', $accessibleModules)]
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'role' => $user->role,
            'permissions' => $permissions,
        ]);
    }

    public function destroy(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Token revoked.']);
    }

    /**
     * Pre-auth email-code issuance for MFA-enrolled email-method API users.
     * Same password check as token issuance, throttled identically.
     */
    public function sendCode(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = strtolower($request->string('email')).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many login attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ]);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! MfaService::hasEnabledMfa($user)
            || ($user->mfa_method ?? MfaService::METHOD_TOTP) !== MfaService::METHOD_EMAIL) {
            throw ValidationException::withMessages([
                'email' => ['Unable to send a code for this account.'],
            ]);
        }

        try {
            if (EmailOtpService::issue($user) === null) {
                return response()->json(['message' => 'A code was just sent. Please wait before requesting another.'], 429);
            }
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['message' => 'Verification code sent.']);
    }

    private static function verifyMfaCode(User $user, string $code): bool
    {
        if (preg_match('/^[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}$/', trim($code))) {
            return MfaService::consumeRecoveryCode($user, $code);
        }

        if (($user->mfa_method ?? MfaService::METHOD_TOTP) === MfaService::METHOD_EMAIL) {
            return EmailOtpService::verify($user, $code);
        }

        $secret = MfaService::decryptSecret($user);

        return $secret !== null && TotpService::verify($secret, $code);
    }
}
