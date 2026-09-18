<?php

namespace Tests\Feature\Auth;

use App\Models\MfaEmailCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MfaTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $overrides = []): User
    {
        $user = User::factory()->create($overrides);
        $user->forceFill([
            'role' => $overrides['role'] ?? 'Physician',
            'status' => 'Active',
            'department' => $overrides['department'] ?? 'IT',
        ])->save();

        return $user->fresh();
    }

    private function requireMfaForAll(): void
    {
        Setting::updateOrCreate(['setting_key' => 'mfa_required_all'], ['setting_value' => '1', 'group' => 'security']);
    }

    private function enrollTotp(User $user): array
    {
        $secret = TotpService::generateSecret();
        $codes = MfaService::enableTotp($user->fresh(), $secret);

        return [$user->fresh(), $secret, $codes];
    }

    private function enrollEmail(User $user): array
    {
        $codes = MfaService::enableEmail($user->fresh());

        return [$user->fresh(), $codes];
    }

    public function test_mfa_setup_screen_requires_auth(): void
    {
        $this->get(route('mfa.setup'))->assertRedirect(route('login'));
        $this->get(route('mfa.challenge'))->assertRedirect(route('login'));
    }

    public function test_mfa_enrollment_never_blocks_navigation(): void
    {
        // Even with MFA "required" settings on, an unenrolled user can
        // navigate every module freely — enrollment is opt-in via Profile.
        $this->requireMfaForAll();
        $user = $this->makeUser();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('MFA Option 1', false);
        // Legacy standalone URL still redirects into Profile.
        $this->actingAs($user)->get(route('mfa.setup'))->assertRedirect(route('profile.edit'));
    }

    public function test_no_enrollment_force_without_settings(): void
    {
        // Fresh DB without MFA settings (legacy behavior): existing flows keep working.
        $user = $this->makeUser();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_user_can_enroll_totp(): void
    {
        $this->requireMfaForAll();
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('mfa.setup.totp'))->assertRedirect(route('profile.edit'));

        $secret = session('mfa:totp_secret');
        $this->assertIsString($secret);

        $response = $this->actingAs($user)->post(route('mfa.setup.totp.confirm'), [
            'code' => TotpService::currentCode($secret),
        ]);
        $response->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertTrue(MfaService::hasEnabledMfa($fresh));
        $this->assertSame('totp', $fresh->mfa_method);
        $this->assertSame('Enabled', $fresh->mfa);

        // Enrolled users are no longer forced to the setup page.
        $this->actingAs($fresh)->get(route('dashboard'))->assertOk();
    }

    public function test_totp_enrollment_rejects_wrong_code(): void
    {
        $this->requireMfaForAll();
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('mfa.setup.totp'))->assertRedirect(route('profile.edit'));

        $this->actingAs($user)->post(route('mfa.setup.totp.confirm'), [
            'code' => '000000',
        ])->assertSessionHasErrors('code', null, 'mfa');

        $this->assertFalse(MfaService::hasEnabledMfa($user->fresh()));
    }

    public function test_admin_cannot_enroll_email_method(): void
    {
        $this->requireMfaForAll();
        $admin = $this->makeUser(['role' => 'System Administrator']);

        $this->assertSame(['totp'], MfaService::allowedMethodsFor($admin));

        $this->actingAs($admin)->post(route('mfa.setup.email.send'))->assertForbidden();
    }

    public function test_clinical_user_can_choose_email_method(): void
    {
        $this->requireMfaForAll();
        $user = $this->makeUser(['role' => 'Nurse']);

        $this->assertContains('email', MfaService::allowedMethodsFor($user));

        $this->actingAs($user)->post(route('mfa.setup.email.send'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('mfa_email_codes', 1);

        // Throttled resend within a minute.
        $this->actingAs($user)->post(route('mfa.setup.email.send'))->assertSessionHasErrors('code', null, 'mfa');
    }

    public function test_email_enrollment_confirm_with_known_code(): void
    {
        $this->requireMfaForAll();
        $user = $this->makeUser(['role' => 'Nurse']);

        MfaEmailCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->actingAs($user)->post(route('mfa.setup.email.confirm'), ['code' => '123456'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertTrue(MfaService::hasEnabledMfa($fresh));
        $this->assertSame('email', $fresh->mfa_method);
    }

    public function test_login_challenges_mfa_user_with_totp(): void
    {
        [$user, $secret] = $this->enrollTotp($this->makeUser());

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);
        $response->assertRedirect(route('mfa.challenge'));
        $this->assertGuest();

        $this->get(route('mfa.challenge'))->assertOk()->assertSee('authenticator', false);

        // Wrong code stays on the challenge.
        $this->post(route('mfa.challenge.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Right code completes login.
        $this->post(route('mfa.challenge.verify'), [
            'code' => TotpService::currentCode($secret),
        ])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_challenge_accepts_recovery_code_once(): void
    {
        [$user, , $codes] = $this->enrollTotp($this->makeUser());

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'));

        $this->post(route('mfa.challenge.verify'), ['code' => $codes[0]])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        // Same recovery code is single-use: log out, log in, retry.
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'));
        $this->post(route('mfa.challenge.verify'), ['code' => $codes[0]])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_email_challenge_flow(): void
    {
        [$user] = $this->enrollEmail($this->makeUser(['role' => 'Nurse']));

        MfaEmailCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make('654321'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'));

        $this->get(route('mfa.challenge'))->assertOk();
        $this->post(route('mfa.challenge.verify'), ['code' => '654321'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_expired_email_code_rejected(): void
    {
        [$user] = $this->enrollEmail($this->makeUser(['role' => 'Nurse']));

        MfaEmailCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make('654321'),
            'expires_at' => now()->subMinute(),
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'));
        $this->post(route('mfa.challenge.verify'), ['code' => '654321'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_api_token_requires_mfa_code(): void
    {
        [$user, $secret] = $this->enrollTotp($this->makeUser());

        // No code → 422 naming mfa_code.
        $this->postJson('/api/token', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'test',
        ])->assertStatus(422)->assertJsonValidationErrors('mfa_code');

        // Wrong code → 422.
        $this->postJson('/api/token', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'test',
            'mfa_code' => '000000',
        ])->assertStatus(422)->assertJsonValidationErrors('mfa_code');

        // Right code → token.
        $this->postJson('/api/token', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'test',
            'mfa_code' => TotpService::currentCode($secret),
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_api_email_send_code_and_token(): void
    {
        [$user] = $this->enrollEmail($this->makeUser(['role' => 'Nurse']));

        $this->postJson('/api/mfa/send-code', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();
        $this->assertDatabaseCount('mfa_email_codes', 1);

        // TOTP-only accounts cannot use the email endpoint.
        [$admin] = $this->enrollTotp($this->makeUser(['role' => 'System Administrator']));
        $this->postJson('/api/mfa/send-code', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertStatus(422);
    }

    public function test_admin_can_reset_user_mfa(): void
    {
        $admin = $this->makeUser(['role' => 'System Administrator']);
        [$target] = $this->enrollTotp($this->makeUser(['role' => 'Nurse']));
        $this->assertTrue(MfaService::hasEnabledMfa($target));

        $this->actingAs($admin)->delete(route('admin.users.mfa.reset', $target))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $fresh = $target->fresh();
        $this->assertFalse(MfaService::hasEnabledMfa($fresh));
        $this->assertSame('Disabled', $fresh->mfa);
    }

    public function test_admin_cannot_reset_own_mfa_from_admin_panel(): void
    {
        $admin = $this->makeUser(['role' => 'System Administrator']);
        [$admin] = $this->enrollTotp($admin);

        $this->actingAs($admin)->delete(route('admin.users.mfa.reset', $admin))->assertForbidden();
        $this->assertTrue(MfaService::hasEnabledMfa($admin->fresh()));
    }

    public function test_user_can_regenerate_recovery_codes(): void
    {
        $this->requireMfaForAll();
        [$user, , $codes] = $this->enrollTotp($this->makeUser());

        $this->actingAs($user)->post(route('mfa.recovery-codes.regenerate'), [
            'password' => 'password',
        ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

        // Old codes no longer work.
        $this->assertFalse(MfaService::consumeRecoveryCode($user->fresh(), $codes[0]));
    }

    public function test_user_can_disable_mfa_and_keep_navigating(): void
    {
        $this->requireMfaForAll();
        [$user] = $this->enrollTotp($this->makeUser());

        $this->actingAs($user)->post(route('mfa.disable'), [
            'password' => 'password',
        ])->assertRedirect(route('profile.edit'));

        $this->assertFalse(MfaService::hasEnabledMfa($user->fresh()));
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_totp_window_accepts_adjacent_step(): void
    {
        $secret = TotpService::generateSecret();
        $now = time();
        $pastCode = TotpService::currentCode($secret, $now - 30);

        $this->assertTrue(TotpService::verify($secret, $pastCode, $now));
        $this->assertFalse(TotpService::verify($secret, '000000', $now));
        $this->assertFalse(TotpService::verify('INVALID!!!', '123456', $now));
    }

    public function test_mfa_secrets_are_encrypted_and_hidden(): void
    {
        [$user] = $this->enrollTotp($this->makeUser());

        $raw = $user->getAttributes();
        // Stored secret is ciphertext (decryptable), not plaintext.
        $this->assertNotFalse(Crypt::decryptString($raw['two_factor_secret']));
        // Secrets are hidden from serialization; state fields are visible.
        $array = $user->toArray();
        $this->assertArrayNotHasKey('two_factor_secret', $array);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $array);
        $this->assertArrayHasKey('two_factor_confirmed_at', $array);
        $this->assertArrayHasKey('mfa_method', $array);

        // ...but decrypts for the owner flow.
        $this->assertNotNull(MfaService::decryptSecret($user));
    }

    public function test_profile_page_shows_mfa_section(): void
    {
        $this->requireMfaForAll();
        $user = $this->makeUser();

        // Unenrolled: enrollment UI is embedded in Profile.
        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('MFA Option 1', false)
            ->assertSee('Set up authenticator app', false);

        [$enrolled] = $this->enrollTotp($user);

        // Enrolled: management UI replaces enrollment UI.
        $this->actingAs($enrolled)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Recovery codes remaining', false)
            ->assertSee('Generate new recovery codes', false);
    }

    public function test_mfa_errors_stay_in_mfa_bag(): void
    {
        $this->requireMfaForAll();
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('mfa.setup.totp'))->assertRedirect(route('profile.edit'));

        // Wrong code lands in the `mfa` bag only — sibling profile forms
        // reading the default bag stay clean.
        $this->actingAs($user)->post(route('mfa.setup.totp.confirm'), [
            'code' => '000000',
        ])->assertSessionHasErrors('code', null, 'mfa');

        $bags = session('errors');
        $this->assertTrue($bags->getBag('mfa')->has('code'));
        $this->assertTrue($bags->getBag('default')->isEmpty());
    }

    public function test_users_table_has_no_reset_action_but_keeps_pill(): void
    {
        $admin = $this->makeUser(['role' => 'System Administrator']);
        [$target] = $this->enrollTotp($this->makeUser(['role' => 'Nurse']));

        $response = $this->actingAs($admin)->get(route('admin.users-roles'));
        $response->assertOk();
        // Read-only pill still rendered...
        $response->assertSee('ur-mfa-pill enabled', false);
        // ...but the per-row reset action moved to System Settings.
        $response->assertDontSee("/admin/users/{$target->id}/mfa", false);
    }

    public function test_system_settings_mfa_card_searches_and_resets(): void
    {
        $admin = $this->makeUser(['role' => 'System Administrator']);
        [$target] = $this->enrollTotp($this->makeUser(['role' => 'Nurse', 'name' => 'Mfa Search Target']));

        // Card renders with stats even without a search.
        $this->actingAs($admin)->get(route('admin.system-settings'))
            ->assertOk()
            ->assertSee('MFA Management', false)
            ->assertSee('Enrolled users', false);

        // Search finds the user with a working reset button.
        $search = $this->actingAs($admin)->get(route('admin.system-settings', ['mfa_search' => 'Mfa Search Target']));
        $search->assertOk()
            ->assertSee('Mfa Search Target', false)
            ->assertSee("mfa-reset-{$target->id}", false);

        // Reset from the settings page wipes enrollment.
        $this->actingAs($admin)
            ->from(route('admin.system-settings', ['mfa_search' => 'Mfa Search Target']))
            ->delete(route('admin.users.mfa.reset', $target))
            ->assertRedirect(route('admin.system-settings', ['mfa_search' => 'Mfa Search Target']));

        $this->assertFalse(MfaService::hasEnabledMfa($target->fresh()));
    }
}
