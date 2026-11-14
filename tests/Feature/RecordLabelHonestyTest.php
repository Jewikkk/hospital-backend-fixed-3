<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Patient;
use App\Models\PatientCondition;
use App\Models\PatientNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Patient Records' "Current Visit Summary" lied about its own contents.
 *
 * "Chief Complaint" held the admission diagnosis — a complaint is what the
 * patient reports on arrival, and nothing here records one. "Condition" held
 * the admission's Admitted/Discharged status. "Discharge Plan" held a discharge
 * date. "Diagnosis" comma-joined every chronic condition the patient has ever
 * had, which is not the same as a diagnosis and buries the actual one.
 *
 * Separately, the newest note rendered three times on the page: Important
 * Notes ($notes->take(1)), Clinical Assessment ($notes->first()) and Clinical
 * Notes — because notes arrive ordered newest-first and all three took the
 * head of the list.
 */
class RecordLabelHonestyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Physician', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function recordsHtml(Patient $patient): string
    {
        return $this->actingAs($this->makeUser())
            ->get(route('emr.patient-records', ['patient' => $patient->id]))
            ->assertOk()
            ->getContent();
    }

    private function admittedPatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-LBL-'.uniqid(),
            'first_name' => 'Label',
            'last_name' => 'Probe',
            'birth_date' => '1977-02-14',
            'gender' => 'Male',
            'status' => 'Inpatient',
        ]);
    }

    // ---- Labels must match what the values hold ----

    public function test_the_visit_summary_uses_honest_headings(): void
    {
        $patient = $this->admittedPatient();
        Admission::create([
            'admission_no' => 'ADM-LBL-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(3),
            'discharge_date' => null,
            'admission_type' => 'Emergency',
            'department' => 'Internal Medicine',
            'diagnosis' => 'Severe Pneumonia',
            'attending_physician' => 'Dr. Jose Tan',
            'status' => 'Admitted',
        ]);

        $html = $this->recordsHtml($patient);

        $this->assertStringContainsString('Admission Diagnosis', $html);
        $this->assertStringContainsString('Chronic Conditions', $html);
        $this->assertStringContainsString('Patient Status', $html);
        $this->assertStringContainsString('Visit Status', $html);
        $this->assertStringContainsString('Discharge Date', $html);
    }

    public function test_the_visit_summary_no_longer_claims_a_chief_complaint(): void
    {
        $patient = $this->admittedPatient();
        Admission::create([
            'admission_no' => 'ADM-CC-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2),
            'admission_type' => 'Emergency',
            'diagnosis' => 'Dengue Fever',
            'status' => 'Admitted',
        ]);

        $html = $this->recordsHtml($patient);

        // Nothing in the schema records what the patient complained of. The
        // heading claimed it while showing the clinician's diagnosis.
        $this->assertStringNotContainsString('Chief Complaint', $html);
    }

    public function test_the_visit_summary_no_longer_calls_a_status_a_condition(): void
    {
        $patient = $this->admittedPatient();
        Admission::create([
            'admission_no' => 'ADM-ST-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(4),
            'discharge_date' => now()->subDay(),
            'admission_type' => 'Elective',
            'diagnosis' => 'Cholelithiasis',
            'status' => 'Discharged',
        ]);

        $html = $this->recordsHtml($patient);

        // "Condition" held Admitted/Discharged — a visit status, not a
        // clinical condition. "Discharge Plan" held a date, not a plan.
        $this->assertStringNotContainsString('Discharge Plan', $html);

        preg_match('/Visit Status<\/p>\s*<span[^>]*>([^<]*)</', $html, $visitStatus);
        $this->assertNotEmpty($visitStatus, 'Expected a Visit Status field.');
        $this->assertSame('Discharged', trim($visitStatus[1]));
    }

    public function test_the_patient_status_and_the_visit_status_are_labelled_separately(): void
    {
        $patient = $this->admittedPatient();
        // Patient registered as Inpatient, their current admission Discharged.
        // Two different facts that the old card collapsed into "Status" and
        // "Condition".
        Admission::create([
            'admission_no' => 'ADM-TWO-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(9),
            'discharge_date' => now()->subDays(2),
            'admission_type' => 'Elective',
            'diagnosis' => 'Inguinal Hernia',
            'status' => 'Discharged',
        ]);

        $html = $this->recordsHtml($patient);

        preg_match('/Patient Status<\/p>\s*<span[^>]*>([^<]*)</', $html, $patientStatus);
        preg_match('/Visit Status<\/p>\s*<span[^>]*>([^<]*)</', $html, $visitStatus);

        $this->assertNotEmpty($patientStatus);
        $this->assertNotEmpty($visitStatus);
        $this->assertSame('Inpatient', trim($patientStatus[1]));
        $this->assertSame('Discharged', trim($visitStatus[1]));
    }

    public function test_chronic_conditions_are_not_labelled_as_the_diagnosis(): void
    {
        $patient = $this->admittedPatient();
        PatientCondition::create([
            'patient_id' => $patient->id,
            'condition' => 'Hypertension',
            'status' => 'Chronic',
            'diagnosis_date' => '2019-03-04',
        ]);
        PatientCondition::create([
            'patient_id' => $patient->id,
            'condition' => 'Type 2 Diabetes',
            'status' => 'Chronic',
            'diagnosis_date' => '2021-11-02',
        ]);
        Admission::create([
            'admission_no' => 'ADM-DX-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDay(),
            'admission_type' => 'Emergency',
            'diagnosis' => 'Acute Bronchitis',
            'status' => 'Admitted',
        ]);

        $html = $this->recordsHtml($patient);

        // The old "Diagnosis" field comma-joined every chronic condition ever
        // recorded, which buries the actual admission diagnosis.
        preg_match('/Chronic Conditions<\/p>\s*<p class="fact-value">([^<]*)</', $html, $chronic);
        $this->assertNotEmpty($chronic, 'Expected a Chronic Conditions field.');
        $this->assertStringContainsString('Hypertension', $chronic[1]);
        $this->assertStringNotContainsString('Acute Bronchitis', $chronic[1]);

        preg_match('/Admission Diagnosis<\/p>\s*<p class="fact-value">([^<]*)</', $html, $admission);
        $this->assertNotEmpty($admission, 'Expected an Admission Diagnosis field.');
        $this->assertSame('Acute Bronchitis', trim($admission[1]));
    }

    // ---- The newest note must appear once, not three times ----

    public function test_the_newest_note_renders_exactly_once(): void
    {
        $patient = $this->admittedPatient();

        PatientNote::create([
            'patient_id' => $patient->id,
            'note' => 'DISTINCTIVE-NOTE-TEXT',
            'authored_by' => 'Dr. Jose Tan',
        ]);
        PatientNote::create([
            'patient_id' => $patient->id,
            'note' => 'OLDER-NOTE-TEXT',
            'authored_by' => 'Dr. Allen Reyes',
        ]);

        $html = $this->recordsHtml($patient);

        // $notes->take(1), $notes->first() and the Clinical Notes tab all took
        // the head of a newest-first list.
        $this->assertSame(
            1,
            substr_count($html, 'DISTINCTIVE-NOTE-TEXT'),
            'The newest note must appear once. The Clinical Notes tab owns the list.'
        );
        $this->assertSame(
            1,
            substr_count($html, 'OLDER-NOTE-TEXT'),
            'Older notes belong to the Clinical Notes tab only.'
        );
    }

    public function test_the_duplicate_note_cards_are_gone(): void
    {
        $patient = $this->admittedPatient();
        PatientNote::create([
            'patient_id' => $patient->id,
            'note' => 'SINGLE-NOTE',
            'authored_by' => 'Dr. Jose Tan',
        ]);

        $html = $this->recordsHtml($patient);

        $this->assertStringNotContainsString('Important Notes', $html);
        $this->assertStringNotContainsString('Clinical Assessment', $html);
    }

    public function test_the_clinical_notes_tab_still_lists_every_note(): void
    {
        $patient = $this->admittedPatient();
        PatientNote::create(['patient_id' => $patient->id, 'note' => 'NOTE-ONE', 'authored_by' => 'Dr. Jose Tan']);
        PatientNote::create(['patient_id' => $patient->id, 'note' => 'NOTE-TWO', 'authored_by' => 'Dr. Allen Reyes']);
        PatientNote::create(['patient_id' => $patient->id, 'note' => 'NOTE-THREE', 'authored_by' => 'Dr. Maria Santos']);

        $html = $this->recordsHtml($patient);

        // Dropping the two duplicate cards must not drop the data.
        $this->assertStringContainsString('NOTE-ONE', $html);
        $this->assertStringContainsString('NOTE-TWO', $html);
        $this->assertStringContainsString('NOTE-THREE', $html);
        $this->assertStringContainsString('panel-clinical-notes', $html);
    }

    public function test_the_add_note_action_is_still_reachable(): void
    {
        $patient = $this->admittedPatient();

        $html = $this->recordsHtml($patient);

        // Both duplicate cards carried this link; the Clinical Notes tab must
        // still offer it.
        $this->assertStringContainsString('#addNoteModal', $html);
        $this->assertStringContainsString('Add Note', $html);
    }

    public function test_a_patient_with_no_notes_renders_cleanly(): void
    {
        $patient = $this->admittedPatient();

        $html = $this->recordsHtml($patient);

        $this->assertStringContainsString('No clinical notes recorded yet.', $html);
        $this->assertStringNotContainsString('No notes recorded yet.', $html);
    }

    public function test_the_diagnosis_tab_still_shows_the_per_condition_table(): void
    {
        $patient = $this->admittedPatient();
        PatientCondition::create([
            'patient_id' => $patient->id,
            'condition' => 'Asthma',
            'status' => 'Chronic',
            'diagnosis_date' => '2020-05-01',
        ]);

        $html = $this->recordsHtml($patient);

        // The removed Clinical Assessment card fell back to the admission
        // diagnosis; the Current Diagnosis table beside it still covers that.
        $this->assertStringContainsString('Current Diagnosis', $html);
        $this->assertStringContainsString('Asthma', $html);
        $this->assertStringContainsString('panel-diagnosis', $html);
    }
}
