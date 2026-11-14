<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\InsurancePackage;
use App\Models\InsuranceProvider;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Models\User;
use App\Services\InsuranceCoverageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel round 2, correction #4: billing has to know *who* is paying and *what*
 * the plan covers.
 *
 * Before this existed a claim carried only a free-text provider string, so
 * "Maxicare", "MAXICARE" and "Maxicare Inc." were three unrelated payers, there
 * was no package to apply a percentage/deductible/annual limit against, and a
 * patient had nowhere to record a primary-care programme tag.
 */
class InsuranceCoverageTest extends TestCase
{
    use RefreshDatabase;

    // ---- Administration ----------------------------------------------------

    public function test_system_administrator_can_manage_providers_and_packages(): void
    {
        $admin = $this->makeUser('System Administrator');

        $this->actingAs($admin)
            ->get(route('admin.insurance.index'))
            ->assertOk()
            ->assertSee('Insurance &amp; HMO', false);

        $this->actingAs($admin)
            ->post(route('admin.insurance.providers.store'), [
                'code' => 'maxicare',
                'name' => 'Maxicare Healthcare Corporation',
                'type' => InsuranceProvider::TYPE_HMO,
                'contact_person' => 'Provider Relations',
                'contact_number' => '02-8888-1000',
                'email' => 'relations@maxicare.test',
                'address' => 'Metro Manila',
                'notes' => 'Panel demo provider.',
            ])
            ->assertSessionHasNoErrors();

        $provider = InsuranceProvider::where('code', 'MAXICARE')->firstOrFail();
        $this->assertTrue($provider->active);
        $this->assertSame('Maxicare Healthcare Corporation', $provider->name);

        $this->actingAs($admin)
            ->post(route('admin.insurance.packages.store'), [
                'insurance_provider_id' => $provider->id,
                'code' => 'max-basic',
                'name' => 'Maxicare Basic Inpatient',
                'coverage_type' => InsurancePackage::COVERAGE_INPATIENT,
                'coverage_percentage' => 80,
                'annual_limit' => 200000,
                'room_limit' => 3500,
                'deductible' => 5000,
                'copay_percentage' => 10,
                'primary_care_required' => '1',
                'notes' => 'Demo plan.',
            ])
            ->assertSessionHasNoErrors();

        $package = InsurancePackage::where('code', 'MAX-BASIC')->firstOrFail();
        $this->assertSame($provider->id, $package->insurance_provider_id);
        $this->assertTrue((bool) $package->primary_care_required);

        // Coverage terms are editable; the code stays the stable identifier.
        $this->actingAs($admin)
            ->put(route('admin.insurance.packages.update', $package), [
                'insurance_provider_id' => $provider->id,
                'code' => 'MAX-BASIC',
                'name' => 'Maxicare Basic Inpatient',
                'coverage_type' => InsurancePackage::COVERAGE_INPATIENT,
                'coverage_percentage' => 85,
                'annual_limit' => 250000,
                'room_limit' => 3500,
                'deductible' => 5000,
                'copay_percentage' => 5,
                'notes' => 'Re-negotiated rate.',
            ])
            ->assertSessionHasNoErrors();

        $package->refresh();
        $this->assertSame(85.0, (float) $package->coverage_percentage);
        $this->assertSame(250000.0, (float) $package->annual_limit);

        $this->actingAs($admin)
            ->post(route('admin.insurance.providers.toggle', $provider))
            ->assertSessionHasNoErrors();

        $this->assertFalse($provider->refresh()->active);
    }

    public function test_users_without_admin_access_cannot_manage_insurance(): void
    {
        $officer = $this->makeUser('Billing Officer');

        $this->actingAs($officer)
            ->get(route('admin.insurance.index'))
            ->assertForbidden();

        $this->assertSame(0, InsuranceProvider::count());
    }

    // ---- Patient tagging ---------------------------------------------------

    public function test_a_patient_records_provider_package_policy_and_programme(): void
    {
        $provider = InsuranceProvider::create([
            'code' => 'INTELLICARE',
            'name' => 'Intellicare',
            'type' => InsuranceProvider::TYPE_HMO,
            'active' => true,
        ]);
        $package = InsurancePackage::create([
            'insurance_provider_id' => $provider->id,
            'code' => 'INTEL-STANDARD',
            'name' => 'Intellicare Standard',
            'coverage_type' => InsurancePackage::COVERAGE_BOTH,
            'coverage_percentage' => 75,
            'active' => true,
        ]);
        $patient = $this->makePatient();
        $staff = $this->makeUser('Medical Records Officer');

        $this->actingAs($staff)
            ->put(route('emr.patients.update', $patient), [
                'first_name' => 'Coverage',
                'last_name' => 'Probe',
                'birth_date' => '1990-01-01',
                'gender' => 'Female',
                'status' => 'Outpatient',
                'insurance_provider_id' => $provider->id,
                'insurance_package_id' => $package->id,
                'policy_no' => 'POL-TEST-0001',
                'primary_care_program' => 'Diabetes',
            ])
            ->assertSessionHasNoErrors();

        $patient->refresh();
        $this->assertSame($provider->id, (int) $patient->insurance_provider_id);
        $this->assertSame($package->id, (int) $patient->insurance_package_id);
        $this->assertSame('POL-TEST-0001', $patient->policy_no);
        $this->assertSame('Diabetes', $patient->primary_care_program);

        // Policy numbers are encrypted at rest like the other national /
        // membership identifiers on the patient record.
        $rawPolicy = DB::table('patients')->where('id', $patient->id)->value('policy_no');
        $this->assertNotNull($rawPolicy);
        $this->assertStringNotContainsString('POL-TEST-0001', (string) $rawPolicy);
    }

    public function test_the_registry_can_filter_by_primary_care_programme(): void
    {
        $tagged = $this->makePatient(['first_name' => 'Programme']);
        $tagged->forceFill(['primary_care_program' => 'Hypertension'])->save();
        $untagged = $this->makePatient(['first_name' => 'Unprogramme']);

        // Assert the filtered collection rather than the rendered HTML: the
        // page also shows recent registrations, which must include patients
        // outside the current filter.
        $this->actingAs($this->makeUser('Medical Records Officer'))
            ->get(route('emr.patient-registry', ['primary_care_program' => 'Hypertension']))
            ->assertOk()
            ->assertViewHas('patients', function ($patients) use ($tagged, $untagged) {
                $ids = $patients->getCollection()->pluck('id');

                return $patients->total() === 1
                    && $ids->contains($tagged->id)
                    && ! $ids->contains($untagged->id);
            });
    }

    // ---- Coverage arithmetic ----------------------------------------------

    public function test_a_package_quote_applies_deductible_percentage_copay_and_annual_limit(): void
    {
        $package = InsurancePackage::create([
            'insurance_provider_id' => $this->makeProvider()->id,
            'code' => 'QUOTE-BASIC',
            'name' => 'Quote Basic',
            'coverage_type' => InsurancePackage::COVERAGE_INPATIENT,
            'coverage_percentage' => 80,
            'annual_limit' => 10000,
            'deductible' => 1000,
            'copay_percentage' => 10,
            'active' => true,
        ]);

        // 10,000 - 1,000 deductible = 9,000 eligible; 80% = 7,200;
        // 10% copay of the insurer share = 720; insurer pays 6,480.
        $quote = $package->quote(10000, 0, 'Inpatient');

        $this->assertTrue($quote['applies']);
        $this->assertSame(1000.0, $quote['deductible']);
        $this->assertSame(720.0, $quote['copay']);
        $this->assertSame(6480.0, $quote['covered']);
        $this->assertSame(3520.0, $quote['patient_share']);
        $this->assertSame('Deductible and coverage applied.', $quote['reason']);

        // A patient who has already used 5,000 this year only has 5,000 left.
        $capped = $package->quote(10000, 5000, 'Inpatient');
        $this->assertSame(5000.0, $capped['covered']);
        $this->assertSame('Annual coverage limit applied.', $capped['reason']);

        // An outpatient claim under an inpatient package is not covered at all.
        $outpatient = $package->quote(10000, 0, 'Outpatient');
        $this->assertFalse($outpatient['applies']);
        $this->assertSame(0.0, $outpatient['covered']);
        $this->assertSame(10000.0, $outpatient['patient_share']);
    }

    public function test_service_annual_usage_counts_approved_claims_for_the_year(): void
    {
        $patient = $this->makePatient();
        $package = InsurancePackage::create([
            'insurance_provider_id' => $this->makeProvider()->id,
            'code' => 'USAGE-BASIC',
            'name' => 'Usage Basic',
            'coverage_type' => InsurancePackage::COVERAGE_BOTH,
            'coverage_percentage' => 100,
            'annual_limit' => 50000,
            'active' => true,
        ]);
        $patient->forceFill(['insurance_package_id' => $package->id])->save();

        Claim::create([
            'claim_no' => 'CLM-TEST-0001',
            'patient_id' => $patient->id,
            'insurance_provider' => 'Test Insurer',
            'insurance_provider_id' => $package->insurance_provider_id,
            'insurance_package_id' => $package->id,
            'claim_type' => 'Inpatient',
            'date_filed' => now()->subMonth()->toDateString(),
            'amount_claimed' => 20000,
            'amount_approved' => 15000,
            'status' => 'Approved',
        ]);
        // Pending money is not yet committed against the annual limit.
        Claim::create([
            'claim_no' => 'CLM-TEST-0002',
            'patient_id' => $patient->id,
            'insurance_provider' => 'Test Insurer',
            'insurance_provider_id' => $package->insurance_provider_id,
            'insurance_package_id' => $package->id,
            'claim_type' => 'Inpatient',
            'date_filed' => now()->subWeek()->toDateString(),
            'amount_claimed' => 10000,
            'amount_approved' => 0,
            'status' => 'Pending',
        ]);

        $service = app(InsuranceCoverageService::class);

        $this->assertSame(15000.0, $service->annualUsed($patient));
        $this->assertSame(35000.0, $service->annualRemaining($patient));

        $quote = $service->quoteForPatient($patient, 60000, 'Inpatient');
        $this->assertSame(35000.0, $quote['covered']);
        $this->assertSame(25000.0, $quote['patient_share']);
        $this->assertSame('Annual coverage limit applied.', $quote['reason']);
    }

    // ---- Claim filing ------------------------------------------------------

    public function test_a_claim_can_be_filed_against_a_structured_provider_and_package(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $provider = $this->makeProvider(['code' => 'CLAIMCO', 'name' => 'Claim Co']);
        $package = $this->makePackage($provider, ['code' => 'CLAIM-BASIC', 'name' => 'Claim Basic']);
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient);
        $this->makeFinalizedInvoice($patient, $admission, 50000);

        $this->actingAs($officer)
            ->post(route('claims.store'), [
                'patient_id' => $patient->id,
                'admission_id' => $admission->id,
                'insurance_provider_id' => $provider->id,
                'insurance_package_id' => $package->id,
                'policy_no' => 'POL-CLAIM-0001',
                'primary_care_program' => 'Hypertension',
                'claim_type' => 'Inpatient',
                'date_filed' => now()->toDateString(),
                'amount_claimed' => 5000,
            ])
            ->assertSessionHasNoErrors();

        $claim = Claim::sole();
        $this->assertSame($provider->id, $claim->insurance_provider_id);
        $this->assertSame($package->id, $claim->insurance_package_id);
        $this->assertSame('Claim Co', $claim->insurance_provider);
        $this->assertSame('Claim Co', $claim->insurance_label);
        $this->assertSame('Claim Basic', $claim->insurancePackage->name);
        $this->assertSame('POL-CLAIM-0001', $claim->policy_no);
        $this->assertSame('Hypertension', $claim->primary_care_program);
    }

    public function test_a_package_from_another_provider_is_refused(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $provider = $this->makeProvider(['code' => 'GOODCO', 'name' => 'Good Co']);
        $wrongPackage = $this->makePackage(
            $this->makeProvider(['code' => 'OTHERCO', 'name' => 'Other Co']),
            ['code' => 'OTHER-BASIC', 'name' => 'Other Basic']
        );
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient);
        $this->makeFinalizedInvoice($patient, $admission, 50000);

        $this->actingAs($officer)
            ->post(route('claims.store'), [
                'patient_id' => $patient->id,
                'admission_id' => $admission->id,
                'insurance_provider_id' => $provider->id,
                'insurance_package_id' => $wrongPackage->id,
                'claim_type' => 'Inpatient',
                'date_filed' => now()->toDateString(),
                'amount_claimed' => 5000,
            ])
            ->assertSessionHasErrors('insurance_package_id');

        $this->assertSame(0, Claim::count());
    }

    public function test_filing_without_a_selection_uses_the_patients_current_coverage(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $provider = $this->makeProvider(['code' => 'DEFAULTCO', 'name' => 'Default Co']);
        $package = $this->makePackage($provider, ['code' => 'DEFAULT-BASIC', 'name' => 'Default Basic']);
        $patient = $this->makePatient();
        $patient->forceFill([
            'insurance_provider_id' => $provider->id,
            'insurance_package_id' => $package->id,
            'policy_no' => 'POL-PATIENT-0001',
            'primary_care_program' => 'Diabetes',
        ])->save();
        $admission = $this->makeAdmission($patient);
        $this->makeFinalizedInvoice($patient, $admission, 50000);

        $this->actingAs($officer)
            ->post(route('claims.store'), [
                'patient_id' => $patient->id,
                'admission_id' => $admission->id,
                'claim_type' => 'Inpatient',
                'date_filed' => now()->toDateString(),
                'amount_claimed' => 5000,
            ])
            ->assertSessionHasNoErrors();

        $claim = Claim::sole();
        $this->assertSame($provider->id, $claim->insurance_provider_id);
        $this->assertSame($package->id, $claim->insurance_package_id);
        $this->assertSame('Default Co', $claim->insurance_provider);
        $this->assertSame('POL-PATIENT-0001', $claim->policy_no);
        $this->assertSame('Diabetes', $claim->primary_care_program);
    }

    public function test_the_claim_form_suggests_what_the_package_would_cover(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $provider = $this->makeProvider(['code' => 'SUGGESTCO', 'name' => 'Suggest Co']);
        $package = $this->makePackage($provider, [
            'code' => 'SUGGEST-BASIC',
            'name' => 'Suggest Basic',
            'coverage_percentage' => 80,
            'deductible' => 5000,
            'copay_percentage' => 10,
            'coverage_type' => InsurancePackage::COVERAGE_INPATIENT,
        ]);
        $patient = $this->makePatient();
        $patient->forceFill([
            'insurance_provider_id' => $provider->id,
            'insurance_package_id' => $package->id,
        ])->save();
        $this->makeFinalizedInvoice($patient, null, 10000);

        $response = $this->actingAs($officer)
            ->getJson(route('claims.claimable', [
                'patient_id' => $patient->id,
                'claim_type' => 'Inpatient',
            ]))
            ->assertOk();

        // 10,000 - 5,000 deductible = 5,000 eligible; 80% = 4,000;
        // 10% copay = 400; the package would cover 3,600.
        $this->assertSame(3600.0, (float) $response->json('coverage.covered'));
        $this->assertSame(3600.0, (float) $response->json('suggested'));
        $this->assertSame(10000.0, (float) $response->json('outstanding'));
    }

    // ---- Helpers -----------------------------------------------------------

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(array $attributes = []): Patient
    {
        return Patient::create(array_merge([
            'patient_no' => 'P-INS-'.uniqid(),
            'first_name' => 'Coverage',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
            'status' => 'Inpatient',
        ], $attributes));
    }

    private function makeProvider(array $attributes = []): InsuranceProvider
    {
        return InsuranceProvider::create(array_merge([
            'code' => 'PROV-'.strtoupper(substr(uniqid(), -6)),
            'name' => 'Probe Insurer '.uniqid(),
            'type' => InsuranceProvider::TYPE_HMO,
            'active' => true,
        ], $attributes));
    }

    private function makePackage(InsuranceProvider $provider, array $attributes = []): InsurancePackage
    {
        return InsurancePackage::create(array_merge([
            'insurance_provider_id' => $provider->id,
            'code' => 'PKG-'.strtoupper(substr(uniqid(), -6)),
            'name' => 'Probe Package '.uniqid(),
            'coverage_type' => InsurancePackage::COVERAGE_BOTH,
            'coverage_percentage' => 100,
            'active' => true,
        ], $attributes));
    }

    private function makeAdmission(Patient $patient): Admission
    {
        return Admission::create([
            'admission_no' => 'ADM-INS-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2),
            'discharge_date' => now(),
            'status' => 'Discharged',
        ]);
    }

    private function makeFinalizedInvoice(Patient $patient, ?Admission $admission, float $total, float $paid = 0.0): Invoice
    {
        $invoice = Invoice::create([
            'invoice_no' => 'INV-INS-'.uniqid(),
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
}
