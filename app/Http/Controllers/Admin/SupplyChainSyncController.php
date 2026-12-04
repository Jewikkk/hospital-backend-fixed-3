<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\SupplyChainApiException;
use App\Services\SupplyChainApiService;
use App\Services\SupplyChainUserImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Sync LOG1" button on Users & Roles — the web counterpart of
 * `php artisan supplychain:sync-requests`. System Administrator only.
 */
class SupplyChainSyncController extends Controller
{
    public function sync(
        Request $request,
        SupplyChainApiService $api,
        SupplyChainUserImportService $service,
    ): RedirectResponse {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to sync Supply Chain accounts.');

        if (! $api->enabled()) {
            return back()->with('status', 'Supply Chain sync is disabled (SUPPLYCHAIN_SYNC_ENABLED=false). Nothing was imported.');
        }

        try {
            $stats = $service->importAccountRequests(false, $request->user());
        } catch (SupplyChainApiException $e) {
            AuditLogger::log(
                'Supply Chain (LOG1) sync failed',
                'Administration',
                ['error' => $e->getMessage()],
                'Critical', 'Failed', $request->user()
            );

            return back()->withErrors([
                'supplychain_sync' => 'Supply Chain sync failed — check SUPPLYCHAIN_BASE_URL / SUPPLYCHAIN_API_KEY. Details are in Activity Logs.',
            ]);
        }

        $message = "Supply Chain sync — imported {$stats['imported']} new account request(s)";
        if ($stats['skipped_existing'] > 0) {
            $message .= "; {$stats['skipped_existing']} already known (skipped)";
        }

        return back()->with('status', $message.'.');
    }
}
