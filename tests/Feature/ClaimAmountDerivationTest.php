<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Models\User;
use App\Services\PatientBalance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A claim must ask for what was actually billed.
 *
 * `amount_claimed` was the only figure in the claim workflow nobody derived
 * from anything - a human typed it into a number box. The consequences were not
 * cosmetic: raiseInsuranceCredit() refuses an approval larger than the bill, so
 * an over-stated claim did not fail at filing, it failed later inside approve(),
 * with a message about the credit rather than about the claim. The seeder had to
 * clamp its own claims to work around it.
 *
 * Now the amount is derived from the finalized bill, scoped to the admission, and
 * checked at filing.
 */
class ClaimAmountDerivationTest extends TestCase
{
    use RefreshDatabase;

    private function officer(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Claims Officer', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function patient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-CLM-'.uniqid(),
            'first_name' => 'Claim',
            'last_name' => 'Probe',
            'birth_date' => '1980-01-01',
            'gender' => 'Female',
            'status' => 'Inpatient',
        ]);
    }

    private function admission(Patient $patient): Admission
    {
        return Admission::create([
            'admission_no' => 'ADM-CLM-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2),
            'discharge_date' => now(),
            'status' => 'Discharged',
        ]);
    }

    /**
     * A finalized (receivable) invoice. Drafts are excluded from billing
     * queries on purpose, so a claim cannot be filed against one.
     */
    private function billed(Patient $patient, ?Admission $admission, float $total, float $paid = 0.0): Invoice
    {
        $invoice = Invoice::create([
            'invoice_no' => 'INV-CLM-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission?->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->subDay()->toDateString(),
            'total_amount' => $total,
            'paid_amount' => $paid,
            'status' => $paid >= $total && $total > 0 ? 'Paid' : 'Unpaid',
            'finalized_at' => now(),
        ]);

        $invoice->items()->create([
            'description' => 'Room & Board',
            'amount' => $total,
            'source_type' => InvoiceItem::SOURCE_MANUAL,
        ]);

        return $invoice;
    }

    private function payload(Patient $patient, ?Admission $admission, float $amount): array
    {
        return [
            'patient_id' => $patient->id,
            'admission_id' => $admission?->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => $admission ? 'Inpatient' : 'Outpatient',
            'date_filed' => now()->toDateString(),
            'amount_claimed' => $amount,
        ];
    }

    /**
     * The message behind a flashed validation error.
     *
     * The session holds either a ViewErrorBag (straight after a redirect) or the
     * plain array it degrades into, depending on when it is read, so both shapes
     * are handled rather than guessing.
     */
    private function errorMessage(string $key = 'amount_claimed'): string
    {
        $errors = session('errors');

        if (is_object($errors) && method_exists($errors, 'getBag')) {
            return (string) $errors->getBag('default')->first($key);
        }

        return (string) (is_array($errors) ? ($errors[$key][0] ?? '') : '');
    }

    // ---- Pre-fill ----------------------------------------------------------

    public function test_the_form_is_told_what_the_patient_was_billed(): void
    {
        $officer = $this->officer();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->billed($patient, $admission, 48000);

        $this->actingAs($officer)->getJson(route('claims.claimable', [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]))
            ->assertOk()
            ->assertJson([
                'billed' => 48000.0,
                'outstanding' => 48000.0,
                'suggested' => 48000.0,
                'has_bill' => true,
                'admission_scoped' => true,
            ]);
    }

    public function test_the_suggestion_is_what_is_owed_not_what_was_billed(): void
    {
        // Claiming for money the patient already paid hands the insurer a claim
        // against a settled bill.
        $officer = $this->officer();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->billed($patient, $admission, 48000, 30000);

        $this->actingAs($officer)->getJson(route('claims.claimable', [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]))
            ->assertOk()
            ->assertJson(['billed' => 48000.0, 'outstanding' => 18000.0, 'suggested' => 18000.0]);
    }

    public function test_a_patient_with_no_bill_is_told_so_rather_than_shown_zero(): void
    {
        $officer = $this->officer();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->actingAs($officer)->getJson(route('claims.claimable', [
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]))
            ->assertOk()
            ->assertJson(['has_bill' => false, 'suggested' => 0.0]);
    }

    public function test_the_claimable_lookup_is_admission_scoped(): void
    {
        // Two stays, two bills. The allowance must not let one stay's claim
        // absorb the other's.
        $officer = $this->officer();
        $patient = $this->patient();
        $first = $this->admission($patient);
        $second = $this->admission($patient);
        $this->billed($patient, $first, 30000);
        $this->billed($patient, $second, 70000);

        $this->actingAs($officer)->getJson(route('claims.claimable', [
            'patient_id' => $patient->id,
            'admission_id' => $first->id,
        ]))->assertOk()->assertJson(['billed' => 30000.0]);

        $this->actingAs($officer)->getJson(route('claims.claimable', [
            'patient_id' => $patient->id,
            'admission_id' => $second->id,
        ]))->assertOk()->assertJson(['billed' => 70000.0]);
    }

    public function test_an_admission_from_another_patient_is_refused_by_the_lookup(): void
    {
        $officer = $this->officer();
        $patient = $this->patient();
        $other = $this->patient();
        $otherAdmission = $this->admission($other);

        $this->actingAs($officer)->getJson(route('claims.claimable', [
            'patient_id' => $patient->id,
            'admission_id' => $otherAdmission->id,
        ]))->assertStatus(422);
    }

    // ---- Refusal at filing -------------------------------------------------

    public function test_a_claim_for_more_than_is_owed_is_refused_at_filing(): void
    {
        $officer = $this->officer();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->billed($patient, $admission, 48000);

        $this->actingAs($officer)
            ->post(route('claims.store'), $this->payload($patient, $admission, 90000))
            ->assertSessionHasErrors('amount_claimed');

        $this->assertSame(0, Claim::count(), 'An unpayable claim must not be filed.');
    }

    public function test_the_refusal_names_the_real_figures(): void
    {
        $officer = $this->officer();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->billed($patient, $admission, 48000, 8000);

        $this->actingAs($officer)
            ->post(route('claims.store'), $this->payload($patient, $admission, 90000))
            ->assertSessionHasErrors('amount_claimed');

        // Read the bag off the response's own session: by the time a second
        // request runs, the flashed ViewErrorBag has aged into a plain array.
        $errors = $this->app['session.store']->get('errors');
        $message = is_object($errors) && method_exists($errors, 'getBag')
            ? (string) $errors->getBag('default')->first('amount_claimed')
            : (string) (is_array($errors) ? ($errors['amount_claimed'][0] ?? '') : '');

        $this->assertStringContainsString('48,000.00', $message, 'The officer needs the real billed figure.');
        $this->assertStringContainsString('40,000.00', $message, 'And what is actually still owed.');
    }

    public function test_a_claim_with_no_bill_at_all_is_refused(): void
    {
        $officer = $this->officer();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        $this->actingAs($officer)
            ->post(route('claims.store'), $this->payload($patient, $admission, 50000))
            ->assertSessionHasErrors('amount_claimed');

        $this->assertStringContainsString(
            'no finalized bill',
            $this->errorMessage()
        );
    }

    public function test_a_claim_cannot_be_filed_against_an_unfinalized_draft(): void
    {
        // Invoice's draft-excluding scope is what makes this true: the draft
        // exists, the claim form must still say there is nothing to claim.
        $officer = $this->officer();
        $patient = $this->patient();
        $admission = $this->admission($patient);

        Invoice::create([
            'invoice_no' => 'INV-DR-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 50000,
            'status' => Invoice::STATUS_DRAFT,
            'open_draft_key' => Invoice::draftKey($patient->id, $admission->id),
        ]);

        $this->actingAs($officer)
            ->post(route('claims.store'), $this->payload($patient, $admission, 50000))
            ->assertSessionHasErrors('amount_claimed');

        $this->assertSame(0, Claim::count());
    }

    public function test_a_claim_within_the_outstanding_amount_is_accepted(): void
    {
        $officer = $this->officer();
        $patient = $this->patient();
        $admission = $this->admission($patient);
        $this->billed($patient, $admission, 48000, 8000);

        $this->actingAs($officer)
            ->post(route('claims.store'), $this->payload($patient, $admission, 40000))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Claim::count());
        $this->assertSame(40000.0, (float) Claim::first()->amount_claimed);
    }

    // ---- Credit scoping ----------------------------------------------------

    public function test_the_credit_allowance_is_admission_scoped(): void
    {
        // Two stays. An approval on the first must not be capped against the
        // second stay's bill, and must not consume its allowance. Both are
        // covered in full, so nothing is left owing at the end.
        $officer = $this->officer();
        $patient = $this->patient();
        $first = $this->admission($patient);
        $second = $this->admission($patient);
        $this->billed($patient, $first, 50000);
        $this->billed($patient, $second, 90000);

        $firstClaim = Claim::create([
            'claim_no' => 'CLM-A-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $first->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Inpatient',
            'date_filed' => now()->subDay()->toDateString(),
            'amount_claimed' => 50000,
            'status' => 'For Review',
            'next_action' => 'Approve',
        ]);

        $this->actingAs($officer)
            ->post(route('claims.approve', $firstClaim), ['amount_approved' => 50000])
            ->assertSessionHasNoErrors();

        // Under the old patient-wide cap this would have been refused: 50,000
        // was already credited against the account, so only 90,000 - 50,000 =
        // 40,000 of headroom was left even though this stay had 90,000 billed.
        $secondClaim = Claim::create([
            'claim_no' => 'CLM-B-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $second->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Inpatient',
            'date_filed' => now()->subDay()->toDateString(),
            'amount_claimed' => 90000,
            'status' => 'For Review',
            'next_action' => 'Approve',
        ]);

        $this->actingAs($this->officer())
            ->post(route('claims.approve', $secondClaim), ['amount_approved' => 90000])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, InsuranceCredit::count());
        $this->assertSame(
            50000.0,
            (float) InsuranceCredit::where('claim_id', $firstClaim->id)->sole()->amount
        );
        $this->assertSame(
            90000.0,
            (float) InsuranceCredit::where('claim_id', $secondClaim->id)->sole()->amount
        );

        $this->assertSame(0.0, (new PatientBalance)->outstanding($patient->id));
    }

    public function test_a_claim_cannot_exceed_its_own_stay_even_with_money_elsewhere(): void
    {
        $officer = $this->officer();
        $patient = $this->patient();
        $small = $this->admission($patient);
        $large = $this->admission($patient);
        $this->billed($patient, $small, 20000);
        $this->billed($patient, $large, 800000);

        $claim = Claim::create([
            'claim_no' => 'CLM-C-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $small->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Inpatient',
            'date_filed' => now()->subDay()->toDateString(),
            'amount_claimed' => 20000,
            'status' => 'For Review',
            'next_action' => 'Approve',
        ]);

        // 500,000 against a 20,000 stay: refused, even though the account has
        // 820,000 of bills behind it.
        $this->actingAs($officer)
            ->post(route('claims.approve', $claim), ['amount_approved' => 500000])
            ->assertSessionHas('error');

        $this->assertSame(0, InsuranceCredit::count());
    }
}
