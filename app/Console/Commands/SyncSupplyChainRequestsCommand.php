<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\SupplyChainApiException;
use App\Services\SupplyChainApiService;
use App\Services\SupplyChainUserImportService;
use Illuminate\Console\Command;

/**
 * Pull LOG1's pending account-creation queue into HIMS pending requests.
 */
class SyncSupplyChainRequestsCommand extends Command
{
    protected $signature = 'supplychain:sync-requests
                            {--dry-run : List without writing}
                            {--status=pending : pending or all}';

    protected $description = 'Pull LOG1 (Supply Chain) account requests into HIMS pending requests';

    public function handle(SupplyChainApiService $api, SupplyChainUserImportService $service): int
    {
        if (! $api->enabled()) {
            $this->warn('Supply Chain sync is disabled (SUPPLYCHAIN_SYNC_ENABLED=false). Nothing was imported.');

            return self::FAILURE;
        }

        try {
            $stats = $service->importAccountRequests(
                (bool) $this->option('dry-run'),
                null,
                (string) $this->option('status')
            );
        } catch (SupplyChainApiException $e) {
            $this->error($e->getMessage());
            AuditLogger::log('Supply Chain (LOG1) account-request sync failed', 'Administration', ['error' => $e->getMessage()], 'Critical', 'Failed');

            return self::FAILURE;
        }

        $this->info("LOG1 account-request sync complete — imported {$stats['imported']}; skipped {$stats['skipped_existing']}; rejected {$stats['rejected']}"
            .($this->option('dry-run') ? ' (dry run)' : '').'.');

        return self::SUCCESS;
    }
}
