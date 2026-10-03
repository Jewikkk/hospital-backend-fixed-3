<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Turns the chart into a draft bill, and keeps exactly one per stay.
 *
 * Both "Generate Bill" entry points - the Billing page and the Discharge
 * Clearance panel - call ensureDraft() and nothing else. That is what makes the
 * promise that they use the same billing record true by construction rather
 * than by two pieces of code agreeing: there is only one method, and it either
 * returns the existing draft or creates it.
 *
 * The no-duplicates guarantee is the database's, not this class's. open_draft_key
 * holds a per-stay key while the invoice is a Draft and NULL once finalized, and
 * it is uniquely indexed. Two officers clicking the button on the same stay at
 * the same instant serialize on the patient row lock and the second one finds
 * the first one's draft; and even if that lock were removed, the second insert
 * would fail on the index rather than produce a duplicate bill.
 */
class BillGenerator
{
    public function __construct(
        private readonly ChargeBuilder $builder = new ChargeBuilder,
        private readonly BillingSequence $sequence = new BillingSequence,
    ) {}

/**
     * Find or create this stay's draft, priced from the chart.
     *
     * Does NOT discard an existing draft's manual adjustments. Regenerating is an
     * explicit act with its own confirmation, because the lines a person typed are
     * theirs to throw away, not this method's to quietly overwrite.
     *
     * @return array{invoice: Invoice, charges: ChargeSet, created: bool, changed: bool}
     */
    public function ensureDraft(Patient $patient, ?Admission $admission = null, ?string $invoiceDate = null): array
    {
        $admissionId = $admission?->id;
        $key = Invoice::draftKey($patient->id, $admissionId, $invoiceDate);
        $charges = $this->builder->build($patient->id, $admission);

        $existing = DB::transaction(function () use ($patient, $admission, $key, $charges) {
            // Serialize concurrent generators for this patient. Without it two
            // requests can both miss the draft, both pass the index check, and
            // the loser's insert would fail on the unique index instead.
            Patient::whereKey($patient->id)->lockForUpdate()->first();

            $found = Invoice::withDrafts()->where('open_draft_key', $key)->lockForUpdate()->first();

            if ($found) {
                return $found;
            }

            // Nothing priced means nothing to assemble. Creating an empty draft
            // would leave a document in the review queue that can never be
            // finalized into anything, and would also reserve the stay's draft
            // key so a later, properly-priced generation could not create one.
            if ($charges->isEmpty()) {
                return null;
            }

            return $this->createDraft($patient, $admission, $key, $charges);
        });

        return [
            'invoice' => $existing,
            'charges' => $charges,
            'created' => $existing?->wasRecentlyCreated ?? false,
            // Whether the chart has moved since the draft was assembled. A
            // result released after generation shows up here, and the UI turns
            // it into the "regenerate" prompt.
            'changed' => $existing ? $this->isStale($existing, $charges) : false,
        ];
    }

    /**
     * Rebuild a draft's lines from the chart, discarding manual adjustments.
     *
     * Only ever called from an explicit Regenerate, which warns first.
     *
     * @return array{invoice: Invoice, charges: ChargeSet}
     */
    public function regenerate(Invoice $draft): array
    {
        if (! $draft->isDraft()) {
            throw new \RuntimeException("Invoice {$draft->invoice_no} is already finalized and cannot be regenerated.");
        }

        $patient = Patient::find($draft->patient_id);

        if (! $patient) {
            throw new \RuntimeException('The patient for this draft no longer exists.');
        }

        $admission = $draft->admission_id ? Admission::find($draft->admission_id) : null;
        $charges = $this->builder->build($patient->id, $admission);

        DB::transaction(function () use ($draft, $patient, $admission, $charges) {
            Patient::whereKey($patient->id)->lockForUpdate()->first();

            $locked = Invoice::withDrafts()->where('id', $draft->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isDraft()) {
                throw new \RuntimeException("Invoice {$locked->invoice_no} was finalized while you were reviewing it.");
            }

            $this->writeLines($locked, $charges);

            // An open stay's bill grows with the stay, so regenerating has to
            // move the date too - otherwise a long stay keeps being invoiced at
            // the length of stay it had on the day the draft was first made.
            if ($locked->admission_id && ! $locked->discharge_date) {
                $today = now()->toDateString();
                if ($locked->invoice_date?->toDateString() !== $today) {
                    $locked->invoice_date = $today;
                }
            }
        });

        return ['invoice' => $draft->refresh(), 'charges' => $charges];
    }

    /**
     * Does the draft on file still match what the chart would produce?
     *
     * Compared by fingerprint rather than by re-reading the lines: a draft the
     * user has adjusted by hand is *meant* to differ from the derivation, and
     * reporting that as "changed" would nag them to regenerate away their own
     * correction. So this asks a narrower question - has the chart moved since
     * the draft was assembled - by comparing against the sources the draft's
     * own lines point at, not against the amounts.
     */
    public function isStale(Invoice $draft, ?ChargeSet $charges = null): bool
    {
        if (! $draft->isDraft()) {
            return false;
        }

        $charges ??= $this->builder->build(
            (int) $draft->patient_id,
            $draft->admission_id ? Admission::find($draft->admission_id) : null
        );

        $onFile = $draft->items
            ->filter(fn (InvoiceItem $i) => $i->source_type && $i->source_type !== InvoiceItem::SOURCE_MANUAL)
            ->map(fn (InvoiceItem $i) => $i->source_type.':'.$i->source_id)
            ->sort()
            ->values()
            ->all();

        $expected = collect($charges->items)
            ->map(fn (array $i) => $i['source_type'].':'.($i['source_id'] ?? '-'))
            ->sort()
            ->values()
            ->all();

        // Sources the chart has gained since the draft was written.
        $added = array_diff($expected, $onFile);

        return $added !== [];
    }

    /**
     * Assemble a brand-new draft. Returns the Invoice, or the one that won a
     * race on the unique index if this caller lost it.
     */
    private function createDraft(Patient $patient, ?Admission $admission, string $key, ChargeSet $charges): Invoice
    {
        $date = $admission && ! $admission->discharge_date
            ? now()->toDateString()
            : ($admission?->discharge_date?->copy()->startOfDay() ?? now()->toDateString());

        $pricing = BillingSettings::computeInvoiceTotal(
            collect($charges->items)->map(fn (array $i) => ['amount' => $i['amount']])->all()
        );

        try {
            $invoice = Invoice::create([
                'invoice_no' => $this->sequence->nextInvoiceNo(),
                'patient_id' => $patient->id,
                'admission_id' => $admission?->id,
                'department' => $admission?->department ?? 'General',
                'invoice_date' => $date,
                'due_date' => BillingSettings::dueDateFor($date)->toDateString(),
                'total_amount' => $pricing['total'],
                'tax_rate' => $pricing['tax_rate'],
                'tax_amount' => $pricing['tax_amount'],
                'paid_amount' => 0,
                'status' => Invoice::STATUS_DRAFT,
                'open_draft_key' => $key,
            ]);
        } catch (QueryException $e) {
            // Lost a race on the unique index despite the patient lock. The other
            // writer's draft is the correct answer, not an error.
            $existing = Invoice::withDrafts()->where('open_draft_key', $key)->first();

            if ($existing) {
                return $existing;
            }

            throw $e;
        }

        $this->writeLines($invoice, $charges);

        return $invoice;
    }

    private function writeLines(Invoice $invoice, ChargeSet $charges): void
    {
        $invoice->items()->delete();

        foreach ($charges->items as $line) {
            $invoice->items()->create([
                'description' => $line['description'],
                'amount' => $line['amount'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'source_type' => $line['source_type'],
                'source_id' => $line['source_id'],
                'catalog_item_id' => $line['catalog_item_id'],
            ]);
        }

        $pricing = BillingSettings::computeInvoiceTotal(
            collect($charges->items)->map(fn (array $i) => ['amount' => $i['amount']])->all()
        );

        $invoice->forceFill([
            'total_amount' => $pricing['total'],
            'tax_rate' => $pricing['tax_rate'],
            'tax_amount' => $pricing['tax_amount'],
        ])->save();
    }
}