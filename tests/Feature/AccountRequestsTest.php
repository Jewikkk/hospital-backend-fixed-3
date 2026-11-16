<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Partner account-creation requests (SPRS / IBMS): token-API ingest,
 * the Users & Roles sidebar notification card, the Review & Create
 * conversion and the dismiss path.
 *
 * The security contract asserted here: an ingest-only machine token can
 * PUSH data, but only a System Administrator can turn a request into an
 * account (via the web Add User form) or dismiss it.
 */
class AccountRequestsTest extends TestCase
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
    // Ingest (token API)
    // ------------------------------------------------------------------

    public function test_ingest_requires_a_token(): void
    {
        $this->postJson('/api/account-requests', $this->payload())
            ->assertUnauthorized();

        $this->assertSame(0, UserAccountRequest::count());
    }

    public function test_ingest_requires_the_ingest_ability(): void
    {
        // A token that is authenticated but lacks the specific ability —
        // even a System Administrator's full-access token — gets rejected.
        $admin = $this->admin();

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t', ['admin-full'])->plainTextToken)
            ->postJson('/api/account-requests', $this->payload())
            ->assertForbidden();

        // A machine token created without the ingest ability too.
        $service = $this->machine();
        $this->withHeader('Authorization', 'Bearer '.$service->createToken('t', ['something:else'])->plainTextToken)
            ->postJson('/api/account-requests', $this->payload())
            ->assertForbidden();

        $this->assertSame(0, UserAccountRequest::count());
    }

    public function test_a_partner_token_can_push_an_account_request(): void
    {
        $service = $this->machine();
        $headers = ['Authorization' => 'Bearer '.$service->createToken('partner', [UserAccountRequest::ABILITY_INGEST])->plainTextToken];

        $response = $this->postJson('/api/account-requests', $this->payload([
            'external_ref' => 'SPRS-REQ-0007',
            'suggested_role' => 'Nurse',
            'payload' => ['source_system' => 'SPRS', 'issued_by' => 'hr.officer@sprs.local'],
        ]), $headers)
            ->assertCreated()
            ->assertJsonPath('data.source', 'sprs')
            ->assertJsonPath('data.external_ref', 'SPRS-REQ-0007')
            ->assertJsonPath('data.name', 'Maria From SPRS')
            ->assertJsonPath('data.email', 'maria.from.sprs@example.test')
            ->assertJsonPath('data.emp_id', 'EMP-SPRS-001')
            ->assertJsonPath('data.department', 'Nursing')
            ->assertJsonPath('data.suggested_role', 'Nurse')
            ->assertJsonPath('data.status', 'Pending')
            ->assertJsonPath('data.converted_user_id', null);

        $request = UserAccountRequest::firstOrFail();
        $this->assertSame('Pending', $request->status);
        // Verbatim payload is kept for review, exactly as received.
        $this->assertSame(
            ['source_system' => 'SPRS', 'issued_by' => 'hr.officer@sprs.local'],
            $request->payload
        );

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Account creation request received from sprs',
            'user_id' => $service->id,
            'status' => 'Success',
        ]);

        // The ingest response never leaks the verbatim payload.
        $this->assertArrayNotHasKey('payload', $response->json('data'));
    }

    public function test_ingest_is_idempotent_per_source_and_external_ref(): void
    {
        $service = $this->machine();
        $headers = ['Authorization' => 'Bearer '.$service->createToken('partner', [UserAccountRequest::ABILITY_INGEST])->plainTextToken];

        $first = $this->postJson('/api/account-requests', $this->payload([
            'external_ref' => 'IBMS-REQ-0001',
        ]), $headers)->assertCreated();

        // A retry with the same (source, external_ref) returns the SAME
        // request instead of creating a duplicate row.
        $second = $this->postJson('/api/account-requests', $this->payload([
            'external_ref' => 'IBMS-REQ-0001',
            'name' => 'Renamed On Retry', // ignored — original wins
        ]), $headers)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, UserAccountRequest::count());
        $this->assertSame('Maria From SPRS', UserAccountRequest::first()->name);

        // The same external_ref from the OTHER source is a distinct request.
        $this->postJson('/api/account-requests', $this->payload([
            'source' => 'ibms',
            'external_ref' => 'SPRS-REQ-0007',
            'email' => 'ibms.person@example.test',
            'emp_id' => 'EMP-IBMS-001',
        ]), $headers)->assertCreated();

        $this->assertSame(2, UserAccountRequest::count());
    }

    public function test_ingest_validates_source_role_and_fields(): void
    {
        $service = $this->machine();
        $headers = ['Authorization' => 'Bearer '.$service->createToken('partner', [UserAccountRequest::ABILITY_INGEST])->plainTextToken];

        // Only the two fixed partner sources are allowed.
        $this->postJson('/api/account-requests', $this->payload(['source' => 'hrms']), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('source');

        // suggested_role must be an assignable role (Unassigned excluded).
        $this->postJson('/api/account-requests', $this->payload(['suggested_role' => 'Unassigned']), $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('suggested_role');

        $this->postJson('/api/account-requests', ['source' => 'sprs', 'email' => 'not-an-email'], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'emp_id', 'department']);

        $this->assertSame(0, UserAccountRequest::count());
    }

    /**
     * The core security property of the design: the machine token can
     * reach the ingest endpoint but has NO module access, so it can never
     * create, update or lock user accounts through the API.
     */
    public function test_the_ingest_token_cannot_manage_users(): void
    {
        $service = $this->machine();
        $headers = ['Authorization' => 'Bearer '.$service->createToken('partner', [UserAccountRequest::ABILITY_INGEST])->plainTextToken];

        $this->getJson('/api/admin/users', $headers)->assertForbidden();
        $this->postJson('/api/admin/users', $this->payload(), $headers)->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Users & Roles page (web)
    // ------------------------------------------------------------------

    public function test_the_users_roles_page_shows_pending_requests_in_the_sidebar_card(): void
    {
        $admin = $this->admin();
        $request = UserAccountRequest::create($this->payload([
            'external_ref' => 'SPRS-REQ-0100',
            'suggested_role' => 'Physician',
        ]));

        $html = $this->actingAs($admin)
            ->get(route('admin.users-roles'))
            ->assertOk()
            ->getContent();

        // The card carries the data needed to create the account...
        $this->assertStringContainsString('Pending Account Requests', $html);
        $this->assertStringContainsString('Maria From SPRS', $html);
        $this->assertStringContainsString('maria.from.sprs@example.test', $html);
        $this->assertStringContainsString('EMP-SPRS-001', $html);
        $this->assertStringContainsString('SPRS', $html);
        $this->assertStringContainsString('Physician', $html);
        // ...a highlighted badge, and a prefill-enabled Review action.
        $this->assertStringContainsString('ur-requests-badge hot', $html);
        $this->assertStringContainsString('ur-request-review', $html);
        $this->assertStringContainsString('data-request-id="'.$request->id.'"', $html);
    }

    public function test_the_card_is_empty_when_no_requests_are_pending(): void
    {
        $admin = $this->admin();

        $html = $this->actingAs($admin)
            ->get(route('admin.users-roles'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('No integration requests pending', $html);
        // The list itself is empty — note the script above also mentions
        // 'ur-request-review', so the item class is the honest marker here.
        $this->assertStringNotContainsString('ur-request-item', $html);
    }

    /**
     * Review & Create: submitting the Add User form with the request id
     * creates the account AND closes the request in one transaction.
     */
    public function test_creating_the_account_marks_the_request_converted(): void
    {
        $admin = $this->admin();
        $accountRequest = UserAccountRequest::create($this->payload(['source' => 'ibms']));

        $this->actingAs($admin)
            ->post(route('admin.users.store'), array_merge([
                'name' => $accountRequest->name,
                'email' => $accountRequest->email,
                'emp_id' => $accountRequest->emp_id,
                'department' => $accountRequest->department,
                'role' => 'Nurse',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
                'account_request_id' => $accountRequest->id,
            ]))
            ->assertRedirect();

        $user = User::where('email', $accountRequest->email)->firstOrFail();
        $this->assertSame('Nurse', $user->role);
        $this->assertSame('Active', $user->status);

        $accountRequest->refresh();
        $this->assertSame(UserAccountRequest::STATUS_CONVERTED, $accountRequest->status);
        $this->assertSame($user->id, $accountRequest->converted_user_id);
        $this->assertSame($admin->id, $accountRequest->reviewed_by);
        $this->assertNotNull($accountRequest->reviewed_at);

        // The audit entry names the source, keeping the trail attributable.
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Created user account for '.$accountRequest->name.' (Nurse) from ibms account request',
            'user_id' => $admin->id,
        ]);
    }

    public function test_a_normal_add_user_entry_stays_unlinked(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Manual Entry',
                'email' => 'manual.entry@example.test',
                'emp_id' => 'EMP-MANUAL-1',
                'department' => 'IT',
                'role' => 'Data Analyst',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
            ])
            ->assertRedirect();

        $user = User::where('email', 'manual.entry@example.test')->firstOrFail();
        $this->assertSame('Active', $user->status);
        $this->assertFalse(UserAccountRequest::where('converted_user_id', $user->id)->exists());
        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'Created user account for Manual Entry (Data Analyst) from sprs account request',
        ]);
    }

    /**
     * A Converted or Dismissed request can never be linked again — its id
     * no longer passes validation, so a stale tab can't corrupt history.
     */
    public function test_a_non_pending_request_cannot_be_linked(): void
    {
        $admin = $this->admin();
        $accountRequest = UserAccountRequest::create($this->payload());
        $accountRequest->forceFill(['status' => UserAccountRequest::STATUS_DISMISSED])->save();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Latecomer Admin',
                'email' => 'latecomer@example.test',
                'emp_id' => 'EMP-LATE-1',
                'department' => 'Nursing',
                'role' => 'Nurse',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
                'account_request_id' => $accountRequest->id,
            ])
            ->assertSessionHasErrors('account_request_id');

        $this->assertNull(User::where('email', 'latecomer@example.test')->first());
        $this->assertSame(UserAccountRequest::STATUS_DISMISSED, $accountRequest->fresh()->status);
        $this->assertNull($accountRequest->fresh()->converted_user_id);
    }

    /**
     * The API counterpart of Review & Create: a System Administrator
     * creating an account via POST /api/admin/users can close the loop on
     * a partner request the same way.
     */
    public function test_api_user_creation_can_also_convert_a_request(): void
    {
        $admin = $this->admin();
        $accountRequest = UserAccountRequest::create($this->payload(['suggested_role' => 'Physician']));

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('t')->plainTextToken)
            ->postJson('/api/admin/users', [
                'name' => $accountRequest->name,
                'email' => $accountRequest->email,
                'emp_id' => $accountRequest->emp_id,
                'department' => $accountRequest->department,
                'role' => 'Physician',
                'password' => 'Str0ng!Passw0rd',
                'password_confirmation' => 'Str0ng!Passw0rd',
                'account_request_id' => $accountRequest->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'Active');

        $accountRequest->refresh();
        $this->assertSame(UserAccountRequest::STATUS_CONVERTED, $accountRequest->status);
        $this->assertNotNull($accountRequest->converted_user_id);
    }

    // ------------------------------------------------------------------
    // Dismiss (web)
    // ------------------------------------------------------------------

    public function test_dismiss_marks_the_request_dismissed(): void
    {
        $admin = $this->admin();
        $accountRequest = UserAccountRequest::create($this->payload());

        $this->actingAs($admin)
            ->post(route('admin.account-requests.dismiss', $accountRequest), [
                'reason' => 'Duplicate of an existing account',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $accountRequest->refresh();
        $this->assertSame(UserAccountRequest::STATUS_DISMISSED, $accountRequest->status);
        $this->assertSame('Duplicate of an existing account', $accountRequest->dismiss_reason);
        $this->assertSame($admin->id, $accountRequest->reviewed_by);
        $this->assertNull($accountRequest->converted_user_id);

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Dismissed account creation request from sprs for '.$accountRequest->name,
            'user_id' => $admin->id,
        ]);
    }

    public function test_only_pending_requests_can_be_dismissed(): void
    {
        $admin = $this->admin();
        $accountRequest = UserAccountRequest::create($this->payload(['source' => 'ibms']));
        $accountRequest->forceFill(['status' => UserAccountRequest::STATUS_CONVERTED])->save();

        $this->actingAs($admin)
            ->post(route('admin.account-requests.dismiss', $accountRequest))
            ->assertSessionHasErrors('account_request');

        $this->assertSame(UserAccountRequest::STATUS_CONVERTED, $accountRequest->fresh()->status);
    }

    public function test_dismiss_requires_admin_permission(): void
    {
        // Nurse lacks Administration module access entirely, so the
        // module:admin route group blocks the request before the
        // controller-level guard would.
        $nurse = $this->staff('Nurse');
        $accountRequest = UserAccountRequest::create($this->payload());

        $this->actingAs($nurse)
            ->post(route('admin.account-requests.dismiss', $accountRequest))
            ->assertForbidden();

        $this->assertSame(UserAccountRequest::STATUS_PENDING, $accountRequest->fresh()->status);
    }

    // ------------------------------------------------------------------
    // Partner token command
    // ------------------------------------------------------------------

    public function test_the_partner_token_command_mints_an_ingest_only_token(): void
    {
        $service = $this->machine();

        $this->artisan('partner:token', ['email' => $service->email])
            ->assertExitCode(0);

        $token = $service->tokens()->firstOrFail();
        $this->assertSame([UserAccountRequest::ABILITY_INGEST], $token->abilities);

        // The minting itself is auditable.
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'Minted partner ingest token for '.$service->email,
            'severity' => 'Warning',
        ]);

        // Refusals: unknown account, archived account, non-Active account.
        $this->artisan('partner:token', ['email' => 'nobody@hims.local'])->assertExitCode(1);

        $pending = User::factory()->unverified()->create();
        $pending->forceFill(['status' => 'Pending'])->save();
        $this->artisan('partner:token', ['email' => $pending->email])->assertExitCode(1);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'source' => 'sprs',
            'name' => 'Maria From SPRS',
            'email' => 'maria.from.sprs@example.test',
            'emp_id' => 'EMP-SPRS-001',
            'department' => 'Nursing',
        ], $overrides);
    }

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

    /**
     * The partner's least-privilege machine account: any Active user is
     * enough — its token's ability (not its role) unlocks ingest, and it
     * holds no module access at all.
     */
    private function machine(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Unassigned', 'status' => 'Active'])->save();

        return $user->refresh();
    }
}
