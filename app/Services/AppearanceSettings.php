<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Single reader for System Settings > Appearance.
 *
 * Accent color is surfaced as CSS-variable overrides in the main layout,
 * theme/sidebar/font/density as html/body hooks. Every key falls back to
 * its seeder default so the UI is unchanged until an admin saves.
 */
class AppearanceSettings
{
    /** @var array<string,string|null> */
    protected static array $cache = [];

    /** Accent choices offered by the Appearance tab. */
    public const ACCENTS = ['#0AA66A', '#2563EB', '#7C5CFC', '#D97706', '#DC2626', '#0AA6C9'];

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

    public static function accent(): string
    {
        $raw = strtoupper(trim((string) static::get('accent_color', '#0AA66A')));

        return in_array($raw, self::ACCENTS, true) ? $raw : '#0AA66A';
    }

    public static function theme(): string
    {
        $theme = (string) static::get('interface_theme', 'Light');

        return in_array($theme, ['Light', 'Dark', 'System Default'], true) ? $theme : 'Light';
    }

    public static function isDark(): bool
    {
        return static::theme() === 'Dark';
    }

    public static function sidebarCollapsedByDefault(): bool
    {
        return static::get('sidebar_style', 'Expanded') === 'Collapsed by default';
    }

    public static function fontScale(): float
    {
        return match (static::get('font_size', 'Default')) {
            'Large' => 1.06,
            'Extra Large' => 1.12,
            default => 1.0,
        };
    }

    public static function tableCompact(): bool
    {
        return static::get('table_density', 'Comfortable') === 'Compact';
    }

    /**
     * Derive hover/dark/light companions from the accent hex so buttons,
     * badges, and tints follow the chosen color.
     *
     * @return array{primary: string, hover: string, dark: string, light: string}
     */
    public static function accentPalette(): array
    {
        $hex = static::accent();
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));

        $mix = function (int $r2, int $g2, int $b2, float $t) use ($r, $g, $b): string {
            return sprintf('#%02X%02X%02X',
                (int) round($r + ($r2 - $r) * $t),
                (int) round($g + ($g2 - $g) * $t),
                (int) round($b + ($b2 - $b) * $t),
            );
        };

        return [
            'primary' => $hex,
            'hover' => $mix(0, 0, 0, 0.12),
            'dark' => $mix(0, 0, 0, 0.22),
            'light' => $mix(255, 255, 255, 0.88),
        ];
    }

    /**
     * Body classes reflecting density preferences.
     */
    public static function bodyClasses(): string
    {
        $classes = [];
        if (static::tableCompact()) {
            $classes[] = 'table-compact';
        }

        return implode(' ', $classes);
    }

    /**
     * Inline <style> block overriding the design-system variables.
     * Rendered unescaped in layouts' <head>.
     */
    public static function cssVariables(): string
    {
        $p = static::accentPalette();
        $fontScale = static::fontScale();
        $css = ":root{--primary:{$p['primary']};--primary-hover:{$p['hover']};--primary-dark:{$p['dark']};--primary-light:{$p['light']};--font-scale:{$fontScale};}";
        $css .= 'html{zoom:calc(var(--ui-scale, 1) * var(--font-scale, 1));}';

        return "<style id=\"ss-appearance-vars\">{$css}</style>";
    }
}
