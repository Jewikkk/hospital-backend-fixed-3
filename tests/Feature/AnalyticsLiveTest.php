<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\Financial;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1 analytics correctness: saved/created data must move the KPIs,
 * and previously-inflated or mislabeled numbers must read true values.
 */
class AnalyticsLiveTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role)
    {
        $user = \App\Models\User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(string $suffix = ''): Patient
    {
        return Patient::create([
            'patient_no' => 'P-AN-' . $suffix . uniqid(),
            'first_name' => 'Analytics',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
    }

    public function test_financial_kpis_show_true_amounts(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        Financial::create(['item_type' => 'Revenue', 'amount' => 5000, 'recorded_at' => now()->toDateString()]);

        $response = $this->actingAs($analyst)->get(route('analytics.financial'));
        $response->assertOk();
        // 5000 must read 5,000.00 — never the old ×1,000,000 inflation.
        $response->assertSee('5,000.00', false);
        $response->assertDontSee('5,000,000');
    }

    public function test_financial_page_no_longer_reports_expenses_or_net_income(): void
    {
        // Expenses were never recorded anywhere, so the page showed a hard zero
        // beside a "vs previous period" trend, and Net Income (revenue minus
        // expenses) silently equalled Revenue. Both widgets were removed rather
        // than backed by an expense ledger (see #58).
        $analyst = $this->makeUser('Data Analyst');

        $response = $this->actingAs($analyst)->get(route('analytics.financial'));
        $response->assertOk();
        $response->assertDontSee('Total Expenses');
        $response->assertDontSee('Net Income');
        $response->assertDontSee('Expense Breakdown');
        $response->assertDontSee('Cash Outflows');
        $response->assertDontSee('Net Cash Flow');
        $response->assertDontSee('Budget vs Actual');
        $response->assertDontSee('Financial Ratio Analysis');
    }

    public function test_bed_occupancy_is_a_percent_of_capacity(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        Setting::updateOrCreate(['setting_key' => 'hospital_bed_capacity'], ['setting_value' => '10', 'group' => 'hospital']);
        $patient = $this->makePatient();
        foreach ([0, 1] as $i) {
            Admission::create([
                'admission_no' => 'ADM-AN-' . $i . '-' . uniqid(),
                'patient_id' => $patient->id,
                'admission_date' => now(),
                'admission_type' => 'Emergency',
            ]);
        }

        // 2 inpatients / 10 beds = 20%, not a bare count of 2.
        $this->actingAs($analyst)->get(route('analytics.operational'))->assertOk()->assertSee('>20%<', false);
        $this->actingAs($analyst)->get(route('analytics.executive'))->assertOk()->assertSee('>20%<', false);
    }

    public function test_insurance_approval_rate_is_live(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $patient = $this->makePatient();
        Claim::create(['claim_no' => 'CLM-AN-A-' . uniqid(), 'patient_id' => $patient->id, 'date_filed' => now()->toDateString(), 'status' => 'Approved']);
        Claim::create(['claim_no' => 'CLM-AN-R-' . uniqid(), 'patient_id' => $patient->id, 'date_filed' => now()->toDateString(), 'status' => 'Rejected']);

        $this->actingAs($analyst)->get(route('analytics.executive'))->assertOk()->assertSee('>50%<', false);
        $this->assertStringNotContainsString('92.3%', $this->actingAs($analyst)->get(route('analytics.executive'))->getContent());
    }

    public function test_readmission_donut_matches_legend_and_rate_is_live(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $patient = $this->makePatient();
        // Anchored inside the current month: the analytics pages default to the
        // this_month window, and now()->subDays(1)/subDays(2) fall into the
        // previous month on the 1st or 2nd of a month, which silently dropped
        // the patient out of the readmission cohort.
        foreach ([0, 1, 2] as $i) {
            Admission::create([
                'admission_no' => 'ADM-AN-' . $i . '-' . uniqid(),
                'patient_id' => $patient->id,
                'admission_date' => now()->startOfMonth()->addDays($i),
                'admission_type' => 'Emergency',
            ]);
        }

        $response = $this->actingAs($analyst)->get(route('analytics.readmission'));
        $response->assertOk();
        // One high-risk patient: donut data and KPI rate follow the legend.
        $response->assertSee('[1,0,0]', false);
        $response->assertSee('>100%<', false);
        $response->assertDontSee('8.62%');
        $response->assertDontSee('[12.4, 34.9, 52.7]');
    }

    public function test_all_analytics_pages_render_with_live_data(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $patient = $this->makePatient();
        // Month-anchored for the same reason as the readmission test above.
        foreach ([0, 1] as $i) {
            Admission::create([
                'admission_no' => 'ADM-AN-' . $i . '-' . uniqid(),
                'patient_id' => $patient->id,
                'admission_date' => now()->startOfMonth()->addDays($i),
                'admission_type' => 'Emergency',
                'department' => 'Internal Medicine',
                'diagnosis' => 'Pneumonia',
            ]);
        }
        Financial::create(['item_type' => 'Revenue', 'category' => 'Inpatient', 'amount' => 1000, 'recorded_at' => now()->toDateString()]);
        Claim::create(['claim_no' => 'CLM-AN-' . uniqid(), 'patient_id' => $patient->id, 'date_filed' => now()->toDateString(), 'status' => 'Pending', 'insurance_provider' => 'PhilHealth']);

        foreach (['analytics.executive', 'analytics.patient', 'analytics.financial', 'analytics.operational', 'analytics.readmission'] as $route) {
            $this->actingAs($analyst)->get(route($route))->assertOk();
        }

        // Live values surface: diagnosis, department, provider, age bucket.
        $this->actingAs($analyst)->get(route('analytics.patient'))->assertSee('Pneumonia', false);
        $this->actingAs($analyst)->get(route('analytics.executive'))->assertSee('Pneumonia', false);
        $this->actingAs($analyst)->get(route('analytics.financial'))->assertSee('PhilHealth', false);
    }

    public function test_report_size_is_measured_not_random(): void
    {
        $analyst = $this->makeUser('Data Analyst');

        $create = $this->actingAs($analyst)->postJson(route('analytics.reports.generate'), [
            'report_name' => 'Probe Report',
            'category' => 'Patient',
            'format' => 'CSV',
            'password' => 'password',
        ]);
        $create->assertOk();
        $reportId = $create->json('report.id');
        $this->assertNotNull($reportId);

        $download = $this->actingAs($analyst)->post(route('analytics.reports.download', $reportId), [
            'password' => 'password',
        ]);
        $download->assertOk();

        $report = \App\Models\Report::find($reportId);

        // The size is now recorded when the artifact is written, so it is
        // compared against the file rather than against a response body that
        // arrives in chunks.
        $this->assertNotNull($report->file_path);
        $bytes = \Illuminate\Support\Facades\Storage::disk('local')->size($report->file_path);

        $this->assertSame($bytes, $report->size_bytes);
        $this->assertGreaterThan(0, $bytes);

        // And the displayed string is derived from that measurement.
        $this->assertMatchesRegularExpression('/^\d+(\.\d+)? (KB|MB)$/', $report->size);
        $expectedKb = $bytes >= 1048576
            ? round($bytes / 1048576, 1).' MB'
            : round(max(1, $bytes) / 1024, 1).' KB';
        $this->assertSame($expectedKb, $report->size);
    }
}
