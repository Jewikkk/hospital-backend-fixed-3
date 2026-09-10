<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Single reader for System Settings > System Maintenance + Documents.
 *
 * Retention windows, purge frequency, cache lifetime, upload rules, and
 * the maintenance-mode gate live here. Every key falls back to its
 * seeder default so behavior is unchanged until an admin saves.
 */
class MaintenanceSettings
{
    /** @var array<string,string|null> */
    protected static array $cache = [];

    /** Extensions the app can safely accept (upload rules intersect this). */
    public const SAFE_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];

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

    public static function enabled(string $key, string $default = '0'): bool
    {
        return static::get($key, $default) === '1';
    }

    // ---- Maintenance mode -------------------------------------------------

    public static function maintenanceMode(): bool
    {
        return static::enabled('maintenance_mode', '0');
    }

    public static function scheduledWindow(): string
    {
        return (string) static::get('maintenance_scheduled_window', 'Not scheduled');
    }

    public static function maintenanceMessage(): string
    {
        return (string) static::get('maintenance_message', 'HIMS is undergoing scheduled maintenance.');
    }

    // ---- Retention / purge / cache -----------------------------------------

    public static function logRetentionDays(): int
    {
        $days = (int) static::get('log_retention_period', static::get('audit_log_retention_days', '365'));

        return min(max($days, 1), 3650);
    }

    public static function purgeFrequency(): string
    {
        $freq = (string) static::get('auto_purge_temp_files', 'Weekly');

        return in_array($freq, ['Daily', 'Weekly', 'Monthly', 'Disabled'], true) ? $freq : 'Weekly';
    }

    public static function shouldPurgeToday(): bool
    {
        return match (static::purgeFrequency()) {
            'Daily' => true,
            'Weekly' => now()->isMonday(),
            'Monthly' => now()->day === 1,
            default => false,
        };
    }

    public static function cacheLifetimeHours(): int
    {
        $hours = (int) static::get('cache_lifetime', '24');

        return in_array($hours, [1, 6, 12, 24, 48], true) ? $hours : 24;
    }

    public static function cacheTtlSeconds(): int
    {
        return static::cacheLifetimeHours() * 3600;
    }

    // ---- Documents ----------------------------------------------------------

    public static function maxUploadKb(): int
    {
        $mb = (int) static::get('max_file_size', '10');

        return (in_array($mb, [5, 10, 25, 50], true) ? $mb : 10) * 1024;
    }

    /**
     * @return array<int, string> lowercase extensions, safe-listed.
     */
    public static function allowedExtensions(): array
    {
        $raw = strtolower((string) static::get('allowed_file_types', 'PDF, JPG, PNG, DOCX'));
        $parts = preg_split('/[^a-z0-9]+/', $raw) ?: [];
        $exts = array_values(array_intersect(array_unique(array_filter($parts)), self::SAFE_EXTENSIONS));

        return $exts !== [] ? $exts : ['pdf', 'jpg', 'jpeg', 'png', 'docx'];
    }

    public static function documentRetentionYears(): int
    {
        $years = (int) static::get('document_retention_period', '7');

        return in_array($years, [3, 5, 7, 10], true) ? $years : 7;
    }

    public static function watermark(): string
    {
        return (string) static::get('default_watermark', 'Hospital Logo + Timestamp');
    }

    public static function requireVerification(): bool
    {
        return static::enabled('require_document_verification', '1');
    }

    public static function autoFlagExpiring(): bool
    {
        return static::enabled('auto_flag_expiring_documents', '1');
    }

    public static function retentionExpiresAt(string|Carbon|\DateTimeInterface $uploadedAt): Carbon
    {
        return Carbon::parse($uploadedAt)->startOfDay()->addYears(static::documentRetentionYears());
    }

    public static function isRetentionExpired(string|Carbon|\DateTimeInterface $uploadedAt): bool
    {
        return now()->greaterThan(static::retentionExpiresAt($uploadedAt)->endOfDay());
    }

    /**
     * Within 14 days of retention expiry (and not yet expired).
     */
    public static function isExpiringSoon(string|Carbon|\DateTimeInterface $uploadedAt): bool
    {
        $expiry = static::retentionExpiresAt($uploadedAt);

        return now()->lessThanOrEqualTo($expiry->copy()->endOfDay())
            && now()->greaterThanOrEqualTo($expiry->copy()->subDays(14)->startOfDay());
    }
}
