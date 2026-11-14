<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BackupHistory;
use App\Models\BackupSchedule;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Services\BackupService;
use App\Services\StepUp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * "Download a backup and the file is empty" had two separate causes, and neither
 * was a bug in the streaming code - which was fine.
 *
 * First, six of the seven rows in the history table were seeded rows with no file
 * behind them. Download rebuilt a path from the display name, found nothing, and
 * returned back()->with('error'): a 302 with no attachment and zero bytes. Every
 * one of those rows rendered a Download link.
 *
 * Second, the one real archive is AES-256 encrypted. Windows Explorer's built-in
 * ZIP reader cannot read WinZip AES at all and reports the archive as empty or
 * damaged, which reads as "the file is empty" even though all 70 KB arrived.
 *
 * These guards cover the first cause properly: a real archive must come back with
 * its actual bytes.
 */
class BackupDownloadTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Archives are built inside a throwaway directory rather than the real
     * storage/backups. Writing fixtures into the live backup directory leaves
     * real .zip files next to real history rows, which is indistinguishable from
     * genuine backups - and the first version of this test did exactly that,
     * leaving hims_backup_export.zip and hims_backup_legacy.zip behind.
     */
    private string $backupDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupDir = storage_path('framework/testing/backups-'.uniqid());
        File::ensureDirectoryExists($this->backupDir);
        Config::set('backup.dir', $this->backupDir);
    }

    protected function tearDown(): void
    {
        if (isset($this->backupDir) && File::isDirectory($this->backupDir)) {
            File::deleteDirectory($this->backupDir);
        }

        parent::tearDown();
    }

    private function makeAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    /** A genuine AES-256 archive containing a database.sql, built the way runBackup builds one. */
    private function makeArchive(string $name = 'hims_backup_test', string $sql = 'SELECT 1;'): string
    {
        $dir = BackupService::dir();
        File::ensureDirectoryExists($dir);

        $zipPath = $dir.DIRECTORY_SEPARATOR.$name.'.zip';

        $zip = new \ZipArchive;
        $this->assertTrue(
            $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true,
            'Test archive could not be created.'
        );

        $entry = $name.'/database.sql';
        $zip->addFromString($entry, $sql);
        BackupService::encryptEntry($zip, $entry, BackupService::requireKey());
        $zip->close();

        return $zipPath;
    }

    private function makeHistory(string $name, ?string $storagePath, string $status = 'Success'): BackupHistory
    {
        return BackupHistory::create([
            'backup_name' => $name,
            'backup_type' => 'Full Backup',
            'run_at' => now(),
            'status' => $status,
            'created_by' => 'System',
            'storage_path' => $storagePath,
            'encryption_algorithm' => BackupService::ALGORITHM,
        ]);
    }

    // ---- A real archive really downloads ----------------------------------

    public function test_a_real_archive_downloads_its_actual_bytes(): void
    {
        $admin = $this->makeAdmin();
        $zipPath = $this->makeArchive('hims_backup_test');
        $expected = File::size($zipPath);

        $this->assertGreaterThan(0, $expected, 'Fixture archive must not be empty.');

        $backup = $this->makeHistory(
            'hims_backup_test',
            BackupService::relative($zipPath)
        );

        $response = $this->actingAs($admin)->get(route('admin.backup-restore.download', $backup));

        $response->assertOk();
        $this->assertSame(
            $expected,
            (int) $response->headers->get('content-length'),
            'The download must carry the archive\'s real size, not zero.'
        );
        $this->assertSame('application/zip', $response->headers->get('content-type'));
        $this->assertStringContainsString(
            'hims_backup_test.zip',
            (string) $response->headers->get('content-disposition')
        );
    }

    public function test_a_downloaded_archive_is_a_zip_containing_the_dump(): void
    {
        $admin = $this->makeAdmin();
        $zipPath = $this->makeArchive('hims_backup_test', 'CREATE TABLE patients (id INT);');
        $backup = $this->makeHistory('hims_backup_test', BackupService::relative($zipPath));

        $response = $this->actingAs($admin)->get(route('admin.backup-restore.download', $backup));
        $response->assertOk();

        $body = $response->streamedContent() ?: $response->getContent();

        // PK\x03\x04 - a real ZIP local file header.
        $this->assertStringStartsWith("PK\x03\x04", $body, 'A backup must download as a real ZIP.');

        // And it must actually contain the database dump.
        $tmp = tempnam(sys_get_temp_dir(), 'bk');
        file_put_contents($tmp, $body);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmp) === true, 'Downloaded bytes must open as a ZIP.');

        $entry = $zip->getNameIndex(0);
        $this->assertStringEndsWith('database.sql', (string) $entry);

        $zip->close();
        File::delete($tmp);
    }

    // ---- A row with no file must not offer a download ----------------------

    public function test_a_row_with_no_archive_does_not_download_an_empty_response(): void
    {
        $admin = $this->makeAdmin();
        $backup = $this->makeHistory('Full Backup - May 31, 2026', null);

        $this->assertFalse(BackupService::hasArtifact($backup));

        $response = $this->actingAs($admin)->get(route('admin.backup-restore.download', $backup));

        // A redirect with an explanation, not a zero-byte attachment.
        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertNull($response->headers->get('content-disposition'));
    }

    public function test_the_history_page_offers_no_download_link_for_a_row_with_no_file(): void
    {
        $admin = $this->makeAdmin();

        $ghost = $this->makeHistory('Full Backup - May 31, 2026', null);
        $zipPath = $this->makeArchive('hims_backup_test');
        $real = $this->makeHistory('hims_backup_test', BackupService::relative($zipPath));

        $html = $this->actingAs($admin)->get(route('admin.backup-restore'))->assertOk()->getContent();

        // The real row gets a link.
        $this->assertStringContainsString(route('admin.backup-restore.download', $real), $html);

        // The phantom row does not. This is the whole bug: a link that returns nothing.
        $this->assertStringNotContainsString(route('admin.backup-restore.download', $ghost), $html);

        // And the page explains the encryption rather than leaving a downloaded
        // file that Windows cannot open.
        $this->assertStringContainsString('AES-256', $html);
        $this->assertStringContainsString('7-Zip', $html);
    }

    public function test_a_seeded_failed_run_advertises_no_size(): void
    {
        $admin = $this->makeAdmin();
        $this->makeHistory('Full Backup - May 31, 2026', null, 'Failed');

        $html = $this->actingAs($admin)->get(route('admin.backup-restore'))->assertOk()->getContent();

        // Scoped to the history table: the storage donut above it legitimately reports
        // total disk usage in GB, and the schedules table sits above this one.
        $start = strpos($html, 'Backup History');
        $end = strpos($html, 'bkr-table-footer', $start === false ? 0 : $start);
        $table = $start === false ? $html : substr($html, $start, ($end === false ? strlen($html) : $end) - $start);

        // The old seeder wrote "85.42 GB" here for a file that never existed.
        $this->assertStringNotContainsString('GB', $table);
        $this->assertStringContainsString('-', $table, 'A row with no archive shows a dash, not a size.');
    }

    // ---- Path resolution ---------------------------------------------------

    public function test_a_recorded_relative_path_resolves_against_the_storage_directory(): void
    {
        $zipPath = $this->makeArchive('hims_backup_test');
        $backup = $this->makeHistory('hims_backup_test', BackupService::relative($zipPath));

        $resolved = BackupService::resolve($backup);

        $this->assertNotNull($resolved);
        $this->assertFileExists($resolved);
        $this->assertTrue(BackupService::hasArtifact($backup));
    }

    public function test_a_legacy_row_without_a_recorded_path_still_resolves_by_name(): void
    {
        $this->makeArchive('hims_backup_legacy');
        $backup = $this->makeHistory('hims_backup_legacy', null);

        // Rows written before storage_path existed must stay downloadable.
        $this->assertTrue(BackupService::hasArtifact($backup));
    }

    public function test_a_traversal_name_is_refused(): void
    {
        $backup = $this->makeHistory('../../../etc/passwd', null);

        $this->assertFalse(BackupService::isSafeName($backup->backup_name));
        $this->assertNull(BackupService::resolve($backup));
        $this->assertFalse(BackupService::hasArtifact($backup));
    }

    public function test_the_configured_directory_is_honoured_by_reads_and_writes(): void
    {
        // Write honours config('backup.dir'); reads used to hardcode
        // storage_path('backups'), so setting BACKUP_DIR broke every download.
        Config::set('backup.dir', storage_path('backups-alt'));

        try {
            $this->assertSame(
                storage_path('backups-alt'),
                BackupService::dir(),
                'Both read and write must use the configured directory.'
            );
        } finally {
            Config::set('backup.dir', storage_path('backups'));
        }
    }

    // ---- Retention ---------------------------------------------------------

    public function test_retention_follows_the_schedule_that_owns_the_type(): void
    {
        BackupSchedule::create(['backup_type' => 'Full Backup', 'frequency' => 'Daily', 'time' => '02:30 AM', 'retention_days' => 30, 'status' => 'Active']);
        BackupSchedule::create(['backup_type' => 'Transaction Log', 'frequency' => 'Every 15 min', 'time' => '--:--', 'retention_days' => 3, 'status' => 'Active']);
        BackupSchedule::create(['backup_type' => 'Archive', 'frequency' => 'Monthly', 'time' => 'First day 01:00 AM', 'retention_days' => 365, 'status' => 'Active']);

        // min() across active schedules used to be 3, so a 3-day transaction log
        // silently shortened the life of every archive including the yearly one.
        $this->assertSame(30, BackupService::retentionDays('Full Backup'));
        $this->assertSame(3, BackupService::retentionDays('Transaction Log'));
        $this->assertSame(365, BackupService::retentionDays('Archive'));

        // With no type, the conservative answer is the longest retention any
        // active schedule wants, never the shortest.
        $this->assertSame(365, BackupService::retentionDays());
    }

    // ---- Uploaded files must actually be in the archive --------------------

    public function test_the_upload_directory_is_the_one_that_exists(): void
    {
        $directories = BackupService::uploadDirectories();

        // storage/app/public is never created by this application, so archiving
        // only that meant no uploaded file was ever in any backup.
        $this->assertArrayHasKey('private', $directories);
        $this->assertSame(
            storage_path('app/private'),
            BackupService::uploadDirectories()['private']
        );
    }

    // ---- Permissions -------------------------------------------------------

    public function test_a_user_without_admin_cannot_download_a_backup(): void
    {
        $clinician = User::factory()->create();
        $clinician->forceFill(['role' => 'Physician', 'status' => 'Active'])->save();

        $backup = $this->makeHistory('hims_backup_test', null);

        $this->actingAs($clinician->refresh())
            ->get(route('admin.backup-restore.download', $backup))
            ->assertForbidden();
    }

    // ---- Size formatting ---------------------------------------------------

    public function test_size_formatting_does_not_report_a_small_archive_as_zero(): void
    {
        // The old formatter was round(bytes / 1MB, 2), so a 70 KB archive showed
        // "0.07 MB" and anything under ~5 KB showed "0.0 MB".
        $this->assertSame('70 KB', BackupService::formatBytes(71680));
        $this->assertSame('0.3 KB', BackupService::formatBytes(300));
        $this->assertSame('1.5 MB', BackupService::formatBytes(1572864));
        $this->assertStringNotContainsString('0.0 MB', BackupService::formatBytes(71680));
    }

    // ---- Readable export ---------------------------------------------------
    //
    // The archives are AES-256 and Windows Explorer cannot read WinZip AES: it
    // lists the entry and its size, then fails the extraction with an
    // unspecified error, which reads as an empty file. 7-Zip opens it, but
    // assuming the recipient has it installed is not good enough.

    private function makeDumpArchive(string $name = 'hims_backup_export'): BackupHistory
    {
        $zipPath = $this->makeArchive($name, "CREATE TABLE patients (id INT);\nINSERT INTO patients VALUES (1);\n");

        return $this->makeHistory($name, BackupService::relative($zipPath));
    }

    public function test_the_dump_can_be_read_back_with_the_configured_passphrase(): void
    {
        $backup = $this->makeDumpArchive();

        $dump = BackupService::readDump($backup);

        $this->assertStringContainsString('CREATE TABLE patients', $dump['sql']);
        $this->assertCount(1, $dump['entries']);
        $this->assertStringEndsWith('database.sql', $dump['entries'][0]['name']);
        $this->assertGreaterThan(0, $dump['archive_bytes']);
    }

    public function test_reading_a_missing_archive_fails_loudly(): void
    {
        $backup = $this->makeHistory('never-existed', null);

        $this->expectException(\RuntimeException::class);

        BackupService::readDump($backup);
    }

    public function test_an_admin_can_export_a_readable_copy_after_stepping_up(): void
    {
        $admin = $this->makeAdmin();
        $backup = $this->makeDumpArchive();

        // UserFactory sets the password to exactly 'password'.
        $response = $this->actingAs($admin)->post(route('admin.backup-restore.export-readable', $backup), [
            'password' => 'password',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('application/sql', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('READABLE.sql', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('CREATE TABLE patients', $response->getContent());

        // A plaintext dump of every patient record must not be cached anywhere
        // on the way out.
        $this->assertStringContainsString('no-store', (string) $response->headers->get('cache-control'));
    }

    public function test_an_export_without_verification_is_refused_and_logged(): void
    {
        $admin = $this->makeAdmin();
        $backup = $this->makeDumpArchive();

        $response = $this->actingAs($admin)->post(route('admin.backup-restore.export-readable', $backup));

        $response->assertRedirect();
        $response->assertSessionHas('error');

        // activity_logs stores the text in `action`, with severity/status beside it.
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Rejected readable backup export - step-up not satisfied',
            'severity' => 'Warning',
            'status' => 'Failed',
        ]);
    }

    public function test_a_billing_step_up_does_not_authorise_a_data_export(): void
    {
        $admin = $this->makeAdmin();
        $backup = $this->makeDumpArchive();

        // Satisfy a billing step-up the ordinary way, over HTTP.
        $invoice = Invoice::create([
            'invoice_no' => 'INV-STEP-'.strtoupper(uniqid()),
            'patient_id' => $this->makePatientForExport()->id,
            'department' => 'Cardiology',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 100,
            'paid_amount' => 0,
            'status' => 'Unpaid',
        ]);

        $this->actingAs($admin)->post(route('billing.invoices.void', $invoice), [
            'password' => 'password',
            'reason' => 'step-up seeding for a test',
        ]);

        // That verification is genuinely fresh.
        $this->assertTrue(
            (new StepUp)->isFresh(request()),
            'Voiding an invoice should have opened the freshness window.'
        );

        // It must still not authorise releasing the database.
        $this->actingAs($admin)
            ->post(route('admin.backup-restore.export-readable', $backup))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Rejected readable backup export - step-up not satisfied',
        ]);
    }

    private function makePatientForExport(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-EXP-'.strtoupper(uniqid()),
            'first_name' => 'Export',
            'last_name' => 'Subject',
            'birth_date' => '1990-04-04',
            'gender' => 'Male',
        ]);
    }

    public function test_exporting_is_logged_as_a_warning_with_the_operator(): void
    {
        $admin = $this->makeAdmin();
        $backup = $this->makeDumpArchive();

        $this->actingAs($admin)->post(route('admin.backup-restore.export-readable', $backup), [
            'password' => 'password',
        ])->assertOk();

        $log = ActivityLog::where('action', 'like', 'Exported readable database dump%')->first();

        $this->assertNotNull($log, 'Releasing the whole database in plaintext must leave a trail.');
        $this->assertSame('Warning', $log->severity);
        $this->assertSame($admin->id, $log->user_id);

        // And the record says what was released.
        $details = is_array($log->details) ? $log->details : (json_decode((string) $log->details, true) ?: []);
        $this->assertSame($backup->id, $details['backup_id'] ?? null);
        $this->assertGreaterThan(0, $details['dump_bytes'] ?? 0);
    }

    public function test_a_user_without_admin_cannot_export(): void
    {
        $clinician = User::factory()->create();
        $clinician->forceFill(['role' => 'Physician', 'status' => 'Active'])->save();

        $backup = $this->makeDumpArchive();

        $this->actingAs($clinician->refresh())
            ->post(route('admin.backup-restore.export-readable', $backup), ['password' => 'password'])
            ->assertForbidden();
    }

    public function test_exporting_a_missing_archive_says_so_rather_than_erroring(): void
    {
        $admin = $this->makeAdmin();
        $ghost = $this->makeHistory('Full Backup - May 31, 2026', null);

        $response = $this->actingAs($admin)
            ->post(route('admin.backup-restore.export-readable', $ghost), ['password' => 'password']);

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    public function test_the_encrypted_download_is_unchanged_by_the_export_option(): void
    {
        $admin = $this->makeAdmin();
        $backup = $this->makeDumpArchive();

        $download = $this->actingAs($admin)->get(route('admin.backup-restore.download', $backup));

        $download->assertOk();

        // The archive on disk stays encrypted. A plaintext export is a separate,
        // audited action and must not quietly rewrite the stored artifact.
        $body = $download->streamedContent() ?: $download->getContent();
        $this->assertStringStartsWith("PK\x03\x04", $body);
        $this->assertStringNotContainsString('CREATE TABLE patients', $body);

        // And reading it still requires the passphrase.
        $this->assertStringContainsString(
            'CREATE TABLE patients',
            BackupService::readDump($backup->fresh())['sql']
        );
    }
}
