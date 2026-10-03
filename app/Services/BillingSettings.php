<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Single reader for Billing + Insurance/Claims system settings.
 *
 * Every key has a safe fallback matching the seeder defaults, so behavior
 * stays identical when an admin never touches System Settings. Results are
 * cached per request; tests should call ::flushCache() after seeding.
 */
class BillingSettings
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

    // ---- Numbering -----------------------------------------------------

    /**
     * Invoice prefix sanitized to a safe alphabet (upper-cased).
     * Falls back to INV- so sequences never break on junk input.
     */
    public static function invoicePrefix(): string
    {
        return static::sanitizePrefix(static::get('invoice_prefix', 'INV-'), 'INV-');
    }

    public static function receiptPrefix(): string
    {
        return static::sanitizePrefix(static::get('receipt_prefix', 'RCPT-'), 'RCPT-');
    }

    /**
     * Claim format tokens: YYYY = 4-digit year, one run of # = zero-padded
     * sequence width (default 4). e.g. CLM-YYYY-#### -> prefix CLM-2026-, width 4.
     *
     * @return array{prefix: string, width: int}
     */
    public static function claimNumberParts(): array
    {
        $format = trim((string) static::get('claim_number_format', 'CLM-YYYY-####'));
        if ($format === '') {
            $format = 'CLM-YYYY-####';
        }

        $year = now()->format('Y');
        $width = 4;
        if (preg_match('/(#+)/', $format, $m)) {
            $width = min(max(strlen($m[1]), 2), 8);
            $resolved = str_replace($m[1], str_repeat('#', $width), $format);
        } else {
            $resolved = rtrim($format, '- ') . '-####';
        }
        $resolved = str_replace('YYYY', $year, $resolved);
        // Prefix is everything up to the # run; sanitize the literal part.
        $pos = strpos($resolved, '#');
        $literal = substr($resolved, 0, $pos);
        $prefix = static::sanitizePrefix($literal, 'CLM-' . $year . '-');

        return ['prefix' => $prefix, 'width' => $width];
    }

    protected static function sanitizePrefix(string $raw, string $fallback): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9\-]/i', '', trim($raw)) ?? '');
        if ($clean === '' || $clean === '-') {
            return $fallback;
        }
        // Prefixes must end with a separator so numbers stay readable.
        if (! str_ends_with($clean, '-')) {
            $clean .= '-';
        }

        return substr($clean, 0, 21);
    }

    // ---- Totals ---------------------------------------------------------

    public static function taxRate(): float
    {
        $rate = (float) static::get('default_tax_rate', '12');

        return min(max($rate, 0.0), 100.0);
    }

    public static function roundingMethod(): string
    {
        return (string) static::get('rounding_method', 'Round to nearest ₱0.01');
    }

    public static function applyRounding(float $amount): float
    {
        return match (static::roundingMethod()) {
            'Round down to ₱0.01' => floor($amount * 100) / 100,
            'Round up to ₱1.00' => (float) ceil($amount),
            'No rounding' => round($amount, 2),
            default => round($amount, 2),
        };
    }

    /**
     * @return array{subtotal: float, tax_rate: float, tax_amount: float, total: float}
     */
    public static function computeInvoiceTotal(array $items): array
    {
        $subtotal = round(collect($items)->sum(fn ($item) => (float) ($item['amount'] ?? 0)), 2);
        $rate = static::taxRate();
        $tax = round($subtotal * $rate / 100, 2);

        return [
            'subtotal' => $subtotal,
            'tax_rate' => $rate,
            'tax_amount' => $tax,
            'total' => static::applyRounding($subtotal + $tax),
        ];
    }

    // ---- Terms / due dates ------------------------------------------------

    public static function paymentTerms(): string
    {
        return (string) static::get('default_payment_terms', 'Due upon discharge');
    }

    public static function graceDays(): int
    {
        $fromTerms = match (static::paymentTerms()) {
            'Due in 7 days' => 7,
            'Due in 15 days' => 15,
            'Due in 30 days' => 30,
            default => null,
        };
        if ($fromTerms !== null) {
            return $fromTerms;
        }

        return (int) static::get('late_payment_grace_period', '7');
    }

    public static function dueDateFor(string|Carbon $invoiceDate): Carbon
    {
        return Carbon::parse($invoiceDate)->startOfDay()->addDays(static::graceDays());
    }

    // ---- Billing toggles ---------------------------------------------------

    public static function autoGenerateReceipt(): bool
    {
        return static::enabled('auto_generate_receipt', '1');
    }

    public static function sendInvoiceEmail(): bool
    {
        return static::enabled('send_invoice_email', '1');
    }

    // ---- Step-up authorization ---------------------------------------------

    /**
     * How long one step-up verification keeps working.
     *
     * Short enough that a verification is about the action in front of you,
     * long enough that finalizing four bills in a row does not demand four
     * codes. Ten minutes is the billing-officer equivalent of the idle session
     * timeout being 30.
     */
    public static function stepUpWindowMinutes(): int
    {
        return max(1, (int) static::get('billing_stepup_window_minutes', '10'));
    }

    /**
     * Whether finalizing or voiding demands a second factor.
     *
     * Off by default, and the reason is the enrollment gap rather than a
     * security judgement: `mfa_required_*` is seeded to '0' for every role, so
     * `mfa.enrolled` middleware is inert and a freshly seeded Billing Officer
     * has no second factor at all. Requiring one out of the box would lock
     * them out of the only way to post a bill.
     *
     * When on, a user with no enrolled method cannot step up at all and must
     * enrol first. When off, they fall back to re-entering their password,
     * which is the step-up this application already uses for its two
     * force-delete actions.
     */
    public static function stepUpRequiresMfa(): bool
    {
        return static::enabled('billing_stepup_requires_mfa', '0');
    }

    /** Max code guesses per user per IP, matching the login challenge. */
    public static function stepUpMaxAttempts(): int
    {
        return 5;
    }

    /** Seconds a user is locked out after exhausting their guesses. */
    public static function stepUpDecaySeconds(): int
    {
        return 300;
    }

    // ---- Claims -------------------------------------------------------------

    public static function defaultInsuranceProvider(): string
    {
        return (string) static::get('default_insurance_provider', 'PhilHealth');
    }

    public static function submissionDeadlineDays(): int
    {
        return (int) static::get('claim_submission_deadline', '60');
    }

    public static function appealWindowDays(): int
    {
        return (int) static::get('appeal_window', '15');
    }

    public static function submissionDeadlineFor(string|Carbon $dateFiled): Carbon
    {
        return Carbon::parse($dateFiled)->startOfDay()->addDays(static::submissionDeadlineDays());
    }

    public static function appealDeadlineFor(object $claim): ?Carbon
    {
        $anchor = $claim->date_approved ?? $claim->updated_at ?? null;
        if ($anchor === null) {
            return null;
        }

        return Carbon::parse($anchor)->startOfDay()->addDays(static::appealWindowDays());
    }

    public static function autoSubmitClaims(): bool
    {
        return static::enabled('auto_submit_claims', '0');
    }

    public static function requireClaimDocVerification(): bool
    {
        return static::enabled('require_claim_doc_verification', '1');
    }

    public static function notifyClaimStatus(): bool
    {
        return static::enabled('notify_claim_status', '1');
    }

    /**
     * The only payment methods a new payment may be recorded with.
     *
     * The forms previously offered GCash, Maya, BDO Bank and PhilHealth. Two
     * of those are payers rather than methods — PhilHealth is the insurer,
     * and a claim's insurance_provider already records who is paying — and
     * naming specific providers in the method field made the ledger read like
     * the hospital only accepts certain wallets and banks. The four below are
     * the categories the money actually arrives in.
     *
     * Historical rows keep whatever they were written with; the list only
     * constrains new entries.
     */
    public static function paymentMethods(): array
    {
        return ['Cash', 'Card', 'Bank Transfer', 'E-wallet'];
    }

    /**
     * Payers that are not tied to a specific insurer.
     *
     * Insurer names are not listed here: a payment's payer follows the claim's
     * insurance_provider, so a fixed list would go stale the moment a new
     * insurer is configured.
     */
    public static function genericPayers(): array
    {
        return ['Patient', 'PhilHealth', 'HMO', 'Company', 'Other'];
    }

    /**
     * Whether an approved-but-unremitted insurance credit satisfies the
     * discharge gate.
     *
     * On by default: once an insurer has approved a claim the patient is no
     * longer the one paying, so blocking them until the remittance clears
     * would hold a bed hostage. Turn it off to require the insurer's money to
     * actually land first.
     */
    public static function creditsUnblockDischarge(): bool
    {
        return static::enabled('insurance_credit_unblocks_discharge', '1');
    }

    /**
     * Claims stuck before a decision that still have unverified documents.
     */
    public static function hasUnverifiedDocuments(object $claim): bool
    {
        $documents = $claim->relationLoaded('documents') ? $claim->documents : $claim->documents()->get(['status']);

        foreach ($documents as $doc) {
            if (strcasecmp((string) $doc->status, 'Verified') !== 0) {
                return true;
            }
        }

        return false;
    }
}
