<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Hr3ApiException;
use App\Services\Hr3ApiService;
use App\Services\Hr3UserImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Sync HR3" button on Users & Roles — the web counterpart of
 * `php artisan hr3:sync-users` (which also runs every 5 minutes via the
 * scheduler). System Administrator only.
 */
class Hr3SyncController extends Controller
{
    public function sync(
        Request $request,
        Hr3ApiService $api,
        Hr3UserImportService $service,
    ): RedirectResponse {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to sync HR3 accounts.');

        if (! $api->enabled()) {
            return back()->with('status', 'HR3 sync is disabled (HR3_SYNC_ENABLED=false). Nothing was imported.');
        }

        try {
            $stats = $service->import(false, $request->user());
        } catch (Hr3ApiException $e) {
            AuditLogger::log(
                'HR3 sync failed',
                'Administration',
                ['error' => $e->getMessage()],
                'Critical', 'Failed', $request->user()
            );

            return back()->withErrors([
                'hr3_sync' => 'HR3 sync failed — check HR3_BASE_URL / HR3_API_KEY. Details are in Activity Logs.',
            ]);
        }

        $message = "HR3 sync — imported {$stats['imported']} new account request(s)";
        if ($stats['skipped_existing'] > 0) {
            $message .= "; {$stats['skipped_existing']} already known (skipped)";
        }
        if ($stats['skipped_scope'] > 0) {
            $message .= "; {$stats['skipped_scope']} out of scope (skipped)";
        }

        return back()->with('status', $message.'.');
    }
}
