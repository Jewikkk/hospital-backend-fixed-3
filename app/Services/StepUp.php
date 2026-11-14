<?php

namespace App\Services;

use App\Models\MfaEmailCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Step-up re-authentication for privileged billing actions.
 *
 * Finalizing a bill posts it as a receivable; voiding one and refunding a
 * payment move money the other way. All three used to be protected by a
 * *shared* supervisor PIN - one bcrypt hash in the settings table that every
 * member of staff who knew it could use, recording nobody. An audit trail that
 * cannot say who authorized a financial correction is not an audit trail.
 *
 * So the secret became the person's own second factor, verified through
 * MfaService::verifyChallengeCode() and attributed to the account that
 * supplied it. Whoever finalizes is the person whose name lands on
 * invoices.finalized_by and in the audit log.
 *
 * A short freshness window means one code covers a short burst of related
 * work - reviewing and finalizing a queue of bills - without the verification
 * silently authorizing something much later in the same session. The window
 * lives in its own session key, deliberately not reusing `mfa:verified_at` from
 * login: a code typed at sign-in must not count as authorization to move money
 * three hours later.
 */
class StepUp
{
    /** Deliberately distinct from the login challenge's `mfa:verified_at`. */
    public const SESSION_KEY = 'billing.stepup_verified_at';

    /** What this verification was for, recorded in the audit log. */
    public const ACTION_FINALIZE = 'finalize_invoice';

    public const ACTION_VOID = 'void_invoice';

    public const ACTION_RESTORE = 'restore_invoice';

    public const ACTION_REFUND = 'refund_payment';

    /**
     * Writing a decrypted copy of the database outside the archive.
     *
     * Separate from the billing actions because the generic freshness window is
     * deliberately generous: one verification covers a burst of related billing
     * work. That is reasonable for voiding an invoice and not reasonable here,
     * where a verification from five minutes ago would hand over a plaintext copy
     * of every patient record. This action demands its own verification.
     */
    public const ACTION_EXPORT_BACKUP = 'export_backup';

    /** Remembers which action the current verification actually authorised. */
    public const ACTION_SESSION_KEY = 'billing.stepup_verified_action';

    /**
     * True only when the current verification window was opened for this exact
     * action by this account.
     *
     * Use instead of isFresh() for anything that releases data rather than
     * moving money.
     */
    public function isFreshFor(Request $request, string $action, ?User $user = null): bool
    {
        $user ??= $request->user();

        if (! $user) {
            return false;
        }

        if ($request->session()->get(self::ACTION_SESSION_KEY) !== $action) {
            return false;
        }

        return $this->isFresh($request, $user);
    }

    /**
     * True when this account may satisfy a step-up at all.
     *
     * With the MFA requirement on, an unenrolled account cannot - the caller
     * should send them to enrolment rather than falling back.
     */
    public function canStepUp(User $user): bool
    {
        if (MfaService::hasEnabledMfa($user)) {
            return true;
        }

        return ! BillingSettings::stepUpRequiresMfa();
    }

    public function isFresh(Request $request, ?User $user = null): bool
    {
        $user ??= $request->user();

        if (! $user) {
            return false;
        }

        $verifiedAt = $request->session()->get(self::SESSION_KEY);

        if (! is_string($verifiedAt) || $verifiedAt === '') {
            return false;
        }

        try {
            $at = Carbon::parse($verifiedAt);
        } catch (\Throwable) {
            return false;
        }

        // Also check the actor: a session that changed user must not inherit
        // the previous user's step-up.
        $as = $request->session()->get(self::SESSION_KEY.'_user');

        return $as === $user->id
            && $at->addMinutes(BillingSettings::stepUpWindowMinutes())->isFuture();
    }

    /**
     * Verify a code and, on success, open the freshness window.
     *
     * Returns false - never true - when the account has no second factor
     * enrolled, because there is nothing here that could verify one. Callers
     * must handle the password fallback themselves; a method named verify()
     * that quietly succeeds for an unenrolled account would make the fallback
     * unreachable and the gate meaningless.
     *
     * @param  string  $action  one of the ACTION_* constants, for the audit trail
     * @param  array<string,mixed>  $context  what is being authorized
     */
    public function verify(Request $request, string $code, string $action, array $context = []): bool
    {
        $user = $request->user();

        if (! $user || ! MfaService::hasEnabledMfa($user)) {
            return false;
        }

        $key = $this->throttleKey($request, $user);

        if (RateLimiter::tooManyAttempts($key, BillingSettings::stepUpMaxAttempts())) {
            AuditLogger::log('Step-up verification rate limited', 'Security', [
                'action' => $action,
                'attempts' => RateLimiter::attempts($key),
            ], 'Warning', 'Failed', $user);

            return false;
        }

        if (! MfaService::verifyChallengeCode($user, $code)) {
            RateLimiter::hit($key, BillingSettings::stepUpDecaySeconds());
            AuditLogger::log('Failed step-up verification', 'Security', $this->auditContext($action, $context), 'Warning', 'Failed', $user);

            return false;
        }

        RateLimiter::clear($key);

        return $this->markVerified($request, $user, $action, $context, $user->mfa_method ?? MfaService::METHOD_TOTP);
    }

    public function markVerified(Request $request, User $user, string $action, array $context = [], string $method = 'password'): bool
    {
        $request->session()->put(self::SESSION_KEY, now()->toIso8601String());
        $request->session()->put(self::SESSION_KEY.'_user', $user->id);
        // Which action this window authorises, so isFreshFor() can tell a billing
        // burst apart from an approval to release data.
        $request->session()->put(self::ACTION_SESSION_KEY, $action);

        AuditLogger::log(
            'Step-up verification passed',
            'Security',
            $this->auditContext($action, $context) + ['method' => $method],
            'Info',
            'Success',
            $user
        );

        return true;
    }

    public function clear(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, self::SESSION_KEY.'_user', self::ACTION_SESSION_KEY]);
    }

    /**
     * The view data a step-up modal needs, mirroring mfa/challenge.blade.php.
     *
     * @return array<string,mixed>
     */
    public function challengeViewData(User $user): array
    {
        $method = $user->mfa_method ?? MfaService::METHOD_TOTP;

        return [
            'method' => $method,
            'usesMfa' => MfaService::hasEnabledMfa($user),
            'maskedEmail' => $this->maskEmail($user->email),
        ];
    }

    /**
     * Guarantee an emailed code exists, mirroring MfaChallengeController::show.
     *
     * @return array{autoSent: bool, mailError: string|null}
     */
    public function ensureCodeExists(Request $request, User $user): array
    {
        if (($user->mfa_method ?? '') !== MfaService::METHOD_EMAIL) {
            return ['autoSent' => false, 'mailError' => null];
        }

        $latest = MfaEmailCode::where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($latest && $latest->isUsable()) {
            return ['autoSent' => false, 'mailError' => null];
        }

        try {
            return ['autoSent' => EmailOtpService::issue($user) !== null, 'mailError' => null];
        } catch (\RuntimeException $e) {
            return ['autoSent' => false, 'mailError' => $e->getMessage()];
        } catch (\Throwable) {
            return ['autoSent' => false, 'mailError' => 'We could not send the verification email. Use Resend code to try again.'];
        }
    }

    public function resendEmailCode(Request $request, User $user): ?string
    {
        if (($user->mfa_method ?? '') !== MfaService::METHOD_EMAIL) {
            return 'Email codes are not enabled for this account.';
        }

        try {
            if (EmailOtpService::issue($user) === null) {
                return 'A code was just sent. Please wait a minute before requesting another.';
            }
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** @param array<string,mixed> $context */
    private function auditContext(string $action, array $context): array
    {
        return ['step_up_action' => $action] + $context;
    }

    private function throttleKey(Request $request, User $user): string
    {
        return 'step-up:'.$user->id.'|'.$request->ip();
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email);

        if (count($parts) !== 2) {
            return 'your email';
        }

        [$name, $domain] = $parts;
        $shown = strlen($name) <= 2
            ? str_repeat('*', strlen($name))
            : $name[0].str_repeat('*', strlen($name) - 2).substr($name, -1);

        return $shown.'@'.$domain;
    }
}
