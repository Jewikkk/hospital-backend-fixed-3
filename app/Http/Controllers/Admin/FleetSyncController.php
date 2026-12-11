<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\FleetApiException;
use App\Services\FleetApiService;
use App\Services\FleetUserImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Sync LOG2" button on Users & Roles — the web counterpart of
 * `php artisan fleet:sync-requests`. System Administrator only.
 */
class FleetSyncController extends Controller
{
    public function sync(
        Request $request,
        FleetApiService $api,
        FleetUserImportService $service,
    ): RedirectResponse {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to sync Fleet Management accounts.');

        if (! $api->enabled()) {
            return back()->with('status', 'Fleet Management sync is disabled (FLEET_SYNC_ENABLED=false). Nothing was imported.');
        }

        try {
            $stats = $service->importAccountRequests(false, $request->user());
        } catch (FleetApiException $e) {
            AuditLogger::log(
                'Fleet Management (LOG2) sync failed',
                'Administration',
                ['error' => $e->getMessage()],
                'Critical', 'Failed', $request->user()
            );

            return back()->withErrors([
                'fleet_sync' => 'Fleet Management sync failed — check FLEET_BASE_URL / FLEET_API_KEY. Details are in Activity Logs.',
            ]);
        }

        $message = "Fleet Management sync — imported {$stats['imported']} new account request(s)";
        if ($stats['skipped_existing'] > 0) {
            $message .= "; {$stats['skipped_existing']} already known (skipped)";
        }

        return back()->with('status', $message.'.');
    }
}
