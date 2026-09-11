<?php

namespace App\Services;

/**
 * PII masking for logs, tables and exports.
 *
 * Keeps full values in the database (needed for care/billing) while
 * ensuring derived stores (audit details, admin tables viewed by
 * read-only roles) only carry masked values.
 */
class PiiMasker
{
    public static function maskEmail(?string $email): ?string
    {
        if ($email === null || $email === '') {
            return $email;
        }
        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return '***';
        }
        [$local, $domain] = $parts;
        $first = mb_substr($local, 0, 1);
        $domainParts = explode('.', $domain);
        $domainName = $domainParts[0] ?? $domain;
        $tld = count($domainParts) > 1 ? '.'.end($domainParts) : '';
        $maskedDomain = mb_substr($domainName, 0, 1).'***';

        return $first.'***@'.$maskedDomain.$tld;
    }

    public static function maskPhone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return $phone;
        }
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (strlen($digits) <= 4) {
            return '***';
        }

        return '*** *** '.substr($digits, -4);
    }

    public static function maskName(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return $name;
        }
        $parts = preg_split('/\s+/', trim($name));
        if ($parts === false || count($parts) === 0) {
            return '***';
        }
        $masked = array_map(function (string $part): string {
            if (mb_strlen($part) <= 1) {
                return '*';
            }

            return mb_substr($part, 0, 1).str_repeat('*', max(1, mb_strlen($part) - 1));
        }, $parts);

        return implode(' ', $masked);
    }

    /**
     * Mask known PII keys inside an audit details array.
     *
     * @param  array<string,mixed>  $details
     * @return array<string,mixed>
     */
    public static function maskDetails(array $details): array
    {
        $emailKeys = ['email', 'target_email', 'contact_email'];
        $phoneKeys = ['contact_number', 'phone', 'emergency_contact', 'contact'];
        $nameKeys = ['name', 'patient_name', 'full_name'];

        foreach ($emailKeys as $key) {
            if (isset($details[$key]) && is_string($details[$key])) {
                $details[$key] = self::maskEmail($details[$key]);
            }
        }
        foreach ($phoneKeys as $key) {
            if (isset($details[$key]) && is_string($details[$key])) {
                $details[$key] = self::maskPhone($details[$key]);
            }
        }
        // Names are kept for operational usefulness in most modules, but
        // provide an explicit opt-in mask for highly sensitive exports.
        foreach ($nameKeys as $key) {
            if (isset($details[$key.'_masked']) && $details[$key.'_masked'] === true && isset($details[$key])) {
                $details[$key] = self::maskName((string) $details[$key]);
                unset($details[$key.'_masked']);
            }
        }

        return $details;
    }

    public static function canViewFullPii(?object $user, string $module = 'emr'): bool
    {
        if ($user === null || ! method_exists($user, 'canEditModule')) {
            return false;
        }

        return $user->canEditModule($module);
    }

    /**
     * Clinical roles never see money on the dashboard, even with READ access.
     * Claim amounts count as money.
     */
    public const CLINICAL_MONEY_BLIND_ROLES = [
        'Physician',
        'Nurse',
        'Medical Records Officer',
    ];

    /**
     * Dashboard money visibility: full | totals | none.
     * - full: exact totals + per-row breakdowns + charts.
     * - totals: rounded totals only, breakdowns masked as ₱•••, charts stripped.
     * - none: no peso values at all (counts only).
     */
    public static function moneyLevel(?object $user): string
    {
        if ($user === null || ! method_exists($user, 'canEditModule')) {
            return 'none';
        }
        $role = $user->role ?? '';
        if (in_array($role, self::CLINICAL_MONEY_BLIND_ROLES, true)) {
            return 'none';
        }
        if ($user->canEditModule('billing') || $user->canEditModule('analytics') || $user->canEditModule('claims')) {
            return 'full';
        }
        if (method_exists($user, 'canAccessModule')
            && ($user->canAccessModule('billing') || $user->canAccessModule('analytics') || $user->canAccessModule('claims'))) {
            return 'totals';
        }

        return 'none';
    }

    /** Exact total for full access, rounded short total for totals level, restricted otherwise. */
    public static function formatMoneyTotal(float|int|null $value, string $level): string
    {
        if ($level === 'none') {
            return '— Restricted';
        }
        $v = (float) ($value ?? 0);
        if ($level === 'totals') {
            return '₱'.self::shortMoney($v);
        }

        return '₱'.number_format($v);
    }

    /** Per-row breakdown: exact only for full, otherwise masked. */
    public static function maskMoneyRow(float|int|null $value, string $level, int $decimals = 2): string
    {
        if ($level !== 'full') {
            return '₱ •••';
        }

        return '₱'.number_format((float) ($value ?? 0), $decimals);
    }

    /** 1,234,567 -> 1.2M / 45.6K for totals-level display. */
    public static function shortMoney(float $value): string
    {
        $abs = abs($value);
        if ($abs >= 1000000) {
            return rtrim(rtrim(number_format($value / 1000000, 1), '0'), '.').'M';
        }
        if ($abs >= 1000) {
            return rtrim(rtrim(number_format($value / 1000, 1), '0'), '.').'K';
        }

        return (string) number_format($value);
    }
}
