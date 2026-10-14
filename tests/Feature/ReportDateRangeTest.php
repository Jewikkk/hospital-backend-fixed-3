<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Report;
use App\Models\User;
use App\Services\ReportDateWindow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `reports.date_range` is a free-text label. It was printed on the document while
 * nothing filtered on it, so a report titled "May 01 - May 31" could contain
 * today's rows and the file itself was the only evidence. Nothing could be
 * asserted about that from the outside, so nothing was.
 *
 * These tests pin the replacement: the label is derived from date_from/date_to,
 * and the rows are actually selected by those same dates.
 */
class ReportDateRangeTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Department Head'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-DR-'.strtoupper(uniqid()),
            'first_name' => 'Window',
            'last_name' => 'Subject',
            'birth_date' => '1990-04-04',
            'gender' => 'Male',
        ]);
    }

    private function invoiceFor(Patient $patient, string $invoiceNo, string $date, float $total): Invoice
    {
        return Invoice::create([
            'invoice_no' => $invoiceNo,
            'patient_id' => $patient->id,
            'department' => 'Cardiology',
            'invoice_date' => $date,
            'total_amount' => $total,
            'paid_amount' => 0.0,
            'status' => 'Unpaid',
        ]);
    }

    private function generate(User $user, array $overrides = []): Report
    {
        $this->actingAs($user)->post(route('analytics.reports.generate'), array_merge([
            'report_name' => 'Dated Financial',
            'category' => 'Financial',
            'format' => 'CSV',
            'password' => 'password',
        ], $overrides))->assertRedirect(route('analytics.reports'));

        return Report::orderByDesc('id')->firstOrFail();
    }

    private function download(User $user, Report $report)
    {
        return $this->actingAs($user)->post(route('analytics.reports.download', $report), [
            'password' => 'password',
        ]);
    }

    // ---- The window actually filters ---------------------------------------

    public function test_a_dated_report_excludes_invoices_outside_its_window(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $this->invoiceFor($patient, 'INV-IN-WINDOW', now()->subDays(5)->toDateString(), 1000);
        $this->invoiceFor($patient, 'INV-TOO-OLD', now()->subDays(90)->toDateString(), 5000);
        $this->invoiceFor($patient, 'INV-TOO-NEW', now()->toDateString(), 9000);

        // date_to is inclusive to the end of that day, so the window stops
        // yesterday and today's invoice is genuinely outside it.
        $report = $this->generate($user, [
            'date_from' => now()->subDays(10)->toDateString(),
            'date_to' => now()->subDay()->toDateString(),
        ]);

        $this->assertSame(1, $report->row_count, 'Only the invoice inside the window may be listed.');

        $body = $this->download($user, $report)
            ->streamedContent();

        $this->assertStringContainsString('INV-IN-WINDOW', $body);
        $this->assertStringNotContainsString('INV-TOO-OLD', $body);
        $this->assertStringNotContainsString('INV-TOO-NEW', $body);
    }

    public function test_the_totals_cover_only_the_window_not_the_whole_table(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $this->invoiceFor($patient, 'INV-INSIDE', now()->subDays(3)->toDateString(), 1000);
        $this->invoiceFor($patient, 'INV-OUTSIDE', now()->subDays(200)->toDateString(), 70000);

        $report = $this->generate($user, [
            'date_from' => now()->subDays(10)->toDateString(),
            'date_to' => now()->toDateString(),
        ]);

        $body = $this->download($user, $report)
            ->streamedContent();

        // The footer total must be 1,000.00, not 71,000.00: a total that
        // silently covers all time while the rows show a window is the same
        // class of lie as an unfiltered date_range label.
        $this->assertStringContainsString('1,000.00', $body);
        $this->assertStringNotContainsString('71,000.00', $body);
    }

    // ---- The label is derived, not typed -----------------------------------

    public function test_the_stored_label_matches_the_dates_that_were_applied(): void
    {
        $user = $this->makeUser();

        $report = $this->generate($user, [
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
        ]);

        $this->assertSame('Jan 01, 2026', $report->date_from->format('M d, Y'));
        $this->assertSame('Jan 31, 2026', $report->date_to->format('M d, Y'));
        $this->assertSame('Jan 01, 2026 to Jan 31, 2026', $report->date_range);
        $this->assertSame($report->date_range, $report->resolvedPeriod());
    }

    public function test_a_report_with_no_dates_says_it_covers_everything(): void
    {
        $user = $this->makeUser();
        $report = $this->generate($user);

        $this->assertNull($report->date_from);
        $this->assertNull($report->date_to);
        $this->assertSame('All activity to date', $report->resolvedPeriod());
    }

    // ---- Bad input must not silently empty a report ------------------------

    public function test_an_unreadable_date_is_refused_by_validation(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('analytics.reports.generate'), [
                'report_name' => 'Bad Range',
                'category' => 'Financial',
                'format' => 'PDF',
                'password' => 'password',
                'date_from' => 'not-a-date',
            ])
            ->assertSessionHasErrors('date_from');
    }

    public function test_an_inverted_range_is_refused_by_validation(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('analytics.reports.generate'), [
                'report_name' => 'Backwards Range',
                'category' => 'Financial',
                'format' => 'PDF',
                'password' => 'password',
                'date_from' => '2026-01-31',
                'date_to' => '2026-01-01',
            ])
            ->assertSessionHasErrors('date_to');
    }

    public function test_a_window_that_matches_nothing_says_so_rather_than_looking_settled(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $this->invoiceFor($patient, 'INV-RECENT', now()->toDateString(), 4000);

        $report = $this->generate($user, [
            'format' => 'PDF',
            'date_from' => now()->subYears(3)->toDateString(),
            'date_to' => now()->subYears(2)->toDateString(),
        ]);

        // Zero rows. Silently showing an empty table under a heading like
        // "Outstanding" reads as "nothing is owed", which is the dangerous
        // direction for an empty result.
        $this->assertSame(0, $report->row_count);

        // The PDF still renders rather than erroring on an empty dataset.
        $download = $this->download($user, $report);
        $this->assertStringStartsWith('%PDF-', $download->streamedContent() ?: '');

        // The empty state is asserted on the template rather than the PDF bytes:
        // dompdf compresses its content streams, so the wording is not findable
        // in the raw file even though any reader displays it.
        $html = view('reports.pdf.report', [
            'report' => $report,
            'dataset' => app(\App\Services\ReportRenderer::class)->dataset($report),
            'format' => 'PDF',
            'generatedAt' => now(),
            'hospital' => ['name' => 'Test', 'address' => 'Test', 'phone' => 'Test', 'tin' => 'Test'],
        ])->render();

        $this->assertStringContainsString('No records fell inside this period.', $html);
    }

    // ---- The window object itself ------------------------------------------

    public function test_the_window_reports_what_it_actually_covers(): void
    {
        $bounded = ReportDateWindow::parse('2026-03-01', '2026-03-31');
        $this->assertTrue($bounded->hasAny());
        $this->assertSame('Mar 01, 2026 to Mar 31, 2026', $bounded->label());

        $openEnded = ReportDateWindow::parse('2026-03-01', null);
        $this->assertTrue($openEnded->hasStart());
        $this->assertFalse($openEnded->hasEnd());
        $this->assertSame('Mar 01, 2026 to Today', $openEnded->label());

        $unbounded = ReportDateWindow::parse(null, null);
        $this->assertFalse($unbounded->hasAny());
        $this->assertSame('All activity to date', $unbounded->label());
    }

    public function test_an_inverted_window_degrades_to_unbounded_rather_than_to_nothing(): void
    {
        $window = ReportDateWindow::parse('2026-03-31', '2026-03-01');

        // The dangerous failure would be an empty window that reads as a quiet
        // period. Discarding the input shows everything instead.
        $this->assertFalse($window->hasAny());
        $this->assertStringContainsString('could not be read', $window->statement());
    }
}