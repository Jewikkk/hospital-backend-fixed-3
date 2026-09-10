<?php

namespace App\Http\Controllers\Claims;

use App\Http\Controllers\Controller;

use App\Http\Requests\Claims\ReviewClaimRequest;
use App\Http\Requests\Claims\UploadClaimDocumentRequest;
use App\Models\ActivityLog;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\Admission;
use App\Services\BillingSettings;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ClaimsController extends Controller
{
    public function show(Request $request, Claim $claim)
    {
        // IDOR defense: verify claims module access.
        abort_unless(
            $request->user()->canAccessModule('claims'),
            403,
            'You do not have access to this claim.'
        );

        $claim->load(['patient', 'admission', 'documents']);
        return view('pages.claims.claim-detail', compact('claim'));
    }

    public function dashboard()
    {
        $claims = Claim::with(['patient', 'admission'])->orderByDesc('date_filed')->paginate(10);
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
        $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();

        $totalThisMonth = Claim::where('date_filed', '>=', $startOfMonth)->count();
        $totalLastMonth = Claim::whereBetween('date_filed', [$startOfLastMonth, $endOfLastMonth])->count();
        $approvedThisMonth = Claim::where('status', 'Approved')->where('date_approved', '>=', $startOfMonth)->count();
        $approvedLastMonth = Claim::where('status', 'Approved')->whereBetween('date_approved', [$startOfLastMonth, $endOfLastMonth])->count();
        $rejectedThisMonth = Claim::where('status', 'Rejected')->where('date_filed', '>=', $startOfMonth)->count();
        $rejectedLastMonth = Claim::where('status', 'Rejected')->whereBetween('date_filed', [$startOfLastMonth, $endOfLastMonth])->count();
        $valueThisMonth = (float) Claim::where('date_filed', '>=', $startOfMonth)->sum('amount_claimed');
        $valueLastMonth = (float) Claim::whereBetween('date_filed', [$startOfLastMonth, $endOfLastMonth])->sum('amount_claimed');
        $approvedValueThisMonth = (float) Claim::where('status', 'Approved')->where('date_approved', '>=', $startOfMonth)->sum('amount_approved');
        $approvedValueLastMonth = (float) Claim::where('status', 'Approved')->whereBetween('date_approved', [$startOfLastMonth, $endOfLastMonth])->sum('amount_approved');

        $decidedThisMonth = $approvedThisMonth + $rejectedThisMonth;
        $decidedLastMonth = $approvedLastMonth + $rejectedLastMonth;
        $approvalRateThisMonth = $decidedThisMonth > 0 ? round(($approvedThisMonth / $decidedThisMonth) * 100, 1) : 0;
        $approvalRateLastMonth = $decidedLastMonth > 0 ? round(($approvedLastMonth / $decidedLastMonth) * 100, 1) : 0;

        $stats = [
            'total' => Claim::count(),
            'pending' => Claim::whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])->count(),
            'approved' => Claim::where('status', 'Approved')->count(),
            'rejected' => Claim::where('status', 'Rejected')->count(),
            'approval_rate' => $approvalRateThisMonth,
            'total_value' => Claim::sum('amount_claimed'),
        ];

        $deltas = [
            'total' => $totalLastMonth > 0 ? round((($totalThisMonth - $totalLastMonth) / $totalLastMonth) * 100, 1) : 0,
            'approved' => $approvedLastMonth > 0 ? round((($approvedThisMonth - $approvedLastMonth) / $approvedLastMonth) * 100, 1) : 0,
            'rejected' => $rejectedLastMonth > 0 ? round((($rejectedThisMonth - $rejectedLastMonth) / $rejectedLastMonth) * 100, 1) : 0,
            'total_value' => $valueLastMonth > 0 ? round((($valueThisMonth - $valueLastMonth) / $valueLastMonth) * 100, 1) : 0,
            'approved_value' => $approvedValueLastMonth > 0 ? round((($approvedValueThisMonth - $approvedValueLastMonth) / $approvedValueLastMonth) * 100, 1) : 0,
            'approval_rate' => $approvalRateLastMonth > 0 ? round($approvalRateThisMonth - $approvalRateLastMonth, 1) : 0,
        ];

        // Activity feed from ActivityLog
        $recentActivity = ActivityLog::where('module', 'Claims')
            ->orderByDesc('logged_at')
            ->take(5)
            ->get()
            ->map(fn ($log) => [
                'action' => $log->action,
                'time' => $log->logged_at->diffForHumans(),
            ]);

        // Insights
        $insights = [];
        if ($deltas['approval_rate'] > 0) {
            $insights[] = "Approval rate increased by {$deltas['approval_rate']}% from last month.";
        }
        $topRejectionProvider = Claim::where('status', 'Rejected')
            ->select('insurance_provider', DB::raw('count(*) as cnt'))
            ->groupBy('insurance_provider')
            ->orderByDesc('cnt')
            ->first();
        if ($topRejectionProvider) {
            $rejectionCount = Claim::where('status', 'Rejected')->count();
            $rejectionPct = $rejectionCount > 0 ? round(($topRejectionProvider->cnt / $rejectionCount) * 100, 1) : 0;
            $insights[] = "{$topRejectionProvider->insurance_provider} has the highest rejection rate at {$rejectionPct}%.";
        }

        // --- Chart data ---

        // Claims Status Trend: daily counts for the last 11 days
        $trendLabels = [];
        $trendTotal = [];
        $trendApproved = [];
        $trendRejected = [];
        $trendPending = [];
        for ($i = 10; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i);
            $trendLabels[] = $day->format('M d');
            $dayStart = $day->copy()->startOfDay();
            $dayEnd = $day->copy()->endOfDay();
            $trendTotal[] = Claim::whereBetween('date_filed', [$dayStart, $dayEnd])->count();
            $trendApproved[] = Claim::where('status', 'Approved')->whereBetween('date_approved', [$dayStart, $dayEnd])->count();
            $trendRejected[] = Claim::where('status', 'Rejected')->whereBetween('date_filed', [$dayStart, $dayEnd])->count();
            $trendPending[] = Claim::whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])->whereBetween('date_filed', ['<', $dayEnd])->where(function ($q) use ($dayEnd) {
                $q->whereNull('date_approved')->orWhere('date_approved', '>', $dayEnd);
            })->count();
        }

        // HMO Provider Distribution (already dynamic, kept)
        $providerTotals = Claim::select('insurance_provider', DB::raw('count(*) as cnt'))
            ->groupBy('insurance_provider')
            ->orderByDesc('cnt')
            ->get();
        $totalClaims = $providerTotals->sum('cnt') ?: 1;
        $hmoLabels = $providerTotals->pluck('insurance_provider')->toArray();
        $hmoData = $providerTotals->map(fn ($p) => round(($p->cnt / $totalClaims) * 100, 1))->toArray();

        // Department breakdown (was hardcoded 86/64/40... in blade)
        $departmentRaw = Claim::leftJoin('admissions', 'claims.admission_id', '=', 'admissions.id')
            ->select(DB::raw("COALESCE(admissions.department, 'Unknown') as dept"), DB::raw('count(*) as cnt'))
            ->groupBy('dept')
            ->orderByDesc('cnt')
            ->get();
        $deptTotal = $departmentRaw->sum('cnt') ?: 1;
        $topDepts = $departmentRaw->take(5);
        $othersCnt = $departmentRaw->skip(5)->sum('cnt');
        $departmentBreakdown = $topDepts->map(fn ($d) => [
            'label' => $d->dept ?: 'Unknown',
            'count' => (int) $d->cnt,
            'pct' => round(($d->cnt / $deptTotal) * 100, 1),
        ])->values()->all();
        if ($othersCnt > 0) {
            $departmentBreakdown[] = [
                'label' => 'Others',
                'count' => (int) $othersCnt,
                'pct' => round(($othersCnt / $deptTotal) * 100, 1),
            ];
        }
        // For bar width relative to max
        $deptMax = $departmentRaw->max('cnt') ?: 1;

        // Rejection reasons (was hardcoded Incomplete Docs etc)
        $rejectionRaw = Claim::where('status', 'Rejected')
            ->whereNotNull('rejection_reason')
            ->select('rejection_reason', DB::raw('count(*) as cnt'))
            ->groupBy('rejection_reason')
            ->orderByDesc('cnt')
            ->get();
        $rejectionTotal = $rejectionRaw->sum('cnt') ?: 1;
        $rejectionReasons = $rejectionRaw->take(5)->map(fn ($r) => [
            'label' => $r->rejection_reason,
            'count' => (int) $r->cnt,
            'pct' => round(($r->cnt / $rejectionTotal) * 100, 1),
        ])->values()->all();
        $rejectionMax = $rejectionRaw->max('cnt') ?: 1;

        // Aging of pending claims (was hardcoded 28/15/9/6/4)
        $pendingClaims = Claim::whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])
            ->get(['date_filed', 'days_pending']);
        $agingBuckets = [
            '0 - 7 Days' => 0,
            '8 - 15 Days' => 0,
            '16 - 30 Days' => 0,
            '31 - 60 Days' => 0,
            'Over 60 Days' => 0,
        ];
        $pendingTotal = $pendingClaims->count();
        $totalDays = 0;
        foreach ($pendingClaims as $c) {
            // Prefer stored days_pending if present, otherwise compute from date_filed
            $days = $c->days_pending ?? ($c->date_filed ? Carbon::now()->diffInDays(Carbon::parse($c->date_filed)) : 0);
            $totalDays += $days;
            if ($days <= 7) $agingBuckets['0 - 7 Days']++;
            elseif ($days <= 15) $agingBuckets['8 - 15 Days']++;
            elseif ($days <= 30) $agingBuckets['16 - 30 Days']++;
            elseif ($days <= 60) $agingBuckets['31 - 60 Days']++;
            else $agingBuckets['Over 60 Days']++;
        }
        $agingData = [];
        $agingMax = max($agingBuckets) ?: 1;
        foreach ($agingBuckets as $label => $cnt) {
            $agingData[] = [
                'label' => $label,
                'count' => $cnt,
                'pct' => $pendingTotal > 0 ? round(($cnt / $pendingTotal) * 100, 1) : 0,
            ];
        }
        $avgDaysPending = $pendingTotal > 0 ? round($totalDays / $pendingTotal, 1) : 0;

        // Pipeline "For Approval" was hardcoded 48 — make dynamic as Approved with payment_status pending
        $forApprovalCount = Claim::where('status', 'Approved')->whereIn('payment_status', ['Pending', 'Partially Paid'])->count();
        // Fallback if no such granularity, use For Review count
        if ($forApprovalCount === 0) {
            $forApprovalCount = Claim::where('status', 'For Review')->count();
        }

        // Approval rate gauge
        $approvalRate = $stats['approval_rate'];

        $chartData = [
            'trend' => [
                'labels' => $trendLabels,
                'total' => $trendTotal,
                'approved' => $trendApproved,
                'rejected' => $trendRejected,
                'pending' => $trendPending,
            ],
            'hmo' => ['labels' => $hmoLabels, 'data' => $hmoData],
            'approval_rate' => $approvalRate,
        ];

        return view('pages.claims.dashboard', compact('claims', 'stats', 'chartData', 'deltas', 'recentActivity', 'insights', 'departmentBreakdown', 'rejectionReasons', 'agingData', 'avgDaysPending', 'forApprovalCount', 'deptMax', 'rejectionMax', 'agingMax'));
    }

    public function pending()
    {
        $search = trim((string) request('search'));
        $status = request('status');
        $dateFrom = request('date_from');
        $dateTo = request('date_to');

        $query = Claim::with(['patient', 'admission'])
            ->whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization']);

        $this->applyClaimFilters($query);

        if (in_array($status, ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])) {
            $query->where('status', $status);
        }

        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('date_filed', '>=', $dateFrom);
        }

        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('date_filed', '<=', $dateTo);
        }

        $claims = $query->orderByDesc('date_filed')->paginate(10)->withQueryString();

        if (request()->ajax()) {
            return view('pages.claims.partials.pending-claims-table', compact('claims'))->render();
        }

        // Whole-ledger stats so the KPI cards stay stable while the
        // table itself is paginated/filtered.
        $base = Claim::whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization']);
        $stats = [
            'total_pending' => (clone $base)->count(),
            'for_review' => (clone $base)->where('status', 'For Review')->count(),
            'awaiting' => (clone $base)->where('status', 'Awaiting Requirements')->count(),
            'authorization' => (clone $base)->where('status', 'Pending Authorization')->count(),
            'verification' => (clone $base)->where('status', 'Document Verification')->count(),
            'amount_pending' => (float) (clone $base)->sum('amount_claimed'),
        ];

        return view('pages.claims.pending', [
            'claims' => $claims,
            'stats' => $stats,
            'providers' => $this->distinctClaimValues('insurance_provider'),
            'claimTypes' => $this->distinctClaimValues('insurance_provider'),
            'departments' => Admission::query()->select('department')->distinct()->orderBy('department')->pluck('department'),
            'chartData' => $this->pendingChartData(),
            'deltas' => $this->computeClaimDeltas($stats, ['total_pending', 'for_review', 'awaiting', 'authorization', 'verification', 'amount_pending']),
            'patients' => \App\Models\Patient::orderBy('last_name')->orderBy('first_name')->get(['id', 'patient_no', 'first_name', 'last_name']),
            'admissions' => Admission::orderByDesc('admission_date')->limit(100)->get(['id', 'admission_no', 'patient_id']),
            'defaultProvider' => BillingSettings::defaultInsuranceProvider(),
        ]);
    }

    private function pendingChartData(): array
    {
        $base = Claim::whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization']);
        $forReview = (clone $base)->where('status', 'For Review')->count();
        $awaiting = (clone $base)->where('status', 'Awaiting Requirements')->count();
        $authorization = (clone $base)->where('status', 'Pending Authorization')->count();
        $verification = (clone $base)->where('status', 'Document Verification')->count();

        return [
            'status_donut' => [
                'labels' => ['For Review', 'Awaiting Requirements', 'Pending Authorization', 'Document Verification'],
                'data' => [$forReview, $awaiting, $authorization, $verification],
            ],
        ];
    }

    public function approved()
    {
        $dateFrom = request('date_from');
        $dateTo = request('date_to');

        $query = Claim::with(['patient', 'admission'])->where('status', 'Approved');

        $this->applyClaimFilters($query);

        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('date_approved', '>=', $dateFrom);
        }

        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('date_approved', '<=', $dateTo);
        }

        $claims = $query->orderByDesc('date_approved')->paginate(10)->withQueryString();

        if (request()->ajax()) {
            return view('pages.claims.partials.approved-claims-table', compact('claims'))->render();
        }

        $decided = Claim::whereIn('status', ['Approved', 'Rejected'])->count();
        $approvedBase = Claim::where('status', 'Approved');
        $stats = [
            'total_approved' => (clone $approvedBase)->count(),
            'amount_approved' => (float) (clone $approvedBase)->sum('amount_approved'),
            'avg_claim' => (clone $approvedBase)->avg('amount_approved'),
            'approval_rate' => $decided > 0 ? round(((clone $approvedBase)->count() / $decided) * 100, 1) : 0,
            'paid_amount' => (float) (clone $approvedBase)->where('payment_status', 'Paid')->sum('amount_approved'),
            'outstanding' => (float) (clone $approvedBase)->whereIn('payment_status', ['Pending', 'Partially Paid'])->sum('amount_approved'),
        ];

        return view('pages.claims.approved', [
            'claims' => $claims,
            'stats' => $stats,
            'providers' => $this->distinctClaimValues('insurance_provider'),
            'claimTypes' => $this->distinctClaimValues('claim_type'),
            'paymentStatuses' => $this->distinctClaimValues('payment_status'),
            'departments' => Admission::query()->select('department')->distinct()->orderBy('department')->pluck('department'),
            'chartData' => $this->approvedChartData(),
            'deltas' => $this->computeClaimDeltas($stats, ['total_approved', 'amount_approved', 'avg_claim', 'approval_rate', 'paid_amount', 'outstanding']),
        ]);
    }

    private function approvedChartData(): array
    {
        $approvedBase = Claim::where('status', 'Approved');

        // Approved Claims Trend: daily for last 6 data points
        $trendLabels = [];
        $trendAmount = [];
        $trendCount = [];
        for ($i = 5; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i * 2);
            $trendLabels[] = $day->format('M d');
            $dayStart = $day->copy()->startOfDay();
            $dayEnd = $day->copy()->endOfDay();
            $trendAmount[] = round((float) (clone $approvedBase)->whereBetween('date_approved', [$dayStart, $dayEnd])->sum('amount_approved') / 1000000, 2);
            $trendCount[] = (clone $approvedBase)->whereBetween('date_approved', [$dayStart, $dayEnd])->count();
        }

        // Top providers donut
        $providerTotals = (clone $approvedBase)->select('insurance_provider', DB::raw('count(*) as cnt'))
            ->groupBy('insurance_provider')
            ->orderByDesc('cnt')
            ->get();
        $totalApproved = $providerTotals->sum('cnt') ?: 1;

        // Payment status donut
        $paymentTotals = (clone $approvedBase)->select('payment_status', DB::raw('count(*) as cnt'))
            ->groupBy('payment_status')
            ->orderByDesc('cnt')
            ->get();
        $totalPaidBase = $paymentTotals->sum('cnt') ?: 1;

        return [
            'trend' => [
                'labels' => $trendLabels,
                'amount' => $trendAmount,
                'count' => $trendCount,
            ],
            'top_providers' => [
                'labels' => $providerTotals->pluck('insurance_provider')->toArray(),
                'data' => $providerTotals->map(fn ($p) => round(($p->cnt / $totalApproved) * 100, 1))->toArray(),
            ],
            'payment_status' => [
                'labels' => $paymentTotals->pluck('payment_status')->toArray(),
                'data' => $paymentTotals->map(fn ($p) => round(($p->cnt / $totalPaidBase) * 100, 1))->toArray(),
            ],
        ];
    }

    public function rejected()
    {
        $appealStatus = request('appeal_status');
        $rejectionReason = request('rejection_reason');
        $reviewer = request('reviewer');
        $dateFrom = request('date_from');
        $dateTo = request('date_to');

        $query = Claim::with(['patient', 'admission'])->where('status', 'Rejected');

        $this->applyClaimFilters($query);

        if ($appealStatus !== null && $appealStatus !== '') {
            $query->where('appeal_status', $appealStatus);
        }

        if ($rejectionReason !== null && $rejectionReason !== '') {
            $query->where('rejection_reason', $rejectionReason);
        }

        if ($reviewer !== null && $reviewer !== '') {
            $query->where('reviewer', $reviewer);
        }

        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('date_filed', '>=', $dateFrom);
        }

        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('date_filed', '<=', $dateTo);
        }

        $claims = $query->orderByDesc('date_filed')->paginate(10)->withQueryString();

        if (request()->ajax()) {
            return view('pages.claims.partials.rejected-claims-table', compact('claims'))->render();
        }

        $rejectedBase = Claim::where('status', 'Rejected');
        $rejectedCount = (clone $rejectedBase)->count();
        $decided = Claim::whereIn('status', ['Approved', 'Rejected'])->count();
        $stats = [
            'total_rejected' => $rejectedCount,
            'rejected_amount' => (float) (clone $rejectedBase)->sum('amount_rejected'),
            'appeal_eligible' => (clone $rejectedBase)->where('appeal_status', 'Eligible')->count(),
            'returned' => (clone $rejectedBase)->where('appeal_status', 'Returned')->count(),
            // Uses the existing days_pending column (already tracked on
            // every claim) rather than a computed date diff, since
            // rejected claims don't reliably have date_approved set.
            'processing_time' => $rejectedCount > 0 ? round((clone $rejectedBase)->avg('days_pending'), 1) : 0,
            'rejection_rate' => $decided > 0 ? round(($rejectedCount / $decided) * 100, 1) : 0,
        ];

        return view('pages.claims.rejected', [
            'claims' => $claims,
            'stats' => $stats,
            'providers' => $this->distinctClaimValues('insurance_provider'),
            'claimTypes' => $this->distinctClaimValues('claim_type'),
            'rejectionReasons' => $this->distinctClaimValues('rejection_reason'),
            'appealStatuses' => $this->distinctClaimValues('appeal_status'),
            'reviewers' => $this->distinctClaimValues('reviewer'),
            'departments' => Admission::query()->select('department')->distinct()->orderBy('department')->pluck('department'),
            'chartData' => $this->rejectedChartData(),
            'deltas' => $this->computeClaimDeltas($stats, ['total_rejected', 'rejected_amount', 'appeal_eligible', 'returned', 'processing_time', 'rejection_rate']),
        ]);
    }

    private function rejectedChartData(): array
    {
        $rejectedBase = Claim::where('claims.status', 'Rejected');

        // Rejection Trend: daily rejected amount for last 6 data points
        $trendLabels = [];
        $trendAmount = [];
        for ($i = 5; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i * 2);
            $trendLabels[] = $day->format('M d');
            $dayStart = $day->copy()->startOfDay();
            $dayEnd = $day->copy()->endOfDay();
            $trendAmount[] = round((float) (clone $rejectedBase)->whereBetween('date_filed', [$dayStart, $dayEnd])->sum('amount_rejected'));
        }

        // Providers with most rejections donut
        $providerTotals = (clone $rejectedBase)->select('insurance_provider', DB::raw('count(*) as cnt'))
            ->groupBy('insurance_provider')
            ->orderByDesc('cnt')
            ->get();
        $totalRejected = $providerTotals->sum('cnt') ?: 1;

        // Department rejection rate bar chart
        $deptRejections = (clone $rejectedBase)
            ->join('admissions', 'claims.admission_id', '=', 'admissions.id')
            ->select('admissions.department', DB::raw('count(*) as cnt'))
            ->groupBy('admissions.department')
            ->orderByDesc('cnt')
            ->get();
        $totalDeptClaims = Claim::join('admissions', 'claims.admission_id', '=', 'admissions.id')
            ->select('admissions.department', DB::raw('count(*) as cnt'))
            ->groupBy('admissions.department')
            ->get();
        $deptMap = $totalDeptClaims->pluck('cnt', 'department')->toArray();

        $deptLabels = [];
        $deptRates = [];
        foreach ($deptRejections as $dept) {
            $deptLabels[] = $dept->department ?: 'Unknown';
            $totalForDept = $deptMap[$dept->department] ?? 1;
            $deptRates[] = round(($dept->cnt / $totalForDept) * 100, 1);
        }

        return [
            'trend' => [
                'labels' => $trendLabels,
                'amount' => $trendAmount,
            ],
            'providers' => [
                'labels' => $providerTotals->pluck('insurance_provider')->toArray(),
                'data' => $providerTotals->map(fn ($p) => round(($p->cnt / $totalRejected) * 100, 1))->toArray(),
            ],
            'departments' => [
                'labels' => $deptLabels,
                'data' => $deptRates,
            ],
        ];
    }

    public function documents(Request $request)
    {
        $perPage = min((int) $request->input('per_page', 10), 100);
        $query = ClaimDocument::with('claim.patient');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('document_name', 'like', "%{$search}%")
                  ->orWhere('document_type', 'like', "%{$search}%")
                  ->orWhere('linked_to', 'like', "%{$search}%")
                  ->orWhere('uploaded_by', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('claim', function ($cq) use ($search) {
                      $cq->where('claim_no', 'like', "%{$search}%")
                         ->orWhereHas('patient', function ($pq) use ($search) {
                             $pq->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%");
                         });
                  });
            });
        }
        if ($request->filled('document_type')) {
            $query->where('document_type', $request->input('document_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('insurance_provider')) {
            $query->whereHas('claim', fn ($cq) => $cq->where('insurance_provider', $request->input('insurance_provider')));
        }

        $documents = $query->orderByDesc('date_uploaded')->paginate($perPage)->withQueryString();

        $allDocs = ClaimDocument::with('claim.patient')->get();
        $totalMb = round($allDocs->sum(fn ($d) => $this->parseDocSizeMb($d->size)), 1);
        $stats = [
            'total_docs' => $allDocs->count(),
            'uploaded' => $allDocs->where('status', 'Verified')->count(),
            'file_size' => $totalMb,
            'pending_verify' => $allDocs->where('status', 'Pending')->count(),
            'expiring_soon' => $allDocs->filter(fn ($d) => $d->date_uploaded && \App\Services\MaintenanceSettings::isExpiringSoon($d->date_uploaded))->count(),
        ];
        $folderCounts = $allDocs->countBy('document_type');
        $storageTop = $allDocs->groupBy('document_type')
            ->map(fn ($docs, $type) => ['name' => $type, 'mb' => round($docs->sum(fn ($d) => $this->parseDocSizeMb($d->size)), 1)])
            ->sortByDesc('mb')->take(4)->values();

        // Compute deltas for documents stats
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
        $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();
        $totalThisMonth = ClaimDocument::where('date_uploaded', '>=', $startOfMonth)->count();
        $totalLastMonth = ClaimDocument::whereBetween('date_uploaded', [$startOfLastMonth, $endOfLastMonth])->count();
        $verifiedThisMonth = ClaimDocument::where('status', 'Verified')->where('date_uploaded', '>=', $startOfMonth)->count();
        $verifiedLastMonth = ClaimDocument::where('status', 'Verified')->whereBetween('date_uploaded', [$startOfLastMonth, $endOfLastMonth])->count();
        $pendingThisMonth = ClaimDocument::where('status', 'Pending')->where('date_uploaded', '>=', $startOfMonth)->count();
        $pendingLastMonth = ClaimDocument::where('status', 'Pending')->whereBetween('date_uploaded', [$startOfLastMonth, $endOfLastMonth])->count();

        $deltas = [
            'total_docs' => $totalLastMonth > 0 ? round((($totalThisMonth - $totalLastMonth) / $totalLastMonth) * 100, 1) : 0,
            'uploaded' => $verifiedLastMonth > 0 ? round((($verifiedThisMonth - $verifiedLastMonth) / $verifiedLastMonth) * 100, 1) : 0,
            'pending_verify' => $pendingLastMonth > 0 ? round((($pendingThisMonth - $pendingLastMonth) / $pendingLastMonth) * 100, 1) : 0,
        ];

        $claims = Claim::orderByDesc('date_filed')->get(['id', 'claim_no']);
        $uploadLimitMb = (int) (\App\Services\MaintenanceSettings::maxUploadKb() / 1024);
        $uploadAccepts = implode(', ', array_map(fn ($e) => strtoupper($e), \App\Services\MaintenanceSettings::allowedExtensions()));
        $documentTypes = [
            'Claim Form',
            'Medical Document',
            'Required Document',
            'Supporting Document',
            'Billing Document',
            'Insurance Document',
            'Authorization Document',
        ];

        $chartData = $this->documentsChartData();
        $storageTotalMb = max(1, $totalMb);
        $chartData['storage'] = [
            'labels' => $storageTop->pluck('name')->all(),
            'data' => $storageTop->map(fn ($row) => round(($row['mb'] / $storageTotalMb) * 100, 1))->all(),
            'used' => $totalMb,
            'count' => $allDocs->count(),
        ];

        return view('pages.claims.documents', compact('documents', 'stats', 'claims', 'documentTypes', 'chartData', 'deltas', 'folderCounts', 'storageTop', 'uploadLimitMb', 'uploadAccepts'));
    }

    /**
     * AJAX endpoint — returns only the table rows + pagination for
     * a filtered/sorted claim documents query.
     */
    public function documentsData(Request $request)
    {
        $perPage = min((int) $request->input('per_page', 10), 100);
        $query = ClaimDocument::with('claim.patient');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('document_name', 'like', "%{$search}%")
                  ->orWhere('document_type', 'like', "%{$search}%")
                  ->orWhere('linked_to', 'like', "%{$search}%")
                  ->orWhere('uploaded_by', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('claim', function ($cq) use ($search) {
                      $cq->where('claim_no', 'like', "%{$search}%")
                         ->orWhereHas('patient', function ($pq) use ($search) {
                             $pq->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%");
                         });
                  });
            });
        }
        if ($request->filled('document_type')) {
            $query->where('document_type', $request->input('document_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('insurance_provider')) {
            $query->whereHas('claim', fn ($cq) => $cq->where('insurance_provider', $request->input('insurance_provider')));
        }

        $documents = $query->orderByDesc('date_uploaded')->paginate($perPage)->withQueryString();

        $statusClass = static function ($status) {
            return match ($status) {
                'Verified' => 'verified',
                'Pending' => 'pending',
                default => 'unverified',
            };
        };

        $html = view('pages.claims.partials.document-table', compact('documents', 'statusClass'))->render();
        $pagination = view('pages.claims.partials.document-pagination', compact('documents'))->render();

        return response()->json(['html' => $html, 'pagination' => $pagination]);
    }

    private function documentsChartData(): array
    {
        $documents = ClaimDocument::query();

        // Documents by type donut
        $typeTotals = (clone $documents)->select('document_type', DB::raw('count(*) as cnt'))
            ->groupBy('document_type')
            ->orderByDesc('cnt')
            ->get();
        $totalDocs = $typeTotals->sum('cnt') ?: 1;

        // Verification status donut
        $statusTotals = (clone $documents)->select('status', DB::raw('count(*) as cnt'))
            ->groupBy('status')
            ->orderByDesc('cnt')
            ->get();
        $totalForStatus = $statusTotals->sum('cnt') ?: 1;

        // Top providers by documents donut
        $providerTotals = (clone $documents)
            ->join('claims', 'claim_documents.claim_id', '=', 'claims.id')
            ->select('claims.insurance_provider', DB::raw('count(*) as cnt'))
            ->groupBy('claims.insurance_provider')
            ->orderByDesc('cnt')
            ->get();
        $totalForProviders = $providerTotals->sum('cnt') ?: 1;

        // Documents trend: uploaded vs verified for last 6 data points
        $trendLabels = [];
        $trendUploaded = [];
        $trendVerified = [];
        for ($i = 5; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i * 2);
            $trendLabels[] = $day->format('M d');
            $dayStart = $day->copy()->startOfDay();
            $dayEnd = $day->copy()->endOfDay();
            $trendUploaded[] = (clone $documents)->whereBetween('date_uploaded', [$dayStart, $dayEnd])->count();
            $trendVerified[] = (clone $documents)->where('status', 'Verified')->whereBetween('date_uploaded', [$dayStart, $dayEnd])->count();
        }

        // Storage donut (rough estimate based on file sizes)
        $totalSize = (float) ClaimDocument::sum(DB::raw("CASE WHEN size LIKE '%MB%' THEN CAST(REPLACE(size, ' MB', '') AS DECIMAL) WHEN size LIKE '%KB%' THEN CAST(REPLACE(size, ' KB', '') AS DECIMAL) / 1024 ELSE 0 END"));
        $totalStorage = config('filesystems.disks.local.root', storage_path()) ? 500 : 500; // assume 500MB total
        $usedPercent = min(round(($totalSize / $totalStorage) * 100, 1), 100);

        return [
            'type_donut' => [
                'labels' => $typeTotals->pluck('document_type')->toArray(),
                'data' => $typeTotals->map(fn ($t) => round(($t->cnt / $totalDocs) * 100, 1))->toArray(),
            ],
            'verification_donut' => [
                'labels' => $statusTotals->pluck('status')->toArray(),
                'data' => $statusTotals->map(fn ($s) => round(($s->cnt / $totalForStatus) * 100, 1))->toArray(),
            ],
            'providers_donut' => [
                'labels' => $providerTotals->pluck('insurance_provider')->toArray(),
                'data' => $providerTotals->map(fn ($p) => round(($p->cnt / $totalForProviders) * 100, 1))->toArray(),
            ],
            'trend' => [
                'labels' => $trendLabels,
                'uploaded' => $trendUploaded,
                'verified' => $trendVerified,
            ],
            'storage' => [
                'used' => $usedPercent,
                'free' => round(100 - $usedPercent, 1),
            ],
        ];
    }

    /**
     * Attach an uploaded document to a claim. The file is stored on the
     * public disk under claim-documents/ and referenced from
     * claim_documents.file_path.
     */
    public function storeClaimDocument(UploadClaimDocumentRequest $request)
    {
        if (!auth()->check() || !auth()->user()->canEditModule('claims')) {
            abort(403, 'You do not have permission to upload claim documents.');
        }

        $validated = $request->validated();

        $claim = Claim::findOrFail($validated['claim_id']);

        $file = $request->file('document');
        $path = $file->storeAs(
            'claim-documents',
            now()->format('Ymd_His') . '_' . preg_replace('/[^\w.\-]/', '_', $file->getClientOriginalName()),
            'local'
        );

        $document = ClaimDocument::create([
            'claim_id' => $claim->id,
            'document_name' => $file->getClientOriginalName(),
            'document_type' => $validated['document_type'] ?? 'Claim Form',
            'linked_to' => $validated['linked_to'] ?? 'Claim',
            'uploaded_by' => auth()->user()->name,
            'date_uploaded' => now(),
            'status' => 'Pending',
            'size' => $this->formatFileSize($file->getSize()),
            'file_path' => $path,
        ]);

        \App\Services\AuditLogger::log(
            "Uploaded document '{$document->document_name}' to claim {$claim->claim_no}",
            'Claims',
            [
                'document_id' => $document->id,
                'claim_id' => $claim->id,
                'claim_no' => $claim->claim_no,
                'document_type' => $document->document_type,
                'size' => $document->size,
            ]
        );

        return redirect()->route('claims.documents')
            ->with('success', "Document '{$document->document_name}' attached to claim {$claim->claim_no}.");
    }

    /**
     * Mark a claim document Verified (or send it back to Pending).
     * This is the enforcement behind System Settings > Documents >
     * "Require verification for uploaded documents" and Insurance >
     * "Require document verification before submission".
     */
    public function verifyClaimDocument(Request $request, ClaimDocument $document)
    {
        $this->authorizeClaimsEdit();

        $validated = $request->validate([
            'status' => ['required', \Illuminate\Validation\Rule::in(['Verified', 'Pending'])],
        ]);

        $document->update(['status' => $validated['status']]);
        $claim = $document->claim()->with('documents')->first();

        \App\Services\AuditLogger::log(
            "Marked document '{$document->document_name}' as {$validated['status']} on claim {$claim->claim_no}",
            'Claims',
            ['document_id' => $document->id, 'claim_id' => $claim->id, 'claim_no' => $claim->claim_no, 'status' => $validated['status']]
        );

        // System Settings > Insurance > "Auto-submit eligible claims": when the
        // last document becomes verified, move a waiting claim to review.
        $autoNote = '';
        if ($validated['status'] === 'Verified'
            && BillingSettings::autoSubmitClaims()
            && ! BillingSettings::hasUnverifiedDocuments($claim)
            && in_array($claim->status, ['Awaiting Requirements', 'Document Verification', 'Pending'], true)
        ) {
            $claim->update(['status' => 'Pending', 'next_action' => 'For Review']);
            \App\Services\AuditLogger::log(
                "Auto-submitted claim {$claim->claim_no} — all documents verified",
                'Claims',
                ['claim_id' => $claim->id, 'claim_no' => $claim->claim_no, 'status' => $claim->status]
            );
            $autoNote = ' All documents are now verified — claim auto-submitted for review.';
        }

        return redirect()->back()
            ->with('success', "Document '{$document->document_name}' marked as {$validated['status']}.{$autoNote}");
    }

    /**
     * Download the physical file attached to a claim document.
     */
    public function downloadClaimDocument(Request $request, ClaimDocument $document)
    {
        if ($document->file_path === null || !\Storage::disk('local')->exists($document->file_path)) {
            return redirect()->route('claims.documents')
                ->with('error', "No file is attached to '{$document->document_name}'.");
        }

        // System Settings > Documents > Default Watermark: stamped on the
        // served response (no PDF/image toolkit is installed for binary
        // stamping) and recorded in the audit trail.
        $watermark = \App\Services\MaintenanceSettings::watermark();

        \App\Services\AuditLogger::log(
            "Downloaded document '{$document->document_name}'",
            'Claims',
            [
                'document_id' => $document->id,
                'claim_no' => $document->claim->claim_no ?? null,
                'watermark' => $watermark,
            ]
        );

        return \Storage::disk('local')->download(
            $document->file_path,
            $document->document_name,
            $watermark !== 'None' ? ['X-HIMS-Watermark' => $watermark] : []
        );
    }

    /**
     * Parse stored size strings ("1.2 MB", "800 KB", "300 B") back to MB.
     */
    private function parseDocSizeMb(?string $size): float
    {
        if (! is_string($size) || ! preg_match('/([\d.]+)\s*(B|KB|MB|GB)/i', $size, $m)) {
            return 0.0;
        }
        $value = (float) $m[1];

        return match (strtoupper($m[2])) {
            'GB' => $value * 1024,
            'MB' => $value,
            'KB' => $value / 1024,
            default => $value / 1048576,
        };
    }

    private function formatFileSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }

    /**
     * Shared claim filters for the Pending / Approved / Rejected lists.
     * Page-specific filters (sub-status, appeal, dates) are applied by
     * each controller method; this covers the common ones.
     */
    private function applyClaimFilters($query): void
    {
        $search = trim((string) request('search'));
        $provider = request('provider');
        $claimType = request('claim_type');
        $department = request('department');
        $paymentStatus = request('payment_status');
        $minAmount = request('min_amount');
        $maxAmount = request('max_amount');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('claim_no', 'like', "%{$search}%")
                    ->orWhere('insurance_provider', 'like', "%{$search}%")
                    ->orWhere('reviewer', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    })
                    ->orWhereHas('admission', function ($a) use ($search) {
                        $a->where('admission_no', 'like', "%{$search}%");
                    });
            });
        }

        if ($provider !== null && $provider !== '') {
            $query->where('insurance_provider', $provider);
        }

        if ($claimType !== null && $claimType !== '') {
            $query->where('claim_type', $claimType);
        }

        if ($paymentStatus !== null && $paymentStatus !== '') {
            $query->where('payment_status', $paymentStatus);
        }

        if ($department !== null && $department !== '') {
            $query->whereHas('admission', fn ($a) => $a->where('department', $department));
        }

        if ($minAmount !== null && is_numeric($minAmount)) {
            $query->where('amount_claimed', '>=', (float) $minAmount);
        }

        if ($maxAmount !== null && is_numeric($maxAmount)) {
            $query->where('amount_claimed', '<=', (float) $maxAmount);
        }
    }

    private function distinctClaimValues(string $column)
    {
        return Claim::query()
            ->select($column)
            ->distinct()
            ->orderBy($column)
            ->pluck($column);
    }

    /**
     * File a new claim: enters the review queue as Pending. The claim
     * number uses the configured format; the provider defaults to the
     * System Settings default when left blank.
     */
    public function storeClaim(Request $request)
    {
        $this->authorizeClaimsEdit();

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'insurance_provider' => ['nullable', 'string', 'max:100'],
            'claim_type' => ['required', 'string', 'max:100'],
            'date_filed' => ['required', 'date', 'before_or_equal:today'],
            'amount_claimed' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
        ]);

        if (! empty($validated['admission_id'])) {
            $admission = Admission::find($validated['admission_id']);
            if ($admission && (int) $admission->patient_id !== (int) $validated['patient_id']) {
                return back()->withErrors(['admission_id' => 'The selected admission does not belong to the chosen patient.'])->withInput();
            }
        }

        $claim = Claim::create([
            'claim_no' => Claim::nextClaimNo(),
            'patient_id' => $validated['patient_id'],
            'admission_id' => $validated['admission_id'] ?? null,
            'insurance_provider' => $validated['insurance_provider'] ?: BillingSettings::defaultInsuranceProvider(),
            'claim_type' => $validated['claim_type'],
            'date_filed' => $validated['date_filed'],
            'amount_claimed' => (float) $validated['amount_claimed'],
            'status' => 'Pending',
            'next_action' => 'For Review',
            'days_pending' => 0,
        ]);

        $this->logClaimAction($request, $claim, 'Filed claim');

        return redirect()->route('claims.pending')
            ->with('success', "Claim {$claim->claim_no} filed and queued for review.");
    }

    /**
     * Approve a claim: sets the approved amount (defaults to the claimed
     * amount) and stamps the approval date.
     */
    public function approve(ReviewClaimRequest $request, Claim $claim)
    {
        $this->authorizeClaimsEdit();

        if ($this->claimAlreadyDecided($claim)) {
            return redirect()->back()->with('error', "Claim {$claim->claim_no} has already been {$claim->status}.");
        }

        $validated = $request->validated();

        // System Settings > Insurance > "Require document verification before
        // submission": block approval while any attached document is unverified.
        $claim->loadMissing('documents');
        if (BillingSettings::requireClaimDocVerification() && BillingSettings::hasUnverifiedDocuments($claim)) {
            return redirect()->back()->with('error', "Claim {$claim->claim_no} cannot be approved — {$this->unverifiedDocumentCount($claim)} document(s) still need verification.");
        }

        $claim->update([
            'status' => 'Approved',
            'date_approved' => now(),
            'amount_approved' => $validated['amount_approved'] ?? $claim->amount_claimed,
            'payment_status' => 'Pending',
            'next_action' => 'Process Payment',
        ]);

        $this->logClaimAction($request, $claim, 'Approved claim');
        $notifyNote = $this->maybeNotifyClaimStatus($claim, 'approved');

        return redirect()->back()
            ->with('success', "Claim {$claim->claim_no} approved (" . number_format((float) $claim->amount_approved, 2) . ").{$notifyNote}");
    }

    /**
     * Reject a claim: requires a rejection reason; the rejected amount
     * defaults to the full claimed amount unless specified.
     */
    public function reject(ReviewClaimRequest $request, Claim $claim)
    {
        $this->authorizeClaimsEdit();

        if ($this->claimAlreadyDecided($claim)) {
            return redirect()->back()->with('error', "Claim {$claim->claim_no} has already been {$claim->status}.");
        }

        $validated = $request->validated();
        $validator = \Illuminate\Support\Facades\Validator::make($validated, [
            'rejection_reason' => ['required', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }
        $validated = array_merge($validated, $validator->validated());

        $claim->update([
            'status' => 'Rejected',
            'rejection_reason' => $validated['rejection_reason'],
            'amount_rejected' => $validated['amount_rejected'] ?? $claim->amount_claimed,
            'next_action' => 'Assess appeal eligibility',
        ]);

        $this->logClaimAction($request, $claim, 'Rejected claim');
        $notifyNote = $this->maybeNotifyClaimStatus($claim, 'rejected');

        return redirect()->back()
            ->with('success', "Claim {$claim->claim_no} rejected — {$claim->rejection_reason}{$notifyNote}");
    }

    /**
     * Return a claim for additional requirements (also used to re-open
     * rejected claims that will be re-filed).
     */
    public function returnForRequirements(ReviewClaimRequest $request, Claim $claim)
    {
        $this->authorizeClaimsEdit();

        if ($claim->status === 'Awaiting Requirements') {
            return redirect()->back()->with('error', "Claim {$claim->claim_no} is already awaiting requirements.");
        }

        $validated = $request->validated();

        $note = trim($validated['note'] ?? '');

        $claim->update([
            'status' => 'Awaiting Requirements',
            'next_action' => $note !== ''
                ? 'Returned for additional requirements: ' . $note
                : 'Submit missing requirements',
        ]);

        $this->logClaimAction($request, $claim, 'Returned claim for requirements');
        $notifyNote = $this->maybeNotifyClaimStatus($claim, 'returned for requirements');

        return redirect()->back()
            ->with('success', "Claim {$claim->claim_no} returned for additional requirements.{$notifyNote}");
    }

    /**
     * CSV export of claims (optional ?status= filter). Read access is
     * enough — mirrors the dashboard the user is looking at.
     */
    public function exportClaims(Request $request)
    {
        abort_unless(auth()->check() && auth()->user()->canAccessModule('claims'), 403, 'You do not have access to claims data.');

        $query = Claim::with('patient')->orderByDesc('date_filed');
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $claims = $query->get();
        $this->logClaimAction($request, $claims->first() ?? new Claim(), "Exported {$claims->count()} claims to CSV");

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="claims-' . now()->format('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($claims) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Claim No', 'Patient', 'Provider', 'Type', 'Date Filed', 'Amount Claimed', 'Amount Approved', 'Status', 'Payment Status']);
            foreach ($claims as $claim) {
                fputcsv($handle, [
                    $claim->claim_no,
                    $claim->patient->full_name ?? '',
                    $claim->insurance_provider,
                    $claim->claim_type,
                    $claim->date_filed ? Carbon::parse($claim->date_filed)->format('Y-m-d') : '',
                    number_format((float) $claim->amount_claimed, 2, '.', ''),
                    number_format((float) $claim->amount_approved, 2, '.', ''),
                    $claim->status,
                    $claim->payment_status,
                ]);
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * CSV export of claim documents, honoring the list filters.
     */
    public function exportDocuments(Request $request)
    {
        abort_unless(auth()->check() && auth()->user()->canAccessModule('claims'), 403, 'You do not have access to claims data.');

        $query = ClaimDocument::with('claim.patient');
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('document_name', 'like', "%{$search}%")
                    ->orWhere('document_type', 'like', "%{$search}%")
                    ->orWhereHas('claim', fn ($cq) => $cq->where('claim_no', 'like', "%{$search}%"));
            });
        }
        if ($request->filled('document_type')) {
            $query->where('document_type', $request->input('document_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('insurance_provider')) {
            $query->whereHas('claim', fn ($cq) => $cq->where('insurance_provider', $request->input('insurance_provider')));
        }

        $documents = $query->orderByDesc('date_uploaded')->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="claim-documents-' . now()->format('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($documents) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Document Name', 'Type', 'Claim No', 'Patient', 'Uploaded By', 'Date Uploaded', 'Status', 'Size']);
            foreach ($documents as $document) {
                fputcsv($handle, [
                    $document->document_name,
                    $document->document_type,
                    $document->claim->claim_no ?? '',
                    $document->claim?->patient?->full_name ?? '',
                    $document->uploaded_by,
                    $document->date_uploaded ? Carbon::parse($document->date_uploaded)->format('Y-m-d') : '',
                    $document->status,
                    $document->size,
                ]);
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function authorizeClaimsEdit(): void
    {
        if (!auth()->check() || !auth()->user()->canEditModule('claims')) {
            abort(403, 'You do not have permission to modify claims.');
        }
    }

    private function unverifiedDocumentCount(Claim $claim): int
    {
        $documents = $claim->relationLoaded('documents') ? $claim->documents : $claim->documents()->get(['status']);

        return $documents->filter(fn ($doc) => strcasecmp((string) $doc->status, 'Verified') !== 0)->count();
    }

    /**
     * Email the patient when System Settings > Insurance > "Notify patient on
     * claim status change" is ON. Never throws: missing email and transport
     * errors only skip + note.
     */
    private function maybeNotifyClaimStatus(Claim $claim, string $action): string
    {
        if (! BillingSettings::notifyClaimStatus()) {
            return '';
        }

        $note = '';
        try {
            $claim->loadMissing('patient');
            if (\App\Services\NotificationSettings::email()) {
                $email = trim((string) ($claim->patient->email ?? ''));
                if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $note .= ' Patient email skipped (no email on file).';
                } else {
                    Mail::to($email)->send(new \App\Mail\ClaimStatusChanged($claim, $action));
                    $note .= " Patient notified at {$email}.";
                }
            }
            $phone = trim((string) ($claim->patient->contact_number ?? ''));
            if ($phone !== '' && \App\Services\NotificationSettings::sendSms($phone, "Claim {$claim->claim_no} {$action}.")) {
                $note .= ' SMS logged.';
            }
        } catch (\Throwable $e) {
            report($e);
            $note .= ' Patient email skipped (mailer error).';
        }

        return $note;
    }

    private function claimAlreadyDecided(Claim $claim): bool
    {
        return in_array($claim->status, ['Approved', 'Rejected']);
    }

    private function logClaimAction(Request $request, Claim $claim, string $action): void
    {
        \App\Services\AuditLogger::log(
            "{$action} {$claim->claim_no} ({$claim->status})",
            'Claims',
            [
                'claim_id' => $claim->id,
                'claim_no' => $claim->claim_no,
                'provider' => $claim->insurance_provider,
                'amount_claimed' => $claim->amount_claimed,
                'status' => $claim->status,
            ],
            'Info', 'Success', $request->user()
        );
    }

    /**
     * Compute month-over-month deltas for a set of stat keys.
     * Returns an array of delta percentages keyed by stat name.
     */
    private function computeClaimDeltas(array $currentStats, array $keys): array
    {
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
        $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();

        $base = Claim::query();
        $lastMonthBase = Claim::whereBetween('date_filed', [$startOfLastMonth, $endOfLastMonth]);

        $deltas = [];
        foreach ($keys as $key) {
            $current = $currentStats[$key] ?? 0;

            // Compute the equivalent stat for last month
            $lastMonth = match ($key) {
                'total_pending' => (clone $lastMonthBase)->whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])->count(),
                'for_review' => (clone $lastMonthBase)->where('status', 'For Review')->count(),
                'awaiting' => (clone $lastMonthBase)->where('status', 'Awaiting Requirements')->count(),
                'authorization' => (clone $lastMonthBase)->where('status', 'Pending Authorization')->count(),
                'verification' => (clone $lastMonthBase)->where('status', 'Document Verification')->count(),
                'amount_pending' => (float) (clone $lastMonthBase)->whereIn('status', ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'])->sum('amount_claimed'),
                'total_approved' => (clone $lastMonthBase)->where('status', 'Approved')->count(),
                'amount_approved' => (float) (clone $lastMonthBase)->where('status', 'Approved')->sum('amount_approved'),
                'total_rejected' => (clone $lastMonthBase)->where('status', 'Rejected')->count(),
                'rejected_amount' => (float) (clone $lastMonthBase)->where('status', 'Rejected')->sum('amount_rejected'),
                default => 0,
            };

            $deltas[$key] = $lastMonth > 0 ? round((($current - $lastMonth) / $lastMonth) * 100, 1) : 0;
        }

        return $deltas;
    }
}