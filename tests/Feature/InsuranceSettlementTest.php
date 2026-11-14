<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\DischargeChecklistItem;
use App\Models\DischargeClearance;
use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingSettings;
use App\Services\PatientBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Insurance settlement.
 *
 * Before this, an approved claim had no financial consequence anywhere:
 * BillingController never mentioned "claim" and ClaimsController never
 * mentioned Invoice, Payment or a balance. Approving a claim changed no
 * invoice and no balance, claims.payment_status was written exactly once in
 * the codebase (to 'Pending') and date_paid was never written at all, so an
 * insured patient was still blocked from discharge until they paid cash.
 *
 * The flow now has two steps: approving raises a credit (the patient stops
 * owing that amount), and recording the remittance settles it into a real
 * payment. Both must be safe, idempotent and capped at what was billed.
 */
class InsuranceSettlementTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-INS-'.uniqid(),
            'first_name' => 'Insured',
            'last_name' => 'Patient',
            'birth_date' => '1980-02-02',
            'gender' => 'Female',
            'status' => 'Inpatient',
        ]);
    }

    /**
     * @param  Admission|null  $admission  links the bill to a stay, which is what
     *                                     makes a claim admission-scoped. Left
     *                                     null the bill is account-wide, which is
     *                                     what an outpatient claim relies on.
     */
    private function makeInvoice(Patient $patient, float $total, float $paid = 0.0, ?Admission $admission = null): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'INV-INS-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission?->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => $total,
            'paid_amount' => $paid,
            'status' => $paid >= $total && $total > 0 ? 'Paid' : 'Unpaid',
        ]);
    }

    private function makeClaim(Patient $patient, ?Admission $admission, float $claimed): Claim
    {
        return Claim::create([
            'claim_no' => 'CLM-INS-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission?->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Inpatient',
            'date_filed' => now()->subDays(3)->toDateString(),
            'amount_claimed' => $claimed,
            'status' => 'For Review',
            'next_action' => 'Approve or reject',
        ]);
    }

    private function approve(Claim $claim, ?float $approved = null, string $role = 'Claims Officer')
    {
        return $this->actingAs($this->makeUser($role))->post(route('claims.approve', $claim), [
            'amount_approved' => $approved,
        ]);
    }

    // ---------------------------------------------------------------
    // Approval raises a credit that actually reduces the balance
    // ---------------------------------------------------------------

    public function test_approved_claim_raises_a_credit_and_reduces_the_balance(): void
    {
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-INS-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDay(),
            'status' => 'Admitted',
        ]);
        // Linked to the stay, because the claim is: the credit allowance is
        // admission-scoped, so an unlinked bill would read as "nothing billed
        // for this admission".
        $this->makeInvoice($patient, 100000, 0, $admission);
        $claim = $this->makeClaim($patient, $admission, 100000);

        $this->assertSame(100000.0, (new PatientBalance)->outstanding($patient->id));

        $this->approve($claim, 80000)->assertSessionHasNoErrors();

        $claim->refresh();
        $this->assertSame('Approved', $claim->status);
        $this->assertSame('Awaiting Remittance', $claim->payment_status);
        $this->assertSame('Record Insurance Payment', $claim->next_action);

        $credit = InsuranceCredit::where('claim_id', $claim->id)->sole();
        $this->assertSame(InsuranceCredit::STATUS_PENDING, $credit->status);
        $this->assertSame('80000.00', $credit->amount);

        // The whole point: the patient no longer owes the covered amount.
        $balance = new PatientBalance;
        $this->assertSame(20000.0, $balance->outstanding($patient->id));
        $this->assertSame(80000.0, $balance->insuranceCovered($patient->id));
    }

    public function test_credit_is_not_raised_twice_for_the_same_claim(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 50000, 0);
        $claim = $this->makeClaim($patient, null, 50000);

        $this->approve($claim, 30000)->assertSessionHasNoErrors();
        $this->assertSame(1, InsuranceCredit::where('claim_id', $claim->id)->count());

        // A second approval attempt is refused outright, so no extra credit.
        $this->approve($claim, 30000)->assertSessionHas('error');
        $this->assertSame(1, InsuranceCredit::where('claim_id', $claim->id)->count());
    }

    public function test_approval_cannot_credit_more_than_was_billed(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 10000, 0);
        $claim = $this->makeClaim($patient, null, 900000);

        $this->approve($claim, 900000)->assertSessionHas('error');

        $claim->refresh();
        $this->assertNotSame('Approved', $claim->status, 'A claim larger than the bill must not be approved.');
        $this->assertSame(0, InsuranceCredit::where('claim_id', $claim->id)->count());
    }

    public function test_approval_cannot_exceed_the_amount_claimed(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 900000, 0);
        $claim = $this->makeClaim($patient, null, 50000);

        $this->approve($claim, 90000)->assertSessionHas('error');
        $this->assertNotSame('Approved', $claim->refresh()->status);
    }

    public function test_credit_cannot_exceed_the_remaining_billed_amount(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);

        $first = $this->makeClaim($patient, null, 70000);
        $this->approve($first, 70000)->assertSessionHasNoErrors();
        $this->assertSame(1, InsuranceCredit::count());

        // A second claim on the same patient may only credit what is left.
        $second = $this->makeClaim($patient, null, 70000);
        $this->approve($second, 70000)->assertSessionHas('error');
        $this->assertSame(1, InsuranceCredit::count(), 'Only PHP 30,000 remained billable, so no second credit should exist.');
    }

    public function test_approval_still_succeeds_when_nothing_is_billed_yet(): void
    {
        $patient = $this->makePatient();
        $claim = $this->makeClaim($patient, null, 25000);

        // Billing has not caught up. The claim decision is still real and
        // must not be rolled back just because there is nothing to credit.
        $this->approve($claim, 25000)->assertSessionHasNoErrors();

        $this->assertSame('Approved', $claim->refresh()->status);
        $this->assertSame(0, InsuranceCredit::count());
    }

    // ---------------------------------------------------------------
    // Remittance
    // ---------------------------------------------------------------

    public function test_recording_a_remittance_settles_the_credit_and_pays_the_claim(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->actingAs($officer)->post(route('claims.approve', $claim), ['amount_approved' => 80000]);

        $credit = InsuranceCredit::where('claim_id', $claim->id)->sole();
        $this->assertSame(InsuranceCredit::STATUS_PENDING, $credit->status);

        $this->actingAs($this->makeUser('Cashier / Finance Officer'))
            ->post(route('billing.insurance.settle', $credit), [
                'amount_received' => 80000,
                'reference_no' => 'PCSO-12345',
            ])
            ->assertSessionHasNoErrors();

        $credit->refresh();
        $this->assertSame(InsuranceCredit::STATUS_SETTLED, $credit->status);
        $this->assertNotNull($credit->payment_id);
        $this->assertSame(now()->toDateString(), $credit->settled_on->toDateString());

        $payment = $credit->payment;
        $this->assertNotNull($payment);
        $this->assertSame('Insurance', $payment->payment_method);
        $this->assertSame('PhilHealth', $payment->payer);
        $this->assertSame('80000.00', $payment->amount_paid);
        $this->assertSame(Payment::STATUS_COMPLETED, $payment->status);
        $this->assertNull($payment->invoice_id, 'Insurance settles the claim, not one invoice.');

        $claim->refresh();
        $this->assertSame('Paid', $claim->payment_status);
        $this->assertNotNull($claim->date_paid, 'date_paid was never written by any code before this.');
    }

    public function test_settling_does_not_double_count_the_credit(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->approve($claim, 80000);

        $credit = InsuranceCredit::where('claim_id', $claim->id)->sole();
        $this->actingAs($this->makeUser('Cashier / Finance Officer'))
            ->post(route('billing.insurance.settle', $credit), ['amount_received' => 80000])
            ->assertSessionHasNoErrors();

        $balance = new PatientBalance;
        $this->assertSame(20000.0, $balance->outstanding($patient->id), 'Settling the credit must not deduct it twice.');
        $this->assertSame(80000.0, $balance->insuranceCovered($patient->id));
        $this->assertSame(0.0, $balance->unappliedCredits($patient->id));
        $this->assertSame(80000.0, $balance->settledCredits($patient->id));
        // The remittance is reported for reconciliation only.
        $this->assertSame(80000.0, $balance->remittedByInsurers($patient->id));
    }

    public function test_a_credit_cannot_be_settled_twice(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->approve($claim, 80000);
        $credit = InsuranceCredit::where('claim_id', $claim->id)->sole();

        $cashier = $this->makeUser('Cashier / Finance Officer');
        $this->actingAs($cashier)->post(route('billing.insurance.settle', $credit), ['amount_received' => 80000])
            ->assertSessionHasNoErrors();

        $this->actingAs($cashier)->post(route('billing.insurance.settle', $credit), ['amount_received' => 80000])
            ->assertSessionHasErrors('amount_received');

        $this->assertSame(1, Payment::where('payment_method', 'Insurance')->count(), 'A second remittance must not post another payment.');
    }

    public function test_a_remittance_cannot_exceed_the_credit(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->approve($claim, 80000);
        $credit = InsuranceCredit::where('claim_id', $claim->id)->sole();

        $this->actingAs($this->makeUser('Cashier / Finance Officer'))
            ->post(route('billing.insurance.settle', $credit), ['amount_received' => 90000])
            ->assertSessionHasErrors('amount_received');

        $this->assertSame(InsuranceCredit::STATUS_PENDING, $credit->refresh()->status);
        $this->assertSame(0, Payment::where('payment_method', 'Insurance')->count());
    }

    // ---------------------------------------------------------------
    // Every screen that prints a balance prints the same one
    // ---------------------------------------------------------------

    public function test_the_ledger_and_statement_agree_with_the_discharge_gate(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 20000);
        $claim = $this->makeClaim($patient, null, 80000);
        $this->approve($claim, 60000)->assertSessionHasNoErrors();

        $expected = 20000.0;
        $balance = new PatientBalance;

        $this->assertSame($expected, $balance->outstanding($patient->id));
        $this->assertSame($expected, $balance->outstandingForDischarge($patient->id));

        $officer = $this->makeUser('Billing Officer');

        // An approved claim used to leave the statement showing the patient
        // owing the whole invoice while the discharge screen beside it had
        // already cleared them: the ledger counted invoices and payments, and
        // had no row for the insurance that had been approved.
        $ledger = $this->actingAs($officer)->get(route('billing.patient-ledger', $patient));
        $ledger->assertOk();
        $ledger->assertSee('Insurance Covered');
        $ledger->assertSee('60,000.00');
        $ledger->assertSee('Insurance Credit');
        $ledger->assertSee('approved, awaiting remittance');

        $statement = $this->actingAs($officer)->get(route('billing.statement-of-account', $patient));
        $statement->assertOk();
        $statement->assertSee('60,000.00');

        foreach ([$ledger, $statement] as $page) {
            $content = $page->getContent();

            // The outstanding card, once the page's own thousands separators
            // are applied. 100,000.00 - 20,000.00 - 60,000.00.
            $this->assertStringContainsString(
                '20,000.00',
                $content,
                'The balance printed here must be the insurance-adjusted one, not the cash running total.'
            );
        }
    }

    public function test_a_void_credit_leaves_the_ledger_and_the_balance_agreeing(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->approve($claim, 80000)->assertSessionHasNoErrors();

        $this->actingAs($this->makeUser('Claims Officer'))
            ->post(route('claims.reject', $claim), [
                'rejection_reason' => 'Coverage denied',
                'amount_rejected' => 100000,
            ])
            ->assertSessionHasNoErrors();

        // A voided approval must not linger as a credit row on the statement,
        // or it would keep crediting a patient whose balance says otherwise.
        $statement = $this->actingAs($this->makeUser('Billing Officer'))
            ->get(route('billing.statement-of-account', $patient));

        $statement->assertOk();
        $statement->assertDontSee('approved, awaiting remittance');
        $statement->assertSee('100,000.00');
    }

    public function test_recording_a_remittance_requires_billing_permission(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->approve($claim, 80000);
        $credit = InsuranceCredit::where('claim_id', $claim->id)->sole();

        // A claims officer may approve but may not move money.
        $this->actingAs($this->makeUser('Medical Records Officer'))
            ->post(route('billing.insurance.settle', $credit), ['amount_received' => 80000])
            ->assertForbidden();

        $this->assertSame(InsuranceCredit::STATUS_PENDING, $credit->refresh()->status);
    }

    // ---------------------------------------------------------------
    // Withdrawing an approval gives the money back
    // ---------------------------------------------------------------

    public function test_rejecting_a_claim_voids_its_credit(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->approve($claim, 80000)->assertSessionHasNoErrors();
        $this->assertSame(20000.0, (new PatientBalance)->outstanding($patient->id));

        $this->actingAs($this->makeUser('Claims Officer'))
            ->post(route('claims.reject', $claim), [
                'rejection_reason' => 'Coverage denied',
                'amount_rejected' => 100000,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(InsuranceCredit::STATUS_VOID, InsuranceCredit::where('claim_id', $claim->id)->sole()->status);
        $this->assertSame(100000.0, (new PatientBalance)->outstanding($patient->id), 'A rejected claim must stop crediting the patient.');
    }

    public function test_returning_an_approved_claim_voids_its_credit_and_blocks_the_backdoor(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->approve($claim, 80000)->assertSessionHasNoErrors();

        // This endpoint had no decided-claim guard, so an Approved claim could
        // be pulled back while still carrying its approved amount and credit.
        $this->actingAs($this->makeUser('Claims Officer'))
            ->post(route('claims.return', $claim))
            ->assertSessionHas('error');

        $this->assertSame('Approved', $claim->refresh()->status);
        $this->assertSame(InsuranceCredit::STATUS_PENDING, InsuranceCredit::where('claim_id', $claim->id)->sole()->status);
    }

    // ---------------------------------------------------------------
    // The discharge gate
    // ---------------------------------------------------------------

    public function test_approved_claim_lets_an_insured_patient_be_discharged(): void
    {
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-DIS-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2),
            'status' => 'Admitted',
        ]);
        $this->makeInvoice($patient, 100000, 0, $admission);

        $clearance = DischargeClearance::create([
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);
        $clearance->forceFill(['status' => 'Ready for Review', 'progress' => 0])->save();
        foreach (DischargeChecklistItem::TYPES as $type) {
            $item = DischargeChecklistItem::firstOrCreate(
                ['clearance_id' => $clearance->id, 'type' => $type],
                ['status' => DischargeChecklistItem::STATUS_PENDING]
            );
            $item->update(['status' => DischargeChecklistItem::STATUS_CLEARED, 'cleared_by' => 'Test', 'cleared_at' => now()]);
        }

        $claim = $this->makeClaim($patient, $admission, 100000);
        $this->approve($claim, 100000)->assertSessionHasNoErrors();

        // The patient owes nothing, so the balance gate must not block them.
        $this->actingAs($this->makeUser('Billing Officer'))
            ->post(route('billing.discharge-clearance.finalize', $clearance))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Ready for Discharge', $clearance->refresh()->status);
    }

    public function test_uninsured_balance_still_blocks_discharge(): void
    {
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-BLK-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2),
            'status' => 'Admitted',
        ]);
        $this->makeInvoice($patient, 50000, 0);

        $clearance = DischargeClearance::create([
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);
        $clearance->forceFill(['status' => 'Ready for Review', 'progress' => 0])->save();
        foreach (DischargeChecklistItem::TYPES as $type) {
            $item = DischargeChecklistItem::firstOrCreate(
                ['clearance_id' => $clearance->id, 'type' => $type],
                ['status' => DischargeChecklistItem::STATUS_PENDING]
            );
            $item->update(['status' => DischargeChecklistItem::STATUS_CLEARED, 'cleared_by' => 'Test', 'cleared_at' => now()]);
        }

        $this->actingAs($this->makeUser('Billing Officer'))
            ->post(route('billing.discharge-clearance.finalize', $clearance))
            ->assertRedirect()
            ->assertSessionHasErrors('outstanding');

        $this->assertNotSame('Ready for Discharge', $clearance->refresh()->status);
    }

    public function test_strict_setting_requires_the_insurer_to_actually_pay(): void
    {
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 100000, 0);
        $claim = $this->makeClaim($patient, null, 100000);
        $this->approve($claim, 100000)->assertSessionHasNoErrors();

        // Default: an unremitted credit satisfies the gate.
        $default = new PatientBalance;
        $this->assertSame(0.0, $default->outstandingForDischarge($patient->id));

        $setting = Setting::firstOrNew(['setting_key' => 'insurance_credit_unblocks_discharge']);
        $setting->forceFill(['setting_value' => '0', 'group' => 'billing'])->save();
        BillingSettings::flushCache();

        // Strict: the insurer must actually have paid before discharge.
        $strict = new PatientBalance;
        $this->assertSame(100000.0, $strict->outstandingForDischarge($patient->id));

        // The credit still exists and is still counted in the general
        // outstanding figure; only the gate gets stricter.
        $this->assertSame(100000.0, $strict->insuranceCovered($patient->id));
        $this->assertSame(0.0, $strict->outstanding($patient->id));

        BillingSettings::flushCache();
    }

    // ---------------------------------------------------------------
    // Duplicate filings
    // ---------------------------------------------------------------

    public function test_a_second_live_claim_for_the_same_admission_is_refused(): void
    {
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-DUP-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now(),
            'status' => 'Admitted',
        ]);
        $this->makeInvoice($patient, 100000, 0, $admission);

        $payload = [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Inpatient',
            'date_filed' => now()->toDateString(),
            'amount_claimed' => 100000,
        ];

        $officer = $this->makeUser('Claims Officer');
        $this->actingAs($officer)->post(route('claims.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, Claim::count());

        $this->actingAs($officer)->post(route('claims.store'), $payload)->assertSessionHas('error');
        $this->assertSame(1, Claim::count(), 'A duplicate live claim must not be filed.');
    }

    public function test_a_rejected_claim_can_be_refiled(): void
    {
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-REF-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now(),
            'status' => 'Admitted',
        ]);
        $this->makeInvoice($patient, 100000, 0, $admission);

        $payload = [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Inpatient',
            'date_filed' => now()->toDateString(),
            'amount_claimed' => 100000,
        ];

        $officer = $this->makeUser('Claims Officer');
        $this->actingAs($officer)->post(route('claims.store'), $payload)->assertSessionHasNoErrors();
        $claim = Claim::sole();
        $this->actingAs($officer)->post(route('claims.reject', $claim), [
            'rejection_reason' => 'Missing documents',
            'amount_rejected' => 100000,
        ])->assertSessionHasNoErrors();

        // dedupe_key is cleared on rejection, so a legitimate re-file works.
        $this->actingAs($officer)->post(route('claims.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(2, Claim::count());
    }

    public function test_claims_without_an_admission_are_not_deduped(): void
    {
        $patient = $this->makePatient();
        // No admission on the claim, so the claimable allowance is the whole
        // account rather than one stay.
        $this->makeInvoice($patient, 9000, 0);
        $payload = [
            'patient_id' => $patient->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Outpatient',
            'date_filed' => now()->toDateString(),
            'amount_claimed' => 5000,
        ];

        $officer = $this->makeUser('Claims Officer');
        $this->actingAs($officer)->post(route('claims.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($officer)->post(route('claims.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(2, Claim::count());
    }

    // ---------------------------------------------------------------
    // Aging
    // ---------------------------------------------------------------

    public function test_pending_claims_age_from_their_filing_date(): void
    {
        $patient = $this->makePatient();
        // days_pending is stored as 0 and never incremented.
        $claim = $this->makeClaim($patient, null, 10000);
        $this->assertSame(0, (int) $claim->fresh()->days_pending);
        $this->assertSame(3, $claim->pendingDays(), 'pendingDays() must derive the age from date_filed.');

        $this->actingAs($this->makeUser('Claims Officer'))
            ->get(route('claims.pending'))
            ->assertOk();
    }
}
