<?php

namespace Tests\Feature;

use App\Console\Commands\AuditPurgeCommand;
use App\Models\ActivityLog;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BackupService;
use App\Services\PiiMasker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

/**
 * Regression guards for the security-hardening plan (items 5-10):
 * audit integrity, PII minimization, encrypted backups, unified
 * password policy, security headers.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_writes_hash_chain_and_blocks_delete(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->saveQuietly();

        $row = AuditLogger::log('Hardening check', 'System', ['email' => 'doc@example.com'], 'Info', 'Success', $user);

        $this->assertNotNull($row);
        // PII masked in details, attribution + chain present.
        $this->assertStringNotContainsString('doc@example.com', (string) $row->details);
        $this->assertSame($user->id, $row->user_id);
        $this->assertNotNull($row->request_id);
        $this->assertNotNull($row->hash_chain);
        $this->assertTrue(AuditPurgeCommand::verifyChain());

        // ORM-level hard block: delete() must not remove the row.
        $row->delete();
        $this->assertDatabaseHas('activity_logs', ['id' => $row->id]);

        // Raw SQL path is blocked on MySQL via trigger; on sqlite the
        // model guard is the enforcement point (documented tradeoff).
        if (DB::getDriverName() === 'mysql') {
            $this->expectException(\Throwable::class);
            DB::delete('delete from activity_logs where id = ?', [$row->id]);
        } else {
            $this->assertTrue(true);
        }
    }

    public function test_a_security_audit_row_is_not_dressed_as_a_medical_records_event(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->saveQuietly();

        // StepUp and MfaService both log under 'Security'.
        AuditLogger::log('Failed step-up verification', 'Security', [], 'Warning', 'Failed', $admin);

        $response = $this->actingAs($admin)->get(route('admin.activity-logs'));

        $response->assertOk();
        $response->assertSee('Failed step-up verification');
        $response->assertSee('al-module-tag security', false);

        // The fallback used to be 'emr', so every MFA failure and rate-limited
        // step-up rendered in the medical-records colour: an audit log that
        // mislabelled its own security events.
        $this->assertStringNotContainsString(
            "al-module-tag ?? 'emr'",
            file_get_contents(resource_path('views/pages/admin/activity-logs-table.blade.php')),
            'The activity-log table must not fall back to the EMR colour for an unmapped module.'
        );
    }

    public function test_observers_cover_crud_without_controller_logs(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->saveQuietly();
        $this->actingAs($user);

        $patient = Patient::create([
            'patient_no' => 'P-HARD-001',
            'first_name' => 'Audit',
            'last_name' => 'Observer',
            'birth_date' => '2000-01-01',
            'gender' => 'Other',
            'status' => 'Outpatient',
        ]);
        $patient->update(['status' => 'Inpatient']);

        $this->assertDatabaseHas('activity_logs', ['module' => 'EMR', 'action' => 'Created patient P-HARD-001']);
        $this->assertDatabaseHas('activity_logs', ['module' => 'EMR', 'action' => 'Updated patient P-HARD-001']);
    }

    public function test_patient_hidden_attributes_never_leak_via_to_json(): void
    {
        $patient = Patient::create([
            'patient_no' => 'P-HARD-002',
            'first_name' => 'Hidden',
            'last_name' => 'Fields',
            'birth_date' => '2000-01-01',
            'gender' => 'Female',
            'email' => 'hidden@example.com',
            'blood_type' => 'O+',
            'address' => '123 Secret St',
            'emergency_contact' => 'Jane 09170000000',
            'status' => 'Outpatient',
        ]);

        $array = $patient->fresh()->toArray();
        $this->assertArrayNotHasKey('address', $array);
        $this->assertArrayNotHasKey('emergency_contact', $array);
        $this->assertArrayNotHasKey('email', $array);
        $this->assertArrayNotHasKey('blood_type', $array);
    }

    public function test_pii_masker(): void
    {
        $this->assertSame('j***@e***.com', PiiMasker::maskEmail('john@example.com'));
        $this->assertSame('*** *** 0000', PiiMasker::maskPhone('+63 917 000 0000'));

        $masked = PiiMasker::maskDetails(['email' => 'a@b.com', 'claim_no' => 'C-1']);
        $this->assertSame('a***@b***.com', $masked['email']);
        $this->assertSame('C-1', $masked['claim_no']);
    }

    public function test_backup_aes256_roundtrip_with_checksum(): void
    {
        if (! BackupService::supportsEncryption()) {
            $this->markTestSkipped('PHP/libzip lacks AES-256 support.');
        }
        config(['backup.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $password = BackupService::requireKey();

        $dir = storage_path('app/test-backups');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        $zipPath = $dir.'/hardening-test.zip';

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->setPassword($password);
        $zip->addFromString('database.sql', 'secret-phi-payload');
        BackupService::encryptEntry($zip, 'database.sql', $password);
        $zip->close();

        // Without password the payload must not be readable.
        $raw = file_get_contents($zipPath);
        $this->assertStringNotContainsString('secret-phi-payload', (string) $raw);

        $zip2 = new ZipArchive();
        $this->assertTrue($zip2->open($zipPath));
        $zip2->setPassword($password);
        $this->assertSame('secret-phi-payload', $zip2->getFromName('database.sql'));
        $zip2->close();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', BackupService::checksum($zipPath));

        \Illuminate\Support\Facades\File::delete($zipPath);
    }

    public function test_password_reset_rejects_weak_password(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);

        \Illuminate\Support\Facades\Notification::assertSentTo($user, \Illuminate\Auth\Notifications\ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'weakpass1',
                'password_confirmation' => 'weakpass1',
            ]);
            $response->assertSessionHasErrors('password');

            return true;
        });
    }

    public function test_security_headers_present_on_web_response(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active', 'department' => 'IT'])->saveQuietly();

        // Plain HTTP: framing + type guards always; HSTS only on HTTPS (no preload by policy).
        // Use an explicit http:// URL so the assertion never depends on APP_URL scheme.
        $response = $this->actingAs($user)->get('http://localhost/dashboard');
        $response->assertOk();
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertNull($response->headers->get('Strict-Transport-Security'));

        // HTTPS: HSTS must be present (without preload per hospital policy).
        $secure = $this->actingAs($user)->get('https://localhost/dashboard');
        $secure->assertOk();
        $this->assertSame('max-age=31536000; includeSubDomains', $secure->headers->get('Strict-Transport-Security'));
    }
}
