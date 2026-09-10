<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Single reader for System Settings > Localization.
 *
 * Timezone/locale/week-start are applied per request by
 * ApplyDisplaySettings middleware; date/time/currency/number helpers
 * below are the display path for blades, mailables, and exports.
 */
class LocaleSettings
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

    public static function timezone(): string
    {
        $tz = (string) static::get('timezone', 'Asia/Manila');
        if (! in_array($tz, timezone_identifiers_list(), true)) {
            return 'Asia/Manila';
        }

        return $tz;
    }

    /**
     * App locale code: English (US) -> en, Filipino -> fil (so Carbon
     * relative timestamps like the notification bell localize too).
     */
    public static function locale(): string
    {
        return static::get('system_language', 'English (US)') === 'Filipino' ? 'fil' : 'en';
    }

    public static function weekStartsMonday(): bool
    {
        return static::get('first_day_of_week', 'Sunday') === 'Monday';
    }

    /**
     * Start of the week containing $date per the First Day of Week setting.
     * Computed explicitly (Carbon 3 derives week starts from locale, which
     * carries language — not the admin's region preference).
     */
    public static function startOfWeek(string|Carbon|\DateTimeInterface|null $date = null): Carbon
    {
        $day = $date === null || $date === '' ? now() : Carbon::parse($date);
        $mondayBased = ((int) $day->format('N')) - 1; // Mon=0 … Sun=6
        $offset = static::weekStartsMonday() ? $mondayBased : ((int) $day->format('w')); // Sun=0 … Sat=6

        return $day->copy()->startOfDay()->subDays($offset);
    }

    public static function dateFormat(): string
    {
        $formats = [
            'MMM DD, YYYY' => 'M d, Y',
            'DD/MM/YYYY' => 'd/m/Y',
            'MM/DD/YYYY' => 'm/d/Y',
            'YYYY-MM-DD' => 'Y-m-d',
        ];

        return $formats[static::get('date_format', 'MMM DD, YYYY')] ?? 'M d, Y';
    }

    public static function timeFormat(): string
    {
        return static::get('time_format', '12 Hour') === '24 Hour' ? 'H:i' : 'h:i A';
    }

    public static function currencySymbol(): string
    {
        return match (static::get('currency', 'PHP (₱)')) {
            'USD ($)' => '$',
            'EUR (€)' => '€',
            default => '₱',
        };
    }

    /**
     * @return array{thousands: string, decimal: string}
     */
    public static function numberSeparators(): array
    {
        return static::get('number_format', '1,234.56') === '1.234,56'
            ? ['thousands' => '.', 'decimal' => ',']
            : ['thousands' => ',', 'decimal' => '.'];
    }

    public static function formatDate(string|Carbon|\DateTimeInterface|null $date): string
    {
        if ($date === null || $date === '') {
            return '-';
        }

        try {
            return Carbon::parse($date)->format(static::dateFormat());
        } catch (\Throwable $e) {
            return '-';
        }
    }

    public static function formatTime(string|Carbon|\DateTimeInterface|null $date): string
    {
        if ($date === null || $date === '') {
            return '-';
        }

        try {
            return Carbon::parse($date)->format(static::timeFormat());
        } catch (\Throwable $e) {
            return '-';
        }
    }

    public static function formatDateTime(string|Carbon|\DateTimeInterface|null $date): string
    {
        if ($date === null || $date === '') {
            return '-';
        }

        try {
            return Carbon::parse($date)->format(static::dateFormat() . ' ' . static::timeFormat());
        } catch (\Throwable $e) {
            return '-';
        }
    }

    public static function money(float|int|string|null $amount, int $decimals = 2): string
    {
        $sep = static::numberSeparators();

        return static::currencySymbol() . number_format((float) ($amount ?? 0), $decimals, $sep['decimal'], $sep['thousands']);
    }

    public static function measurementUnits(): string
    {
        $units = (string) static::get('measurement_units', 'Metric (kg, cm)');

        return in_array($units, ['Metric (kg, cm)', 'Imperial (lb, in)'], true) ? $units : 'Metric (kg, cm)';
    }
}
