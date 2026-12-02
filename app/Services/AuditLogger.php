<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Single entry point for audit trails.
 *
 * Writes to both the `activity_logs` table (filterable admin UI) and the
 * dedicated `audit` log channel (90-day daily files, forwarded to syslog
 * when configured). PII in details is masked by default.
 */
class AuditLogger
{
    /**
     * Turn a raw User-Agent into "Chrome 125 on Windows 11/10" style.
     */
    public static function formatDevice(?string $ua): string
    {
        if (! $ua) {
            return 'Unknown device';
        }
        $ua = trim($ua);
        $browser = 'Unknown Browser';
        $version = '';
        if (preg_match('/Edg\/([\d\.]+)/i', $ua, $m)) {
            $browser = 'Edge';
            $version = explode('.', $m[1])[0];
        } elseif (preg_match('/Chrome\/([\d\.]+)/i', $ua, $m) && ! str_contains($ua, 'Chromium')) {
            $browser = 'Chrome';
            $version = explode('.', $m[1])[0];
        } elseif (preg_match('/Firefox\/([\d\.]+)/i', $ua, $m)) {
            $browser = 'Firefox';
            $version = explode('.', $m[1])[0];
        } elseif (preg_match('/Version\/([\d\.]+).*Safari/i', $ua, $m)) {
            $browser = 'Safari';
            $version = explode('.', $m[1])[0];
        } elseif (str_contains(strtolower($ua), 'safari') && ! str_contains(strtolower($ua), 'chrome')) {
            $browser = 'Safari';
        }
        $os = 'Unknown OS';
        if (preg_match('/Windows NT 10\.0/i', $ua)) {
            $os = 'Windows 11/10';
        } elseif (preg_match('/Windows NT 6\.3/i', $ua)) {
            $os = 'Windows 8.1';
        } elseif (preg_match('/Windows NT 6\.1/i', $ua)) {
            $os = 'Windows 7';
        } elseif (preg_match('/Mac OS X ([\d_]+)/i', $ua, $m)) {
            $os = 'macOS '.str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Android ([\d\.]+)/i', $ua, $m)) {
            $os = 'Android '.$m[1];
        } elseif (preg_match('/iPhone OS ([\d_]+)/i', $ua, $m)) {
            $os = 'iOS '.str_replace('_', '.', $m[1]);
        } elseif (preg_match('/iPad.*OS ([\d_]+)/i', $ua, $m)) {
            $os = 'iPadOS '.str_replace('_', '.', $m[1]);
        } elseif (stripos($ua, 'Linux') !== false) {
            $os = 'Linux';
        }
        if ($version !== '') {
            return "$browser $version on $os";
        }

        return "$browser on $os";
    }

    /**
     * @param  array<string,mixed>|string|null  $details
     */
    public static function log(
        string $action,
        string $module = 'System',
        array|string|null $details = null,
        string $severity = 'Info',
        string $status = 'Success',
        ?object $user = null,
        ?string $ip = null,
        ?string $device = null,
        bool $maskPii = true,
    ): ?ActivityLog {
        try {
            $user = $user ?? Auth::user();
            $request = request();

            if ($maskPii) {
                if (is_array($details)) {
                    $details = PiiMasker::maskDetails($details);
                    $detailsJson = json_encode($details);
                } elseif (is_string($details)) {
                    // Controllers often pass json_encode([...]); mask PII inside
                    // the JSON so string payloads don't bypass maskDetails.
                    $decoded = json_decode($details, true);
                    $detailsJson = is_array($decoded)
                        ? (string) json_encode(PiiMasker::maskDetails($decoded))
                        : $details;
                } else {
                    $detailsJson = $details !== null ? json_encode($details) : null;
                }
            } else {
                $detailsJson = is_string($details) ? $details : ($details !== null ? json_encode($details) : null);
            }

            $rawDevice = $device ?? $request?->userAgent();
            // Accept both raw UA and pre-formatted strings.
            $friendlyDevice = $rawDevice !== null && str_contains($rawDevice, 'Mozilla')
                ? self::formatDevice($rawDevice)
                : ($rawDevice ?? 'Unknown device');

            $row = ActivityLog::create([
                'user' => $user?->name ?? $user?->email ?? 'System',
                // activity_logs.user_id is a foreign key to users.id. Portal
                // actions pass a PatientAccount (a different table/guard), so
                // its id would violate the constraint and lose the audit row.
                // Keep those events attributable via `user` and the account
                // id already present in `details` instead.
                'user_id' => $user instanceof User ? $user->id : null,
                'action' => $action,
                'module' => $module,
                'details' => $detailsJson,
                'ip_address' => $ip ?? $request?->ip(),
                'device' => $friendlyDevice,
                'severity' => $severity,
                'status' => $status,
                'request_id' => (string) Str::uuid(),
                'logged_at' => now(),
            ]);

            Log::channel('audit')->info($action, [
                'module' => $module,
                'severity' => $severity,
                'status' => $status,
                'user_id' => $user?->id,
                'request_id' => $row->request_id,
            ]);

            return $row;
        } catch (\Throwable $e) {
            Log::warning('Failed to record audit activity', ['error' => $e->getMessage(), 'action' => $action]);

            return null;
        }
    }
}
