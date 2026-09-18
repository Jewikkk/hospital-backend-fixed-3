<?php

namespace App\Services;

use App\Mail\MfaCodeMail;
use App\Models\MfaEmailCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Email OTP: 6-digit codes, bcrypt-hashed at rest, short TTL, max 5
 * attempts, single-use. Throttled to one active code per user per minute.
 */
class EmailOtpService
{
    public const CODE_LENGTH = 6;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_THROTTLE_SECONDS = 60;

    /**
     * Issue a code, or return null when throttled (a usable code exists and
     * was created less than RESEND_THROTTLE_SECONDS ago).
     *
     * @return array{code: string, record: MfaEmailCode}|null
     */
    public static function issue(User $user): ?array
    {
        $recent = MfaEmailCode::where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->where('created_at', '>', now()->subSeconds(self::RESEND_THROTTLE_SECONDS))
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($recent) {
            return null;
        }

        // Invalidate older unconsumed codes so only the newest works.
        MfaEmailCode::where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = (string) random_int(100000, 999999);
        $ttl = MfaService::emailCodeTtlMinutes();

        $record = MfaEmailCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($ttl),
        ]);

        try {
            Mail::to($user->email)->send(new MfaCodeMail($code, $ttl));
        } catch (\Throwable $e) {
            Log::warning('MFA email code failed to send', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            // Code stays usable (MAIL_MAILER=log in dev still "sends").
        }

        AuditLogger::log('Sent MFA email code', 'Security', [], 'Info', 'Success', $user);

        return ['code' => $code, 'record' => $record];
    }

    public static function verify(User $user, string $code): bool
    {
        $code = trim($code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $record = MfaEmailCode::where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $record || ! $record->isUsable()) {
            return false;
        }

        if (! Hash::check($code, $record->code_hash)) {
            $record->increment('attempts');
            if ($record->attempts >= self::MAX_ATTEMPTS) {
                $record->update(['consumed_at' => now()]);
            }
            AuditLogger::log('Failed MFA email code attempt', 'Security', [
                'attempts' => $record->attempts,
            ], 'Warning', 'Failed', $user);

            return false;
        }

        $record->update(['consumed_at' => now()]);

        return true;
    }
}
