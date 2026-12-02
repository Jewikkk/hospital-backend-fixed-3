<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\SupplyChainApiException;
use App\Services\SupplyChainApiService;
use App\Services\SupplyChainUserImportService;
use Illuminate\Console\Command;

/**
 * Pull the Supply Chain (LOG1) staff roster into the pending-account queue.
 *
 * GET-only against their API; a System Administrator still decides which
 * requests become real HIMS users. Safe to re-run any number of times.
 */
class SyncSupplyChainUsersCommand extends Command
{
    protected $signature = 'supplychain:sync-users
                            {--dry-run : List the accounts that would be imported, change nothing}';

    protected $description = 'Import Supply Chain (LOG1) staff as pending account requests in HIMS';

    public function handle(
        SupplyChainApiService $api,
        SupplyChainUserImportService $service,
    ): int {
        if (! $api->enabled()) {
            $this->warn('Supply Chain sync is disabled (SUPPLYCHAIN_SYNC_ENABLED=false). Nothing was imported.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        try {
            $stats = $service->import($dryRun);
        } catch (SupplyChainApiException $e) {
            $this->error($e->getMessage());
            AuditLogger::log(
                'Supply Chain (LOG1) sync failed',
                'Administration',
                ['error' => $e->getMessage(), 'terminal' => $e->terminal],
                'Critical', 'Failed'
            );

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->info('Dry run — nothing was imported. Candidates:');
            $this->table(
                ['LOG1 id', 'Name', 'Email', 'LOG1 role', 'HIMS role (suggested)'],
                collect($stats['candidates'])->map(fn (array $r) => [
                    $r['external_ref'], $r['name'], $r['email'], $r['payload']['role'] ?? '—', $r['suggested_role'] ?? '—',
                ])->all()
            );
            $this->info('Would import '.count($stats['candidates']).' account(s); already known: '.$stats['skipped_existing']);

            return self::SUCCESS;
        }

        $this->info("Supply Chain sync complete — imported {$stats['imported']} account request(s); "
            ."already known: {$stats['skipped_existing']}, inactive: {$stats['skipped_inactive']}, rejected: {$stats['rejected']}.");

        return self::SUCCESS;
    }
}
