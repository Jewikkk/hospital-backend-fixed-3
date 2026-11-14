<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\ServiceCatalog;
use App\Models\User;
use App\Services\BillGenerator;
use App\Services\ChargeCatalog;
use App\Services\PatientBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Two buttons, one bill.
 *
 * The promise being tested is that Generate Bill on the Billing page and
 * Generate Bill on the Discharge Clearance panel produce the SAME billing
 * record for a stay, however many times and from wherever it is pressed. That is
 * not a UI convention here - it is one method, BillGenerator::ensureDraft(),
 * plus a unique index on invoices.open_draft_key. These assert the behaviour
 * survives contact with both entry points and with a repeat press.
 */
class BillGenerationTest extends TestCase
{
    use RefreshDatabase;

    private function billingUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Billing Officer', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function priceCatalog(): void
    {
        ServiceCatalog::create([
            'code' => 'ROOM-SURGERY', 'name' => 'Room & Board',
            'category' => ServiceCatalog::CATEGORY_ROOM, 'unit' => 'day',
            'price' => 2600.00, 'department' => 'Surgery',
        ]);
        ServiceCatalog::create([
            'code' => 'PROF-SURGERY', 'name' => 'Professional Fee',
            'category' => ServiceCatalog::CATEGORY_PROFESSIONAL, 'unit' => 'item',
            'price' => 12000.00, 'department' => 'Surgery',
        ]);
        ServiceCatalog::create([
            'code' => 'LAB-CBC', 'name' => 'Complete Blood Count',
            'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test',
            'price' => 350.00, 'department' => '',
        ]);
        ChargeCatalog::flush();
    }

    private function patient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-GEN-'.uniqid(),
            'first_name' => 'Generate',
            'last_name' => 'Probe',
            'birth_date' => '1980-01-01',
            'gender' => 'Female',
        ]);
    }

    private function admission(Patient $patient, bool $discharged = true): Admission
    {
        return Admission::create([
            'admission_no' => 'ADM-GEN-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2)->setTime(8, 0),
            'discharge_date' => $discharged ? now()->setTime(12, 0) : null,
            'admission_type' => 'Emergency',
            'department' => 'Surgery',
        ]);
    }

    private function releaseLab(Patient $patient, Admission $admission, string $test = 'Complete Blood Count'): void
    {
        LaboratoryRequest::create([
            'request_no' => 'LAB-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'test_type' => $test,
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => 'Released',
            'date_requested' => now()->subDay(),
        ]);
    }

    private function clearanceFor(Patient $patient, Admission $admission): DischargeClearance
    {
        return DischargeClearance::create([
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'room' => '312',
            'bed' => 'A',
        ]);
    }

    // ---- One record, two doors ---------------------------------------------

    public function test_both_entry_points_return_the_same_billing_record(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releaseLab($patient, $admission);
        $this->clearanceFor($patient, $admission);

        // The Billing page.
        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ])->assertRedirect();

        $this->assertSame(1, Invoice::drafts()->count());
        $fromBilling = Invoice::drafts()->first();

        // The Discharge Clearance panel: a second, separate submission.
        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ])->assertRedirect();

        $this->assertSame(1, Invoice::drafts()->count(), 'Two presses, two bills. This is the bug.');
        $this->assertTrue($fromBilling->is(Invoice::drafts()->first()));
    }

    public function test_repeated_generation_does_not_accumulate_duplicate_lines(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releaseLab($patient, $admission);

        foreach (range(1, 3) as $ignored) {
            $this->actingAs($user)->post(route('billing.invoices.generate'), [
                'patient_id' => $patient->id,
                'admission_id' => $admission->id,
            ]);
        }

        $draft = Invoice::drafts()->first();

        $this->assertSame(3, $draft->items()->count(), 'Room, professional fee, one lab result.');
        $this->assertSame(1, $draft->items()->where('source_type', 'lab_request')->count());
    }

    public function test_the_service_returns_the_existing_rather_than_building_a_second(): void
    {
        $this->priceCatalog();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releaseLab($patient, $admission);

        $generator = app(BillGenerator::class);

        $first = $generator->ensureDraft($patient, $admission);
        $second = $generator->ensureDraft($patient, $admission);

        $this->assertTrue($first['created']);
        $this->assertFalse($second['created'], 'The second call must find the first draft.');
        $this->assertTrue($first['invoice']->is($second['invoice']));
        $this->assertSame(1, Invoice::drafts()->count());
    }

    public function test_finalizing_frees_the_stay_for_a_fresh_draft(): void
    {
        // Not a loophole: once the bill is posted, later charges on the same stay
        // need somewhere to go, and a draft is the right place.
        $this->priceCatalog();
        ServiceCatalog::create([
            'code' => 'LAB-UA', 'name' => 'Urinalysis',
            'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test',
            'price' => 200.00, 'department' => '',
        ]);
        ChargeCatalog::flush();

        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->releaseLab($patient, $admission);

        $generator = app(BillGenerator::class);
        $generator->ensureDraft($patient, $admission);

        $draft = Invoice::drafts()->first();
        $this->actingAs($user)->post(route('billing.invoices.finalize', $draft->id), [
            'reason' => 'First bill.',
            'password' => 'password',
        ])->assertRedirect();

        $this->assertSame(Invoice::STATUS_UNPAID, $draft->refresh()->status);

        $this->releaseLab($patient, $admission, 'Urinalysis');
        $second = $generator->ensureDraft($patient, $admission);

        $this->assertTrue($second['created']);
        // withDrafts(): the default scope hides the new draft, and counting only
        // posted bills would look like the follow-up charge went missing.
        $this->assertSame(2, Invoice::withDrafts()->count(), 'One posted bill and one new draft.');
        // The already-posted lab result must not be billed twice.
        $this->assertSame(
            1,
            $second['invoice']->items()->where('source_type', 'lab_request')->count(),
            'Only the new result belongs on the second bill.'
        );
    }

    // ---- What lands on the draft -------------------------------------------

    public function test_the_generated_draft_is_not_receivable(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);

        $this->assertSame(1, Invoice::withDrafts()->count());
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0.0, (new PatientBalance)->outstanding($patient->id));
    }

    public function test_generated_lines_carry_their_source_and_price(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $lab = LaboratoryRequest::create([
            'request_no' => 'LAB-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'test_type' => 'Complete Blood Count',
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => 'Released',
            'date_requested' => now()->subDay(),
        ]);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);

        $line = Invoice::drafts()->first()->items()->where('source_type', 'lab_request')->first();

        $this->assertNotNull($line);
        $this->assertSame($lab->id, (int) $line->source_id, 'The bill must be able to name the result behind it.');
        $this->assertNotNull($line->catalog_item_id, 'And the price row that priced it.');
        $this->assertSame(350.00, (float) $line->unit_price);
    }

    public function test_an_unpriced_charge_is_reported_and_left_off(): void
    {
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        // No price list at all, so room, fee and this result are all unpriced.
        ChargeCatalog::flush();
        LaboratoryRequest::create([
            'request_no' => 'LAB-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'test_type' => 'MRI',
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => 'Released',
            'date_requested' => now()->subDay(),
        ]);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ])->assertSessionHas('status');

        $message = (string) session('status');

        $this->assertStringContainsString('No chargeable activity', $message);
        $this->assertStringContainsString('MRI', $message, 'The reviewer has to be told which charge needs pricing.');

        $this->assertSame(0, Invoice::drafts()->count(), 'Nothing priced means nothing billed.');
    }

    public function test_one_unpriced_charge_does_not_hide_the_priced_ones(): void
    {
        // The realistic case: the price list covers the stay but the EMR
        // recorded a test nobody has priced yet.
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->releaseLab($patient, $admission);
        $this->releaseLab($patient, $admission, 'MRI');

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ])->assertSessionHas('status');

        $message = (string) session('status');

        $this->assertStringContainsString('could not be priced', $message);
        $this->assertStringContainsString('MRI', $message);
        $this->assertStringContainsString('nothing was billed at zero', $message);

        $draft = Invoice::drafts()->first();
        $this->assertNotNull($draft);
        $this->assertSame(3, $draft->items()->count(), 'Room, fee and the priced result still bill.');
        $this->assertSame(0, $draft->items()->where('description', 'MRI')->count());
    }

    // ---- Regenerate --------------------------------------------------------

    public function test_regenerate_discards_manual_adjustments(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);

        $draft = Invoice::drafts()->first();
        $this->assertSame(2, $draft->items()->count());

        // Someone edits the lines by hand.
        $this->actingAs($user)->put(route('billing.invoices.update', $draft->id), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Surgery',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Courtesy adjustment', 'amount' => '1.00']],
        ])->assertRedirect();
        $this->assertSame(1, $draft->refresh()->items()->count());

        $this->actingAs($user)->post(route('billing.invoices.regenerate', $draft->id))
            ->assertRedirect();

        $draft->refresh();
        $this->assertSame(2, $draft->items()->count(), 'Regenerate rebuilds from the chart.');
        $this->assertSame(0, $draft->items()->where('description', 'Courtesy adjustment')->count());
    }

    public function test_generating_does_not_silently_discard_adjustments(): void
    {
        // Pressing the same button twice must be safe, so it must NOT rebuild.
        // Rebuilding is a separate, confirmed action.
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);

        $draft = Invoice::drafts()->first();
        $this->actingAs($user)->put(route('billing.invoices.update', $draft->id), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Surgery',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Courtesy adjustment', 'amount' => '1.00']],
        ]);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);

        $this->assertSame(
            1,
            $draft->refresh()->items()->where('description', 'Courtesy adjustment')->count(),
            'Generating again must leave the reviewer\'s own correction alone.'
        );
    }

    public function test_a_finalized_bill_cannot_be_regenerated(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);

        $draft = Invoice::drafts()->first();
        $this->actingAs($user)->post(route('billing.invoices.finalize', $draft->id), [
            'reason' => 'Posted.',
            'password' => 'password',
        ]);

        $this->actingAs($user)->post(route('billing.invoices.regenerate', $draft->id))
            ->assertSessionHasErrors('status');

        $this->assertSame(2, $draft->refresh()->items()->count(), 'A posted bill is untouched.');
    }

    public function test_staleness_is_detected_when_a_result_arrives_late(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);

        $generator = app(BillGenerator::class);
        $draft = Invoice::drafts()->first();

        $this->assertFalse(
            $generator->isStale($draft),
            'A freshly generated draft is not stale - otherwise the banner would nag from the first second.'
        );

        $this->releaseLab($patient, $admission);

        $this->assertTrue(
            $generator->isStale($draft),
            'A result released after generation has to be detectable without storing a snapshot.'
        );
    }

    // ---- Authorization -----------------------------------------------------

    public function test_a_read_only_role_cannot_generate_a_bill(): void
    {
        $nurse = User::factory()->create();
        $nurse->forceFill(['role' => 'Nurse', 'status' => 'Active'])->save();

        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->actingAs($nurse->refresh())->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ])->assertForbidden();

        $this->assertSame(0, Invoice::withDrafts()->count());
    }

    public function test_an_admission_from_another_patient_is_refused(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $other = $this->patient();
        $admission = $this->admission($other);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ])->assertSessionHasErrors('admission_id');

        $this->assertSame(0, Invoice::withDrafts()->count(), 'A bill must never be built on someone else\'s stay.');
    }

    // ---- Clearance panel ---------------------------------------------------

    public function test_the_clearance_panel_shows_the_draft_and_its_balance(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $clearance = $this->clearanceFor($patient, $admission);

        $this->actingAs($user)->post(route('billing.invoices.generate'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);

        $draft = Invoice::drafts()->first();

        $html = $this->actingAs($user)
            ->get(route('billing.discharge-clearance', ['clearance_id' => $clearance->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($draft->invoice_no, $html, 'The panel must name the draft it found.');
        $this->assertStringContainsString('awaiting review', $html);
        // The Generate button becomes an Open link, so there is one bill and one
        // way to reach it.
        $this->assertStringNotContainsString('Generate Bill', $html);
    }

    public function test_the_clearance_panel_offers_generate_when_no_bill_exists(): void
    {
        $this->priceCatalog();
        $user = $this->billingUser();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $clearance = $this->clearanceFor($patient, $admission);

        $html = $this->actingAs($user)
            ->get(route('billing.discharge-clearance', ['clearance_id' => $clearance->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('No bill raised yet', $html);
        $this->assertStringContainsString('Generate Bill', $html);
    }
}
