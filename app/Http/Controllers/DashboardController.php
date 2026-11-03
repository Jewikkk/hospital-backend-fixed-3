<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Admission;
use App\Models\BackupHistory;
use App\Models\Claim;
use App\Models\DischargeClearance;
use App\Models\Financial;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Services\PiiMasker;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $role = $user->role ?? '';
        $isClinical = in_array($role, PiiMasker::CLINICAL_MONEY_BLIND_ROLES, true);
        $isRevenue = in_array($role, ['Billing Officer', 'Cashier / Finance Officer', 'Claims Officer'], true);
        $isLeadership = in_array($role, ['System Administrator', 'Hospital Administrator', 'Department Head', 'Data Analyst'], true);
        $moneyLevel = PiiMasker::moneyLevel($user);

        // Honor Admin > System Settings > Default Dashboard (kept setting, now wired).
        // Fail open to the unified landing; never redirect if target module is inaccessible.
        try {
            $defaultDashboard = Setting::where('setting_key', 'default_dashboard')->value('setting_value');
            $dashboardTarget = match ($defaultDashboard) {
                'EMR Dashboard' => $user->canAccessModule('emr') ? 'emr.patient-registry' : null,
                'Billing Dashboard' => $user->canAccessModule('billing') ? 'billing.billing' : null,
                'Analytics Dashboard' => $user->canAccessModule('analytics') ? 'analytics.executive' : null,
                default => null, // Executive Dashboard (or unset) = this unified landing
            };
            if ($dashboardTarget !== null) {
                return redirect()->route($dashboardTarget);
            }
        } catch (\Throwable $e) {
            // Settings table missing/unreachable — stay on dashboard.
        }

        $pendingStatuses = ['Pending', 'For Review', 'Awaiting Requirements', 'Document Verification', 'Pending Authorization'];

        $totalPatients = Patient::count();
        $totalPatientsBeforeMonth = Patient::where('created_at', '<', now()->startOfMonth())->count();

        $todayAdmissions = Admission::whereDate('admission_date', today())->count();
        $yesterdayAdmissions = Admission::whereDate('admission_date', today()->subDay())->count();

        $todayDischarges = Admission::whereDate('discharge_date', today())->whereNotNull('discharge_date')->count();
        $yesterdayDischarges = Admission::whereDate('discharge_date', today()->subDay())->whereNotNull('discharge_date')->count();

        $todayRevenue = Invoice::whereDate('invoice_date', today())->sum('paid_amount');
        $yesterdayRevenue = Invoice::whereDate('invoice_date', today()->subDay())->sum('paid_amount');

        $pendingThisMonth = Claim::whereIn('status', $pendingStatuses)
            ->whereYear('date_filed', now()->year)->whereMonth('date_filed', now()->month)->count();
        $pendingLastMonth = Claim::whereIn('status', $pendingStatuses)
            ->whereYear('date_filed', now()->subMonth()->year)->whereMonth('date_filed', now()->subMonth()->month)->count();

        // Proxy for "at risk of readmission": patients with 2+ admissions.
        // Optimized via subquery count (avoids hydrating all groups with get()->count()).
        $highRisk = DB::table(function ($q) {
            $q->select('patient_id')->from('admissions')
                ->where('admission_date', '>=', now()->subMonths(6))
                ->groupBy('patient_id')->havingRaw('COUNT(*) >= 2');
        }, 'risk')->count();
        $highRiskPrior = DB::table(function ($q) {
            $q->select('patient_id')->from('admissions')
                ->whereBetween('admission_date', [now()->subMonths(12), now()->subMonths(6)])
                ->groupBy('patient_id')->havingRaw('COUNT(*) >= 2');
        }, 'risk_prior')->count();

        $stats = [
            'total_patients' => $totalPatients,
            'today_admissions' => $todayAdmissions,
            'today_discharges' => $todayDischarges,
            'daily_revenue' => $todayRevenue,
            'pending_claims' => Claim::whereIn('status', $pendingStatuses)->count(),
            'high_readmission_risk' => $highRisk,
            'total_predicted_patients' => $totalPatients,
        ];

        $deltas = [
            'total_patients' => $this->pctChange($totalPatients, $totalPatientsBeforeMonth),
            'today_admissions' => $this->pctChange($todayAdmissions, $yesterdayAdmissions),
            'today_discharges' => $this->pctChange($todayDischarges, $yesterdayDischarges),
            'daily_revenue' => $this->pctChange($todayRevenue, $yesterdayRevenue),
            'pending_claims' => $this->pctChange($pendingThisMonth, $pendingLastMonth),
            'readmission_risk' => $this->pctChange($highRisk, $highRiskPrior),
        ];

        $currentInpatients = Admission::whereNull('discharge_date')->count();
        $yesterdayInpatients = Admission::where('admission_date', '<=', now()->subDay()->endOfDay())
            ->where(function ($q) {
                $q->whereNull('discharge_date')->orWhere('discharge_date', '>', now()->subDay()->endOfDay());
            })->count();

        $avgStay = $this->averageStay();
        $avgStayThisMonth = $this->averageStay('this');
        $avgStayLastMonth = $this->averageStay('last');

        $decidedClaims = Claim::whereIn('status', ['Approved', 'Rejected'])->count();
        $approvedClaims = Claim::where('status', 'Approved')->count();

        $decidedLastMonth = Claim::whereIn('status', ['Approved', 'Rejected'])
            ->whereYear('date_filed', now()->subMonth()->year)->whereMonth('date_filed', now()->subMonth()->month)->count();
        $approvedLastMonth = Claim::where('status', 'Approved')
            ->whereYear('date_filed', now()->subMonth()->year)->whereMonth('date_filed', now()->subMonth()->month)->count();

        $totalInvoiced = Invoice::sum('total_amount');
        $totalCollected = Invoice::sum('paid_amount');

        $lastMonthInvoiced = Invoice::whereYear('invoice_date', now()->subMonth()->year)->whereMonth('invoice_date', now()->subMonth()->month)->sum('total_amount');
        $lastMonthCollected = Invoice::whereYear('invoice_date', now()->subMonth()->year)->whereMonth('invoice_date', now()->subMonth()->month)->sum('paid_amount');

        $insuranceRate = $decidedClaims > 0 ? round(($approvedClaims / $decidedClaims) * 100, 1) : 0;
        $insuranceRateLastMonth = $decidedLastMonth > 0 ? round(($approvedLastMonth / $decidedLastMonth) * 100, 1) : 0;
        $collectionRate = $totalInvoiced > 0 ? round(($totalCollected / $totalInvoiced) * 100, 1) : 0;
        $collectionRateLastMonth = $lastMonthInvoiced > 0 ? round(($lastMonthCollected / $lastMonthInvoiced) * 100, 1) : 0;

        $outstanding = $totalInvoiced - $totalCollected;
        $outstandingBeforeMonth = Invoice::where('invoice_date', '<', now()->startOfMonth())->sum('total_amount')
            - Invoice::where('invoice_date', '<', now()->startOfMonth())->sum('paid_amount');

        $readmissionRate = $totalPatients > 0 ? round(($highRisk / $totalPatients) * 100, 1) : 0;
        $readmissionRatePrior = $totalPatients > 0 ? round(($highRiskPrior / $totalPatients) * 100, 1) : 0;

        $overview = [
            'current_inpatients' => $currentInpatients,
            'avg_length_of_stay' => round($avgStay, 1),
            'readmission_rate_30' => $readmissionRate,
            'insurance_approval_rate' => $insuranceRate,
            'billing_collection_rate' => $collectionRate,
            'outstanding_balance' => $outstanding,
        ];

        $overviewDeltas = [
            'current_inpatients' => $this->pctChange($currentInpatients, $yesterdayInpatients),
            'avg_length_of_stay' => round($avgStayThisMonth - $avgStayLastMonth, 1),
            'readmission_rate' => round($readmissionRate - $readmissionRatePrior, 1),
            'insurance_approval' => round($insuranceRate - $insuranceRateLastMonth, 1),
            'collection_rate' => round($collectionRate - $collectionRateLastMonth, 1),
            'outstanding_balance' => $this->pctChange($outstanding, $outstandingBeforeMonth),
        ];

        // --- Row 2 KPIs: module gaps (billing / discharge / EMR labs / claims aging) ---
        // A1 Overdue invoices (status verified in BillingController).
        $overdueCount = Invoice::where('status', 'Overdue')->count();
        $overdueAmount = (float) Invoice::where('status', 'Overdue')->sum('total_amount')
            - (float) Invoice::where('status', 'Overdue')->sum('paid_amount');
        $overdueLastMonth = Invoice::where('status', 'Overdue')
            ->whereYear('invoice_date', now()->subMonth()->year)
            ->whereMonth('invoice_date', now()->subMonth()->month)->count();

        // A2 Discharge queue (valid statuses verified in BillingController::dischargeClearance).
        $dischargePendingStatuses = ['Waiting Billing', 'Pending Insurance', 'Pending Pharmacy', 'Pending Laboratory'];
        $dischargeQueue = DischargeClearance::whereIn('status', $dischargePendingStatuses)->count();
        $dischargeByStatus = DischargeClearance::selectRaw('status, COUNT(*) as c')
            ->whereIn('status', $dischargePendingStatuses)
            ->groupBy('status')->pluck('c', 'status')->toArray();
        $dischargeReady = DischargeClearance::where('status', 'Ready for Discharge')->count();
        $dischargeQueueYesterday = DischargeClearance::whereIn('status', $dischargePendingStatuses)
            ->whereDate('created_at', '<=', today()->subDay())->count();

        // A3 EMR labs (statuses verified in EmrController::laboratoryResults).
        $labsPending = LaboratoryRequest::whereIn('status', ['Pending', 'Processing'])->count();
        $labsCritical = LaboratoryRequest::where('priority', 'High')
            ->where('status', '!=', 'Released')->count();
        $labsPendingYesterday = LaboratoryRequest::whereIn('status', ['Pending', 'Processing'])
            ->whereDate('date_requested', '<=', today()->subDay())->count();

        // A4 Claims aging 30d+ (pending statuses shared with $pendingStatuses above).
        $claimsAging30 = Claim::whereIn('status', $pendingStatuses)
            ->where('date_filed', '<', now()->subDays(30))->count();
        $claimsAging30LastMonth = Claim::whereIn('status', $pendingStatuses)
            ->where('date_filed', '<', now()->subMonth()->subDays(30))->count();
        $pendingClaimsForAvg = Claim::whereIn('status', $pendingStatuses)->get(['date_filed', 'days_pending']);
        // days_pending is written once as 0 and never incremented, and `?? `
        // never fired because 0 is not null, so this always averaged zero.
        // The accessor derives the real age from date_filed.
        $avgDaysPending = $pendingClaimsForAvg->isNotEmpty()
            ? round($pendingClaimsForAvg->avg(fn ($c) => $c->pendingDays()), 1)
            : 0;

        $kpi2 = [
            'overdue_count' => $overdueCount,
            'overdue_amount' => round($overdueAmount, 2),
            'discharge_queue' => $dischargeQueue,
            'discharge_by_status' => $dischargeByStatus,
            'discharge_ready' => $dischargeReady,
            'labs_pending' => $labsPending,
            'labs_critical' => $labsCritical,
            'claims_aging_30' => $claimsAging30,
            'avg_days_pending' => $avgDaysPending,
        ];

        $kpi2Deltas = [
            'overdue' => $this->pctChange($overdueCount, $overdueLastMonth),
            'discharge_queue' => $this->pctChange($dischargeQueue, $dischargeQueueYesterday),
            'labs_pending' => $this->pctChange($labsPending, $labsPendingYesterday),
            'claims_aging' => $this->pctChange($claimsAging30, $claimsAging30LastMonth),
        ];

        // --- B7 Bed Occupancy % (no bed module: occupied / hospital_bed_capacity setting) ---
        $bedCapacity = (int) (Setting::where('setting_key', 'hospital_bed_capacity')->value('setting_value') ?: 350);
        if ($bedCapacity <= 0) {
            $bedCapacity = 350;
        }
        $bedOccupancyPct = round(($currentInpatients / $bedCapacity) * 100, 1);
        $bedOccupancyYesterdayPct = $bedCapacity > 0
            ? round(($yesterdayInpatients / $bedCapacity) * 100, 1)
            : 0;
        $overview['bed_capacity'] = $bedCapacity;
        $overview['bed_occupancy_pct'] = $bedOccupancyPct;
        $overview['beds_occupied'] = $currentInpatients;
        $overviewDeltas['bed_occupancy'] = round($bedOccupancyPct - $bedOccupancyYesterdayPct, 1);

        // --- Chart data ---

        // Weekly revenue trend (last 6 weeks)
        $revenueLabels = [];
        $revenueData = [];
        for ($i = 5; $i >= 0; $i--) {
            $weekStart = Carbon::now()->subWeeks($i)->startOfWeek();
            $weekEnd = $weekStart->copy()->endOfWeek();
            $revenueLabels[] = $weekStart->format('M d');
            // Real Financials first (aligns with Financial Analytics); fallback to Invoice collections so chart never goes blank.
            $weekRevenue = (float) Financial::where('item_type', 'Revenue')
                ->whereBetween('recorded_at', [$weekStart, $weekEnd])->sum('amount');
            if ($weekRevenue == 0) {
                $weekRevenue = (float) Invoice::whereBetween('invoice_date', [$weekStart, $weekEnd])->sum('paid_amount');
            }
            $revenueData[] = round($weekRevenue / 1000000, 2);
        }

        // Weekly admissions trend (last 6 weeks), split by the real
        // admission types (Emergency vs scheduled/other).
        $admissionsLabels = [];
        $emergencyData = [];
        $scheduledData = [];
        for ($i = 5; $i >= 0; $i--) {
            $weekStart = Carbon::now()->subWeeks($i)->startOfWeek();
            $weekEnd = $weekStart->copy()->endOfWeek();
            $admissionsLabels[] = $weekStart->format('M d');
            $weekAdmissions = Admission::whereBetween('admission_date', [$weekStart, $weekEnd]);
            $emergencyData[] = (clone $weekAdmissions)->where('admission_type', 'Emergency')->count();
            $scheduledData[] = (clone $weekAdmissions)->where('admission_type', '!=', 'Emergency')->count();
        }

        // Readmission risk donut (subquery counts avoid hydrating groups).
        $totalPatientsForRisk = Patient::count() ?: 1;
        $mediumRisk = DB::table(function ($q) {
            $q->select('patient_id')->from('admissions')
                ->where('admission_date', '>=', now()->subMonths(6))
                ->groupBy('patient_id')->havingRaw('COUNT(*) = 1');
        }, 'risk_med')->count();
        $lowRisk = max(0, $totalPatientsForRisk - $highRisk - $mediumRisk);

        // Operational analytics by department (last 30 days)
        $deptStats = Admission::where('admission_date', '>=', now()->subDays(30))
            ->join('departments', 'admissions.department', '=', 'departments.name')
            ->select('departments.name as dept', DB::raw('count(*) as total'))
            ->groupBy('departments.name')
            ->orderByDesc('total')
            ->limit(6)
            ->get();
        $operationalLabels = $deptStats->pluck('dept')->toArray();
        $operationalAdmissions = $deptStats->pluck('total')->toArray();
        // Discharges are admissions that also have a discharge_date in the window
        $operationalDischarges = [];
        $operationalReadmissions = [];
        foreach ($deptStats as $ds) {
            $operationalDischarges[] = Admission::where('admission_date', '>=', now()->subDays(30))
                ->where('department', $ds->dept)
                ->whereNotNull('discharge_date')
                ->where('discharge_date', '>=', now()->subDays(30))
                ->count();
            $operationalReadmissions[] = Admission::where('admission_date', '>=', now()->subDays(30))
                ->where('department', $ds->dept)
                ->whereIn('patient_id', function ($q) {
                    $q->select('patient_id')->from('admissions')
                        ->where('admission_date', '>=', now()->subMonths(6))
                        ->groupBy('patient_id')->havingRaw('COUNT(*) >= 2');
                })->count();
        }

        // Sparkline trends (last 7 data points)
        $sparkPatients = [];
        $sparkAdmissions = [];
        $sparkDischarges = [];
        $sparkRevenue = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i);
            $dayStart = $day->copy()->startOfDay();
            $dayEnd = $day->copy()->endOfDay();
            $sparkPatients[] = Patient::where('created_at', '<=', $dayEnd)->count();
            $sparkAdmissions[] = Admission::whereDate('admission_date', $day)->count();
            $sparkDischarges[] = Admission::whereDate('discharge_date', $day)->whereNotNull('discharge_date')->count();
            $sparkRevenue[] = round((float) Invoice::whereDate('invoice_date', $day)->sum('paid_amount') / 1000000, 2);
        }
        $sparkPendingClaims = Claim::whereIn('status', $pendingStatuses)
            ->orderBy('date_filed')->pluck('date_filed')->map(function ($d) {
                return $d->timestamp;
            })->values()->toArray();
        // Build a simple 7-point trend from pending claims filed per day over last 7 days
        $sparkPending = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i);
            $sparkPending[] = Claim::whereIn('status', $pendingStatuses)->whereDate('date_filed', $day)->count();
        }
        $sparkReadmissionRisk = [];
        for ($i = 6; $i >= 0; $i--) {
            $daysAgo = ($i + 1) * 30;
            $cutoff = now()->subMonths(6)->subDays($daysAgo);
            $sparkReadmissionRisk[] = DB::table(function ($q) use ($cutoff) {
                $q->select('patient_id')->from('admissions')
                    ->where('admission_date', '>=', $cutoff)
                    ->groupBy('patient_id')->havingRaw('COUNT(*) >= 2');
            }, 'risk_spark')->count();
        }

        // Row-2 KPI sparklines (7 daily points, same scale pattern as existing sparks).
        $sparkOverdue = [];
        $sparkDischargeQueue = [];
        $sparkLabsPending = [];
        $sparkClaimsAging = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i)->toDateString();
            $sparkOverdue[] = Invoice::where('status', 'Overdue')->whereDate('invoice_date', '<=', $day)->count();
            $sparkDischargeQueue[] = DischargeClearance::whereIn('status', $dischargePendingStatuses)
                ->whereDate('created_at', '<=', $day)->count();
            $sparkLabsPending[] = LaboratoryRequest::whereIn('status', ['Pending', 'Processing'])
                ->whereDate('date_requested', '<=', $day)->count();
            $sparkClaimsAging[] = Claim::whereIn('status', $pendingStatuses)
                ->where('date_filed', '<', Carbon::parse($day)->subDays(30))->count();
        }

        // Model performance proxy: track approval rate over last 7 days
        $sparkModelPerformance = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::now()->subDays($i);
            $decided = Claim::whereIn('status', ['Approved', 'Rejected'])
                ->whereDate('date_filed', $day)->count();
            $approved = Claim::where('status', 'Approved')
                ->whereDate('date_filed', $day)->count();
            $sparkModelPerformance[] = $decided > 0 ? round(($approved / $decided) * 100, 1) : 0;
        }

        $chartData = [
            'revenue_trend' => [
                'labels' => $revenueLabels,
                'revenue' => $revenueData,
            ],
            'admissions_trend' => [
                'labels' => $admissionsLabels,
                'emergency' => $emergencyData,
                'scheduled' => $scheduledData,
            ],
            'readmission_donut' => [
                'high' => $highRisk,
                'medium' => $mediumRisk,
                'low' => $lowRisk,
            ],
            'operational' => [
                'labels' => $operationalLabels,
                'admissions' => $operationalAdmissions,
                'discharges' => $operationalDischarges,
                'readmissions' => $operationalReadmissions,
            ],
            'sparks' => [
                'patients' => $sparkPatients,
                'admissions' => $sparkAdmissions,
                'discharges' => $sparkDischarges,
                'revenue' => $sparkRevenue,
                'pending_claims' => $sparkPending,
                'readmission_risk' => $sparkReadmissionRisk,
                'model_performance' => $sparkModelPerformance,
                'overdue' => $sparkOverdue,
                'discharge_queue' => $sparkDischargeQueue,
                'labs_pending' => $sparkLabsPending,
                'claims_aging' => $sparkClaimsAging,
            ],
        ];

        // Money is stripped from chart JSON for non-full viewers so peso
        // values can't leak via view-source. Totals stay in PHP vars for
        // rounded display; breakdowns/charts render as masked placeholders.
        if ($moneyLevel !== 'full') {
            $zero7 = [0, 0, 0, 0, 0, 0, 0];
            $zero6 = [0, 0, 0, 0, 0, 0];
            $chartData['revenue_trend']['revenue'] = $zero6;
            $chartData['sparks']['revenue'] = $zero7;
        }

        // --- Action Center (top 5 each, eager-loaded for blade links) ---
        $actionOverdue = Invoice::with('patient:id,patient_no,first_name,middle_name,last_name')
            ->where('status', 'Overdue')
            ->orderBy('invoice_date')->take(5)->get();
        $actionDischarge = DischargeClearance::with([
                'patient:id,patient_no,first_name,middle_name,last_name',
                'admission:id,admission_no,department',
            ])
            ->whereIn('status', $dischargePendingStatuses)
            ->orderBy('last_updated')->take(5)->get();
        $actionAgingClaims = Claim::with('patient:id,patient_no,first_name,middle_name,last_name')
            ->whereIn('status', $pendingStatuses)
            ->orderBy('date_filed')->take(5)->get();
        $actionCriticalLabs = LaboratoryRequest::with('patient:id,patient_no,first_name,middle_name,last_name')
            ->where('priority', 'High')->where('status', '!=', 'Released')
            ->orderByDesc('date_requested')->take(5)->get();
        $actionHighRisk = Admission::with('patient:id,patient_no,first_name,middle_name,last_name')
            ->whereNull('discharge_date')
            ->whereIn('patient_id', function ($q) {
                $q->select('patient_id')->from('admissions')
                    ->where('admission_date', '>=', now()->subMonths(6))
                    ->groupBy('patient_id')->havingRaw('COUNT(*) >= 2');
            })
            ->orderByDesc('admission_date')->take(5)->get();

        // --- Healthcare analytics (patients per doctor / common diagnoses) ---
        $doctorWorkload = Admission::query()
            ->select('attending_physician', DB::raw('COUNT(DISTINCT patient_id) as patients'), DB::raw('COUNT(*) as admissions'))
            ->whereNotNull('attending_physician')
            ->where('attending_physician', '!=', '')
            ->groupBy('attending_physician')
            ->orderByDesc('patients')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'doctor' => $row->attending_physician,
                'patients' => (int) $row->patients,
                'admissions' => (int) $row->admissions,
            ])->values();

        $diagnosisTotal = max(1, Admission::whereNotNull('diagnosis')->where('diagnosis', '!=', '')->count());
        $commonDiagnoses = Admission::query()
            ->whereNotNull('diagnosis')
            ->where('diagnosis', '!=', '')
            ->select('diagnosis', DB::raw('COUNT(*) as total'))
            ->groupBy('diagnosis')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->diagnosis,
                'count' => (int) $row->total,
                'pct' => round(($row->total / $diagnosisTotal) * 100, 1),
            ])->values();

        // --- System Health (blade gates display with canAccessModule('admin')) ---
        $sysHealth = [
            'locked' => User::where('status', 'Locked')->count(),
            'pending_users' => User::where('status', 'Pending')->count(),
            'active_users' => User::where('status', 'Active')->count(),
            'activity_today' => ActivityLog::whereDate('logged_at', today())->count(),
            'last_backup' => BackupHistory::orderByDesc('run_at')->first(['backup_name', 'status', 'run_at']),
        ];

        return view('pages.dashboard.index', compact(
            'stats', 'overview', 'deltas', 'overviewDeltas', 'chartData',
            'kpi2', 'kpi2Deltas',
            'actionOverdue', 'actionDischarge', 'actionAgingClaims', 'actionCriticalLabs', 'actionHighRisk',
            'sysHealth', 'moneyLevel', 'role', 'isClinical', 'isRevenue', 'isLeadership',
            'doctorWorkload', 'commonDiagnoses'
        ));
    }

    protected function pctChange(float $current, float $previous): float
    {
        if ($previous == 0) {
            return 0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    protected function averageStay(?string $period = null): float
    {
        $query = Admission::whereNotNull('discharge_date');

        if ($period === 'this') {
            $query->whereYear('discharge_date', now()->year)->whereMonth('discharge_date', now()->month);
        } elseif ($period === 'last') {
            $query->whereYear('discharge_date', now()->subMonth()->year)->whereMonth('discharge_date', now()->subMonth()->month);
        }

        $stays = $query->get(['admission_date', 'discharge_date']);

        if ($stays->isEmpty()) {
            return 0;
        }

        return round($stays->avg(fn ($a) => $a->admission_date->diffInDays($a->discharge_date)), 1);
    }
}