<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\ServiceCatalog;
use App\Services\ChargeBuilder;
use App\Services\ChargeCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * What the EMR records must become what the patient is charged, with no
 * invention in either direction.
 *
 * The bar this sets: every peso on a generated bill traces to a row in the
 * chart and a price in the catalog. Nothing is charged because "the patient
 * seems to have had a lab test", and nothing is silently free because the price
 * list has never heard of the test that was run.
 */
class ChargeBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function catalog(string $code, string $name, string $category, float $price, string $unit = 'item', string $department = ''): ServiceCatalog
    {
        return ServiceCatalog::create([
            'code' => $code,
            'name' => $name,
            'category' => $category,
            'unit' => $unit,
            'price' => $price,
            'department' => $department,
        ]);
    }

    private function builder(): ChargeBuilder
    {
        ChargeCatalog::flush();

        return new ChargeBuilder;
    }

    private function patient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-CHG-'.uniqid(),
            'first_name' => 'Charge',
            'last_name' => 'Probe',
            'birth_date' => '1980-01-01',
            'gender' => 'Male',
        ]);
    }

    private function admission(Patient $patient, string $department = 'Surgery', ?string $dischargedAt = null): Admission
    {
        return Admission::create([
            'admission_no' => 'ADM-CHG-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(3)->setTime(9, 0),
            'discharge_date' => $dischargedAt ? now()->subDays(1)->setTime(11, 0) : null,
            'admission_type' => 'Emergency',
            'department' => $department,
        ]);
    }

    private function releasedLab(Patient $patient, string $testType, string $status = 'Released', ?Admission $admission = null): LaboratoryRequest
    {
        return LaboratoryRequest::create([
            'request_no' => 'LAB-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission?->id,
            'test_type' => $testType,
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => $status,
            'date_requested' => now()->subDays(2),
        ]);
    }

    private function dispensedRx(Patient $patient, string $medication, string $status = 'Dispensed', ?Admission $admission = null): PrescriptionItem
    {
        $rx = Prescription::create([
            'rx_no' => 'RX-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission?->id,
            'prescribed_by' => 'Dr. Probe',
            'date_prescribed' => now()->subDays(2),
            'priority' => 'Routine',
            'status' => $status,
        ]);

        return $rx->items()->create([
            'medication' => $medication,
            'dosage' => '1 tablet',
            'route' => 'Oral',
            'frequency' => 'Once daily',
            'duration' => '5 days',
        ]);
    }

    // ---- Room and board ----------------------------------------------------

    public function test_room_and_board_is_charged_per_day_of_the_stay(): void
    {
        $this->catalog('ROOM-SURGERY', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 2600.00, 'day', 'Surgery');

        $patient = $this->patient();
        // Admitted 3 days ago, discharged yesterday: 3 occupied days.
        $admission = $this->admission($patient, 'Surgery', dischargedAt: 'yes');

        $lines = $this->builder()->build($patient->id, $admission)->items;
        $room = collect($lines)->firstWhere('description', 'Room & Board (3 days)');

        $this->assertNotNull($room, 'The line must state the number of days it is charging for.');
        $this->assertSame(3.0, (float) $room['quantity']);
        $this->assertSame(7800.00, (float) $room['amount'], '2600.00 a night for three nights.');
    }

    public function test_a_same_day_stay_still_costs_one_day_of_room(): void
    {
        // diffInDays would say zero. The room was occupied, so it is one day -
        // and the line has to say so rather than billing 0.00 for a night.
        $this->catalog('ROOM-CARDIO', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 2200.00, 'day', 'Cardiology');

        $patient = $this->patient();
        $admission = Admission::create([
            'admission_no' => 'ADM-SAME-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->setTime(8, 0),
            'discharge_date' => now()->setTime(17, 0),
            'admission_type' => 'Elective',
            'department' => 'Cardiology',
        ]);

        $lines = $this->builder()->build($patient->id, $admission)->items;
        $room = collect($lines)->firstWhere('description', 'Room & Board');

        $this->assertNotNull($room);
        $this->assertSame(1.0, (float) $room['quantity']);
        $this->assertSame(2200.00, (float) $room['amount']);
    }

    public function test_an_open_stay_accrues_up_to_today(): void
    {
        // Frozen clock, and deliberately so.
        //
        // "Bills to today" is a claim about elapsed days, and against a live
        // clock it is only true after 09:00. The fixture admits at three days
        // ago 09:00, so at 00:06 today that stay has occupied THREE nights, not
        // four - and this test failed every night between midnight and 9am while
        // passing all day. A green suite that depends on what time it is is not
        // a green suite, so the clock is pinned instead.
        $this->travelTo(Carbon::parse('2026-06-15 14:00:00'));

        try {
            $this->catalog('ROOM-PEDS', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 1500.00, 'day', 'Pediatrics');

            $patient = $this->patient();
            $admission = $this->admission($patient, 'Pediatrics'); // still open

            $set = $this->builder()->build($patient->id, $admission);
            $room = collect($set->items)->firstWhere('description', 'Room & Board (4 days)');

            $this->assertNotNull($room, 'An open stay bills to today, so the bill grows as the stay does.');
            $this->assertSame(6000.00, (float) $room['amount'], 'Four occupied nights so far.');
        } finally {
            $this->travelBack();
        }
    }

    /**
     * The same fixture, asserted at the two hours that used to disagree.
     *
     * Without this the regression is invisible: the frozen clock above is a
     * claim, and this is the proof that a stay spanning midnight is billed for
     * the nights actually occupied rather than for whatever the hour happened
     * to be when the assertion ran.
     */
    public function test_an_open_stay_across_midnight_bills_the_nights_occupied(): void
    {
        $this->catalog('ROOM-PEDS', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 1500.00, 'day', 'Pediatrics');

        $patient = $this->patient();
        $admission = Admission::create([
            'admission_no' => 'ADM-MIDNIGHT-'.uniqid(),
            'patient_id' => $patient->id,
            // Three nights back from midnight: unambiguous at any hour.
            'admission_date' => today()->startOfDay()->subDays(3),
            'discharge_date' => null,
            'admission_type' => 'Emergency',
            'department' => 'Pediatrics',
        ]);

        foreach (['00:06', '08:59', '09:01', '23:59'] as $clock) {
            $this->travelTo(Carbon::parse(today()->toDateString().' '.$clock));

            $set = $this->builder()->build($patient->id, $admission);
            $room = collect($set->items)
                ->first(fn (array $line) => str_starts_with((string) $line['description'], 'Room & Board'));

            $this->assertNotNull($room, "No admission line at {$clock}.");
            $this->assertSame(
                4.0,
                (float) $room['quantity'],
                "At {$clock} the stay should have occupied four nights, the same as at noon."
            );
        }

        $this->travelBack();
    }

    public function test_no_admission_means_no_room_or_professional_fee(): void
    {
        $this->catalog('ROOM-GENERAL', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 1800.00, 'day');
        $this->catalog('PROF-GENERAL', 'Professional Fee', ServiceCatalog::CATEGORY_PROFESSIONAL, 6500.00);

        $patient = $this->patient();
        $set = $this->builder()->build($patient->id);

        $this->assertSame(0, $set->count(), 'An outpatient has no stay to charge accommodation for.');
    }

    public function test_the_professional_fee_is_charged_once_not_per_day(): void
    {
        $this->catalog('ROOM-SURGERY', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 2600.00, 'day', 'Surgery');
        $this->catalog('PROF-SURGERY', 'Professional Fee', ServiceCatalog::CATEGORY_PROFESSIONAL, 12000.00, 'item', 'Surgery');

        $patient = $this->patient();
        $admission = $this->admission($patient, 'Surgery', dischargedAt: 'yes');

        $set = $this->builder()->build($patient->id, $admission);
        $fees = collect($set->items)->where('description', 'Professional Fee');

        $this->assertCount(1, $fees);
        $this->assertSame(1.0, (float) $fees->first()['quantity']);
        $this->assertSame(12000.00, (float) $fees->first()['amount']);
    }

    // ---- Laboratory --------------------------------------------------------

    public function test_only_released_lab_requests_are_billed(): void
    {
        $this->catalog('LAB-CBC', 'Complete Blood Count', ServiceCatalog::CATEGORY_LABORATORY, 350.00, 'test');

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releasedLab($patient, 'Complete Blood Count', 'Released', $admission);
        $this->releasedLab($patient, 'Complete Blood Count', 'Cancelled', $admission);
        $this->releasedLab($patient, 'Complete Blood Count', 'Pending', $admission);
        $this->releasedLab($patient, 'Complete Blood Count', 'Processing', $admission);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(1, $set->count(), 'Only Released is something the patient received.');
        $this->assertSame(350.00, $set->subtotal());
    }

    public function test_each_lab_test_is_priced_separately(): void
    {
        // The old derivation charged a flat 3200 if the patient had ever had a
        // lab request, so one cheap urinalysis cost the same as a full workup.
        $this->catalog('LAB-URINALYSIS', 'Urinalysis', ServiceCatalog::CATEGORY_LABORATORY, 200.00, 'test');
        $this->catalog('LAB-PCR', 'COVID-19 RT-PCR', ServiceCatalog::CATEGORY_LABORATORY, 1800.00, 'test');

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releasedLab($patient, 'Urinalysis', 'Released', $admission);
        $this->releasedLab($patient, 'COVID-19 RT-PCR', 'Released', $admission);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(2, $set->count());
        $this->assertSame(2000.00, $set->subtotal(), '200 + 1800, not a flat fee either way.');
    }

    public function test_an_unpriced_test_is_reported_rather_than_billed_as_free(): void
    {
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releasedLab($patient, 'MRI', 'Released', $admission);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(0, $set->count(), 'An unpriced charge must not become a PHP 0.00 line.');
        $this->assertTrue($set->hasUnpriced());

        $labels = collect($set->unpriced)->pluck('description');
        $this->assertTrue(
            $labels->contains('MRI'),
            'The unpriced test must be named so a reviewer can go and price it. Got: '.$labels->implode(', ')
        );

        $mri = collect($set->unpriced)->firstWhere('description', 'MRI');
        $this->assertNull($mri['catalog_item_id']);
        $this->assertSame(0.0, (float) $mri['amount'], 'Reported, not billed.');
    }

    // ---- Pharmacy ----------------------------------------------------------

    public function test_only_dispensed_prescriptions_are_billed(): void
    {
        $this->catalog('MED-PARA', 'Paracetamol 500mg', ServiceCatalog::CATEGORY_PHARMACY, 12.00);

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->dispensedRx($patient, 'Paracetamol 500mg', 'Dispensed', $admission);
        $this->dispensedRx($patient, 'Paracetamol 500mg', 'Pending Review', $admission);
        $this->dispensedRx($patient, 'Paracetamol 500mg', 'Cancelled', $admission);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(1, $set->count(), 'Dispensed is when the drug leaves the pharmacy.');
        $this->assertSame(12.00, $set->subtotal());
    }

    public function test_each_drug_on_a_script_is_its_own_line(): void
    {
        $this->catalog('MED-A', 'Drug A', ServiceCatalog::CATEGORY_PHARMACY, 100.00);
        $this->catalog('MED-B', 'Drug B', ServiceCatalog::CATEGORY_PHARMACY, 250.00);

        $patient = $this->patient();
        $admission = $this->admission($patient);

        $rx = Prescription::create([
            'rx_no' => 'RX-MULTI-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'prescribed_by' => 'Dr. Probe',
            'date_prescribed' => now()->subDay(),
            'priority' => 'Routine',
            'status' => 'Dispensed',
        ]);
        $rx->items()->create(['medication' => 'Drug A', 'dosage' => '1', 'route' => 'Oral', 'frequency' => 'OD', 'duration' => '5d']);
        $rx->items()->create(['medication' => 'Drug B', 'dosage' => '1', 'route' => 'Oral', 'frequency' => 'OD', 'duration' => '5d']);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(2, $set->count());
        $this->assertSame(350.00, $set->subtotal());
    }

    public function test_a_dispensed_drug_with_no_price_is_reported(): void
    {
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->dispensedRx($patient, 'Unobtainium 900mg', 'Dispensed', $admission);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(0, $set->count());

        $labels = collect($set->unpriced)->pluck('description');
        $this->assertTrue(
            $labels->contains('Unobtainium 900mg'),
            'The unpriced drug must be named. Got: '.$labels->implode(', ')
        );
    }

    public function test_a_priced_stay_beside_an_unpriced_test_reports_only_the_test(): void
    {
        // With room and fee priced, MRI is the only gap - which is the case the
        // reviewer has to act on.
        $this->catalog('ROOM-GENERAL', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 1800.00, 'day');
        $this->catalog('PROF-GENERAL', 'Professional Fee', ServiceCatalog::CATEGORY_PROFESSIONAL, 6500.00);

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releasedLab($patient, 'MRI', 'Released', $admission);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(2, $set->count(), 'Room and the professional fee still bill.');
        $this->assertCount(1, $set->unpriced);
        $this->assertSame('MRI', $set->unpriced[0]['description']);
    }

    // ---- Attribution and double-charging -----------------------------------

    public function test_charges_outside_the_stay_are_not_attributed_to_it(): void
    {
        $this->catalog('LAB-CBC', 'Complete Blood Count', ServiceCatalog::CATEGORY_LABORATORY, 350.00, 'test');

        $patient = $this->patient();
        $admission = Admission::create([
            'admission_no' => 'ADM-NARROW-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(1)->setTime(9, 0),
            'discharge_date' => now()->setTime(9, 0),
            'admission_type' => 'Emergency',
            'department' => 'Cardiology',
        ]);

        // Same patient, but three months ago - a previous stay.
        LaboratoryRequest::create([
            'request_no' => 'LAB-OLD-'.uniqid(),
            'patient_id' => $patient->id,
            'test_type' => 'Complete Blood Count',
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => 'Released',
            'date_requested' => now()->subMonths(3),
        ]);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(0, $set->count(), 'A lab result from a previous stay belongs on that stay\'s bill.');
    }

    public function test_a_charge_already_on_a_posted_invoice_is_not_billed_twice(): void
    {
        $this->catalog('LAB-CBC', 'Complete Blood Count', ServiceCatalog::CATEGORY_LABORATORY, 350.00, 'test');

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $lab = $this->releasedLab($patient, 'Complete Blood Count', 'Released', $admission);

        // Already posted on a receivable.
        $invoice = Invoice::create([
            'invoice_no' => 'INV-POSTED-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Cardiology',
            'invoice_date' => now()->subDay()->toDateString(),
            'total_amount' => 350.00,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'status' => Invoice::STATUS_UNPAID,
            'finalized_at' => now(),
        ]);
        $invoice->items()->create([
            'description' => 'Complete Blood Count',
            'amount' => 350.00,
            'source_type' => InvoiceItem::SOURCE_LAB,
            'source_id' => $lab->id,
        ]);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(0, $set->count(), 'The patient has already been billed for this result.');
    }

    public function test_a_charge_on_an_unfinalized_draft_is_still_offered(): void
    {
        // The opposite case, and the reason the exclusion is scoped to posted
        // invoices: regenerating a draft must still include what that draft is
        // already carrying, or every regenerate would silently delete the bill.
        $this->catalog('LAB-CBC', 'Complete Blood Count', ServiceCatalog::CATEGORY_LABORATORY, 350.00, 'test');

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $lab = $this->releasedLab($patient, 'Complete Blood Count', 'Released', $admission);

        $draft = Invoice::create([
            'invoice_no' => 'INV-DRAFT-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Cardiology',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 350.00,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'status' => Invoice::STATUS_DRAFT,
            'open_draft_key' => Invoice::draftKey($patient->id, $admission->id),
        ]);
        $draft->items()->create([
            'description' => 'Complete Blood Count',
            'amount' => 350.00,
            'source_type' => InvoiceItem::SOURCE_LAB,
            'source_id' => $lab->id,
        ]);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(1, $set->count());
        $this->assertSame(350.00, $set->subtotal());
    }

    public function test_the_stay_is_not_rebilled_after_it_has_been_posted(): void
    {
        $this->catalog('ROOM-CARDIO', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 2200.00, 'day', 'Cardiology');
        $this->catalog('PROF-CARDIO', 'Professional Fee', ServiceCatalog::CATEGORY_PROFESSIONAL, 8500.00, 'item', 'Cardiology');

        $patient = $this->patient();
        $admission = $this->admission($patient, 'Cardiology', dischargedAt: 'yes');

        $invoice = Invoice::create([
            'invoice_no' => 'INV-STAY-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Cardiology',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 10700.00,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'status' => Invoice::STATUS_UNPAID,
            'finalized_at' => now(),
        ]);
        // One admission line stands for both room and professional fee.
        $invoice->items()->create([
            'description' => 'Room & Board (3 days)',
            'amount' => 6600.00,
            'source_type' => InvoiceItem::SOURCE_ADMISSION,
            'source_id' => $admission->id,
        ]);

        $set = $this->builder()->build($patient->id, $admission);

        $this->assertSame(0, $set->count(), 'A posted stay must not be charged a second time.');
    }

    // ---- Purity ------------------------------------------------------------

    public function test_building_writes_nothing(): void
    {
        // The reason "Regenerate" is safe: charges are derived on demand rather
        // than stored, so there is no ledger to fall out of step with the chart.
        $this->catalog('LAB-CBC', 'Complete Blood Count', ServiceCatalog::CATEGORY_LABORATORY, 350.00, 'test');

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releasedLab($patient, 'Complete Blood Count', 'Released', $admission);
        $this->dispensedRx($patient, 'Paracetamol 500mg', 'Dispensed', $admission);

        $before = [
            'invoices' => Invoice::withDrafts()->count(),
            'items' => InvoiceItem::count(),
            'labs' => LaboratoryRequest::count(),
            'rx' => Prescription::count(),
        ];

        $this->builder()->build($patient->id, $admission);
        $this->builder()->build($patient->id, $admission);

        $this->assertSame($before['invoices'], Invoice::withDrafts()->count());
        $this->assertSame($before['items'], InvoiceItem::count());
        $this->assertSame($before['labs'], LaboratoryRequest::count());
        $this->assertSame($before['rx'], Prescription::count());
    }

    public function test_two_builds_of_unchanged_data_fingerprint_identically(): void
    {
        // This is what lets the UI say "nothing has changed since you generated
        // this" without storing a snapshot to compare against.
        $this->catalog('LAB-CBC', 'Complete Blood Count', ServiceCatalog::CATEGORY_LABORATORY, 350.00, 'test');

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releasedLab($patient, 'Complete Blood Count', 'Released', $admission);

        $first = $this->builder()->build($patient->id, $admission)->fingerprint();
        $second = $this->builder()->build($patient->id, $admission)->fingerprint();

        $this->assertSame($first, $second);
    }

    public function test_a_new_charge_changes_the_fingerprint(): void
    {
        $this->catalog('LAB-CBC', 'Complete Blood Count', ServiceCatalog::CATEGORY_LABORATORY, 350.00, 'test');
        $this->catalog('LAB-PCR', 'COVID-19 RT-PCR', ServiceCatalog::CATEGORY_LABORATORY, 1800.00, 'test');

        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releasedLab($patient, 'Complete Blood Count', 'Released', $admission);

        $before = $this->builder()->build($patient->id, $admission)->fingerprint();
        $this->releasedLab($patient, 'COVID-19 RT-PCR', 'Released', $admission);
        $after = $this->builder()->build($patient->id, $admission)->fingerprint();

        $this->assertNotSame($before, $after, 'A result released after generation must be detectable.');
    }
}
