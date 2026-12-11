<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\FleetApiException;
use App\Services\FleetApiService;
use App\Services\FleetUserImportService;
use Illuminate\Console\Command;

/**
 * Pull the Fleet Management (LOG2) staff roster into the pending-account queue.
 *
 * GET-only against their API; a System Administrator still decides which
 * requests become real HIMS users. Safe to re-run any number of times.
 */
class SyncFleetUsersCommand extends Command
{
    protected $signature = 'fleet:sync-users
                            {--dry-run : List the accounts that would be imported, change nothing}';

    protected $description = 'Import Fleet Management (LOG2) staff as pending account requests in HIMS';

    public function handle(
        FleetApiService $api,
        FleetUserImportService $service,
    ): int {
        if (! $api->enabled()) {
            $this->warn('Fleet Management sync is disabled (FLEET_SYNC_ENABLED=false). Nothing was imported.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        try {
            $stats = $service->import($dryRun);
        } catch (FleetApiException $e) {
            $this->error($e->getMessage());
            AuditLogger::log(
                'Fleet Management (LOG2) sync failed',
                'Administration',
                ['error' => $e->getMessage(), 'terminal' => $e->terminal],
                'Critical', 'Failed'
            );

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->info('Dry run — nothing was imported. Candidates:');
            $this->table(
                ['LOG2 id', 'Name', 'Email', 'LOG2 role', 'HIMS role (suggested)'],
                collect($stats['candidates'])->map(fn (array $r) => [
                    $r['external_ref'], $r['name'], $r['email'], $r['payload']['role'] ?? '—', $r['suggested_role'] ?? '—',
                ])->all()
            );
            $this->info('Would import '.count($stats['candidates']).' account(s); already known: '.$stats['skipped_existing']);

            return self::SUCCESS;
        }

        $this->info("Fleet Management sync complete — imported {$stats['imported']} account request(s); "
            ."already known: {$stats['skipped_existing']}, inactive: {$stats['skipped_inactive']}, rejected: {$stats['rejected']}.");

        return self::SUCCESS;
    }
}
