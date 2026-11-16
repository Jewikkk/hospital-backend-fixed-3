<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Token-API counterparts of the Users & Roles web console: role catalog,
 * user list/show/create/update and account locking. Every endpoint sits
 * behind `module:admin`, which per the Role Permission Matrix means only
 * System Administrator gets through — that gate is asserted here too.
 */
class UsersRolesApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // PasswordPolicy's breached-password check calls an external API.
        // Fake it so these tests never touch the network.
        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
        ]);
    }

    // ------------------------------------------------------------------
    // Access control
    // ------------------------------------------------------------------

    public function test_endpoints_require_a_token(): void
    {
        $this->getJson('/api/admin/roles')->assertUnauthorized();
        $this->getJson('/api/admin/users')->assertUnauthorized();
    }

    public function test_locked_and_pending_accounts_are_blocked(): void
    {
        $locked = User::factory()->create();
        $locked->forceFill(['role' => 'System Administrator', 'status' => 'Locked'])->save();
        $pending = User::factory()->create();
        $pending->forceFill(['role' => 'System Administrator', 'status' => 'Pending'])->save();

        $this->withHeader('Authorization', 'Bearer '.$locked->createToken('t')->plainTextToken)
            ->getJson('/api/admin/users')
            ->assertForbidden();

        $this->withHeader('Authorization', 'Bearer '.$pending->createToken('t')->plainTextToken)
            ->getJson('/api/admin/users')
            ->assertForbidden();
    }

    public function test_roles_without_admin_access_are_forbidden(): void
    {
        // Nurse has full EMR access but 'none' for the admin module.
        $nurse = User::factory()->create();
        $nurse->forceFill(['role' => 'Nurse', 'status' => 'Active'])->save();

        $headers = ['Authorization' => 'Bearer '.$nurse->createToken('t')->plainTextToken];

        $this->getJson('/api/admin/roles', $headers)->assertForbidden();
        $this->getJson('/api/admin/users', $headers)->assertForbidden();
        $this->postJson('/api/admin/users', [], $headers)->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Role catalog
    // ------------------------------------------------------------------

    public function test_roles_endpoint_returns_the_full_permission_matrix(): void
    {
        $admin = $this->admin();

        $response = $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->getJson('/api/admin/roles')
            ->assertOk();

        // The 10 assignable roles plus the 'Unassigned' marker role that
        // self-registration starts with.
        $roles = collect($response->json('data'));
        $this->assertCount(11, $roles);

        $sysadmin = $roles->firstWhere('role', 'System Administrator');
        $this->assertSame('full', $sysadmin['permissions']['admin']);
        $this->assertSame('super_admin', $sysadmin['user_type']);
        $this->assertTrue($sysadmin['assignable']);

        $unassigned = $roles->firstWhere('role', 'Unassigned');
        $this->assertFalse($unassigned['assignable']);
        $this->assertNull($unassigned['user_type']);

        $this->assertSame('doctor', $roles->firstWhere('role', 'Physician')['user_type']);
    }

    // ------------------------------------------------------------------
    // Listing and show
    // ------------------------------------------------------------------

    public function test_users_can_be_listed_and_filtered(): void
    {
        $admin = $this->admin();
        $nurse = $this->staff('Nurse');
        $physician = $this->staff('Physician');
        $locked = $this->staff('Data Analyst');
        $locked->forceFill(['status' => 'Locked'])->save();

        $headers = ['Authorization' => 'Bearer '.$admin->createToken('t')->plainTextToken];

        $this->getJson('/api/admin/users', $headers)->assertOk()
            ->assertJsonCount(4, 'data');

        $this->getJson('/api/admin/users?status=Locked', $headers)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $locked->id);

        $this->getJson('/api/admin/users?role=Physician', $headers)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $physician->id);

        $this->getJson('/api/admin/users?user_type=doctor', $headers)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $physician->id);

        $this->getJson('/api/admin/users?search='.urlencode($nurse->email), $headers)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $nurse->id);
    }

    public function test_show_returns_the_user_with_their_permission_matrix_row(): void
    {
        $admin = $this->admin();
        $nurse = $this->staff('Nurse');

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->getJson('/api/admin/users/'.$nurse->id)
            ->assertOk()
            ->assertJsonPath('data.role', 'Nurse')
            ->assertJsonPath('data.permissions.emr', 'full')
            ->assertJsonPath('data.permissions.billing', 'read')
            // Sensitive attributes never leave the model.
            ->assertJsonMissing(['password' => 'anything'])
            ->assertJsonMissing(['two_factor_secret' => 'anything']);
    }

    // ------------------------------------------------------------------
    // Create
    // ------------------------------------------------------------------

    public function test_a_system_administrator_can_create_a_user_via_the_api(): void
    {
        $admin = $this->admin();

        $response = $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->postJson('/api/admin/users', [
                'name' => 'Integration Nurse',
                'email' => 'integration.nurse@example.test',
                'emp_id' => 'EMP-8001',
                'department' => 'Nursing',
                'role' => 'Physician',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'Physician')
            ->assertJsonPath('data.status', 'Active')
            ->assertJsonPath('data.user_type', 'doctor')
            ->assertJsonPath('data.permissions.emr', 'full');

        $this->assertDatabaseHas('users', [
            'email' => 'integration.nurse@example.test',
            'emp_id' => 'EMP-8001',
            'role' => 'Physician',
            'status' => 'Active',
            'user_type' => 'doctor',
        ]);

        // Audit trail records the API actor, same as the web console.
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Created user account for Integration Nurse (Physician) via API',
            'user_id' => $admin->id,
            'status' => 'Success',
        ]);

        $this->assertNotNull($response->json('data.email_verified_at'));
    }

    public function test_create_rejects_duplicates_unknown_roles_and_weak_passwords(): void
    {
        $admin = $this->admin();
        $existing = $this->staff('Nurse');
        $headers = ['Authorization' => 'Bearer '.$admin->createToken('t')->plainTextToken];

        $payload = fn (array $overrides = []) => array_merge([
            'name' => 'Dup Check',
            'email' => 'dup.check@example.test',
            'emp_id' => 'EMP-9001',
            'department' => 'IT',
            'role' => 'Nurse',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ], $overrides);

        $this->postJson('/api/admin/users', $payload(['email' => $existing->email]), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/admin/users', $payload(['emp_id' => $existing->emp_id]), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('emp_id');

        $this->postJson('/api/admin/users', $payload(['role' => 'Supreme Overlord']), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->postJson('/api/admin/users', $payload(['password' => 'weak', 'password_confirmation' => 'weak']), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        // Nothing was created by the rejected attempts.
        $this->assertDatabaseMissing('users', ['email' => 'dup.check@example.test']);
    }

    /**
     * Regression: the web Add User screen used to 500 with a
     * MassAssignmentException — email_verified_at was passed through
     * User::create() but is deliberately not mass-assignable on User.
     * The API caught it; this keeps the web path covered too.
     */
    public function test_the_web_add_user_screen_can_still_create_accounts(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Web Console Nurse',
                'email' => 'web.console.nurse@example.test',
                'emp_id' => 'EMP-7101',
                'department' => 'Nursing',
                'role' => 'Nurse',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('users', [
            'email' => 'web.console.nurse@example.test',
            'role' => 'Nurse',
            'status' => 'Active',
            'user_type' => 'staff',
        ]);
        $this->assertNotNull(
            User::where('email', 'web.console.nurse@example.test')->value('email_verified_at')
        );
    }

    // ------------------------------------------------------------------
    // Update
    // ------------------------------------------------------------------
    public function test_update_changes_role_and_derives_user_type(): void
    {
        $admin = $this->admin();
        $nurse = $this->staff('Nurse');
        $nurse->forceFill(['emp_id' => 'EMP-UPD-1'])->save();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->patchJson('/api/admin/users/'.$nurse->id, [
                'name' => $nurse->name,
                'email' => $nurse->email,
                'emp_id' => $nurse->emp_id,
                'department' => 'Emergency',
                'role' => 'Physician',
            ])
            ->assertOk()
            ->assertJsonPath('data.role', 'Physician')
            ->assertJsonPath('data.user_type', 'doctor')
            ->assertJsonPath('data.department', 'Emergency');

        $this->assertDatabaseHas('users', ['id' => $nurse->id, 'role' => 'Physician', 'user_type' => 'doctor']);
    }

    public function test_update_also_accepts_put(): void
    {
        $admin = $this->admin();
        $nurse = $this->staff('Nurse');
        $nurse->forceFill(['emp_id' => 'EMP-UPD-2'])->save();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->putJson('/api/admin/users/'.$nurse->id, [
                'name' => $nurse->name,
                'email' => $nurse->email,
                'emp_id' => $nurse->emp_id,
                'department' => $nurse->department,
                'role' => 'Physician',
            ])
            ->assertOk()
            ->assertJsonPath('data.role', 'Physician');
    }

    public function test_the_last_system_administrator_cannot_be_demoted(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['emp_id' => 'EMP-ADM-1'])->save();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->patchJson('/api/admin/users/'.$admin->id, [
                'name' => $admin->name,
                'email' => $admin->email,
                'emp_id' => $admin->emp_id,
                'department' => $admin->department,
                'role' => 'Nurse',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'System Administrator']);
    }

    // ------------------------------------------------------------------
    // Locking
    // ------------------------------------------------------------------

    public function test_toggle_lock_flips_active_and_locked(): void
    {
        $admin = $this->admin();
        $analyst = $this->staff('Data Analyst');
        $headers = ['Authorization' => 'Bearer '.$admin->createToken('t')->plainTextToken];

        $this->patchJson('/api/admin/users/'.$analyst->id.'/toggle-lock', [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'Locked');
        $this->assertDatabaseHas('users', ['id' => $analyst->id, 'status' => 'Locked']);

        $this->patchJson('/api/admin/users/'.$analyst->id.'/toggle-lock', [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'Active');
        $this->assertDatabaseHas('users', ['id' => $analyst->id, 'status' => 'Active']);

        // Locking lands in the audit trail at Warning severity.
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Locked user account '.$analyst->name.' via API',
            'severity' => 'Warning',
            'user_id' => $admin->id,
        ]);
    }

    public function test_you_cannot_lock_your_own_account(): void
    {
        $admin = $this->admin();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->patchJson('/api/admin/users/'.$admin->id.'/toggle-lock')
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'status' => 'Active']);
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

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }
}
