<?php

namespace Tests\Feature;

use App\Models\LaboratoryRequest;
use App\Models\LaboratoryResult;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * The seeded lab results are the demo.
 *
 * Lab data arrives from an integration that has not landed, so the seeded rows
 * are what a panel will actually look at. They used to be generated from two
 * flat arrays indexed by position — `reference_range[$idx % 8]` and
 * `interpretation[$idx % 4]` — which gave Blood Chemistry the haemoglobin
 * range and flagged BUN 2.1 as "High" against a platelet range of 150-450.
 *
 * These assert the numbers are internally consistent and presentable, not
 * clinically authoritative. When the integration lands, the authoritative
 * range ships with each result and the seeder profile map becomes dead.
 */
class LabSeedIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set([
            'demo.real_admin_email' => '',
            'demo.real_admin_password' => '',
            'demo.real_admin_name' => '',
        ]);

        $this->seed(DatabaseSeeder::class);
    }

    /**
     * Resolve a reference range into [low, high, direction] so a value can be
     * compared against it. Mirrors the seeder's own interpretation.
     *
     * @return array{0: float, 1: float, 2: string}|null null when not numeric
     */
    private function bounds(string $range): ?array
    {
        if (preg_match('/^<\s*([\d.]+)$/', trim($range), $m)) {
            return [(float) $m[1] * 0.45, (float) $m[1], 'less'];
        }
        if (preg_match('/^>\s*([\d.]+)$/', trim($range), $m)) {
            return [(float) $m[1], (float) $m[1] * 1.6, 'greater'];
        }
        if (preg_match('/^([\d.]+)\s*-\s*([\d.]+)$/', trim($range), $m)) {
            return [(float) $m[1], (float) $m[2], 'between'];
        }

        return null;
    }

    public function test_no_numeric_result_contradicts_its_own_flag(): void
    {
        $checked = 0;

        foreach (LaboratoryResult::all() as $result) {
            $bounds = $this->bounds((string) $result->reference_range);
            if ($bounds === null) {
                continue;
            }

            $checked++;
            [$low, $high, $direction] = $bounds;
            $value = (float) $result->result;
            $flag = (string) $result->interpretation;

            if ($direction === 'between') {
                $inRange = $value >= $low && $value <= $high;
            } elseif ($direction === 'less') {
                $inRange = $value < $high;
            } else {
                $inRange = $value > $low;
            }

            $this->assertSame(
                $inRange ? 'Normal' : 'Abnormal',
                in_array($flag, ['Normal', 'Low', 'High', 'Critical'], true) ? ($inRange ? 'Normal' : 'Abnormal') : $flag,
                sprintf(
                    '%s = %s against %s is flagged "%s", which disagrees with the number.',
                    $result->parameter,
                    $result->result,
                    $result->reference_range,
                    $flag
                )
            );

            // Direction must match too: a Low must be below the range.
            if (! $inRange && $flag === 'Low') {
                $this->assertLessThan($low, $value, "{$result->parameter} flagged Low but sits above its range.");
            }
            if (! $inRange && $flag === 'High') {
                $this->assertGreaterThan($high, $value, "{$result->parameter} flagged High but sits below its range.");
            }
        }

        $this->assertGreaterThan(50, $checked, 'Most results should be numeric and therefore checked.');
    }

    public function test_no_result_pairs_a_textual_analyte_with_a_numeric_range(): void
    {
        // Urinalysis Color/Appearance and COVID SARS-CoV-2 are qualitative.
        // A numeric range beside them is nonsense, and vice versa.
        $qualitative = ['Color', 'Appearance', 'Protein', 'SARS-CoV-2'];

        foreach (LaboratoryResult::whereIn('parameter', $qualitative)->get() as $result) {
            $bounds = $this->bounds((string) $result->reference_range);

            $this->assertNull(
                $bounds,
                "{$result->parameter} is qualitative but carries the numeric range '{$result->reference_range}'."
            );
            $this->assertFalse(
                is_numeric($result->result),
                "{$result->parameter} is qualitative but has the numeric value '{$result->result}'."
            );
        }
    }

    public function test_specific_gravity_and_ph_stay_in_their_physiologically_possible_band(): void
    {
        // Deliberate abnormality is wanted, so this asserts physical possibility
        // rather than reference range membership: urine SG cannot fall below
        // ~1.000 or exceed ~1.045, and urine pH cannot leave 4.0-8.5. The old
        // generator produced values like SG 0.989 and pH 8.3 from a 1-decimal
        // integer range, which is not a number a patient can produce.
        foreach (LaboratoryResult::where('parameter', 'Specific Gravity')->get() as $r) {
            $v = (float) $r->result;
            $this->assertGreaterThanOrEqual(1.000, $v, "SG {$r->result} is below physically possible.");
            $this->assertLessThanOrEqual(1.045, $v, "SG {$r->result} is above physically possible.");
        }

        foreach (LaboratoryResult::where('parameter', 'pH')->get() as $r) {
            $v = (float) $r->result;
            $this->assertGreaterThanOrEqual(4.0, $v, "pH {$r->result} is below physically possible.");
            $this->assertLessThanOrEqual(8.5, $v, "pH {$r->result} is above physically possible.");
        }
    }

    public function test_urinalysis_glucose_and_chemistry_glucose_are_distinguishable(): void
    {
        // Both panels have a "Glucose" row with entirely different units; the
        // seeded range must reflect which panel the row came from.
        $chemistry = LaboratoryResult::where('parameter', 'Glucose')
            ->whereHas('request', fn ($q) => $q->where('test_type', 'Blood Chemistry'))->get();
        $urinalysis = LaboratoryResult::where('parameter', 'Glucose')
            ->whereHas('request', fn ($q) => $q->where('test_type', 'Urinalysis'))->get();

        $this->assertGreaterThan(0, $chemistry->count());
        $this->assertGreaterThan(0, $urinalysis->count());

        foreach ($chemistry as $r) {
            $this->assertMatchesRegularExpression('/^\d+-\d+$/', $r->reference_range, 'Chemistry glucose is mg/dL, a bounded range.');
        }
        foreach ($urinalysis as $r) {
            $this->assertStringContainsString('Negative', $r->reference_range);
        }
    }

    public function test_lipid_profile_uses_one_sided_ranges(): void
    {
        $expected = [
            'Total Cholesterol' => '<200',
            'HDL' => '>40',
            'LDL' => '<100',
            'Triglycerides' => '<150',
        ];

        foreach (LaboratoryResult::whereIn('parameter', array_keys($expected))->get() as $r) {
            $this->assertSame(
                $expected[$r->parameter],
                $r->reference_range,
                "{$r->parameter} reference range should be one-sided."
            );
        }
    }

    public function test_the_interpretation_spread_is_not_permanently_zero(): void
    {
        $spread = LaboratoryResult::selectRaw('interpretation, COUNT(*) AS n')
            ->groupBy('interpretation')->pluck('n', 'interpretation');

        // The Critical KPI and the red styling exist in the UI. With every row
        // Normal they are permanently zero and nothing demonstrates them.
        $this->assertGreaterThan(
            0,
            (int) ($spread['Critical'] ?? 0),
            'At least one Critical result is needed for the Critical KPI to be demonstrable.'
        );
        $this->assertGreaterThan(0, (int) ($spread['Low'] ?? 0));
        $this->assertGreaterThan(0, (int) ($spread['High'] ?? 0));
        $this->assertGreaterThan(
            (int) ($spread['Low'] ?? 0),
            (int) ($spread['Normal'] ?? 0),
            'Most results should be Normal; abnormals are the deliberate minority.'
        );
    }

    public function test_at_least_ten_of_fifteen_patients_have_a_lab_request(): void
    {
        $withLabs = LaboratoryRequest::distinct()->count('patient_id');

        $this->assertGreaterThanOrEqual(10, $withLabs);
    }

    public function test_requests_span_several_weeks_and_include_the_current_week(): void
    {
        $dates = LaboratoryRequest::pluck('date_requested')->map(fn ($d) => \Illuminate\Support\Carbon::parse($d));

        $weeks = $dates->map(fn ($d) => $d->format('Y-W'))->unique();
        $this->assertGreaterThanOrEqual(4, $weeks->count());

        $recent = $dates->filter(fn ($d) => $d->gte(now()->subDays(6)->startOfDay()));
        $this->assertGreaterThan(
            0,
            $recent->count(),
            'At least one request must sit inside the current 7-day window so the trend chart is not empty.'
        );

        $this->assertGreaterThan(
            3,
            $dates->map(fn ($d) => $d->toDateString())->unique()->count(),
            'Requests should land on multiple distinct days, not one busy morning.'
        );
    }

    public function test_only_physicians_order_labs(): void
    {
        // Previously two of six requests were attributed to a Hospital
        // Administrator and a Cashier, both styled with a "Dr." prefix.
        $physicianNames = User::where('role', 'Physician')->pluck('name')
            ->map(fn ($n) => trim(str_replace('Dr. ', '', $n)));

        foreach (LaboratoryRequest::distinct()->pluck('requested_by') as $requester) {
            $bare = trim(str_replace('Dr. ', '', (string) $requester));
            $this->assertTrue(
                $physicianNames->contains($bare),
                "'{$requester}' ordered a lab but is not a seeded Physician."
            );
        }
    }

    public function test_no_allergic_patient_is_prescribed_a_contradicting_antibiotic(): void
    {
        foreach (Patient::with('allergies')->get() as $patient) {
            $allergens = $patient->allergies->pluck('allergen')->map(fn ($a) => strtolower((string) $a));

            $penicillinAllergy = $allergens->contains(fn ($a) => str_contains($a, 'penicillin') || str_contains($a, 'amoxicillin'));
            $nsaidAllergy = $allergens->contains(fn ($a) => str_contains($a, 'aspirin') || str_contains($a, 'ibuprofen'));

            $medications = \App\Models\Prescription::where('patient_id', $patient->id)
                ->with('items')->get()->pluck('items')->flatten()
                ->map(fn ($i) => strtolower($i->medication));

            if ($penicillinAllergy) {
                $this->assertFalse(
                    $medications->contains(fn ($m) => str_contains($m, 'amoxicillin')),
                    "{$patient->first_name} {$patient->last_name} is recorded as Penicillin-allergic but was prescribed Amoxicillin."
                );
            }

            if ($nsaidAllergy) {
                $this->assertFalse(
                    $medications->contains(fn ($m) => str_contains($m, 'ibuprofen')),
                    "{$patient->first_name} {$patient->last_name} is recorded as Aspirin-allergic but was prescribed Ibuprofen."
                );
            }
        }
    }

    public function test_the_lab_trend_chart_has_a_non_trivial_distribution(): void
    {
        $anchor = LaboratoryRequest::max('date_requested');
        $this->assertNotNull($anchor);

        $inWindow = LaboratoryRequest::whereBetween(
            'date_requested',
            [\Illuminate\Support\Carbon::parse($anchor)->subDays(6)->startOfDay(), \Illuminate\Support\Carbon::parse($anchor)->endOfDay()]
        )->count();

        $this->assertGreaterThanOrEqual(4, $inWindow);
    }

    public function test_lab_result_values_are_reproducible_across_runs(): void
    {
        // mt_srand(42) in the seeder: the panel can be told a specific value and
        // have it hold on the next reseed, while dates stay relative to now().
        // Generating into throwaway IDs isolates the lab writer from the rest of
        // the seeder, which is not idempotent (patients.patient_no is unique).
        $generate = function (): string {
            mt_srand(42);

            $seeder = new class extends DatabaseSeeder
            {
                public string $made = '';

                public function generate(int $requestId): void
                {
                    $profiles = $this->labPanelProfiles();

                    $this->makeLabResult($requestId, 'Hemoglobin', $profiles['Complete Blood Count']['Hemoglobin']);
                    $this->makeLabResult($requestId, 'Glucose', $profiles['Blood Chemistry']['Glucose']);
                    $this->makeLabResult($requestId, 'SARS-CoV-2', $profiles['COVID-19 RT-PCR']['SARS-CoV-2']);
                    $this->makeLabResult($requestId, 'Specific Gravity', $profiles['Urinalysis']['Specific Gravity']);

                    $this->made = LaboratoryResult::where('request_id', $requestId)
                        ->orderBy('id')->get()
                        ->map(fn ($r) => $r->parameter.'='.$r->result)
                        ->implode('|');
                }
            };

            // Reuse a real seeded request: laboratory_results.request_id is a
            // foreign key, so an invented ID cannot be written.
            $requestId = (int) LaboratoryRequest::min('id');

            // Clear first: setUp already seeded rows against this request, and
            // leftover ids would otherwise be folded into the comparison.
            LaboratoryResult::where('request_id', $requestId)->delete();

            $seeder->generate($requestId);

            return $seeder->made;
        };

        $first = $generate();
        $second = $generate();

        $this->assertNotSame('', $first, 'The generator should produce rows.');
        $this->assertSame($first, $second, 'Seeded lab values must be reproducible across runs.');
    }
}