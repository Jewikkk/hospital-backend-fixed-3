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
            $request = request();
            try {
                $hospitalName = (string) (MfaService::setting('hospital_name', null)
                    ?? MfaService::setting('system_name', null)
                    ?? config('app.name', 'HIMS'));
            } catch (\Throwable) {
                $hospitalName = (string) config('app.name', 'HIMS');
            }
            Mail::to($user->email)->send(new MfaCodeMail(
                $code,
                $ttl,
                (string) ($user->name ?? 'there'),
                $hospitalName,
                (string) config('app.url', 'http://localhost'),
                (string) ($request?->ip() ?? 'unknown'),
                (string) ($request?->userAgent() ?? 'Unknown device'),
            ));
        } catch (\Throwable $e) {
            // Never leave a phantom usable code when mail failed: remove the
            // row so the user gets a truthful error instead of "sent".
            try {
                $record->delete();
            } catch (\Throwable) {
            }
            Log::warning('MFA email code failed to send', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            AuditLogger::log('Failed to send MFA email code', 'Security', [
                'error' => substr($e->getMessage(), 0, 200),
            ], 'Warning', 'Failed', $user);

            throw new \RuntimeException('We could not send the verification email. Please try again.');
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
