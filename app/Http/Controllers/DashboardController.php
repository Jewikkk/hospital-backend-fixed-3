<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\Invoice;
use App\Models\Patient;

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

        return view('pages.dashboard.index', compact('stats', 'overview', 'deltas', 'overviewDeltas'));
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