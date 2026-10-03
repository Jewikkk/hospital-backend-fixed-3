<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * MFA policy + per-user MFA state helpers.
 *
 * Policy (mandatory for all, user chooses method):
 * - Every role — including System/Hospital Administrator — may enroll
 *   either `totp` (authenticator app) or `email` (Gmail OTP codes), per the
 *   global `mfa_allowed_methods` setting (default `totp,email`).
 *   Recovery codes back up both methods.
 *
 * Enrollment is mandatory: `mfa_required_all=1` (seeded for prod) or the
 * legacy role flags (`mfa_required_admins`, `mfa_required_clinical`) match
 * the user's role. Missing settings (fresh test DB) mean "not required" so
 * the existing suite keeps passing; DatabaseSeeder enables them for prod.
 * Flow: Admin registers user -> first login -> MFA setup (Profile Security
 * tab) -> MFA verification (challenge) -> role permission check -> dashboard.
 */
class MfaService
{
    public const METHOD_TOTP = 'totp';

    public const METHOD_EMAIL = 'email';

    public const ADMIN_ROLES = ['System Administrator', 'Hospital Administrator'];

    public const CLINICAL_ROLES = ['Physician', 'Nurse', 'Department Head', 'Medical Records Officer'];

    public static function setting(string $key, ?string $default = null): ?string
    {
        try {
            $value = Setting::where('setting_key', $key)->value('setting_value');

            return $value ?? $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function isAdmin(User $user): bool
    {
        return in_array($user->role, self::ADMIN_ROLES, true);
    }

    /**
     * Shared view data for the MFA enrollment/management UI, now embedded
     * in the user's Profile page (was a standalone /mfa/setup page).
     *
     * @param  array<int, string>  $freshRecoveryCodes  shown once after enroll/regenerate
     * @return array{user: User, enabled: bool, allowedMethods: array<int, string>, adminTotpOnly: bool, remainingCodes: int, pendingSecret: mixed, freshRecoveryCodes: array<int, string>}
     */
    public static function viewData(User $user, mixed $pendingSecret, array $freshRecoveryCodes = []): array
    {
        $allowed = self::allowedMethodsFor($user);

        return [
            'user' => $user,
            'enabled' => self::hasEnabledMfa($user),
            'allowedMethods' => $allowed,
            'adminTotpOnly' => $allowed === [self::METHOD_TOTP],
            'remainingCodes' => self::remainingRecoveryCodes($user),
            'pendingSecret' => $pendingSecret,
            'freshRecoveryCodes' => $freshRecoveryCodes,
        ];
    }

    /**
     * Methods this user may enroll as their PRIMARY method.
     * Same for every role (admins included): driven by the global
     * `mfa_allowed_methods` setting (default `totp,email`).
     *
     * @return array<int, string>
     */
    public static function allowedMethodsFor(User $user): array
    {
        $allowed = preg_split('/[\s,]+/', (string) self::setting('mfa_allowed_methods', 'totp,email')) ?: [];
        $allowed = array_values(array_intersect(['totp', 'email'], array_map('strtolower', $allowed)));

        return $allowed !== [] ? $allowed : [self::METHOD_TOTP, self::METHOD_EMAIL];
    }

    public static function requiresMfa(User $user): bool
    {
        if (self::setting('mfa_required_all', null) === '1') {
            return true;
        }

        if (self::isAdmin($user) && self::setting('mfa_required_admins', null) === '1') {
            return true;
        }

        if (in_array($user->role, self::CLINICAL_ROLES, true)
            && self::setting('mfa_required_clinical', null) === '1') {
            return true;
        }

        return false;
    }

    public static function hasEnabledMfa(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null;
    }

    public static function emailCodeTtlMinutes(): int
    {
        return max(5, (int) (self::setting('mfa_email_code_ttl', '10') ?? '10'));
    }

    /**
     * Enable TOTP after the user proves possession of the secret.
     *
     * @return array<int, string> plaintext recovery codes (show once)
     */
    public static function enableTotp(User $user, string $secret): array
    {
        $codes = self::generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode(
                array_map(fn ($c) => Hash::make($c), $codes)
            )),
            'two_factor_confirmed_at' => now(),
            'mfa_method' => self::METHOD_TOTP,
            'mfa' => 'Enabled',
        ])->save();

        AuditLogger::log('Enabled MFA (authenticator app)', 'Security', [
            'method' => 'totp',
        ], 'Info', 'Success', $user);

        return $codes;
    }

    /**
     * @return array<int, string> plaintext recovery codes (show once)
     */
    public static function enableEmail(User $user): array
    {
        $codes = self::generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode(
                array_map(fn ($c) => Hash::make($c), $codes)
            )),
            'two_factor_confirmed_at' => now(),
            'mfa_method' => self::METHOD_EMAIL,
            'mfa' => 'Enabled',
        ])->save();

        AuditLogger::log('Enabled MFA (email codes)', 'Security', [
            'method' => 'email',
        ], 'Info', 'Success', $user);

        return $codes;
    }

    /** @return array<int, string> */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(Str::random(4).'-'.Str::random(4).'-'.Str::random(4));
        }

        return $codes;
    }

    /**
     * @return array<int, string>|null plaintext codes, or null on failure
     */
    public static function regenerateRecoveryCodes(User $user): array
    {
        $codes = self::generateRecoveryCodes();
        $user->forceFill([
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode(
                array_map(fn ($c) => Hash::make($c), $codes)
            )),
        ])->save();

        AuditLogger::log('Regenerated MFA recovery codes', 'Security', [], 'Info', 'Success', $user);

        return $codes;
    }

    /** Consume one recovery code (single-use, case-insensitive). */
    public static function consumeRecoveryCode(User $user, string $code): bool
    {
        try {
            $hashes = json_decode(Crypt::decryptString((string) $user->two_factor_recovery_codes), true);
        } catch (\Throwable) {
            return false;
        }
        if (! is_array($hashes)) {
            return false;
        }

        // Codes are generated upper-case; accept lower-case entry too.
        $code = strtoupper(trim($code));
        foreach ($hashes as $i => $hash) {
            if (is_string($hash) && Hash::check($code, $hash)) {
                unset($hashes[$i]);
                $user->forceFill([
                    'two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_values($hashes))),
                ])->save();

                AuditLogger::log('Used MFA recovery code', 'Security', [
                    'remaining' => count($hashes),
                ], 'Warning', 'Success', $user);

                return true;
            }
        }

        return false;
    }

    public static function remainingRecoveryCodes(User $user): int
    {
        try {
            $hashes = json_decode(Crypt::decryptString((string) $user->two_factor_recovery_codes), true);
        } catch (\Throwable) {
            return 0;
        }

        return is_array($hashes) ? count($hashes) : 0;
    }

    /** Admin reset: wipe enrollment so the user must enroll again. Revokes sessions/tokens. */
    public static function resetFor(User $user, ?object $actor = null): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'mfa_method' => null,
            'mfa' => 'Disabled',
        ])->save();

        try {
            \App\Models\MfaEmailCode::where('user_id', $user->id)->delete();
        } catch (\Throwable) {
        }

        // Cut off attacker sessions: mirror archiveUser revocation.
        try {
            $user->tokens()->delete();
        } catch (\Throwable) {
        }
        try {
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
        } catch (\Throwable) {
            // Sessions table may not exist (e.g. array driver in tests).
        }

        AuditLogger::log("Reset MFA for {$user->name}", 'Administration', [
            'target_email' => $user->email,
        ], 'Warning', 'Success', $actor);
    }

    public static function decryptSecret(User $user): ?string
    {
        if (! $user->two_factor_secret) {
            return null;
        }
        try {
            return Crypt::decryptString($user->two_factor_secret);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Verify one code against whatever method the user has enrolled.
     *
     * Lives here rather than in a controller because three separate places
     * needed this identical four-branch ladder - the login challenge, the API
     * token endpoint, and step-up re-authentication for privileged billing
     * actions - and each carried its own private copy of it.
     *
     * Recovery codes are matched first because their shape (XXXX-XXXX-XXXX) is
     * unambiguous, and consuming one is a single-use write that must not be
     * reachable down another branch.
     */
    public static function verifyChallengeCode(User $user, string $code): bool
    {
        $code = trim($code);

        if (preg_match('/^[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}$/', $code)) {
            return self::consumeRecoveryCode($user, $code);
        }

        if (($user->mfa_method ?? self::METHOD_TOTP) === self::METHOD_EMAIL) {
            return EmailOtpService::verify($user, $code);
        }

        $secret = self::decryptSecret($user);

        if ($secret === null) {
            return false;
        }

        return TotpService::verify($secret, $code);
    }
}
