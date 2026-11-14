<?php

namespace Tests\Feature;

use App\Models\MfaEmailCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\AppearanceSettings;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountCenterTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Nurse'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active', 'department' => 'IT'])->save();

        return $user->fresh();
    }

    private function requireMfa(): void
    {
        Setting::updateOrCreate(['setting_key' => 'mfa_required_all'], ['setting_value' => '1', 'group' => 'security']);
    }

    public function test_navbar_exposes_my_account_without_sidebar_entry(): void
    {
        $user = $this->makeUser();
        // Enroll so enforcement doesn't redirect dashboard.
        MfaService::enableTotp($user->fresh(), TotpService::generateSecret());
        $user = $user->fresh();

        $resp = $this->actingAs($user)->get(route('dashboard'));
        $resp->assertOk();
        // Profile lives in the avatar dropdown only — no app-sidebar entry.
        $resp->assertDontSee('<span>My Account</span>', false);
        $resp->assertSee('profileDropdown', false);
        $resp->assertSee('My Account', false);
        $resp->assertSee(route('profile.edit', ['tab' => 'profile'], false), false);
        $resp->assertSee('Security (MFA)', false);
    }

    public function test_profile_tabs_render(): void
    {
        $user = $this->makeUser();
        MfaService::enableTotp($user->fresh(), TotpService::generateSecret());
        $user = $user->fresh();

        $this->actingAs($user)->get(route('profile.edit', ['tab' => 'profile']))
            ->assertOk()->assertSee('Profile details', false);
        $this->actingAs($user)->get(route('profile.edit', ['tab' => 'security']))
            ->assertOk()->assertSee('Recovery codes remaining', false);
        $this->actingAs($user)->get(route('profile.edit', ['tab' => 'appearance']))
            ->assertOk()->assertSee('Appearance', false)->assertSee('Theme', false);
    }

    public function test_admin_sees_both_mfa_methods(): void
    {
        $admin = $this->makeUser('System Administrator');

        $this->actingAs($admin)->get(route('profile.edit', ['tab' => 'security']))
            ->assertOk()
            ->assertSee('Choose your MFA method', false)
            ->assertSee('MFA Option 1', false)
            ->assertSee('Gmail OTP', false);
    }

    public function test_unenrolled_blocked_from_dashboard_but_allowed_profile(): void
    {
        $this->requireMfa();
        $user = $this->makeUser();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertRedirect(route('profile.edit', ['tab' => 'security']));
        $this->actingAs($user)->get(route('profile.edit', ['tab' => 'security']))->assertOk();
        $this->actingAs($user)->get(route('profile.edit', ['tab' => 'profile']))->assertOk(); // forced to security content but 200
    }

    public function test_first_login_redirects_to_mfa_setup(): void
    {
        $this->requireMfa();
        $user = $this->makeUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('profile.edit', ['tab' => 'security']));
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_appearance_prefs_save_and_override(): void
    {
        $user = $this->makeUser();
        MfaService::enableTotp($user->fresh(), TotpService::generateSecret());
        $user = $user->fresh();

        $this->actingAs($user)->patch(route('profile.appearance.update'), [
            'theme_pref' => 'Dark',
            'accent_pref' => '#2563EB',
            'font_pref' => 'Large',
            'density_pref' => 'Compact',
            'sidebar_pref' => 'Collapsed by default',
        ])->assertRedirect(route('profile.edit', ['tab' => 'appearance']));

        $fresh = $user->fresh();
        $this->assertSame('Dark', $fresh->theme_pref);
        $this->assertSame('#2563EB', $fresh->accent_pref);

        // Layout reflects per-user override even when global is Light.
        Setting::updateOrCreate(['setting_key' => 'interface_theme'], ['setting_value' => 'Light', 'group' => 'appearance']);
        AppearanceSettings::flushCache();
        $this->actingAs($fresh)->get(route('dashboard'))->assertSee('data-theme="dark"', false);
        $this->actingAs($fresh)->get(route('dashboard'))->assertSee('--primary:#2563EB', false);
    }

    public function test_recovery_code_case_insensitive(): void
    {
        $user = $this->makeUser();
        $codes = MfaService::enableTotp($user->fresh(), TotpService::generateSecret());
        $lower = strtolower($codes[0]);

        $this->assertTrue(MfaService::consumeRecoveryCode($user->fresh(), $lower));
        // Consumed: second use fails.
        $this->assertFalse(MfaService::consumeRecoveryCode($user->fresh(), $lower));
    }

    public function test_email_change_clears_pending_codes(): void
    {
        $user = $this->makeUser();
        MfaEmailCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);
        $this->assertDatabaseCount('mfa_email_codes', 1);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'newaddr@example.com',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('mfa_email_codes', 0);
    }

    public function test_api_unenrolled_returns_428(): void
    {
        $user = $this->makeUser();

        $this->postJson('/api/token', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'test',
        ])->assertStatus(428)->assertJsonValidationErrors('mfa_code');
    }
}
