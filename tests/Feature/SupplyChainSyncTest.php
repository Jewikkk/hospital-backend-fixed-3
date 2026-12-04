<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Supply Chain (LOG1) integration — both legs.
 *
 * HIMS calls their API with X-API-Key, pulls staff into the pending-request
 * queue, and pushes only accounts whose role has a LOG1 mapping. 4xx is
 * terminal; 5xx/transport is retryable. No password is ever sent.
 */
class SupplyChainSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set([
            'supplychain.enabled' => true,
            'supplychain.base_url' => 'https://supply.test/api/v1/integrations/admin',
            'supplychain.api_key' => 'test-key',
            'supplychain.timeout' => 5,
        ]);

        // Supply stubs are registered per-test: Http::fake() keeps the FIRST
        // matching callback, so a default here would shadow the status/body
        // under test. Only the pwned-password guard is faked globally.
    }

    /** @param  array<int,array<string,mixed>>|null  $users  */
    private function fakeSupply(int $status = 200, ?array $users = null): void
    {
        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
            'supply.test/*' => Http::response(
                $users === null
                    ? ['external_id' => 'LOG1-100', 'action' => 'created', 'status' => 'pending_activation']
                    : ['data' => $users, 'links' => ['next' => null]],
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

    /** @return array<string,mixed> */
    private function createPayload(string $email, string $empId, string $role = 'Hospital Administrator'): array
    {
        return [
            'name' => 'Maria Dela Cruz',
            'email' => $email,
            'emp_id' => $empId,
            'department' => 'Administration',
            'role' => $role,
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ];
    }

    private function supplyCalls(): int
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), 'supply.test'))
            ->count();
    }

    // ------------------------------------------------------------------
    // Outbound
    // ------------------------------------------------------------------

    public function test_web_add_user_posts_to_supply_chain_without_a_password(): void
    {
        $this->fakeSupply();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->createPayload('maria.sc@example.test', 'EMP-SC-001'))
            ->assertRedirect();

        $user = User::where('email', 'maria.sc@example.test')->firstOrFail();
        $this->assertSame('LOG1-100', $user->supplychain_user_id);

        Http::assertSent(function ($request) use ($user) {
            return $request->method() === 'POST'
                && $request->url() === 'https://supply.test/api/v1/integrations/admin/users'
                && $request->header('X-API-Key')[0] === 'test-key'
                && $request['sas_user_id'] === 'HIMS-'.$user->id
                && $request['email'] === 'maria.sc@example.test'
                && $request['name'] === 'Maria Dela Cruz'
                && $request['department'] === 'Administration'
                && $request['role'] === 'administrator'
                && $request['employee_id'] === 'EMP-SC-001'
                && $request['send_activation_email'] === true
                && ! isset($request['hims_user_id'])
                && ! isset($request['emp_id'])
                && ! isset($request['status'])
                && ! isset($request['active'])
                && ! isset($request['external_ref'])
                && ! isset($request['source'])
                && ! isset($request['password']);
        });

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Pushed Maria Dela Cruz (EMP-SC-001) to Supply Chain (LOG1 role: administrator)',
            'status' => 'Success',
        ]);
    }

    public function test_a_hospital_only_role_is_never_synced(): void
    {
        $this->fakeSupply();
        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('nurse.sc@example.test', 'EMP-SC-002', 'Nurse'))
            ->assertRedirect();

        $this->assertSame(0, $this->supplyCalls());
    }

    public function test_updating_a_linked_user_patches_the_same_log1_record(): void
    {
        $this->fakeSupply();
        $admin = $this->admin();
        $user = User::factory()->create([
            'role' => 'Department Head', 'status' => 'Active', 'emp_id' => 'EMP-SC-055',
        ]);
        $user->forceFill(['supplychain_user_id' => 'LOG1-55'])->save();

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'Updated Name',
            'email' => $user->email,
            'emp_id' => $user->emp_id,
            'department' => 'Warehouse',
            'role' => 'Department Head',
        ])->assertRedirect();

        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && $request->url() === 'https://supply.test/api/v1/integrations/admin/users/LOG1-55'
            && $request['name'] === 'Updated Name'
            && $request['role'] === 'inventory_manager'
            && $request['department'] === 'Warehouse');

        $this->assertSame(1, $this->supplyCalls()); // PATCH, never a duplicate POST
    }

    public function test_locking_and_archiving_push_inactive_status(): void
    {
        $this->fakeSupply();
        $admin = $this->admin();
        $user = User::factory()->create(['role' => 'Data Analyst', 'status' => 'Active']);
        $user->forceFill(['supplychain_user_id' => 'LOG1-56'])->save();

        $this->actingAs($admin)->patch(route('admin.users.toggle-lock', $user))->assertRedirect();
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/users/LOG1-56')
            && $request['status'] === 'inactive'
            && $request['active'] === false
            && $request['role'] === 'viewer');

        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
            'supply.test/*' => Http::response(['id' => 'LOG1-56'], 200),
        ]);
        $this->actingAs($admin)
            ->post(route('admin.users.archive', $user), ['reason' => 'Offboarded'])
            ->assertRedirect();

        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/users/LOG1-56')
            && $request['status'] === 'inactive');
        $this->assertSame(1, $this->supplyCalls()); // only the post-reset archive call
    }

    public function test_a_4xx_answer_is_terminal_and_is_not_retried(): void
    {
        $this->fakeSupply(422);
        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('rejected.sc@example.test', 'EMP-SC-003'))
            ->assertRedirect();

        $this->assertSame(1, $this->supplyCalls());
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'status' => 'Failed',
        ]);
    }

    public function test_disabled_sync_never_calls_supply_chain(): void
    {
        $this->fakeSupply();
        config()->set('supplychain.enabled', false);

        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('disabled.sc@example.test', 'EMP-SC-004'))
            ->assertRedirect();

        $this->assertSame(0, $this->supplyCalls());
    }

    // ------------------------------------------------------------------
    // Inbound
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    private function log1Roster(): array
    {
        return [
            [
                'id' => 'LOG1-7',
                'name' => 'Juan Dela Cruz',
                'email' => 'juan@supply.test',
                'emp_id' => 'EMP-L1-007',
                'department' => 'Warehouse',
                'role' => 'inventory_manager',
                'status' => 'active',
            ],
            [
                'id' => 'LOG1-8',
                'name' => 'Offboarded Staff',
                'email' => 'offboarded@supply.test',
                'role' => 'viewer',
                'status' => 'inactive',
            ],
        ];
    }

    public function test_pull_creates_pending_requests_without_creating_users(): void
    {
        $this->fakeSupply(200, $this->log1Roster());

        $this->artisan('supplychain:sync-users')->assertExitCode(0);

        $request = UserAccountRequest::where('external_ref', 'SUPPLY-LOG1-7')->firstOrFail();
        $this->assertSame('supplychain', $request->source);
        $this->assertSame('Juan Dela Cruz', $request->name);
        $this->assertSame('juan@supply.test', $request->email);
        $this->assertSame('EMP-L1-007', $request->emp_id);
        $this->assertSame('Department Head', $request->suggested_role);
        $this->assertSame('inventory_manager', $request->payload['role']);
        $this->assertFalse(User::where('email', 'juan@supply.test')->exists());
        $this->assertSame(0, UserAccountRequest::where('email', 'offboarded@supply.test')->count());

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Supply Chain (LOG1) sync: imported 1 new account request(s)',
            'status' => 'Success',
        ]);
    }

    public function test_pull_is_idempotent_and_skips_users_already_in_hims(): void
    {
        $this->fakeSupply(200, $this->log1Roster());
        User::factory()->create(['email' => 'juan@supply.test']);

        $this->artisan('supplychain:sync-users')->assertExitCode(0);
        $this->artisan('supplychain:sync-users')->assertExitCode(0);

        $this->assertSame(0, UserAccountRequest::where('source', 'supplychain')->count());
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->fakeSupply(200, $this->log1Roster());

        $this->artisan('supplychain:sync-users', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, UserAccountRequest::count());
    }

    public function test_converting_a_pulled_request_links_its_log1_id_for_later_patches(): void
    {
        $this->fakeSupply(200, $this->log1Roster());
        $this->artisan('supplychain:sync-users')->assertExitCode(0);
        $request = UserAccountRequest::where('external_ref', 'SUPPLY-LOG1-7')->firstOrFail();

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

        $user = User::where('email', 'juan@supply.test')->firstOrFail();
        $this->assertSame('LOG1-7', $user->supplychain_user_id);

        // The creation itself PATCHed LOG1-7 (already known there), and a
        // later HIMS change must PATCH the same record, never POST a twin.
        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
            'supply.test/*' => Http::response(['id' => 'LOG1-7'], 200),
        ]);
        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'Juan Updated',
            'email' => $user->email,
            'emp_id' => $user->emp_id,
            'department' => $user->department,
            'role' => $user->role,
        ])->assertRedirect();

        Http::assertSent(fn ($r) => $r->method() === 'PATCH'
            && str_ends_with($r->url(), '/users/LOG1-7')
            && $r['name'] === 'Juan Updated');
        $this->assertSame(1, $this->supplyCalls());
    }

    public function test_sync_button_pulls_pending_account_requests(): void
    {
        $this->fakeSupply(200, [[
            'request_number' => 'AR-20261204-0001',
            'name' => 'jysn a pinggy',
            'email' => 'jaysonfith1@example.test',
            'department' => 'Administration',
            'role' => 'Administrator',
            'status' => 'Pending Admin Sync',
        ]]);

        $this->actingAs($this->admin())
            ->post(route('admin.supplychain.sync'))
            ->assertRedirect();

        $req = UserAccountRequest::where('source', 'supplychain')->where('external_ref', 'AR-20261204-0001')->firstOrFail();
        $this->assertSame('jysn a pinggy', $req->name);
        $this->assertSame('System Administrator', $req->suggested_role);
        $this->assertSame('LOG1-AR-20261204-0001', $req->emp_id);
    }
}
