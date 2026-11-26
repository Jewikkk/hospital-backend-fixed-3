<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * One shared, short-lived cache for the whole `settings` table.
 *
 * Before this service every request re-read the same handful of setting keys
 * from MySQL — middleware, layout branding, localization and the bell alone
 * issued 3+ queries, each ~100-300ms over the hosted DB. Now one cached map
 * serves every reader. It is deliberately short-lived (60s) and flushed on
 * every Admin > System Settings save, so admin edits still take effect at once.
 *
 * NOTE: `route:cache` / `event:cache` are intentionally NOT used by the deploy
 * release command — this app registers closures in routes/web.php and event
 * listeners. Only `config:cache` and `view:cache` are safe here.
 */
class SettingsCache
{
    public const KEY = 'hims.settings.all';

    public const TTL_SECONDS = 60;

    /** @var array<string,string|null>|null */
    protected static ?array $loaded = null;

    /**
     * @return array<string,string|null>
     */
    public static function all(): array
    {
        // Tests create/change settings inside a single request and relied on
        // the old per-request caches. Bypass the shared cache there so a save
        // is visible immediately without needing an explicit flush.
        if (app()->runningUnitTests()) {
            return self::$loaded ??= self::load();
        }

        try {
            return Cache::remember(self::KEY, now()->addSeconds(self::TTL_SECONDS), function (): array {
                return self::load();
            });
        } catch (\Throwable $e) {
            // Cache store down (e.g. Redis DNS failure): serve this request
            // from a direct read instead of turning every page into a 500.
            return self::$loaded ??= self::load();
        }
    }

    public static function value(string $key, ?string $default = null): ?string
    {
        try {
            return self::all()[$key] ?? $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /**
     * Invalidate the shared map (called by service flushCache() helpers and
     * after an admin saves System Settings).
     */
    public static function flush(): void
    {
        self::$loaded = null;

        try {
            Cache::forget(self::KEY);
        } catch (\Throwable $e) {
            // Cache failures must never break a settings save.
        }
    }

    /**
     * @return array<string,string|null>
     */
    protected static function load(): array
    {
        try {
            return Setting::pluck('setting_value', 'setting_key')->toArray();
        } catch (\Throwable $e) {
            // Fresh install / DB down: callers fall back to seeder defaults.
            return [];
        }
    }
}
