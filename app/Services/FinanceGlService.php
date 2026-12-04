<?php

namespace App\Services;

use App\Jobs\PostGlEntryJob;
use App\Models\GlJournalOutbox;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The only door into the FIN-CORE outbox.
 *
 * Hooks call a named method with the domain object that just changed. Each one
 * builds a deterministic, idempotent payload and writes it in the caller's
 * transaction; the queue job is dispatched AFTER that transaction commits.
 * With the feature flag off this is a no-op, so seeding and local development
 * never put financial data on the wire.
 */
class FinanceGlService
{
    public function __construct(private readonly FinanceGlPayloadBuilder $builder) {}

    public function invoiceFinalized(Invoice $invoice): void
    {
        $this->enqueue($this->builder->invoiceFinalized($invoice));
    }

    public function invoiceVoided(Invoice $invoice): void
    {
        $this->enqueue($this->builder->invoiceVoided($invoice));
    }

    public function invoiceRestored(Invoice $invoice): void
    {
        $this->enqueue($this->builder->invoiceRestored($invoice));
    }

    public function paymentCompleted(Payment $payment, ?string $claimNo = null): void
    {
        if (round((float) $payment->amount_paid, 2) <= 0) {
            return;
        }

        $this->enqueue($this->builder->paymentCompleted($payment, $claimNo));
    }

    public function paymentRefunded(Payment $reversal, ?Payment $original = null): void
    {
        // Voiding an unpaid bill still writes a zero-value Reversal receipt in
        // the ledger; a zero journal entry would be meaningless to the GL.
        if (round((float) $reversal->amount_paid, 2) <= 0) {
            return;
        }

        $this->enqueue($this->builder->paymentRefunded($reversal, $original));
    }

    private function enqueue(array $built): void
    {
        if (! config('finance.enabled')) {
            return;
        }

        $key = (string) $built['idempotency_key'];

        try {
            $row = GlJournalOutbox::firstOrCreate(
                ['event_key' => $key],
                [
                    'partner' => 'finance_core',
                    'event_type' => $built['event'],
                    'document_type' => $built['document']['type'],
                    'document_no' => $built['document']['no'],
                    'patient_ref' => $built['document']['patient_ref'] ?? null,
                    'admission_ref' => $built['document']['admission_ref'] ?? null,
                    'receipt_no' => $built['links']['receipt_no'] ?? null,
                    'claim_no' => $built['links']['claim_no'] ?? null,
                    'amount' => $built['total_debit'],
                    'payload' => $built,
                    'status' => GlJournalOutbox::STATUS_PENDING,
                ]
            );
        } catch (QueryException $e) {
            // Two requests can race on the unique event_key. The loser already
            // has a committed outbox row; it must not become a second posting.
            $row = GlJournalOutbox::where('event_key', $key)->first();
            if (! $row) {
                throw $e;
            }
        }

        if (! $row->wasRecentlyCreated && $row->status !== GlJournalOutbox::STATUS_PENDING) {
            return;
        }

        // afterCommit runs immediately when no transaction is active. The job
        // therefore never sees an outbox row that a rollback would erase.
        DB::afterCommit(fn () => PostGlEntryJob::dispatch($row->id));
    }
}
