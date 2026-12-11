<?php

namespace App\Services;

use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Builds one FIN-CORE journal-entry payload per billing event.
 *
 * Pure with respect to the database: it reads models and config only. The outbox
 * service owns persistence and the job owns delivery, so a payload can be tested
 * without a queue, a network call, or a FIN-CORE account.
 *
 * Money is always emitted as a fixed-point string. Floats are rounded to cents
 * before formatting so a PHP locale cannot turn "1180.00" into "1,180.00".
 */
class FinanceGlPayloadBuilder
{
    public function __construct(private readonly FinanceAccountMap $accounts) {}

    /** Invoice became a receivable: DR AR, CR revenue (+ output VAT). */
    public function invoiceFinalized(
        Invoice $invoice,
        ?Carbon $occurredAt = null,
        ?string $eventKey = null,
        ?string $eventType = null,
    ): array {
        $total = round((float) $invoice->total_amount, 2);
        $tax = round((float) ($invoice->tax_amount ?? 0), 2);
        $revenue = round($total - $tax, 2);

        $lines = [
            $this->line($this->accounts->accountsReceivable(), $total, 0, 'Patient receivable'),
            $this->line($this->accounts->revenue($invoice->department), 0, $revenue, 'Service revenue'),
        ];
        if ($tax > 0) {
            $lines[] = $this->line($this->accounts->outputVat(), 0, $tax, 'Output VAT');
        }

        return $this->envelope(
            eventKey: $eventKey ?? $invoice->invoice_no.':finalized',
            eventType: $eventType ?? 'invoice.finalized',
            documentType: 'INV',
            documentNo: $invoice->invoice_no,
            invoice: $invoice,
            occurredAt: $occurredAt ?? $invoice->finalized_at ?? $invoice->created_at ?? now(),
            amount: $total,
            lines: $lines,
            links: ['invoice_no' => $invoice->invoice_no],
            extra: [
                'business_date' => $invoice->invoice_date?->toDateString(),
                'due_date' => $invoice->due_date?->toDateString(),
                'tax_rate' => $invoice->tax_rate !== null ? $this->money($invoice->tax_rate) : null,
                'department' => $invoice->department,
            ]
        );
    }

    /** Money taken: DR cash/bank, CR AR. */
    public function paymentCompleted(Payment $payment, ?string $claimNo = null): array
    {
        $amount = round((float) $payment->amount_paid, 2);

        $lines = [
            $this->line($this->accounts->forPaymentMethod($payment->payment_method), $amount, 0, 'Collection'),
            $this->line($this->accounts->accountsReceivable(), 0, $amount, 'Receivable settled'),
        ];

        $invoiceNo = $payment->invoice_id
            ? Invoice::withDrafts()->where('id', $payment->invoice_id)->value('invoice_no')
            : null;

        // An insurance remittance settles a claim, not one invoice. The claim
        // number is carried as a LINK on this single receipt entry — never as a
        // second journal entry, which would recognise the revenue twice.
        //
        // Accounting treatment: BDMS raises an InsuranceCredit at claim approval
        // but posts NO journal entry then (no Patient AR -> Insurance AR
        // reclassification). The remittance therefore debits the remittance
        // cash/bank account and credits Patient AR directly, so the GL agrees
        // with the BDMS balance once settled, in every creation path. If the
        // accountant later wants an approval-time reclass to Insurance AR, the
        // credit leg here switches to that account and both entries coexist.
        if ($claimNo === null) {
            $credit = InsuranceCredit::where('payment_id', $payment->id)->first();
            $claimNo = $credit?->claim?->claim_no;
        }

        return $this->envelope(
            eventKey: $payment->receipt_no.':completed',
            eventType: 'payment.completed',
            documentType: 'RCPT',
            documentNo: $payment->receipt_no,
            patient: $payment->patient,
            occurredAt: $payment->created_at ?? now(),
            amount: $amount,
            lines: $lines,
            links: [
                'invoice_no' => $invoiceNo,
                'receipt_no' => $payment->receipt_no,
                'claim_no' => $claimNo,
            ],
            extra: [
                'business_date' => $payment->payment_date?->toDateString(),
                'payment_method' => $payment->payment_method,
            ]
        );
    }

    /** Money given back: DR AR, CR cash/bank. Reverses a prior collection. */
    public function paymentRefunded(Payment $reversal, ?Payment $original = null): array
    {
        $amount = round((float) $reversal->amount_paid, 2);

        $lines = [
            $this->line($this->accounts->accountsReceivable(), $amount, 0, 'Refund - reinstated receivable'),
            $this->line($this->accounts->forPaymentMethod($reversal->payment_method), 0, $amount, 'Refund - cash returned'),
        ];

        $invoiceNo = $reversal->invoice_id
            ? Invoice::withDrafts()->where('id', $reversal->invoice_id)->value('invoice_no')
            : null;

        return $this->envelope(
            eventKey: $reversal->receipt_no.':refunded',
            eventType: 'payment.refunded',
            documentType: 'RCPT',
            documentNo: $reversal->receipt_no,
            patient: $reversal->patient,
            occurredAt: $reversal->created_at ?? now(),
            amount: $amount,
            lines: $lines,
            links: [
                'invoice_no' => $invoiceNo,
                'receipt_no' => $reversal->receipt_no,
                'original_receipt_no' => $original?->receipt_no,
            ],
            extra: [
                'business_date' => $reversal->payment_date?->toDateString(),
                'payment_method' => $reversal->payment_method,
            ]
        );
    }

    /** Invoice voided: DR revenue (+ VAT), CR AR. Removes the receivable. */
    public function invoiceVoided(Invoice $invoice): array
    {
        $total = round((float) $invoice->total_amount, 2);
        $tax = round((float) ($invoice->tax_amount ?? 0), 2);
        $revenue = round($total - $tax, 2);

        $lines = [
            $this->line($this->accounts->revenue($invoice->department), $revenue, 0, 'Void - revenue reversed'),
        ];
        if ($tax > 0) {
            $lines[] = $this->line($this->accounts->outputVat(), $tax, 0, 'Void - output VAT reversed');
        }
        $lines[] = $this->line($this->accounts->accountsReceivable(), 0, $total, 'Void - receivable removed');

        return $this->envelope(
            eventKey: $invoice->invoice_no.':voided',
            eventType: 'invoice.voided',
            documentType: 'INV',
            documentNo: $invoice->invoice_no,
            invoice: $invoice,
            occurredAt: now(),
            amount: $total,
            lines: $lines,
            links: ['invoice_no' => $invoice->invoice_no],
            extra: ['business_date' => now()->toDateString(), 'department' => $invoice->department]
        );
    }

    /**
     * Restore reinstates the cash leg that voiding reversed: DR cash, CR AR.
     *
     * Voiding a paid bill posted a refund entry (DR AR / CR cash). Restoring
     * the bill without this leg would re-admit the receivable while the cash
     * stayed "returned" in the GL. Keyed by the void receipt number, so a
     * void -> restore -> void -> restore cycle posts one reinstatement per void.
     */
    public function voidReversalReinstated(Payment $voidReversal, Invoice $invoice): array
    {
        $amount = round((float) $voidReversal->amount_paid, 2);

        $lines = [
            $this->line($this->accounts->forPaymentMethod($voidReversal->payment_method), $amount, 0, 'Restore - cash reinstated'),
            $this->line($this->accounts->accountsReceivable(), 0, $amount, 'Restore - receivable settled'),
        ];

        return $this->envelope(
            eventKey: $voidReversal->receipt_no.':restored',
            eventType: 'payment.restored',
            documentType: 'RCPT',
            documentNo: $voidReversal->receipt_no,
            invoice: $invoice,
            occurredAt: now(),
            amount: $amount,
            lines: $lines,
            links: [
                'invoice_no' => $invoice->invoice_no,
                'receipt_no' => $voidReversal->receipt_no,
            ],
            extra: ['business_date' => now()->toDateString()]
        );
    }

    /**
     * Hard guard shared by the outbox service and the delivery job: an entry
     * may only leave this server if it is a well-formed, balanced journal.
     *
     * Returns an error string, or null when the payload is safe to send.
     * Money is compared in integer cents — never as floats — so a rounding
     * difference of ₱0.01 is a refusal, not a silent drift.
     */
    public static function validationError(array $payload): ?string
    {
        $lines = $payload['lines'] ?? null;
        if (! is_array($lines) || $lines === []) {
            return 'Journal entry refused: it has no lines.';
        }

        $debitCents = 0;
        $creditCents = 0;
        foreach ($lines as $i => $line) {
            if (! is_array($line) || trim((string) ($line['account_code'] ?? '')) === '') {
                return 'Journal entry refused: line '.($i + 1).' has no account code.';
            }
            foreach (['debit', 'credit'] as $side) {
                $value = (string) ($line[$side] ?? '');
                if (! preg_match('/^\d+\.\d{2}$/', $value)) {
                    return 'Journal entry refused: line '.($i + 1)." {$side} [{$value}] is not a valid non-negative amount.";
                }
            }
            $debit = (int) round(((float) $line['debit']) * 100);
            $credit = (int) round(((float) $line['credit']) * 100);
            if ($debit > 0 && $credit > 0) {
                return 'Journal entry refused: line '.($i + 1).' carries both a debit and a credit.';
            }
            $debitCents += $debit;
            $creditCents += $credit;
        }

        if ($debitCents !== $creditCents) {
            return "Journal entry refused: unbalanced (debit cents {$debitCents} != credit cents {$creditCents}).";
        }
        if ($debitCents <= 0) {
            return 'Journal entry refused: total is zero.';
        }
        foreach (['debit' => $debitCents, 'credit' => $creditCents] as $side => $cents) {
            $declared = (string) ($payload['total_'.$side] ?? '');
            if (! preg_match('/^\d+\.\d{2}$/', $declared) || (int) round(((float) $declared) * 100) !== $cents) {
                return "Journal entry refused: declared total_{$side} [{$declared}] does not match its lines.";
            }
        }

        return null;
    }

    /** Un-void: re-admits the invoice as a receivable. Mirrors finalize. */
    public function invoiceRestored(Invoice $invoice): array
    {
        return $this->invoiceFinalized(
            $invoice,
            now(),
            $invoice->invoice_no.':restored',
            'invoice.restored'
        );
    }

    /**
     * @param  array<int,array<string,string>>  $lines
     * @param  array<string,mixed>  $links
     * @param  array<string,mixed>  $extra
     */
    private function envelope(
        string $eventKey,
        string $eventType,
        string $documentType,
        string $documentNo,
        ?Invoice $invoice = null,
        ?object $patient = null,
        mixed $occurredAt = null,
        float $amount = 0.0,
        array $lines = [],
        array $links = [],
        array $extra = [],
    ): array {
        $patientRef = $invoice?->patient?->patient_no ?? ($patient?->patient_no ?? null);
        $admissionRef = $invoice?->admission?->admission_no ?? null;

        return [
            'request_id' => (string) Str::uuid(),
            'idempotency_key' => $eventKey,
            'source' => (string) config('finance.source', 'BDMS'),
            'event' => $eventType,
            'occurred_at' => Carbon::parse($occurredAt ?? now())->toIso8601String(),
            'document' => array_filter([
                'type' => $documentType,
                'no' => $documentNo,
                'patient_ref' => $patientRef,
                'admission_ref' => $admissionRef,
                'department' => $invoice?->department ?? null,
                'currency' => (string) config('finance.currency', 'PHP'),
            ], fn ($value) => $value !== null),
            'lines' => $lines,
            'total_debit' => $this->total($lines, 'debit'),
            'total_credit' => $this->total($lines, 'credit'),
            'links' => array_filter($links, fn ($value) => $value !== null),
            'meta' => array_filter($extra, fn ($value) => $value !== null),
        ];
    }

    /** @return array{account_code:string,debit:string,credit:string,memo:string} */
    private function line(string $account, float $debit, float $credit, string $memo): array
    {
        return [
            'account_code' => $account,
            'debit' => $this->money($debit),
            'credit' => $this->money($credit),
            'memo' => $memo,
        ];
    }

    /** @param array<int,array<string,string>> $lines */
    private function total(array $lines, string $side): string
    {
        $cents = 0;
        foreach ($lines as $line) {
            $cents += (int) round(((float) $line[$side]) * 100);
        }

        return $this->money($cents / 100);
    }

    private function money(float|int|string|null $value): string
    {
        return number_format(round((float) ($value ?? 0), 2), 2, '.', '');
    }
}
