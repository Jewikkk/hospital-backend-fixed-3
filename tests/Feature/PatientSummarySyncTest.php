<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Registry Patient Summary panel stays in step with patient-records and
 * medical-history: same Patient source, no hardcoded demo details, and
 * edits land on the edited patient automatically.
 */
class PatientSummarySyncTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(array $overrides = []): Patient
    {
        return Patient::create(array_merge([
            'patient_no' => 'P-SYNC-' . uniqid(),
            'first_name' => 'Sync',
            'last_name' => 'Probe',
            'birth_date' => '1990-05-05',
            'gender' => 'Female',
            'contact_number' => '09170000001',
            'email' => 'sync.probe@example.com',
            'address' => '123 Real St',
            'blood_type' => 'O+',
            'emergency_contact' => '09170000002',
            'status' => 'Outpatient',
        ], $overrides));
    }

    public function test_registry_summary_matches_records_and_history(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient(['first_name' => 'Matchy', 'address' => '77 Harmony Ave']);

        $registry = $this->actingAs($physician)->get(route('emr.patient-registry'))->assertOk()->getContent();
        $this->assertStringContainsString('77 Harmony Ave', $registry);
        $this->assertStringContainsString('O+', $registry);

        $records = $this->actingAs($physician)->get(route('emr.patient-records', ['patient' => $patient->id]))->assertOk()->getContent();
        $this->assertStringContainsString('77 Harmony Ave', $records);
        $this->assertStringContainsString('Matchy', $records);
        // No hardcoded demo stand-ins for this patient.
        $this->assertStringNotContainsString('Office Worker', $records);
        $this->assertStringNotContainsString('12-345678901-2', $records);
        $this->assertStringNotContainsString('Pedro Dela Cruz', $records);
        $this->assertStringNotContainsString('RX-2026-0071', $records);

        $history = $this->actingAs($physician)->get(route('emr.medical-history', ['patient' => $patient->id]))->assertOk()->getContent();
        $this->assertStringContainsString('77 Harmony Ave', $history);
        $this->assertStringNotContainsString('Monitor blood pressure and blood sugar levels regularly', $history);
    }

    public function test_update_keeps_summary_on_edited_patient(): void
    {
        $physician = $this->makeUser('Physician');
        $old = $this->makePatient(['first_name' => 'Oldie']);
        $this->makePatient(['first_name' => 'Newest']);

        $response = $this->actingAs($physician)->put(route('emr.patients.update', $old), [
            'first_name' => 'OldieEdited',
            'last_name' => 'Probe',
            'birth_date' => '1990-05-05',
            'gender' => 'Female',
            'status' => 'Outpatient',
        ]);
        $response->assertRedirect(route('emr.patient-registry', ['summary' => $old->id]));

        $this->actingAs($physician)->get(route('emr.patient-registry', ['summary' => $old->id]))
            ->assertOk()
            ->assertSee('OldieEdited');
    }

    public function test_summary_endpoint_returns_same_patient(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient(['first_name' => 'Json', 'blood_type' => 'AB-']);

        $this->actingAs($physician)->getJson(route('emr.patients.summary', $patient))
            ->assertOk()
            ->assertJsonPath('full_name', $patient->refresh()->full_name)
            ->assertJsonPath('patient_no', $patient->patient_no)
            ->assertJsonPath('blood_type', 'AB-')
            ->assertJsonPath('address', '123 Real St');
    }

    public function test_centralized_summary_page_aggregates_cross_module_data(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient(['first_name' => 'SummaryProbe']);

        Admission::create([
            'admission_no' => 'ADM-SUM-' . uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->toDateString(),
            'department' => 'Cardiology',
            'diagnosis' => 'Hypertension',
            'attending_physician' => 'Dr. Heart',
            'status' => 'Admitted',
        ]);

        $this->actingAs($physician)
            ->get(route('emr.patients.summary', ['patient' => $patient->id]))
            ->assertOk()
            ->assertSee('Patient Summary')
            ->assertSee('Cardiology')
            ->assertSee('Hypertension')
            ->assertSee('Dr. Heart');
    }

    public function test_patient_registry_filters_by_department(): void
    {
        $physician = $this->makeUser('Physician');
        $cardiology = $this->makePatient(['first_name' => 'CardioOnly']);
        $neurology = $this->makePatient(['first_name' => 'NeuroOnly']);

        Admission::create([
            'admission_no' => 'ADM-DEP-' . uniqid(),
            'patient_id' => $cardiology->id,
            'admission_date' => now()->toDateString(),
            'department' => 'Cardiology',
            'status' => 'Admitted',
        ]);
        Admission::create([
            'admission_no' => 'ADM-DEP-' . uniqid(),
            'patient_id' => $neurology->id,
            'admission_date' => now()->toDateString(),
            'department' => 'Neurology',
            'status' => 'Admitted',
        ]);

        $this->actingAs($physician)
            ->get(route('emr.patient-registry', ['department' => 'Cardiology', 'summary' => $cardiology->id]))
            ->assertOk()
            ->assertSee('CardioOnly')
            ->assertViewHas('patients', function ($patients) {
                return $patients->total() === 1
                    && $patients->first()->first_name === 'CardioOnly';
            });

        $this->actingAs($physician)
            ->get(route('emr.admission-history', ['department' => 'Cardiology']))
            ->assertOk()
            ->assertViewHas('admissions', function ($admissions) {
                return $admissions->total() === 1
                    && $admissions->first()->department === 'Cardiology';
            });
    }
}
