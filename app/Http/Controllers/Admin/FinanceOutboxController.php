<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\PostGlEntryJob;
use App\Models\GlJournalOutbox;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

/**
 * Read-only view of what BDMS has tried to post to FIN-CORE, plus an audited
 * manual re-queue for terminal rows after the account map or endpoint is fixed.
 */
class FinanceOutboxController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->canAccessModule('admin'), 403, 'You do not have access to the integration outbox.');

        $filters = $request->validate([
            'status' => ['nullable', 'in:PENDING,POSTED,REJECTED,FAILED'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $query = GlJournalOutbox::query();
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('event_key', 'like', $term)
                    ->orWhere('document_no', 'like', $term)
                    ->orWhere('claim_no', 'like', $term);
            });
        }

        $rows = $query->orderByDesc('id')->paginate(25)->withQueryString();
        $counts = GlJournalOutbox::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        return view('pages.admin.finance-outbox', [
            'rows' => $rows,
            'counts' => $counts,
            'filters' => $filters,
        ]);
    }

    public function retry(Request $request, GlJournalOutbox $outbox)
    {
        abort_unless($request->user()->canAccessModule('admin'), 403, 'You do not have access to the integration outbox.');

        if ($outbox->status === GlJournalOutbox::STATUS_POSTED) {
            return back()->withErrors(['status' => 'This entry is already posted and cannot be re-queued.']);
        }

        $outbox->queueForRetry();
        PostGlEntryJob::dispatch($outbox->id);

        AuditLogger::log(
            "Re-queued FIN-CORE GL entry {$outbox->event_key} for delivery",
            'Integrations',
            ['outbox_id' => $outbox->id, 'event_key' => $outbox->event_key],
            'Warning',
            'Success',
            $request->user()
        );

        return back()->with('status', "Entry {$outbox->event_key} re-queued for delivery.");
    }
}
