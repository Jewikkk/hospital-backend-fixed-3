<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Patient registry CSV import.
 *
 * The importer has to survive real-world files rather than one idealised
 * layout: columns may be named differently, arrive in any order, be
 * missing, or be padded with extras, and a single bad row must never take
 * the whole run down. Every row that does import must land on the right
 * field, which is what the column-name mapping is protecting.
 */
class PatientImportTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Medical Records Officer'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function upload(string $contents, string $name = 'patients.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }

    private function import(string $csv, string $role = 'Medical Records Officer')
    {
        return $this->actingAs($this->makeUser($role))
            ->post(route('emr.patients.import'), ['patients_csv' => $this->upload($csv)]);
    }

    /** First flashed message for a key, across ErrorBag/array session shapes. */
    private function firstError(string $key): string
    {
        $errors = session('errors');
        $bag = is_array($errors)
            ? ($errors['default']['messages'] ?? [])
            : $errors->getBag('default')->toArray();

        return $bag[$key][0] ?? '';
    }

    public function test_columns_are_matched_by_header_name_not_position(): void
    {
        // Shuffled order, human-readable headers, plus a column we ignore.
        $csv = "Notes,Last Name,Date of Birth,Blood Group,First Name,Phone\n";
        $csv .= "hello,Santos,05/03/1995,B+,Maria,09170000005\n";

        $this->import($csv)->assertRedirect()->assertSessionHasNoErrors();

        $patient = Patient::sole();
        $this->assertSame('Maria', $patient->first_name);
        $this->assertSame('Santos', $patient->last_name);
        $this->assertSame('1995-03-05', $patient->birth_date->toDateString());
        $this->assertSame('B+', $patient->blood_type);
        $this->assertSame('09170000005', $patient->contact_number);
    }

    public function test_extra_and_missing_columns_do_not_break_the_run(): void
    {
        $csv = "patient_no,first_name,last_name,birth_date,gender,status\n";
        $csv .= ",Short,Row,1990-01-01\n";
        $csv .= "P-9000002,Fine,Row,1991-01-01,Male,Inpatient,EXTRA,COLUMNS\n";

        $this->import($csv)->assertRedirect();

        $this->assertSame(2, Patient::count());
        $short = Patient::where('first_name', 'Short')->sole();
        $this->assertSame('Other', $short->gender);
        $this->assertSame('Outpatient', $short->status);
        $this->assertStringStartsWith('P-', $short->patient_no);
    }

    public function test_duplicate_patient_number_skips_only_that_row(): void
    {
        Patient::create([
            'patient_no' => 'P-0000001', 'first_name' => 'Existing',
            'last_name' => 'Person', 'birth_date' => '1980-01-01', 'gender' => 'Male',
        ]);

        $csv = "patient_no,first_name,last_name,birth_date,gender\n";
        $csv .= "P-0000001,Clash,Person,1990-01-01,Male\n";
        $csv .= "P-0000002,Fine,Person,1991-01-01,Female\n";

        $this->import($csv)->assertRedirect();

        $this->assertSame(2, Patient::count());
        $this->assertNotNull(Patient::where('patient_no', 'P-0000002')->first());
        $this->assertStringContainsString('patient number already exists', session('status'));
    }

    public function test_archived_patient_number_still_counts_as_taken(): void
    {
        $archived = Patient::create([
            'patient_no' => 'P-8000001', 'first_name' => 'Archived',
            'last_name' => 'Person', 'birth_date' => '1980-01-01', 'gender' => 'Male',
        ]);
        $archived->delete();

        $csv = "patient_no,first_name,last_name,birth_date,gender\n";
        $csv .= "P-8000001,Revived,Person,1990-01-01,Male\n";

        $this->import($csv)->assertRedirect();

        // Reusing an archived number would collide on the unique index.
        $this->assertSame(1, Patient::withTrashed()->count());
    }

    public function test_unreadable_row_is_skipped_and_the_rest_still_import(): void
    {
        $csv = "first_name,last_name,birth_date,gender\n";
        $csv .= "Good,Row,1990-01-01,Male\n";
        $csv .= "Bad,Row,not-a-date,Male\n";
        $csv .= ",No,First,1992-02-02,Female\n";
        $csv .= "Also,Good,1992-02-02,Female\n";

        $this->import($csv)->assertRedirect();

        $this->assertSame(2, Patient::count());
        $this->assertStringContainsString('unreadable birth date', session('status'));
    }

    public function test_birth_date_formats_and_future_dates(): void
    {
        $csv = "first_name,last_name,birth_date\n";
        $csv .= "Iso,One,1990-01-02\n";
        $csv .= "Slash,Two,13/04/1990\n";
        $csv .= "Dash,Three,05-06-1990\n";
        $csv .= "Future,Four,2999-01-01\n";

        $this->import($csv)->assertRedirect();

        $this->assertSame('1990-01-02', Patient::where('first_name', 'Iso')->sole()->birth_date->toDateString());
        $this->assertSame('1990-04-13', Patient::where('first_name', 'Slash')->sole()->birth_date->toDateString());
        $this->assertSame('1990-06-05', Patient::where('first_name', 'Dash')->sole()->birth_date->toDateString());
        $this->assertNull(Patient::where('first_name', 'Future')->first());
        $this->assertStringContainsString('birth date is in the future', session('status'));
    }

    public function test_gender_and_status_are_normalised(): void
    {
        $csv = "first_name,last_name,birth_date,gender,status\n";
        $csv .= "Lower,Case,1990-01-01,male,inpatient\n";
        $csv .= "Shouty,Case,1990-01-01,FEMALE,discharged\n";
        $csv .= "Unknown,Case,1990-01-01,unknown,unknown\n";

        $this->import($csv)->assertRedirect();

        $lower = Patient::where('first_name', 'Lower')->sole();
        $this->assertSame('Male', $lower->gender);
        $this->assertSame('Inpatient', $lower->status);

        $shouty = Patient::where('first_name', 'Shouty')->sole();
        $this->assertSame('Female', $shouty->gender);
        $this->assertSame('Discharged', $shouty->status);

        $unknown = Patient::where('first_name', 'Unknown')->sole();
        $this->assertSame('Other', $unknown->gender);
        $this->assertSame('Outpatient', $unknown->status);
    }

    public function test_headerless_file_uses_documented_column_order(): void
    {
        $csv = "Ana,,B,1990-01-01,Female\n";

        $this->import($csv)->assertRedirect();

        $patient = Patient::sole();
        $this->assertSame('Ana', $patient->first_name);
        $this->assertNull($patient->middle_name);
        $this->assertSame('B', $patient->last_name);
        $this->assertSame('Female', $patient->gender);
        $this->assertStringStartsWith('P-', $patient->patient_no);
    }

    public function test_headerless_file_may_lead_with_a_patient_number(): void
    {
        $csv = "P-9000001,Cara,,D,1988-08-08,Female\n";

        $this->import($csv)->assertRedirect();

        $patient = Patient::sole();
        $this->assertSame('P-9000001', $patient->patient_no);
        $this->assertSame('Cara', $patient->first_name);
        $this->assertSame('D', $patient->last_name);
        $this->assertSame('1988-08-08', $patient->birth_date->toDateString());
    }

    public function test_header_missing_required_columns_is_reported(): void
    {
        $csv = "first_name,phone\n";
        $csv .= "Ana,09170000001\n";

        $this->import($csv)->assertRedirect()->assertSessionHasErrors('patients_csv');

        $this->assertSame(0, Patient::count());
        $this->assertStringContainsString('last_name', $this->firstError('patients_csv'));
        $this->assertStringContainsString('birth_date', $this->firstError('patients_csv'));
    }

    public function test_bom_and_quoted_delimiters_are_handled(): void
    {
        $csv = "\xEF\xBB\xBFfirst_name,last_name,birth_date,address\n";
        $csv .= "Omar,\"Dela Cruz, Jr.\",1975-07-07,\"12, St. Main\"\n";

        $this->import($csv)->assertRedirect();

        $patient = Patient::sole();
        $this->assertSame('Omar', $patient->first_name);
        $this->assertSame('Dela Cruz, Jr.', $patient->last_name);
        $this->assertSame('12, St. Main', $patient->address);
    }

    public function test_data_row_is_not_mistaken_for_a_header(): void
    {
        // "Status" and "Type"-like values sit next to a real birth date, so
        // the row must be read as data, not swallowed as a header.
        $csv = "Status,Notes,Date of Birth,First Name,Last Name\n";
        $csv .= "Inpatient,status follows,1990-01-01,Real,Header\n";

        $this->import($csv)->assertRedirect();

        $patient = Patient::sole();
        $this->assertSame('Real', $patient->first_name);
        $this->assertSame('Header', $patient->last_name);
        $this->assertSame('Inpatient', $patient->status);
    }

    /**
     * The trigger button is useless unless the modal it targets can actually
     * be shown. A modal nested inside another modal inherits that parent's
     * display:none, so it silently never appears no matter how correct the
     * button, route and controller are.
     */
    public function test_import_modal_is_not_nested_inside_another_modal(): void
    {
        $html = $this->actingAs($this->makeUser('System Administrator'))
            ->get(route('emr.patient-registry'))->assertOk()->getContent();

        $this->assertStringContainsString('data-bs-target="#importPatientsModal"', $html);

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        $modal = $dom->getElementById('importPatientsModal');
        $this->assertNotNull($modal, 'The import modal is missing from the registry page.');

        for ($node = $modal->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
            $this->assertStringNotContainsString(
                'modal',
                $node->getAttribute('class'),
                'Import modal is nested inside #' . $node->getAttribute('id') . ' and could never be shown.'
            );
        }
    }

    public function test_read_only_role_cannot_import(): void
    {
        $csv = "first_name,last_name,birth_date\n";
        $csv .= "Nope,Row,1990-01-01\n";

        $this->import($csv, 'Billing Officer')->assertForbidden();

        $this->assertSame(0, Patient::count());
    }

    public function test_import_is_audited(): void
    {
        $csv = "first_name,last_name,birth_date\n";
        $csv .= "Audit,Row,1990-01-01\n";
        $csv .= "Bad,Row,nope\n";

        $this->import($csv)->assertRedirect();

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'EMR',
            'action' => 'Imported 1 patients from CSV',
        ]);
    }
}
