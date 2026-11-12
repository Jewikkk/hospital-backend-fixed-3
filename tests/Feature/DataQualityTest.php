<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Patient;
use App\Services\DataQualityService;
use App\Services\ReadmissionRiskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 3 panel corrections, extended coverage (Phase 8):
 *
 * - `DataQualityService` is the deterministic preprocessing/audit step the
 *   panel asked for; every issue must trace back to a real patient row.
 * - `ReadmissionRiskService::trainingSnapshot()` must stay an honest,
 *   auditable rule-based recomputation (no fitted weights, no ML) until the
 *   ~500 labeled 30-day outcomes exist.
 */
class DataQualityTest extends TestCase
{
    use RefreshDatabase;

    // ---- DataQualityService -------------------------------------------------

    public function test_a_complete_valid_patient_raises_no_issues(): void
    {
        $this->makeCompletePatient();

        $report = (new DataQualityService)->audit();

        $this->assertSame(0, $report['total_issues']);
        $this->assertSame([], $report['issues']);
        $this->assertSame(1, $report['summary']['patients']);
        $this->assertSame(0, $report['summary']['duplicate_patients']);
        $this->assertSame(0, $report['summary']['missing_fields']);
        $this->assertSame(0, $report['summary']['invalid_formats']);
    }

    public function test_duplicates_incomplete_and_malformed_records_are_flagged(): void
    {
        // Same name + birth date as each other: flagged once as a possible
        // duplicate of the first Twin.
        $this->makeCompletePatient(['first_name' => 'Twin']);
        $this->makeCompletePatient(['first_name' => 'Twin']);
        // Missing the required contact_number on an otherwise complete record.
        $this->makeCompletePatient(['first_name' => 'NoPhone', 'contact_number' => null]);
        // Malformed values.
        $this->makeCompletePatient(['first_name' => 'BadMail', 'email' => 'definitely-not-an-email']);
        $this->makeCompletePatient(['first_name' => 'BadPhone', 'contact_number' => 'abc']);

        $report = (new DataQualityService)->audit();

        $types = collect($report['issues'])->pluck('type');
        $this->assertTrue($types->contains('duplicate_patient'), 'Same name + birth date must be flagged as a possible duplicate.');
        $this->assertTrue($types->contains('incomplete_record'), 'A missing contact_number must be flagged as incomplete.');
        $this->assertTrue($types->contains('invalid_email'));
        $this->assertTrue($types->contains('invalid_contact_number'));

        // Every issue is traceable to a patient row the analyst can fix.
        foreach ($report['issues'] as $issue) {
            $this->assertArrayHasKey('patient_id', $issue);
            $this->assertArrayHasKey('patient_no', $issue);
            $this->assertArrayHasKey('message', $issue);
            $this->assertNotNull($issue['patient_no']);
        }

        $this->assertSame(count($report['issues']), $report['total_issues']);
        $this->assertSame(count($report['issues']), $report['summary']['total_issues']);
        $this->assertSame(5, $report['summary']['patients']);
    }

    public function test_incomplete_records_name_the_missing_fields(): void
    {
        // birth_date is NOT NULL in the schema, so the leanest legal row is
        // missing contact_number, address and emergency_contact.
        Patient::create([
            'patient_no' => 'P-DQ-BARE-'.uniqid(),
            'first_name' => 'Bare',
            'last_name' => 'Minimum',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);

        $report = (new DataQualityService)->audit();

        $this->assertSame(1, $report['summary']['missing_fields']);
        $message = $report['issues'][0]['message'];

        foreach (['contact_number', 'address', 'emergency_contact'] as $field) {
            $this->assertStringContainsString($field, $message);
        }
    }

    // ---- ReadmissionRiskService::trainingSnapshot ---------------------------

    public function test_the_training_snapshot_is_rule_based_and_auditable(): void
    {
        $snapshot = ReadmissionRiskService::trainingSnapshot();

        // It must never claim to be ML, and it must expose the weights and
        // thresholds so an analyst can audit exactly what runs.
        $this->assertSame('RI-Model v2.4.0-rule-based', $snapshot['model_version']);
        $this->assertStringContainsString('rule-based', $snapshot['training_type']);
        $this->assertSame(ReadmissionRiskService::HIGH_THRESHOLD, $snapshot['thresholds']['high']);
        $this->assertSame(ReadmissionRiskService::MEDIUM_THRESHOLD, $snapshot['thresholds']['medium']);
        $this->assertSame(ReadmissionRiskService::WEIGHTS, $snapshot['weights']);
        $this->assertStringContainsString('500 labeled 30-day outcomes', $snapshot['note']);

        // With an empty database the bands are all zero and consistent.
        $this->assertSame(0, $snapshot['sample_size']);
        $this->assertSame(0, $snapshot['candidate_count']);
        $this->assertSame(0, $snapshot['high_risk']);
        $this->assertSame(0, $snapshot['medium_risk']);
        $this->assertSame(0, $snapshot['low_risk']);
    }

    public function test_the_training_snapshot_recomputes_band_counts_from_real_data(): void
    {
        $patient = $this->makeCompletePatient(['first_name' => 'Frequent']);
        $this->makeAdmission($patient, ['admission_date' => now()->subMonths(3)]);
        $this->makeAdmission($patient, ['admission_date' => now()->subMonths(1)]);
        // A second patient with a single admission is not in the cohort.
        $single = $this->makeCompletePatient(['first_name' => 'Seldom']);
        $this->makeAdmission($single, ['admission_date' => now()->subMonths(2)]);

        $snapshot = ReadmissionRiskService::trainingSnapshot();

        $this->assertSame(2, $snapshot['sample_size']);
        $this->assertSame(1, $snapshot['candidate_count']);
        $this->assertSame(
            $snapshot['sample_size'],
            $snapshot['high_risk'] + $snapshot['medium_risk'] + $snapshot['low_risk'],
            'Every patient must land in exactly one risk band.'
        );
    }

    // ---- Helpers ------------------------------------------------------------

    private function makeCompletePatient(array $overrides = []): Patient
    {
        return Patient::create(array_merge([
            'patient_no' => 'P-DQ-'.uniqid(),
            'first_name' => 'Quality',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
            'contact_number' => '09170000001',
            'email' => 'quality.probe@example.com',
            'address' => '123 Quality St',
            'emergency_contact' => '09170000002',
        ], $overrides));
    }

    private function makeAdmission(Patient $patient, array $overrides = []): Admission
    {
        return Admission::create(array_merge([
            'admission_no' => 'ADM-DQ-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now(),
            'admission_type' => 'Emergency',
            'department' => 'Internal Medicine',
            'diagnosis' => 'Observation',
            'status' => 'Discharged',
        ], $overrides));
    }
}
