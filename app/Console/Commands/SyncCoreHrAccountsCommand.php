<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\Hr1AccountImportService;
use App\Services\Hr1SyncException;
use Illuminate\Console\Command;

/**
 * Import HR1 (Core HR) accounts as pending requests — an admin reviews
 * them on Users & Roles and creates the actual accounts there, exactly
 * like any other partner request.
 *
 * Read-only against HR1's database; safe to re-run anytime.
 */
class SyncCoreHrAccountsCommand extends Command
{
    protected $signature = 'corehr:sync-accounts
                            {--dry-run : List the accounts that would be imported, change nothing}';

    protected $description = 'Import new HR1 (Core HR) accounts into the pending account requests queue';

    public function handle(Hr1AccountImportService $service): int
    {
        if (! (bool) config('corehr.sync.enabled', true)) {
            $this->warn('HR1 sync is disabled (HR1_SYNC_ENABLED=false). Nothing was imported.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        try {
            $stats = $service->import($dryRun);
        } catch (Hr1SyncException $e) {
            $this->error($e->getMessage());
            AuditLogger::log(
                'HR1 account sync failed',
                'Administration',
                ['error' => $e->getMessage()],
                'Critical', 'Failed'
            );

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->info('Dry run — nothing was imported. Candidates:');
            $this->table(
                ['HR1 id', 'Name', 'Email', 'HR1 role', 'emp_id'],
                collect($stats['candidates'])->map(fn (array $r) => [
                    $r['hr1_user_id'], $r['name'], $r['email'], $r['hr1_role'], $r['emp_id'],
                ])->all()
            );
            $this->info('Would import '.count($stats['candidates']).' account(s); already known: '.$stats['skipped_existing']);

            return self::SUCCESS;
        }

        $this->info("HR1 sync complete — imported {$stats['imported']} account request(s); already known (skipped): {$stats['skipped_existing']}.");

        return self::SUCCESS;
    }
}
