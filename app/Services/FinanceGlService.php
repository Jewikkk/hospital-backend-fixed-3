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

    /** Restore of a voided paid bill: reinstate the cash leg the void reversed. */
    public function paymentRestored(Payment $voidReversal, Invoice $invoice): void
    {
        if (round((float) $voidReversal->amount_paid, 2) <= 0) {
            return;
        }

        $this->enqueue($this->builder->voidReversalReinstated($voidReversal, $invoice));
    }

    private function enqueue(array $built): void
    {
        if (! config('finance.enabled')) {
            return;
        }

        $key = (string) $built['idempotency_key'];

        // Hard balance guard. An invalid entry is PERSISTED as REJECTED (so it
        // is visible in the outbox monitor) but never dispatched — and never
        // thrown, because several hooks run inside the billing transaction and
        // an exception there would roll back real money over an integration
        // defect. The billing mutation stands; a human fixes the data/mapping
        // and re-queues.
        $error = FinanceGlPayloadBuilder::validationError($built);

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
                    'amount' => is_numeric($built['total_debit'] ?? null) ? $built['total_debit'] : 0,
                    'payload' => $built,
                    'status' => $error !== null ? GlJournalOutbox::STATUS_REJECTED : GlJournalOutbox::STATUS_PENDING,
                    'last_error' => $error,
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

        if ($error !== null) {
            if ($row->wasRecentlyCreated) {
                AuditLogger::log(
                    "FIN-CORE journal entry refused before dispatch — {$key}: {$error}",
                    'Integrations',
                    ['outbox_id' => $row->id, 'event_key' => $key, 'event_type' => $built['event']],
                    'Critical',
                    'Failed'
                );
            }

            return;
        }

        if (! $row->wasRecentlyCreated && $row->status !== GlJournalOutbox::STATUS_PENDING) {
            return;
        }

        // afterCommit runs immediately when no transaction is active. The job
        // therefore never sees an outbox row that a rollback would erase.
        DB::afterCommit(fn () => PostGlEntryJob::dispatch($row->id));
    }
}
