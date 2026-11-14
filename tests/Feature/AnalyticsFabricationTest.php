<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Patient;
use App\Models\PatientCondition;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The analytics pages must not show a number the app cannot produce.
 *
 * Two widgets were carrying no Sample badge at all while rendering invented
 * figures: Patient Satisfaction at a hardcoded 94.1%, and Model Performance
 * claiming 91.4% accuracy and 0.93 AUC-ROC for a scorer whose own caption read
 * "rule-based risk bands - no trained model yet". Two more lied through their
 * titles: emergency and surgery admissions shown as "ER/OR Utilization" when
 * there is no ER department, theatre or wait time anywhere in the schema, and
 * a "Bed Occupancy Rate by Unit" table of six literal rows against a hospital
 * with no ward, bed or census table.
 *
 * These assert the fabrications cannot drift back in. The live figures that
 * replaced them are covered by AnalyticsLiveTest. The claims-side fabrications
 * live in AnalyticsHonestyTest, which is a different set of pages.
 */
class AnalyticsFabricationTest extends TestCase
{
    use RefreshDatabase;

    private function makeAnalyst(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Data Analyst', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    /**
     * Blade source with comments removed, so the notes explaining a removal
     * cannot satisfy (or trip) the assertion about the removal.
     */
    private function markup(string $relative): string
    {
        $source = file_get_contents(base_path($relative));
        $source = preg_replace('#\{\{--.*?--\}\}#s', '', $source);

        return preg_replace('#^\s*//.*$#m', '', $source);
    }

    private function render(string $route): string
    {
        return $this->actingAs($this->makeAnalyst())->get(route($route))->assertOk()->getContent();
    }

    private function admit(string $type, string $department = 'Internal Medicine'): Admission
    {
        $patient = Patient::create([
            'patient_no' => 'P-ANH-'.uniqid(),
            'first_name' => 'Probe',
            'last_name' => 'Patient',
            'birth_date' => '1980-01-01',
            'gender' => 'Male',
        ]);

        return Admission::create([
            'admission_no' => 'ADM-ANH-'.uniqid(),
            'patient_id' => $patient->id,
            // Same day for every admission: the executive page scopes its
            // capacity shares to the selected period, which defaults to this
            // month, and a month boundary would silently drop rows.
            'admission_date' => now(),
            'admission_type' => $type,
            'department' => $department,
        ]);
    }

    private function bedCapacity(int $beds): void
    {
        Setting::updateOrCreate(
            ['setting_key' => 'hospital_bed_capacity'],
            ['setting_value' => (string) $beds, 'group' => 'hospital']
        );
    }

    public function test_the_cleaned_pages_carry_no_sample_badge(): void
    {
        // The patient and readmission pages still badge their widgets; those
        // are removed by the later commits of issue #56.
        foreach (['executive', 'operational'] as $page) {
            $this->assertStringNotContainsString(
                'proto-badge',
                $this->markup("resources/views/pages/analytics/{$page}.blade.php"),
                "{$page}.blade.php still badges a widget as Sample."
            );

            $this->assertStringNotContainsString(
                'proto-badge',
                $this->render("analytics.{$page}"),
                "analytics.{$page} renders a Sample badge."
            );
        }
    }

    public function test_the_hardcoded_satisfaction_score_is_gone(): void
    {
        $executive = $this->markup('resources/views/pages/analytics/executive.blade.php');

        $this->assertStringNotContainsString('94.1', $executive, 'Patient Satisfaction 94.1% is still hardcoded.');
        $this->assertStringNotContainsString('Patient Satisfaction', $executive);
        $this->assertStringNotContainsString('sparkSatisfaction', $executive);
    }

    public function test_the_hardcoded_model_scores_are_gone(): void
    {
        $executive = $this->markup('resources/views/pages/analytics/executive.blade.php');

        $this->assertStringNotContainsString('91.4', $executive, 'Model accuracy 91.4% is still hardcoded.');
        $this->assertStringNotContainsString('0.93', $executive, 'An AUC-ROC score is still hardcoded.');
        $this->assertStringNotContainsString('AUC-ROC', $executive);
        $this->assertStringNotContainsString('Model Performance', $executive);
    }

    public function test_the_honest_risk_band_caption_survives_the_removal(): void
    {
        // Removing the fake scores must leave the truthful statement in place
        // rather than silence, or the page stops claiming anything at all.
        $this->assertStringContainsString(
            'no trained model yet',
            $this->markup('resources/views/pages/analytics/executive.blade.php')
        );
    }

    public function test_the_hardcoded_bed_occupancy_table_is_gone(): void
    {
        $operational = $this->markup('resources/views/pages/analytics/operational.blade.php');

        // Six literal rows against a hospital with no ward or census table.
        foreach (['Medical Ward', 'Surgical Ward', 'NICU', 'Maternity', '82.7', '81.7', 'Bed Occupancy Rate by Unit'] as $needle) {
            $this->assertStringNotContainsString($needle, $operational, "Operational analytics still contains '{$needle}'.");
        }
    }

    public function test_the_hospital_wide_bed_occupancy_is_still_live(): void
    {
        // Removing the per-unit table must not take the one honest occupancy
        // figure with it. Two in-house patients against a 10-bed capacity.
        $this->bedCapacity(10);
        $this->admit('Emergency');
        $this->admit('Emergency');

        $this->assertStringContainsString('Bed Occupancy Rate', $this->markup('resources/views/pages/analytics/operational.blade.php'));
        $this->assertStringContainsString('>20%<', $this->render('analytics.operational'), false);
    }

    public function test_no_widget_is_labelled_as_a_rate_the_app_cannot_compute(): void
    {
        foreach (['executive', 'operational'] as $page) {
            $markup = $this->markup("resources/views/pages/analytics/{$page}.blade.php");

            // There is no ER department, no theatre and no wait time in the
            // schema, so "utilization" was always a share of admissions.
            foreach (['ER Utilization', 'OR Utilization', 'Operating Room Utilization'] as $needle) {
                $this->assertStringNotContainsString($needle, $markup, "{$page}.blade.php still claims '{$needle}'.");
            }
        }
    }

    public function test_the_admissions_share_is_labelled_the_same_on_both_pages(): void
    {
        // The same figure was called "ER Utilization Rate" on one page and
        // "ER Share of Admissions" on the other, so the two could drift apart
        // without anyone noticing.
        foreach (['executive', 'operational'] as $page) {
            $markup = $this->markup("resources/views/pages/analytics/{$page}.blade.php");

            $this->assertStringContainsString('Emergency Admissions Share', $markup);
            $this->assertStringContainsString('Surgery Admissions Share', $markup);
        }
    }

    public function test_the_admissions_share_values_are_live(): void
    {
        // Renaming is only honest if the number behind it is real. Three
        // emergency of five admissions = 60%, on both pages.
        $this->bedCapacity(100);
        $this->admit('Emergency');
        $this->admit('Emergency');
        $this->admit('Emergency');
        $this->admit('Elective');
        $this->admit('Observation');

        foreach (['analytics.executive', 'analytics.operational'] as $route) {
            $this->assertStringContainsString('>60%<', $this->render($route), false);
        }
    }

    public function test_no_removed_icu_widget_is_still_wired_up(): void
    {
        // There is no ward, bed or census table, so an ICU occupancy rate has
        // no denominator. The canvases are gone; a leftover binding would draw
        // onto a missing element and hide the fact that data is missing.
        foreach (['executive', 'operational'] as $page) {
            $this->assertStringNotContainsString(
                'icuOccupancy',
                $this->markup("resources/views/pages/analytics/{$page}.blade.php"),
                "{$page}.blade.php still sends an icuOccupancy key to the browser."
            );
        }

        foreach ([
            'executive-dashboard.js' => ['icuOccupancy', 'sparkSatisfaction'],
            'operational-analytics.js' => ['capIcuOccDonut'],
        ] as $file => $needles) {
            $js = file_get_contents(base_path("public/assets/js/{$file}"));

            foreach ($needles as $needle) {
                $this->assertStringNotContainsString($needle, $js, "{$file} still binds the removed '{$needle}'.");
            }
        }
    }

    public function test_the_or_hours_widget_is_gone(): void
    {
        // Averages came from a fabricated ~8,400 yearly case count standing in
        // for surgical procedures. There is no procedures table in this schema
        // at all - operating time is not recorded anywhere - so the figure had
        // nothing behind it to average.
        foreach (['executive', 'operational'] as $page) {
            $markup = $this->markup("resources/views/pages/analytics/{$page}.blade.php");

            $this->assertStringNotContainsString('OR Hours', $markup);
            $this->assertStringNotContainsString('8,4', $markup);
        }
    }

    public function test_the_hardcoded_patient_origin_rows_are_gone(): void
    {
        // "City Proper 4,856 / North District 2,145" against an 18-patient
        // table.
        $patient = $this->markup('resources/views/pages/analytics/patient.blade.php');

        foreach (['City Proper', 'North District', 'South District', 'Rural Areas', '4,856', '2,145'] as $needle) {
            $this->assertStringNotContainsString($needle, $patient, "Patient analytics still contains '{$needle}'.");
        }

        $this->assertStringNotContainsString('proto-badge', $patient);
    }

    public function test_patient_origin_counts_real_recorded_cities(): void
    {
        $cities = ['Quezon City' => 2, 'Makati' => 1];

        foreach ($cities as $city => $count) {
            for ($i = 0; $i < $count; $i++) {
                Patient::create([
                    'patient_no' => 'P-ORI-'.uniqid(),
                    'first_name' => 'Origin',
                    'last_name' => $city,
                    'birth_date' => '1980-01-01',
                    'gender' => 'Female',
                    'address_city' => $city,
                ]);
            }
        }

        $html = $this->render('analytics.patient');

        $this->assertStringContainsString('Quezon City', $html);
        $this->assertStringContainsString('>2<', $html, false);
        $this->assertStringContainsString('Makati', $html);
        $this->assertStringContainsString('>66.7%<', $html, false);
        $this->assertStringContainsString('>33.3%<', $html, false);
    }

    public function test_patient_origin_covers_patients_without_a_recorded_city(): void
    {
        Patient::create([
            'patient_no' => 'P-ORI-'.uniqid(),
            'first_name' => 'No',
            'last_name' => 'City',
            'birth_date' => '1980-01-01',
            'gender' => 'Male',
        ]);

        $this->assertStringContainsString('Not recorded', $this->render('analytics.patient'));
    }

    public function test_recorded_condition_patients_are_counted_from_the_condition_table(): void
    {
        $with = Patient::create([
            'patient_no' => 'P-CND-'.uniqid(),
            'first_name' => 'Has',
            'last_name' => 'Condition',
            'birth_date' => '1980-01-01',
            'gender' => 'Male',
        ]);
        Patient::create([
            'patient_no' => 'P-CND-'.uniqid(),
            'first_name' => 'No',
            'last_name' => 'Condition',
            'birth_date' => '1980-01-01',
            'gender' => 'Male',
        ]);

        // Two conditions for one patient must not count as two patients.
        PatientCondition::create(['patient_id' => $with->id, 'condition' => 'Hypertension', 'diagnosis_date' => now(), 'status' => 'Active']);
        PatientCondition::create(['patient_id' => $with->id, 'condition' => 'Type 2 Diabetes', 'diagnosis_date' => now(), 'status' => 'Active']);

        $this->assertStringContainsString(
            'Patients With a Recorded Condition</span><strong>1</strong>',
            $this->render('analytics.patient')
        );
    }

    public function test_recorded_condition_patients_respect_the_page_filters(): void
    {
        $male = Patient::create([
            'patient_no' => 'P-CND-'.uniqid(),
            'first_name' => 'Filtered',
            'last_name' => 'In',
            'birth_date' => '1980-01-01',
            'gender' => 'Male',
        ]);
        PatientCondition::create(['patient_id' => $male->id, 'condition' => 'Asthma', 'diagnosis_date' => now(), 'status' => 'Active']);

        $html = $this->actingAs($this->makeAnalyst())
            ->get(route('analytics.patient', ['gender' => 'Female']))
            ->assertOk()
            ->getContent();

        // The condition count follows the same filter as every other figure
        // on the page, so filtering to zero patients gives zero conditions.
        $this->assertStringContainsString(
            'Patients With a Recorded Condition</span><strong>0</strong>',
            $html
        );
    }
}
