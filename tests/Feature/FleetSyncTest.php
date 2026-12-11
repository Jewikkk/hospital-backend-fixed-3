<?php

namespace Tests\Feature;

use App\Jobs\PushUserToSupplyChain;
use App\Models\User;
use App\Models\UserAccountRequest;
use App\Services\FleetApiException;
use App\Services\FleetApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Fleet Management (LOG2) integration — both legs, LOG1-clone semantics.
 *
 * HIMS calls LOG2 with X-API-Key, pulls the pending queue + roster into
 * pending requests, and pushes only accounts provisionable on the fleet
 * side. Fleet-origin accounts adopt the fleet role originally requested
 * in the payload (allowlist-guarded), whatever HIMS role the admin picked.
 * No password is ever sent — LOG2 sends its own activation email.
 */
class FleetSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set([
            'fleet.enabled' => true,
            'fleet.base_url' => 'https://fleet.test/api/v1/integrations/admin',
            'fleet.api_key' => 'test-key',
            'fleet.timeout' => 5,
        ]);
    }

    /** @param  array<int,array<string,mixed>>|null  $users  */
    private function fakeFleet(int $status = 200, ?array $users = null): void
    {
        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
            'fleet.test/*' => Http::response(
                $users === null
                    ? ['external_id' => 'LOG2-100', 'action' => 'created', 'status' => 'pending_activation']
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
            'department' => 'Fleet Operations',
            'role' => $role,
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ];
    }

    private function fleetCalls(): int
    {
        return collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'fleet.test'))
            ->count();
    }

    private function fleetRequest(string $email, string $fleetRole, array $payload = []): UserAccountRequest
    {
        return UserAccountRequest::create([
            'source' => 'fleet',
            'external_ref' => 'AR-20261212-0001',
            'name' => 'Juan Dela Cruz',
            'email' => $email,
            'emp_id' => 'EMP-FL-001',
            'department' => 'Fleet Operations',
            'suggested_role' => null,
            'payload' => array_merge(['role' => $fleetRole, 'request_number' => 'AR-20261212-0001'], $payload),
        ]);
    }

    // ------------------------------------------------------------------
    // Outbound
    // ------------------------------------------------------------------

    public function test_manual_creation_does_not_provision_a_fleet_account(): void
    {
        // LOG2-confirmed: new-account provisioning requires an existing
        // Fleet-origin account request. A manually created HIMS account
        // (even with a mapped role) must not POST to LOG2.
        $this->fakeFleet();

        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('maria.fl@example.test', 'EMP-FL-101'))
            ->assertRedirect();

        $user = User::where('email', 'maria.fl@example.test')->firstOrFail();
        $this->assertNull($user->fleet_user_id);
        $this->assertSame(0, $this->fleetCalls());
    }

    public function test_a_hospital_only_role_is_never_synced(): void
    {
        $this->fakeFleet();

        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('nurse.fl@example.test', 'EMP-FL-102', 'Nurse'))
            ->assertRedirect();

        $this->assertSame(0, $this->fleetCalls());
    }

    public function test_fleet_origin_dispatcher_request_adopts_requested_fleet_role(): void
    {
        $this->fakeFleet();
        $admin = $this->admin();
        $request = $this->fleetRequest('juan.fl@example.test', 'dispatcher');

        // The administrator picks *any* HIMS role in Review & Create — here
        // deliberately an unmapped one (Data Analyst) — yet the fleet
        // payload must carry the originally requested `dispatcher` role.
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Juan Dela Cruz',
            'email' => 'juan.fl@example.test',
            'emp_id' => 'EMP-FL-001',
            'department' => 'Fleet Operations',
            'role' => 'Data Analyst',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'account_request_id' => $request->id,
        ])->assertRedirect();

        $user = User::where('email', 'juan.fl@example.test')->firstOrFail();
        $this->assertSame('LOG2-100', $user->fleet_user_id);

        Http::assertSent(function ($r) use ($user, $admin) {
            return $r->method() === 'POST'
                && $r->url() === 'https://fleet.test/api/v1/integrations/admin/users'
                && $r->header('X-API-Key')[0] === 'test-key'
                && $r['sas_user_id'] === 'HIMS-'.$user->id
                && $r['role'] === 'dispatcher'
                && $r['request_id'] === 'AR-20261212-0001'
                && $r['reviewed_by_name'] === $admin->name
                && $r['send_activation_email'] === true
                && ! isset($r['password']);
        });

        $this->assertSame(UserAccountRequest::STATUS_CONVERTED, $request->fresh()->status);
    }

    public function test_fleet_origin_driver_request_is_restricted_from_provisioning(): void
    {
        // LOG2-confirmed: initially only dispatcher + maintenance are
        // enabled for automatic provisioning; driver stays restricted.
        $this->fakeFleet();
        $admin = $this->admin();
        $request = $this->fleetRequest('driver.fl@example.test', 'driver');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Juan Dela Cruz',
            'email' => 'driver.fl@example.test',
            'emp_id' => 'EMP-FL-001',
            'department' => 'Fleet Operations',
            'role' => 'Data Analyst',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'account_request_id' => $request->id,
        ])->assertRedirect();

        $user = User::where('email', 'driver.fl@example.test')->firstOrFail();
        $this->assertNull($user->fleet_user_id);
        $this->assertSame(0, $this->fleetCalls());
        $this->assertTrue(
            DB::table('activity_logs')
                ->where('action', 'like', '%not yet enabled for automatic provisioning%')
                ->exists()
        );
    }

    public function test_locking_a_fleet_origin_account_does_not_call_fleet_yet(): void
    {
        // LOG2-confirmed: centralized locking/unlocking (and archiving /
        // restoration) are deferred — HIMS must not trigger unsupported
        // lifecycle operations.
        $this->fakeFleet();
        $admin = $this->admin();
        $user = User::factory()->create(['role' => 'Data Analyst', 'status' => 'Active']);
        $user->forceFill(['fleet_user_id' => 'LOG2-55'])->save();
        $request = $this->fleetRequest('dispatch.fl@example.test', 'dispatcher');
        $request->forceFill(['converted_user_id' => $user->id, 'status' => UserAccountRequest::STATUS_CONVERTED])->save();

        $this->actingAs($admin)->patch(route('admin.users.toggle-lock', $user))->assertRedirect();

        $this->assertSame('Locked', $user->fresh()->status);
        $this->assertSame(0, $this->fleetCalls());
        $this->assertTrue(
            DB::table('activity_logs')
                ->where('action', 'like', '%lifecycle event%deferred by LOG2%')
                ->exists()
        );
    }

    public function test_disabled_sync_never_calls_fleet(): void
    {
        $this->fakeFleet();
        config()->set('fleet.enabled', false);

        $this->actingAs($this->admin())
            ->post(route('admin.users.store'), $this->createPayload('disabled.fl@example.test', 'EMP-FL-103'))
            ->assertRedirect();

        $this->assertSame(0, $this->fleetCalls());
    }

    public function test_fleet_origin_account_is_never_pushed_to_supply_chain(): void
    {
        config()->set([
            'supplychain.enabled' => true,
            'supplychain.base_url' => 'https://supply.test/api/v1/integrations/admin',
            'supplychain.api_key' => 'test-key',
        ]);
        Http::fake([
            'supply.test/*' => Http::response(['external_id' => 'LOG1-1'], 200),
        ]);

        $user = User::factory()->create(['role' => 'System Administrator', 'status' => 'Active']);
        $request = $this->fleetRequest('guard.fl@example.test', 'it_admin');
        $request->forceFill(['converted_user_id' => $user->id, 'status' => UserAccountRequest::STATUS_CONVERTED])->save();

        PushUserToSupplyChain::dispatchSync($user->id, 'created');

        $supplyCalls = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'supply.test'))
            ->count();
        $this->assertSame(0, $supplyCalls);
    }

    // ------------------------------------------------------------------
    // Inbound
    // ------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    private function fleetRoster(): array
    {
        return [
            [
                'id' => 'LOG2-7',
                'name' => 'Juan Dela Cruz',
                'email' => 'juan@fleet.test',
                'emp_id' => 'EMP-FL-007',
                'department' => 'Fleet Operations',
                'role' => 'dispatcher',
                'status' => 'active',
            ],
            [
                'id' => 'LOG2-8',
                'name' => 'Offboarded Driver',
                'email' => 'offboarded@fleet.test',
                'role' => 'driver',
                'status' => 'inactive',
            ],
        ];
    }

    public function test_roster_pull_creates_pending_requests_without_creating_users(): void
    {
        $this->fakeFleet(200, $this->fleetRoster());

        $this->artisan('fleet:sync-users')->assertExitCode(0);

        $request = UserAccountRequest::where('external_ref', 'FLEET-LOG2-7')->firstOrFail();
        $this->assertSame('fleet', $request->source);
        $this->assertSame('Juan Dela Cruz', $request->name);
        $this->assertSame('juan@fleet.test', $request->email);
        $this->assertSame('EMP-FL-007', $request->emp_id);
        // dispatcher has no HIMS equivalent — no suggestion, admin decides.
        $this->assertNull($request->suggested_role);
        $this->assertSame('dispatcher', $request->payload['role']);
        $this->assertFalse(User::where('email', 'juan@fleet.test')->exists());
        $this->assertSame(0, UserAccountRequest::where('email', 'offboarded@fleet.test')->count());
    }

    public function test_queue_pull_creates_pending_requests_with_inbound_suggestion(): void
    {
        $this->fakeFleet(200, [
            [
                'request_number' => 'AR-20261212-0009',
                'name' => 'IT Admin Fleet',
                'email' => 'itadmin@fleet.test',
                'employee_id' => 'EMP-FL-900',
                'department' => 'Fleet Operations',
                'role' => 'it_admin',
                'status' => 'pending',
            ],
            [
                'request_number' => 'AR-20261212-0010',
                'name' => 'New Driver',
                'email' => 'driver@fleet.test',
                'department' => 'Fleet Operations',
                'role' => 'driver',
                'status' => 'Pending Admin Sync',
            ],
        ]);

        $this->artisan('fleet:sync-requests')->assertExitCode(0);

        $itAdmin = UserAccountRequest::where('source', 'fleet')
            ->where('external_ref', 'AR-20261212-0009')->firstOrFail();
        $this->assertSame('System Administrator', $itAdmin->suggested_role);
        $this->assertSame('EMP-FL-900', $itAdmin->emp_id);

        $driver = UserAccountRequest::where('source', 'fleet')
            ->where('external_ref', 'AR-20261212-0010')->firstOrFail();
        $this->assertNull($driver->suggested_role);
        $this->assertSame('LOG2-AR-20261212-0010', $driver->emp_id);
        $this->assertFalse(User::where('email', 'driver@fleet.test')->exists());
    }

    public function test_converting_a_pulled_roster_request_links_fleet_id_and_patches(): void
    {
        $this->fakeFleet(200, $this->fleetRoster());
        $this->artisan('fleet:sync-users')->assertExitCode(0);
        $request = UserAccountRequest::where('external_ref', 'FLEET-LOG2-7')->firstOrFail();

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => $request->name,
            'email' => $request->email,
            'emp_id' => $request->emp_id,
            'department' => $request->department,
            'role' => 'Department Head',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'account_request_id' => $request->id,
        ])->assertRedirect();

        $user = User::where('email', 'juan@fleet.test')->firstOrFail();
        $this->assertSame('LOG2-7', $user->fleet_user_id);

        // Convert patched the existing LOG2 record with the requested
        // fleet role (dispatcher), not the picked HIMS role's mapping,
        // and with no lifecycle state (status/active stay local to HIMS).
        Http::assertSent(fn ($r) => $r->method() === 'PATCH'
            && str_ends_with($r->url(), '/users/LOG2-7')
            && $r['role'] === 'dispatcher'
            && ! isset($r['status'])
            && ! isset($r['active']));
    }

    public function test_dismissing_a_fleet_request_rejects_it_on_log2(): void
    {
        $this->fakeFleet();
        $admin = $this->admin();
        $request = $this->fleetRequest('dismiss.fl@example.test', 'driver');

        $this->actingAs($admin)
            ->post(route('admin.account-requests.dismiss', $request), ['reason' => 'Duplicate request'])
            ->assertRedirect();

        Http::assertSent(fn ($r) => $r->method() === 'PATCH'
            && str_ends_with($r->url(), '/account-requests/AR-20261212-0001/reject')
            && $r['rejection_reason'] === 'Duplicate request'
            && $r['reviewed_by_name'] === $admin->name);

        $this->assertSame(UserAccountRequest::STATUS_DISMISSED, $request->fresh()->status);
    }

    public function test_sync_button_pulls_pending_account_requests(): void
    {
        $this->fakeFleet(200, [[
            'request_number' => 'AR-20261212-0020',
            'name' => 'Btn Driver',
            'email' => 'btn.driver@fleet.test',
            'department' => 'Fleet Operations',
            'role' => 'driver',
            'status' => 'pending',
        ]]);

        $this->actingAs($this->admin())
            ->post(route('admin.fleet.sync'))
            ->assertRedirect();

        $req = UserAccountRequest::where('source', 'fleet')
            ->where('external_ref', 'AR-20261212-0020')->firstOrFail();
        $this->assertSame('Btn Driver', $req->name);
        $this->assertNull($req->suggested_role);
    }

    // ------------------------------------------------------------------
    // Compatibility-review corrections
    // ------------------------------------------------------------------

    public function test_pagination_preserves_complete_query(): void
    {
        Http::fake([
            'fleet.test/*' => Http::sequence()
                ->push(['data' => [['request_number' => 'AR-1', 'status' => 'pending']], 'links' => ['next' => '?page=2']], 200)
                ->push(['data' => [['request_number' => 'AR-2', 'status' => 'pending']], 'links' => ['next' => null]], 200),
        ]);

        $rows = app(FleetApiService::class)->fetchAccountRequests('pending');

        $this->assertCount(2, $rows);
        // Recorded requests expose the query string via data(), not url().
        $urls = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->url().'?'.http_build_query($pair[0]->data()))
            ->all();
        $this->assertStringContainsString('status=pending', $urls[0]);
        $this->assertStringContainsString('page=2', $urls[1]);
        $this->assertStringContainsString('status=pending', $urls[1]);
    }

    public function test_pagination_refuses_off_origin_next_link_and_never_sends_key_there(): void
    {
        Http::fake([
            'fleet.test/*' => Http::sequence()
                ->push(['data' => [['id' => 'LOG2-1']], 'links' => ['next' => 'https://evil.test/api/v1/integrations/admin/users?page=2']], 200),
        ]);

        try {
            app(FleetApiService::class)->fetchUsers();
            $this->fail('Expected an off-origin pagination refusal.');
        } catch (FleetApiException $e) {
            $this->assertTrue($e->terminal);
            $this->assertStringContainsString('outside the configured Fleet origin', $e->getMessage());
        }

        $evilCalls = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'evil.test'))
            ->count();
        $this->assertSame(0, $evilCalls);
    }

    public function test_redirects_are_refused_and_the_key_is_not_forwarded(): void
    {
        Http::fake([
            'fleet.test/*' => Http::response([], 302, ['Location' => 'https://evil.test/steal']),
        ]);

        try {
            app(FleetApiService::class)->createUser(['sas_user_id' => 'HIMS-1', 'email' => 'a@fleet.test']);
            $this->fail('Expected a redirect refusal.');
        } catch (FleetApiException $e) {
            $this->assertTrue($e->terminal);
            $this->assertStringContainsString('redirect refused', $e->getMessage());
        }

        $evilCalls = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'evil.test'))
            ->count();
        $this->assertSame(0, $evilCalls);
        $this->assertSame(1, $this->fleetCalls());
    }

    public function test_repush_preserves_original_approval_correlation(): void
    {
        $this->fakeFleet();
        $admin = $this->admin();
        $user = User::factory()->create(['role' => 'Data Analyst', 'status' => 'Active']);
        $request = $this->fleetRequest('juan.fl@example.test', 'dispatcher');
        $request->forceFill([
            'converted_user_id' => $user->id,
            'status' => UserAccountRequest::STATUS_CONVERTED,
            'reviewed_by' => $admin->id,
        ])->save();

        $this->artisan('fleet:repush', ['user' => $user->id, '--event' => 'created'])->assertExitCode(0);

        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && str_ends_with($r->url(), '/users')
            && $r['role'] === 'dispatcher'
            && $r['request_id'] === 'AR-20261212-0001'
            && $r['reviewed_by_name'] === $admin->name);
    }

    public function test_roster_pull_skips_email_already_pending_from_the_queue(): void
    {
        $this->fleetRequest('juan@fleet.test', 'dispatcher');
        $this->fakeFleet(200, $this->fleetRoster());

        $this->artisan('fleet:sync-users')->assertExitCode(0);

        $this->assertSame(1, UserAccountRequest::where('email', 'juan@fleet.test')->count());
    }

    public function test_roster_pull_skips_emp_id_already_in_hims(): void
    {
        User::factory()->create(['emp_id' => 'EMP-FL-007']);
        $this->fakeFleet(200, $this->fleetRoster());

        $this->artisan('fleet:sync-users')->assertExitCode(0);

        $this->assertSame(0, UserAccountRequest::where('email', 'juan@fleet.test')->count());
    }

    public function test_profile_update_patches_linked_account_identity_only(): void
    {
        $this->fakeFleet();
        $admin = $this->admin();
        $user = User::factory()->create([
            'name' => 'Juan Dela Cruz', 'role' => 'Data Analyst', 'status' => 'Active',
            'emp_id' => 'EMP-FL-001', 'department' => 'Fleet Operations',
        ]);
        $user->forceFill(['fleet_user_id' => 'LOG2-77'])->save();
        $request = $this->fleetRequest('juan.fl@example.test', 'dispatcher');
        $request->forceFill(['converted_user_id' => $user->id, 'status' => UserAccountRequest::STATUS_CONVERTED])->save();

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'Juan Renamed',
            'email' => $user->email,
            'emp_id' => 'EMP-FL-001',
            'department' => 'Fleet Operations',
            'role' => 'Data Analyst',
        ])->assertRedirect();

        Http::assertSent(fn ($r) => $r->method() === 'PATCH'
            && str_ends_with($r->url(), '/users/LOG2-77')
            && $r['name'] === 'Juan Renamed'
            && $r['role'] === 'dispatcher'
            && ! isset($r['status'])
            && ! isset($r['active']));
    }

    public function test_failed_reject_callback_is_flagged_and_recoverable(): void
    {
        Http::fake([
            'fleet.test/*' => Http::sequence()->push([], 500)->push([], 200),
        ]);
        $admin = $this->admin();
        $request = $this->fleetRequest('dismiss.fl@example.test', 'driver');

        $this->actingAs($admin)
            ->post(route('admin.account-requests.dismiss', $request), ['reason' => 'Duplicate request'])
            ->assertRedirect();

        $request = $request->fresh();
        $this->assertSame(UserAccountRequest::STATUS_DISMISSED, $request->status);
        $this->assertTrue($request->payload['fleet_reject_pending'] ?? false);

        $this->artisan('fleet:retry-rejects')->assertExitCode(0);

        $this->assertEmpty($request->fresh()->payload['fleet_reject_pending'] ?? null);
        $rejectCalls = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/reject'))
            ->count();
        $this->assertSame(2, $rejectCalls);
    }
}
