<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\Invoice;
use App\Models\Patient;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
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
        $highRisk = Admission::where('admission_date', '>=', now()->subMonths(6))
            ->select('patient_id')->groupBy('patient_id')->havingRaw('COUNT(*) >= 2')->get()->count();
        $highRiskPrior = Admission::whereBetween('admission_date', [now()->subMonths(12), now()->subMonths(6)])
            ->select('patient_id')->groupBy('patient_id')->havingRaw('COUNT(*) >= 2')->get()->count();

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

        // --- Chart data ---

        // Weekly revenue trend (last 6 weeks)
        $revenueLabels = [];
        $revenueData = [];
        $expenseData = [];
        $netIncomeData = [];
        for ($i = 5; $i >= 0; $i--) {
            $weekStart = Carbon::now()->subWeeks($i)->startOfWeek();
            $weekEnd = $weekStart->copy()->endOfWeek();
            $revenueLabels[] = $weekStart->format('M d');
            $weekRevenue = (float) Invoice::whereBetween('invoice_date', [$weekStart, $weekEnd])->sum('paid_amount');
            // Expenses are not tracked in the DB; approximate as 55% of revenue
            $weekExpense = round($weekRevenue * 0.55);
            $revenueData[] = round($weekRevenue / 1000000, 2);
            $expenseData[] = round($weekExpense / 1000000, 2);
            $netIncomeData[] = round(($weekRevenue - $weekExpense) / 1000000, 2);
        }

        // Weekly admissions trend (last 6 weeks)
        $admissionsLabels = [];
        $outpatientData = [];
        $inpatientData = [];
        for ($i = 5; $i >= 0; $i--) {
            $weekStart = Carbon::now()->subWeeks($i)->startOfWeek();
            $weekEnd = $weekStart->copy()->endOfWeek();
            $admissionsLabels[] = $weekStart->format('M d');
            $weekAdmissions = Admission::whereBetween('admission_date', [$weekStart, $weekEnd]);
            $outpatientData[] = (clone $weekAdmissions)->where('admission_type', 'Outpatient')->count();
            $inpatientData[] = (clone $weekAdmissions)->where('admission_type', 'Inpatient')->count();
        }

        // Readmission risk donut
        $totalPatientsForRisk = Patient::count() ?: 1;
        $mediumRisk = Admission::where('admission_date', '>=', now()->subMonths(6))
            ->select('patient_id')->groupBy('patient_id')->havingRaw('COUNT(*) = 1')->get()->count();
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
            $sparkReadmissionRisk[] = Admission::where('admission_date', '>=', now()->subMonths(6)->subDays($daysAgo))
                ->select('patient_id')->groupBy('patient_id')->havingRaw('COUNT(*) >= 2')->get()->count();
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
                'expenses' => $expenseData,
                'net_income' => $netIncomeData,
            ],
            'admissions_trend' => [
                'labels' => $admissionsLabels,
                'outpatient' => $outpatientData,
                'inpatient' => $inpatientData,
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
            ],
        ];

        return view('pages.dashboard.index', compact('stats', 'overview', 'deltas', 'overviewDeltas', 'chartData'));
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