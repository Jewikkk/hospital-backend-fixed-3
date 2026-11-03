<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Predictive Patient Readmission Risk — transparent rule-based model.
 *
 * Capstone main feature (HADS > Readmission Intelligence).
 * This is NOT a black-box ML model: every point is explainable from live
 * tables so the defense panel can trace score -> factors -> source rows.
 *
 * Score 0-100, bands: >=70 HIGH, 30-69 MEDIUM, <30 LOW.
 *
 * Points budget (max 100):
 *  - Prior admissions (last 12mo):  1=8, 2=18, 3=25, 4+=30
 *  - Age: 50-64=6, 65-79=12, 80+=15
 *  - Long stay (max LOS >5d): 12 | (3-5d: 6)
 *  - Emergency admission in history: 10
 *  - Chronic conditions count: 1=5, 2=10, 3+=15
 *  - 30-day readmit (any gap <=30d): 12
 *  - Polypharmacy (active meds >=5: 6, 3-4: 3)
 *
 * Predicted readmission date = last discharge + avg patient gap
 * (fallback: cohort avg interval, fallback 30d).
 */
class ReadmissionRiskService
{
    public const MODEL_VERSION = 'RI-Model v2.4.0-rule-based';

    /**
     * Documented, deterministic "training" step for the rule-based model.
     *
     * This is not machine learning: it never fits or replaces the clinical
     * weights. It recomputes the live cohort metrics and records the current
     * thresholds so an analyst can see how the rule-based score behaves on the
     * present data before changing any threshold in a reviewed release.
     */
    public static function trainingSnapshot(): array
    {
        $patients = Patient::all();
        $candidateIds = self::candidateIds();

        $scored = $patients->map(fn (Patient $patient) => self::scorePatient($patient))->values()->all();
        $actual = self::actual30dMap(min(500, max(1, $patients->count())));
        $scores = collect($scored)->map(fn (array $row) => $row['score']);
        $high = $scores->filter(fn (int $score) => $score >= self::HIGH_THRESHOLD)->count();
        $medium = $scores->filter(fn (int $score) => $score >= self::MEDIUM_THRESHOLD && $score < self::HIGH_THRESHOLD)->count();
        $low = $scores->filter(fn (int $score) => $score < self::MEDIUM_THRESHOLD)->count();

        return [
            'model_version' => self::MODEL_VERSION,
            'training_type' => 'rule-based recomputation (no fitted weights)',
            'sample_size' => $patients->count(),
            'candidate_count' => $candidateIds->count(),
            'high_risk' => $high,
            'medium_risk' => $medium,
            'low_risk' => $low,
            'thresholds' => [
                'high' => self::HIGH_THRESHOLD,
                'medium' => self::MEDIUM_THRESHOLD,
            ],
            'weights' => self::WEIGHTS,
            'metrics' => self::evaluate($scored, $actual),
            'note' => 'Weights and thresholds remain clinical heuristics. A future ML model requires at least ~500 labeled 30-day outcomes and a reviewed release.',
        ];
    }

    public static function trainingReport(): array
    {
        return self::trainingSnapshot();
    }

    public static function train(): array
    {
        return self::trainingSnapshot();
    }

    public static function recompute(): array
    {
        return self::trainingSnapshot();
    }

    /**
     * Candidate patient IDs used by the readmission cohort (2+ admissions).
     *
     * @return \Illuminate\Support\Collection<int,int>
     */
    protected static function candidateIds(): \Illuminate\Support\Collection
    {
        return Admission::where('admission_date', '>=', now()->subMonths(6))
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) >= 2')
            ->pluck('patient_id');
    }

    public const HIGH_THRESHOLD = 70;

    public const MEDIUM_THRESHOLD = 30;

    /** Factor weights for live "feature importance" aggregation. */
    public const WEIGHTS = [
        'prior_admissions' => 30,
        'chronic_conditions' => 15,
        'age' => 15,
        'long_stay' => 12,
        'recent_readmit_30d' => 12,
        'emergency' => 10,
        'polypharmacy' => 6,
    ];

    /**
     * Score one patient. Returns score, band, per-factor points, action.
     *
     * @return array{patient_id:int, score:int, band:string, factors:array<string,int>, inputs:array, predicted_date:?string, action:string}
     */
    public static function scorePatient(Patient $patient, ?float $cohortAvgInterval = null): array
    {
        $patientId = $patient->id;
        $now = now();

        $admissions = Admission::where('patient_id', $patientId)
            ->orderBy('admission_date')
            ->get(['admission_date', 'discharge_date', 'admission_type']);

        $admissions12mo = $admissions->filter(fn ($a) => $a->admission_date && Carbon::parse($a->admission_date)->gte($now->copy()->subMonths(12)));
        $priorCount = $admissions12mo->count();

        $priorPts = match (true) {
            $priorCount >= 4 => 30,
            $priorCount === 3 => 25,
            $priorCount === 2 => 18,
            $priorCount === 1 => 8,
            default => 0,
        };

        $age = $patient->birth_date ? Carbon::parse($patient->birth_date)->age : 0;
        $agePts = match (true) {
            $age >= 80 => 15,
            $age >= 65 => 12,
            $age >= 50 => 6,
            default => 0,
        };

        $maxLos = 0;
        foreach ($admissions as $a) {
            if ($a->admission_date && $a->discharge_date) {
                $los = Carbon::parse($a->admission_date)->diffInDays(Carbon::parse($a->discharge_date));
                $maxLos = max($maxLos, $los);
            }
        }
        $losPts = $maxLos > 5 ? 12 : ($maxLos >= 3 ? 6 : 0);

        $emergencyPts = $admissions->contains(fn ($a) => strcasecmp((string) $a->admission_type, 'Emergency') === 0) ? 10 : 0;

        try {
            $chronicCount = $patient->conditions()->count();
        } catch (\Throwable $e) {
            $chronicCount = 0;
        }
        $chronicPts = match (true) {
            $chronicCount >= 3 => 15,
            $chronicCount === 2 => 10,
            $chronicCount === 1 => 5,
            default => 0,
        };

        // 30-day readmit: any consecutive gap <= 30 days.
        $has30d = false;
        $gaps = [];
        $dates = $admissions->map(fn ($a) => $a->admission_date ? Carbon::parse($a->admission_date) : null)->filter()->sort()->values();
        for ($i = 1; $i < $dates->count(); $i++) {
            $gap = $dates[$i - 1]->diffInDays($dates[$i]);
            $gaps[] = $gap;
            if ($gap <= 30) {
                $has30d = true;
            }
        }
        $recentPts = $has30d ? 12 : 0;

        try {
            $activeMeds = $patient->medications()->where('status', 'Active')->count();
        } catch (\Throwable $e) {
            $activeMeds = 0;
        }
        $medPts = $activeMeds >= 5 ? 6 : ($activeMeds >= 3 ? 3 : 0);

        $factors = [
            'prior_admissions' => $priorPts,
            'chronic_conditions' => $chronicPts,
            'age' => $agePts,
            'long_stay' => $losPts,
            'recent_readmit_30d' => $recentPts,
            'emergency' => $emergencyPts,
            'polypharmacy' => $medPts,
        ];

        $score = min(100, array_sum($factors));
        $band = $score >= self::HIGH_THRESHOLD ? 'High' : ($score >= self::MEDIUM_THRESHOLD ? 'Medium' : 'Low');

        // Predicted date: last discharge + patient avg gap (else cohort avg, else 30d).
        $lastDischarge = $admissions->map(fn ($a) => $a->discharge_date ? Carbon::parse($a->discharge_date) : null)->filter()->max();
        $patientAvgGap = count($gaps) > 0 ? round(array_sum($gaps) / count($gaps)) : null;
        $window = $patientAvgGap ?? ($cohortAvgInterval ? (int) round($cohortAvgInterval) : 30);
        $window = max(7, min(90, (int) $window));
        $predictedDate = $lastDischarge ? $lastDischarge->copy()->addDays($window)->toDateString() : null;

        $action = match ($band) {
            'High' => 'Schedule follow-up within 7 days + med reconciliation',
            'Medium' => 'Monitor + post-discharge call within 14 days',
            default => 'Routine follow-up',
        };

        return [
            'patient_id' => $patientId,
            'score' => $score,
            'band' => $band,
            'factors' => $factors,
            'inputs' => [
                'prior_admissions_12mo' => $priorCount,
                'age' => $age,
                'max_los_days' => $maxLos,
                'chronic_count' => $chronicCount,
                'has_30d_readmit' => $has30d,
                'active_meds' => $activeMeds,
                'avg_gap_days' => $patientAvgGap,
            ],
            'predicted_date' => $predictedDate,
            'action' => $action,
        ];
    }

    /**
     * Score a set of patients (e.g. current inpatients / candidates).
     *
     * @param  Collection<int,Patient>|array  $patients
     * @return Collection keyed by patient_id, sorted desc by score
     */
    public static function scoreMany($patients, ?float $cohortAvgInterval = null): Collection
    {
        $list = $patients instanceof Collection ? $patients : collect($patients);

        return $list->map(fn (Patient $p) => static::scorePatient($p, $cohortAvgInterval))
            ->sortByDesc('score')
            ->keyBy('patient_id');
    }

    /**
     * Live feature importance: share of total awarded points per factor
     * across scored patients. Honest (sums to 100%), replaces hardcoded bars.
     *
     * @param  array<int,array>  $scored  output of scoreMany()->values()->all()
     * @return array<int,array{name:string,pct:float,points:int}>
     */
    public static function featureImportance(array $scored): array
    {
        $labels = [
            'prior_admissions' => 'Previous Admissions',
            'long_stay' => 'Length of Stay',
            'age' => 'Age',
            'chronic_conditions' => 'Chronic Diseases',
            'recent_readmit_30d' => '30-Day Readmit History',
            'emergency' => 'Emergency Admission',
            'polypharmacy' => 'Polypharmacy (3+ meds)',
        ];
        $totals = array_fill_keys(array_keys($labels), 0);
        foreach ($scored as $s) {
            foreach ($totals as $k => $v) {
                $totals[$k] += (int) ($s['factors'][$k] ?? 0);
            }
        }
        $grand = max(1, array_sum($totals));
        $out = [];
        foreach ($labels as $k => $label) {
            $out[] = ['key' => $k, 'name' => $label, 'points' => $totals[$k], 'pct' => round(($totals[$k] / $grand) * 100, 1)];
        }
        usort($out, fn ($a, $b) => $b['pct'] <=> $a['pct']);

        return $out;
    }

    /**
     * Honest rule-based evaluation on 30-day ground truth.
     * Actual positive = patient has any admission gap <=30d.
     * Predicted positive = score >= 70.
     *
     * @param  array<int,array>  $scored
     * @param  array<int,bool>  $actualPositives keyed by patient_id
     */
    public static function evaluate(array $scored, array $actualPositives): array
    {
        $tp = $fp = $tn = $fn = 0;
        foreach ($scored as $s) {
            $pred = $s['score'] >= self::HIGH_THRESHOLD;
            $actual = (bool) ($actualPositives[$s['patient_id']] ?? false);
            if ($pred && $actual) {
                $tp++;
            } elseif ($pred && ! $actual) {
                $fp++;
            } elseif (! $pred && ! $actual) {
                $tn++;
            } else {
                $fn++;
            }
        }
        $precision = ($tp + $fp) > 0 ? round($tp / ($tp + $fp) * 100, 1) : 0;
        $recall = ($tp + $fn) > 0 ? round($tp / ($tp + $fn) * 100, 1) : 0;
        $specificity = ($tn + $fp) > 0 ? round($tn / ($tn + $fp) * 100, 1) : 0;
        $accuracy = ($tp + $tn + $fp + $fn) > 0 ? round(($tp + $tn) / ($tp + $tn + $fp + $fn) * 100, 1) : 0;
        $f1 = ($precision + $recall) > 0 ? round(2 * $precision * $recall / ($precision + $recall), 1) : 0;

        return compact('tp', 'fp', 'tn', 'fn', 'precision', 'recall', 'specificity', 'accuracy', 'f1');
    }

    /**
     * Ground truth map: patient_id => has any <=30d admission gap.
     */
    public static function actual30dMap(?int $limitPatients = 500): array
    {
        $ids = Admission::select('patient_id')->distinct()->limit($limitPatients)->pluck('patient_id');
        $map = [];
        foreach ($ids as $pid) {
            $dates = Admission::where('patient_id', $pid)->orderBy('admission_date')->pluck('admission_date')
                ->map(fn ($d) => $d ? Carbon::parse($d) : null)->filter()->sort()->values();
            $pos = false;
            for ($i = 1; $i < $dates->count(); $i++) {
                if ($dates[$i - 1]->diffInDays($dates[$i]) <= 30) {
                    $pos = true;
                    break;
                }
            }
            $map[$pid] = $pos;
        }

        return $map;
    }

    /** Cohort average readmit interval (days) across multi-stay patients. */
    public static function cohortAvgInterval(): float
    {
        $ids = Admission::select('patient_id')->groupBy('patient_id')->havingRaw('COUNT(*) >= 2')->pluck('patient_id');
        $gaps = [];
        foreach ($ids as $pid) {
            $dates = Admission::where('patient_id', $pid)->orderBy('admission_date')->pluck('admission_date')
                ->map(fn ($d) => $d ? Carbon::parse($d) : null)->filter()->sort()->values();
            for ($i = 1; $i < $dates->count(); $i++) {
                $gaps[] = $dates[$i - 1]->diffInDays($dates[$i]);
            }
        }

        return count($gaps) > 0 ? round(array_sum($gaps) / count($gaps), 1) : 30.0;
    }
}
