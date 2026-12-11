<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\Hr3ApiException;
use App\Services\Hr3ApiService;
use App\Services\Hr3UserImportService;
use Illuminate\Console\Command;

/**
 * Pull HR3 accounts into the pending-account queue.
 *
 * Runs automatically every 5 minutes via the scheduler (routes/console.php)
 * and on demand from the Users & Roles "Sync HR3" button — all three call
 * the same import service. GET-only against their API; a System
 * Administrator still decides which requests become real HIMS users.
 * Safe to re-run any number of times (idempotent).
 */
class SyncHr3UsersCommand extends Command
{
    protected $signature = 'hr3:sync-users
                            {--dry-run : List the accounts that would be imported, change nothing}';

    protected $description = 'Import HR3 accounts as pending account requests in HIMS';

    public function handle(
        Hr3ApiService $api,
        Hr3UserImportService $service,
    ): int {
        if (! $api->enabled()) {
            $this->warn('HR3 sync is disabled (HR3_SYNC_ENABLED=false). Nothing was imported.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        try {
            $stats = $service->import($dryRun);
        } catch (Hr3ApiException $e) {
            $this->error($e->getMessage());
            AuditLogger::log(
                'HR3 sync failed',
                'Administration',
                ['error' => $e->getMessage(), 'terminal' => $e->terminal],
                'Critical', 'Failed'
            );

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->info('Dry run — nothing was imported. Candidates:');
            $this->table(
                ['HR3 id', 'Name', 'Email', 'HR3 role', 'HIMS role (suggested)'],
                collect($stats['candidates'])->map(fn (array $r) => [
                    $r['external_ref'], $r['name'], $r['email'], $r['payload']['role'] ?? '—', $r['suggested_role'] ?? '—',
                ])->all()
            );
            $this->info('Would import '.count($stats['candidates']).' account(s); already known: '.$stats['skipped_existing']);

            return self::SUCCESS;
        }

        $this->info("HR3 sync complete — imported {$stats['imported']} account request(s); "
            ."already known: {$stats['skipped_existing']}, inactive: {$stats['skipped_inactive']}, out of scope: {$stats['skipped_scope']}, rejected: {$stats['rejected']}.");

        return self::SUCCESS;
    }
}
