<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Patient;
use App\Models\Report;
use App\Models\ScheduledReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ScheduledReport held a name, a frequency and a next_run, and nothing ever read
 * next_run. The schedules page listed Active jobs and the reports page never
 * gained a row, so a "Monthly Financial Summary" sat there forever producing
 * nothing - indistinguishable, in the UI, from a schedule that was working.
 *
 * These tests pin the command that makes next_run mean something.
 */
class ReportScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-SCH-'.strtoupper(uniqid()),
            'first_name' => 'Schedule',
            'last_name' => 'Subject',
            'birth_date' => '1990-04-04',
            'gender' => 'Male',
        ]);
    }

    private function makeSchedule(array $overrides = []): ScheduledReport
    {
        return ScheduledReport::create(array_merge([
            'report_name' => 'Nightly Revenue',
            'category' => 'Financial',
            'format' => 'PDF',
            'frequency' => 'Daily',
            'next_run' => today()->subDay(),
            'status' => ScheduledReport::STATUS_ACTIVE,
        ], $overrides));
    }

    // ---- Due detection -----------------------------------------------------

    public function test_a_schedule_past_its_next_run_is_due(): void
    {
        $this->assertTrue($this->makeSchedule()->isDue());
    }

    public function test_a_schedule_due_today_is_due_for_the_whole_day(): void
    {
        // isDue() compares whole days, so a schedule does not have to be caught
        // in the exact minute after midnight to count.
        $this->assertTrue($this->makeSchedule(['next_run' => today()])->isDue());
    }

    public function test_a_schedule_due_tomorrow_is_not_due(): void
    {
        $this->assertFalse($this->makeSchedule(['next_run' => today()->addDay()])->isDue());
    }

    public function test_a_paused_schedule_is_never_due(): void
    {
        $this->assertFalse(
            $this->makeSchedule(['status' => ScheduledReport::STATUS_PAUSED])->isDue()
        );
    }

    public function test_a_schedule_with_no_next_run_is_not_due(): void
    {
        $this->assertFalse($this->makeSchedule(['next_run' => null])->isDue());
    }

    // ---- Running it --------------------------------------------------------

    public function test_the_command_produces_a_real_report_for_a_due_schedule(): void
    {
        Storage::fake('local');

        $patient = $this->makePatient();
        foreach (range(1, 3) as $day) {
            Admission::create([
                'admission_no' => 'ADM-SCH-'.strtoupper(uniqid()),
                'patient_id' => $patient->id,
                'department' => 'Cardiology',
                'admission_type' => 'Emergency',
                'admission_date' => now()->subDays($day)->toDateString(),
                'status' => 'Admitted',
            ]);
        }

        $schedule = $this->makeSchedule();

        $this->artisan('reports:run-due')->assertSuccessful();

        // A real row, with a real artifact, not just an intention.
        $report = Report::orderByDesc('id')->first();
        $this->assertNotNull($report, 'A due schedule must produce a report row.');
        $this->assertStringContainsString($schedule->report_name, $report->report_name);
        $this->assertNotNull($report->file_path);
        Storage::disk('local')->assertExists($report->file_path);
        $this->assertGreaterThan(0, $report->size_bytes);

        // The artifact is a real PDF.
        $body = Storage::disk('local')->get($report->file_path);
        $this->assertStringStartsWith('%PDF-', $body);
    }

    public function test_the_command_advances_next_run_after_a_run(): void
    {
        Storage::fake('local');

        $schedule = $this->makeSchedule();

        $this->artisan('reports:run-due')->assertSuccessful();

        $schedule->refresh();
        $this->assertNotNull($schedule->last_run, 'A run must record when it happened.');
        $this->assertNull($schedule->last_error);
        $this->assertTrue(
            $schedule->next_run->gt(today()),
            'A Daily schedule must move its next run into the future, or it fires every hour.'
        );
        $this->assertFalse($schedule->isDue());
    }

    public function test_the_command_does_nothing_when_nothing_is_due(): void
    {
        Storage::fake('local');

        $this->makeSchedule(['next_run' => today()->addDays(3)]);

        $this->artisan('reports:run-due')
            ->expectsOutputToContain('No scheduled reports are due.')
            ->assertSuccessful();

        $this->assertSame(0, Report::count(), 'Nothing was due, so no report may be produced.');
    }

    public function test_a_paused_schedule_is_skipped(): void
    {
        Storage::fake('local');

        $this->makeSchedule(['status' => ScheduledReport::STATUS_PAUSED]);

        $this->artisan('reports:run-due')->assertSuccessful();

        $this->assertSame(0, Report::count());
    }

    public function test_a_dry_run_reports_what_is_due_without_producing_anything(): void
    {
        Storage::fake('local');

        $this->makeSchedule();

        $this->artisan('reports:run-due --dry-run')
            ->expectsOutputToContain('Nightly Revenue')
            ->assertSuccessful();

        $this->assertSame(0, Report::count(), '--dry-run must not produce a report.');
    }

    public function test_running_the_command_twice_does_not_double_produce(): void
    {
        Storage::fake('local');

        $this->makeSchedule();

        $this->artisan('reports:run-due')->assertSuccessful();
        $this->assertSame(1, Report::count());

        // The schedule moved into the future, so a second pass finds nothing due.
        $this->artisan('reports:run-due')
            ->expectsOutputToContain('No scheduled reports are due.')
            ->assertSuccessful();

        $this->assertSame(1, Report::count());
    }

    // ---- Frequency arithmetic ---------------------------------------------

    public function test_each_frequency_advances_by_the_right_amount(): void
    {
        $from = now()->startOfDay();

        // Day-based frequencies.
        $this->assertSame(1, (int) $from->diffInDays(
            (new ScheduledReport(['frequency' => 'Daily']))->nextOccurrence($from->copy())
        ));

        $this->assertSame(7, (int) $from->diffInDays(
            (new ScheduledReport(['frequency' => 'Weekly']))->nextOccurrence($from->copy())
        ));

        // Calendar-based frequencies advance by month, not by 30 or 90 days, so a
        // schedule cannot drift across the month.
        $monthly = (new ScheduledReport(['frequency' => 'Monthly']))->nextOccurrence($from->copy());
        $this->assertTrue($monthly->isSameMonth($from->copy()->addMonthNoOverflow()));
        $this->assertTrue($monthly->isAfter($from));

        $quarterly = (new ScheduledReport(['frequency' => 'Quarterly']))->nextOccurrence($from->copy());
        $this->assertTrue($quarterly->isSameMonth($from->copy()->addMonthsNoOverflow(3)));
        $this->assertTrue($quarterly->isAfter($monthly));
    }

    public function test_monthly_advance_survives_a_short_month(): void
    {
        // 31 January plus one month must not land on 3 March, which is what
        // addMonth() would give and would fire a monthly report twice in March.
        $from = now()->startOfYear()->startOfMonth()->day(31);
        $next = (new ScheduledReport(['frequency' => 'Monthly']))->nextOccurrence($from);

        $this->assertTrue(
            $next->isSameMonth($from->copy()->addMonthNoOverflow()),
            'Monthly must clamp to the end of a short month, not roll into the next.'
        );
    }

    public function test_an_unknown_frequency_still_runs_rather_than_going_stale(): void
    {
        $schedule = new ScheduledReport(['frequency' => 'Fortnightly']);

        $this->assertTrue(
            $schedule->nextOccurrence(now()->startOfDay())->isFuture(),
            'An unrecognised frequency must still advance, or the schedule stops forever.'
        );
    }

    public function test_a_failed_run_is_recorded_and_still_advances(): void
    {
        $schedule = $this->makeSchedule();

        $schedule->markFailed('Renderer exploded');

        $schedule->refresh();
        $this->assertNotNull($schedule->last_run);
        $this->assertSame('Renderer exploded', $schedule->last_error);
        $this->assertTrue($schedule->next_run->gt(today()));
        $this->assertSame('Failed', $schedule->healthLabel());
    }

    public function test_a_successful_run_clears_a_previous_error(): void
    {
        $schedule = $this->makeSchedule();
        $schedule->markFailed('Renderer exploded');

        $schedule->markRan();
        $schedule->refresh();

        $this->assertNull($schedule->last_error);
        $this->assertStringStartsWith('Ran', $schedule->healthLabel());
    }

    // ---- The window the scheduled report claims ----------------------------

    public function test_a_scheduled_report_declares_the_window_it_actually_used(): void
    {
        Storage::fake('local');

        $schedule = $this->makeSchedule(['frequency' => 'Daily']);

        $this->artisan('reports:run-due')->assertSuccessful();

        $report = Report::orderByDesc('id')->first();

        // A Daily schedule covers a short recent window. The document must say
        // so, and the dates must be real.
        $this->assertNotNull($report->date_from);
        $this->assertNotNull($report->date_to);
        $this->assertTrue($report->date_from->lt($report->date_to));
        $this->assertSame($report->date_range, $report->resolvedPeriod());
        $this->assertStringStartsWith('Scheduler', (string) $report->generated_by);
    }
}
