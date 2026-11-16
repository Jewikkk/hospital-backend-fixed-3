<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Hr1AccountImportService;
use App\Services\Hr1SyncException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Sync HR1" button on the Users & Roles page — runs the same HR1 → HIMS
 * import as `php artisan corehr:sync-accounts` and lands back on the page
 * with a status flash. System Administrator only.
 */
class CoreHrSyncController extends Controller
{
    public function sync(Request $request, Hr1AccountImportService $service): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to sync HR1 accounts.');

        if (! (bool) config('corehr.sync.enabled', true)) {
            return back()->with('status', 'HR1 sync is disabled (HR1_SYNC_ENABLED=false). Nothing was imported.');
        }

        try {
            $stats = $service->import(false, $request->user());
        } catch (Hr1SyncException $e) {
            AuditLogger::log(
                'HR1 account sync failed',
                'Administration',
                ['error' => $e->getMessage()],
                'Critical', 'Failed', $request->user()
            );

            return back()->withErrors(['corehr_sync' => 'HR1 sync failed — check the HR1 database connection (HR1_DB_*). Details are in Activity Logs.']);
        }

        $message = "HR1 sync — imported {$stats['imported']} new account request(s)";
        if ($stats['skipped_existing'] > 0) {
            $message .= "; {$stats['skipped_existing']} already known (skipped)";
        }

        return back()->with('status', $message.'.');
    }
}
