<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\BackupHistory;
use App\Models\Claim;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Single reader for System Settings > Notifications.
 *
 * Channels (email/sms/in-app/digest) and alert triggers (security events,
 * readmission alerts, backup failures, low storage) gate what the bell,
 * the mailers, and the digest command actually emit. Every toggle falls
 * back to its seeder default so behavior is unchanged until an admin
 * touches the Notifications tab.
 */
class NotificationSettings
{
    /** @var array<string,string|null> */
    protected static array $cache = [];

    public static function flushCache(): void
    {
        static::$cache = [];
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (! array_key_exists($key, static::$cache)) {
            try {
                static::$cache[$key] = Setting::where('setting_key', $key)->value('setting_value');
            } catch (\Throwable $e) {
                static::$cache[$key] = null;
            }
        }

        return static::$cache[$key] ?? $default;
    }

    public static function enabled(string $key, string $default = '1'): bool
    {
        return static::get($key, $default) === '1';
    }

    // ---- Channels ------------------------------------------------------

    public static function inApp(): bool
    {
        return static::enabled('in_app_notifications', '1');
    }

    public static function email(): bool
    {
        return static::enabled('email_notifications', '1');
    }

    public static function sms(): bool
    {
        return static::enabled('sms_notifications', '1');
    }

    public static function digest(): bool
    {
        return static::enabled('daily_digest', '0') && static::email();
    }

    // ---- Alert triggers -------------------------------------------------

    public static function securityEvents(): bool
    {
        return static::enabled('notify_security_events', '1');
    }

    public static function readmissionAlerts(): bool
    {
        return static::enabled('notify_readmission_alerts', '1');
    }

    public static function backupFailures(): bool
    {
        return static::enabled('notify_backup_failures', '1');
    }

    public static function lowStorage(): bool
    {
        return static::enabled('notify_low_storage', '1');
    }

    // ---- Bell data ------------------------------------------------------

    public static function pendingClaimsCount(): int
    {
        try {
            return Claim::whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements'])->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Proxy for "at risk of readmission": patients with 2+ admissions in
     * the last 6 months (same definition as the dashboard KPI).
     */
    public static function highRiskReadmissionCount(): int
    {
        try {
            return DB::table(function ($q) {
                $q->select('patient_id')->from('admissions')
                    ->where('admission_date', '>=', now()->subMonths(6))
                    ->groupBy('patient_id')->havingRaw('COUNT(*) >= 2');
            }, 'risk')->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function latestBackupFailed(): bool
    {
        try {
            $latest = BackupHistory::orderByDesc('run_at')->first(['status']);

            return $latest !== null && $latest->status === 'Failed';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Real disk usage percent for the storage volume.
     */
    public static function storageUsagePercent(): ?float
    {
        try {
            $path = storage_path();
            $total = disk_total_space($path);
            $free = disk_free_space($path);
            if (! $total || $total <= 0 || $free === false) {
                return null;
            }

            return round((($total - $free) / $total) * 100, 1);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function storageWarningActive(): bool
    {
        $pct = static::storageUsagePercent();

        return $pct !== null && $pct >= 80;
    }

    /**
     * Bell badge: pending claims awaiting review (hidden when in-app off).
     */
    public static function badgeCount(): int
    {
        return static::inApp() ? static::pendingClaimsCount() : 0;
    }

    /**
     * Bell dropdown rows (newest first): synthetic alert items honoring
     * their triggers, then recent activity logs with security events
     * filtered when their trigger is off. Each item exposes
     * action/module/logged_at like an ActivityLog so the blade is unchanged.
     *
     * @return array<int, object>
     */
    public static function bellItems(int $limit = 3): array
    {
        if (! static::inApp()) {
            return [];
        }

        $items = [];

        if (static::backupFailures() && static::latestBackupFailed()) {
            $items[] = (object) [
                'action' => 'Latest scheduled backup failed — check Backup & Restore',
                'module' => 'Administration',
                'logged_at' => now(),
                'severity' => 'Critical',
            ];
        }

        if (static::lowStorage() && static::storageWarningActive()) {
            $items[] = (object) [
                'action' => 'Storage is ' . static::storageUsagePercent() . '% full — consider pruning backups',
                'module' => 'Administration',
                'logged_at' => now(),
                'severity' => 'Warning',
            ];
        }

        if (static::readmissionAlerts() && static::highRiskReadmissionCount() > 0) {
            $items[] = (object) [
                'action' => static::highRiskReadmissionCount() . ' patient(s) flagged at high readmission risk',
                'module' => 'Healthcare Analytics',
                'logged_at' => now(),
                'severity' => 'Warning',
            ];
        }

        try {
            $query = ActivityLog::orderByDesc('logged_at');
            if (! static::securityEvents()) {
                $query->whereNotIn('severity', ['Critical', 'Warning']);
            }
            foreach ($query->take(max(0, $limit - count($items)))->get() as $log) {
                $items[] = $log;
            }
        } catch (\Throwable $e) {
            // Bell must never break page renders.
        }

        return array_slice($items, 0, $limit);
    }

    // ---- Transports ------------------------------------------------------

    /**
     * Admin recipients for failure alerts and the daily digest.
     *
     * @return array<int, string>
     */
    public static function adminEmails(): array
    {
        try {
            return \App\Models\User::whereIn('role', ['System Administrator', 'Hospital Administrator'])
                ->whereNotNull('email')
                ->pluck('email')
                ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
                ->unique()->values()->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * SMS placeholder transport: no gateway is configured, so messages are
     * recorded to the audit log channel when SMS is ON (visible, honest,
     * never pretending to deliver). Returns false when SMS is off.
     */
    public static function sendSms(string $to, string $message): bool
    {
        if (! static::sms()) {
            return false;
        }

        try {
            Log::channel('audit')->info('[SMS] to ' . $to . ': ' . $message);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Morning digest numbers shared by the command and its mailable.
     *
     * @return array<string, mixed>
     */
    public static function digestSummary(): array
    {
        $pendingStatuses = ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'];
        try {
            $pendingClaims = Claim::whereIn('status', $pendingStatuses)->count();
        } catch (\Throwable $e) {
            $pendingClaims = 0;
        }
        try {
            $unpaidInvoices = \App\Models\Invoice::whereIn('status', ['Unpaid', 'Partially Paid', 'Overdue'])->count();
            $outstanding = (float) \App\Models\Invoice::sum('total_amount') - (float) \App\Models\Invoice::sum('paid_amount');
        } catch (\Throwable $e) {
            $unpaidInvoices = 0;
            $outstanding = 0.0;
        }
        try {
            $latestBackup = BackupHistory::orderByDesc('run_at')->first();
            $backupLine = $latestBackup
                ? "{$latestBackup->status} ({$latestBackup->run_at?->format('M d, Y h:i A')})"
                : 'No backups yet';
        } catch (\Throwable $e) {
            $backupLine = 'Unknown';
        }

        return [
            'date' => Carbon::now()->format('M d, Y'),
            'pending_claims' => $pendingClaims,
            'unpaid_invoices' => $unpaidInvoices,
            'outstanding_php' => $outstanding,
            'high_risk_patients' => static::highRiskReadmissionCount(),
            'backup' => $backupLine,
            'storage_pct' => static::storageUsagePercent(),
        ];
    }
}
