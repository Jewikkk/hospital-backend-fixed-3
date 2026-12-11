<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\FleetApiException;
use App\Services\FleetApiService;
use App\Services\FleetUserImportService;
use Illuminate\Console\Command;

/**
 * Pull LOG2's pending account-creation queue into HIMS pending requests.
 */
class SyncFleetRequestsCommand extends Command
{
    protected $signature = 'fleet:sync-requests
                            {--dry-run : List without writing}
                            {--status=pending : pending or all}';

    protected $description = 'Pull LOG2 (Fleet Management) account requests into HIMS pending requests';

    public function handle(FleetApiService $api, FleetUserImportService $service): int
    {
        if (! $api->enabled()) {
            $this->warn('Fleet Management sync is disabled (FLEET_SYNC_ENABLED=false). Nothing was imported.');

            return self::FAILURE;
        }

        try {
            $stats = $service->importAccountRequests(
                (bool) $this->option('dry-run'),
                null,
                (string) $this->option('status')
            );
        } catch (FleetApiException $e) {
            $this->error($e->getMessage());
            AuditLogger::log('Fleet Management (LOG2) account-request sync failed', 'Administration', ['error' => $e->getMessage()], 'Critical', 'Failed');

            return self::FAILURE;
        }

        $this->info("LOG2 account-request sync complete — imported {$stats['imported']}; skipped {$stats['skipped_existing']}; rejected {$stats['rejected']}"
            .($this->option('dry-run') ? ' (dry run)' : '').'.');

        return self::SUCCESS;
    }
}
