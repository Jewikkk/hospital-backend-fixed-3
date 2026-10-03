<?php

namespace Tests\Feature;

use App\Models\BackupHistory;
use App\Models\BackupSchedule;
use App\Models\User;
use App\Services\BackupService;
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

        $zip = new \ZipArchive();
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

    protected function tearDown(): void
    {
        foreach (File::allFiles(BackupService::dir()) as $file) {
            if (str_contains($file->getFilename(), 'hims_backup_test')) {
                File::delete($file->getPathname());
            }
        }

        parent::tearDown();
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

        $zip = new \ZipArchive();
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
}