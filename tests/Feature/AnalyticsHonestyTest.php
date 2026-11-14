<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use App\Services\ClaimInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The analytics cards and filter bars have to mean something.
 *
 * Every figure on the pending, approved and rejected claim pages was
 * hardcoded markup: fixed counts, fixed peso totals, fixed percentages, a
 * fixed "12.6 days" average, and a per-document checklist that claimed the
 * same documents were Submitted on one page and Missing on another for every
 * claim on that page. The billing report's filter bar had no name attributes,
 * sat outside a form, and the controller read no request parameters, so
 * choosing a department changed nothing.
 *
 * These assert the pages report the rows that exist, and say so plainly when
 * there are none.
 */
class AnalyticsHonestyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Claims Officer'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(string $suffix = 'A'): Patient
    {
        return Patient::create([
            'patient_no' => 'P-AN-'.uniqid(),
            'first_name' => 'Analytics',
            'last_name' => 'Patient'.$suffix,
            'birth_date' => '1985-05-05',
            'gender' => 'Female',
            'status' => 'Inpatient',
        ]);
    }

    private function makeClaim(array $overrides = []): Claim
    {
        $patient = $overrides['patient'] ?? $this->makePatient();

        return Claim::create(array_merge([
            'claim_no' => 'CLM-AN-'.uniqid(),
            'patient_id' => $patient->id,
            'insurance_provider' => 'PhilHealth',
            'claim_type' => 'Inpatient',
            'date_filed' => now()->subDays(3)->toDateString(),
            'amount_claimed' => 10000,
            'status' => 'Pending',
            'next_action' => 'For Review',
        ], $overrides));
    }

    // ---- Claim insights --------------------------------------------------

    public function test_aging_buckets_only_count_pending_claims(): void
    {
        $this->makeClaim(['date_filed' => now()->subDays(2)->toDateString()]);
        $this->makeClaim(['date_filed' => now()->subDays(90)->toDateString()]);
        $this->makeClaim(['date_filed' => now()->subDays(90)->toDateString(), 'status' => 'Approved', 'amount_approved' => 10000]);

        $buckets = collect(ClaimInsights::agingBuckets())->keyBy('label');

        $this->assertSame(1, $buckets['0 - 7 Days']['count']);
        $this->assertSame(1, $buckets['Over 60 Days']['count'], 'The 90-day-old pending claim must age into the top bucket.');
        $this->assertSame(2, collect($buckets)->sum('count'), 'An approved claim is not pending, so it must not be aged.');
        $this->assertSame(50.0, $buckets['Over 60 Days']['pct']);
    }

    public function test_aging_buckets_survive_an_empty_table(): void
    {
        $buckets = ClaimInsights::agingBuckets();

        $this->assertCount(5, $buckets);
        foreach ($buckets as $bucket) {
            $this->assertSame(0, $bucket['count']);
            $this->assertSame(0.0, $bucket['pct']);
        }
        $this->assertNull(ClaimInsights::averageDaysPending());
    }

    public function test_group_totals_sum_to_the_whole_ledger(): void
    {
        $this->makeClaim(['insurance_provider' => 'PhilHealth', 'amount_claimed' => 10000]);
        $this->makeClaim(['insurance_provider' => 'Maxicare', 'amount_claimed' => 10000]);
        $this->makeClaim(['insurance_provider' => 'Maxicare', 'amount_claimed' => 10000]);

        $rows = collect(ClaimInsights::groupTotals('insurance_provider', ['Pending']));

        $this->assertEqualsWithDelta(30000.0, $rows->sum('total'), 0.01);
        $this->assertSame('Maxicare', $rows->first()['label'], 'Largest total leads.');
        $this->assertEqualsWithDelta(100.0, $rows->sum('pct'), 0.2);
    }

    public function test_group_totals_fold_the_tail_into_others(): void
    {
        foreach (['A' => 1000, 'B' => 900, 'C' => 800, 'D' => 700, 'E' => 600, 'F' => 500, 'G' => 400] as $provider => $amount) {
            $this->makeClaim(['insurance_provider' => $provider, 'amount_claimed' => $amount]);
        }

        $rows = collect(ClaimInsights::groupTotals('insurance_provider', ['Pending']));

        $this->assertCount(6, $rows, 'Five leaders plus one remainder.');
        $this->assertStringStartsWith('Others', $rows->last()['label']);
        $this->assertEqualsWithDelta(900.0, $rows->last()['total'], 0.01, 'F (500) + G (400) is the remainder.');
    }

    public function test_group_totals_exclude_other_statuses(): void
    {
        $this->makeClaim(['insurance_provider' => 'PhilHealth', 'amount_claimed' => 10000]);
        $this->makeClaim(['insurance_provider' => 'Maxicare', 'amount_claimed' => 99000, 'status' => 'Rejected', 'amount_rejected' => 99000]);

        $rows = collect(ClaimInsights::groupTotals('insurance_provider', ['Pending']));

        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(10000.0, $rows->sum('total'), 0.01);
    }

    public function test_group_counts_ignore_blank_values(): void
    {
        $this->makeClaim(['rejection_reason' => 'Coding Error', 'status' => 'Rejected', 'amount_rejected' => 1000]);
        $this->makeClaim(['rejection_reason' => '', 'status' => 'Rejected', 'amount_rejected' => 1000]);

        $rows = collect(ClaimInsights::groupCounts('rejection_reason', ['Rejected']));

        $this->assertSame(2, $rows->sum('count'));
        $this->assertContains('Unspecified', $rows->pluck('label')->all());
    }

    public function test_document_health_counts_claims_not_documents(): void
    {
        $claimA = $this->makeClaim();
        $claimB = $this->makeClaim();

        ClaimDocument::create(['claim_id' => $claimA->id, 'document_name' => 'SOA', 'date_uploaded' => now()->toDateString(), 'status' => 'Verified']);
        // Two unverified documents on one claim is still one blocked claim.
        ClaimDocument::create(['claim_id' => $claimA->id, 'document_name' => 'MDR', 'date_uploaded' => now()->toDateString(), 'status' => 'Pending']);
        ClaimDocument::create(['claim_id' => $claimA->id, 'document_name' => 'Abstract', 'date_uploaded' => now()->toDateString(), 'status' => 'Pending']);
        ClaimDocument::create(['claim_id' => $claimB->id, 'document_name' => 'SOA', 'date_uploaded' => now()->toDateString(), 'status' => 'Verified']);

        $health = ClaimInsights::documentHealth(['Pending']);

        $this->assertSame(2, $health['total']);
        $this->assertSame(1, $health['with_unverified']);
        $this->assertSame(2, $health['verified_documents']);
    }

    // ---- Rendered pages --------------------------------------------------

    public function test_pending_page_reports_real_aging_instead_of_a_fixed_average(): void
    {
        $user = $this->makeUser();
        $this->makeClaim(['date_filed' => now()->subDays(2)->toDateString()]);

        $html = $this->actingAs($user)->get(route('claims.pending'))->assertOk()->getContent();

        $this->assertStringNotContainsString('12.6 days', $html, 'The invented average must be gone.');
        $this->assertStringContainsString('2.0 days', $html);
    }

    public function test_pending_page_says_so_when_there_is_nothing_pending(): void
    {
        $user = $this->makeUser();

        $html = $this->actingAs($user)->get(route('claims.pending'))->assertOk()->getContent();

        $this->assertStringNotContainsString('342,330', $html, 'The invented peso total must be gone.');
        // The card renders its own empty state rather than five zero-width
        // bars, so assert on the bucket labels being absent from the output.
        $this->assertStringNotContainsString('Over 60 Days', $html);
    }

    public function test_approved_page_shows_the_real_approved_total(): void
    {
        $user = $this->makeUser();
        $this->makeClaim(['status' => 'Approved', 'amount_approved' => 4321, 'payment_status' => 'Paid', 'date_approved' => now()->toDateString()]);

        $html = $this->actingAs($user)->get(route('claims.approved'))->assertOk()->getContent();

        $this->assertStringNotContainsString('6.95M', $html, 'The invented grand total must be gone.');
        $this->assertStringContainsString('4,321', $html);
    }

    public function test_rejected_page_reports_real_reasons(): void
    {
        $user = $this->makeUser();
        $this->makeClaim(['status' => 'Rejected', 'amount_rejected' => 2000, 'rejection_reason' => 'Expired Policy']);

        $html = $this->actingAs($user)->get(route('claims.rejected'))->assertOk()->getContent();

        $this->assertStringContainsString('Expired Policy', $html);
        $this->assertStringNotContainsString('40.0%', $html, 'The invented reason split must be gone.');
    }

    public function test_claim_pages_no_longer_assert_a_fake_document_checklist(): void
    {
        $user = $this->makeUser();
        $this->makeClaim();

        foreach (['claims.pending', 'claims.approved', 'claims.rejected'] as $page) {
            $html = $this->actingAs($user)->get(route($page))->assertOk()->getContent();

            $this->assertStringNotContainsString('PhilHealth MDR', $html);
            $this->assertStringNotContainsString('>Submitted<', $html, "{$page} still claims documents were submitted.");
        }
    }

    // ---- Billing report filters ------------------------------------------

    private function makeInvoice(array $overrides = []): Invoice
    {
        $patient = $overrides['patient'] ?? $this->makePatient();
        unset($overrides['patient']);

        return Invoice::create(array_merge([
            'invoice_no' => 'INV-AN-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 5000,
            'paid_amount' => 0,
            'status' => 'Unpaid',
        ], $overrides));
    }

    public function test_the_report_filter_bar_is_a_real_form(): void
    {
        $user = $this->makeUser('Billing Officer');

        $html = $this->actingAs($user)->get(route('billing.billing-reports'))->assertOk()->getContent();

        $this->assertStringContainsString('name="department"', $html);
        $this->assertStringContainsString('name="payment_method"', $html);
        $this->assertStringNotContainsString('07/01/2026', $html, 'The hardcoded date range must be gone.');
        $this->assertStringNotContainsString('>GCash<', $html, 'A method that is no longer accepted must not be offered.');
    }

    public function test_the_report_filter_actually_filters(): void
    {
        $user = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->makeInvoice(['patient' => $patient, 'department' => 'Internal Medicine', 'total_amount' => 5000]);
        $this->makeInvoice(['patient' => $patient, 'department' => 'Surgery', 'total_amount' => 7000]);

        $html = $this->actingAs($user)->get(route('billing.billing-reports', ['department' => 'Surgery']))->assertOk()->getContent();

        $this->assertStringContainsString('Surgery,', $html, 'The scope note should name the filter in force.');
        $this->assertStringNotContainsString('Internal Medicine,', $html);
    }

    public function test_the_report_filter_options_come_from_real_rows(): void
    {
        $user = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->makeInvoice(['patient' => $patient, 'department' => 'Neurology']);

        $html = $this->actingAs($user)->get(route('billing.billing-reports'))->assertOk()->getContent();

        $this->assertStringContainsString('Neurology', $html);
        $this->assertStringNotContainsString('>OB-GYN<', $html, 'A department with no invoices must not be offered.');
    }

    public function test_the_discharge_bottleneck_bars_match_their_counts(): void
    {
        $user = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();

        DischargeClearance::create([
            'patient_id' => $patient->id,
            'room' => 'Room 1',
        ])->forceFill(['status' => 'Waiting Billing'])->save();

        $html = $this->actingAs($user)->get(route('billing.discharge-clearance'))->assertOk()->getContent();

        // Bars were fixed at 100/69/31% regardless of the counts, so a single
        // billing clearance rendered three bars at three different widths.
        $this->assertStringNotContainsString('width:69%', $html);
        $this->assertStringNotContainsString('width:31%', $html);
        $this->assertStringContainsString('width:100%', $html, 'The one real bottleneck should be full width.');
    }

    public function test_the_discharge_kpi_cards_stop_claiming_a_trend(): void
    {
        $user = $this->makeUser('Billing Officer');

        $html = $this->actingAs($user)->get(route('billing.discharge-clearance'))->assertOk()->getContent();

        $this->assertStringNotContainsString('0.4 hrs', $html);
        $this->assertStringContainsString('no day-over-day comparison', $html);
    }

    public function test_the_report_dropdowns_offer_only_real_rows(): void
    {
        // The reports/payments/receipts "period" selects had no name and no
        // handler: choosing Last Month left the page showing This Month.
        $user = $this->makeUser('Billing Officer');

        foreach (['billing.billing-reports', 'billing.payments', 'billing.receipts'] as $page) {
            $html = $this->actingAs($user)->get(route($page))->assertOk()->getContent();

            $this->assertStringNotContainsString('period-select', $html, "{$page} still offers an inert period picker.");
        }
    }

    public function test_the_collection_trend_line_reflects_the_data(): void
    {
        $user = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice(['patient' => $patient, 'total_amount' => 3000, 'paid_amount' => 3000, 'status' => 'Paid']);
        Payment::create([
            'receipt_no' => 'RCPT-AN-'.uniqid(),
            'invoice_id' => $invoice->id,
            'patient_id' => $patient->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'payer' => 'Patient',
            'amount_paid' => 3000,
            'status' => 'Completed',
        ]);

        $html = $this->actingAs($user)->get(route('billing.billing-reports'))->assertOk()->getContent();

        $this->assertStringNotContainsString('increased by 2.9%', $html, 'The invented trend line must be gone.');
    }
}
