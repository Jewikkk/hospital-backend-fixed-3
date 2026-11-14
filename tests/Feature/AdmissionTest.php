<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admitting a patient from the registry creates an Admitted stay that
 * shows up in Admission History. One active admission per patient.
 */
class AdmissionTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role)
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-ADM-'.uniqid(),
            'first_name' => 'Admit',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
    }

    private function payload(Patient $patient): array
    {
        return [
            'patient_id' => $patient->id,
            'admission_date' => now()->toDateString(),
            'admission_type' => 'Emergency',
            'diagnosis' => 'Observation',
            'department' => 'Internal Medicine',
            'room' => '101',
            'bed' => 'A',
            'attending_physician' => 'Dr. Probe',
        ];
    }

    public function test_admit_creates_numbered_stay_visible_in_history(): void
    {
        $officer = $this->makeUser('Medical Records Officer');
        $patient = $this->makePatient();

        $this->actingAs($officer)->post(route('emr.admissions.store'), $this->payload($patient))
            ->assertSessionHasNoErrors();

        $admission = Admission::where('patient_id', $patient->id)->firstOrFail();
        $this->assertSame('Admitted', $admission->status);
        $this->assertMatchesRegularExpression('/^ADM-'.now()->format('Y').'-\d{4}$/', $admission->admission_no);

        $this->actingAs($officer)->get(route('emr.admission-history', ['search' => $admission->admission_no]))
            ->assertOk()
            ->assertSee($admission->admission_no);
    }

    public function test_duplicate_active_admission_is_rejected(): void
    {
        $officer = $this->makeUser('Medical Records Officer');
        $patient = $this->makePatient();

        $this->actingAs($officer)->post(route('emr.admissions.store'), $this->payload($patient))
            ->assertSessionHasNoErrors();
        $this->actingAs($officer)->post(route('emr.admissions.store'), $this->payload($patient))
            ->assertSessionHasErrors('patient_id');

        $this->assertSame(1, Admission::where('patient_id', $patient->id)->count());
    }

    public function test_read_only_role_cannot_admit(): void
    {
        // Billing Officer has EMR read-only access in the role matrix.
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();

        $this->actingAs($officer)->post(route('emr.admissions.store'), $this->payload($patient))
            ->assertForbidden();
        $this->assertSame(0, Admission::count());
    }

    public function test_registry_offers_admit_action(): void
    {
        $officer = $this->makeUser('Medical Records Officer');
        $this->makePatient();

        $this->actingAs($officer)->get(route('emr.patient-registry'))
            ->assertOk()
            ->assertSee('admitPatientModal', false)
            ->assertSee('Admit Patient', false);
    }
}
