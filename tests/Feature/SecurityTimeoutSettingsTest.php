<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\MfaService;
use App\Services\SecuritySettings;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTimeoutSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    public function test_security_windows_have_safe_defaults_without_settings(): void
    {
        $this->assertSame(3, SecuritySettings::idleSessionTimeoutMinutes());
        $this->assertSame(5, SecuritySettings::emailCodeTtlMinutes());
        $this->assertSame(5, MfaService::emailCodeTtlMinutes());
        $this->assertSame(2, SecuritySettings::emailVerificationExpiryMinutes());
    }

    public function test_verification_notification_uses_the_configured_expiry(): void
    {
        Setting::updateOrCreate(
            ['setting_key' => 'email_verification_expire'],
            ['setting_value' => '2']
        );

        $user = User::factory()->unverified()->create();
        $mail = (new VerifyEmail)->toMail($user);

        parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $query);
        $expires = (int) ($query['expires'] ?? 0);

        $this->assertGreaterThanOrEqual(now()->addMinute()->timestamp, $expires);
        $this->assertLessThanOrEqual(now()->addMinutes(3)->timestamp, $expires);
    }

    public function test_admin_can_store_the_panel_security_windows(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.system-settings.store'), [
                'system_name' => 'HIMS',
                'system_short_name' => 'HIMS',
                'hospital_name' => 'City Care General Hospital',
                'idle_session_timeout' => '3',
                'mfa_email_code_ttl' => '5',
                'email_verification_expire' => '2',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', [
            'setting_key' => 'idle_session_timeout',
            'setting_value' => '3',
        ]);
        $this->assertDatabaseHas('settings', [
            'setting_key' => 'mfa_email_code_ttl',
            'setting_value' => '5',
        ]);
        $this->assertDatabaseHas('settings', [
            'setting_key' => 'email_verification_expire',
            'setting_value' => '2',
        ]);
    }
}
