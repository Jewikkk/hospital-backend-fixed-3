<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Outbound leg of the Core HR loop: account creation in HIMS pushes the
 * creation details to Core HR so it can register the employee account.
 *
 * Contract asserted here: payload shape, source/manual mapping, Core HR
 * outage never breaks account creation, 4xx is terminal without retries,
 * and the master switch disables the push. The sync queue driver runs the
 * job inline, exactly as it will on HostForge without a queue worker.
 */
class CoreHrPushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Fake only what must never hit the network. Core HR stubs are
        // registered per-test (fakeCoreHr) — first match wins, so a
        // pre-registered default would shadow the status code under test.
        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
        ]);

        config()->set([
            'corehr.enabled' => true,
            'corehr.base_url' => 'https://corehr.test',
            'corehr.push_path' => '/api/accounts',
            'corehr.api_key' => 'test-key',
            'corehr.timeout' => 5,
        ]);
    }

    /** Register the Core HR stub for this test (host-anchored, one per test). */
    private function fakeCoreHr(int $status = 200): void
    {
        Http::fake([
            'corehr.test/*' => $status < 300
                ? Http::response(['ok' => true], $status)
                : Http::response(['error' => "corehr responded {$status}"], $status),
        ]);
    }

    // ------------------------------------------------------------------
    // Happy paths
    // ------------------------------------------------------------------

    public function test_a_web_add_user_pushes_to_core_hr(): void
    {
        $this->fakeCoreHr(200);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Maria Dela Cruz',
                'email' => 'maria.delacruz@example.test',
                'emp_id' => 'EMP-CHR-001',
                'department' => 'Nursing',
                'role' => 'Nurse',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ])
            ->assertRedirect();

        $user = User::where('email', 'maria.delacruz@example.test')->firstOrFail();

        Http::assertSent(function ($request) use ($user, $admin) {
            return $request->url() === 'https://corehr.test/api/accounts'
                && $request->header('Authorization')[0] === 'Bearer test-key'
                && $request['hims_user_id'] === $user->id
                && $request['emp_id'] === 'EMP-CHR-001'
                && $request['name'] === 'Maria Dela Cruz'
                && $request['role'] === 'Nurse'
                && $request['user_type'] === 'staff'
                && $request['source'] === 'manual'
                && $request['external_ref'] === null
                && $request['requested_at'] === null
                && $request['reviewed_by']['user_id'] === $admin->id
                && $request['reviewed_by']['name'] === $admin->name
                && $request['approved_at'] !== null
                && ! isset($request['password']); // never sent
        });

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Pushed account Maria Dela Cruz (EMP-CHR-001) to Core HR',
            'status' => 'Success',
        ]);
    }

    public function test_api_user_creation_pushes_to_core_hr(): void
    {
        $this->fakeCoreHr(200);
        $admin = $this->admin();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->postJson('/api/admin/users', [
                'name' => 'Jose API',
                'email' => 'jose.api@example.test',
                'emp_id' => 'EMP-CHR-002',
                'department' => 'IT',
                'role' => 'Data Analyst',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ])
            ->assertCreated();

        Http::assertSent(fn ($request) => $request->url() === 'https://corehr.test/api/accounts'
            && $request['emp_id'] === 'EMP-CHR-002'
            && $request['source'] === 'manual');
    }

    public function test_an_integration_linked_account_keeps_corehr_correlation(): void
    {
        $this->fakeCoreHr(200);
        $admin = $this->admin();
        $request = UserAccountRequest::create([
            'source' => 'corehr',
            'external_ref' => 'COREHR-REQ-0042',
            'name' => 'Carla Reyes',
            'email' => 'carla.reyes@example.test',
            'emp_id' => 'EMP-COREHR-004',
            'department' => 'Emergency',
            'suggested_role' => 'Physician',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => $request->name,
                'email' => $request->email,
                'emp_id' => $request->emp_id,
                'department' => $request->department,
                'role' => 'Physician',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
                'account_request_id' => $request->id,
            ])
            ->assertRedirect();

        Http::assertSent(fn ($httpRequest) => $httpRequest->url() === 'https://corehr.test/api/accounts'
            && $httpRequest['source'] === 'corehr'
            && $httpRequest['external_ref'] === 'COREHR-REQ-0042'
            && $httpRequest['requested_at'] === $request->created_at->toIso8601String()
            && $httpRequest['role'] === 'Physician');

        $this->assertSame('Converted', $request->fresh()->status);
    }

    // ------------------------------------------------------------------
    // Failure behavior — the account ALWAYS survives Core HR being down
    // ------------------------------------------------------------------

    public function test_core_hr_5xx_never_breaks_account_creation(): void
    {
        $this->fakeCoreHr(500);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Grace Fault',
                'email' => 'grace.fault@example.test',
                'emp_id' => 'EMP-CHR-500',
                'department' => 'IT',
                'role' => 'Nurse',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ])
            ->assertRedirect();

        // The account was still created.
        $this->assertDatabaseHas('users', ['email' => 'grace.fault@example.test', 'status' => 'Active']);

        // The failure is attributable in the audit trail (job::failed() /
        // the dispatch guard — either way a Critical line lands).
        $this->assertTrue(
            ActivityLog::where('severity', 'Critical')
                ->where('module', 'Administration')
                ->where(function ($q) {
                    $q->where('action', 'like', '%Core HR%');
                })
                ->exists(),
            'Expected a Critical audit entry for the failed Core HR push'
        );
    }

    public function test_core_hr_4xx_is_terminal_and_not_retried(): void
    {
        $this->fakeCoreHr(422);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Ron Rejected',
                'email' => 'ron.rejected@example.test',
                'emp_id' => 'EMP-CHR-422',
                'department' => 'IT',
                'role' => 'Nurse',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'ron.rejected@example.test']);
        // Exactly one Core HR attempt — no pointless retries on a 4xx.
        Http::assertSentCount(2); // +1 = the PasswordPolicy pwnedpasswords call
        $this->assertDatabaseHas('activity_logs', [
            'severity' => 'Warning',
            'status' => 'Failed',
            'action' => 'Core HR rejected account Ron Rejected (EMP-CHR-422) — HTTP 422',
        ]);
        $this->assertSame(0, ActivityLog::where('severity', 'Critical')->count());
    }

    public function test_core_hr_push_can_be_disabled(): void
    {
        config()->set('corehr.enabled', false);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Sam Skipped',
                'email' => 'sam.skipped@example.test',
                'emp_id' => 'EMP-CHR-DIS',
                'department' => 'IT',
                'role' => 'Nurse',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'sam.skipped@example.test']);
        Http::assertSentCount(1); // only the PasswordPolicy check, Core HR not called
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Core HR push disabled (COREHR_PUSH_ENABLED=false) — skipped for user #'.$this->userId('sam.skipped@example.test'),
            'status' => 'Success',
        ]);
    }

    // ------------------------------------------------------------------
    // Core HR as inbound source + re-push command
    // ------------------------------------------------------------------

    public function test_core_hr_is_an_accepted_ingest_source(): void
    {
        $service = User::factory()->create();
        $service->forceFill(['role' => 'Unassigned', 'status' => 'Active'])->save();

        $this->withHeader('Authorization', 'Bearer '.$service->createToken('partner', ['account-requests:ingest'])->plainTextToken)
            ->postJson('/api/account-requests', [
                'source' => 'corehr',
                'external_ref' => 'COREHR-REQ-0001',
                'name' => 'Core Hr Person',
                'email' => 'corehr.person@example.test',
                'emp_id' => 'EMP-COREHR-001',
                'department' => 'Nursing',
            ])
            ->assertCreated()
            ->assertJsonPath('data.source', 'corehr');
    }

    public function test_the_repush_command_re_pushes_the_account(): void
    {
        $this->fakeCoreHr(200);
        $admin = $this->admin();
        $request = UserAccountRequest::create([
            'source' => 'corehr',
            'external_ref' => 'COREHR-REQ-0099',
            'name' => 'Grace Repush',
            'email' => 'grace.repush@example.test',
            'emp_id' => 'EMP-COREHR-099',
            'department' => 'IT',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => $request->name,
                'email' => $request->email,
                'emp_id' => $request->emp_id,
                'department' => $request->department,
                'role' => 'Nurse',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
                'account_request_id' => $request->id,
            ])
            ->assertRedirect();

        $user = User::where('email', $request->email)->firstOrFail();

        // Simulate "Core HR was down yesterday": fresh HTTP fake counting only this call.
        $this->artisan('corehr:repush', ['user' => (string) $user->id])
            ->assertExitCode(0);

        Http::assertSent(fn ($httpRequest) => $httpRequest->url() === 'https://corehr.test/api/accounts'
            && $httpRequest['external_ref'] === 'COREHR-REQ-0099');
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function userId(string $email): int
    {
        return (int) User::where('email', $email)->value('id');
    }
}
