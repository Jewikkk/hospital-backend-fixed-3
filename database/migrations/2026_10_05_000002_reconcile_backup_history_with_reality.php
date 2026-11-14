<?php

use App\Models\BackupHistory;
use App\Services\BackupService;
use Illuminate\Database\Migrations\Migration;

/**
 * Reconcile existing backup history with reality.
 *
 * The seeder used to insert six backup_history rows that never had an archive
 * behind them: status Success, invented sizes like "85.42 GB", storage_path NULL.
 * The download action rebuilt a path from the display name, found no file, and
 * returned a 302 with no attachment and zero bytes - while the page rendered a
 * Download link for every one of them. So the backup list opened with six rows
 * that all downloaded nothing, which looks like working history and is not.
 *
 * This cleans up databases that were seeded before the seeder was fixed, so the
 * correction does not require a reseed and destroying real data.
 *
 * Deliberately conservative: a row is only removed when there is provably no
 * archive for it anywhere - no recorded path, and no file matching its name. A
 * row that has a file is never touched.
 *
 * The second half recomputes expires_at for real archives. retentionDays() used
 * to take min() across all active schedules, so a 3-day Transaction Log schedule
 * silently shortened the life of every backup including a Full Backup that was
 * assigned 30 days by its own schedule - and prune would then delete good
 * archives early.
 */
return new class extends Migration
{
    public function up(): void
    {
        $removed = 0;
        $recalibrated = 0;

        foreach (BackupHistory::whereIn('status', ['Success', 'Failed'])->get() as $backup) {
            $hasArchive = BackupService::hasArtifact($backup);

            if (! $hasArchive) {
                // No recorded path and no file on disk: this row describes a run
                // whose output never existed. Keeping it would keep offering a
                // download that returns nothing.
                $backup->forceFill(['size' => null])->saveQuietly();
                $backup->delete();
                $removed++;

                continue;
            }

            // The size column stored round(bytes / 1MB, 2), so a genuine 70 KB
            // archive read "0.07 MB" and anything under ~5 KB read "0.0 MB" -
            // indistinguishable from an empty file. Recompute from the real bytes.
            $path = BackupService::resolve($backup);
            $actualBytes = $path !== null && is_file($path) ? filesize($path) : 0;

            if ($actualBytes > 0) {
                $backup->forceFill(['size' => BackupService::formatBytes((int) $actualBytes)])->saveQuietly();
            }

            $expectedDays = BackupService::retentionDays(
                $backup->backup_type ?: null
            );

            if ($expectedDays < 1) {
                continue;
            }

            $expectedExpiry = $backup->run_at?->copy()->addDays($expectedDays) ?? now()->addDays($expectedDays);

            // Only push an expiry out. Never bring one forward, which would
            // delete archives this migration was only meant to protect.
            if (! $backup->expires_at || $backup->expires_at->lt($expectedExpiry)) {
                $backup->forceFill(['expires_at' => $expectedExpiry])->saveQuietly();
                $recalibrated++;
            }
        }

        if ($removed > 0 || $recalibrated > 0) {
            logger()->info('backup history reconciled', [
                'removed_phantom_rows' => $removed,
                'expiry_recalibrated' => $recalibrated,
            ]);
        }
    }

    public function down(): void
    {
        // Deleted rows described backups that never existed; recreating them
        // would reinstate the exact defect this migration removes. There is
        // nothing meaningful to roll back to.
    }
};
