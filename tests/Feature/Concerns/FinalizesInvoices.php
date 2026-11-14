<?php

namespace Tests\Feature\Concerns;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingSettings;

/**
 * Helpers for tests that need a *receivable* rather than a draft.
 *
 * Invoice creation now produces a Draft that is excluded from every balance and
 * KPI, and finalizing is the gate that posts it. Tests that need money in the
 * system have to cross that gate - either through finalizeInvoice(), which does
 * it the way an officer would, or through receivableFor(), which is for
 * fixtures that only care about the arithmetic and have no business pretending
 * to be a reviewed bill.
 *
 * Kept in a trait rather than duplicated because the temptation, once the draft
 * scope exists, is to just add ->withDrafts() to a query that was only ever
 * reaching for the newest row - which quietly asserts that drafts are money.
 */
trait FinalizesInvoices
{
    /**
     * Post a draft as a receivable through the real endpoint.
     *
     * The UserFactory hashes exactly 'password', and a user with no second
     * factor enrolled satisfies a step-up by re-entering it.
     */
    protected function finalizeInvoice(Invoice $invoice, string $reason = 'Test finalization.'): Invoice
    {
        $this->post(route('billing.invoices.finalize', $invoice->id), [
            'reason' => $reason,
            'password' => 'password',
        ]);

        return $invoice->refresh();
    }

    /**
     * A finalized invoice fixture, bypassing the draft lifecycle.
     *
     * @param  array<string,mixed>  $overrides  merged over the defaults
     */
    protected function receivableFor(Patient $patient, float $amount = 5000.00, ?User $actor = null, array $overrides = []): Invoice
    {
        $invoice = Invoice::create(array_merge([
            'invoice_no' => 'INV-T-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'total_amount' => $amount,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'paid_amount' => 0,
            'status' => Invoice::STATUS_UNPAID,
            'finalized_at' => now(),
            'finalized_by' => $actor?->id,
        ], $overrides));

        $invoice->items()->create([
            'description' => 'Room & Board',
            'amount' => $amount,
            'source_type' => InvoiceItem::SOURCE_MANUAL,
        ]);

        return $invoice;
    }

    /** Zero VAT, so assertions can compare against the line subtotal. */
    protected function noVat(): void
    {
        Setting::updateOrCreate(
            ['setting_key' => 'default_tax_rate'],
            ['setting_value' => '0', 'group' => 'billing']
        );
        BillingSettings::flushCache();
    }
}
