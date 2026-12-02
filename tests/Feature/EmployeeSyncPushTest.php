<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * HR1 → HIMS employee push (POST /api/employees/sync): shared-key
 * machine-to-machine auth, pending-request creation, idempotent replay.
 *
 * The security contract asserted here: the shared integration key gates
 * everything — without it the endpoint answers 401/503 and no rows are
 * written — and even a valid key can only create pending account requests,
 * never users.
 */
class EmployeeSyncPushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('corehr.sync.inbound_key', 'test-integration-key');

        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
        ]);
    }

    public function test_push_requires_the_integration_key(): void
    {
        $this->postJson('/api/employees/sync', $this->roster())->assertUnauthorized();

        $this->withHeader('x-api-key', 'wrong-key')
            ->postJson('/api/employees/sync', $this->roster())
            ->assertUnauthorized();

        $this->assertSame(0, UserAccountRequest::count());
    }

    public function test_returns_503_when_not_configured(): void
    {
        Config::set('corehr.sync.inbound_key', '');

        $this->withHeader('x-api-key', 'test-integration-key')
            ->postJson('/api/employees/sync', $this->roster())
            ->assertStatus(503);

        $this->assertSame(0, UserAccountRequest::count());
    }

    public function test_push_creates_pending_requests(): void
    {
        $response = $this->withHeader('x-api-key', 'test-integration-key')
            ->postJson('/api/employees/sync', $this->roster());

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('received', 2)
            ->assertJsonPath('created', 2);

        $requests = UserAccountRequest::orderBy('external_ref')->get();

        $this->assertCount(2, $requests);
        $this->assertSame(['HR1-1001', 'HR1-1002'], $requests->pluck('external_ref')->all());
        $this->assertSame(['corehr', 'corehr'], $requests->pluck('source')->all());
        $this->assertSame(['USR-1001', 'USR-1002'], $requests->pluck('emp_id')->all());
        $this->assertSame('Juan Dela Cruz', $requests->firstWhere('external_ref', 'HR1-1001')->name);
        $this->assertSame('HR Administration', $requests->firstWhere('external_ref', 'HR1-1001')->department);
        // Department falls back to 'General' when HR1 sends none.
        $this->assertSame('General', $requests->firstWhere('external_ref', 'HR1-1002')->department);
        $this->assertSame('Maria Santos Reyes', $requests->firstWhere('external_ref', 'HR1-1002')->name);
    }

    public function test_bearer_header_is_accepted_too(): void
    {
        $this->withHeader('Authorization', 'Bearer test-integration-key')
            ->postJson('/api/employees/sync', $this->roster())
            ->assertOk()
            ->assertJsonPath('created', 2);
    }

    public function test_replay_is_idempotent(): void
    {
        $headers = ['x-api-key' => 'test-integration-key'];

        $this->withHeaders($headers)->postJson('/api/employees/sync', $this->roster())->assertOk();
        $response = $this->withHeaders($headers)->postJson('/api/employees/sync', $this->roster());

        $response->assertOk()->assertJsonPath('created', 0)->assertJsonPath('already_received', 2);
        $this->assertSame(2, UserAccountRequest::count());
    }

    public function test_employee_whose_email_is_already_a_user_is_skipped(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['email' => 'juan@example.test', 'role' => 'Nurse', 'status' => 'Active'])->save();

        $response = $this->withHeader('x-api-key', 'test-integration-key')
            ->postJson('/api/employees/sync', $this->roster());

        $response->assertOk()
            ->assertJsonPath('created', 1)
            ->assertJsonPath('skipped_existing_user', 1);

        $this->assertSame(1, UserAccountRequest::count());
    }

    public function test_employees_not_active_in_hr1_are_rejected(): void
    {
        $roster = $this->roster();
        $roster['data'][0]['status'] = 'inactive';

        $response = $this->withHeader('x-api-key', 'test-integration-key')
            ->postJson('/api/employees/sync', $roster);

        $response->assertOk()
            ->assertJsonPath('created', 1)
            ->assertJsonCount(1, 'rejected');

        $this->assertSame(0, UserAccountRequest::where('external_ref', 'HR1-1001')->count());
    }

    public function test_payload_is_stored_verbatim(): void
    {
        $this->withHeader('x-api-key', 'test-integration-key')
            ->postJson('/api/employees/sync', $this->roster())
            ->assertOk();

        $request = UserAccountRequest::firstOrFail();
        $this->assertSame('USR-1001', $request->payload['employeeId']);
        $this->assertSame('2024-06-03', $request->payload['hireDate']);
    }

    public function test_malformed_body_is_rejected(): void
    {
        $this->withHeader('x-api-key', 'test-integration-key')
            ->postJson('/api/employees/sync', ['data' => [['employeeId' => 'USR-1']]])
            ->assertUnprocessable();

        $this->assertSame(0, UserAccountRequest::count());
    }

    // ------------------------------------------------------------------

    private function roster(): array
    {
        return [
            'source' => 'HIMS',
            'system' => 'HR1',
            'sentAt' => '2026-11-18T18:54:17+08:00',
            'count' => 2,
            'meta' => ['source' => 'HIMS', 'system' => 'HR1'],
            'data' => [
                [
                    'employeeId' => 'USR-1001',
                    'firstName' => 'Juan',
                    'lastName' => 'Dela Cruz',
                    'middleName' => null,
                    'suffix' => null,
                    'employmentType' => 'Full-time',
                    'employmentStatus' => 'Regular',
                    'email' => 'juan@example.test',
                    'department' => 'HR Administration',
                    'position' => 'HR Officer',
                    'status' => 'active',
                    'hireDate' => '2024-06-03',
                    'updatedAt' => '2026-11-18 18:22:46',
                ],
                [
                    'employeeId' => 'USR-1002',
                    'firstName' => 'Maria',
                    'lastName' => 'Reyes',
                    'middleName' => 'Santos',
                    'suffix' => null,
                    'employmentType' => 'Contractual',
                    'employmentStatus' => 'Contractual',
                    'email' => 'maria@example.test',
                    'department' => null,
                    'position' => null,
                    'status' => 'active',
                    'hireDate' => '2025-08-18',
                    'updatedAt' => '2026-11-18 18:22:46',
                ],
            ],
        ];
    }
}
