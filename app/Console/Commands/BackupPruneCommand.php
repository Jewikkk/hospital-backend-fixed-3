<?php

namespace App\Console\Commands;

use App\Models\BackupHistory;
use App\Services\AuditLogger;
use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Enforce retention_days: delete expired backup archives from local disk.
 *
 * Rows are kept with status=Expired for the audit trail, so the history page keeps
 * showing that a backup happened. That means the download and restore actions
 * must cope with a row whose file is gone - they now say so explicitly rather
 * than presenting a link that silently returns nothing.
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
        $fallbackDays = BackupService::retentionDays();
        $legacy = BackupHistory::where('status', 'Success')
            ->whereNull('expires_at')
            ->where('run_at', '<', now()->subDays($fallbackDays))
            ->get();

        $all = $expired->concat($legacy)->unique('id');
        if ($all->isEmpty()) {
            $this->info('No expired backups.');

            return self::SUCCESS;
        }

        // Only rows with a real archive are worth counting: a seeded row with no
        // file has nothing to prune and reporting it as pruned is noise.
        $withFiles = $all->filter(fn (BackupHistory $b) => BackupService::hasArtifact($b));

        if ($this->option('dry-run')) {
            $this->info("Would prune {$withFiles->count()} expired archive(s) across {$all->count()} expired row(s).");

            return self::SUCCESS;
        }

        $pruned = 0;
        $alreadyGone = 0;

        foreach ($all as $backup) {
            $path = BackupService::resolve($backup);

            if ($path !== null && File::exists($path)) {
                File::delete($path);
                $pruned++;
            } else {
                $alreadyGone++;
            }

            $backup->forceFill(['status' => 'Expired'])->saveQuietly();
        }

        AuditLogger::log(
            "Pruned {$pruned} expired backup archive(s)",
            'Administration',
            ['pruned' => $pruned, 'already_absent' => $alreadyGone],
            'Info'
        );

        $this->info("Pruned {$pruned} archive(s); {$alreadyGone} row(s) had no file on disk.");

        return self::SUCCESS;
    }
}
