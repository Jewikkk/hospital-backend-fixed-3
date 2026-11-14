<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Services\AuditLogger;
use App\Services\MaintenanceSettings;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * 90-day hot retention for activity_logs, 1-year archive retention.
 *
 * Rows older than --retain days are exported to JSON under
 * storage/app/audit-archive/ and then deleted (the sole legal delete
 * path — the MySQL trigger + model guard block everything else).
 * Archive files older than --archive-retention days are pruned.
 */
class AuditPurgeCommand extends Command
{
    protected $signature = 'audit:purge
        {--retain= : Hot rows to keep (days, defaults to System Settings log retention)}
        {--archive-retention=365 : Archive files to keep (days)}
        {--dry-run : Count only, delete nothing}';

    protected $description = 'Archive old activity_logs, prune archives older than 1yr';

    public function handle(): int
    {
        $retain = $this->option('retain') !== null
            ? max(1, (int) $this->option('retain'))
            : MaintenanceSettings::logRetentionDays();
        $archiveRetention = max(1, (int) $this->option('archive-retention'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($retain);

        $count = ActivityLog::where('logged_at', '<', $cutoff)->count();
        if ($count === 0) {
            $this->info('No audit rows older than '.$retain.'d.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("Would archive+delete {$count} audit rows older than {$retain}d.");

            return self::SUCCESS;
        }

        $dir = storage_path('app/audit-archive');
        File::ensureDirectoryExists($dir);
        $file = $dir.'/audit-'.$cutoff->format('Y-m-d').'-'.now()->format('His').'.json';

        // Export in chunks to stay memory-safe.
        $handle = fopen($file, 'w');
        if ($handle === false) {
            $this->error('Could not write archive file.');

            return self::FAILURE;
        }
        fwrite($handle, "[\n");
        $first = true;
        ActivityLog::where('logged_at', '<', $cutoff)->orderBy('id')->chunk(1000, function ($rows) use ($handle, &$first) {
            foreach ($rows as $row) {
                fwrite($handle, ($first ? '' : ",\n").$row->toJson());
                $first = false;
            }
        });
        fwrite($handle, "\n]\n");
        fclose($handle);

        // Bypass the hard-delete block for this command only: drop the
        // MySQL/MariaDB trigger inside a transaction, delete, recreate.
        //
        // `mariadb` is a separate driver name, not an alias, so a strict
        // === 'mysql' test silently skips the whole block on MariaDB — the
        // delete then fails against the still-present trigger, or worse, the
        // trigger was never created in the first place.
        $driver = DB::getDriverName();
        $isMysqlFamily = in_array($driver, ['mysql', 'mariadb'], true);

        define('AUDIT_PURGE_ALLOW_DELETE', true);
        DB::transaction(function () use ($cutoff, $isMysqlFamily) {
            if ($isMysqlFamily) {
                DB::unprepared('DROP TRIGGER IF EXISTS `activity_logs_no_delete`');
            }
            ActivityLog::where('logged_at', '<', $cutoff)->delete();
            if ($isMysqlFamily) {
                DB::unprepared(<<<'SQL'
                    CREATE TRIGGER `activity_logs_no_delete`
                    BEFORE DELETE ON `activity_logs`
                    FOR EACH ROW
                    BEGIN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Deletes on activity_logs are blocked. Use audit:purge.';
                    END
                    SQL);
            }
        });

        $this->info("Archived {$count} rows to ".basename($file).' and purged from hot table.');

        // Prune archives older than 1yr.
        $pruned = 0;
        foreach (File::files($dir) as $archive) {
            if (now()->subDays($archiveRetention)->greaterThan(Carbon::createFromTimestamp($archive->getMTime()))) {
                File::delete($archive->getPathname());
                $pruned++;
            }
        }
        if ($pruned > 0) {
            $this->info("Pruned {$pruned} archive(s) older than {$archiveRetention}d.");
        }

        AuditLogger::log(
            "Archived {$count} audit rows (retention {$retain}d, pruned {$pruned} old archives)",
            'Administration', ['count' => $count], 'Info'
        );

        return self::SUCCESS;
    }

    /**
     * Verify the hash chain (used by tests / periodic integrity checks).
     */
    public static function verifyChain(): bool
    {
        $prev = 'GENESIS';
        $ok = true;
        DB::table('activity_logs')->orderBy('id')->chunk(1000, function ($rows) use (&$prev, &$ok) {
            foreach ($rows as $row) {
                $expected = hash('sha256', implode('|', [
                    $prev,
                    (string) $row->logged_at,
                    (string) ($row->user_id ?? $row->user),
                    (string) $row->action,
                    (string) ($row->details ?? ''),
                ]));
                if ($row->hash_chain !== null && ! hash_equals($expected, (string) $row->hash_chain)) {
                    $ok = false;

                    return false;
                }
                $prev = $row->hash_chain ?? $expected;
            }

            return true;
        });

        return $ok;
    }
}
