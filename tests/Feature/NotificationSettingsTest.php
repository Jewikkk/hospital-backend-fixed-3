<?php

namespace Tests\Feature;

use App\Mail\DailyDigest;
use App\Models\ActivityLog;
use App\Models\BackupHistory;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingSettings;
use App\Services\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * System Settings > Notifications wiring: channels and alert triggers
 * must actually gate the bell, the mailers, the digest, and SMS logging.
 */
class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, ?string $email = null)
    {
        $user = User::factory()->create(['email' => $email ?? 'admin-'.uniqid().'@example.com']);
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function set(string $key, string $value): void
    {
        Setting::updateOrCreate(['setting_key' => $key], ['setting_value' => $value, 'group' => 'notifications']);
        NotificationSettings::flushCache();
    }

    public function test_bell_shows_disabled_state_when_in_app_off(): void
    {
        $admin = $this->makeUser('System Administrator');
        $this->set('in_app_notifications', '0');

        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('In-app notifications are disabled');
        // Check for the rendered badge element (not the JS/CSS that powers live polling).
        $response->assertDontSee('<span class="nav-badge"', false);
    }

    public function test_security_trigger_filters_critical_logs_from_bell(): void
    {
        $admin = $this->makeUser('System Administrator');
        $action = 'SEC-PROBE-'.uniqid();
        ActivityLog::create([
            'action' => $action,
            'module' => 'Authentication',
            'severity' => 'Critical',
            'status' => 'Failed',
        ]);

        $this->set('notify_security_events', '0');
        $this->actingAs($admin)->get(route('dashboard'))->assertDontSee($action);

        $this->set('notify_security_events', '1');
        $this->actingAs($admin)->get(route('dashboard'))->assertSee($action);
    }

    public function test_backup_failure_surfaces_only_when_trigger_on(): void
    {
        $admin = $this->makeUser('System Administrator');
        BackupHistory::create([
            'backup_name' => 'hims_backup_test',
            'backup_type' => 'Full Backup',
            'run_at' => now(),
            'status' => 'Failed',
            'created_by' => 'Test',
        ]);

        $this->set('notify_backup_failures', '1');
        $this->actingAs($admin)->get(route('dashboard'))->assertSee('backup failed');

        $this->set('notify_backup_failures', '0');
        $this->actingAs($admin)->get(route('dashboard'))->assertDontSee('backup failed');
    }

    public function test_digest_skips_when_disabled_and_sends_when_enabled(): void
    {
        Mail::fake();
        $this->makeUser('System Administrator', 'digest-admin@example.com');

        $this->set('daily_digest', '0');
        $this->set('email_notifications', '1');
        $this->artisan('notifications:digest')->assertSuccessful();
        Mail::assertNothingSent();

        $this->set('daily_digest', '1');
        $this->artisan('notifications:digest')->assertSuccessful();
        Mail::assertSent(DailyDigest::class, fn ($m) => $m->hasTo('digest-admin@example.com'));
    }

    public function test_email_master_switch_suppresses_invoice_email(): void
    {
        Mail::fake();
        $officer = $this->makeUser('Billing Officer');
        $patient = Patient::create([
            'patient_no' => 'P-NOTIF-'.uniqid(),
            'first_name' => 'Notif',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
        Setting::updateOrCreate(['setting_key' => 'send_invoice_email'], ['setting_value' => '1', 'group' => 'billing']);
        Setting::updateOrCreate(['setting_key' => 'default_tax_rate'], ['setting_value' => '0', 'group' => 'billing']);
        BillingSettings::flushCache();
        $this->set('email_notifications', '0');

        $this->actingAs($officer)->post(route('billing.invoices.store'), [
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Service', 'amount' => 100.00]],
        ])->assertSessionHasNoErrors();

        Mail::assertNothingSent();
    }

    public function test_sms_transport_follows_toggle(): void
    {
        $this->set('sms_notifications', '0');
        $this->assertFalse(NotificationSettings::sendSms('+630000000000', 'hello'));

        $this->set('sms_notifications', '1');
        $this->assertTrue(NotificationSettings::sendSms('+630000000000', 'hello'));
    }

    public function test_live_endpoint_returns_bell_payload(): void
    {
        $admin = $this->makeUser('System Administrator');
        $action = 'LIVE-PROBE-'.uniqid();
        ActivityLog::create([
            'action' => $action,
            'module' => 'Authentication',
            'severity' => 'Info',
            'status' => 'Success',
        ]);

        $response = $this->actingAs($admin)->getJson(route('notifications.live'));
        $response->assertOk();
        $response->assertJsonStructure([
            'in_app', 'badge', 'pending_claims', 'items', 'fetched_at',
        ]);
        $response->assertJson(['in_app' => true]);
        $this->assertStringContainsString($action, $response->getContent());

        $this->set('in_app_notifications', '0');
        $this->actingAs($admin)->getJson(route('notifications.live'))
            ->assertOk()
            ->assertJson(['in_app' => false, 'badge' => 0, 'items' => []]);
    }
}
