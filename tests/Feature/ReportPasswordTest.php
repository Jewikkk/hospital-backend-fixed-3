<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reports carry hospital data into portable files, so producing or taking
 * one requires the operator's own login password on top of the role gate:
 *
 * - generate stays FULL-analytics-only; download stays any-analytics-access;
 *   the password never replaces the role check.
 * - Missing/wrong passwords are refused before anything is produced, and
 *   failures are audited as Security warnings (successes as Info).
 */
class ReportPasswordTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'report_name' => 'Password Probe',
            'category' => 'Financial',
            'format' => 'CSV',
        ], $overrides);
    }

    // ---- Generate ----------------------------------------------------------

    public function test_generate_without_password_is_refused_and_creates_nothing(): void
    {
        $analyst = $this->makeUser('Data Analyst'); // analytics FULL

        $response = $this->actingAs($analyst)
            ->postJson(route('analytics.reports.generate'), $this->payload());
        $response->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertSame(0, Report::count());
    }

    public function test_generate_with_wrong_password_is_refused_and_audited(): void
    {
        $analyst = $this->makeUser('Data Analyst');

        $this->actingAs($analyst)
            ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'wrong-password']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertSame(0, Report::count());
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Failed report generation password verification',
            'status' => 'Failed',
        ]);
    }

    public function test_generate_with_own_password_succeeds_and_is_audited(): void
    {
        $analyst = $this->makeUser('Data Analyst');

        $this->actingAs($analyst)
            ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'password']))
            ->assertOk()
            ->assertJsonPath('success', true);

        $report = Report::orderByDesc('id')->firstOrFail();
        $this->assertTrue($report->hasArtifact());
        $this->assertDatabaseHas('activity_logs', [
            'action' => "Generated report {$report->report_name} ({$report->category}, {$report->row_count} records)",
            'status' => 'Success',
        ]);
    }

    public function test_read_only_role_cannot_generate_even_with_password(): void
    {
        // Medical Records Officer is analytics READ: may view, never produce.
        $officer = $this->makeUser('Medical Records Officer');

        $this->actingAs($officer)
            ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'password']))
            ->assertForbidden();

        $this->assertSame(0, Report::count());
    }

    // ---- Download ----------------------------------------------------------

    public function test_download_without_password_is_refused(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $report = $this->generateFor($analyst);

        $this->actingAs($analyst)
            ->postJson(route('analytics.reports.download', $report), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_download_with_wrong_password_is_refused_and_audited(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $report = $this->generateFor($analyst);

        $this->actingAs($analyst)
            ->postJson(route('analytics.reports.download', $report), ['password' => 'wrong-password'])
            ->assertStatus(422);

        $this->assertDatabaseHas('activity_logs', [
            'action' => "Failed report download password verification for {$report->report_name}",
            'status' => 'Failed',
        ]);
    }

    public function test_download_with_own_password_streams_the_file(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $report = $this->generateFor($analyst);

        $download = $this->actingAs($analyst)
            ->post(route('analytics.reports.download', $report), ['password' => 'password']);

        $download->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $download->headers->get('content-type'));
    }

    public function test_read_only_role_can_download_with_password_but_not_generate(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $reader = $this->makeUser('Medical Records Officer');
        $report = $this->generateFor($analyst);

        $this->actingAs($reader)
            ->post(route('analytics.reports.download', $report), ['password' => 'password'])
            ->assertOk();
    }

    public function test_role_without_analytics_access_cannot_download_even_with_password(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $nurse = $this->makeUser('Nurse'); // analytics NONE
        $report = $this->generateFor($analyst);

        $this->actingAs($nurse)
            ->post(route('analytics.reports.download', $report), ['password' => 'password'])
            ->assertForbidden();
    }

    public function test_repeated_bad_passwords_lock_out_but_correct_ones_never_do(): void
    {
        $analyst = $this->makeUser('Data Analyst');

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($analyst)
                ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'wrong-password']))
                ->assertStatus(422);
        }

        // The 6th failure trips the failure-counted lockout.
        $this->actingAs($analyst)
            ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'wrong-password']))
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many incorrect password attempts. Wait 5 minutes and try again.');

        // A fresh account is unaffected by another account's lockout.
        $fresh = $this->makeUser('Data Analyst');
        $this->actingAs($fresh)
            ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'password']))
            ->assertOk();
    }

    public function test_a_correct_password_clears_prior_failures(): void
    {
        $analyst = $this->makeUser('Data Analyst');

        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($analyst)
                ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'wrong-password']))
                ->assertStatus(422);
        }

        // Correct password succeeds and resets the counter: four more
        // failures after it are 422s, not a lockout.
        $this->actingAs($analyst)
            ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'password']))
            ->assertOk();

        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($analyst)
                ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'wrong-password']))
                ->assertStatus(422);
        }
    }

    private function generateFor(User $user): Report
    {
        $this->actingAs($user)
            ->postJson(route('analytics.reports.generate'), $this->payload(['password' => 'password']))
            ->assertOk();

        return Report::orderByDesc('id')->firstOrFail();
    }
}
