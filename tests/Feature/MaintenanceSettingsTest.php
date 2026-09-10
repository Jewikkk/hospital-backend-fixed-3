<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Claim;
use App\Models\Patient;
use App\Models\Setting;
use App\Services\MaintenanceSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * System Settings > Maintenance + Documents wiring: the gate, the
 * retention/purge/file rules, and the download watermark must follow
 * the saved preferences.
 */
class MaintenanceSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Setting::query()->update(['setting_value' => '0']);
        MaintenanceSettings::flushCache();
        parent::tearDown();
    }

    private function makeUser(string $role)
    {
        $user = \App\Models\User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function set(string $key, string $value): void
    {
        Setting::updateOrCreate(['setting_key' => $key], ['setting_value' => $value, 'group' => 'maintenance']);
        MaintenanceSettings::flushCache();
    }

    public function test_maintenance_mode_blocks_non_admins_but_not_admins_or_login(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $admin = $this->makeUser('System Administrator');
        $this->set('maintenance_mode', '1');
        $this->set('maintenance_message', 'Probe maintenance in progress.');

        $this->actingAs($officer)->get(route('dashboard'))->assertStatus(503)
            ->assertSee('Probe maintenance in progress.');
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        // actingAs persists for the test: sign out before probing as guest.
        $this->post(route('logout'))->assertRedirect();
        $this->get(route('login'))->assertOk();

        $this->set('maintenance_mode', '0');
        $this->actingAs($officer)->get(route('dashboard'))->assertOk();
    }

    public function test_audit_purge_default_follows_log_retention_setting(): void
    {
        ActivityLog::create([
            'action' => 'Old probe action',
            'module' => 'System',
            'severity' => 'Info',
            'status' => 'Success',
            'logged_at' => now()->subDays(60),
        ]);

        $this->set('log_retention_period', '30');
        $this->artisan('audit:purge', ['--dry-run' => true])
            ->expectsOutputToContain('1 audit rows')
            ->assertSuccessful();

        $this->set('log_retention_period', '365');
        $this->artisan('audit:purge', ['--dry-run' => true])
            ->expectsOutputToContain('No audit rows')
            ->assertSuccessful();
    }

    public function test_prune_temp_respects_frequency_and_age(): void
    {
        $dir = storage_path('app/tmp');
        @mkdir($dir, 0777, true);
        $old = $dir . '/probe-old.tmp';
        $fresh = $dir . '/probe-fresh.tmp';
        file_put_contents($old, 'old');
        file_put_contents($fresh, 'fresh');
        touch($old, now()->subDays(30)->getTimestamp());

        $this->set('auto_purge_temp_files', 'Disabled');
        $this->artisan('maintenance:prune-temp')->assertSuccessful();
        $this->assertFileExists($old);

        $this->set('auto_purge_temp_files', 'Daily');
        $this->artisan('maintenance:prune-temp')->assertSuccessful();
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($fresh);

        @unlink($fresh);
    }

    public function test_upload_types_follow_allowed_file_types_setting(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = Patient::create([
            'patient_no' => 'P-MNT-' . uniqid(),
            'first_name' => 'Maint',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
        $claim = Claim::create([
            'claim_no' => 'CLM-MNT-' . uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
        ]);
        Setting::updateOrCreate(['setting_key' => 'allowed_file_types'], ['setting_value' => 'PDF', 'group' => 'documents']);
        MaintenanceSettings::flushCache();

        $this->actingAs($officer)->post(route('claims.documents.store'), [
            'claim_id' => $claim->id,
            'document' => UploadedFile::fake()->create('note.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ])->assertSessionHasErrors('document');

        $this->actingAs($officer)->post(route('claims.documents.store'), [
            'claim_id' => $claim->id,
            'document' => UploadedFile::fake()->create('note.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();
    }

    public function test_retention_expiry_helpers_follow_setting(): void
    {
        Setting::updateOrCreate(['setting_key' => 'document_retention_period'], ['setting_value' => '7', 'group' => 'documents']);
        MaintenanceSettings::flushCache();

        $this->assertTrue(MaintenanceSettings::isRetentionExpired(now()->subYears(10)));
        $this->assertFalse(MaintenanceSettings::isRetentionExpired(now()->subYears(2)));
        $this->assertTrue(MaintenanceSettings::isExpiringSoon(now()->subYears(7)->addDays(7)));
        $this->assertFalse(MaintenanceSettings::isExpiringSoon(now()->subYears(2)));
    }

    public function test_download_carries_configured_watermark_header(): void
    {
        Storage::fake('local');
        $officer = $this->makeUser('Claims Officer');
        $patient = Patient::create([
            'patient_no' => 'P-MNT-' . uniqid(),
            'first_name' => 'Water',
            'last_name' => 'Mark',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
        $claim = Claim::create([
            'claim_no' => 'CLM-MNT-' . uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
        ]);
        Setting::updateOrCreate(['setting_key' => 'default_watermark'], ['setting_value' => 'Confidential', 'group' => 'documents']);
        MaintenanceSettings::flushCache();

        $this->actingAs($officer)->post(route('claims.documents.store'), [
            'claim_id' => $claim->id,
            'document' => UploadedFile::fake()->create('wm.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $document = $claim->refresh()->documents()->firstOrFail();
        $this->actingAs($officer)->get(route('claims.documents.download', $document))
            ->assertOk()
            ->assertHeader('X-HIMS-Watermark', 'Confidential');
    }
}
