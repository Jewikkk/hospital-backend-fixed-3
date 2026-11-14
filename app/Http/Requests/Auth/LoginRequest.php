<?php

namespace App\Http\Requests\Auth;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // Privacy: persistent "remember me" logins are disabled. All web
        // sessions are session-only and expire per SESSION_LIFETIME /
        // SESSION_EXPIRE_ON_CLOSE. The second Auth::attempt argument is
        // deliberately hardcoded to false — any posted `remember` field
        // (e.g. from a cached form) is ignored.
        if (! Auth::attempt($this->only('email', 'password'), false)) {
            $lockoutMinutes = (int) (Setting::where('setting_key', 'account_lockout_duration')->value('setting_value') ?? 30);
            RateLimiter::hit($this->throttleKey(), $lockoutMinutes * 60);

            throw ValidationException::withMessages([
                'email' => $this->failedAttemptMessage(),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Why the attempt failed, in words that name the real cause.
     *
     * Auth::attempt() cannot distinguish "no such account" from "account is
     * archived" from "wrong password" - it just returns false. User soft-deletes,
     * so the provider's query hides archived rows, and an archived account with a
     * perfectly correct password was answered with "These credentials do not match
     * our records." That is not just unhelpful, it is false: it tells the user
     * (and whoever they ask for help) to go and reset a password that was never
     * the problem.
     *
     * The archived case is only reported once the password has been verified
     * against the trashed row. Until then the message stays generic, so this
     * cannot be used to discover which addresses have accounts.
     */
    private function failedAttemptMessage(): string
    {
        $email = (string) $this->string('email');
        $password = (string) $this->string('password');

        if ($email !== '' && $password !== '') {
            $archived = User::withTrashed()->where('email', $email)->first();

            if ($archived && $archived->trashed() && Hash::check($password, (string) $archived->password)) {
                return 'This account has been archived, so it can no longer sign in. '
                    .'Ask a System Administrator to restore it from Security & Administration > Users & Roles > Archive.';
            }
        }

        return trans('auth.failed');
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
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

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
