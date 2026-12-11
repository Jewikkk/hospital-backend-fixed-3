<?php

namespace Tests\Feature;

use App\Jobs\PushUserToHr3;
use App\Jobs\PushUserToSupplyChain;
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
 * Pulled HR3 accounts convert to MONITOR-ONLY records in HIMS:
 * unknowable random password and held out by middleware at any status —
 * the person logs in to HR3 only. HIMS administrators control that HR3
 * login via Lock/Unlock/Archive/Restore, which PATCH only {status}.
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
        // Local status mirrors the desired HR3 state (Active = HR3 active).
        $this->assertSame('Active', $user->status);
        // The submitted password was discarded for monitor-only records.
        $this->assertFalse(Hash::check('Str0ng!Passw0rd', $user->password));

        // No outbound sync on conversion or identity edits for
        // monitor-only records — only lock-state events sync (below).
        // (A later edit stays local: HR3 is the source of truth here.)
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

        // And it was never provisioned into Supply Chain either — the
        // activity log must not claim a LOG1 sync for this HR3 account.
        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'Pushed Lorenxz Fabriga (SYS-ADMIN) to Supply Chain (LOG1 role: administrator)',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Supply Chain sync skipped — HR3-origin account (Lorenxz Fabriga Jr.)',
            'status' => 'Success',
        ]);
    }

    public function test_locking_and_unlocking_monitor_only_account_syncs_only_status_to_hr3(): void
    {
        $this->fakeHr3();
        $admin = $this->admin();
        $user = User::factory()->create([
            'name' => 'Lorenxz Fabriga',
            'role' => 'System Administrator', 'status' => 'Active', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        $user->forceFill(['hr3_user_id' => '1', 'hr3_monitor_only' => true])->save();

        // Lock in HIMS -> HR3 receives exactly {status: inactive}.
        $this->actingAs($admin)->patch(route('admin.users.toggle-lock', $user))->assertRedirect();
        $this->assertSame('Locked', $user->refresh()->status);
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && $request->url() === 'https://hr3.test/api/v1/integrations/admin/users/1'
            && $request['status'] === 'inactive'
            && array_keys($request->data()) === ['status']);

        // Unlock in HIMS -> HR3 receives exactly {status: active}.
        $this->actingAs($admin)->patch(route('admin.users.toggle-lock', $user))->assertRedirect();
        $this->assertSame('Active', $user->refresh()->status);
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/users/1')
            && $request['status'] === 'active'
            && array_keys($request->data()) === ['status']);

        $this->assertSame(2, $this->hr3Calls());
    }

    public function test_archiving_and_restoring_monitor_only_account_syncs_only_status_to_hr3(): void
    {
        $this->fakeHr3();
        $admin = $this->admin();
        $user = User::factory()->create([
            'name' => 'Lorenxz Fabriga',
            'role' => 'System Administrator', 'status' => 'Active', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        $user->forceFill(['hr3_user_id' => '1', 'hr3_monitor_only' => true])->save();

        // Archive in HIMS -> trashed locally + HR3 {status: inactive} only.
        $this->actingAs($admin)
            ->post(route('admin.users.archive', $user), ['reason' => 'Control test'])
            ->assertRedirect();
        $this->assertTrue(User::withTrashed()->find($user->id)->trashed());
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/users/1')
            && $request['status'] === 'inactive'
            && array_keys($request->data()) === ['status']);

        // Permanent deletion stays blocked for monitor-only records.
        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $user->id), ['password' => 'password', 'reason' => 'test'])
            ->assertForbidden();
        $this->assertNotNull(User::withTrashed()->find($user->id));

        // Restore in HIMS -> back in the list + HR3 {status: active} only.
        $this->actingAs($admin)
            ->post(route('admin.users.restore', $user->id), ['reason' => 'Control test'])
            ->assertRedirect();
        $restored = User::find($user->id);
        $this->assertNotNull($restored);
        $this->assertFalse($restored->trashed());
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/users/1')
            && $request['status'] === 'active'
            && array_keys($request->data()) === ['status']);

        $this->assertSame(2, $this->hr3Calls()); // archive + restore, nothing else
    }

    public function test_push_job_syncs_only_lock_state_for_monitor_only_accounts(): void
    {
        $this->fakeHr3();
        $user = User::factory()->create([
            'name' => 'Lorenxz Fabriga',
            'role' => 'System Administrator', 'status' => 'Locked', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        $user->forceFill(['hr3_user_id' => '1', 'hr3_monitor_only' => true])->save();

        // Identity events never reach HR3 for monitor-only records.
        PushUserToHr3::dispatchSync($user->id, 'created');
        PushUserToHr3::dispatchSync($user->id, 'updated');
        $this->assertSame(0, $this->hr3Calls());
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'HR3 sync skipped — monitor-only account (Lorenxz Fabriga)',
            'status' => 'Success',
        ]);

        // Lock-state events PATCH exactly {status}.
        PushUserToHr3::dispatchSync($user->id, 'status');
        $this->assertSame(1, $this->hr3Calls());
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/users/1')
            && $request['status'] === 'inactive'
            && array_keys($request->data()) === ['status']);
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Synced HR3 lock state for Lorenxz Fabriga (SYS-ADMIN): inactive',
            'status' => 'Success',
        ]);
    }

    public function test_monitor_only_account_is_never_synced_to_supply_chain(): void
    {
        $this->fakeHr3();
        config()->set([
            'supplychain.enabled' => true,
            'supplychain.base_url' => 'https://supply.test/api/v1/integrations/admin',
            'supplychain.api_key' => 'test-key',
        ]);
        Http::fake([
            'supply.test/*' => Http::response(['external_id' => 'LOG1-16'], 200),
        ]);

        $user = User::factory()->create([
            'name' => 'Lorenxz Fabriga',
            'role' => 'System Administrator', 'status' => 'Active', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        // Even a polluted legacy link must not re-enable LOG1 sync.
        $user->forceFill(['hr3_user_id' => '1', 'hr3_monitor_only' => true, 'supplychain_user_id' => 'LOG1-16'])->save();

        PushUserToSupplyChain::dispatchSync($user->id, 'status');

        $supplyCalls = collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), 'supply.test'))
            ->count();
        $this->assertSame(0, $supplyCalls);
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Supply Chain sync skipped — HR3-origin account (Lorenxz Fabriga)',
            'status' => 'Success',
        ]);
    }

    public function test_supply_chain_origin_account_is_never_synced_to_hr3(): void
    {
        $this->fakeHr3();
        $user = User::factory()->create([
            'name' => 'Juan Dela Cruz',
            'role' => 'System Administrator', 'status' => 'Active', 'emp_id' => 'EMP-L1-007',
            'email' => 'juan@supply.test',
        ]);
        $user->forceFill(['supplychain_user_id' => 'LOG1-7'])->save();

        $originRequest = new UserAccountRequest;
        $originRequest->forceFill([
            'source' => 'supplychain',
            'external_ref' => 'SUPPLY-LOG1-7',
            'name' => $user->name,
            'email' => $user->email,
            'emp_id' => $user->emp_id,
            'department' => $user->department,
            'status' => UserAccountRequest::STATUS_CONVERTED,
            'converted_user_id' => $user->id,
        ])->save();

        PushUserToHr3::dispatchSync($user->id, 'updated');

        $this->assertSame(0, $this->hr3Calls());
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'HR3 sync skipped — Supply Chain-origin account (Juan Dela Cruz)',
            'status' => 'Success',
        ]);
    }

    public function test_monitor_only_user_is_held_out_even_when_active(): void
    {
        $user = User::factory()->create([
            'role' => 'System Administrator', 'status' => 'Active', 'emp_id' => 'SYS-ADMIN',
            'email' => 'sysadmin@djnrmhs.com',
        ]);
        $user->forceFill(['hr3_user_id' => '1', 'hr3_monitor_only' => true])->save();

        $this->actingAs($user->refresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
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
