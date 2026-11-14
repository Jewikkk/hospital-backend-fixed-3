<?php

namespace Tests\Feature\Auth;

use App\Mail\MfaCodeMail;
use App\Models\MfaEmailCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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

    public function test_mfa_enrollment_blocks_navigation_until_enrolled(): void
    {
        // Mandatory MFA: unenrolled users are pinned to Profile Security tab.
        $this->requireMfaForAll();
        $user = $this->makeUser();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.edit', ['tab' => 'security']));
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('MFA Option 1', false);
        // Legacy standalone URL still redirects into Profile Security tab.
        $this->actingAs($user)->get(route('mfa.setup'))->assertRedirect(route('profile.edit', ['tab' => 'security']));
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

        $this->actingAs($user)->post(route('mfa.setup.totp'))->assertRedirect(route('profile.edit', ['tab' => 'security']));

        $secret = session('mfa:totp_secret');
        $this->assertIsString($secret);

        $response = $this->actingAs($user)->post(route('mfa.setup.totp.confirm'), [
            'code' => TotpService::currentCode($secret),
        ]);
        $response->assertRedirect(route('profile.edit', ['tab' => 'security']))->assertSessionHasNoErrors();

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

        $this->actingAs($user)->post(route('mfa.setup.totp'))->assertRedirect(route('profile.edit', ['tab' => 'security']));

        $this->actingAs($user)->post(route('mfa.setup.totp.confirm'), [
            'code' => '000000',
        ])->assertSessionHasErrors('code', null, 'mfa');

        $this->assertFalse(MfaService::hasEnabledMfa($user->fresh()));
    }

    public function test_admin_can_enroll_email_method(): void
    {
        $this->requireMfaForAll();
        $admin = $this->makeUser(['role' => 'System Administrator']);

        // Admins may now choose either method like everyone else.
        $this->assertContains('email', MfaService::allowedMethodsFor($admin));
        $this->assertContains('totp', MfaService::allowedMethodsFor($admin));

        $this->actingAs($admin)->post(route('mfa.setup.email.send'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('mfa_email_codes', 1);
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

    public function test_verification_email_uses_formal_template(): void
    {
        $this->requireMfaForAll();
        $user = $this->makeUser(['role' => 'Nurse', 'name' => 'Jeric']);

        Mail::fake();
        $this->actingAs($user)->post(route('mfa.setup.email.send'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Mail::assertSent(MfaCodeMail::class, function ($mail) use ($user) {
            $this->assertSame("Here's your verification code", $mail->envelope()->subject);

            $html = view('emails.mfa-code-html', [
                'code' => $mail->code,
                'ttlMinutes' => $mail->ttlMinutes,
                'userName' => $mail->userName,
                'hospitalName' => $mail->hospitalName,
                'appUrl' => $mail->appUrl,
                'ip' => $mail->ip,
                'userAgent' => $mail->userAgent,
            ])->render();

            $this->assertStringContainsString('Hello '.$user->name.',', $html);
            $this->assertStringContainsString('verification code for', $html);
            $this->assertStringContainsString($mail->code[0], $html);
            $this->assertStringContainsString('can only be used once', $html);
            $this->assertStringContainsString('Login request details:', $html);

            return true;
        });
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
            ->assertRedirect(route('profile.edit', ['tab' => 'security']))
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

    public function test_login_auto_sends_email_code_immediately(): void
    {
        [$user] = $this->enrollEmail($this->makeUser(['role' => 'Nurse']));
        $this->assertDatabaseCount('mfa_email_codes', 0);

        // Password login alone must leave a fresh usable code in the inbox —
        // no extra Resend click required.
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'));
        $this->assertGuest();

        $this->assertDatabaseCount('mfa_email_codes', 1);
        $record = MfaEmailCode::where('user_id', $user->id)->latest('id')->first();
        $this->assertTrue($record->isUsable());

        // Challenge renders without needing a resend.
        $this->get(route('mfa.challenge'))->assertOk();
        $this->assertDatabaseCount('mfa_email_codes', 1);
    }

    public function test_resend_buttons_have_sixty_second_cooldown(): void
    {
        [$user] = $this->enrollEmail($this->makeUser(['role' => 'Nurse']));

        // Challenge resend carries the 60s anti-spam cooldown hooks.
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'));
        $this->get(route('mfa.challenge'))->assertOk()
            ->assertSee('mfaResendBtn', false)
            ->assertSee('mfaResendTimer', false)
            ->assertSee('anti-spam cooldown', false);

        // Server still throttles a second immediate issue (60s rule).
        $this->post(route('mfa.challenge.send-code'))->assertSessionHasErrors('code');

        // Profile setup send carries the same cooldown hooks.
        $nurse = $this->makeUser(['role' => 'Nurse']);
        $this->actingAs($nurse)->get(route('profile.edit', ['tab' => 'security']))
            ->assertOk()
            ->assertSee('mfaSetupSendBtn', false)
            ->assertSee('mfaSetupSendTimer', false);
    }

    public function test_challenge_show_issues_code_when_none_usable(): void
    {
        [$user] = $this->enrollEmail($this->makeUser(['role' => 'Nurse']));

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'));

        // Simulate expired inbox: show must replace it immediately.
        MfaEmailCode::where('user_id', $user->id)->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->get(route('mfa.challenge'))->assertOk();

        $fresh = MfaEmailCode::where('user_id', $user->id)->latest('id')->first();
        $this->assertTrue($fresh->isUsable());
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

        // TOTP-enrolled accounts (any role) cannot use the email endpoint.
        [$totpUser] = $this->enrollTotp($this->makeUser(['role' => 'Nurse']));
        $this->postJson('/api/mfa/send-code', [
            'email' => $totpUser->email,
            'password' => 'password',
        ])->assertStatus(422);

        // Email-enrolled admins CAN use the email endpoint.
        [$admin] = $this->enrollEmail($this->makeUser(['role' => 'System Administrator']));
        $this->postJson('/api/mfa/send-code', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertOk();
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
        ])->assertRedirect(route('profile.edit', ['tab' => 'security']))->assertSessionHasNoErrors();

        // Old codes no longer work.
        $this->assertFalse(MfaService::consumeRecoveryCode($user->fresh(), $codes[0]));
    }

    public function test_user_can_disable_mfa_but_must_reenroll(): void
    {
        $this->requireMfaForAll();
        [$user] = $this->enrollTotp($this->makeUser());

        $this->actingAs($user)->post(route('mfa.disable'), [
            'password' => 'password',
        ])->assertRedirect(route('profile.edit', ['tab' => 'security']));

        $this->assertFalse(MfaService::hasEnabledMfa($user->fresh()));
        // Mandatory: dashboard blocked again until re-enrolled.
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('profile.edit', ['tab' => 'security']));
        // Profile Security tab stays reachable.
        $this->actingAs($user->fresh())->get(route('profile.edit', ['tab' => 'security']))->assertOk();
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

        // Unenrolled: pinned to Security tab enrollment UI.
        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('MFA Option 1', false)
            ->assertSee('Set up authenticator app', false);

        [$enrolled] = $this->enrollTotp($user);

        // Enrolled: Security tab shows management UI.
        $this->actingAs($enrolled)->get(route('profile.edit', ['tab' => 'security']))
            ->assertOk()
            ->assertSee('Recovery codes remaining', false)
            ->assertSee('Generate new recovery codes', false);

        // Profile tab shows details, Appearance tab shows prefs.
        $this->actingAs($enrolled)->get(route('profile.edit', ['tab' => 'profile']))
            ->assertOk()
            ->assertSee('Profile details', false);
        $this->actingAs($enrolled)->get(route('profile.edit', ['tab' => 'appearance']))
            ->assertOk()
            ->assertSee('Appearance', false);
    }

    public function test_mfa_errors_stay_in_mfa_bag(): void
    {
        $this->requireMfaForAll();
        $user = $this->makeUser();

        $this->actingAs($user)->post(route('mfa.setup.totp'))->assertRedirect(route('profile.edit', ['tab' => 'security']));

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
