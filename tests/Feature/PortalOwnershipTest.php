<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientImmunization;
use App\Models\PatientNotification;
use App\Models\PatientSurgery;
use App\Models\Prescription;
use App\Models\PrivacyIncident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Portal record ownership.
 *
 * Every section is scoped to the verified linked patient, every
 * single-record view re-checks ownership (404 for another patient's rows
 * — a wrong ID must read as "does not exist", never "forbidden"), and only
 * Released labs, Dispensed prescriptions and finalized invoices are
 * visible at all. Drafts, voided rows and other patients' rows stay
 * unreachable even by direct URL.
 */
class PortalOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
        ]);
    }

    private function makePatient(string $tag): Patient
    {
        return Patient::create([
            'patient_no' => 'P-PO-'.$tag.'-'.uniqid(),
            'first_name' => 'Owner',
            'last_name' => $tag,
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
    }

    private function makeAccount(Patient $patient): PatientAccount
    {
        $account = PatientAccount::create([
            'name' => 'Owner '.$patient->last_name,
            'email' => 'owner-'.strtolower($patient->last_name).'-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $account->forceFill([
            'patient_id' => $patient->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ])->save();

        return $account->refresh();
    }

    private function asOwner(PatientAccount $account)
    {
        return $this->actingAs($account, 'patient');
    }

    public function test_cross_patient_records_are_invisible(): void
    {
        $mine = $this->makePatient('Mine');
        $theirs = $this->makePatient('Theirs');
        $me = $this->makeAccount($mine);

        $admission = Admission::create([
            'admission_no' => 'ADM-PO-'.uniqid(),
            'patient_id' => $theirs->id,
            'admission_date' => now()->subDay(),
            'admission_type' => 'Emergency',
            'department' => 'Surgery',
            'status' => 'Discharged',
        ]);

        $invoice = Invoice::create([
            'invoice_no' => 'INV-PO-'.uniqid(),
            'patient_id' => $theirs->id,
            'admission_id' => $admission->id,
            'department' => 'Surgery',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000.00,
            'paid_amount' => 0,
            'status' => 'Unpaid',
        ]);

        // Lists show only mine.
        $this->asOwner($me)->get(route('portal.records'))->assertOk()->assertDontSee($admission->admission_no, false);
        $this->asOwner($me)->get(route('portal.billing'))->assertOk()->assertDontSee($invoice->invoice_no, false);

        // Direct URLs 404 rather than 403: IDs cannot be probed.
        $this->asOwner($me)->get(route('portal.records.show', $admission))->assertNotFound();
        $this->asOwner($me)->get(route('portal.billing.show', $invoice))->assertNotFound();
    }

    public function test_unreleased_labs_undispensed_meds_and_drafts_stay_hidden(): void
    {
        $patient = $this->makePatient('Hidden');
        $me = $this->makeAccount($patient);

        $pending = LaboratoryRequest::create([
            'request_no' => 'LAB-PO-'.uniqid(),
            'patient_id' => $patient->id,
            'test_type' => 'CBC',
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => 'Processing',
            'date_requested' => now()->subDay(),
        ]);

        $rx = Prescription::create([
            'rx_no' => 'RX-PO-'.uniqid(),
            'patient_id' => $patient->id,
            'prescribed_by' => 'Dr. Probe',
            'date_prescribed' => now()->subDay(),
            'priority' => 'Routine',
            'status' => 'Pending',
        ]);
        $rx->items()->create([
            'medication' => 'Paracetamol', 'dosage' => '500mg',
            'route' => 'Oral', 'frequency' => 'TID', 'duration' => '3 days',
        ]);

        $draft = Invoice::withoutGlobalScopes()->create([
            'invoice_no' => 'INV-PO-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Surgery',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 500.00,
            'paid_amount' => 0,
            'status' => Invoice::STATUS_DRAFT,
        ]);
        $draft->items()->create(['description' => 'Unreviewed line', 'amount' => 500.00, 'source_type' => 'manual']);

        $this->asOwner($me)->get(route('portal.labs.show', $pending))->assertNotFound();
        $this->asOwner($me)->get(route('portal.prescriptions.show', $rx))->assertNotFound();
        $this->asOwner($me)->get(route('portal.billing.show', $draft))->assertNotFound();
        $this->asOwner($me)->get(route('portal.labs'))->assertOk()->assertDontSee('CBC', false);
        $this->asOwner($me)->get(route('portal.billing'))->assertOk()->assertDontSee($draft->invoice_no, false);
    }

    public function test_released_and_dispensed_rows_are_visible_to_the_owner(): void
    {
        $patient = $this->makePatient('Visible');
        $me = $this->makeAccount($patient);

        $lab = LaboratoryRequest::create([
            'request_no' => 'LAB-PO-'.uniqid(),
            'patient_id' => $patient->id,
            'test_type' => 'CBC',
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => 'Released',
            'date_requested' => now()->subDay(),
        ]);

        $rx = Prescription::create([
            'rx_no' => 'RX-PO-'.uniqid(),
            'patient_id' => $patient->id,
            'prescribed_by' => 'Dr. Probe',
            'date_prescribed' => now()->subDay(),
            'priority' => 'Routine',
            'status' => 'Dispensed',
        ]);
        $rx->items()->create([
            'medication' => 'Amoxicillin', 'dosage' => '500mg',
            'route' => 'Oral', 'frequency' => 'TID', 'duration' => '7 days',
        ]);

        $this->asOwner($me)->get(route('portal.labs.show', $lab))->assertOk()->assertSee('CBC', false);
        $this->asOwner($me)->get(route('portal.prescriptions.show', $rx))->assertOk()->assertSee('Amoxicillin', false);
    }

    public function test_visit_detail_shows_the_full_patient_picture(): void
    {
        $patient = $this->makePatient('Full');
        $patient->forceFill([
            'blood_type' => 'O+',
            'height_cm' => 170,
            'weight_kg' => 65,
        ])->save();
        $me = $this->makeAccount($patient);

        $admission = Admission::create([
            'admission_no' => 'ADM-PO-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2),
            'admission_type' => 'Emergency',
            'department' => 'Cardiology',
            'diagnosis' => 'Acute Bronchitis',
            'attending_physician' => 'Dr. Reyes',
            'status' => 'Discharged',
        ]);
        PatientCondition::create([
            'patient_id' => $patient->id, 'condition' => 'Hypertension',
            'diagnosis_date' => now()->subYear()->toDateString(),
            'status' => 'Ongoing', 'severity' => 'Moderate',
        ]);
        PatientAllergy::create([
            'patient_id' => $patient->id, 'allergen' => 'Penicillin',
            'reaction' => 'Rash', 'severity' => 'Severe',
        ]);
        PatientSurgery::create([
            'patient_id' => $patient->id, 'procedure' => 'Appendectomy',
            'surgery_date' => now()->subYears(2)->toDateString(),
            'surgeon' => 'Dr. Cruz', 'facility' => 'Main OR',
        ]);
        PatientImmunization::create([
            'patient_id' => $patient->id, 'vaccine' => 'Flu 2026',
            'date_administered' => now()->subMonths(6)->toDateString(),
            'status' => 'Completed',
        ]);

        $html = $this->asOwner($me)->get(route('portal.records.show', $admission))->assertOk()->getContent();

        foreach (['Acute Bronchitis', 'Dr. Reyes', 'O+', 'Hypertension', 'Penicillin', 'Appendectomy', 'Dr. Cruz', 'Flu 2026'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        // Derived vitals render from the recorded measurements.
        $this->assertStringContainsString('22.5', $html);
    }

    public function test_notifications_only_approved_and_only_mine(): void
    {
        $mine = $this->makePatient('MineN');
        $theirs = $this->makePatient('TheirsN');
        $me = $this->makeAccount($mine);

        $incident = PrivacyIncident::create([
            'title' => 'Probe incident',
            'discovered_at' => now()->subDay(),
            'severity' => 'Medium',
            'status' => 'Investigating',
        ]);

        $approvedMine = PatientNotification::create([
            'privacy_incident_id' => $incident->id,
            'patient_id' => $mine->id,
            'title' => 'Notice for you',
            'body' => 'Patient-safe wording.',
            'status' => PatientNotification::STATUS_APPROVED,
            'approved_by' => 'DPO',
            'approved_at' => now(),
        ]);

        $draftMine = PatientNotification::create([
            'privacy_incident_id' => $incident->id,
            'patient_id' => $mine->id,
            'title' => 'Unapproved draft',
            'body' => 'Still being written.',
            'status' => PatientNotification::STATUS_DRAFT,
        ]);

        $approvedTheirs = PatientNotification::create([
            'privacy_incident_id' => $incident->id,
            'patient_id' => $theirs->id,
            'title' => 'Someone else notice',
            'body' => 'Not yours.',
            'status' => PatientNotification::STATUS_APPROVED,
            'approved_by' => 'DPO',
            'approved_at' => now(),
        ]);

        $html = $this->asOwner($me)->get(route('portal.notifications'))->assertOk()->getContent();

        $this->assertStringContainsString('Notice for you', $html);
        $this->assertStringNotContainsString('Unapproved draft', $html);
        $this->assertStringNotContainsString('Someone else notice', $html);
        // No investigation columns leak through the notification view.
        $this->assertStringNotContainsString('Probe incident', $html);

        unset($approvedMine, $draftMine, $approvedTheirs);
    }

    public function test_pending_account_reaches_no_record_routes(): void
    {
        $pending = PatientAccount::create([
            'name' => 'Pending Probe',
            'email' => 'pending-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);

        // Unverified email holds at verification first…
        foreach (['portal.records', 'portal.billing'] as $route) {
            $this->actingAs($pending, 'patient')->get(route($route))->assertRedirect(route('portal.verification.notice'));
        }

        // …then the unlinked account waits in the waiting room.
        $pending->markEmailAsVerified();
        foreach (['portal.records', 'portal.labs', 'portal.prescriptions', 'portal.billing', 'portal.notifications', 'portal.requests'] as $route) {
            $this->actingAs($pending, 'patient')->get(route($route))->assertRedirect(route('portal.pending'));
        }
        $this->actingAs($pending, 'patient')->get(route('portal.pending'))->assertOk();
    }
}
