<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /** Reset links one account may ask for before it has to wait. */
    private const MAX_LINKS_PER_ACCOUNT = 3;

    /** How long that wait lasts. */
    private const LINK_COOLDOWN_SECONDS = 900;

    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Per-account limit, because sending a link costs an email and this route's
        // middleware is only a per-IP flood guard. Keyed on the address rather than
        // the IP so one nurse repeatedly asking for a link cannot exhaust the budget
        // for everyone behind the hospital's single gateway address.
        //
        // Counted only when a link is genuinely sent, so a mistyped address is never
        // punished - nothing was delivered, so nothing was spent.
        $throttleKey = 'password-reset|'.Str::lower((string) $request->input('email'));

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LINKS_PER_ACCOUNT)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Too many reset links requested for this account. Try again in {$seconds} seconds.",
            ]);
        }

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        $status = Password::sendResetLink(
            $request->only('email')
        );

        if ($status === Password::RESET_LINK_SENT) {
            RateLimiter::hit($throttleKey, self::LINK_COOLDOWN_SECONDS);
        }

        if ($status !== Password::RESET_LINK_SENT) {
            Log::warning('Password reset link failed', [
                'email' => $request->input('email'),
                'status' => $status,
                'ip' => $request->ip(),
            ]);
        }

        return $status == Password::RESET_LINK_SENT
                    ? back()->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}
