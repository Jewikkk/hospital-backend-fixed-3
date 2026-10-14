<?php

namespace App\Http\Requests\Portal;

use App\Models\PatientAccount;
use App\Models\Setting;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Portal login credential check.
 *
 * Mirrors the staff LoginRequest shape: email+IP failure counting against
 * max_login_attempts, generic failure message (no account-enumeration
 * oracle), cleared counter on success, session-only login (no remember).
 * Authenticates against the patient guard only.
 */
class PortalLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /** @throws ValidationException */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::guard('patient')->attempt($this->only('email', 'password'), false)) {
            $lockoutMinutes = (int) (Setting::where('setting_key', 'account_lockout_duration')->value('setting_value') ?? 30);
            RateLimiter::hit($this->throttleKey(), $lockoutMinutes * 60);

            throw ValidationException::withMessages([
                'email' => $this->failedAttemptMessage(),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    private function failedAttemptMessage(): string
    {
        $email = (string) $this->string('email');
        $password = (string) $this->string('password');

        // Same honesty rule as staff login: an archived/locked account with
        // the right password is told the real cause; anything else stays
        // generic so addresses cannot be probed.
        if ($email !== '' && $password !== '') {
            $account = PatientAccount::where('email', $email)->first();

            if ($account && $account->status === PatientAccount::STATUS_LOCKED
                && Hash::check($password, (string) $account->password)) {
                return 'This portal account has been locked. Please contact the hospital.';
            }
        }

        return trans('auth.failed');
    }

    /** @throws ValidationException */
    public function ensureIsNotRateLimited(): void
    {
        $maxAttempts = (int) (Setting::where('setting_key', 'max_login_attempts')->value('setting_value') ?? 5);

        if (! RateLimiter::tooManyAttempts($this->throttleKey(), $maxAttempts)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return 'portal-login:'.Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
