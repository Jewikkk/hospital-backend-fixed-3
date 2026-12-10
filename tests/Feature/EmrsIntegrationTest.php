<?php

namespace Tests\Feature;

use App\Models\IntegrationEncounter;
use App\Models\IntegrationEvent;
use App\Models\IntegrationPatientRef;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EMRS leg of the PatientCare integration — receive only.
 *
 * Bearer outbound token (not a Sanctum user token), Idempotency-Key dedupe,
 * opaque references only, and the two EMR pages that surface the received
 * metadata without exposing patient identity over the API.
 */
class EmrsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set([
            'integrations.partners.emrs.code' => 'emrs',
            'integrations.partners.emrs.outbound_token' => 'test-token',
        ]);
    }

    /** @param  array<string,mixed>  $extra */
    private function headers(string $key = 'idem-1', string $requestId = 'rid-1', array $extra = []): array
    {
        return array_merge([
            'Authorization' => 'Bearer test-token',
            'Idempotency-Key' => $key,
            'X-Request-ID' => $requestId,
            'Accept' => 'application/json',
        ], $extra);
    }

    /** @return array<string,mixed> */
    private function encounterPayload(?string $patientRef = 'EMR-PAT-1', string $encounterRef = 'EMR-ENC-1'): array
    {
        return [
            'patient_ref' => $patientRef,
            'encounter_ref' => $encounterRef,
            'encounter_type' => 'OUTPATIENT',
            'started_at' => '2026-11-18T09:00:00+08:00',
            'ended_at' => '2026-11-18T09:30:00+08:00',
            'diagnosis_code' => 'Z00.0',
        ];
    }

    private function makePatient(?string $patientNo = null): Patient
    {
        return Patient::create([
            'patient_no' => $patientNo ?? 'P-TEST-'.uniqid(),
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
    }

    private function mapPatient(string $ref = 'EMR-PAT-1', ?Patient $patient = null): Patient
    {
        $patient ??= $this->makePatient();
        IntegrationPatientRef::create([
            'partner' => 'emrs', 'patient_ref' => $ref, 'patient_id' => $patient->id,
        ]);

        return $patient;
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Medical Records Officer', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    // ------------------------------------------------------------------
    // Auth + validation
    // ------------------------------------------------------------------

    public function test_missing_or_invalid_token_is_rejected(): void
    {
        $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload(), [
            'Authorization' => 'Bearer wrong', 'Idempotency-Key' => 'k1',
        ])->assertStatus(401)->assertJsonPath('success', false)->assertJsonPath('code', 'unauthorized');

        $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload(), [
            'Idempotency-Key' => 'k1',
        ])->assertStatus(401);
    }

    public function test_a_human_session_cannot_call_the_partner_route(): void
    {
        $this->actingAs($this->staff())
            ->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload(), $this->headers())
            ->assertStatus(403)
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_missing_idempotency_key_is_422(): void
    {
        $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload(), [
            'Authorization' => 'Bearer test-token',
        ])->assertStatus(422)->assertJsonPath('code', 'idempotency_key_required');
    }

    // ------------------------------------------------------------------
    // Encounters
    // ------------------------------------------------------------------

    public function test_encounter_is_received_and_linked_to_the_mapped_patient(): void
    {
        $patient = $this->mapPatient();

        $response = $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload(), $this->headers())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'RECEIVED')
            ->assertJsonPath('request_id', 'rid-1');

        $encounter = IntegrationEncounter::where('encounter_ref', 'EMR-ENC-1')->firstOrFail();
        $this->assertSame($patient->id, $encounter->patient_id);
        $this->assertSame('Z00.0', $encounter->diagnosis_code);
        $this->assertSame((string) $encounter->id, $response->json('external_id'));
        $this->assertDatabaseHas('activity_logs', ['module' => 'Integrations', 'status' => 'Success']);
    }

    public function test_unknown_patient_ref_is_404_and_the_error_is_remembered(): void
    {
        $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload('NO-SUCH-REF'), $this->headers('idem-404'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'unknown_patient_ref');

        $event = IntegrationEvent::where('partner', 'emrs')->where('event_key', 'idem-404')->firstOrFail();
        $this->assertSame(404, $event->response_status);
        $this->assertSame(0, IntegrationEncounter::count());

        $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload('NO-SUCH-REF'), $this->headers('idem-404', 'rid-2'))
            ->assertStatus(404)
            ->assertJsonPath('request_id', 'rid-2');
    }

    public function test_retry_with_the_same_key_does_not_create_a_second_encounter(): void
    {
        $this->mapPatient();
        $payload = $this->encounterPayload();

        $this->postJson('/api/v1/integrations/emrs/encounters', $payload, $this->headers('idem-2'))->assertOk();
        $this->postJson('/api/v1/integrations/emrs/encounters', $payload, $this->headers('idem-2', 'rid-9'))
            ->assertOk()
            ->assertJsonPath('request_id', 'rid-9');

        $this->assertSame(1, IntegrationEncounter::count());
    }

    public function test_same_encounter_ref_with_a_new_key_is_acknowledged_without_changes(): void
    {
        $this->mapPatient();
        $payload = $this->encounterPayload();

        $this->postJson('/api/v1/integrations/emrs/encounters', $payload, $this->headers('idem-3'))->assertOk();
        $this->postJson('/api/v1/integrations/emrs/encounters', $payload, $this->headers('idem-4'))
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);

        $this->assertSame(1, IntegrationEncounter::count());
    }

    public function test_encounter_ref_reused_for_another_patient_is_409(): void
    {
        $this->mapPatient('EMR-PAT-1');
        $this->mapPatient('EMR-PAT-2');

        $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload('EMR-PAT-1'), $this->headers('k-a'))->assertOk();
        $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload('EMR-PAT-2'), $this->headers('k-b'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'encounter_ref_conflict');
    }

    // ------------------------------------------------------------------
    // Discharge summaries
    // ------------------------------------------------------------------

    public function test_discharge_summary_is_received_and_limited_to_its_encounter(): void
    {
        $this->mapPatient();
        $this->postJson('/api/v1/integrations/emrs/encounters', $this->encounterPayload(), $this->headers('k-enc'))->assertOk();

        $response = $this->postJson('/api/v1/integrations/emrs/discharge-summaries', [
            'patient_ref' => 'EMR-PAT-1',
            'encounter_ref' => 'EMR-ENC-1',
            'discharge_ref' => 'EMR-DIS-1',
            'discharged_at' => '2026-11-18T10:00:00+08:00',
        ], $this->headers('k-dis'))->assertOk()->assertJsonPath('success', true);

        $this->assertSame(1, IntegrationEncounter::firstOrFail()->dischargeSummaries()->count());
        $this->assertNotNull($response->json('external_id'));

        $this->postJson('/api/v1/integrations/emrs/discharge-summaries', [
            'encounter_ref' => 'NO-ENC',
            'discharge_ref' => 'EMR-DIS-2',
            'discharged_at' => '2026-11-18T10:00:00+08:00',
        ], $this->headers('k-dis-404'))->assertStatus(404)->assertJsonPath('code', 'unknown_encounter_ref');
    }

    // ------------------------------------------------------------------
    // Mapping import
    // ------------------------------------------------------------------

    public function test_patient_ref_mapping_import_is_idempotent(): void
    {
        $patient = $this->makePatient('P-9000001');
        $path = tempnam(sys_get_temp_dir(), 'refs');
        file_put_contents($path, "patient_ref,patient_no\nEMR-PAT-9,P-9000001\nEMR-PAT-9,P-9000001\nEMR-BAD,P-9999999\n");

        $this->artisan('integrations:import-patient-refs', ['file' => $path])->assertExitCode(0);
        $this->artisan('integrations:import-patient-refs', ['file' => $path])->assertExitCode(0);

        $this->assertSame(1, IntegrationPatientRef::where('patient_ref', 'EMR-PAT-9')->count());
        $this->assertSame($patient->id, IntegrationPatientRef::where('patient_ref', 'EMR-PAT-9')->firstOrFail()->patient_id);
        unlink($path);
    }

    /**
     * Their Dec 8 export command writes patient_ref,patient_no,partner.
     * Our importer must accept that output verbatim (partner column honoured),
     * including when the file was re-saved from Excel (UTF-8 BOM).
     */
    public function test_patient_ref_import_accepts_partner_export_format_with_bom(): void
    {
        $patient = $this->makePatient('P-9000002');
        $path = tempnam(sys_get_temp_dir(), 'refs');
        file_put_contents($path, "\xEF\xBB\xBFpatient_ref,patient_no,partner\nEMR-PAT-10,P-9000002,emrs\n");

        $this->artisan('integrations:import-patient-refs', ['file' => $path, '--partner' => 'emrs'])->assertExitCode(0);

        $mapping = IntegrationPatientRef::where('patient_ref', 'EMR-PAT-10')->firstOrFail();
        $this->assertSame('emrs', $mapping->partner);
        $this->assertSame($patient->id, $mapping->patient_id);
        unlink($path);
    }

    // ------------------------------------------------------------------
    // Pages
    // ------------------------------------------------------------------

    public function test_patient_list_filters_and_marks_emrs_patients(): void
    {
        $mapped = $this->mapPatient();
        $local = $this->makePatient();
        IntegrationEncounter::create([
            'partner' => 'emrs', 'patient_ref' => 'EMR-PAT-1', 'patient_id' => $mapped->id,
            'encounter_ref' => 'EMR-ENC-1', 'status' => 'RECEIVED',
        ]);

        // AJAX returns only the table partial: the full page's "Recent
        // Registrations" sidebar intentionally lists every recent patient.
        $html = $this->actingAs($this->staff())
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('emr.patient-registry', ['source' => 'emrs']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('EMRS', $html);
        $this->assertStringContainsString($mapped->patient_no, $html);
        $this->assertStringNotContainsString($local->patient_no, $html);
    }

    public function test_patient_records_show_external_encounters(): void
    {
        $patient = $this->mapPatient();
        IntegrationEncounter::create([
            'partner' => 'emrs', 'patient_ref' => 'EMR-PAT-1', 'patient_id' => $patient->id,
            'encounter_ref' => 'EMR-ENC-77', 'encounter_type' => 'OUTPATIENT',
            'started_at' => now(), 'status' => 'RECEIVED',
        ]);

        $html = $this->actingAs($this->staff())
            ->get(route('emr.patient-records', ['patient' => $patient->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('External Records', $html);
        $this->assertStringContainsString('EMR-ENC-77', $html);
        $this->assertStringContainsString('EMR-PAT-1', $html);
    }
}
