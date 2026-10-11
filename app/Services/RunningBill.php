<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use Illuminate\Support\Carbon;

/**
 * Live, per-stay estimate of what an admitted patient would owe if
 * discharged today. Read-only: it never creates or updates an invoice.
 *
 * Gross = finalized receivables for this stay
 *       + current chart-derived charges not yet on a finalized bill
 *         (ChargeBuilder, which prices room & board through today)
 *       + draft-only manual adjustments (typed by a person, invisible to
 *         ChargeBuilder).
 *
 * A draft's derived lines are NOT added separately: they are a snapshot of
 * an earlier chart build, so adding them on top of the live build would
 * double-count. The draft is reported (number, amount, stale or fresh) so
 * the reviewer knows what is waiting, not as money.
 *
 * Payments are read through the invoice lens (sum of paid_amount on this
 * stay's receivables), the same figure PatientBalance uses, not a sum over
 * the payments table. Insurance is credits tied to this stay (direct
 * admission_id, falling back to the claim's admission_id for older rows).
 */
final class RunningBill
{
    public function __construct(private readonly ChargeBuilder $builder = new ChargeBuilder) {}

    /**
     * @return array<string,mixed>
     */
    public function forAdmission(Admission $admission, ?Patient $patient = null): array
    {
        $patient ??= $admission->relationLoaded('patient') && $admission->patient
            ? $admission->patient
            : Patient::find($admission->patient_id);

        $asOf = now();
        $charges = $this->builder->build((int) $admission->patient_id, $admission);
        $pricing = BillingSettings::computeInvoiceTotal(
            array_map(fn (array $i) => ['amount' => $i['amount']], $charges->items)
        );

        $finalized = Invoice::where('patient_id', $admission->patient_id)
            ->where('admission_id', $admission->id)
            ->get(['id', 'invoice_no', 'total_amount', 'paid_amount', 'status']);

        $finalizedTotal = round((float) $finalized->sum('total_amount'), 2);
        $finalizedPaid = round((float) $finalized->sum('paid_amount'), 2);

        $draft = Invoice::drafts()
            ->where('patient_id', $admission->patient_id)
            ->where('admission_id', $admission->id)
            ->with('items')
            ->orderByDesc('id')
            ->first();

        $draftStale = false;
        $manualLines = [];
        $manualSubtotal = 0.0;
        if ($draft) {
            $draftStale = app(BillGenerator::class)->isStale($draft, $charges);
            $manualLines = $draft->items
                ->filter(fn (InvoiceItem $i) => $i->source_type === InvoiceItem::SOURCE_MANUAL)
                ->map(fn (InvoiceItem $i) => [
                    'description' => $i->description,
                    'amount' => round((float) $i->amount, 2),
                    'quantity' => $i->quantity !== null ? (float) $i->quantity : null,
                    'unit_price' => $i->unit_price !== null ? (float) $i->unit_price : null,
                ])
                ->values()
                ->all();
            $manualSubtotal = round(array_sum(array_column($manualLines, 'amount')), 2);
        }

        $taxRate = (float) ($pricing['tax_rate'] ?? BillingSettings::taxRate());
        $manualTax = round($manualSubtotal * $taxRate / 100, 2);
        $manualTotal = $manualSubtotal > 0
            ? BillingSettings::applyRounding($manualSubtotal + $manualTax)
            : 0.0;

        $liveTotal = round((float) ($pricing['total'] ?? 0), 2);
        $gross = round($finalizedTotal + $liveTotal + $manualTotal, 2);

        $insuranceCounting = round((float) $this->stayCreditsQuery((int) $admission->id)->counting()->sum('amount'), 2);
        $insuranceSettled = round((float) $this->stayCreditsQuery((int) $admission->id)
            ->where('status', InsuranceCredit::STATUS_SETTLED)->sum('amount'), 2);

        $netDue = round($gross - $finalizedPaid - $insuranceCounting, 2);
        $dischargeCredit = BillingSettings::creditsUnblockDischarge() ? $insuranceCounting : $insuranceSettled;
        $netDueForDischarge = round($gross - $finalizedPaid - $dischargeCredit, 2);

        return [
            'admission' => $admission,
            'patient' => $patient,
            'as_of' => $asOf,
            'billable_days' => $this->billableDays($admission),
            'groups' => $this->groupLines($charges->items, $manualLines),
            'live_subtotal' => round((float) ($pricing['subtotal'] ?? 0), 2),
            'live_tax_rate' => $taxRate,
            'live_tax' => round((float) ($pricing['tax_amount'] ?? 0), 2),
            'live_total' => $liveTotal,
            'manual_subtotal' => $manualSubtotal,
            'manual_tax' => $manualTax,
            'manual_total' => $manualTotal,
            'manual_lines' => $manualLines,
            'finalized_total' => $finalizedTotal,
            'finalized_paid' => $finalizedPaid,
            'finalized_count' => $finalized->count(),
            'finalized_invoices' => $finalized,
            'draft' => $draft,
            'draft_stale' => $draftStale,
            'gross' => $gross,
            'payments_applied' => $finalizedPaid,
            'insurance_counting' => $insuranceCounting,
            'insurance_settled' => $insuranceSettled,
            'net_due' => $netDue,
            'net_due_for_discharge' => $netDueForDischarge,
            'unpriced' => $charges->unpriced,
            'has_unpriced' => $charges->hasUnpriced(),
        ];
    }

    /**
     * Batch variant for listing pages. Keyed by admission id.
     *
     * @param  iterable<int, Admission>  $admissions
     * @return array<int, array<string,mixed>>
     */
    public function forAdmissions(iterable $admissions): array
    {
        $out = [];
        foreach ($admissions as $admission) {
            if (! $admission instanceof Admission) {
                continue;
            }
            $out[(int) $admission->id] = $this->forAdmission($admission);
        }

        return $out;
    }

    private function stayCreditsQuery(int $admissionId)
    {
        return InsuranceCredit::where(function ($q) use ($admissionId) {
            $q->where('admission_id', $admissionId)
                ->orWhere(function ($qq) use ($admissionId) {
                    $qq->whereNull('admission_id')
                        ->whereHas('claim', fn ($c) => $c->where('admission_id', $admissionId));
                });
        });
    }

    /**
     * Days of accommodation consumed, never below one. Mirrors
     * ChargeBuilder's billable-days rule (occupied days, not the clinical
     * length-of-stay average): a same-day stay is one day of room.
     */
    private function billableDays(Admission $admission): int
    {
        $from = $admission->admission_date;

        if (! $from) {
            return 1;
        }

        $to = $admission->discharge_date ?? Carbon::now();

        if ($to->lt($from)) {
            return 1;
        }

        return max(1, (int) $from->diffInDays($to) + 1);
    }

    /**
     * Split live chart lines into per-admission display groups.
     *
     * @param  array<int,array<string,mixed>>  $items
     * @param  array<int,array<string,mixed>>  $manualLines
     * @return array<string,array{label:string,lines:array<int,array<string,mixed>>,subtotal:float}>
     */
    private function groupLines(array $items, array $manualLines): array
    {
        $groups = [
            'room' => ['label' => 'Room & Board', 'lines' => [], 'subtotal' => 0.0],
            'professional' => ['label' => 'Professional Fee', 'lines' => [], 'subtotal' => 0.0],
            'lab' => ['label' => 'Laboratory', 'lines' => [], 'subtotal' => 0.0],
            'pharmacy' => ['label' => 'Pharmacy', 'lines' => [], 'subtotal' => 0.0],
            'manual' => ['label' => 'Manual adjustments (draft only)', 'lines' => [], 'subtotal' => 0.0],
        ];

        foreach ($items as $line) {
            $key = match ($line['source_type'] ?? null) {
                InvoiceItem::SOURCE_ADMISSION => $this->isRoomLine($line) ? 'room' : 'professional',
                InvoiceItem::SOURCE_LAB => 'lab',
                InvoiceItem::SOURCE_PHARMACY => 'pharmacy',
                default => null,
            };

            if ($key === null) {
                continue;
            }

            $groups[$key]['lines'][] = $line;
            $groups[$key]['subtotal'] = round($groups[$key]['subtotal'] + (float) ($line['amount'] ?? 0), 2);
        }

        foreach ($manualLines as $line) {
            $groups['manual']['lines'][] = $line;
            $groups['manual']['subtotal'] = round($groups['manual']['subtotal'] + (float) ($line['amount'] ?? 0), 2);
        }

        return $groups;
    }

    private function isRoomLine(array $line): bool
    {
        $description = (string) ($line['description'] ?? '');

        if (stripos($description, 'room') !== false || stripos($description, 'board') !== false) {
            return true;
        }

        if (stripos($description, 'days') !== false) {
            return true;
        }

        return (float) ($line['quantity'] ?? 1) > 1;
    }
}
