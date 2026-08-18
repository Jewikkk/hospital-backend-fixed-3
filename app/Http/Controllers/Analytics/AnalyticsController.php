<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\Department;
use App\Models\Financial;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Report;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    /**
     * Real average length of stay (in days) across completed admissions,
     * optionally scoped to a subset. Shared by several methods below so
     * the number is computed the same way everywhere it's shown.
     */
    protected function averageLengthOfStay($admissions)
    {
        $completed = $admissions->whereNotNull('discharge_date');

        return $completed->isNotEmpty()
            ? round($completed->avg(fn ($a) => $a->admission_date->diffInDays($a->discharge_date)), 1)
            : 0;
    }

    /**
     * Patients with 2+ admissions in the last 6 months — a real, queryable
     * proxy for readmission risk. This system has no clinical ML model,
     * so this is a rule-based signal, not a prediction.
     */
    protected function readmissionCandidateIds()
    {
        return Admission::where('admission_date', '>=', now()->subMonths(6))
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) >= 2')
            ->pluck('patient_id');
    }

    public function executive()
    {
        $allAdmissions = Admission::all(['admission_date', 'discharge_date']);
        $totalPatients = Patient::count();
        $highRiskCount = $this->readmissionCandidateIds()->count();

        $thisMonthRevenue = Financial::where('item_type', 'Revenue')->whereMonth('recorded_at', now()->month)->whereYear('recorded_at', now()->year)->sum('amount');
        $lastMonthRevenue = Financial::where('item_type', 'Revenue')->whereMonth('recorded_at', now()->subMonth()->month)->whereYear('recorded_at', now()->subMonth()->year)->sum('amount');

        $stats = [
            'total_patients' => $totalPatients,
            'inpatients' => Admission::whereNull('discharge_date')->count(),
            'readmission_rate' => $totalPatients > 0 ? round(($highRiskCount / $totalPatients) * 100, 1) : 0,
            // No bed/room capacity table exists in this schema yet, so a
            // true occupancy % can't be computed — this is currently-
            // admitted count only, not a percentage of capacity.
            'bed_occupancy' => Admission::whereNull('discharge_date')->count(),
            'avg_length_of_stay' => $this->averageLengthOfStay($allAdmissions),
            'revenue_growth' => $lastMonthRevenue > 0
                ? round((($thisMonthRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100, 1)
                : 0,
        ];

        $departments = Department::all()->map(function ($dept) {
            $deptAdmissions = Admission::where('department', $dept->name)->get(['admission_date', 'discharge_date', 'patient_id']);
            $total = $deptAdmissions->count();
            $readmits = $deptAdmissions->pluck('patient_id')->duplicates()->unique()->count();

            return [
                'name' => $dept->name,
                'admissions' => $total,
                'readmission' => $total > 0 ? round(($readmits / $total) * 100, 1) : 0,
                'alos' => $this->averageLengthOfStay($deptAdmissions),
                // occupancy needs a per-department bed count that doesn't
                // exist yet — showing current inpatient count instead.
                'occupancy' => Admission::where('department', $dept->name)->whereNull('discharge_date')->count(),
            ];
        });

        $highRiskPatients = Admission::with('patient')
            ->whereNull('discharge_date')
            ->orderByDesc('admission_date')
            ->take(8)
            ->get();

        return view('pages.analytics.executive', compact('stats', 'departments', 'highRiskPatients'));
    }

    public function patient()
    {
        $returningPatientIds = Admission::select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('patient_id');

        $newThisMonth = Patient::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count();
        $newLastMonth = Patient::whereMonth('created_at', now()->subMonth()->month)->whereYear('created_at', now()->subMonth()->year)->count();

        $stats = [
            'total_patients' => Patient::count(),
            'new_patients' => Patient::whereDate('created_at', today())->count(),
            'active_patients' => Patient::where('status', '!=', 'Discharged')->count(),
            'returning_patients' => $returningPatientIds->count(),
            'unique_patients' => Patient::count(),
            'growth' => $newLastMonth > 0 ? round((($newThisMonth - $newLastMonth) / $newLastMonth) * 100, 1) : 0,
        ];

        return view('pages.analytics.patient', compact('stats'));
    }

    public function financial()
    {
        $revenue = Financial::where('item_type', 'Revenue')->sum('amount');
        $expenses = Financial::where('item_type', 'Expense')->sum('amount');
        $totalInvoiced = Invoice::sum('total_amount');
        $totalCollected = Invoice::sum('paid_amount');
        $monthsTracked = max(1, Financial::where('item_type', 'Revenue')->count() > 0
            ? Financial::where('item_type', 'Revenue')->min('recorded_at')?->diffInMonths(now()) ?: 1
            : 1);

        $stats = [
            'revenue' => (float) $revenue,
            'expenses' => (float) $expenses,
            'net_income' => (float) ($revenue - $expenses),
            'collection_rate' => $totalInvoiced > 0 ? round(($totalCollected / $totalInvoiced) * 100, 1) : 0,
            'ar_outstanding' => (float) ($totalInvoiced - $totalCollected),
            'avg_revenue' => round($revenue / $monthsTracked, 2),
        ];

        return view('pages.analytics.financial', compact('stats'));
    }

    public function operational()
    {
        $admissionsThisMonth = Admission::whereMonth('admission_date', now()->month)->whereYear('admission_date', now()->year);
        $dischargesThisMonth = Admission::whereMonth('discharge_date', now()->month)->whereYear('discharge_date', now()->year)->whereNotNull('discharge_date');
        $allAdmissions = Admission::all(['admission_date', 'discharge_date', 'admission_type']);
        $totalAdmissions = $allAdmissions->count();

        $stats = [
            'admissions' => $admissionsThisMonth->count(),
            'discharges' => $dischargesThisMonth->count(),
            'avg_length_of_stay' => $this->averageLengthOfStay($allAdmissions),
            // No bed/OR/ER capacity tables exist yet — these two are real
            // counts, not true utilization percentages against capacity.
            'bed_occupancy' => Admission::whereNull('discharge_date')->count(),
            'er_utilization' => $totalAdmissions > 0
                ? round(($allAdmissions->where('admission_type', 'Emergency')->count() / $totalAdmissions) * 100, 1)
                : 0,
            'surgery_utilization' => 0, // no Surgery/OR scheduling module built yet
            'turnover' => $dischargesThisMonth->count(),
        ];

        return view('pages.analytics.operational', compact('stats'));
    }

    public function readmission()
    {
        // Rule-based tiers from real admission history — not an ML
        // prediction, since this system has no trained model. "High" =
        // 3+ admissions in 6 months, "Medium" = exactly 2, "Low" = 1.
        $counts = Admission::where('admission_date', '>=', now()->subMonths(6))
            ->select('patient_id', DB::raw('COUNT(*) as admission_count'))
            ->groupBy('patient_id')
            ->get();

        $stats = [
            'high_risk' => $counts->where('admission_count', '>=', 3)->count(),
            'medium_risk' => $counts->where('admission_count', 2)->count(),
            'low_risk' => $counts->where('admission_count', 1)->count(),
            // The view's copy calls this "model accuracy," but there is no
            // trained model in this system — this is really data
            // completeness (% of admissions with a discharge recorded),
            // kept under the same key so the existing view doesn't break.
            // Worth relabeling in the Blade file to avoid overstating it.
            'prediction_accuracy' => Admission::count() > 0
                ? round((Admission::whereNotNull('discharge_date')->count() / Admission::count()) * 100, 1)
                : 0,
        ];

        $patients = Admission::with('patient')
            ->whereNull('discharge_date')
            ->orderByDesc('admission_date')
            ->take(8)
            ->get();

        return view('pages.analytics.readmission', compact('stats', 'patients'));
    }

    public function reports()
    {
        $reports = Report::orderByDesc('generated_at')->get();

        return view('pages.analytics.reports', compact('reports'));
    }
}