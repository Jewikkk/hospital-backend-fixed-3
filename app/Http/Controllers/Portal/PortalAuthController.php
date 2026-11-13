<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PortalLoginRequest;
use App\Models\PatientAccount;
use App\Services\AuditLogger;
use App\Services\PasswordPolicy;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Patient Portal authentication.
 *
 * Entirely on the patient guard: registration lands Pending (sees
 * nothing), login uses session-only cookies, recovery is verified-email
 * reset links on the patient broker. Staff login, routes and sessions
 * are untouched — a portal session can never satisfy a staff gate.
 */
class PortalAuthController extends Controller
{
    public function showRegister(): View
    {
        return view('portal.auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:patient_accounts,email'],
            'password' => PasswordPolicy::rules(),
        ]);

        $account = PatientAccount::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password,
        ]);

        // Pending + unlinked by construction (column defaults): the account
        // exists but is blind until the hospital verifies identity and
        // links it to exactly one patient record.
        $account->sendEmailVerificationNotification();

        AuditLogger::log(
            "Portal account requested for {$account->email}",
            'Patient Portal',
            ['account_id' => $account->id],
            'Info', 'Success', $account
        );

        Auth::guard('patient')->login($account);
        $request->session()->regenerate();

        return redirect()->route('portal.pending')->with('status', 'Account created. Verify your email, then the hospital will verify your identity and link your records.');
    }

    public function showLogin(): View
    {
        return view('portal.auth.login');
    }

    public function login(PortalLoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $account = Auth::guard('patient')->user();

        $request->session()->regenerate();

        AuditLogger::log('Portal sign-in', 'Patient Portal', ['account_id' => $account->id], 'Info', 'Success', $account);

        return redirect()->intended(route('portal.dashboard', absolute: false));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('patient')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Same back-button defense as the staff logout: ask the browser
        // to drop everything it cached for this origin (Chrome/Edge/
        // Firefox; Safari is covered by no-store + session-guard.js).
        return redirect()->route('portal.login')->header('Clear-Site-Data', '"cache"');
    }

    // ---- Email verification ------------------------------------------------

    public function verificationNotice(): View
    {
        return view('portal.auth.verify-email');
    }

    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $account = PatientAccount::findOrFail($id);

        abort_unless(
            hash_equals(sha1($account->getEmailForVerification()), (string) $hash),
            403, 'Invalid verification link.'
        );

        if (! $account->hasVerifiedEmail()) {
            $account->markEmailAsVerified();

            AuditLogger::log('Portal email verified', 'Patient Portal', ['account_id' => $account->id], 'Info', 'Success', $account);
        }

        return redirect()->route('portal.pending')->with('status', 'Email verified.');
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        $account = $request->user('patient');

        if ($account && ! $account->hasVerifiedEmail()) {
            $account->sendEmailVerificationNotification();
        }

        return back()->with('status', 'Verification link sent.');
    }

    // ---- Password recovery (verified-email reset links, patient broker) ----

    public function showForgotPassword(): View
    {
        return view('portal.auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::broker('patient_accounts')->sendResetLink(
            $request->only('email')
        );

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }

    public function showResetPassword(string $token): View
    {
        return view('portal.auth.reset-password', ['token' => $token]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => PasswordPolicy::rules(),
        ]);

        $status = Password::broker('patient_accounts')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (PatientAccount $account, string $password) {
                $account->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                AuditLogger::log('Portal password reset', 'Patient Portal', ['account_id' => $account->id], 'Warning', 'Success', $account);
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('portal.login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }
}
