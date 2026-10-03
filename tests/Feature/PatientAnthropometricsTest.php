<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use App\Services\PatientAnthropometrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Height and weight exist so BMI can be derived rather than asserted.
 *
 * BMI is deliberately not a column. A stored bmi can disagree with the height and
 * weight beside it on the same screen, and a record showing 70 kg next to a BMI of
 * 22.4 that no longer follows from it is worse than no BMI at all. These tests
 * pin that the number on the page is always the number the two measurements
 * produce.
 */
class PatientAnthropometricsTest extends TestCase
{
    use RefreshDatabase;

    private function makePatient(array $overrides = []): Patient
    {
        return Patient::create(array_merge([
            'patient_no' => 'P-BMI-'.strtoupper(uniqid()),
            'first_name' => 'Measure',
            'last_name' => 'Subject',
            'birth_date' => '1990-06-15',
            'gender' => 'Male',
            'blood_type' => 'O+',
        ], $overrides));
    }

    private function makeUser(string $role = 'Physician'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    // ---- The arithmetic ---------------------------------------------------

    public function test_bmi_is_the_standard_formula(): void
    {
        // 70 kg / (1.70 m ^ 2) = 24.2215 -> 24.2
        $patient = $this->makePatient(['height_cm' => 170, 'weight_kg' => 70]);

        $this->assertSame(24.2, $patient->bmi);
        $this->assertEqualsWithDelta(24.2215, $patient->bmi, 0.05);
    }

    #[DataProvider('bmiCases')]
    public function test_bmi_and_its_band(float $heightCm, float $weightKg, ?float $expectedBmi, ?string $expectedBand): void
    {
        $patient = $this->makePatient(['height_cm' => $heightCm, 'weight_kg' => $weightKg]);

        $this->assertSame($expectedBmi, $patient->bmi);
        $this->assertSame($expectedBand, $patient->bmi_category);
    }

    public static function bmiCases(): array
    {
        return [
            // WHO adult bands, checked at their boundaries.
            'severely underweight' => [200, 40, 10.0, 'Severely underweight'],
            'underweight' => [180, 55, 17.0, 'Underweight'],
            'normal low edge' => [170, 52, 18.0, 'Underweight'],
            'normal' => [170, 70, 24.2, 'Normal weight'],
            'normal high edge' => [170, 72, 24.9, 'Normal weight'],
            'overweight' => [170, 75, 26.0, 'Overweight'],
            'obese I' => [180, 100, 30.9, 'Obese class I'],
            'obese III' => [150, 200, 88.9, 'Obese class III'],
        ];
    }

    // ---- Missing measurements are not invented ----------------------------

    public function test_a_patient_who_was_never_measured_has_no_bmi(): void
    {
        $patient = $this->makePatient();

        $this->assertNull($patient->bmi);
        $this->assertNull($patient->bmi_category);
        $this->assertNull($patient->bmi_flag);
        $this->assertFalse($patient->hasAnthropometrics());

        // Not zero, and not an average of the population.
        $this->assertNotSame(0.0, $patient->bmi);
    }

    public function test_one_measurement_alone_does_not_produce_a_bmi(): void
    {
        $this->assertNull($this->makePatient(['height_cm' => 170])->bmi);
        $this->assertNull($this->makePatient(['weight_kg' => 70])->bmi);
        $this->assertFalse($this->makePatient(['height_cm' => 170])->hasAnthropometrics());
    }

    public function test_a_nonsense_height_yields_no_bmi_rather_than_a_confident_zero(): void
    {
        // 70 kg at 1700 cm would divide by 289 and print 0.2, which reads as a
        // real measurement of severe starvation rather than a typo.
        $patient = $this->makePatient(['height_cm' => 0, 'weight_kg' => 70]);
        $this->assertNull($patient->bmi);

        $negative = $this->makePatient(['height_cm' => -10, 'weight_kg' => 70]);
        $this->assertNull($negative->bmi);
    }

    public function test_bmi_is_computed_not_stored_so_it_cannot_drift(): void
    {
        $patient = $this->makePatient(['height_cm' => 180, 'weight_kg' => 100]);
        $this->assertSame(30.9, $patient->bmi);

        // Change a measurement and the figure follows it immediately. There is no
        // stored bmi that could be left behind showing the old answer.
        $patient->update(['weight_kg' => 80]);
        $this->assertSame(24.7, $patient->fresh()->bmi);

        $this->assertArrayNotHasKey(
            'bmi',
            \Illuminate\Support\Facades\Schema::getColumnListing('patients'),
            'BMI must not be a column; it is derived.'
        );
    }

    // ---- Validation -------------------------------------------------------

    public function test_both_measurements_are_recorded_together(): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient();

        $this->actingAs($physician)
            ->post(route('emr.patients.anthropometrics.update', $patient), [
                'height_cm' => 172,
                'weight_kg' => 68.5,
            ])
            ->assertRedirect();

        $patient->refresh();
        $this->assertSame('172.0', $patient->height_cm);
        $this->assertSame('68.5', $patient->weight_kg);
        $this->assertSame(23.2, $patient->bmi);
        $this->assertNotNull($patient->anthropometrics_recorded_at);
        $this->assertSame($physician->name, $patient->anthropometrics_recorded_by);
    }

    public function test_a_height_without_a_weight_is_refused(): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient();

        $this->actingAs($physician)
            ->post(route('emr.patients.anthropometrics.update', $patient), ['height_cm' => 172])
            ->assertSessionHasErrors('height_cm');

        $this->assertNull($patient->fresh()->height_cm, 'Nothing should be written when only one is given.');
    }

    public function test_a_weight_without_a_height_is_refused(): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient();

        $this->actingAs($physician)
            ->post(route('emr.patients.anthropometrics.update', $patient), ['weight_kg' => 68])
            ->assertSessionHasErrors('height_cm');

        $this->assertNull($patient->fresh()->weight_kg);
    }

    #[DataProvider('implausibleMeasurements')]
    public function test_implausible_measurements_are_rejected(string $field, $value): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient();

        $payload = ['height_cm' => 170, 'weight_kg' => 70];
        $payload[$field] = $value;

        $this->actingAs($physician)
            ->post(route('emr.patients.anthropometrics.update', $patient), $payload)
            ->assertSessionHasErrors($field);

        $this->assertNull($patient->fresh()->bmi);
    }

    public static function implausibleMeasurements(): array
    {
        return [
            'height 1700 (extra zero)' => ['height_cm', 1700],
            'height 5cm' => ['height_cm', 5],
            'weight 700kg' => ['weight_kg', 700],
            'weight 0' => ['weight_kg', 0],
            'negative weight' => ['weight_kg', -10],
        ];
    }

    public function test_clearing_both_removes_the_bmi_rather_than_freezing_it(): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient(['height_cm' => 170, 'weight_kg' => 70]);

        $this->assertSame(24.2, $patient->bmi);

        $this->actingAs($physician)
            ->post(route('emr.patients.anthropometrics.update', $patient), [
                'height_cm' => '',
                'weight_kg' => '',
            ])
            ->assertRedirect();

        $patient->refresh();
        $this->assertNull($patient->bmi);
        $this->assertNull($patient->anthropometrics_recorded_at);
        $this->assertNull($patient->anthropometrics_recorded_by);
    }

    // ---- Permissions and display -----------------------------------------

    public function test_a_user_without_emr_access_cannot_record_measurements(): void
    {
        $cashier = $this->makeUser('Cashier / Finance Officer');
        $patient = $this->makePatient();

        $this->actingAs($cashier)
            ->post(route('emr.patients.anthropometrics.update', $patient), [
                'height_cm' => 170,
                'weight_kg' => 70,
            ])
            ->assertForbidden();

        $this->assertNull($patient->fresh()->height_cm);
    }

    public function test_the_patient_record_shows_the_measurements_and_the_band(): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient(['height_cm' => 180, 'weight_kg' => 100]);

        $html = $this->actingAs($physician)
            ->get(route('emr.patient-records', ['patient' => $patient->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('180', $html);
        $this->assertStringContainsString('100', $html);
        $this->assertStringContainsString('30.9', $html);
        $this->assertStringContainsString('Obese class I', $html);
    }

public function test_the_patient_record_says_not_measured_rather_than_showing_a_dash_for_bmi(): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient();

        $html = $this->actingAs($physician)
            ->get(route('emr.patient-records', ['patient' => $patient->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Not measured', $html);

        // A dash next to "BMI" reads as a value of zero, which is a clinical claim.
        $this->assertStringContainsString('Not calculated', $html);

        // And there is no BMI field to type into, because there is nothing to
        // type: BMI follows from the two measurements.
        $this->assertStringNotContainsString('name="bmi"', $html);
    }

    /**
     * The bug that made the Measure button look broken.
     *
     * #addNoteModal's own .modal div was never closed, so the browser kept
     * parsing and #anthropometricsModal became a CHILD of it. A Bootstrap modal
     * inside a display:none modal is still display:none, so the click registered,
     * Bootstrap set display:block on the child, and nothing appeared - which reads
     * as "the button does nothing" rather than as broken markup.
     *
     * Nothing server-side was wrong: the POST worked, the row saved, and the
     * summary rendered the value. The whole report was invisible.
     */
    public function test_the_measure_modal_is_not_nested_inside_another_modal(): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient();

        $html = $this->actingAs($physician)
            ->get(route('emr.patient-records', ['patient' => $patient->id]))
            ->assertOk()
            ->getContent();

        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);

        $modal = $xpath->query('//*[@id="anthropometricsModal"]')->item(0);
        $this->assertNotNull($modal, 'The measurement modal must exist.');

        // Walk up: any ancestor that is itself a .modal means it is nested and
        // therefore invisible whenever that ancestor is closed. PHP's DOMElement
        // has no classList, so the class attribute is read directly.
        for ($node = $modal->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
            $classes = preg_split('/\s+/', trim((string) $node->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY);

            $this->assertNotContains(
                'modal',
                $classes ?: [],
                'A modal nested inside another .modal never becomes visible.'
            );
        }

        // The button that opens it, and a link on the value itself.
        $this->assertStringContainsString('data-bs-target="#anthropometricsModal"', $html);
        $this->assertStringContainsString('Not measured &mdash; record now', $html);
    }

    public function test_a_rejected_measurement_says_so_on_the_page_and_reopens_the_modal(): void
    {
        $physician = $this->makeUser();
        $patient = $this->makePatient();

        $response = $this->actingAs($physician)
            ->from(route('emr.patient-records', ['patient' => $patient->id]))
            ->post(route('emr.patients.anthropometrics.update', $patient), [
                'height_cm' => 1700,
                'weight_kg' => 70,
            ]);

        $response->assertRedirect(route('emr.patient-records', ['patient' => $patient->id]));

        // Deliberately no assertSessionHasErrors() here: it consumes the flashed
        // bag, so the next request would see a clean page and every assertion
        // below would pass for the wrong reason. The banner and the reopened
        // dialog are what prove rejection to the person who clicked Save.
        $html = $this->actingAs($physician)
            ->get(route('emr.patient-records', ['patient' => $patient->id]))
            ->assertOk()
            ->getContent();

        // Nothing was saved.
        $this->assertNull($patient->fresh()->height_cm);

        // On the page, not only inside a modal the redirect just closed.
        $this->assertStringContainsString('Those measurements were not saved.', $html);
        $this->assertStringContainsString('Height must be between 30 cm and 250 cm.', $html);

        // And the modal is reopened so the reason is where the user was looking.
        $this->assertStringContainsString('var failed = true', $html);
        $this->assertStringContainsString("getElementById('anthropometricsModal')", $html);
    }
}