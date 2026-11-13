<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\User;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Back-button privacy after logout.
 *
 * Logout destroys the server session, but a browser that was allowed to
 * store the last panel would re-render it on Back without any request
 * reaching the server, so the login redirect never fires. Three layers
 * close the gap and are asserted here:
 *  - SecurityHeaders marks every web + API response no-store;
 *  - both logouts send Clear-Site-Data: "cache" (Chrome/Edge/Firefox);
 *  - app/portal layouts ship session-guard.js, which reloads pages the
 *    back/forward cache restores (Chrome 117+ / Safari edge cases).
 * Streaming downloads that set their own no-store policy are untouched
 * and covered by BackupDownloadTest.
 */
class CachePolicyTest extends TestCase
{
    use RefreshDatabase;

    private function makeStaff(string $role = 'Nurse'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active', 'department' => 'IT'])->save();

        return $user->fresh();
    }

    private function makePortalAccount(): PatientAccount
    {
        $patient = Patient::create([
            'patient_no' => 'P-PT-'.uniqid(),
            'first_name' => 'Portal',
            'last_name' => 'Patient',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);

        $account = PatientAccount::create([
            'name' => 'Portal Patient',
            'email' => 'cache-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $account->forceFill([
            'patient_id' => $patient->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ])->save();

        return $account->refresh();
    }

    public function test_login_page_is_never_storable(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', (string) $response->headers->get('Pragma'));
    }

    public function test_authenticated_staff_page_is_never_storable(): void
    {
        $user = $this->makeStaff();
        // Enroll MFA so dashboard enforcement does not redirect.
        MfaService::enableTotp($user->fresh(), TotpService::generateSecret());
        $user = $user->fresh();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', (string) $response->headers->get('Pragma'));
        // The bfcache reload guard ships with every staff page.
        $response->assertSee('assets/js/session-guard.js', false);
    }

    public function test_api_responses_are_never_storable(): void
    {
        // PHI-bearing JSON responses go back through the SecurityHeaders
        // middleware appended to the api group. (Bare 401s are rendered
        // by the exception handler before group middleware returns, and
        // carry no patient data.)
        $admin = $this->makeStaff('System Administrator');
        $token = $admin->createToken('cache-policy-test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/emr/patients');

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_staff_logout_clears_the_origin_cache(): void
    {
        $user = $this->makeStaff();

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect('/');
        $this->assertSame('"cache"', (string) $response->headers->get('Clear-Site-Data'));
        $this->assertGuest();
    }

    public function test_portal_logout_clears_the_origin_cache(): void
    {
        $account = $this->makePortalAccount();

        $response = $this->actingAs($account, 'patient')->post(route('portal.logout'));

        $response->assertRedirect(route('portal.login'));
        $this->assertSame('"cache"', (string) $response->headers->get('Clear-Site-Data'));
        $this->assertGuest('patient');
    }

    public function test_portal_layout_loads_the_session_guard(): void
    {
        $account = $this->makePortalAccount();

        $this->actingAs($account, 'patient')
            ->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee('assets/js/session-guard.js', false);
    }
}
