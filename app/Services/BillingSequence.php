<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Document numbers for the billing module.
 *
 * Extracted from BillingController because automatic bill generation needs an
 * invoice number too, and two implementations of a sequence allocator is exactly
 * the kind of drift that produces a reused number: the row lock, the
 * never-reuse-a-voided-number rule and the legacy-suffix backstop all have to be
 * identical in both copies or one of them will eventually hand out a duplicate.
 */
class BillingSequence
{
    /**
     * Issue #50 Secure Design — atomic counter from the locked
     * billing_sequences row. Concurrent creators serialize on the row lock
     * instead of racing on SELECT COUNT; the unique constraint plus the
     * exists-loop in the callers remain as a backstop.
     */
    public function nextSequence(string $name): int
    {
        return DB::transaction(function () use ($name) {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $row = DB::table('billing_sequences')->where('name', $name)->lockForUpdate()->first();

                if ($row) {
                    $next = (int) $row->last_number + 1;
                    DB::table('billing_sequences')->where('name', $name)->update([
                        'last_number' => $next,
                        'updated_at' => now(),
                    ]);

                    return $next;
                }

                $next = 1 + $this->maxExistingSequenceSuffix($name);

                try {
                    DB::table('billing_sequences')->insert([
                        'name' => $name,
                        'last_number' => $next,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return $next;
                } catch (QueryException) {
                    // Lost first-create race: retry and take the locked path.
                    continue;
                }
            }

            // Fallback: re-read locked row (should be unreachable).
            $row = DB::table('billing_sequences')->where('name', $name)->lockForUpdate()->first();

            return $row ? ((int) $row->last_number + 1) : 1;
        });
    }

    /**
     * Highest numeric suffix already stored (including soft-deleted rows,
     * whose numbers are never reused) for a sequence prefix, so a fresh
     * counter starts above legacy data.
     */
    public function maxExistingSequenceSuffix(string $prefix): int
    {
        $invoicePrefix = BillingSettings::invoicePrefix();

        if ($prefix !== '' && str_starts_with($prefix, $invoicePrefix)) {
            return (int) Invoice::withTrashed()->where('invoice_no', 'like', $prefix.'%')
                ->get(['invoice_no'])
                ->map(fn ($inv) => (int) substr($inv->invoice_no, strlen($prefix)))
                ->max();
        }

        return (int) Payment::where('receipt_no', 'like', $prefix.'%')
            ->get(['receipt_no'])
            ->map(fn ($p) => (int) substr($p->receipt_no, strlen($prefix)))
            ->max();
    }

    /** Format: {prefix}YYYY-MMDD-#### (default INV-2026-0811-0007). */
    public function nextInvoiceNo(): string
    {
        $prefix = BillingSettings::invoicePrefix().now()->format('Y').'-'.now()->format('md').'-';
        $seq = $this->nextSequence($prefix);

        do {
            $candidate = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
            // withTrashed: voided (soft-deleted) numbers are never reused.
        } while (Invoice::withTrashed()->where('invoice_no', $candidate)->exists());

        return $candidate;
    }

    /** Format: {prefix}YYYY-#### (default RCPT-2026-0459). */
    public function nextReceiptNo(): string
    {
        $prefix = BillingSettings::receiptPrefix().now()->format('Y').'-';
        $seq = $this->nextSequence($prefix);

        do {
            $candidate = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (Payment::where('receipt_no', $candidate)->exists());

        return $candidate;
    }
}
