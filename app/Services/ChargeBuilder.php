<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\ServiceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Derives what a patient owes from what the EMR actually records.
 *
 * Before this, the only place in the codebase that derived charges from
 * clinical activity was the seeder, and it worked by asking whether a lab
 * request existed at all: "if this patient ever had a lab request, charge a flat
 * 3200". A single cheap urinalysis cost the same as a full panel plus a PCR.
 * The application itself had no equivalent, so every peso was typed by hand.
 *
 * Four sources, all with a real billable signal already in the schema:
 *
 *   Room & Board      the stay itself, per day, at the department's rate
 *   Professional Fee  once per stay, at the department's rate
 *   Laboratory        one line per RELEASED lab request, priced per test_type
 *   Pharmacy          one line per DISPENSED prescription item, priced per drug
 *
 * "Released" and "Dispensed" are the terminal states of those two workflows, and
 * both are meaningful: a lab request that was cancelled, or a prescription never
 * handed over, is not something the patient received.
 *
 * Two rules keep this from double-charging or inventing:
 *
 *   1. A charge with no price in the catalog is REPORTED, not billed at zero.
 *      A free line item reads as "this was free", which is a different and false
 *      claim from "nobody has priced this yet".
 *   2. A source already on a finalized invoice is skipped. Regenerating a draft
 *      must not re-add a lab result the patient has already been billed for on
 *      the previous bill for the same stay.
 *
 * This is a pure function of current EMR state - it writes nothing. That is what
 * makes "Regenerate" safe: there is no stored charge ledger to fall out of sync
 * with the chart, because nothing is stored until a draft is assembled.
 */
class ChargeBuilder
{
    public function __construct(private readonly ChargeCatalog $catalog = new ChargeCatalog) {}

    /**
     * @param  int  $patientId
     */
    public function build(int $patientId, ?Admission $admission = null): ChargeSet
    {
        $items = [];
        $unpriced = [];

        $alreadyBilled = $this->alreadyBilledSources($patientId);

        if ($admission) {
            $stayLines = $this->stayLines($admission, $alreadyBilled);
            $items = array_merge($items, $stayLines['items']);
            $unpriced = array_merge($unpriced, $stayLines['unpriced']);
        }

        foreach ($this->labLines($patientId, $admission, $alreadyBilled) as $line) {
            if ($line === null) {
                continue;
            }
            if ($line['catalog_item_id'] === null) {
                $unpriced[] = $line;

                continue;
            }
            $items[] = $line;
        }

        foreach ($this->pharmacyLines($patientId, $admission, $alreadyBilled) as $line) {
            if ($line === null) {
                continue;
            }
            if ($line['catalog_item_id'] === null) {
                $unpriced[] = $line;

                continue;
            }
            $items[] = $line;
        }

        return new ChargeSet($items, $unpriced);
    }

    public function buildForPatient(Patient $patient, ?Admission $admission = null): ChargeSet
    {
        return $this->build($patient->id, $admission);
    }

    /**
     * Room & Board plus the professional fee for a stay.
     *
     * @param  array<string,bool>  $alreadyBilled
     * @return array{items: array<int,array<string,mixed>>, unpriced: array<int,array<string,mixed>>}
     */
    private function stayLines(Admission $admission, array $alreadyBilled): array
    {
        $items = [];
        $unpriced = [];

        // Length of stay counts days *occupied*, so a same-day admission and
        // discharge is one day of room, not zero. Admission::lengthOfStayDays()
        // deliberately returns 0 for that case because it drives a clinical
        // average, where a same-day visit genuinely is zero - so it is not
        // reusable here.
        $days = $this->billableDays($admission);

        // Two charges per stay, so two keys. Both are checked: if a finalized
        // bill already carried this stay's room, generating a new draft for the
        // same admission must not charge the patient for it twice.
        $roomKey = 'admission:'.$admission->id.':room';
        $feeKey = 'admission:'.$admission->id.':professional';

        $room = $this->catalog->dailyRoomRate($admission->department);
        $roomDescription = $days === 1
            ? ($room?->name ?? 'Room & Board')
            : ($room?->name ?? 'Room & Board').' ('.$days.' days)';

        if (! isset($alreadyBilled[$roomKey])) {
            $line = $this->line($room, $days, InvoiceItem::SOURCE_ADMISSION, $admission->id, $roomDescription);

            if ($line['catalog_item_id'] === null) {
                $unpriced[] = $line;
            } else {
                $items[] = $line;
            }
        }

        if (isset($alreadyBilled[$feeKey])) {
            return ['items' => $items, 'unpriced' => $unpriced];
        }

        $fee = $this->catalog->professionalFee($admission->department);
        $feeLine = $this->line($fee, 1, InvoiceItem::SOURCE_ADMISSION, $admission->id, $fee?->name ?? 'Professional Fee');

        if ($feeLine['catalog_item_id'] === null) {
            $unpriced[] = $feeLine;
        } else {
            $items[] = $feeLine;
        }

        return ['items' => $items, 'unpriced' => $unpriced];
    }

    /**
     * One line per released lab request.
     *
     * @param  array<string,bool>  $alreadyBilled
     * @return array<int,array<string,mixed>|null>
     */
    private function labLines(int $patientId, ?Admission $admission, array $alreadyBilled): array
    {
        $requests = LaboratoryRequest::query()
            ->where('patient_id', $patientId)
            // Released is the terminal billable state. Pending, Processing and
            // Cancelled are not something the patient has received.
            ->where('status', 'Released')
            ->when($admission, fn (Builder $q) => $this->withinStay($q, $admission))
            ->orderBy('id')
            ->get();

        $lines = [];

        foreach ($requests as $request) {
            if (isset($alreadyBilled[InvoiceItem::SOURCE_LAB.':'.$request->id])) {
                continue;
            }

            $row = $this->catalog->findByName(ServiceCatalog::CATEGORY_LABORATORY, (string) $request->test_type);
            $lines[] = $this->line(
                $row,
                1,
                InvoiceItem::SOURCE_LAB,
                $request->id,
                $row?->name ?? (string) $request->test_type
            );
        }

        return $lines;
    }

    /**
     * One line per dispensed prescription item.
     *
     * prescription_items has no quantity column, so each line is one unit. That
     * is worth stating plainly rather than inferring a quantity from the dosage
     * text: "1 tablet twice daily for 5 days" is a dosing instruction to the
     * patient, not a quantity the pharmacy recorded dispensing.
     *
     * @param  array<string,bool>  $alreadyBilled
     * @return array<int,array<string,mixed>|null>
     */
    private function pharmacyLines(int $patientId, ?Admission $admission, array $alreadyBilled): array
    {
        $prescriptions = Prescription::query()
            ->with('items')
            ->where('patient_id', $patientId)
            // Dispensed is the point the drug leaves the pharmacy.
            ->where('status', 'Dispensed')
            ->when($admission, fn (Builder $q) => $this->withinStay($q, $admission))
            ->orderBy('id')
            ->get();

        $lines = [];

        foreach ($prescriptions as $prescription) {
            foreach ($prescription->items as $item) {
                // Keyed on the prescription ITEM id, not the prescription. Two
                // drugs on one script are separate charges, and a repeat script
                // is a separate dispense of the same drug - so the item is the
                // only id that distinguishes them.
                $sourceKey = InvoiceItem::SOURCE_PHARMACY.':'.$item->id;

                if (isset($alreadyBilled[$sourceKey])) {
                    continue;
                }

                $row = $this->catalog->findByName(ServiceCatalog::CATEGORY_PHARMACY, (string) $item->medication);
                $lines[] = $this->line(
                    $row,
                    1,
                    InvoiceItem::SOURCE_PHARMACY,
                    (int) $item->id,
                    $row?->name ?? (string) $item->medication
                );
            }
        }

        return $lines;
    }

    /**
     * Restrict a charge query to a single stay.
     *
     * Prefers the explicit admission_id added for exactly this purpose, then
     * falls back to the date range for records created before it existed - and
     * for the many outpatient records that will never have one.
     */
    private function withinStay(Builder $query, Admission $admission): void
    {
        $column = $query->getModel() instanceof Prescription ? 'date_prescribed' : 'date_requested';
        $from = $admission->admission_date?->copy()->startOfDay();
        $to = ($admission->discharge_date ?? now())->copy()->endOfDay();

        $query->where(function (Builder $q) use ($admission, $column, $from, $to) {
            // The explicit link added for this purpose wins...
            $q->where('admission_id', $admission->id);

            // ...and records that predate it - plus every outpatient record that
            // will never have one - fall back to the date range of the stay.
            if ($from && $to) {
                $q->orWhere(function (Builder $inner) use ($column, $from, $to) {
                    $inner->whereNull('admission_id')
                        ->whereBetween($column, [$from, $to]);
                });
            }
        });
    }

    /**
     * Source keys already carried by a finalized invoice.
     *
     * The draft-excluding scope on Invoice is what makes this correct: a charge
     * on a draft has not been billed yet, so regenerating that draft must still
     * include it.
     *
     * @return array<string,bool>
     */
    private function alreadyBilledSources(int $patientId): array
    {
        $rows = InvoiceItem::query()
            ->whereIn('invoice_id', Invoice::query()->select('id')->where('patient_id', $patientId))
            ->whereNotNull('source_id')
            ->where('source_type', '!=', InvoiceItem::SOURCE_MANUAL)
            ->get(['source_type', 'source_id']);

        $keys = [];

        foreach ($rows as $row) {
            if ($row->source_type === InvoiceItem::SOURCE_ADMISSION) {
                // One admission produces two lines - room and professional fee -
                // sharing a single source id, so one id here has to stand for
                // both. Billing can never tell them apart after the fact.
                $keys['admission:'.$row->source_id.':room'] = true;
                $keys['admission:'.$row->source_id.':professional'] = true;

                continue;
            }
            $keys[$row->source_type.':'.$row->source_id] = true;
        }

        return $keys;
    }

    /**
     * Days of accommodation a stay consumed, never below one.
     */
    private function billableDays(Admission $admission): int
    {
        $from = $admission->admission_date;

        if (! $from) {
            return 1;
        }

        $to = $admission->discharge_date ?? now();

        if ($to->lt($from)) {
            // A discharge recorded before the admission. SeederSmokeTest blocks
            // this in seeded data; defensive so billing can never go negative.
            return 1;
        }

        return max(1, (int) $from->diffInDays($to) + 1);
    }

    /**
     * Build one line definition.
     *
     * A null catalog row yields a line with no price and no amount rather than a
     * zero-amount line, which is what lets the caller report it separately.
     *
     * @return array<string,mixed>
     */
    private function line(?ServiceCatalog $row, float $quantity, string $sourceType, ?int $sourceId, string $label): array
    {
        $price = $row ? (float) $row->price : null;

        return [
            'description' => $label,
            'amount' => $price === null ? 0.0 : round($price * $quantity, 2),
            'quantity' => $quantity,
            'unit_price' => $price,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'catalog_item_id' => $row?->id,
        ];
    }
}