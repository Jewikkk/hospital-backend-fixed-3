<?php

namespace App\Console\Commands;

use App\Models\BackupHistory;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Enforce retention_days: delete expired backup zips from local disk.
 * Rows are kept with status=Expired for history (file gone).
 */
class BackupPruneCommand extends Command
{
    protected $signature = 'backup:prune {--dry-run : Count only, delete nothing}';

    protected $description = 'Delete expired local backup files per retention_days';

    public function handle(): int
    {
        $expired = BackupHistory::where('status', 'Success')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get();

        // Legacy rows without expires_at: fall back to file age vs schedule.
        $fallbackDays = \App\Services\BackupService::retentionDays();
        $legacy = BackupHistory::where('status', 'Success')
            ->whereNull('expires_at')
            ->where('run_at', '<', now()->subDays($fallbackDays))
            ->get();

        $all = $expired->concat($legacy);
        if ($all->isEmpty()) {
            $this->info('No expired backups.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("Would prune {$all->count()} expired backup(s).");

            return self::SUCCESS;
        }

        $pruned = 0;
        foreach ($all as $backup) {
            $path = storage_path($backup->storage_path ?? "backups/{$backup->backup_name}.zip");
            if (File::exists($path)) {
                File::delete($path);
            }
            $backup->forceFill(['status' => 'Expired'])->saveQuietly();
            $pruned++;
        }

        AuditLogger::log("Pruned {$pruned} expired backup(s)", 'Administration', ['count' => $pruned], 'Info');
        $this->info("Pruned {$pruned} expired backup(s).");

        return self::SUCCESS;
    }
}
