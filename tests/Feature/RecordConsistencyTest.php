<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\LaboratoryResult;
use App\Models\Patient;
use App\Models\PatientFamilyHistory;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cross-page record consistency for the EMR patient-facing pages.
 *
 * Patient List, Admission History, Patient Records, Medical History and
 * Prescriptions all describe the same underlying rows, so a value shown on
 * one page must match the same value everywhere else, and nothing may be
 * presented as recorded data unless it actually came from the database.
 *
 * These tests are deliberately written against rendered output rather than
 * markup, so a fix that changes the layout but not the meaning still passes.
 */
class RecordConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Medical Records Officer'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(array $overrides = []): Patient
    {
        return Patient::create(array_merge([
            'patient_no' => 'P-RC-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'first_name' => 'Consistency',
            'middle_name' => 'Middle',
            'last_name' => 'Probe',
            'birth_date' => '1990-05-05',
            'gender' => 'Female',
            'contact_number' => '09171234567',
            'email' => 'consistency.probe@example.com',
            'address' => '1 Test Street',
            'blood_type' => 'O+',
            'emergency_contact' => '09179876543',
            'status' => 'Inpatient',
        ], $overrides));
    }

    private function makeAdmission(Patient $patient, array $overrides = []): Admission
    {
        return Admission::create(array_merge([
            'admission_no' => 'ADM-RC-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(5)->setTime(9, 0),
            'discharge_date' => now()->setTime(9, 0),
            'admission_type' => 'Elective',
            'diagnosis' => 'Dengue Fever',
            'department' => 'Internal Medicine',
            'room' => '301',
            'bed' => 'A',
            'attending_physician' => 'Dr. Probe',
            'status' => 'Discharged',
        ], $overrides));
    }

    private function makeInvoice(Admission $admission, array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'invoice_no' => 'INV-RC-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'patient_id' => $admission->patient_id,
            'admission_id' => $admission->id,
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000,
            'paid_amount' => 0,
            'status' => 'Unpaid',
        ], $overrides));
    }

    private function makePrescription(Patient $patient, array $overrides = []): Prescription
    {
        return Prescription::create(array_merge([
            'rx_no' => 'RX-RC-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'patient_id' => $patient->id,
            'prescribed_by' => 'Dr. Prescriber',
            'date_prescribed' => now()->toDateString(),
            'priority' => 'Routine',
            'status' => 'Dispensed',
        ], $overrides));
    }

    private function render(string $route, array $params = [], string $role = 'Medical Records Officer'): string
    {
        return $this->actingAs($this->makeUser($role))
            ->get(route($route, $params))
            ->assertOk()
            ->getContent();
    }

    /** Pull a JSON blob the page injected onto window, e.g. window.ahData = {...}; */
    private function injectedJson(string $html, string $global): ?array
    {
        if (! preg_match('/window\.'.preg_quote($global, '/').'\s*=\s*(\{.*?\});/s', $html, $m)) {
            return null;
        }

        $decoded = json_decode($m[1], true);

        return is_array($decoded) ? $decoded : null;
    }

    private function dom(string $html): \DOMDocument
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        return $dom;
    }

    /**
     * Option labels of one <select name="..."> inside a given form.
     *
     * Scoping to both the form and the select matters: the same vocabulary
     * also appears in the add/edit modals, so a page-wide search would pass
     * even when the filter itself is incomplete.
     *
     * @return list<string>
     */
    private function filterOptions(string $html, string $selectName, string $formId): array
    {
        $dom = $this->dom($html);
        $xpath = new \DOMXPath($dom);
        $form = $xpath->query("//*[@id='{$formId}']")->item(0);

        if ($form === null) {
            return [];
        }

        $options = [];
        foreach ($xpath->query('.//select[@name='.json_encode($selectName).']', $form) as $select) {
            foreach ($xpath->query('.//option', $select) as $option) {
                $options[] = trim($option->textContent);
            }
        }

        return $options;
    }

    /** Text of every element carrying a marker class, one entry per match. */
    private function regionTexts(string $html, string $markerClass): array
    {
        $dom = $this->dom($html);
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' {$markerClass} ')]");

        if ($nodes === false) {
            return [];
        }

        $texts = [];
        foreach ($nodes as $node) {
            $texts[] = $node->textContent;
        }

        return $texts;
    }

    /** Text of every element inside the first region matching a marker class. */
    private function regionText(string $html, string $markerClass): string
    {
        return $this->regionTexts($html, $markerClass)[0] ?? '';
    }

    // ---------------------------------------------------------------
    // Phase 1 — nothing fabricated may be presented as recorded data
    // ---------------------------------------------------------------

    public function test_admission_bill_status_comes_from_the_invoice_not_a_hardcoded_paid_pill(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient);
        $this->makeInvoice($admission, ['status' => 'Unpaid']);

        $html = $this->actingAs($user)->get(route('emr.admission-history'))->getContent();

        $this->assertStringContainsString('Bill Status', $html);
        $this->assertStringNotContainsString(
            '<span class="pill pill-green">Paid</span>',
            $html,
            'Bill Status is a hardcoded "Paid" pill with no invoice lookup.'
        );
        $this->assertMatchesRegularExpression(
            '/Bill Status.*?Unpaid/s',
            $html,
            'Bill Status should reflect the actual invoice status.'
        );
    }

    public function test_admission_bill_status_reports_when_no_invoice_exists(): void
    {
        $patient = $this->makePatient();
        $this->makeAdmission($patient);

        $html = $this->render('emr.admission-history');

        $this->assertMatchesRegularExpression(
            '/Bill Status.*?(No invoice|Unpaid|Invoice)/s',
            $html,
            'An admission with no invoice must say so rather than implying payment.'
        );
    }

    public function test_top_diagnosis_breakdown_is_computed_from_the_database(): void
    {
        $patient = $this->makePatient();
        $this->makeAdmission($patient, ['diagnosis' => 'Dengue Fever']);
        $this->makeAdmission($patient, ['diagnosis' => 'Dengue Fever']);
        $this->makeAdmission($patient, ['diagnosis' => 'Asthma']);

        $html = $this->render('emr.admission-history');

        $this->assertStringContainsString('Dengue Fever', $html);
        $this->assertStringNotContainsString('Hypertension', $html, 'Top Diagnosis list is a hardcoded literal.');
        $this->assertStringNotContainsString('32 (20.5%)', $html, 'Top Diagnosis percentages are hardcoded literals.');
    }

    public function test_patient_records_has_no_fabricated_document_attachments(): void
    {
        $patient = $this->makePatient();

        $html = $this->render('emr.patient-records', ['patient' => $patient->id]);

        foreach (['Admission Form.pdf', 'Consent Form.pdf', 'Lab Request Slip.jpg', 'ECG Result.pdf', '245 KB', '180 KB'] as $fabricated) {
            $this->assertStringNotContainsString($fabricated, $html, "Fabricated attachment '{$fabricated}' is still rendered.");
        }
    }

    public function test_pages_do_not_show_fields_that_have_no_backing_column(): void
    {
        $patient = $this->makePatient();
        $records = $this->render('emr.patient-records', ['patient' => $patient->id]);

        // No weight/height/bmi, icd-10 or pharmacy column exists in any migration.
        foreach (['Weight', 'Height', 'BMI', 'ICD-10', 'Pharmacy'] as $label) {
            $this->assertStringNotContainsString(
                ">{$label}<",
                $records,
                "'{$label}' is displayed but has no database column behind it."
            );
        }
    }

    public function test_prescription_preview_has_no_fabricated_instructions_or_notes(): void
    {
        $patient = $this->makePatient();
        $this->makePrescription($patient, ['status' => 'Dispensed']);

        $html = $this->render('emr.prescriptions');

        foreach ([
            'Instructions to Patient',
            'Take as prescribed. Complete the full course',
            'Dispensed at Main Pharmacy',
            'Patient counselled on proper use',
        ] as $fabricated) {
            $this->assertStringNotContainsString($fabricated, $html, "Fabricated prescription text '{$fabricated}' is still rendered.");
        }
    }

    public function test_lab_result_and_normal_range_come_from_laboratory_results(): void
    {
        $patient = $this->makePatient();
        $request = LaboratoryRequest::create([
            'request_no' => 'LAB-RC-0001',
            'patient_id' => $patient->id,
            'test_type' => 'Complete Blood Count',
            'status' => 'Completed',
            'date_requested' => now()->toDateString(),
        ]);
        LaboratoryResult::create([
            'request_id' => $request->id,
            'parameter' => 'Hemoglobin',
            'result' => '14.2 g/dL',
            'reference_range' => '12.0-16.0 g/dL',
            'interpretation' => 'Normal',
        ]);

        $html = $this->render('emr.patient-records', ['patient' => $patient->id]);

        $this->assertStringContainsString('14.2 g/dL', $html, 'The Result column should show the real result value.');
        $this->assertStringContainsString('12.0-16.0 g/dL', $html, 'Normal Range should come from the result record.');
        $this->assertStringNotContainsString(
            'LAB-RC-0001',
            $html,
            'request_no is being displayed in the Result column instead of the result value.'
        );
    }

    public function test_admission_history_sparklines_receive_real_data(): void
    {
        $patient = $this->makePatient();
        $this->makeAdmission($patient, [
            'admission_date' => now(),
            'discharge_date' => null,
            'status' => 'Admitted',
        ]);
        $this->makeAdmission($patient, ['admission_date' => now()->subDays(2)]);

        $html = $this->render('emr.admission-history');
        $data = $this->injectedJson($html, 'ahData');

        $this->assertNotNull($data, 'window.ahData is never defined, so every sparkline falls back to zeros.');
        $this->assertArrayHasKey('sparks', $data);
        $this->assertNotEmpty(array_filter($data['sparks']['totalAdmissions'] ?? []), 'totalAdmissions series is empty.');
        $this->assertNotEmpty($data['labels'] ?? [], 'Admission trend labels are empty.');
        $this->assertNotEmpty($data['trend'] ?? [], 'Admission trend data is empty.');
    }

    public function test_registry_sparklines_receive_real_data(): void
    {
        $patient = $this->makePatient();
        $patient->forceFill(['created_at' => now()])->save();

        $html = $this->render('emr.patient-registry');
        $data = $this->injectedJson($html, 'prChartData');

        $this->assertNotNull($data, 'The registry sparklines are hardcoded arrays in JS, not data.');
        $this->assertSame(1, $data['newPatients'][6] ?? null, "Today's new-patient count should be 1.");
        $this->assertSame(1, $data['totalPatients'][6] ?? null, 'Cumulative total should end at 1.');
    }

    public function test_registry_drops_sparklines_that_cannot_be_reconstructed(): void
    {
        $html = $this->render('emr.patient-registry');

        // patients.status is mutable with no history, so these are not derivable.
        foreach (['activePatientsRegSpark', 'inpatientsRegSpark', 'outpatientsRegSpark', 'dischargedRegSpark'] as $canvas) {
            $this->assertStringNotContainsString($canvas, $html, "{$canvas} implies a history that does not exist.");
        }

        // These two are derivable from created_at, so they must stay.
        $this->assertStringContainsString('totalPatientsRegSpark', $html);
        $this->assertStringContainsString('newPatientsRegSpark', $html);
    }

    // ---------------------------------------------------------------
    // Phase 2 — one field, one meaning, everywhere
    // ---------------------------------------------------------------

    public function test_length_of_stay_column_and_headline_average_use_the_same_formula(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        // Same-day stay = 0 elapsed days; 5-day stay = 5. True average = 2.5.
        $this->makeAdmission($patient, [
            'admission_date' => now()->setTime(8, 0),
            'discharge_date' => now()->setTime(18, 0),
        ]);
        $this->makeAdmission($patient, [
            'admission_date' => now()->subDays(5)->setTime(8, 0),
            'discharge_date' => now()->setTime(8, 0),
        ]);

        $html = $this->actingAs($user)->get(route('emr.admission-history'))->assertOk()->getContent();

        $this->assertStringContainsString('0 days', $html, 'A same-day stay should read 0 days in the table.');

        $this->assertSame(
            1,
            preg_match('/Average Length of Stay<\/p>.*?stat-value">\s*([0-9.]+)\s*days/s', $html, $m),
            'Could not locate the Average Length of Stay value.'
        );
        $this->assertSame(
            '2.5',
            $m[1],
            "The headline average ({$m[1]}) disagrees with the average of the visible column (0 and 5 = 2.5)."
        );
    }

    public function test_admission_status_pill_is_identical_in_both_visit_lists(): void
    {
        $patient = $this->makePatient(['status' => 'Discharged']);
        $admission = $this->makeAdmission($patient, [
            'admission_date' => now(),
            'discharge_date' => null,
            'status' => 'Admitted',
        ]);

        $html = $this->render('emr.patient-records', ['patient' => $patient->id]);
        $this->assertStringContainsString($admission->admission_no, $html);

        // A visit list must label admissions with the admission status. The
        // patient's own status is a different fact and is not a substitute.
        //
        // This used to assert across two lists ("Recent Visits" and "Visit
        // History") because the removed Medical History tab rendered the same
        // admissions a second time. Only one list remains, and it still has to
        // be labelled correctly.
        $lists = $this->regionTexts($html, 'recent-visits-list');
        $this->assertNotEmpty($lists, 'Expected the Recent Visits list.');

        foreach ($lists as $index => $list) {
            $this->assertStringContainsString('Admitted', $list, "Visit list {$index} does not show the admission status.");
            $this->assertStringNotContainsString(
                'Discharged',
                $list,
                "Visit list {$index} relabels an Admitted admission with the patient status."
            );
        }
    }

    public function test_no_page_prints_a_literal_html_entity_as_visible_text(): void
    {
        $patient = $this->makePatient();
        PatientMedication::create([
            'patient_id' => $patient->id,
            'medication' => 'Paracetamol',
            'dosage' => '500mg',
            'frequency' => 'Every 8 hours',
            'start_date' => now()->subDays(3)->toDateString(),
            'end_date' => null,
            'status' => 'Active',
        ]);

        $html = $this->render('emr.patient-records', ['patient' => $patient->id]);

        // {{ '&ndash;' }} is escaped to this and shown to the user as "&ndash;".
        $this->assertStringNotContainsString('&amp;ndash;', $html, 'A literal HTML entity is being printed as text.');
    }

    /**
     * The table partial is also rendered on its own for live search and
     * pagination, so anything it needs must be passed to it explicitly.
     */
    public function test_admission_table_partial_renders_over_ajax(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient);
        $this->makeInvoice($admission, ['status' => 'Partially Paid']);

        $html = $this->actingAs($user)
            ->get(route('emr.admission-history'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($admission->admission_no, $html);
        $this->assertStringContainsString('Partially Paid', $html, 'The AJAX table must carry the same bill status as the full page.');
        $this->assertStringNotContainsString('<!DOCTYPE html>', $html, 'The AJAX branch should return the partial only.');
    }

    /**
     * The same admission date must not change format when the row is clicked.
     * The table cell and the detail panel are reading the same two columns,
     * so a jump from "Jul 10, 2026" to "July 10, 2026" is purely cosmetic
     * drift that makes the two look like different records.
     */
    public function test_admission_date_keeps_one_format_across_table_and_detail_panel(): void
    {
        $patient = $this->makePatient();
        $this->makeAdmission($patient, ['admission_date' => '2026-07-10 09:00:00']);

        $html = $this->render('emr.admission-history');

        $this->assertStringContainsString('Jul 10, 2026', $html, 'The short date format is missing.');
        $this->assertStringNotContainsString(
            'July 10, 2026',
            $html,
            'The long date format is still used somewhere, so the same admission date reads differently in the table and the detail panel.'
        );
    }

    public function test_recent_activity_lists_keep_the_middle_name(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient(['first_name' => 'Juan', 'middle_name' => 'Santos', 'last_name' => 'Dela Cruz']);
        $this->makePrescription($patient, [
            'date_prescribed' => now()->toDateString(),
            'status' => 'Dispensed',
        ]);

        $html = $this->actingAs($user)->get(route('emr.prescriptions'))->assertOk()->getContent();

        // Scoped to the activity strip: the table and preview card load full
        // columns, so a page-wide search would not catch the bad eager load.
        $activities = $this->regionText($html, 'lab-activity-strip');

        $this->assertNotSame('', $activities, 'Could not locate the Recent Prescription Activities strip.');
        $this->assertStringContainsString(
            'Juan Santos Dela Cruz',
            $activities,
            'Recent Activity drops the middle name because the eager load omits that column.'
        );
    }

    public function test_dispensed_prescription_status_is_styled_on_every_surface(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/pages/prescriptions.css'));
        $detailCss = (string) file_get_contents(public_path('assets/css/pages/claim-detail.css'));

        $this->assertStringContainsString(
            '.badge-status.dispensed',
            $css,
            'The JS applies class "dispensed", which has no rule, so the badge renders unstyled.'
        );
        $this->assertStringContainsString(
            '.cd-status-pill.dispensed',
            $detailCss,
            'The prescription detail page derives the class with Str::lower() but has no rule for it.'
        );
    }

    public function test_family_history_notes_are_not_injected_as_a_css_class(): void
    {
        $patient = $this->makePatient();
        PatientFamilyHistory::create([
            'patient_id' => $patient->id,
            'condition' => 'Diabetes',
            'relation' => 'Parent',
            'family_member' => 'Mother',
            'notes' => 'Type 2 since 2015',
        ]);

        $html = $this->render('emr.medical-history', ['patient' => $patient->id]);

        $this->assertStringContainsString('Type 2 since 2015', $html);
        $this->assertStringNotContainsString(
            'mh-pill type 2 since 2015',
            $html,
            'Free-text notes are being interpolated into a class attribute.'
        );
    }

    // ---------------------------------------------------------------
    // Phase 3 — the record on screen must be the record that was asked for
    // ---------------------------------------------------------------

    public function test_unknown_patient_param_does_not_silently_show_a_different_patient(): void
    {
        $user = $this->makeUser();
        $real = $this->makePatient(['first_name' => 'Genuine', 'last_name' => 'Patient']);
        $this->makePatient(['first_name' => 'Other', 'last_name' => 'Person']);

        $this->actingAs($user)->get(route('emr.patient-records', ['patient' => $real->id]))->assertOk();

        // Now ask for an id that does not resolve.
        $this->actingAs($user)
            ->get(route('emr.patient-records', ['patient' => 999999]))
            ->assertNotFound();
    }

    public function test_archived_patient_param_does_not_fall_back_to_a_live_patient(): void
    {
        $user = $this->makeUser();
        $archived = $this->makePatient();
        $this->makePatient(['first_name' => 'Live', 'last_name' => 'Patient']);
        $archived->delete();

        $this->actingAs($user)
            ->get(route('emr.patient-records', ['patient' => $archived->id]))
            ->assertNotFound();
    }

    public function test_prescription_preview_reflects_the_requested_prescription(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $first = $this->makePrescription($patient, ['rx_no' => 'RX-RC-FIRST', 'prescribed_by' => 'Dr. First']);
        $second = $this->makePrescription($patient, ['rx_no' => 'RX-RC-SECOND', 'prescribed_by' => 'Dr. Second']);
        PrescriptionItem::create([
            'prescription_id' => $first->id,
            // Deliberately outside the hardcoded dropdown vocabulary so this
            // string can only appear if the wrong card's items are rendered.
            'medication' => 'ZzUnlistedProbe',
            'dosage' => '1 tablet',
        ]);

        $html = $this->actingAs($user)
            ->get(route('emr.prescriptions', ['preview_rx' => $second->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('RX-RC-SECOND', $html, 'The preview card did not honour preview_rx.');
        $this->assertStringContainsString('Dr. Second', $html);
        $this->assertStringNotContainsString('ZzUnlistedProbe', $html, 'The card shows item data belonging to a different prescription.');
    }

    /**
     * The card is server-rendered, so clicking a row must re-render it from
     * the server. Patching only some of its fields in JS leaves the
     * medications, instructions and physician describing the previously
     * selected prescription, so the card becomes a hybrid of two records.
     */
    /**
     * The table and the card are swapped together in one payload, so a filter
     * or selection change can never leave the card describing a prescription
     * the table is not showing.
     */
    public function test_ajax_response_carries_both_the_table_and_the_matching_card(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $first = $this->makePrescription($patient, ['rx_no' => 'RX-RC-FIRST', 'prescribed_by' => 'Dr. First']);
        $second = $this->makePrescription($patient, ['rx_no' => 'RX-RC-SECOND', 'prescribed_by' => 'Dr. Second']);
        PrescriptionItem::create([
            'prescription_id' => $first->id,
            'medication' => 'ZzUnlistedProbe',
            'dosage' => '1 tablet',
        ]);

        $html = $this->actingAs($user)
            ->get(route('emr.prescriptions', ['preview_rx' => $second->id]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="rxTableWrap"', $html, 'The AJAX payload must include the table block.');
        $this->assertStringContainsString('id="rxPreviewSlot"', $html, 'The AJAX payload must include the preview card block.');
        $this->assertStringContainsString('RX-RC-SECOND', $html);
        $this->assertStringNotContainsString('ZzUnlistedProbe', $html, 'The card shows medications belonging to a different prescription.');
    }

    public function test_prescription_card_is_not_partially_patched_client_side(): void
    {
        $js = (string) file_get_contents(public_path('assets/js/prescriptions.js'));

        $this->assertStringNotContainsString(
            'function updateRxPreview',
            $js,
            'The preview card is patched field-by-field in JS instead of being re-rendered, so it can show a mix of two prescriptions.'
        );
        $this->assertStringNotContainsString(
            'rx_last_selected',
            $js,
            'The selected prescription is restored from localStorage without regard to the active filters, so the card can show a record that is not in the filtered list.'
        );
    }

    // ---------------------------------------------------------------
    // Phase 4 — labels and filters must match the stored vocabulary
    // ---------------------------------------------------------------

    public function test_priority_filter_covers_every_priority_in_the_database(): void
    {
        $patient = $this->makePatient();
        $this->makePrescription($patient, ['priority' => 'Urgent']);

        $html = $this->render('emr.prescriptions');

        $this->assertContains(
            'Urgent',
            $this->filterOptions($html, 'priority', 'rxListFilters'),
            'Urgent prescriptions exist and are styled, but the filter only offers Routine and High.'
        );

        $filtered = $this->actingAs($this->makeUser())
            ->get(route('emr.prescriptions', ['priority' => 'Urgent']))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Urgent', $filtered, 'The priority filter rejects a value stored in the database.');
    }

    public function test_gender_filter_covers_the_other_enum_value(): void
    {
        $this->makePatient(['gender' => 'Other']);

        $html = $this->render('emr.patient-registry');

        $this->assertContains(
            'Other',
            $this->filterOptions($html, 'gender', 'patientListFilters'),
            'The gender filter omits "Other", which is a valid enum value.'
        );
    }

    public function test_discharged_this_month_card_only_counts_this_month(): void
    {
        $patient = $this->makePatient(['status' => 'Discharged']);
        $patient->forceFill(['created_at' => now()->subMonths(6)])->save();

        $html = $this->render('emr.patient-registry');

        $this->assertSame(
            1,
            preg_match('/stat-label">Discharged\s*<span class="stat-label-sub">\(This Month\)<\/span>.*?stat-value">\s*([0-9,]+)/s', $html, $m),
            'Could not locate the Discharged (This Month) value.'
        );
        $this->assertSame(
            '0',
            $m[1],
            "The card is labelled \"This Month\" but shows {$m[1]} for a patient discharged six months ago."
        );
    }
}
