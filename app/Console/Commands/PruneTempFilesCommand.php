<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\MaintenanceSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Delete stale temp files per System Settings > System Maintenance >
 * "Auto-purge temp files" (Daily / Weekly Mondays / Monthly 1st /
 * Disabled). Only touches storage/app/tmp and files older than 7 days;
 * safe no-op when there is nothing to clean.
 */
class PruneTempFilesCommand extends Command
{
    protected $signature = 'maintenance:prune-temp';

    protected $description = 'Delete temp files older than 7 days per the auto-purge schedule';

    public function handle(): int
    {
        $frequency = MaintenanceSettings::purgeFrequency();

        if ($frequency === 'Disabled') {
            $this->info('Temp-file auto-purge is disabled in System Settings.');

            return self::SUCCESS;
        }

        if (! MaintenanceSettings::shouldPurgeToday()) {
            $this->info("Temp-file auto-purge ({$frequency}) is not due today.");

            return self::SUCCESS;
        }

        $dir = storage_path('app/tmp');
        if (! File::isDirectory($dir)) {
            $this->info('Nothing to purge: no temp directory.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays(7)->getTimestamp();
        $deleted = 0;
        foreach (File::allFiles($dir) as $file) {
            try {
                if ($file->getMTime() < $cutoff && File::delete($file->getPathname())) {
                    $deleted++;
                }
            } catch (\Throwable $e) {
                $this->warn('Skipped '.$file->getFilename().': '.$e->getMessage());
            }
        }

        AuditLogger::log(
            "Pruned {$deleted} temp file(s) older than 7 days",
            'Administration',
            ['count' => $deleted, 'frequency' => $frequency]
        );
        $this->info("Pruned {$deleted} temp file(s).");

        return self::SUCCESS;
    }
}
