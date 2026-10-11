<?php

namespace App\Http\Controllers\Archive;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\ArchiveEvent;
use App\Models\Claim;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\ScheduledReport;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Archive Center: one read-only record-management page across modules.
 *
 * Archived rows stay exactly where their module left them (soft-deleted,
 * history intact); this controller only gathers them for display, with
 * per-module visibility (canAccessModule) and per-row restore actions
 * that post back to each module's own restore route — where eligibility
 * is re-checked and a reason is required. Permanent deletion stays
 * separate and restricted, and never exists for medical/financial rows.
 */
class ArchiveCenterController extends Controller
{
    public const MODULES = [
        'emrs' => ['label' => 'EMRS · Medical Records', 'module' => 'emr'],
        'bdms' => ['label' => 'BDMS · Billing', 'module' => 'billing'],
        'hics' => ['label' => 'HICS · Insurance Claims', 'module' => 'claims'],
        'hads' => ['label' => 'HADS · Analytics', 'module' => 'analytics'],
        'sas' => ['label' => 'SAS · Administration', 'module' => 'admin'],
    ];

    public function index(Request $request)
    {
        $user = $request->user();

        $visible = [];
        foreach (self::MODULES as $key => $meta) {
            if ($user->canAccessModule($meta['module'])) {
                $visible[$key] = $meta;
            }
        }
        abort_unless($visible !== [], 403, 'You do not have access to the Archive Center.');

        $validated = $request->validate([
            'module' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:255'],
        ]);

        $module = $validated['module'] ?? 'all';
        if ($module !== 'all' && ! isset($visible[$module])) {
            $module = 'all';
        }
        $search = trim((string) ($validated['search'] ?? ''));
        $status = trim((string) ($validated['status'] ?? ''));

        $counts = $this->counts($visible, $search);
        $statusOptions = $module === 'all' ? [] : $this->statusOptions($module);

        if ($module === 'all') {
            $sections = [];
            foreach (array_keys($visible) as $key) {
                $sections[$key] = [
                    'meta' => $visible[$key],
                    'total' => $counts[$key] ?? 0,
                    'records' => $this->records($key, $search, '', 6),
                ];
            }

            return view('pages.archive.center', [
                'visibleModules' => $visible,
                'activeModule' => 'all',
                'sections' => $sections,
                'records' => null,
                'counts' => $counts,
                'totalArchived' => array_sum($counts),
                'restoredThisMonth' => $this->restoredThisMonth(),
                'search' => $search,
                'status' => '',
                'statusOptions' => [],
            ]);
        }

        $paginated = $this->records($module, $search, $status, 10, true);

        return view('pages.archive.center', [
            'visibleModules' => $visible,
            'activeModule' => $module,
            'sections' => [],
            'records' => $paginated,
            'counts' => $counts,
            'totalArchived' => array_sum($counts),
            'restoredThisMonth' => $this->restoredThisMonth(),
            'search' => $search,
            'status' => $status,
            'statusOptions' => $statusOptions,
        ]);
    }

    /** Archived-row totals per visible module (search-scoped, for the cards). */
    private function counts(array $visible, string $search): array
    {
        $counts = [];
        foreach (array_keys($visible) as $key) {
            $counts[$key] = $this->baseQuery($key, $search, '')->count();
        }

        return $counts;
    }

    private function restoredThisMonth(): int
    {
        return ArchiveEvent::where('action', ArchiveEvent::ACTION_RESTORE)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
    }

    /** Distinct business statuses on archived rows, for the status filter. */
    private function statusOptions(string $module): array
    {
        return match ($module) {
            'emrs' => Patient::onlyTrashed()->distinct()->orderBy('status')->pluck('status')->filter()->values()->all(),
            'bdms' => Invoice::onlyTrashed()->withDrafts()->distinct()->orderBy('status')->pluck('status')->filter()->values()->all(),
            'hics' => Claim::onlyTrashed()->distinct()->orderBy('status')->pluck('status')->filter()->values()->all(),
            'hads' => ScheduledReport::onlyTrashed()->distinct()->orderBy('status')->pluck('status')->filter()->values()->all(),
            'sas' => User::onlyTrashed()->distinct()->orderBy('status')->pluck('status')->filter()->values()->all(),
            default => [],
        };
    }

    /**
     * Normalized archived-record cards for one module.
     *
     * @return array<int,array<string,mixed>>|object paginator when $paginate
     */
    private function records(string $module, string $search, string $status, int $limit, bool $paginate = false)
    {
        $query = $this->baseQuery($module, $search, $status)->orderByDesc('deleted_at');

        $rows = $paginate ? $query->paginate($limit)->withQueryString() : $query->limit($limit)->get();

        $items = collect($paginate ? $rows->items() : $rows)->map(fn ($row) => $this->card($module, $row))->all();

        if ($paginate) {
            $rows->setCollection(collect($items));

            return $rows;
        }

        return $items;
    }

    private function baseQuery(string $module, string $search, string $status)
    {
        return match ($module) {
            'emrs' => $this->patientQuery($search, $status),
            'bdms' => $this->invoiceQuery($search, $status),
            'hics' => $this->claimQuery($search, $status),
            'hads' => $this->scheduleQuery($search, $status),
            'sas' => $this->userQuery($search, $status),
            default => Patient::query()->whereRaw('1 = 0'),
        };
    }

    private function patientQuery(string $search, string $status)
    {
        $query = Patient::onlyTrashed()->withCount('admissions');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('patient_no', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        return $query;
    }

    private function invoiceQuery(string $search, string $status)
    {
        // withDrafts: discarded drafts archive alongside voided invoices.
        $query = Invoice::onlyTrashed()->withDrafts()
            ->with('patient:id,patient_no,first_name,middle_name,last_name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        return $query;
    }

    private function claimQuery(string $search, string $status)
    {
        $query = Claim::onlyTrashed()->with('patient:id,patient_no,first_name,last_name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('claim_no', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        return $query;
    }

    private function scheduleQuery(string $search, string $status)
    {
        $query = ScheduledReport::onlyTrashed();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('report_name', 'like', "%{$search}%")
                    ->orWhere('frequency', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        return $query;
    }

    private function userQuery(string $search, string $status)
    {
        $query = User::onlyTrashed();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('emp_id', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        return $query;
    }

    /**
     * One display card: title, reference, reason, actor, timestamp, the
     * module's own restore endpoint, and the record's event history.
     *
     * @return array<string,mixed>
     */
    private function card(string $module, object $row): array
    {
        $base = [
            'module' => $module,
            'id' => $row->id,
            'archived_at' => $row->deleted_at,
            'archive_reason' => $row->archive_reason,
            'archived_by' => $row->archived_by,
            'history' => $this->historyFor($module, $row->id),
        ];

        return match ($module) {
            'emrs' => $base + [
                'kind' => 'Patient Record',
                'title' => $row->full_name,
                'ref' => $row->patient_no,
                'status' => $row->status,
                'restore_route' => route('emr.patients.restore', $row->id),
                'restore_modal' => 'reason',
            ],
            'bdms' => $base + [
                'kind' => $row->isDraft() ? 'Billing Draft (discarded)' : 'Billing Invoice',
                'title' => $row->invoice_no,
                'ref' => $row->patient?->patient_no ?? '',
                'status' => $row->status,
                'restore_route' => route('billing.invoices.restore', $row->id),
                // Restoring posts to the same un-void endpoint: un-discarding
                // a draft moves no money, but the shared step-up keeps one
                // code path for every privileged billing reversal.
                'restore_modal' => 'stepup',
                'is_draft' => $row->isDraft(),
            ],
            'hics' => $base + [
                'kind' => 'Insurance Claim',
                'title' => $row->claim_no,
                'ref' => $row->patient?->patient_no ?? '',
                'status' => $row->status,
                'restore_route' => route('claims.restore', $row->id),
                'restore_modal' => 'reason',
            ],
            'hads' => $base + [
                'kind' => 'Scheduled Report',
                'title' => $row->report_name,
                'ref' => $row->frequency ?? '',
                'status' => $row->status,
                'restore_route' => route('analytics.reports.schedule.restore', $row->id),
                'restore_modal' => 'reason',
            ],
            'sas' => $base + [
                'kind' => 'User Account',
                'title' => $row->name,
                'ref' => $row->email ?? '',
                'status' => $row->status,
                'restore_route' => route('admin.users.restore', $row->id),
                'restore_modal' => 'reason',
            ],
            default => $base,
        };
    }

    private function historyFor(string $module, int $id): array
    {
        $type = match ($module) {
            'emrs' => 'patient',
            'bdms' => 'invoice',
            'hics' => 'claim',
            'hads' => 'schedule',
            'sas' => 'user',
            default => $module,
        };

        // Draft discards are recorded under type 'draft'.
        $query = ArchiveEvent::where('record_id', $id)
            ->where(function ($q) use ($type) {
                $q->where('record_type', $type);
                if ($type === 'invoice') {
                    $q->orWhere('record_type', 'draft');
                }
            })
            ->orderByDesc('created_at')
            ->limit(10)
            ->get(['action', 'reason', 'actor_name', 'created_at']);

        return $query->all();
    }
}
