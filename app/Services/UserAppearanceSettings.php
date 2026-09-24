<?php

namespace App\Services;

use App\Models\User;

/**
 * Per-user appearance preferences overriding System Settings > Appearance.
 *
 * Null pref = follow global. Values validated on save in ProfileController.
 * Read path never breaks: falls back to AppearanceSettings globals.
 */
class UserAppearanceSettings
{
    public const THEMES = ['Light', 'Dark', 'System Default'];

    public const FONTS = ['Default', 'Large', 'Extra Large'];

    public const DENSITIES = ['Comfortable', 'Compact'];

    public const SIDEBARS = ['Expanded', 'Collapsed by default'];

    public static function for(?User $user): array
    {
        return [
            'theme' => self::pick($user?->theme_pref, AppearanceSettings::theme(), self::THEMES),
            'accent' => self::pickAccent($user?->accent_pref),
            'font' => self::pick($user?->font_pref, (string) AppearanceSettings::get('font_size', 'Default'), self::FONTS),
            'density' => self::pick($user?->density_pref, (string) AppearanceSettings::get('table_density', 'Comfortable'), self::DENSITIES),
            'sidebar' => self::pick($user?->sidebar_pref, (string) AppearanceSettings::get('sidebar_style', 'Expanded'), self::SIDEBARS),
        ];
    }

    public static function themeFor(?User $user): string
    {
        return self::for($user)['theme'];
    }

    public static function accentFor(?User $user): string
    {
        return self::for($user)['accent'];
    }

    public static function isDarkFor(?User $user): bool
    {
        return self::themeFor($user) === 'Dark';
    }

    public static function sidebarCollapsedFor(?User $user): bool
    {
        return self::for($user)['sidebar'] === 'Collapsed by default';
    }

    public static function fontScaleFor(?User $user): float
    {
        return match (self::for($user)['font']) {
            'Large' => 1.06,
            'Extra Large' => 1.12,
            default => 1.0,
        };
    }

    public static function tableCompactFor(?User $user): bool
    {
        return self::for($user)['density'] === 'Compact';
    }

    public static function bodyClassesFor(?User $user): string
    {
        return self::tableCompactFor($user) ? 'table-compact' : '';
    }

    public static function cssVariablesFor(?User $user): string
    {
        $prefs = self::for($user);
        $hex = $prefs['accent'];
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
        $primary = $hex;
        $hover = $mix(0, 0, 0, 0.12);
        $dark = $mix(0, 0, 0, 0.22);
        $light = $mix(255, 255, 255, 0.88);
        $scale = self::fontScaleFor($user);
        $css = ":root{--primary:{$primary};--primary-hover:{$hover};--primary-dark:{$dark};--primary-light:{$light};--font-scale:{$scale};}";
        $css .= 'html{zoom:calc(var(--ui-scale, 1) * var(--font-scale, 1));}';

        return "<style id=\"ss-appearance-vars\">{$css}</style>";
    }

    private static function pick(?string $pref, string $global, array $allowed): string
    {
        if (is_string($pref) && in_array($pref, $allowed, true)) {
            return $pref;
        }

        return in_array($global, $allowed, true) ? $global : $allowed[0];
    }

    private static function pickAccent(?string $pref): string
    {
        $raw = strtoupper(trim((string) ($pref ?: AppearanceSettings::accent())));

        return in_array($raw, AppearanceSettings::ACCENTS, true) ? $raw : '#0AA66A';
    }
}
