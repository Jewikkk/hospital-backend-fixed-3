<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\Prescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Detail + list pages must render (no lazy-load violations with real
 * multi-row data) and share the themed detail-card stylesheet.
 */
class DetailPagesTest extends TestCase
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
            'patient_no' => 'P-DET-' . uniqid(),
            'first_name' => 'Detail',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
    }

    public function test_prescriptions_page_renders_with_items(): void
    {
        $officer = $this->makeUser('Medical Records Officer');
        $patient = $this->makePatient();

        // Multiple rows: Eloquent only arms lazy-load prevention when
        // hydrating more than one model, matching the real paginator.
        foreach ([0, 1] as $i) {
            $rx = Prescription::create([
                'rx_no' => 'RX-DET-' . $i . '-' . uniqid(),
                'patient_id' => $patient->id,
                'prescribed_by' => 'Dr. Probe',
                'date_prescribed' => now()->toDateString(),
                'status' => 'Pending',
            ]);
            $rx->items()->create(['medication' => 'Med ' . $i, 'dosage' => '1 tab']);
        }

        // Regression: table touched prescription->items without eager load
        // (LazyLoadingViolationException on [items]).
        $this->actingAs($officer)->get(route('emr.prescriptions'))->assertOk();
    }

    public function test_insurance_claim_detail_renders(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();
        $claim = Claim::create([
            'claim_no' => 'CLM-DET-' . uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
        ]);

        $this->actingAs($officer)->get(route('claims.show', $claim))->assertOk();
    }

    public function test_invoice_detail_renders(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = Invoice::create([
            'invoice_no' => 'INV-DET-' . uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 100.00,
            'status' => 'Unpaid',
        ]);

        $this->actingAs($officer)->get(route('billing.invoices.show', $invoice))->assertOk();
    }

    public function test_lab_request_detail_renders(): void
    {
        $officer = $this->makeUser('Medical Records Officer');
        $patient = $this->makePatient();
        $request = LaboratoryRequest::create([
            'request_no' => 'LR-DET-' . uniqid(),
            'patient_id' => $patient->id,
            'test_type' => 'Blood Chemistry',
            'status' => 'Pending',
            'date_requested' => now(),
        ]);

        $this->actingAs($officer)->get(route('emr.laboratory-results.show', $request))->assertOk();
    }

    public function test_detail_cards_use_theme_tokens(): void
    {
        $css = (string) file_get_contents(base_path('public/assets/css/pages/claim-detail.css'));
        // Phantom tokens (--card-bg/--bg-secondary were never defined, so
        // every detail card fell back to hardcoded white in dark mode).
        $this->assertStringNotContainsString('--card-bg', $css);
        $this->assertStringNotContainsString('--bg-secondary', $css);
        $this->assertStringContainsString('var(--bg-card)', $css);
        $this->assertStringContainsString('var(--bg-soft)', $css);

        $vars = (string) file_get_contents(base_path('public/assets/css/variables.css'));
        $this->assertStringContainsString('--border-muted: #334155', $vars);
    }
}
