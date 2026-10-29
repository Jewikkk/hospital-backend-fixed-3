<?php

namespace App\Services;

use App\Models\Setting;

/**
 * One place for the security time limits the panel asked us to make explicit.
 *
 * Missing settings must still behave like a safe hospital default: a fresh
 * database, a deploy before `php artisan migrate`, and a failed settings read
 * all fall back to the same values the UI advertises.
 */
class SecuritySettings
{
    public const DEFAULT_IDLE_SESSION_TIMEOUT_MINUTES = 3;

    public const DEFAULT_EMAIL_CODE_TTL_MINUTES = 5;

    public const DEFAULT_EMAIL_VERIFICATION_EXPIRY_MINUTES = 2;

    public static function idleSessionTimeoutMinutes(): int
    {
        return max(1, self::integer('idle_session_timeout', self::DEFAULT_IDLE_SESSION_TIMEOUT_MINUTES));
    }

    public static function emailCodeTtlMinutes(): int
    {
        // Email OTPs are deliberately never shorter than five minutes: below
        // that, a slow mail relay can make a valid code unusable.
        return max(
            self::DEFAULT_EMAIL_CODE_TTL_MINUTES,
            self::integer('mfa_email_code_ttl', self::DEFAULT_EMAIL_CODE_TTL_MINUTES)
        );
    }

    public static function emailVerificationExpiryMinutes(): int
    {
        return max(1, self::integer('email_verification_expire', self::DEFAULT_EMAIL_VERIFICATION_EXPIRY_MINUTES));
    }

    private static function integer(string $key, int $default): int
    {
        try {
            $value = Setting::where('setting_key', $key)->value('setting_value');

            return $value === null ? $default : (int) $value;
        } catch (\Throwable) {
            return $default;
        }
    }
}
