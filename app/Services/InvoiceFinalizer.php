<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Posts a reviewed draft as a receivable.
 *
 * The money side of finalization - re-pricing from the lines as they now stand,
 * clearing the draft key, stamping who posted it and why - used to live inside
 * BillingController::finalizeInvoice(). That is fine right up until something
 * other than the controller needs to post a bill, at which point the only
 * options are to fake the status or to copy the block and let the two drift.
 *
 * The seeder is that second caller. It used to create its invoices already
 * "finalized" by typing the status in, which meant the demo data was never put
 * through the rules the application enforces: it skipped the draft-to-receivable
 * transition entirely, and nothing checked that a bill's total actually agreed
 * with the lines underneath it. It now calls this class, so seeded bills are
 * posted by the same code that posts a real one.
 *
 * Step-up verification deliberately stays OUT of here. Re-authentication is a
 * property of the request and of the person making it; this class is handed an
 * actor who has already been verified, and is responsible only for the
 * irreversible part.
 */
class InvoiceFinalizer
{
    /**
     * Finalize one draft and return it, refreshed.
     *
     * Idempotent only in the sense that it refuses: a draft finalized twice is
     * an error rather than a second posting, because posting twice would move
     * the same money into receivable twice.
     *
     * @throws \RuntimeException if it is no longer a draft, or has no lines
     */
    public function finalize(Invoice $draft, ?User $actor, string $reason): Invoice
    {
        return DB::transaction(function () use ($draft, $actor, $reason) {
            $locked = Invoice::withDrafts()->where('id', $draft->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isDraft()) {
                throw new \RuntimeException("Invoice {$locked->invoice_no} was already finalized.");
            }

            if ($locked->items->isEmpty()) {
                throw new \RuntimeException('This draft has no line items, so there is nothing to post.');
            }

            // Re-price from the lines as they now stand. A draft may have been
            // adjusted by hand since it was generated, and the stored total has
            // to be the sum of what is actually on the bill - including VAT,
            // which computeInvoiceTotal adds on top of the subtotal.
            $pricing = BillingSettings::computeInvoiceTotal(
                $locked->items->map(fn ($item) => ['amount' => (float) $item->amount])->all()
            );

            $locked->forceFill([
                'status' => Invoice::STATUS_UNPAID,
                // Cleared, so the unique index frees up and a fresh draft can be
                // generated for this stay if more charges land.
                'open_draft_key' => null,
                'total_amount' => $pricing['total'],
                'tax_rate' => $pricing['tax_rate'],
                'tax_amount' => $pricing['tax_amount'],
                'finalized_at' => now(),
                'finalized_by' => $actor?->id,
            ])->save();

            // A finalized bill with a null due date would never age, so make
            // sure the terms are applied now rather than at generation time.
            $locked->due_date = BillingSettings::dueDateFor($locked->invoice_date ?? now());

            if ($locked->refreshOverdueStatus()) {
                $locked->save();
            }

            AuditLogger::log(
                "Finalized invoice {$locked->invoice_no} as a receivable (PHP ".number_format((float) $locked->total_amount, 2).", reason: {$reason})",
                'Billing & Discharge',
                json_encode([
                    'invoice_id' => $locked->id,
                    'invoice_no' => $locked->invoice_no,
                    'patient_id' => $locked->patient_id,
                    'admission_id' => $locked->admission_id,
                    'total_amount' => (float) $locked->total_amount,
                    'finalized_by' => $actor?->id,
                    'finalized_at' => now()->toIso8601String(),
                    'reason' => $reason,
                ]),
                'Warning',
                'Success',
                $actor
            );

            // FIN-CORE GL: the finalized bill is now a receivable. The service
            // writes its journal entry in this transaction and dispatches the
            // delivery job only after the commit above succeeds.
            app(FinanceGlService::class)->invoiceFinalized($locked);

            return $locked;
        });
    }
}
