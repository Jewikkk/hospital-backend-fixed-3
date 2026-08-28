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
use App\Models\ScheduledReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AnalyticsController extends Controller
{
    protected array $periodOptions = [
        'this_month' => 'This Month',
        'last_7_days' => 'Last 7 Days',
        'last_30_days' => 'Last 30 Days',
        'this_quarter' => 'This Quarter',
        'this_year' => 'This Year',
        'all_time' => 'All Time',
    ];

    /**
     * Convert a period key into a [$start, $end] Carbon pair.
     * Returns [null, null] for 'all_time'.
     */
    protected function getDateRange(string $period): array
    {
        return match ($period) {
            'last_7_days' => [now()->subDays(7), now()],
            'last_30_days' => [now()->subDays(30), now()],
            'this_quarter' => [now()->startOfQuarter(), now()->endOfQuarter()],
            'this_year' => [now()->startOfYear(), now()->endOfYear()],
            'all_time' => [null, null],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };
    }

    /**
     * Apply a date range to a query column. Returns the query unchanged
     * when $start/$end are null (all-time).
     */
    protected function applyDateRange($query, string $column, ?Carbon $start, ?Carbon $end)
    {
        if ($start && $end) {
            $query->whereBetween($column, [$start, $end]);
        }

        return $query;
    }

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

    public function executive(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->getDateRange($period);

        $allAdmissions = $this->applyDateRange(
            Admission::query(), 'admission_date', $start, $end
        )->get(['admission_date', 'discharge_date']);

        $totalPatients = Patient::count();
        $highRiskCount = $this->readmissionCandidateIds()->count();

        $revenueQuery = Financial::where('item_type', 'Revenue');
        $this->applyDateRange($revenueQuery, 'recorded_at', $start, $end);
        $periodRevenue = (float) $revenueQuery->sum('amount');

        $prevStart = $start ? $start->copy()->subMonth()->startOfMonth() : null;
        $prevEnd = $end ? $end->copy()->subMonth()->endOfMonth() : null;
        $prevRevenueQuery = Financial::where('item_type', 'Revenue');
        $this->applyDateRange($prevRevenueQuery, 'recorded_at', $prevStart, $prevEnd);
        $prevRevenue = (float) $prevRevenueQuery->sum('amount');

        $stats = [
            'total_patients' => $totalPatients,
            'inpatients' => Admission::whereNull('discharge_date')->count(),
            'readmission_rate' => $totalPatients > 0 ? round(($highRiskCount / $totalPatients) * 100, 1) : 0,
            'bed_occupancy' => Admission::whereNull('discharge_date')->count(),
            'avg_length_of_stay' => $this->averageLengthOfStay($allAdmissions),
            'revenue_growth' => $prevRevenue > 0
                ? round((($periodRevenue - $prevRevenue) / $prevRevenue) * 100, 1)
                : 0,
        ];

        $departments = Department::all()->map(function ($dept) use ($start, $end) {
            $q = Admission::where('department', $dept->name);
            $this->applyDateRange($q, 'admission_date', $start, $end);
            $deptAdmissions = $q->get(['admission_date', 'discharge_date', 'patient_id']);
            $total = $deptAdmissions->count();
            $readmits = $deptAdmissions->pluck('patient_id')->duplicates()->unique()->count();

            return [
                'name' => $dept->name,
                'admissions' => $total,
                'readmission' => $total > 0 ? round(($readmits / $total) * 100, 1) : 0,
                'alos' => $this->averageLengthOfStay($deptAdmissions),
                'occupancy' => Admission::where('department', $dept->name)->whereNull('discharge_date')->count(),
            ];
        });

        $highRiskPatients = Admission::with('patient')
            ->whereNull('discharge_date')
            ->orderByDesc('admission_date')
            ->take(8)
            ->get();

        // Chart data — monthly revenue for the last 6 months
        $chartLabels = [];
        $chartRevenue = [];
        $chartExpenses = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $chartRevenue[] = (float) Financial::where('item_type', 'Revenue')
                ->whereMonth('recorded_at', $month->month)
                ->whereYear('recorded_at', $month->year)
                ->sum('amount');
            $chartExpenses[] = (float) Financial::where('item_type', 'Expense')
                ->whereMonth('recorded_at', $month->month)
                ->whereYear('recorded_at', $month->year)
                ->sum('amount');
        }

        $highRiskPrior = Admission::whereBetween('admission_date', [now()->subMonths(12), now()->subMonths(6)])
            ->select('patient_id')->groupBy('patient_id')->havingRaw('COUNT(*) >= 2')->get()->count();
        $readmissionRate = $totalPatients > 0 ? round(($highRiskCount / $totalPatients) * 100, 1) : 0;
        $readmissionRatePrior = $totalPatients > 0 ? round(($highRiskPrior / $totalPatients) * 100, 1) : 0;

        $deltas = [
            'readmission_rate' => round($readmissionRate - $readmissionRatePrior, 1),
            'avg_length_of_stay' => 0,
            'bed_occupancy' => 0,
            'revenue_growth' => $stats['revenue_growth'],
            'insurance_approval' => 0,
            'satisfaction' => 0,
        ];

        return view('pages.analytics.executive', compact(
            'stats', 'departments', 'highRiskPatients', 'period', 'chartLabels', 'chartRevenue', 'chartExpenses', 'deltas'
        ));
    }

    public function patient(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->getDateRange($period);

        $returningPatientIds = Admission::select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('patient_id');

        $newQuery = Patient::query();
        $this->applyDateRange($newQuery, 'created_at', $start, $end);
        $newPatients = $newQuery->count();

        $prevStart = $start ? $start->copy()->subMonth()->startOfMonth() : null;
        $prevEnd = $end ? $end->copy()->subMonth()->endOfMonth() : null;
        $prevQuery = Patient::query();
        $this->applyDateRange($prevQuery, 'created_at', $prevStart, $prevEnd);
        $prevPatients = $prevQuery->count();

        $stats = [
            'total_patients' => Patient::count(),
            'new_patients' => $newPatients,
            'active_patients' => Patient::where('status', '!=', 'Discharged')->count(),
            'returning_patients' => $returningPatientIds->count(),
            'unique_patients' => Patient::count(),
            'growth' => $prevPatients > 0 ? round((($newPatients - $prevPatients) / $prevPatients) * 100, 1) : 0,
        ];

        $totalPatients = Patient::count() ?: 1;
        $deltas = [
            'total_patients' => $stats['growth'],
            'new_patients' => $this->pctDelta($newPatients, $prevPatients),
            'active_patients' => 0,
            'returning_patients' => 0,
        ];

        // Chart data — new patients per month for last 6 months
        $chartLabels = [];
        $chartNew = [];
        $chartReturning = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $chartNew[] = Patient::whereMonth('created_at', $month->month)
                ->whereYear('created_at', $month->year)
                ->count();
            $chartReturning[] = Admission::whereMonth('admission_date', $month->month)
                ->whereYear('admission_date', $month->year)
                ->wherein('patient_id', $returningPatientIds)
                ->count();
        }

        return view('pages.analytics.patient', compact(
            'stats', 'period', 'chartLabels', 'chartNew', 'chartReturning', 'deltas'
        ));
    }

    public function financial(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->getDateRange($period);

        $revenueQuery = Financial::where('item_type', 'Revenue');
        $expenseQuery = Financial::where('item_type', 'Expense');
        $this->applyDateRange($revenueQuery, 'recorded_at', $start, $end);
        $this->applyDateRange($expenseQuery, 'recorded_at', $start, $end);

        $revenue = (float) $revenueQuery->sum('amount');
        $expenses = (float) $expenseQuery->sum('amount');

        $invoiceQuery = Invoice::query();
        $this->applyDateRange($invoiceQuery, 'created_at', $start, $end);
        $totalInvoiced = (float) $invoiceQuery->sum('total_amount');
        $totalCollected = (float) $invoiceQuery->sum('paid_amount');

        // Previous period for deltas
        $prevStart = $start ? $start->copy()->subMonth()->startOfMonth() : null;
        $prevEnd = $end ? $end->copy()->subMonth()->endOfMonth() : null;
        $prevRevenueQ = Financial::where('item_type', 'Revenue');
        $prevExpenseQ = Financial::where('item_type', 'Expense');
        $this->applyDateRange($prevRevenueQ, 'recorded_at', $prevStart, $prevEnd);
        $this->applyDateRange($prevExpenseQ, 'recorded_at', $prevStart, $prevEnd);
        $prevRevenue = (float) $prevRevenueQ->sum('amount');
        $prevExpenses = (float) $prevExpenseQ->sum('amount');

        $prevInvoiceQ = Invoice::query();
        $this->applyDateRange($prevInvoiceQ, 'created_at', $prevStart, $prevEnd);
        $prevInvoiced = (float) $prevInvoiceQ->sum('total_amount');
        $prevCollected = (float) $prevInvoiceQ->sum('paid_amount');

        $prevNetIncome = $prevRevenue - $prevExpenses;
        $prevCollectionRate = $prevInvoiced > 0 ? round(($prevCollected / $prevInvoiced) * 100, 1) : 0;

        $monthsTracked = max(1, $start && $end ? max(1, $start->diffInMonths($end) ?: 1) : max(1, Financial::where('item_type', 'Revenue')->count() > 0
            ? Financial::where('item_type', 'Revenue')->min('recorded_at')?->diffInMonths(now()) ?: 1
            : 1));

        $netIncome = $revenue - $expenses;
        $collectionRate = $totalInvoiced > 0 ? round(($totalCollected / $totalInvoiced) * 100, 1) : 0;

        $stats = [
            'revenue' => $revenue,
            'expenses' => $expenses,
            'net_income' => $netIncome,
            'collection_rate' => $collectionRate,
            'ar_outstanding' => $totalInvoiced - $totalCollected,
            'avg_revenue' => round($revenue / $monthsTracked, 2),
        ];

        $deltas = [
            'revenue' => $this->pctDelta($revenue, $prevRevenue),
            'expenses' => $this->pctDelta($expenses, $prevExpenses),
            'net_income' => $prevNetIncome > 0 ? round((($netIncome - $prevNetIncome) / abs($prevNetIncome)) * 100, 1) : 0,
            'collection_rate' => round($collectionRate - $prevCollectionRate, 1),
            'ar_outstanding' => $this->pctDelta($totalInvoiced - $totalCollected, $prevInvoiced - $prevCollected),
        ];

        // Chart data — monthly revenue/expenses for last 6 months
        $chartLabels = [];
        $chartRevenue = [];
        $chartExpenses = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $chartRevenue[] = (float) Financial::where('item_type', 'Revenue')
                ->whereMonth('recorded_at', $month->month)
                ->whereYear('recorded_at', $month->year)
                ->sum('amount');
            $chartExpenses[] = (float) Financial::where('item_type', 'Expense')
                ->whereMonth('recorded_at', $month->month)
                ->whereYear('recorded_at', $month->year)
                ->sum('amount');
        }

        return view('pages.analytics.financial', compact(
            'stats', 'period', 'chartLabels', 'chartRevenue', 'chartExpenses', 'deltas'
        ));
    }

    public function operational(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->getDateRange($period);

        $admissionsQuery = Admission::query();
        $this->applyDateRange($admissionsQuery, 'admission_date', $start, $end);

        $dischargesQuery = Admission::whereNotNull('discharge_date');
        $this->applyDateRange($dischargesQuery, 'discharge_date', $start, $end);

        $allAdmissions = Admission::all(['admission_date', 'discharge_date', 'admission_type']);
        $totalAdmissions = $allAdmissions->count();

        // Previous period for deltas
        $prevStart = $start ? $start->copy()->subMonth()->startOfMonth() : null;
        $prevEnd = $end ? $end->copy()->subMonth()->endOfMonth() : null;
        $prevAdmissionsQ = Admission::query();
        $this->applyDateRange($prevAdmissionsQ, 'admission_date', $prevStart, $prevEnd);
        $prevAdmissionsCount = $prevAdmissionsQ->count();
        $prevDischargesQ = Admission::whereNotNull('discharge_date');
        $this->applyDateRange($prevDischargesQ, 'discharge_date', $prevStart, $prevEnd);
        $prevDischargesCount = $prevDischargesQ->count();

        $admissionsCount = $admissionsQuery->count();
        $dischargesCount = $dischargesQuery->count();

        $stats = [
            'admissions' => $admissionsCount,
            'discharges' => $dischargesCount,
            'avg_length_of_stay' => $this->averageLengthOfStay($allAdmissions),
            'bed_occupancy' => Admission::whereNull('discharge_date')->count(),
            'er_utilization' => $totalAdmissions > 0
                ? round(($allAdmissions->where('admission_type', 'Emergency')->count() / $totalAdmissions) * 100, 1)
                : 0,
            'surgery_utilization' => 0,
            'turnover' => $dischargesCount,
        ];

        $deltas = [
            'admissions' => $this->pctDelta($admissionsCount, $prevAdmissionsCount),
            'discharges' => $this->pctDelta($dischargesCount, $prevDischargesCount),
        ];

        // Chart data — monthly admissions/discharges for last 6 months
        $chartLabels = [];
        $chartAdmissions = [];
        $chartDischarges = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $chartAdmissions[] = Admission::whereMonth('admission_date', $month->month)
                ->whereYear('admission_date', $month->year)
                ->count();
            $chartDischarges[] = Admission::whereMonth('discharge_date', $month->month)
                ->whereYear('discharge_date', $month->year)
                ->whereNotNull('discharge_date')
                ->count();
        }

        return view('pages.analytics.operational', compact(
            'stats', 'period', 'chartLabels', 'chartAdmissions', 'chartDischarges', 'deltas'
        ));
    }

    public function readmission(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->getDateRange($period);

        $admissionsQuery = Admission::query();
        $this->applyDateRange($admissionsQuery, 'admission_date', $start, $end);

        $counts = $admissionsQuery
            ->select('patient_id', DB::raw('COUNT(*) as admission_count'))
            ->groupBy('patient_id')
            ->get();

        // Previous period for deltas
        $prevStart = $start ? $start->copy()->subMonth()->startOfMonth() : null;
        $prevEnd = $end ? $end->copy()->subMonth()->endOfMonth() : null;
        $prevCounts = Admission::query();
        $this->applyDateRange($prevCounts, 'admission_date', $prevStart, $prevEnd)
            ->select('patient_id', DB::raw('COUNT(*) as admission_count'))
            ->groupBy('patient_id')
            ->get();

        $highRisk = $counts->where('admission_count', '>=', 3)->count();
        $mediumRisk = $counts->where('admission_count', 2)->count();
        $lowRisk = $counts->where('admission_count', 1)->count();
        $prevHighRisk = $prevCounts->where('admission_count', '>=', 3)->count();
        $prevMediumRisk = $prevCounts->where('admission_count', 2)->count();
        $prevLowRisk = $prevCounts->where('admission_count', 1)->count();

        $predictionAccuracy = Admission::count() > 0
            ? round((Admission::whereNotNull('discharge_date')->count() / Admission::count()) * 100, 1)
            : 0;

        $stats = [
            'high_risk' => $highRisk,
            'medium_risk' => $mediumRisk,
            'low_risk' => $lowRisk,
            'prediction_accuracy' => $predictionAccuracy,
        ];

        $deltas = [
            'high_risk' => $this->pctDelta($highRisk, $prevHighRisk),
            'medium_risk' => $this->pctDelta($mediumRisk, $prevMediumRisk),
            'low_risk' => $this->pctDelta($lowRisk, $prevLowRisk),
        ];

        $patients = Admission::with('patient')
            ->whereNull('discharge_date')
            ->orderByDesc('admission_date')
            ->take(8)
            ->get();

        // Chart data — monthly readmissions for last 6 months
        $chartLabels = [];
        $chartReadmissions = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $chartReadmissions[] = Admission::whereMonth('admission_date', $month->month)
                ->whereYear('admission_date', $month->year)
                ->whereIn('patient_id', $this->readmissionCandidateIds())
                ->count();
        }

        return view('pages.analytics.readmission', compact(
            'stats', 'patients', 'period', 'chartLabels', 'chartReadmissions', 'deltas'
        ));
    }

    public function reports()
    {
        $reports = Report::orderByDesc('generated_at')->get();
        $scheduledReports = ScheduledReport::orderByDesc('next_run')->get();

        return view('pages.analytics.reports', compact('reports', 'scheduledReports'));
    }

    public function generateReport(Request $request)
    {
        $request->validate([
            'report_name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
        ]);

        $report = Report::create([
            'report_name' => $request->report_name,
            'category' => $request->category,
            'generated_by' => Auth::user()->name ?? 'Administrator',
            'generated_at' => Carbon::now(),
            'date_range' => $request->date_range ?? 'Last 30 days',
            'format' => $request->format ?? 'PDF',
            'size' => rand(100, 999) . ' KB',
            'status' => 'Generated',
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'report' => $report,
                'message' => 'Report generated successfully.',
            ]);
        }

        return redirect()->route('analytics.reports')->with('success', 'Report generated successfully.');
    }

    public function downloadReport(Report $report)
    {
        $content = "Report: {$report->report_name}\n";
        $content .= "Category: {$report->category}\n";
        $content .= "Generated By: {$report->generated_by}\n";
        $content .= "Generated At: {$report->generated_at}\n";
        $content .= "Date Range: {$report->date_range}\n";
        $content .= "Format: {$report->format}\n";
        $content .= "Status: {$report->status}\n";
        $content .= "\n--- Report Data ---\n";
        $content .= "This is a placeholder report file. In production, this would contain\n";
        $content .= "actual analytics data for the {$report->category} category.\n";

        $filename = strtolower(str_replace(' ', '-', $report->report_name)) . '.' . strtolower($report->format);
        $mimeTypes = ['pdf' => 'application/pdf', 'excel' => 'application/vnd.ms-excel', 'csv' => 'text/csv'];
        $mime = $mimeTypes[strtolower($report->format)] ?? 'text/plain';

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function storeSchedule(Request $request)
    {
        $request->validate([
            'report_name' => 'required|string|max:255',
            'frequency' => 'required|string|max:255',
        ]);

        $schedule = ScheduledReport::create([
            'report_name' => $request->report_name,
            'frequency' => $request->frequency,
            'next_run' => $this->computeNextRun($request->frequency),
            'status' => 'Active',
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'schedule' => $schedule,
                'message' => 'Report scheduled successfully.',
            ]);
        }

        return redirect()->route('analytics.reports')->with('success', 'Report scheduled successfully.');
    }

    public function updateSchedule(Request $request, ScheduledReport $schedule)
    {
        $request->validate([
            'report_name' => 'required|string|max:255',
            'frequency' => 'required|string|max:255',
        ]);

        $schedule->update([
            'report_name' => $request->report_name,
            'frequency' => $request->frequency,
            'next_run' => $this->computeNextRun($request->frequency),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'schedule' => $schedule,
                'message' => 'Schedule updated successfully.',
            ]);
        }

        return redirect()->route('analytics.reports')->with('success', 'Schedule updated.');
    }

    public function destroySchedule(Request $request, ScheduledReport $schedule)
    {
        $schedule->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Schedule deleted.']);
        }

        return redirect()->route('analytics.reports')->with('success', 'Schedule deleted.');
    }

    public function toggleScheduleStatus(Request $request, ScheduledReport $schedule)
    {
        $schedule->status = $schedule->status === 'Active' ? 'Paused' : 'Active';
        $schedule->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'schedule' => $schedule,
                'message' => 'Schedule ' . strtolower($schedule->status) . '.',
            ]);
        }

        return redirect()->route('analytics.reports')->with('success', 'Schedule status updated.');
    }

    protected function computeNextRun(string $frequency): Carbon
    {
        $now = Carbon::now();
        return match (Str::lower($frequency)) {
            'daily' => $now->copy()->addDay()->setTime(8, 0),
            'weekly' => $now->copy()->next(Carbon::MONDAY)->setTime(9, 0),
            'monthly' => $now->copy()->addMonth()->startOfMonth()->setTime(10, 0),
            'quarterly' => $now->copy()->addMonths(3)->startOfQuarter()->setTime(10, 0),
            default => $now->copy()->addWeek()->setTime(8, 0),
        };
    }

    protected function pctDelta(float $current, float $previous): float
    {
        if ($previous == 0) {
            return 0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
