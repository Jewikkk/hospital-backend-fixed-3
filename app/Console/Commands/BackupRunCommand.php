<?php

namespace App\Console\Commands;

use App\Models\BackupHistory;
use App\Services\AuditLogger;
use App\Services\BackupService;
use App\Services\NotificationSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use ZipArchive;

/**
 * Scheduled encrypted backup (same output as Admin UI runBackup).
 *
 * Honors BackupSchedule retention_days for the expires_at stamp;
 * actual file deletion happens in backup:prune.
 */
class BackupRunCommand extends Command
{
    protected $signature = 'backup:run {--type=Full Backup : Backup type label}';

    protected $description = 'Create an AES-256 encrypted local backup (mysqldump + storage)';

    public function handle(): int
    {
        $timestamp = now()->format('Y-m-d_His');
        $backupName = "hims_backup_{$timestamp}";
        $backupDir = (string) config('backup.dir', storage_path('backups'));
        File::ensureDirectoryExists($backupDir);

        $sqlFile = $backupDir."/{$backupName}.sql";
        $zipFile = $backupDir."/{$backupName}.zip";

        try {
            $zipPassword = BackupService::requireKey();

            // Guarantee Winsock-capable env even under stripped schedulers.
            $childEnv = array_merge(getenv() ?: [], $_ENV ?? []);
            $childEnv['SystemRoot'] = $childEnv['SystemRoot'] ?? ($_SERVER['SystemRoot'] ?? 'C:\\Windows');

            $dumpBin = (string) (env('MYSQLDUMP_PATH', 'mysqldump') ?: 'mysqldump');
            $preflight = Process::env($childEnv)->run([$dumpBin, '--version']);
            if (! $preflight->successful()) {
                throw new \RuntimeException('mysqldump not found. Install MySQL 8 client tools and add to PATH, or set MYSQLDUMP_PATH in .env.');
            }

            $db = config('database.connections.mysql');
            $defaultsFile = tempnam(sys_get_temp_dir(), 'hims_db_');
            File::put($defaultsFile, "[mysqldump]\nuser={$db['username']}\npassword={$db['password']}\n");
            @chmod($defaultsFile, 0600);
            $cmd = [$dumpBin, "--defaults-extra-file={$defaultsFile}", "--host={$db['host']}", '--port='.($db['port'] ?? 3306), '--single-transaction', '--routines', '--triggers', $db['database']];
            $result = Process::env($childEnv)->run($cmd);
            File::delete($defaultsFile);
            if (! $result->successful()) {
                $detail = trim($result->errorOutput().' '.$result->output());
                Log::error('backup:mysqldump failed (scheduler)', ['exit' => $result->exitCode(), 'detail' => mb_substr($detail, -2000)]);
                throw new \RuntimeException('mysqldump failed (exit '.$result->exitCode().'): '.mb_substr($detail !== '' ? $detail : 'no output — is MySQL running?', 0, 500));
            }
            File::put($sqlFile, $result->output());

            $zip = new ZipArchive;
            if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Could not create zip archive.');
            }
            $zip->setPassword($zipPassword);
            $dbEntry = "{$backupName}/database.sql";
            $zip->addFile($sqlFile, $dbEntry);
            BackupService::encryptEntry($zip, $dbEntry, $zipPassword);
            $publicPath = storage_path('app/public');
            if (File::isDirectory($publicPath)) {
                foreach (File::allFiles($publicPath) as $file) {
                    $relative = ltrim(str_replace($publicPath, '', $file->getPathname()), '\\/');
                    $entry = "{$backupName}/storage/{$relative}";
                    $zip->addFile($file->getPathname(), $entry);
                    BackupService::encryptEntry($zip, $entry, $zipPassword);
                }
            }
            $zip->close();
            File::delete($sqlFile);

            $retention = BackupService::retentionDays();
            $backup = BackupHistory::create([
                'backup_name' => $backupName,
                'backup_type' => (string) $this->option('type'),
                'run_at' => now(),
                'size' => round(File::size($zipFile) / 1048576, 2).' MB',
                'status' => 'Success',
                'created_by' => 'Scheduler',
                'storage_path' => "backups/{$backupName}.zip",
                'checksum_sha256' => BackupService::checksum($zipFile),
                'encryption_algorithm' => BackupService::ALGORITHM,
                'encrypted_at' => now(),
                'expires_at' => now()->addDays($retention),
            ]);

            AuditLogger::log("Scheduled backup created: {$backupName}", 'Administration', ['backup_id' => $backup->id], 'Info');
            $this->info("Backup created: {$backupName}");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            File::delete($sqlFile);
            BackupHistory::create([
                'backup_name' => $backupName,
                'backup_type' => (string) $this->option('type'),
                'run_at' => now(),
                'status' => 'Failed',
                'created_by' => 'Scheduler',
            ]);
            AuditLogger::log("Scheduled backup failed: {$backupName}", 'Administration', ['error' => $e->getMessage()], 'Critical', 'Failed');
            $this->notifyBackupFailure($backupName, $e->getMessage());
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Email administrators immediately when System Settings > Notifications
     * has both "Backup failures" and Email Notifications ON. Never throws:
     * alerting must not mask the original backup error.
     */
    private function notifyBackupFailure(string $backupName, string $error): void
    {
        try {
            if (! NotificationSettings::backupFailures()
                || ! NotificationSettings::email()
            ) {
                return;
            }
            $recipients = NotificationSettings::adminEmails();
            if ($recipients === []) {
                return;
            }
            foreach ($recipients as $email) {
                Mail::raw(
                    "Scheduled backup {$backupName} failed: {$error}\nCheck Admin > Backup & Restore.",
                    fn ($m) => $m->to($email)->subject("HIMS backup failed: {$backupName}")
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
