<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\GenerateReportRequest;
use App\Http\Requests\Analytics\ReportScheduleRequest;
use App\Models\Admission;
use App\Models\ArchiveEvent;
use App\Models\Claim;
use App\Models\Department;
use App\Models\DischargeClearance;
use App\Models\Financial;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Report;
use App\Models\ScheduledReport;
use App\Models\Setting;
use App\Services\ArchiveEligibility;
use App\Services\ArchiveEvents;
use App\Services\AuditLogger;
use App\Services\DataQualityService;
use App\Services\ReadmissionRiskService;
use App\Services\ReportDateWindow;
use App\Services\ReportRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AnalyticsController extends Controller
{
    /**
     * Reports are rendered into real files now, so the renderer is shared by the
     * generate action, the download action and the scheduled runner. One
     * renderer means a report produced by the scheduler is byte-identical to one
     * produced by hand.
     */
    public function __construct(private readonly ReportRenderer $reportRenderer) {}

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
     * Hospital bed capacity from System Settings (matches Dashboard).
     */
    protected function bedCapacity(): int
    {
        $capacity = (int) (Setting::where('setting_key', 'hospital_bed_capacity')->value('setting_value') ?: 350);

        return $capacity > 0 ? $capacity : 350;
    }

    protected function occupancyPct(int $inpatients): float
    {
        return round(($inpatients / $this->bedCapacity()) * 100, 1);
    }

    /**
     * Real collections revenue. Reads the Financial ledger first (aligns
     * with it once populated); falls back to Invoice paid_amount so that
     * recording a payment always moves analytics revenue. The financials
     * table has no writer yet, so without the fallback every revenue
     * KPI/chart would sit at zero no matter how many payments land.
     * Same fallback pattern as DashboardController's revenue trend.
     */
    protected function revenueBetween(?Carbon $start, ?Carbon $end): float
    {
        $financial = (float) $this->applyDateRange(
            Financial::where('item_type', 'Revenue'), 'recorded_at', $start, $end
        )->sum('amount');
        if ($financial != 0) {
            return $financial;
        }

        return (float) $this->applyDateRange(
            Invoice::query(), 'invoice_date', $start, $end
        )->sum('paid_amount');
    }

    protected function revenueOnDay(Carbon $day): float
    {
        $financial = (float) Financial::where('item_type', 'Revenue')
            ->whereDate('recorded_at', $day)->sum('amount');
        if ($financial != 0) {
            return $financial;
        }

        return (float) Invoice::whereDate('invoice_date', $day)->sum('paid_amount');
    }

    protected function revenueInMonth(Carbon $month): float
    {
        $financial = (float) Financial::where('item_type', 'Revenue')
            ->whereMonth('recorded_at', $month->month)
            ->whereYear('recorded_at', $month->year)
            ->sum('amount');
        if ($financial != 0) {
            return $financial;
        }

        return (float) Invoice::whereMonth('invoice_date', $month->month)
            ->whereYear('invoice_date', $month->year)
            ->sum('paid_amount');
    }

    /**
     * Inpatient census as of a date: admitted on/before, not yet discharged.
     */
    protected function inpatientCensusAt(Carbon $date): int
    {
        return Admission::whereDate('admission_date', '<=', $date->toDateString())
            ->where(function ($q) use ($date) {
                $q->whereNull('discharge_date')
                    ->orWhereDate('discharge_date', '>', $date->toDateString());
            })->count();
    }

    /**
     * Insurance approval rate: approved / decided claims in scope.
     */
    protected function approvalRate($query): float
    {
        $decided = (clone $query)->whereIn('status', ['Approved', 'Rejected'])->count();
        $approved = (clone $query)->where('status', 'Approved')->count();

        return $decided > 0 ? round(($approved / $decided) * 100, 1) : 0;
    }

    /**
     * Patients with 2+ admissions in the last 6 months — utilization proxy
     * for readmission pressure. The per-patient PREDICTIVE score lives in
     * ReadmissionRiskService::scorePatient() (0-100, explainable factors);
     * this proxy feeds charts/alerts that need a simple cohort definition.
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
        )->get(['patient_id', 'admission_date', 'discharge_date', 'admission_type', 'department', 'diagnosis']);

        $totalPatients = Patient::count();
        $highRiskCount = $this->readmissionCandidateIds()->count();
        $currentInpatients = Admission::whereNull('discharge_date')->count();
        $prevCensus = $start ? $this->inpatientCensusAt($start->copy()->subDay()) : $currentInpatients;

        $prevStart = $start ? $start->copy()->subMonth()->startOfMonth() : null;
        $prevEnd = $end ? $end->copy()->subMonth()->endOfMonth() : null;

        $approvalQuery = Claim::query();
        $this->applyDateRange($approvalQuery, 'date_filed', $start, $end);
        $approvalRate = $this->approvalRate($approvalQuery);
        $prevApprovalQuery = Claim::query();
        $this->applyDateRange($prevApprovalQuery, 'date_filed', $prevStart, $prevEnd);
        $prevApprovalRate = $this->approvalRate($prevApprovalQuery);

        // Real collections revenue (Financial ledger first, Invoice
        // paid_amount fallback so payments always move this number).
        $periodRevenue = $this->revenueBetween($start, $end);

        $prevRevenue = $this->revenueBetween($prevStart, $prevEnd);

        $stats = [
            'total_patients' => $totalPatients,
            'inpatients' => $currentInpatients,
            'readmission_rate' => $totalPatients > 0 ? round(($highRiskCount / $totalPatients) * 100, 1) : 0,
            'bed_occupancy' => $this->occupancyPct($currentInpatients),
            'insurance_approval' => $approvalRate,
            'period_revenue' => $periodRevenue,
            'model_updated' => Admission::max('updated_at') ?? now(),
            'avg_length_of_stay' => $this->averageLengthOfStay($allAdmissions),
            'revenue_growth' => $prevRevenue > 0
                ? round((($periodRevenue - $prevRevenue) / $prevRevenue) * 100, 1)
                : 0,
        ];

        $deptInpatients = Admission::whereNull('discharge_date')
            ->select('department', DB::raw('COUNT(*) as census'))
            ->groupBy('department')
            ->pluck('census', 'department');
        $totalCensus = max(1, $deptInpatients->sum());

        $departments = Department::all()->map(function ($dept) use ($start, $end, $deptInpatients, $totalCensus) {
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
                'occupancy' => round((($deptInpatients[$dept->name] ?? 0) / $totalCensus) * 100, 1),
            ];
        });

        // Risk bands for the banner (same 3/2/1 definition as readmission()).
        $bandBase = Admission::query();
        $this->applyDateRange($bandBase, 'admission_date', $start, $end);
        $bandCounts = (clone $bandBase)
            ->select('patient_id', DB::raw('COUNT(*) as admission_count'))
            ->groupBy('patient_id')
            ->get();
        $bandHigh = $bandCounts->where('admission_count', '>=', 3)->count();
        $bandMedium = $bandCounts->where('admission_count', 2)->count();
        $bandLow = $bandCounts->where('admission_count', 1)->count();
        $bandTotal = max(1, $bandHigh + $bandMedium + $bandLow);
        $candidateIds = $bandCounts->where('admission_count', '>=', 2)->pluck('patient_id');

        // Top diagnoses among at-risk patients (share of their admissions).
        $candidateAdmissions = (clone $bandBase)->whereIn('patient_id', $candidateIds)->get(['diagnosis']);
        $candidateTotal = max(1, $candidateAdmissions->count());
        $topDiagnoses = $candidateAdmissions->filter(fn ($a) => trim((string) $a->diagnosis) !== '')
            ->countBy(fn ($a) => trim((string) $a->diagnosis))
            ->sortDesc()->take(5)
            ->map(fn ($count, $diagnosis) => [
                'name' => $diagnosis,
                'pct' => round(($count / $candidateTotal) * 100, 1),
            ])->values();

        // Rule-based risk factors, all computed from live tables.
        $periodAdmissions = $bandBase->get(['patient_id', 'admission_type', 'admission_date', 'discharge_date']);
        $periodTotal = max(1, $periodAdmissions->count());
        $periodPatientIds = $periodAdmissions->pluck('patient_id')->unique();
        $over65 = $periodPatientIds->count() > 0
            ? Patient::whereIn('id', $periodPatientIds)->whereDate('birth_date', '<=', now()->subYears(65))->count()
            : 0;
        $longStay = $periodAdmissions->filter(fn ($a) => $a->discharge_date
            && $a->admission_date->diffInDays($a->discharge_date) > 5)->count();
        $riskFactors = [
            ['name' => 'Prior Hospitalizations', 'pct' => round(($candidateIds->count() / max(1, $periodPatientIds->count())) * 100, 1)],
            ['name' => 'Age Over 65', 'pct' => round(($over65 / max(1, $periodPatientIds->count())) * 100, 1)],
            ['name' => 'Emergency Admission', 'pct' => round(($periodAdmissions->where('admission_type', 'Emergency')->count() / $periodTotal) * 100, 1)],
            ['name' => 'Long Stay Over 5 Days', 'pct' => round(($longStay / $periodTotal) * 100, 1)],
            ['name' => 'Previous Readmission', 'pct' => round(($candidateIds->count() / max(1, $periodPatientIds->count())) * 100, 1)],
        ];

        // High-risk table: current candidates, ranked by admission count.
        $highRiskPatients = Admission::with('patient')
            ->whereNull('discharge_date')
            ->whereIn('patient_id', $candidateIds)
            ->get()
            ->groupBy('patient_id')
            ->map(fn ($stays) => [
                'admission' => $stays->sortByDesc('admission_date')->first(),
                'score' => $stays->count(),
                'last_discharge' => $stays->max('discharge_date'),
            ])
            ->sortByDesc('score')
            ->take(8)
            ->pluck('admission')
            ->filter()
            ->values();
        foreach ($highRiskPatients as $row) {
            $row->setAttribute('risk_score', Admission::where('patient_id', $row->patient_id)->count());
            $row->setAttribute('last_discharge_at', Admission::where('patient_id', $row->patient_id)->whereNotNull('discharge_date')->max('discharge_date'));
        }

        // 12-month readmission trend: actual candidate admissions, prior-year
        // baseline as predicted, and rate over monthly admission totals.
        $trendLabels = [];
        $trendActual = [];
        $trendPredicted = [];
        $trendRate = [];
        for ($i = 11; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $trendLabels[] = $month->format('M');
            $actual = Admission::whereMonth('admission_date', $month->month)
                ->whereYear('admission_date', $month->year)
                ->whereIn('patient_id', $this->readmissionCandidateIds())
                ->count();
            $prior = $month->copy()->subYear();
            $predicted = Admission::whereMonth('admission_date', $prior->month)
                ->whereYear('admission_date', $prior->year)
                ->whereIn('patient_id', $this->readmissionCandidateIds())
                ->count();
            $monthTotal = Admission::whereMonth('admission_date', $month->month)
                ->whereYear('admission_date', $month->year)
                ->count();
            $trendActual[] = $actual;
            $trendPredicted[] = $predicted;
            $trendRate[] = $monthTotal > 0 ? round(($actual / $monthTotal) * 100, 1) : 0;
        }

        // Capacity + population, all live.
        $occupancyPctLive = $this->occupancyPct($currentInpatients);
        $execBase = $allAdmissions->count();
        $erPct = $execBase > 0 ? round(($allAdmissions->where('admission_type', 'Emergency')->count() / $execBase) * 100, 1) : 0;
        $surgeryPct = $execBase > 0 ? round(($allAdmissions->where('department', 'Surgery')->count() / $execBase) * 100, 1) : 0;
        $capacityDonuts = [
            'bed' => [$occupancyPctLive, round(100 - $occupancyPctLive, 1)],
            'er' => [$erPct, round(100 - $erPct, 1)],
            'surgery' => [$surgeryPct, round(100 - $surgeryPct, 1)],
        ];

        $birthDates = Patient::whereNotNull('birth_date')->pluck('birth_date');
        $ageGroups = ['0-17' => 0, '18-34' => 0, '35-49' => 0, '50-64' => 0, '65-79' => 0, '80+' => 0];
        foreach ($birthDates as $dob) {
            $age = Carbon::parse($dob)->age;
            $bucket = $age < 18 ? '0-17' : ($age < 35 ? '18-34' : ($age < 50 ? '35-49' : ($age < 65 ? '50-64' : ($age < 80 ? '65-79' : '80+'))));
            $ageGroups[$bucket]++;
        }
        $genderSplit = Patient::select('gender', DB::raw('COUNT(*) as total'))->groupBy('gender')->pluck('total', 'gender');

        $rangeLabel = $start && $end
            ? $start->format('M d, Y').' – '.$end->format('M d, Y')
            : 'All Time';

        // 7-day sparklines for the KPI strip.
        $spark = function (callable $fn) {
            $out = [];
            for ($i = 6; $i >= 0; $i--) {
                $out[] = $fn(now()->subDays($i));
            }

            return $out;
        };
        $sparks = [
            'readmissionRate' => $spark(fn ($day) => Admission::whereDate('admission_date', $day)->whereIn('patient_id', $this->readmissionCandidateIds())->count()),
            'alos' => $spark(function ($day) {
                $done = Admission::whereDate('discharge_date', $day)->get(['admission_date', 'discharge_date']);

                return $this->averageLengthOfStay($done);
            }),
            'bedOccupancy' => $spark(fn ($day) => $this->occupancyPct($this->inpatientCensusAt($day))),
            'revenueGrowth' => $spark(fn ($day) => $this->revenueOnDay($day)),
            'approvalRate' => $spark(function ($day) {
                $decided = Claim::whereDate('date_filed', $day)->whereIn('status', ['Approved', 'Rejected'])->count();
                $approved = Claim::whereDate('date_filed', $day)->where('status', 'Approved')->count();

                return $decided > 0 ? round(($approved / $decided) * 100, 1) : 0;
            }),
            // No 'satisfaction' spark: the Patient Satisfaction KPI was removed.
            // The sparkline was always a flat zero array feeding a hardcoded
            // 94.1% card, so the chart and the number were unrelated.
        ];

        // Chart data — monthly revenue for the last 6 months
        $chartLabels = [];
        $chartRevenue = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $chartRevenue[] = $this->revenueInMonth($month);
        }

        $highRiskPrior = Admission::whereBetween('admission_date', [now()->subMonths(12), now()->subMonths(6)])
            ->select('patient_id')->groupBy('patient_id')->havingRaw('COUNT(*) >= 2')->get()->count();
        $readmissionRate = $totalPatients > 0 ? round(($highRiskCount / $totalPatients) * 100, 1) : 0;
        $readmissionRatePrior = $totalPatients > 0 ? round(($highRiskPrior / $totalPatients) * 100, 1) : 0;

        $deltas = [
            'readmission_rate' => round($readmissionRate - $readmissionRatePrior, 1),
            'avg_length_of_stay' => 0,
            'bed_occupancy' => round($this->occupancyPct($currentInpatients) - $this->occupancyPct($prevCensus), 1),
            'revenue_growth' => $stats['revenue_growth'],
            'insurance_approval' => round($approvalRate - $prevApprovalRate, 1),
            // No 'satisfaction' delta: same removal as the KPI card.
            'period_revenue' => $this->pctDelta($periodRevenue, $prevRevenue),
        ];

        return view('pages.analytics.executive', compact(
            'stats', 'departments', 'highRiskPatients', 'period', 'chartLabels', 'chartRevenue', 'deltas',
            'bandHigh', 'bandMedium', 'bandLow', 'bandTotal', 'topDiagnoses', 'riskFactors',
            'trendLabels', 'trendActual', 'trendPredicted', 'trendRate',
            'capacityDonuts', 'ageGroups', 'genderSplit', 'rangeLabel', 'sparks'
        ));
    }

    /**
     * Quick-filter age brackets used by patient analytics.
     *
     * @return array{0?:int,1?:int}|null [minAge, maxAge|null]
     */
    protected function ageBracket(?string $key): ?array
    {
        return match ($key) {
            '0-17' => [0, 17],
            '18-30' => [18, 30],
            '31-45' => [31, 45],
            '46-60' => [46, 60],
            '61-75' => [61, 75],
            '76+' => [76, null],
            default => null,
        };
    }

    protected function applyAgeBracket($query, string $column, ?array $bracket)
    {
        if ($bracket) {
            $query->whereDate($column, '<=', now()->subYears($bracket[0])->toDateString());
            if ($bracket[1] !== null) {
                $query->whereDate($column, '>', now()->subYears($bracket[1] + 1)->toDateString());
            }
        }

        return $query;
    }

    public function patient(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->getDateRange($period);

        // Quick filters (all optional, remembered in the form).
        $filterDept = $request->input('department');
        $filterAge = $this->ageBracket($request->input('age_group'));
        $filterGender = $request->input('gender');
        $filterInsurance = $request->input('insurance');
        $filters = [
            'department' => $filterDept,
            'age_group' => $request->input('age_group'),
            'gender' => $filterGender,
            'insurance' => $filterInsurance,
        ];

        $patientScope = function () use ($filterAge, $filterGender) {
            $q = Patient::query();
            $this->applyAgeBracket($q, 'birth_date', $filterAge);
            if (in_array($filterGender, ['Male', 'Female', 'Other'])) {
                $q->where('gender', $filterGender);
            }

            return $q;
        };
        $admissionScope = function () use ($filterDept, $filterAge, $filterGender) {
            $q = Admission::query();
            if ($filterDept) {
                $q->where('department', $filterDept);
            }
            if ($filterAge || $filterGender) {
                $q->whereHas('patient', function ($p) use ($filterAge, $filterGender) {
                    $this->applyAgeBracket($p, 'birth_date', $filterAge);
                    if (in_array($filterGender, ['Male', 'Female', 'Other'])) {
                        $p->where('gender', $filterGender);
                    }
                });
            }

            return $q;
        };

        $returningPatientIds = Admission::select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('patient_id');

        $newQuery = $patientScope();
        $this->applyDateRange($newQuery, 'created_at', $start, $end);
        $newPatients = $newQuery->count();

        $prevStart = $start ? $start->copy()->subMonth()->startOfMonth() : null;
        $prevEnd = $end ? $end->copy()->subMonth()->endOfMonth() : null;
        $prevQuery = $patientScope();
        $this->applyDateRange($prevQuery, 'created_at', $prevStart, $prevEnd);
        $prevPatients = $prevQuery->count();

        $uniqueQuery = $admissionScope()->select('patient_id')->distinct();
        $this->applyDateRange($uniqueQuery, 'admission_date', $start, $end);
        $uniquePatients = $uniqueQuery->count('patient_id');
        $prevUniqueQuery = Admission::select('patient_id')->distinct();
        $this->applyDateRange($prevUniqueQuery, 'admission_date', $prevStart, $prevEnd);
        $prevUniquePatients = $prevUniqueQuery->count('patient_id');

        $activePatients = (clone $patientScope())->where('status', '!=', 'Discharged')->count();
        $prevActivePatients = $this->applyDateRange($patientScope(), 'created_at', null, $prevEnd)->where('status', '!=', 'Discharged')->count();
        $prevReturningIds = $this->applyDateRange(Admission::select('patient_id'), 'admission_date', null, $prevEnd)
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('patient_id');
        $growth = $prevPatients > 0 ? round((($newPatients - $prevPatients) / $prevPatients) * 100, 1) : 0;
        $prevGrowthBase = $prevStart ? $patientScope()->where('created_at', '<', $prevStart)->count() : 0;
        $prevGrowth = $prevGrowthBase > 0 ? round((($prevPatients - $prevGrowthBase) / $prevGrowthBase) * 100, 1) : 0;
        $totalPatients = $patientScope()->count();

        $stats = [
            'total_patients' => $totalPatients,
            'new_patients' => $newPatients,
            'active_patients' => $activePatients,
            'returning_patients' => $returningPatientIds->count(),
            'unique_patients' => $uniquePatients,
            'growth' => $growth,
        ];

        $deltas = [
            'total_patients' => $stats['growth'],
            'new_patients' => $this->pctDelta($newPatients, $prevPatients),
            'active_patients' => $this->pctDelta($activePatients, $prevActivePatients),
            'returning_patients' => $this->pctDelta($returningPatientIds->count(), $prevReturningIds->count()),
            'unique_patients' => $this->pctDelta($uniquePatients, $prevUniquePatients),
            'growth_change' => round($growth - $prevGrowth, 1),
        ];

        // Chart data — new/active/returning per month for last 6 months.
        $chartLabels = [];
        $chartNew = [];
        $chartReturning = [];
        $chartActive = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $monthNew = (clone $patientScope())
                ->whereMonth('created_at', $month->month)
                ->whereYear('created_at', $month->year)
                ->count();
            $chartNew[] = $monthNew;
            $chartReturning[] = (clone $admissionScope())
                ->whereMonth('admission_date', $month->month)
                ->whereYear('admission_date', $month->year)
                ->wherein('patient_id', $returningPatientIds)
                ->count();
            $chartActive[] = (clone $patientScope())
                ->whereDate('created_at', '<=', $month->copy()->endOfMonth()->toDateString())
                ->where('status', '!=', 'Discharged')
                ->count();
        }

        // Demographics from live patients (filters apply).
        $ageBuckets = ['0-17' => 0, '18-30' => 0, '31-45' => 0, '46-60' => 0, '61-75' => 0, '76+' => 0];
        foreach ((clone $patientScope())->whereNotNull('birth_date')->pluck('birth_date') as $dob) {
            $age = Carbon::parse($dob)->age;
            $bucket = $age < 18 ? '0-17' : ($age < 31 ? '18-30' : ($age < 46 ? '31-45' : ($age < 61 ? '46-60' : ($age < 76 ? '61-75' : '76+'))));
            $ageBuckets[$bucket]++;
        }
        $genderCounts = (clone $patientScope())->select('gender', DB::raw('COUNT(*) as total'))->groupBy('gender')->pluck('total', 'gender');

        $ages = (clone $patientScope())->whereNotNull('birth_date')->pluck('birth_date')
            ->map(fn ($dob) => Carbon::parse($dob)->age)->sort()->values();
        $avgAge = $ages->isNotEmpty() ? round($ages->avg(), 1) : 0;
        $medianAge = $ages->isNotEmpty() ? $ages->median() : 0;
        $maleCount = $genderCounts['Male'] ?? 0;
        $femaleCount = $genderCounts['Female'] ?? 0;
        $admissionCount = $admissionScope()->count();
        $overview = [
            'avg_age' => $avgAge,
            'median_age' => $medianAge,
            'mf_ratio' => $femaleCount > 0 ? round($maleCount / $femaleCount, 2).' : 1' : ($maleCount > 0 ? '—' : '0 : 0'),
            'avg_visits' => $totalPatients > 0 ? round($admissionCount / $totalPatients, 1) : 0,
            'conversion' => $totalPatients > 0 ? round(($newPatients / $totalPatients) * 100, 1) : 0,
            'chronic_condition_patients' => (clone $patientScope())
                ->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))->from('patients_conditions')
                        ->whereColumn('patients_conditions.patient_id', 'patients.id');
                })
                ->count(),
        ];

        // Patient origin from patients.address_city. The column is encrypted at
        // rest, so it cannot be grouped in SQL; the model decrypts on read and
        // the grouping is done here over the filtered patient set.
        $originCities = (clone $patientScope())->get(['address_city'])
            ->map(fn ($patient) => trim((string) $patient->address_city))
            ->map(fn ($city) => $city === '' ? 'Not recorded' : $city);
        $originTotal = $originCities->count();
        $patientOrigin = $originTotal > 0
            ? $originCities->countBy()->sortDesc()->take(8)
                ->map(fn ($count, $city) => [
                    'name' => $city,
                    'count' => $count,
                    'pct' => round(($count / $originTotal) * 100, 1),
                ])->values()
            : collect();

        // Top diagnoses + departments (period + filters apply).
        $diagQuery = $admissionScope()->whereNotNull('diagnosis')->where('diagnosis', '!=', '');
        $this->applyDateRange($diagQuery, 'admission_date', $start, $end);
        $diagTotal = max(1, (clone $diagQuery)->count());
        $topDiagnoses = (clone $diagQuery)->select('diagnosis', DB::raw('COUNT(*) as total'))
            ->groupBy('diagnosis')->orderByDesc('total')->take(8)->get()
            ->map(fn ($row) => ['name' => $row->diagnosis, 'count' => $row->total, 'pct' => round(($row->total / $diagTotal) * 100, 1)]);

        $deptQuery = $admissionScope();
        $this->applyDateRange($deptQuery, 'admission_date', $start, $end);
        $deptTotal = max(1, (clone $deptQuery)->count());
        $deptBreakdown = (clone $deptQuery)->select('department', DB::raw('COUNT(*) as total'))
            ->groupBy('department')->orderByDesc('total')->take(8)->get()
            ->map(fn ($row) => ['name' => $row->department ?: 'Unassigned', 'count' => $row->total, 'pct' => round(($row->total / $deptTotal) * 100, 1)]);

        // Insurance mix from real claims (provider filter applies).
        $claimBase = Claim::query();
        if ($filterInsurance) {
            $claimBase->where('insurance_provider', $filterInsurance);
        }
        $claimRows = (clone $claimBase)->select('insurance_provider', DB::raw('COUNT(*) as total'))
            ->groupBy('insurance_provider')->orderByDesc('total')->get();
        $claimTotal = max(1, $claimRows->sum('total'));
        $insuranceMix = $claimRows->map(function ($row) use ($claimTotal) {
            $provider = (string) $row->insurance_provider;
            $label = stripos($provider, 'philhealth') !== false ? 'PhilHealth'
                : (preg_match('/maxicare|medicard|intellicare|hmo/i', $provider) ? 'HMO ('.$provider.')'
                : (stripos($provider, 'private') !== false ? 'Private Insurance' : $provider));

            return ['name' => $label, 'count' => $row->total, 'pct' => round(($row->total / $claimTotal) * 100, 1)];
        });

        // Visit frequency buckets (filters apply).
        $visitCounts = (clone $admissionScope())->select('patient_id', DB::raw('COUNT(*) as visits'))
            ->groupBy('patient_id')->pluck('visits');
        $visitBuckets = [
            ['label' => '1 Visit', 'count' => $visitCounts->filter(fn ($v) => $v === 1)->count()],
            ['label' => '2 - 3 Visits', 'count' => $visitCounts->filter(fn ($v) => $v >= 2 && $v <= 3)->count()],
            ['label' => '4 - 6 Visits', 'count' => $visitCounts->filter(fn ($v) => $v >= 4 && $v <= 6)->count()],
            ['label' => '7 or more Visits', 'count' => $visitCounts->filter(fn ($v) => $v >= 7)->count()],
        ];

        // Retention cohorts: month of first admission, active in M1..M6.
        $firstVisits = Admission::select('patient_id', DB::raw('MIN(DATE(admission_date)) as first_visit'))
            ->groupBy('patient_id')->get();
        $cohorts = $firstVisits->groupBy(fn ($row) => Carbon::parse($row->first_visit)->format('Y-m'))
            ->sortKeysDesc()->take(5);
        $cohortTable = [];
        foreach ($cohorts as $monthKey => $members) {
            $ids = $members->pluck('patient_id');
            $base = Carbon::createFromFormat('Y-m', $monthKey)->startOfMonth();
            $row = ['label' => $base->format('M Y'), 'cells' => []];
            for ($m = 0; $m <= 5; $m++) {
                $windowStart = $base->copy()->addMonths($m)->startOfMonth();
                $windowEnd = $base->copy()->addMonths($m)->endOfMonth();
                if ($windowStart->isFuture()) {
                    $row['cells'][] = null;

                    continue;
                }
                $active = Admission::whereIn('patient_id', $ids)
                    ->whereBetween('admission_date', [$windowStart, $windowEnd])->distinct()->count('patient_id');
                $row['cells'][] = $members->count() > 0 ? round(($active / $members->count()) * 100) : 0;
            }
            $cohortTable[] = $row;
        }

        // 7-day sparklines.
        $spark = function (callable $fn) {
            $out = [];
            for ($i = 6; $i >= 0; $i--) {
                $out[] = $fn(now()->subDays($i));
            }

            return $out;
        };
        $sparks = [
            'totalPatients' => $spark(fn ($day) => (clone $patientScope())->whereDate('created_at', '<=', $day->toDateString())->count()),
            'newPatients' => $spark(fn ($day) => (clone $patientScope())->whereDate('created_at', $day->toDateString())->count()),
            'activePatients' => $spark(fn ($day) => (clone $patientScope())->whereDate('created_at', '<=', $day->toDateString())->where('status', '!=', 'Discharged')->count()),
            'returningPatients' => $spark(fn ($day) => (clone $admissionScope())->whereDate('admission_date', $day->toDateString())->wherein('patient_id', $returningPatientIds)->count()),
            'uniquePatients' => $spark(fn ($day) => (clone $admissionScope())->whereDate('admission_date', $day->toDateString())->distinct()->count('patient_id')),
            'growth' => $spark(fn ($day) => (clone $patientScope())->whereDate('created_at', $day->toDateString())->count()),
        ];

        $rangeLabel = $start && $end ? $start->format('M d, Y').' – '.$end->format('M d, Y') : 'All Time';
        $departments = Department::orderBy('name')->pluck('name');
        $providers = Claim::select('insurance_provider')->distinct()->orderBy('insurance_provider')->pluck('insurance_provider');
        $newVsReturning = [
            $newPatients,
            $returningPatientIds->count(),
            max(0, $totalPatients - $newPatients - $returningPatientIds->count()),
        ];

        return view('pages.analytics.patient', compact(
            'stats', 'period', 'chartLabels', 'chartNew', 'chartReturning', 'chartActive', 'deltas',
            'ageBuckets', 'genderCounts', 'overview', 'topDiagnoses', 'deptBreakdown',
            'insuranceMix', 'visitBuckets', 'cohortTable', 'sparks', 'rangeLabel',
            'departments', 'providers', 'filters', 'newVsReturning', 'patientOrigin'
        ));
    }

    public function financial(Request $request)
    {
        $period = $request->input('period', 'this_month');
        [$start, $end] = $this->getDateRange($period);

        // Real collections revenue (Financial ledger first, Invoice
        // paid_amount fallback so payments always move this number).
        $revenue = $this->revenueBetween($start, $end);

        $invoiceQuery = Invoice::query();
        $this->applyDateRange($invoiceQuery, 'created_at', $start, $end);
        $totalInvoiced = (float) $invoiceQuery->sum('total_amount');
        $totalCollected = (float) $invoiceQuery->sum('paid_amount');

        // Previous period for deltas
        $prevStart = $start ? $start->copy()->subMonth()->startOfMonth() : null;
        $prevEnd = $end ? $end->copy()->subMonth()->endOfMonth() : null;
        $prevRevenue = $this->revenueBetween($prevStart, $prevEnd);

        $prevInvoiceQ = Invoice::query();
        $this->applyDateRange($prevInvoiceQ, 'created_at', $prevStart, $prevEnd);
        $prevInvoiced = (float) $prevInvoiceQ->sum('total_amount');
        $prevCollected = (float) $prevInvoiceQ->sum('paid_amount');

        $prevCollectionRate = $prevInvoiced > 0 ? round(($prevCollected / $prevInvoiced) * 100, 1) : 0;

        $patientCount = max(1, Patient::count());

        $collectionRate = $totalInvoiced > 0 ? round(($totalCollected / $totalInvoiced) * 100, 1) : 0;
        $avgRevenue = round($revenue / $patientCount, 2);
        $prevAvgRevenue = round($prevRevenue / $patientCount, 2);

        $stats = [
            'revenue' => $revenue,
            'collection_rate' => $collectionRate,
            'ar_outstanding' => $totalInvoiced - $totalCollected,
            'avg_revenue' => $avgRevenue,
            'range_label' => $start && $end ? $start->format('M d, Y').' – '.$end->format('M d, Y') : 'All Time',
        ];

        $deltas = [
            'revenue' => $this->pctDelta($revenue, $prevRevenue),
            'collection_rate' => round($collectionRate - $prevCollectionRate, 1),
            'ar_outstanding' => $this->pctDelta($totalInvoiced - $totalCollected, $prevInvoiced - $prevCollected),
            'avg_revenue' => $this->pctDelta($avgRevenue, $prevAvgRevenue),
        ];

        // Chart data — monthly revenue for last 12 months.
        $chartLabels = [];
        $chartRevenue = [];
        for ($i = 11; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $chartRevenue[] = $this->revenueInMonth($month);
        }

        // Revenue by invoice department (period-scoped).
        $revDeptQuery = Invoice::query();
        $this->applyDateRange($revDeptQuery, 'invoice_date', $start, $end);
        $revDeptRows = (clone $revDeptQuery)->select('department', DB::raw('SUM(total_amount) as total'))
            ->groupBy('department')->orderByDesc('total')->get();
        $revDeptTotal = max(1, $revDeptRows->sum('total'));
        $revenueByDept = $revDeptRows->map(fn ($row) => [
            'name' => $row->department ?: 'Unassigned',
            'total' => (float) $row->total,
            'pct' => round(((float) $row->total / $revDeptTotal) * 100, 1),
        ]);

        // Payor mix from real claims (period-scoped by filing date).
        $payorQuery = Claim::query();
        $this->applyDateRange($payorQuery, 'date_filed', $start, $end);
        $payorRows = (clone $payorQuery)->select('insurance_provider', DB::raw('SUM(amount_claimed) as total'))
            ->groupBy('insurance_provider')->orderByDesc('total')->get();
        $payorTotal = max(1, $payorRows->sum('total'));
        $payorMix = $payorRows->map(fn ($row) => [
            'name' => $row->insurance_provider ?: 'Unknown',
            'total' => (float) $row->total,
            'pct' => round(((float) $row->total / $payorTotal) * 100, 1),
        ]);

        // AR aging buckets from unpaid invoice balances.
        $arBuckets = [
            ['label' => '0 - 30 Days', 'min' => 0, 'max' => 30, 'class' => ''],
            ['label' => '31 - 60 Days', 'min' => 31, 'max' => 60, 'class' => ''],
            ['label' => '61 - 90 Days', 'min' => 61, 'max' => 90, 'class' => 'orange'],
            ['label' => '91 - 120 Days', 'min' => 91, 'max' => 120, 'class' => 'orange'],
            ['label' => '120+ Days', 'min' => 121, 'max' => null, 'class' => 'danger'],
        ];
        $arGrand = max(1, $totalInvoiced - $totalCollected);
        $arMax = 0;
        foreach ($arBuckets as &$bucket) {
            $bucketTotal = 0;
            Invoice::whereColumn('total_amount', '>', 'paid_amount')
                ->get(['invoice_date', 'total_amount', 'paid_amount'])
                ->each(function ($inv) use (&$bucketTotal, $bucket) {
                    $age = $inv->invoice_date ? now()->diffInDays($inv->invoice_date) : 0;
                    if ($age >= $bucket['min'] && ($bucket['max'] === null || $age <= $bucket['max'])) {
                        $bucketTotal += (float) $inv->total_amount - (float) $inv->paid_amount;
                    }
                });
            $bucket['total'] = round($bucketTotal, 2);
            $bucket['pct'] = round(($bucketTotal / $arGrand) * 100, 1);
            $arMax = max($arMax, $bucket['pct']);
        }
        unset($bucket);
        foreach ($arBuckets as &$bucket) {
            $bucket['width'] = $arMax > 0 ? round(($bucket['pct'] / $arMax) * 100) : 0;
        }
        unset($bucket);
        $arOver90 = ($arBuckets[3]['total'] ?? 0) + ($arBuckets[4]['total'] ?? 0);
        $arOver90Pct = round(($arOver90 / $arGrand) * 100, 1);

        // Collections received, on both lenses the app can actually measure.
        // Replaces the old cash flow triple, whose "out" was the expense total
        // (always zero) and whose "net" was therefore its own "in".
        $cashIn = (float) (clone $invoiceQuery)->sum('paid_amount');
        $paymentQuery = Payment::query();
        $this->applyDateRange($paymentQuery, 'payment_date', $start, $end);
        $cashFlow = [
            'in' => $cashIn,
            'payments' => (float) (clone $paymentQuery)->where('status', Payment::STATUS_COMPLETED)->sum('amount_paid'),
        ];

        // 7-day sparklines.
        $spark = function (callable $fn) {
            $out = [];
            for ($i = 6; $i >= 0; $i--) {
                $out[] = $fn(now()->subDays($i));
            }

            return $out;
        };
        $sparks = [
            'revenue' => $spark(fn ($day) => $this->revenueOnDay($day)),
            'collectionRate' => $spark(function ($day) {
                $inv = (float) Invoice::whereDate('created_at', $day)->sum('total_amount');
                $paid = (float) Invoice::whereDate('created_at', $day)->sum('paid_amount');

                return $inv > 0 ? round(($paid / $inv) * 100, 1) : 0;
            }),
            'arOutstanding' => $spark(fn ($day) => (float) Invoice::whereDate('created_at', '<=', $day->toDateString())->sum('total_amount') - (float) Invoice::whereDate('created_at', '<=', $day->toDateString())->sum('paid_amount')),
            'avgRevenue' => $spark(function ($day) {
                $patients = Patient::whereDate('created_at', '<=', $day->toDateString())->count();

                return $patients > 0 ? round($this->revenueOnDay($day) / $patients, 2) : 0;
            }),
        ];

        $fmtCompact = fn ($v) => $v >= 1000000 ? round($v / 1000000, 2).'M' : ($v >= 1000 ? round($v / 1000, 1).'K' : number_format($v, 2));

        return view('pages.analytics.financial', compact(
            'stats', 'period', 'chartLabels', 'chartRevenue', 'deltas',
            'revenueByDept', 'payorMix', 'arBuckets', 'arOver90', 'arOver90Pct',
            'cashFlow', 'sparks', 'fmtCompact'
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

        $allAdmissions = Admission::all(['admission_date', 'discharge_date', 'admission_type', 'department']);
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

        $periodAdmissions = (clone $admissionsQuery)->get(['admission_date', 'discharge_date']);
        $prevAlosAdmissions = (clone $prevAdmissionsQ)->get(['admission_date', 'discharge_date']);
        $avgStay = $this->averageLengthOfStay($periodAdmissions);
        $prevAvgStay = $this->averageLengthOfStay($prevAlosAdmissions);

        // Surgery utilization = % of admissions where department is Surgery (real DB metric, not hardcoded 0)
        $surgeryCount = $allAdmissions->where('department', 'Surgery')->count();
        $surgeryUtilization = $totalAdmissions > 0 ? round(($surgeryCount / $totalAdmissions) * 100, 1) : 0;

        $currentInpatients = Admission::whereNull('discharge_date')->count();
        $prevCensus = $start ? $this->inpatientCensusAt($start->copy()->subDay()) : $currentInpatients;
        $turnover = $admissionsCount > 0 ? round(($dischargesCount / $admissionsCount) * 100, 1) : 0;
        $prevTurnover = $prevAdmissionsCount > 0 ? round(($prevDischargesCount / $prevAdmissionsCount) * 100, 1) : 0;

        $prevUtilBase = (clone $prevAdmissionsQ)->get(['admission_type', 'department']);
        $prevUtilTotal = max(1, $prevUtilBase->count());
        $prevEr = round(($prevUtilBase->where('admission_type', 'Emergency')->count() / $prevUtilTotal) * 100, 1);
        $prevSurgery = round(($prevUtilBase->where('department', 'Surgery')->count() / $prevUtilTotal) * 100, 1);
        $erUtil = $totalAdmissions > 0
            ? round(($allAdmissions->where('admission_type', 'Emergency')->count() / $totalAdmissions) * 100, 1)
            : 0;

        $stats = [
            'admissions' => $admissionsCount,
            'discharges' => $dischargesCount,
            'avg_length_of_stay' => $avgStay,
            'bed_occupancy' => $this->occupancyPct($currentInpatients),
            'er_utilization' => $erUtil,
            'surgery_utilization' => $surgeryUtilization,
            'turnover' => $turnover,
        ];

        $deltas = [
            'admissions' => $this->pctDelta($admissionsCount, $prevAdmissionsCount),
            'discharges' => $this->pctDelta($dischargesCount, $prevDischargesCount),
            'avg_length_of_stay' => round($avgStay - $prevAvgStay, 1),
            'bed_occupancy' => round($this->occupancyPct($currentInpatients) - $this->occupancyPct($prevCensus), 1),
            'turnover' => round($turnover - $prevTurnover, 1),
            'er_utilization' => round($erUtil - $prevEr, 1),
            'surgery_utilization' => round($surgeryUtilization - $prevSurgery, 1),
        ];

        // Department ALOS / turnover / operational score (period-scoped).
        $deptRows = (clone $admissionsQuery)->get(['department', 'patient_id', 'admission_date', 'discharge_date']);
        $deptGroups = $deptRows->groupBy(fn ($a) => $a->department ?: 'Unassigned');
        $deptAlosMax = 0;
        $deptStats = [];
        foreach ($deptGroups as $deptName => $rows) {
            $alos = $this->averageLengthOfStay($rows);
            $deptTotal = $rows->count();
            $deptDischarged = $rows->whereNotNull('discharge_date')->count();
            $deptReadmits = $rows->pluck('patient_id')->duplicates()->unique()->count();
            $deptReadmission = $deptTotal > 0 ? round(($deptReadmits / $deptTotal) * 100, 1) : 0;
            $deptTurnover = $deptTotal > 0 ? round(($deptDischarged / $deptTotal) * 100, 1) : 0;
            // Composite score: penalize readmission + excess stay over 3 days.
            $score = (int) min(99, max(40, round(100 - $deptReadmission - max(0, $alos - 3) * 4)));
            $driver = $deptReadmission >= max(10, max(0, $alos - 3) * 4)
                ? "Readmission {$deptReadmission}%"
                : ($alos > 3 ? "Avg stay {$alos}d" : 'Stable throughput');
            $deptAlosMax = max($deptAlosMax, $alos);
            $deptStats[] = [
                'name' => $deptName, 'alos' => $alos, 'turnover' => $deptTurnover,
                'score' => $score, 'driver' => $driver, 'admissions' => $deptTotal,
            ];
        }
        usort($deptStats, fn ($a, $b) => $b['alos'] <=> $a['alos']);
        $turnoverStats = $deptStats;
        usort($turnoverStats, fn ($a, $b) => $b['turnover'] <=> $a['turnover']);
        $scoreStats = $deptStats;
        usort($scoreStats, fn ($a, $b) => $b['score'] <=> $a['score']);

        // Discharge process from real clearances.
        $clearanceBase = DischargeClearance::query();
        $clearancePending = (clone $clearanceBase)->where('status', '!=', 'Ready for Discharge')->count();
        $clearanceReady = (clone $clearanceBase)->where('status', 'Ready for Discharge')->count();
        $clearanceProgress = round((float) (clone $clearanceBase)->avg('progress') ?? 0, 1);
        $dischargeProcess = [
            ['label' => 'Pending Clearances', 'value' => number_format($clearancePending), 'delta' => null],
            ['label' => 'Ready for Discharge', 'value' => number_format($clearanceReady), 'delta' => null],
            ['label' => 'Avg Clearance Progress', 'value' => $clearanceProgress.'%', 'delta' => null],
        ];

        // Patient flow from live admissions.
        $flowEmergency = (clone $admissionsQuery)->where('admission_type', 'Emergency')->count();
        $flowElective = (clone $admissionsQuery)->where('admission_type', 'Elective')->count();
        $flowInHouse = Admission::whereNull('discharge_date')->count();

        // Live alerts from thresholds on real numbers.
        $opAlerts = [];
        if ($this->occupancyPct($currentInpatients) >= 80) {
            $opAlerts[] = ['level' => 'danger', 'icon' => 'fa-triangle-exclamation', 'title' => "Bed occupancy is above 80% ({$this->occupancyPct($currentInpatients)}%).", 'sub' => 'Consider capacity management.'];
        }
        if ($clearancePending > 0) {
            $opAlerts[] = ['level' => 'info', 'icon' => 'fa-circle-info', 'title' => "{$clearancePending} discharge(s) still pending clearance.", 'sub' => 'Follow up for discharge clearance.'];
        }
        if ($turnover < 50 && $admissionsCount > 0) {
            $opAlerts[] = ['level' => 'warning', 'icon' => 'fa-triangle-exclamation', 'title' => "Turnover is {$turnover}% — discharges lag admissions.", 'sub' => 'Review pending discharges.'];
        }
        if ($opAlerts === []) {
            $opAlerts[] = ['level' => 'success', 'icon' => 'fa-circle-check', 'title' => 'Operations within normal thresholds.', 'sub' => 'Occupancy, turnover, and clearances look healthy.'];
        }

        // 7-day sparklines.
        $spark = function (callable $fn) {
            $out = [];
            for ($i = 6; $i >= 0; $i--) {
                $out[] = $fn(now()->subDays($i));
            }

            return $out;
        };
        $sparks = [
            'admissions' => $spark(fn ($day) => Admission::whereDate('admission_date', $day)->count()),
            'discharges' => $spark(fn ($day) => Admission::whereDate('discharge_date', $day)->count()),
            'alos' => $spark(function ($day) {
                return $this->averageLengthOfStay(Admission::whereDate('discharge_date', $day)->get(['admission_date', 'discharge_date']));
            }),
            'bedOccupancy' => $spark(fn ($day) => $this->occupancyPct($this->inpatientCensusAt($day))),
            'erUtilization' => $spark(function ($day) {
                $total = Admission::whereDate('admission_date', $day)->count();

                return $total > 0 ? round((Admission::whereDate('admission_date', $day)->where('admission_type', 'Emergency')->count() / $total) * 100, 1) : 0;
            }),
            'surgeryUtilization' => $spark(function ($day) {
                $total = Admission::whereDate('admission_date', $day)->count();

                return $total > 0 ? round((Admission::whereDate('admission_date', $day)->where('department', 'Surgery')->count() / $total) * 100, 1) : 0;
            }),
            'turnover' => $spark(function ($day) {
                $adm = Admission::whereDate('admission_date', $day)->count();
                $dis = Admission::whereDate('discharge_date', $day)->count();

                return $adm > 0 ? round(($dis / $adm) * 100, 1) : 0;
            }),
        ];

        $rangeLabel = $start && $end ? $start->format('M d, Y').' — '.$end->format('M d, Y') : 'All Time';

        // Patients handled by each doctor (attending physician), period-scoped.
        $doctorWorkload = (clone $admissionsQuery)
            ->select('attending_physician', DB::raw('COUNT(DISTINCT patient_id) as patients'), DB::raw('COUNT(*) as admissions'))
            ->whereNotNull('attending_physician')
            ->where('attending_physician', '!=', '')
            ->groupBy('attending_physician')
            ->orderByDesc('patients')
            ->take(8)
            ->get()
            ->map(fn ($row) => [
                'doctor' => $row->attending_physician,
                'patients' => (int) $row->patients,
                'admissions' => (int) $row->admissions,
            ])->values();

        // Most common diagnoses in the selected period.
        $diagnosisTotal = max(1, (clone $admissionsQuery)->whereNotNull('diagnosis')->where('diagnosis', '!=', '')->count());
        $commonDiagnoses = (clone $admissionsQuery)
            ->whereNotNull('diagnosis')
            ->where('diagnosis', '!=', '')
            ->select('diagnosis', DB::raw('COUNT(*) as total'))
            ->groupBy('diagnosis')
            ->orderByDesc('total')
            ->take(8)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->diagnosis,
                'count' => (int) $row->total,
                'pct' => round(($row->total / $diagnosisTotal) * 100, 1),
            ])->values();

        // Admissions by type (period-scoped) for the type breakdown card.
        $typeBreakdown = (clone $admissionsQuery)->select('admission_type', DB::raw('COUNT(*) as total'))
            ->groupBy('admission_type')->orderByDesc('total')->get()
            ->map(fn ($row) => ['name' => $row->admission_type ?: 'Unspecified', 'count' => $row->total])
            ->values()->all();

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
            'stats', 'period', 'chartLabels', 'chartAdmissions', 'chartDischarges', 'deltas',
            'deptStats', 'deptAlosMax', 'turnoverStats', 'scoreStats', 'dischargeProcess',
            'flowEmergency', 'flowElective', 'flowInHouse', 'opAlerts', 'sparks', 'rangeLabel',
            'typeBreakdown', 'doctorWorkload', 'commonDiagnoses'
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
        $prevCounts = $this->applyDateRange(Admission::query(), 'admission_date', $prevStart, $prevEnd)
            ->select('patient_id', DB::raw('COUNT(*) as admission_count'))
            ->groupBy('patient_id')
            ->get();

        $highRisk = $counts->where('admission_count', '>=', 3)->count();
        $mediumRisk = $counts->where('admission_count', 2)->count();
        $lowRisk = $counts->where('admission_count', 1)->count();
        $prevHighRisk = $prevCounts->where('admission_count', '>=', 3)->count();
        $prevMediumRisk = $prevCounts->where('admission_count', 2)->count();
        $prevLowRisk = $prevCounts->where('admission_count', 1)->count();

        // Rule-based risk bands for this page: 3+ admissions = high,
        // exactly 2 = medium, 1 = low (period-scoped). The global
        // readmissionCandidateIds() proxy (>= 2 in 6mo) feeds charts and
        // alerts; high+medium here approximates that candidate set.
        $totalAdmissions = Admission::count();
        $totalDischarged = Admission::whereNotNull('discharge_date')->count();
        $dischargeRate = $totalAdmissions > 0 ? round(($totalDischarged / $totalAdmissions) * 100, 1) : 0;
        $prevTotalAdmissions = $prevCounts->sum('admission_count');
        $prevDischarged = $this->applyDateRange(Admission::whereNotNull('discharge_date'), 'discharge_date', $prevStart, $prevEnd)->count();
        $prevDischargeRate = $prevTotalAdmissions > 0 ? round(($prevDischarged / $prevTotalAdmissions) * 100, 1) : 0;

        $riskTotal = $highRisk + $mediumRisk + $lowRisk;
        $readmissionRate = $riskTotal > 0 ? round((($highRisk + $mediumRisk) / $riskTotal) * 100, 1) : 0;
        $prevRiskTotal = $prevHighRisk + $prevMediumRisk + $prevLowRisk;
        $prevReadmissionRate = $prevRiskTotal > 0 ? round((($prevHighRisk + $prevMediumRisk) / $prevRiskTotal) * 100, 1) : 0;

        $stats = [
            'high_risk' => $highRisk,
            'medium_risk' => $mediumRisk,
            'low_risk' => $lowRisk,
            'discharge_rate' => $dischargeRate,
            'readmission_rate' => $readmissionRate,
            // Rule-based confusion proxy on the period cohort: flagged
            // high-risk readmissions (TP), medium band (FP watchlist),
            // low band (TN), previously-flagged now missed (FN).
            'false_negatives' => max(0, $prevHighRisk - $highRisk),
        ];

        $deltas = [
            'high_risk' => $this->pctDelta($highRisk, $prevHighRisk),
            'medium_risk' => $this->pctDelta($mediumRisk, $prevMediumRisk),
            'low_risk' => $this->pctDelta($lowRisk, $prevLowRisk),
            'discharge_rate' => round($dischargeRate - $prevDischargeRate, 1),
            'readmission_rate' => round($readmissionRate - $prevReadmissionRate, 1),
        ];

        // Monitoring table: current inpatient candidates, ranked by stays.
        $monitorIds = Admission::whereNull('discharge_date')
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) >= 2')
            ->pluck('patient_id');
        $patients = Admission::with('patient')
            ->whereNull('discharge_date')
            ->whereIn('patient_id', $monitorIds)
            ->get()
            ->groupBy('patient_id')
            ->map(fn ($stays) => [
                'admission' => $stays->sortByDesc('admission_date')->first(),
                'stays' => $stays->count(),
                'last_discharge' => $stays->max('discharge_date'),
            ])
            ->sortByDesc('stays')
            ->take(8);

        // Average readmit interval across candidates with 2+ dated stays.
        $intervals = Admission::whereIn('patient_id', $monitorIds)
            ->orderBy('admission_date')
            ->get(['patient_id', 'admission_date'])
            ->groupBy('patient_id')
            ->map(function ($stays) {
                $dates = $stays->map(fn ($s) => Carbon::parse($s->admission_date))->sort()->values();
                $gaps = [];
                for ($i = 1; $i < $dates->count(); $i++) {
                    $gaps[] = $dates[$i - 1]->diffInDays($dates[$i]);
                }

                return $gaps;
            })->flatten();
        $avgInterval = $intervals->isNotEmpty() ? round($intervals->avg(), 1) : 0;

        // Heatmap: per-department candidate rate placed in its % bucket.
        $heatDepts = Admission::select('department')->distinct()->orderBy('department')->pluck('department')->take(6);
        $heatmap = [];
        foreach ($heatDepts as $deptName) {
            $deptIds = Admission::where('department', $deptName)->distinct()->pluck('patient_id');
            $deptTotal = max(1, $deptIds->count());
            $deptCandidates = $deptIds->intersect($this->readmissionCandidateIds())->count();
            $rate = round(($deptCandidates / $deptTotal) * 100, 1);
            $bucket = $rate < 5 ? 0 : ($rate < 10 ? 1 : ($rate < 15 ? 2 : ($rate < 20 ? 3 : 4)));
            $cells = [null, null, null, null, null];
            $cells[$bucket] = $deptCandidates;
            $heatmap[] = ['name' => $deptName ?: 'Unassigned', 'cells' => $cells];
        }

        // High-risk cohort demographics from live patients.
        $cohortIds = $this->readmissionCandidateIds();
        $cohortAges = ['0-17' => 0, '18-30' => 0, '31-45' => 0, '46-60' => 0, '61-75' => 0, '76+' => 0];
        foreach (Patient::whereIn('id', $cohortIds)->whereNotNull('birth_date')->pluck('birth_date') as $dob) {
            $age = Carbon::parse($dob)->age;
            $bucket = $age < 18 ? '0-17' : ($age < 31 ? '18-30' : ($age < 46 ? '31-45' : ($age < 61 ? '46-60' : ($age < 76 ? '61-75' : '76+'))));
            $cohortAges[$bucket]++;
        }
        $cohortGender = Patient::whereIn('id', $cohortIds)->select('gender', DB::raw('COUNT(*) as total'))->groupBy('gender')->pluck('total', 'gender');
        $cohortTotal = max(1, array_sum($cohortAges));

        // Chart data — monthly readmissions for last 6 months, prior-window
        // actuals as the predicted baseline, and monthly admission totals
        // so the rate line is computed from real denominators.
        $chartLabels = [];
        $chartReadmissions = [];
        $chartPredicted = [];
        $chartTotals = [];
        $candidates = $this->readmissionCandidateIds();
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $chartLabels[] = $month->format('M');
            $chartReadmissions[] = Admission::whereMonth('admission_date', $month->month)
                ->whereYear('admission_date', $month->year)
                ->whereIn('patient_id', $candidates)
                ->count();
            $prior = $month->copy()->subMonths(6);
            $chartPredicted[] = Admission::whereMonth('admission_date', $prior->month)
                ->whereYear('admission_date', $prior->year)
                ->whereIn('patient_id', $candidates)
                ->count();
            $chartTotals[] = Admission::whereMonth('admission_date', $month->month)
                ->whereYear('admission_date', $month->year)
                ->count();
        }

        $rangeLabel = $start && $end ? $start->format('M d, Y').' – '.$end->format('M d, Y') : 'All Time';

        // ---- Predictive Patient Readmission Risk (main HADS feature) ----
        // Transparent 0-100 score per patient via ReadmissionRiskService.
        // Cohort counts above stay as the utilization proxy (test-stable);
        // scores below power the monitoring table, factors, and metrics.
        $cohortAvg = $avgInterval > 0 ? (float) $avgInterval : ReadmissionRiskService::cohortAvgInterval();
        $scorePoolIds = $cohortIds->merge($monitorIds)->unique()->take(300);
        $scorePool = Patient::whereIn('id', $scorePoolIds)->get();
        if ($scorePool->isEmpty()) {
            $scorePool = Patient::orderByDesc('id')->limit(50)->get();
        }
        $scored = ReadmissionRiskService::scoreMany($scorePool, $cohortAvg)->values()->all();
        $featureImportance = ReadmissionRiskService::featureImportance($scored);
        $actualMap = ReadmissionRiskService::actual30dMap();
        $modelMetrics = ReadmissionRiskService::evaluate($scored, $actualMap);
        $modelVersion = ReadmissionRiskService::MODEL_VERSION;
        $medianInterval = $intervals->isNotEmpty() ? $intervals->sort()->values()[(int) floor($intervals->count() / 2)] : 0;

        // Live top diagnoses among at-risk cohort (replaces sample list).
        $candidateAdmissions = Admission::whereIn('patient_id', $cohortIds)->whereNotNull('diagnosis')->where('diagnosis', '!=', '')->get(['diagnosis']);
        $candidateTotal = max(1, $candidateAdmissions->count());
        $topHighRiskDiagnoses = $candidateAdmissions->countBy(fn ($a) => trim((string) $a->diagnosis))->sortDesc()->take(5)
            ->map(fn ($c, $d) => ['name' => $d, 'count' => $c, 'pct' => round($c / $candidateTotal * 100, 1)])->values()->all();

        // Live top departments by candidate rate.
        $deptRates = [];
        foreach (Admission::select('department')->distinct()->pluck('department') as $deptName) {
            if (! $deptName) {
                continue;
            }
            $deptIds = Admission::where('department', $deptName)->distinct()->pluck('patient_id');
            $deptTotal = max(1, $deptIds->count());
            $deptCandidates = $deptIds->intersect($cohortIds)->count();
            $deptRates[] = ['name' => $deptName, 'rate' => round($deptCandidates / $deptTotal * 100, 1), 'count' => $deptCandidates];
        }
        usort($deptRates, fn ($a, $b) => $b['rate'] <=> $a['rate']);
        $topDeptRates = array_slice($deptRates, 0, 5);

        // Enrich monitoring rows with predictive score + action.
        $scoreByPatient = collect($scored)->keyBy('patient_id');
        $patients = $patients->map(function ($row) use ($scoreByPatient, $cohortAvg) {
            $pid = $row['admission']->patient_id ?? null;
            $s = $pid ? $scoreByPatient->get($pid) : null;
            if (! $s && $pid && $row['admission']->patient) {
                $s = ReadmissionRiskService::scorePatient($row['admission']->patient, $cohortAvg);
            }
            $row['risk_score'] = $s['score'] ?? ($row['stays'] >= 3 ? 78 : 55);
            $row['risk_band'] = $s['band'] ?? ($row['stays'] >= 3 ? 'High' : 'Medium');
            $row['predicted_date'] = $s['predicted_date'] ?? ($row['last_discharge'] ? Carbon::parse($row['last_discharge'])->addDays((int) round($cohortAvg))->toDateString() : null);
            $row['recommended_action'] = $s['action'] ?? ($row['stays'] >= 3 ? 'Schedule follow-up within 7 days + med reconciliation' : 'Monitor + post-discharge call within 14 days');
            $row['top_factors'] = $s ? collect($s['factors'])->sortDesc()->take(2)->keys()->all() : [];

            return $row;
        })->sortByDesc('risk_score')->take(8);

        return view('pages.analytics.readmission', compact(
            'stats', 'patients', 'period', 'chartLabels', 'chartReadmissions', 'chartPredicted', 'chartTotals', 'deltas',
            'avgInterval', 'medianInterval', 'heatmap', 'cohortAges', 'cohortGender', 'cohortTotal', 'rangeLabel',
            'featureImportance', 'modelMetrics', 'modelVersion', 'topHighRiskDiagnoses', 'topDeptRates'
        ));
    }

    public function dataQuality(Request $request, DataQualityService $dataQuality)
    {
        $report = $dataQuality->audit();

        return view('pages.analytics.data-quality', compact('report'));
    }

    public function reports(Request $request)
    {
        // Standard list behavior: 10 rows per page with a "Showing X to Y of
        // Z" footer, like every other module list. The two tables paginate
        // independently (reports_page / schedules_page) so turning one page
        // never resets the other.
        $search = trim((string) $request->input('search', ''));

        $reports = Report::when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
            $w->where('report_name', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%");
        }))
            ->orderByDesc('generated_at')
            ->paginate(10, ['*'], 'reports_page')
            ->withQueryString();
        $scheduledReports = ScheduledReport::orderByDesc('next_run')
            ->paginate(10, ['*'], 'schedules_page')
            ->withQueryString();

        // Sidebar counts and recent activity describe the whole ledger, not
        // the current page: a paginator only holds its own 10 rows.
        $categoryCounts = Report::selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category');
        $reportsTotal = Report::count();
        $recentReports = Report::orderByDesc('generated_at')->take(5)->get();

        return view('pages.analytics.reports', compact(
            'reports', 'scheduledReports', 'categoryCounts', 'reportsTotal', 'recentReports', 'search'
        ));
    }

    public function generateReport(GenerateReportRequest $request)
    {
        abort_unless(auth()->user()->canEditModule('analytics'), 403, 'You do not have permission to manage reports.');

        // Own-password step-up: generating a report extracts hospital data
        // into a portable file, so the operator re-proves who they are with
        // their own login password (never a shared secret). Failures are
        // audited as Security warnings.
        //
        // Only *failed* passwords count toward lockout: a correct password
        // always works no matter how many reports were just produced, while
        // guessing is blunted at 5 failures per 5 minutes per account. The
        // route throttle stays as a flood backstop on top.
        //
        // JSON callers get an explicit 422 here rather than the framework's
        // redirect: bootstrap/app.php limits JSON exception rendering to
        // api/*, so a rethrown ValidationException on this web route would
        // 302 to "/" and the modal could never show why. This mirrors
        // BillingController::stepUpDenied().
        $lockout = $this->reportPasswordLockout($request);

        if ($lockout) {
            return $lockout;
        }

        try {
            $request->validate(['password' => ['required', 'current_password']]);
        } catch (ValidationException $e) {
            $this->hitReportPasswordLockout($request);
            AuditLogger::log(
                'Failed report generation password verification',
                'Analytics',
                ['report_name' => $request->input('report_name'), 'category' => $request->input('category')],
                'Warning', 'Failed', $request->user()
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'That password is not correct.',
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        }

        RateLimiter::clear($this->reportPasswordKey($request));

        $validated = $request->validated();

        // The label is derived from the dates now, never typed in. A title that
        // can disagree with the filter is exactly what made a "May 01 - May 31"
        // report able to contain today's rows without anyone noticing.
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;
        $window = ReportDateWindow::parse($dateFrom, $dateTo);

        $report = Report::create([
            'report_name' => $validated['report_name'],
            'category' => $validated['category'],
            'generated_by' => Auth::user()->name ?? 'Administrator',
            'generated_at' => Carbon::now(),
            'date_from' => $window->hasStart() ? $window->start->toDateString() : null,
            'date_to' => $window->hasEnd() ? $window->end->toDateString() : null,
            'date_range' => $window->label(),
            // The format stored is the format produced. Storing the requested
            // label instead is how a row came to say "Excel" while the artifact
            // was a PDF.
            'format' => $this->reportRenderer->normaliseFormat($validated['format'] ?? 'PDF'),
            // Measured after rendering, not guessed up front.
            'status' => Report::STATUS_GENERATED,
        ]);

        try {
            $artifact = $this->reportRenderer->render($report);
        } catch (\Throwable $e) {
            // A report that could not be produced is recorded as failed and
            // reported as failed. The old path wrote 'Generated' with size '—'
            // and toasted success while producing nothing at all.
            $report->update([
                'status' => Report::STATUS_FAILED,
                'size' => null,
                'size_bytes' => null,
            ]);

            report($e);

            $message = 'The report could not be generated: '.$e->getMessage();

            return $request->wantsJson()
                ? response()->json(['success' => false, 'report' => $report, 'message' => $message], 422)
                : back()->with('error', $message);
        }

        $report->update([
            'file_path' => $artifact['path'],
            'file_name' => $artifact['file_name'],
            'size_bytes' => $artifact['bytes'],
            'size' => $this->humanBytes($artifact['bytes']),
            'row_count' => $artifact['row_count'],
            'status' => Report::STATUS_GENERATED,
        ]);

        AuditLogger::log(
            "Generated report {$report->report_name} ({$report->category}, {$artifact['row_count']} records)",
            'Analytics',
            [
                'report_id' => $report->id,
                'report_name' => $report->report_name,
                'category' => $report->category,
                'format' => $report->format,
                'row_count' => $artifact['row_count'],
            ],
            'Info', 'Success', $request->user()
        );

        $message = sprintf(
            'Report generated: %s (%s, %d record%s).',
            $artifact['file_name'],
            $report->humanSize(),
            $artifact['row_count'],
            $artifact['row_count'] === 1 ? '' : 's'
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'report' => $report->fresh(),
                'message' => $message,
            ]);
        }

        return redirect()->route('analytics.reports')->with('success', $message);
    }

    /**
     * Serve the generated artifact.
     *
     * The bytes come from the file the row records, not from a string rebuilt on
     * request. If the file has gone missing the report is regenerated, because
     * the alternative is handing back something that does not match what the row
     * describes.
     *
     * Downloading is a POST carrying the operator's own login password: a
     * report file is portable hospital data, so taking it out requires the
     * same re-authentication as producing it. Read-only analytics roles may
     * download (they cannot generate), but nobody downloads without proving
     * who they are.
     */
    public function downloadReport(Request $request, Report $report)
    {
        abort_unless(auth()->user()->canAccessModule('analytics'), 403, 'You do not have access to analytics reports.');

        // Same failure-counted lockout as generation (see generateReport).
        $lockout = $this->reportPasswordLockout($request);

        if ($lockout) {
            return $lockout;
        }

        try {
            $request->validate(['password' => ['required', 'current_password']]);
        } catch (ValidationException $e) {
            $this->hitReportPasswordLockout($request);
            AuditLogger::log(
                "Failed report download password verification for {$report->report_name}",
                'Analytics',
                ['report_id' => $report->id, 'report_name' => $report->report_name],
                'Warning', 'Failed', $request->user()
            );

            // Explicit JSON like generateReport(): the framework would 302
            // this web-route failure to "/" (see bootstrap/app.php).
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'That password is not correct.',
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        }

        RateLimiter::clear($this->reportPasswordKey($request));

        $format = $this->reportRenderer->normaliseFormat($report->format);

        if (! $report->hasArtifact()) {
            try {
                $artifact = $this->reportRenderer->render($report);
                $report->update([
                    'file_path' => $artifact['path'],
                    'file_name' => $artifact['file_name'],
                    'size_bytes' => $artifact['bytes'],
                    'size' => $this->humanBytes($artifact['bytes']),
                    'row_count' => $artifact['row_count'],
                ]);
            } catch (\Throwable $e) {
                report($e);

                return back()->with('error', 'This report could not be produced: '.$e->getMessage());
            }
        }

        $path = (string) $report->fresh()->file_path;

        $this->logAnalyticsActivity($report, 'Downloaded report '.$report->report_name);

        return Storage::disk('local')->download(
            $path,
            $report->file_name ?: $this->reportRenderer->fileName($report, $format),
            [
                'Content-Type' => $this->reportRenderer->mimeType($format),
            ]
        );
    }

    /** Measured display size. Never invented. */
    private function humanBytes(int $bytes): string
    {
        return $bytes >= 1048576
            ? round($bytes / 1048576, 1).' MB'
            : round(max(1, $bytes) / 1024, 1).' KB';
    }

    /**
     * Failure-counted lockout for the report password gate.
     *
     * Guessing is blunted at 5 failures per 5 minutes per account+IP; a
     * correct password always clears the counter, so legitimate bursts of
     * report work can never lock anyone out. Mirrors the StepUp
     * max-attempts/decay shape used for billing authorizations.
     */
    private function reportPasswordKey(Request $request): string
    {
        return 'report-password:'.$request->user()->getAuthIdentifier().'|'.$request->ip();
    }

    private function hitReportPasswordLockout(Request $request): void
    {
        RateLimiter::hit($this->reportPasswordKey($request), 300);
    }

    /**
     * @return JsonResponse|Response|null
     */
    private function reportPasswordLockout(Request $request)
    {
        if (! RateLimiter::tooManyAttempts($this->reportPasswordKey($request), 5)) {
            return null;
        }

        AuditLogger::log(
            'Report password lockout after repeated failures',
            'Analytics',
            ['ip' => $request->ip()],
            'Warning', 'Failed', $request->user()
        );

        $message = 'Too many incorrect password attempts. Wait 5 minutes and try again.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 429);
        }

        abort(429, $message);
    }

    private function logAnalyticsActivity(Report $report, string $action): void
    {
        try {
            activity()
                ->causedBy(auth()->user())
                ->performedOn($report)
                ->log($action);
        } catch (\Throwable) {
            // An audit write must never be the reason a download fails.
        }
    }

    public function storeSchedule(ReportScheduleRequest $request)
    {
        abort_unless(auth()->user()->canEditModule('analytics'), 403, 'You do not have permission to manage reports.');

        $validated = $request->validated();

        $schedule = ScheduledReport::create([
            'report_name' => $validated['report_name'],
            // What to produce. Without these the run command has nothing to
            // build, which is why next_run used to be the only thing this form
            // wrote.
            'category' => $validated['category'] ?? 'Analytics',
            'format' => $this->reportRenderer->normaliseFormat($validated['format'] ?? 'PDF'),
            'frequency' => ucfirst(strtolower($validated['frequency'])),
            'next_run' => $this->computeNextRun($validated['frequency']),
            'status' => ScheduledReport::STATUS_ACTIVE,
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

    public function updateSchedule(ReportScheduleRequest $request, ScheduledReport $schedule)
    {
        abort_unless(auth()->user()->canEditModule('analytics'), 403, 'You do not have permission to manage reports.');

        $validated = $request->validated();

        $schedule->update([
            'report_name' => $validated['report_name'],
            'category' => $validated['category'] ?? $schedule->category ?? 'Analytics',
            'format' => $this->reportRenderer->normaliseFormat($validated['format'] ?? $schedule->format ?? 'PDF'),
            'frequency' => ucfirst(strtolower($validated['frequency'])),
            'next_run' => $this->computeNextRun($validated['frequency']),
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

    /** Archive (soft-delete) a scheduled report — reversible. */
    public function archiveSchedule(Request $request, ScheduledReport $schedule)
    {
        abort_unless(auth()->user()->canEditModule('analytics'), 403, 'You do not have permission to manage reports.');

        if ($schedule->trashed()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Schedule already archived.']);
            }

            return redirect()->route('analytics.reports')->with('success', 'Schedule already archived.');
        }

        // Only a paused schedule may archive. Archiving an Active schedule
        // would silently stop report generation with no trace of who
        // turned it off.
        $eligibility = app(ArchiveEligibility::class)->forSchedule($schedule);

        if (! $eligibility['eligible']) {
            $message = implode(' ', $eligibility['blocks']);

            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return redirect()->back()->withErrors(['archive' => $message]);
        }

        // Reason stays optional here: the reports page archives through a
        // JSON fetch with a confirm dialog, not a form. Restores (which run
        // from a form in the Archive Center) do require one.
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $schedule->delete();

        ArchiveEvents::record(
            $schedule,
            'schedule',
            'Analytics',
            ArchiveEvent::ACTION_ARCHIVE,
            $validated['reason'] ?? null,
            $request->user(),
            $schedule->report_name
        );

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Schedule archived.']);
        }

        return redirect()->route('analytics.reports')->with('success', 'Schedule archived. Restore from Archive Center.');
    }

    /** Restore an archived schedule. */
    public function restoreSchedule(Request $request, ScheduledReport $schedule)
    {
        abort_unless(auth()->user()->canEditModule('analytics'), 403, 'You do not have permission to manage reports.');

        abort_unless($schedule->trashed(), 422, 'Schedule is not archived.');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $schedule->restore();

        ArchiveEvents::record(
            $schedule,
            'schedule',
            'Analytics',
            ArchiveEvent::ACTION_RESTORE,
            $validated['reason'],
            $request->user(),
            $schedule->report_name
        );

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Schedule restored.']);
        }

        return back()->with('status', "Schedule \"{$schedule->report_name}\" restored.");
    }

    /**
     * Permanently delete an archived schedule — System Administrator only,
     * step-up auth (own password + mandatory reason), throttled at the
     * route, and the record must already be archived.
     */
    public function forceDeleteSchedule(Request $request, ScheduledReport $schedule)
    {
        abort_unless($request->user()->role === 'System Administrator', 403, 'Only a System Administrator can permanently delete schedules.');
        abort_unless($schedule->trashed(), 422, 'Schedule must be archived before it can be permanently deleted.');

        $validated = $request->validate([
            'password' => ['required', 'current_password'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $name = $schedule->report_name;
        $scheduleId = $schedule->id;

        $schedule->forceDelete();

        ArchiveEvents::record(
            $schedule,
            'schedule',
            'Analytics',
            ArchiveEvent::ACTION_FORCE_DELETE,
            $validated['reason'],
            $request->user(),
            $name
        );

        AuditLogger::log(
            "Permanently deleted scheduled report {$name}",
            'Analytics',
            ['reason' => $validated['reason'], 'schedule_id' => $scheduleId],
            'Warning', 'Success', $request->user()
        );

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Schedule permanently deleted.']);
        }

        return back()->with('status', "Schedule \"{$name}\" permanently deleted.");
    }

    /** Archive Center owns the listing now; this route stays as a deep link. */
    public function archivedSchedules(Request $request)
    {
        return redirect()->route('archive.center', ['module' => 'hads', 'search' => $request->input('search')]);
    }

    public function toggleScheduleStatus(Request $request, ScheduledReport $schedule)
    {
        abort_unless(auth()->user()->canEditModule('analytics'), 403, 'You do not have permission to manage reports.');

        $schedule->status = $schedule->status === 'Active' ? 'Paused' : 'Active';
        $schedule->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'schedule' => $schedule,
                'message' => 'Schedule '.strtolower($schedule->status).'.',
            ]);
        }

        return redirect()->route('analytics.reports')->with('success', 'Schedule status updated.');
    }

    /**
     * When this schedule should next fire.
     *
     * Delegates to ScheduledReport::nextOccurrence so there is one definition of how
     * a frequency advances. This used to be a second, different implementation
     * living in the controller, which is how the form and the runner could disagree
     * about when something is due.
     *
     * The old version set a clock time (08:00, 09:00, 10:00) that nothing ever read:
     * isDue() compares whole days, because a Daily schedule due at 08:00 should be
     * considered due for that whole day rather than only in the minute after it.
     */
    protected function computeNextRun(string $frequency): Carbon
    {
        $schedule = new ScheduledReport(['frequency' => ucfirst(strtolower($frequency))]);

        return $schedule->nextOccurrence();
    }

    protected function pctDelta(float $current, float $previous): float
    {
        if ($previous == 0) {
            return 0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
