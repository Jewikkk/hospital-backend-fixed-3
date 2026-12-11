<?php

namespace Tests\Feature;

use App\Jobs\PushUserToHr3;
use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * HR3 (Performance & Development) integration — both legs, phase 1 scope.
 *
 * HIMS calls their API with X-API-Key, pulls the administrator account
 * into the pending-request queue, and pushes only accounts whose role
 * has an HR3 mapping (System Administrator only). PATCH sends `status`
 * only (no `active` boolean, per HR3's confirmed contract). 4xx is
 * terminal; 5xx/transport is retryable. No password is ever sent.
 *
 * Pulled HR3 accounts convert to MONITOR-ONLY records in HIMS: Locked,
 * unknowable random password, no outbound sync — the person logs in to
 * HR3 only and HIMS merely lists/monitors the synced account.
 */
class Hr3SyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set([
            'hr3.enabled' => true,
            'hr3.base_url' => 'https://hr3.test/api/v1/integrations/admin',
            'hr3.api_key' => 'test-key',
            'hr3.timeout' => 5,
            'hr3.sync_only_email' => 'sysadmin@djnrmhs.com',
        ]);

        // Supply stubs are registered per-test: Http::fake() keeps the FIRST
        // matching callback, so a default here would shadow the status/body
        // under test. Only the pwned-password guard is faked globally.
    }

    /** @param  array<int,array<string,mixed>>|null  $users  */
    private function fakeHr3(int $status = 200, ?array $users = null): void
    {
        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
            'hr3.test/*' => Http::response(
                $users === null
                    ? ['external_id' => '99', 'id' => 99, 'data' => ['external_id' => '99']]
                    : ['data' => $users],
                $status
            ),
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    /** HR3's confirmed sample payload for their System Administrator. */
    private function hr3AdminRow(): array
    {
        return [
            'id' => 1,
            'external_id' => '1',
            'sas_user_id' => null,
            'name' => 'Lorenxz Fabriga',
            'email' => 'sysadmin@djnrmhs.com',
            'employee_id' => 'SYS-ADMIN',
            'department' => 'Hospital Administration',
            'role' => 'administrator',
            'status' => 'active',
        ];
    }

    private function createPayload(string $email, string $empId, string $role = 'System Administrator'): array
    {
        return [
            'name' => 'Lorenxz Fabriga',
            'email' => $email,
            'emp_id' => $empId,
            'department' => 'Hospital Administration',
            'role' => $role,
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ];
    }

    private function hr3Calls(): int
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), 'hr3.test'))
            ->count();
    }

    // ------------------------------------------------------------------
    // Outbound
    // ------------------------------------------------------------------

    public function test_web_create_system_admin_posts_to_hr3_without_a_password(): void
    {
        $this->fakeHr3();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->createPayload('sysadmin@djnrmhs.com', 'SYS-ADMIN'))
            ->assertRedirect();

        $user = User::where('email', 'sysadmin@djnrmhs.com')->firstOrFail();
        $this->assertSame('99', $user->hr3_user_id);

        Http::assertSent(function ($request) use ($user) {
            return $request->method() === 'POST'
                && $request->url() === 'https://hr3.test/api/v1/integrations/admin/users'
                && $request->header('X-API-Key')[0] === 'test-key'
                && $request['sas_user_id'] === 'HIMS-'.$user->id
                && $request['email'] === 'sysadmin@djnrmhs.com'
                && $request['name'] === 'Lorenxz Fabriga'
                && $request['department'] === 'Hospital Administration'
                && $request['role'] === 'administrator'
                && $request['employee_id'] === 'SYS-ADMIN'
                && $request['send_activation_email'] === true
                && ! isset($request['password'])
                && ! isset($request['status'])
                && ! isset($request['active']);
        });

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Pushed Lorenxz Fabriga (SYS-ADMIN) to HR3 (HR3 role: administrator)',
            'status' => 'Success',
        ]);
    }

    public function test_a_hospital_only_role_is_never_synced(): void
    {
        $this->fakeHr3();
        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('nurse.hr3@example.test', 'EMP-HR3-002', 'Nurse'))
            ->assertRedirect();

        $this->assertSame(0, $this->hr3Calls());
    }

    public function test_locking_a_linked_user_patches_status_only(): void
    {
        $this->fakeHr3();
        $admin = $this->admin();
        $user = User::factory()->create([
            'role' => 'System Administrator', 'status' => 'Active', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        $user->forceFill(['hr3_user_id' => '1'])->save();

        $this->actingAs($admin)->patch(route('admin.users.toggle-lock', $user))->assertRedirect();

        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && $request->url() === 'https://hr3.test/api/v1/integrations/admin/users/1'
            && $request['status'] === 'inactive'
            && $request['role'] === 'administrator'
            && ! isset($request['active'])
            && ! isset($request['password']));

        $this->assertSame(1, $this->hr3Calls()); // PATCH, never a duplicate POST
    }

    public function test_restoring_an_archived_user_patches_active_status(): void
    {
        $this->fakeHr3();
        $admin = $this->admin();
        $user = User::factory()->create([
            'role' => 'System Administrator', 'status' => 'Active', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        $user->forceFill(['hr3_user_id' => '1'])->save();
        $user->delete(); // archived state, bypassing the controller guard

        $this->actingAs($admin)
            ->post(route('admin.users.restore', $user->id), ['reason' => 'Restored'])
            ->assertRedirect();

        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/users/1')
            && $request['status'] === 'active'
            && ! isset($request['active']));
    }

    public function test_a_4xx_answer_is_terminal_and_is_not_retried(): void
    {
        $this->fakeHr3(422);
        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('rejected.hr3@example.test', 'EMP-HR3-003'))
            ->assertRedirect();

        $this->assertSame(1, $this->hr3Calls());
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'status' => 'Failed',
        ]);
    }

    public function test_disabled_sync_never_calls_hr3(): void
    {
        $this->fakeHr3();
        config()->set('hr3.enabled', false);

        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('disabled.hr3@example.test', 'EMP-HR3-004'))
            ->assertRedirect();

        $this->assertSame(0, $this->hr3Calls());
    }

    // ------------------------------------------------------------------
    // Inbound
    // ------------------------------------------------------------------

    public function test_pull_creates_pending_request_without_creating_a_user(): void
    {
        $this->fakeHr3(200, [
            $this->hr3AdminRow(),
            // A second administrator is out of phase-1 scope (whitelist).
            [
                'id' => 2, 'external_id' => '2', 'name' => 'Other Admin',
                'email' => 'other@hr3.test', 'employee_id' => 'OTHER-ADMIN',
                'department' => 'Hospital Administration', 'role' => 'administrator', 'status' => 'active',
            ],
            // Inactive rows are skipped.
            [
                'id' => 3, 'external_id' => '3', 'name' => 'Signed Out',
                'email' => 'signedout@hr3.test', 'role' => 'administrator', 'status' => 'inactive',
            ],
        ]);

        $this->artisan('hr3:sync-users')->assertExitCode(0);

        $request = UserAccountRequest::where('external_ref', 'HR3-1')->firstOrFail();
        $this->assertSame('hr3', $request->source);
        $this->assertSame('Lorenxz Fabriga', $request->name);
        $this->assertSame('sysadmin@djnrmhs.com', $request->email);
        $this->assertSame('SYS-ADMIN', $request->emp_id);
        $this->assertSame('Hospital Administration', $request->department);
        $this->assertSame('System Administrator', $request->suggested_role);
        $this->assertSame('administrator', $request->payload['role']);
        $this->assertFalse(User::where('email', 'sysadmin@djnrmhs.com')->exists());
        $this->assertSame(1, UserAccountRequest::where('source', 'hr3')->count());

        // The pull queried HR3's administrator filter, with the API key.
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_contains($request->url(), '/users?role=administrator')
            && $request->header('X-API-Key')[0] === 'test-key');

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'HR3 sync: imported 1 new account request(s)',
            'status' => 'Success',
        ]);
    }

    public function test_pull_is_idempotent_and_skips_users_already_in_hims(): void
    {
        $this->fakeHr3(200, [$this->hr3AdminRow()]);
        User::factory()->create(['email' => 'sysadmin@djnrmhs.com']);

        $this->artisan('hr3:sync-users')->assertExitCode(0);
        $this->artisan('hr3:sync-users')->assertExitCode(0);

        $this->assertSame(0, UserAccountRequest::where('source', 'hr3')->count());
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->fakeHr3(200, [$this->hr3AdminRow()]);

        $this->artisan('hr3:sync-users', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, UserAccountRequest::count());
    }

    public function test_converting_a_pulled_request_creates_a_monitor_only_record(): void
    {
        $this->fakeHr3(200, [$this->hr3AdminRow()]);
        $this->artisan('hr3:sync-users')->assertExitCode(0);
        $request = UserAccountRequest::where('external_ref', 'HR3-1')->firstOrFail();

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => $request->name,
            'email' => $request->email,
            'emp_id' => $request->emp_id,
            'department' => $request->department,
            'role' => $request->suggested_role,
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'account_request_id' => $request->id,
        ])->assertRedirect();

        $user = User::where('email', 'sysadmin@djnrmhs.com')->firstOrFail();
        $this->assertSame('1', $user->hr3_user_id);
        $this->assertTrue($user->hr3_monitor_only);
        $this->assertSame('Locked', $user->status);
        // The submitted password was discarded for monitor-only records.
        $this->assertFalse(Hash::check('Str0ng!Passw0rd', $user->password));

        // No outbound sync for monitor-only records — neither the
        // conversion PATCH nor a later local edit may reach HR3. (A later
        // edit stays local: HR3 is the source of truth for this account.)
        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
            'hr3.test/*' => Http::response(['id' => 1, 'external_id' => '1'], 200),
        ]);
        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'Lorenxz Fabriga Jr.',
            'email' => $user->email,
            'emp_id' => $user->emp_id,
            'department' => $user->department,
            'role' => $user->role,
        ])->assertRedirect();

        $this->assertSame('Lorenxz Fabriga Jr.', $user->refresh()->name);
        $this->assertSame(0, $this->hr3Calls());
    }

    public function test_monitor_only_account_cannot_be_locked_or_archived(): void
    {
        $this->fakeHr3();
        $admin = $this->admin();
        $user = User::factory()->create([
            'role' => 'System Administrator', 'status' => 'Locked', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        $user->forceFill(['hr3_user_id' => '1', 'hr3_monitor_only' => true])->save();

        $this->actingAs($admin)->patch(route('admin.users.toggle-lock', $user))->assertForbidden();
        $this->actingAs($admin)
            ->post(route('admin.users.archive', $user), ['reason' => 'test'])
            ->assertForbidden();

        $user->refresh();
        $this->assertSame('Locked', $user->status);
        $this->assertFalse($user->trashed());
        $this->assertSame(0, $this->hr3Calls());
    }

    public function test_push_job_never_calls_hr3_for_monitor_only_accounts(): void
    {
        $this->fakeHr3();
        $user = User::factory()->create([
            'name' => 'Lorenxz Fabriga',
            'role' => 'System Administrator', 'status' => 'Locked', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        $user->forceFill(['hr3_user_id' => '1', 'hr3_monitor_only' => true])->save();

        PushUserToHr3::dispatchSync($user->id, 'status');

        $this->assertSame(0, $this->hr3Calls());
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'HR3 sync skipped — monitor-only account (Lorenxz Fabriga)',
            'status' => 'Success',
        ]);
    }

    public function test_sync_button_imports_the_administrator_account(): void
    {
        $this->fakeHr3(200, [$this->hr3AdminRow()]);

        $this->actingAs($this->admin())
            ->post(route('admin.hr3.sync'))
            ->assertRedirect();

        $req = UserAccountRequest::where('source', 'hr3')->where('external_ref', 'HR3-1')->firstOrFail();
        $this->assertSame('sysadmin@djnrmhs.com', $req->email);
        $this->assertSame('System Administrator', $req->suggested_role);
    }

    public function test_sync_button_is_forbidden_for_non_admin_roles(): void
    {
        $this->fakeHr3(200, [$this->hr3AdminRow()]);
        $nurse = User::factory()->create();
        $nurse->forceFill(['role' => 'Nurse', 'status' => 'Active'])->save();

        $this->actingAs($nurse->refresh())
            ->post(route('admin.hr3.sync'))
            ->assertForbidden();

        $this->assertSame(0, UserAccountRequest::where('source', 'hr3')->count());
    }
}
