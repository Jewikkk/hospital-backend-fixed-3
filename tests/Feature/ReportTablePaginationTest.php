<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\ScheduledReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The system standard for module lists: 10 rows per page with a
 * "Showing X to Y of Z" footer and square numbered page anchors.
 *
 * The reports page used to render every row with no pagination at all;
 * the price list rendered 25. Both now follow the standard, and the two
 * tables on the reports page turn pages independently.
 */
class ReportTablePaginationTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Data Analyst'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makeReport(string $name, string $category = 'Financial', ?int $minutesAgo = null): Report
    {
        return Report::create([
            'report_name' => $name,
            'category' => $category,
            'generated_by' => 'Tester',
            // Distinct timestamps so newest-first ordering is deterministic.
            'generated_at' => $minutesAgo !== null ? now()->subMinutes($minutesAgo) : now(),
            'format' => 'PDF',
        ]);
    }

    private function makeSchedule(string $name): ScheduledReport
    {
        return ScheduledReport::create([
            'report_name' => $name,
            'frequency' => 'Weekly',
            'next_run' => now()->addWeek()->toDateString(),
            'status' => 'Paused',
        ]);
    }

    public function test_reports_table_shows_ten_per_page_with_standard_footer(): void
    {
        $user = $this->makeUser();
        for ($i = 1; $i <= 12; $i++) {
            $this->makeReport('Paginated Report '.$i, 'Financial', 12 - $i);
        }

        $html = $this->actingAs($user)->get(route('analytics.reports'))->assertOk()->getContent();

        $this->assertStringContainsString('Showing 1 to 10 of 12 results', $html);
        $this->assertStringContainsString('Paginated Report 12', $html);
        // Page 1 holds rows 12..3 (newest first); row 2 lives on page 2.
        // The closing span pins the match so "Report 12" cannot collide.
        $this->assertStringNotContainsString('>Paginated Report 2</span>', $html);

        $page2 = $this->actingAs($user)
            ->get(route('analytics.reports', ['reports_page' => 2]))->assertOk()->getContent();

        $this->assertStringContainsString('Showing 11 to 12 of 12 results', $page2);
    }

    public function test_schedules_table_paginates_independently(): void
    {
        $user = $this->makeUser();
        for ($i = 1; $i <= 12; $i++) {
            $this->makeSchedule('Paginated Schedule '.$i);
        }

        $html = $this->actingAs($user)->get(route('analytics.reports'))->assertOk()->getContent();

        $this->assertStringContainsString('Showing 1 to 10 of 12 results', $html);

        // Turning the schedules page leaves the reports table on page 1:
        // the two paginators use distinct page query parameters.
        $page2 = $this->actingAs($user)
            ->get(route('analytics.reports', ['schedules_page' => 2]))->assertOk()->getContent();

        $this->assertStringContainsString('Showing 11 to 12 of 12 results', $page2);
        $this->assertStringContainsString('schedules_page=1', $page2);
    }

    public function test_search_filters_the_reports_table_server_side(): void
    {
        $user = $this->makeUser();
        $this->makeReport('Kidney Audit Special', 'Clinical');
        $this->makeReport('Ordinary Financial', 'Financial');

        $html = $this->actingAs($user)
            ->get(route('analytics.reports', ['search' => 'Kidney']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('Kidney Audit Special', $html);
        // The row attribute only exists on table rows: the Recent Activity
        // sidebar still (correctly) mentions the other report.
        $this->assertStringNotContainsString('data-name="ordinary financial"', $html);
        $this->assertStringContainsString('Showing 1 to 1 of 1 results', $html);
    }

    public function test_sidebar_counts_describe_the_whole_ledger_not_the_page(): void
    {
        $user = $this->makeUser();
        for ($i = 1; $i <= 12; $i++) {
            $this->makeReport('Counted Report '.$i, 'Financial');
        }

        $html = $this->actingAs($user)->get(route('analytics.reports'))->assertOk()->getContent();

        // 12 Financial rows exist although the table shows 10.
        $this->assertStringContainsString('>12<', $html);
        $this->assertStringContainsString('Showing 1 to 10 of 12 results', $html);
    }
}
