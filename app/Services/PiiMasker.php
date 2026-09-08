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
}
