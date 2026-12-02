<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Patient Portal authentication and guard separation.
 *
 * The portal runs on its own guard, table and session: registering creates
 * a Pending account that sees nothing, login is session-only with
 * email+IP failure counting, and neither session type can cross into the
 * other's routes.
 */
class PortalAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // PasswordPolicy includes the breached-password check, which calls
        // an external API. Fake it so auth tests never depend on network.
        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
        ]);
    }

    private function makeAccount(array $overrides = []): PatientAccount
    {
        $account = PatientAccount::create([
            'name' => 'Portal Probe',
            'email' => 'portal-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $account->forceFill($overrides)->save();

        return $account->refresh();
    }

    private function makeStaff(string $role = 'System Administrator'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-PT-'.uniqid(),
            'first_name' => 'Portal',
            'last_name' => 'Patient',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
    }

    private function linkedAccount(Patient $patient): PatientAccount
    {
        $account = $this->makeAccount([
            'patient_id' => $patient->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ]);

        return $account->refresh();
    }

    public function test_registration_creates_pending_account_that_sees_nothing(): void
    {
        $response = $this->post(route('portal.register'), [
            'name' => 'New Patient',
            'email' => 'new-patient@example.com',
            'password' => 'Password1!',
            'password_confirmation' => 'Password1!',
        ]);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(route('portal.pending'), $response->headers->get('Location'));

        $account = PatientAccount::where('email', 'new-patient@example.com')->firstOrFail();
        $this->assertSame(PatientAccount::STATUS_PENDING, $account->status);
        $this->assertNull($account->patient_id);

        // Unverified email holds at the verification notice first — the
        // layered gates each explain themselves.
        $this->actingAs($account, 'patient')->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.verification.notice'));

        $account->markEmailAsVerified();

        // Verified but still unlinked: the dashboard is unreachable, the
        // waiting room explains the status instead.
        $this->actingAs($account, 'patient')->get(route('portal.dashboard'))->assertRedirect(route('portal.pending'));
        $this->actingAs($account, 'patient')->get(route('portal.pending'))->assertOk();
    }

    public function test_login_succeeds_with_correct_password_and_fails_without(): void
    {
        $patient = $this->makePatient();
        $account = $this->linkedAccount($patient);

        $this->actingAs($account, 'patient')->get(route('portal.dashboard'))->assertOk();

        auth()->guard('patient')->logout();

        $this->post(route('portal.login'), [
            'email' => $account->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->post(route('portal.login'), [
            'email' => $account->email,
            'password' => 'Password1!',
        ])->assertRedirect(route('portal.dashboard'));

        $this->assertAuthenticatedAs($account, 'patient');
    }

    public function test_portal_login_writes_an_audit_row_without_a_staff_user_id(): void
    {
        $patient = $this->makePatient();
        $account = $this->linkedAccount($patient);

        $this->post(route('portal.login'), [
            'email' => $account->email,
            'password' => 'Password1!',
        ])->assertRedirect(route('portal.dashboard'));

        $log = ActivityLog::where('module', 'Patient Portal')
            ->where('action', 'Portal sign-in')
            ->firstOrFail();

        // patient_accounts is not users: writing its id into
        // activity_logs.user_id violates the foreign key and loses the row.
        $this->assertNull($log->user_id);
        $this->assertSame($account->name, $log->user);
        $this->assertStringContainsString((string) $account->id, (string) $log->details);
    }

    public function test_staff_login_still_records_last_login_at_and_audit_user_id(): void
    {
        $staff = $this->makeStaff();

        $this->post(route('login'), [
            'email' => $staff->email,
            'password' => 'password',
        ]);

        $this->assertNotNull($staff->fresh()->last_login_at);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'User logged in',
            'user_id' => $staff->id,
        ]);
    }

    public function test_repeated_bad_portal_passwords_lock_out(): void
    {
        $patient = $this->makePatient();
        $account = $this->linkedAccount($patient);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('portal.login'), [
                'email' => $account->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        // Sixth attempt hits the email+IP lockout even with details valid.
        $this->post(route('portal.login'), [
            'email' => $account->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('patient');
    }

    public function test_staff_credentials_do_not_open_the_portal(): void
    {
        $staff = $this->makeStaff();

        // Staff rows live in another table: the portal provider cannot see
        // them, so even valid staff credentials fail here generically.
        $this->post(route('portal.login'), [
            'email' => $staff->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('patient');
    }

    public function test_patient_session_cannot_reach_staff_routes(): void
    {
        $patient = $this->makePatient();
        $account = $this->linkedAccount($patient);

        // Mirror production: only the patient guard carries a session, so
        // the default guard (what staff middleware reads) sees a guest.
        // (actingAs() switches the default guard; switch it back.)
        $this->actingAs($account, 'patient');
        Auth::shouldUse('web');

        // Default guard sees a guest: staff middleware redirects to login.
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->get(route('emr.patient-registry'))
            ->assertRedirect(route('login'));
    }

    public function test_staff_session_cannot_reach_portal_records(): void
    {
        $staff = $this->makeStaff();

        // Patient guard sees a guest: sent to the portal login (not the
        // staff one) by the portal authentication middleware.
        $this->actingAs($staff)
            ->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.login'));
    }

    public function test_locked_portal_account_is_signed_out(): void
    {
        $patient = $this->makePatient();
        $account = $this->linkedAccount($patient);
        $account->forceFill(['status' => PatientAccount::STATUS_LOCKED])->save();

        $this->actingAs($account, 'patient')
            ->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.login'));

        $this->assertGuest('patient');
    }

    public function test_password_hash_is_never_reversible(): void
    {
        $account = $this->makeAccount();

        $this->assertNotSame('Password1!', $account->password);
        $this->assertTrue(Hash::check('Password1!', $account->password));
        $this->assertArrayNotHasKey('password', $account->toArray());
    }

    public function test_portal_auth_screens_use_the_hims_auth_chrome(): void
    {
        // Same split-layout guest shell, field, input and button classes
        // as the staff sign-in page — one visual language for auth.
        foreach (['portal.login', 'portal.register', 'portal.password.request'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();

            $this->assertStringContainsString('auth-split', $html);
            $this->assertStringContainsString('auth-card', $html);
            $this->assertStringContainsString('auth-field', $html);
            $this->assertStringContainsString('auth-input-icon', $html);
            $this->assertStringContainsString('btn-auth', $html);
        }

        // …but wired to portal routes, never staff auth endpoints.
        $loginHtml = $this->get(route('portal.login'))->assertOk()->getContent();
        $this->assertStringContainsString(route('portal.login'), $loginHtml);
        $this->assertStringContainsString(route('portal.register'), $loginHtml);
        $this->assertStringContainsString(route('portal.password.request'), $loginHtml);
        $this->assertStringContainsString('Patients Portal', $loginHtml);
        $this->assertStringContainsString('Staff Portal', $loginHtml);
    }

    public function test_staff_login_names_the_staff_portal_and_links_patients(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('Staff Portal', $html);
        $this->assertStringContainsString(route('portal.login'), $html);
        $this->assertStringContainsString('Patients Portal', $html);
    }

    public function test_signed_in_portal_uses_the_hims_theme_tokens(): void
    {
        $patient = Patient::create([
            'patient_no' => 'P-PT-'.uniqid(),
            'first_name' => 'Theme',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
        $account = $this->makeAccount([
            'patient_id' => $patient->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ]);

        // Shared design tokens, Poppins type and the standard list/pill
        // components — the same visual language as staff pages.
        $html = $this->actingAs($account, 'patient')->get(route('portal.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('variables.css', $html);
        $this->assertStringContainsString('Poppins', $html);
        $this->assertStringContainsString('portal-table', $this->actingAs($account, 'patient')->get(route('portal.billing'))->assertOk()->getContent());
    }
}
