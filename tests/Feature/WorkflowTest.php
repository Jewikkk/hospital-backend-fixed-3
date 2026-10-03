<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Prescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 3 input flows: claim filing, lab results, prescription
 * transitions, clearance creation, payment completion, patient sync.
 */
class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role)
    {
        $user = \App\Models\User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-WF-' . uniqid(),
            'first_name' => 'Work',
            'last_name' => 'Flow',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
    }

    public function test_claim_filing_queues_pending_claim(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();

        // A claim has to be backed by a finalized bill. Filing one against a
        // patient with no billing history was previously accepted and only
        // surfaced later, inside approve(), when the credit could not be raised.
        Invoice::create([
            'invoice_no' => 'INV-WF-' . uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 5000,
            'paid_amount' => 0,
            'status' => Invoice::STATUS_UNPAID,
            'finalized_at' => now(),
        ]);

        $this->actingAs($officer)->post(route('claims.store'), [
            'patient_id' => $patient->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Inpatient',
            'date_filed' => now()->toDateString(),
            'amount_claimed' => 5000,
        ])->assertSessionHasNoErrors();

        $claim = Claim::where('patient_id', $patient->id)->firstOrFail();
        $this->assertSame('Pending', $claim->status);
        $this->assertSame('For Review', $claim->next_action);
        $this->assertMatchesRegularExpression('/^CLM-' . now()->format('Y') . '-/', $claim->claim_no);

        $this->actingAs($officer)->get(route('claims.pending', ['search' => $claim->claim_no]))
            ->assertOk()->assertSee($claim->claim_no);
    }

    public function test_claim_filing_rejects_foreign_admission(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();
        $other = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-WF-' . uniqid(),
            'patient_id' => $other->id,
            'admission_date' => now(),
        ]);

        $this->actingAs($officer)->post(route('claims.store'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'claim_type' => 'Inpatient',
            'date_filed' => now()->toDateString(),
            'amount_claimed' => 5000,
        ])->assertSessionHasErrors('admission_id');

        $this->assertSame(0, Claim::count());
    }

    public function test_lab_result_entry_and_release_flow(): void
    {
        $officer = $this->makeUser('Medical Records Officer');
        $patient = $this->makePatient();
        $request = LaboratoryRequest::create([
            'request_no' => 'LR-WF-' . uniqid(),
            'patient_id' => $patient->id,
            'test_type' => 'Blood Chemistry',
            'status' => 'Pending',
            'date_requested' => now(),
        ]);

        $this->actingAs($officer)->post(route('emr.laboratory-results.results.store', $request), [
            'parameter' => 'Hemoglobin',
            'result' => '13.5 g/dL',
            'reference_range' => '12.0 - 16.0 g/dL',
            'interpretation' => 'Normal',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Processing', $request->refresh()->status);
        $this->assertSame(1, $request->results()->count());

        $this->actingAs($officer)->patch(route('emr.laboratory-results.status.update', $request), ['status' => 'Released'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Released', $request->refresh()->status);

        // Terminal: cannot reopen a released request.
        $this->actingAs($officer)->patch(route('emr.laboratory-results.status.update', $request), ['status' => 'Processing'])
            ->assertSessionHasErrors('status');
    }

    public function test_prescription_dispense_is_terminal(): void
    {
        $officer = $this->makeUser('Medical Records Officer');
        $patient = $this->makePatient();
        $rx = Prescription::create([
            'rx_no' => 'RX-WF-' . uniqid(),
            'patient_id' => $patient->id,
            'date_prescribed' => now()->toDateString(),
            'status' => 'Pending',
        ]);

        $this->actingAs($officer)->patch(route('emr.prescriptions.status.update', $rx), ['status' => 'Dispensed'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Dispensed', $rx->refresh()->status);

        $this->actingAs($officer)->patch(route('emr.prescriptions.status.update', $rx), ['status' => 'Cancelled'])
            ->assertSessionHasErrors('status');
    }

    public function test_clearance_creation_and_full_discharge_cycle(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-WF-' . uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now(),
            'status' => 'Admitted',
        ]);

        $this->actingAs($officer)->post(route('billing.discharge-clearance.store'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ])->assertSessionHasNoErrors();

        $clearance = DischargeClearance::where('admission_id', $admission->id)->firstOrFail();
        $this->assertSame('Waiting Billing', $clearance->status);
        $this->assertGreaterThan(0, $clearance->checklistItems()->count());

        // Duplicate open clearance for the same admission is rejected.
        $this->actingAs($officer)->post(route('billing.discharge-clearance.store'), [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ])->assertSessionHasErrors('admission_id');

        // Clear checklists, finalize, patient flips to Discharged.
        foreach ($clearance->checklistItems as $item) {
            $this->actingAs($officer)->post(route('billing.discharge-clearance.items.clear', $item))
                ->assertSessionHasNoErrors();
        }
        $this->actingAs($officer)->post(route('billing.discharge-clearance.finalize', $clearance))
            ->assertSessionHasNoErrors();

        $this->assertSame('Ready for Discharge', $clearance->refresh()->status);
        $this->assertSame('Discharged', $admission->refresh()->status);
        $this->assertSame('Discharged', $patient->refresh()->status);
    }

    public function test_pending_payment_can_be_completed(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = \App\Models\Invoice::create([
            'invoice_no' => 'INV-WF-' . uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000,
            'status' => 'Unpaid',
        ]);
        $payment = Payment::create([
            'receipt_no' => 'RCPT-WF-' . uniqid(),
            'invoice_id' => $invoice->id,
            'patient_id' => $patient->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 1000,
            'status' => 'Pending',
        ]);

        $this->actingAs($officer)->post(route('billing.payments.complete', $payment))
            ->assertSessionHasNoErrors();

        $this->assertSame('Completed', $payment->refresh()->status);
        $this->assertSame('Paid', $invoice->refresh()->status);
    }

    public function test_all_workflow_pages_render(): void
    {
        $emr = $this->makeUser('Medical Records Officer');
        $billing = $this->makeUser('Billing Officer');
        $claims = $this->makeUser('Claims Officer');

        $this->actingAs($claims)->get(route('claims.pending'))->assertOk();
        $this->actingAs($claims)->get(route('claims.documents'))->assertOk();
        $this->actingAs($emr)->get(route('emr.laboratory-results'))->assertOk();
        $this->actingAs($emr)->get(route('emr.prescriptions'))->assertOk();
        $this->actingAs($emr)->get(route('emr.patient-registry'))->assertOk();
        $this->actingAs($emr)->get(route('emr.admission-history'))->assertOk();
        $this->actingAs($billing)->get(route('billing.billing'))->assertOk();
        $this->actingAs($billing)->get(route('billing.payments'))->assertOk();
        $this->actingAs($billing)->get(route('billing.receipts'))->assertOk();
        $this->actingAs($billing)->get(route('billing.discharge-clearance'))->assertOk();
    }

    public function test_claims_dashboard_pagination_buttons_work(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();
        foreach ([0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10] as $i) {
            Claim::create([
                'claim_no' => 'CLM-PG-' . $i . '-' . uniqid(),
                'patient_id' => $patient->id,
                'date_filed' => now()->toDateString(),
                'status' => 'Pending',
            ]);
        }

        $page1 = $this->actingAs($officer)->get(route('claims.dashboard'));
        $page1->assertOk()->assertSee('page-btn', false);
        $page2 = $this->actingAs($officer)->get(route('claims.dashboard', ['page' => 2]));
        $page2->assertOk()->assertSee('Showing 11 to 11 of 11 results', false);
    }

    public function test_claims_and_documents_export_csv(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();
        $claim = Claim::create([
            'claim_no' => 'CLM-WF-' . uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
            'status' => 'Pending',
        ]);

        $export = $this->actingAs($officer)->get(route('claims.export'));
        $export->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString($claim->claim_no, (string) $export->streamedContent());

        $this->actingAs($officer)->get(route('claims.documents.export'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_payment_refund_reverses_invoice_after_step_up(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = \App\Models\Invoice::create([
            'invoice_no' => 'INV-WF-' . uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000,
            'paid_amount' => 1000,
            'status' => 'Paid',
        ]);
        $payment = Payment::create([
            'receipt_no' => 'RCPT-WF-' . uniqid(),
            'invoice_id' => $invoice->id,
            'patient_id' => $patient->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ]);

        $this->actingAs($officer)->post(route('billing.payments.refund', $payment), ['password' => 'password', 'reason' => 'Duplicate receipt'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Refunded', $payment->refresh()->status);
        $this->assertSame(0.0, (float) $invoice->refresh()->paid_amount);
        $this->assertSame('Unpaid', $invoice->status);
        // The payment is now refunded, and the state check runs before any step-up:
// demanding a code to tell someone their refund already happened would be
// pointless. Repeat attempts therefore get the state error, not a code prompt.
        $this->actingAs($officer)->post(route('billing.payments.refund', $payment), [
            'password' => 'password',
            'reason' => 'Again',
        ])->assertSessionHasErrors('status');

        // A refundable payment with a wrong verification is refused outright.
        $this->flushSession();
        $second = Payment::create([
            'receipt_no' => 'RCPT-WF2-' . uniqid(),
            'invoice_id' => $invoice->id,
            'patient_id' => $patient->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 400,
            'status' => 'Completed',
        ]);

        $this->actingAs($officer)->post(route('billing.payments.refund', $second), [
            'password' => 'nope',
            'reason' => 'Attempt',
        ])->assertSessionHasErrors('step_up');
        $this->assertSame('Completed', $second->refresh()->status, 'No money may move without a verification.');

        // And a reason is mandatory, so a reversal can never be unexplained.
        $this->actingAs($officer)->post(route('billing.payments.refund', $second), [
            'password' => 'password',
        ])->assertSessionHasErrors('reason');
        $this->assertSame('Completed', $second->refresh()->status);
    }

    public function test_clearance_notify_follows_sms_toggle(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $patient->forceFill(['contact_number' => '+63000111222'])->save();
        $clearance = DischargeClearance::create([
            'patient_id' => $patient->id,
            'attending_physician' => 'Dr. Probe',
        ]);

        \App\Models\Setting::updateOrCreate(['setting_key' => 'sms_notifications'], ['setting_value' => '1', 'group' => 'notifications']);
        \App\Services\NotificationSettings::flushCache();
        $this->actingAs($officer)->post(route('billing.discharge-clearance.notify', $clearance))
            ->assertSessionHasNoErrors();

        \App\Models\Setting::updateOrCreate(['setting_key' => 'sms_notifications'], ['setting_value' => '0', 'group' => 'notifications']);
        \App\Services\NotificationSettings::flushCache();
        $this->actingAs($officer)->post(route('billing.discharge-clearance.notify', $clearance))
            ->assertSessionHasErrors('notify');
    }

    public function test_admit_and_discharge_sync_patient_status(): void
    {
        $officer = $this->makeUser('Medical Records Officer');
        $patient = $this->makePatient();

        $this->actingAs($officer)->post(route('emr.admissions.store'), [
            'patient_id' => $patient->id,
            'admission_date' => now()->toDateString(),
            'admission_type' => 'Emergency',
        ])->assertSessionHasNoErrors();

        $patient->refresh();
        $this->assertSame('Inpatient', $patient->status);
        $this->assertNotNull($patient->last_visit_at);
    }
}
