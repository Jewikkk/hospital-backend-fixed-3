<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Patient Records used to carry a Medical History tab that duplicated the
 * standalone medical-history page: one dataset rendered twice, with the
 * columns drifting between the two (4 vs 5 for conditions, 3 vs 4 for
 * allergies) and a Family History header reading "Status" over a cell of
 * free-text notes.
 *
 * The tab is gone; the standalone page keeps the write paths. These assert
 * the duplicate is really gone rather than merely hidden, and that the
 * page the links point at still works.
 */
class MedicalHistoryTabRemovalTest extends TestCase
{
    use RefreshDatabase;

    private function recordsHtml(): string
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Physician', 'status' => 'Active'])->save();

        $patient = Patient::create([
            'patient_no' => 'P-MH-'.uniqid(),
            'first_name' => 'History',
            'last_name' => 'Probe',
            'birth_date' => '1988-04-12',
            'gender' => 'Female',
        ]);

        return $this->actingAs($user->refresh())
            ->get(route('emr.patient-records', ['patient' => $patient->id]))
            ->assertOk()
            ->getContent();
    }

    public function test_patient_records_has_no_medical_history_tab(): void
    {
        $html = $this->recordsHtml();

        $this->assertStringNotContainsString('data-tab="medical-history"', $html);
    }

    public function test_patient_records_has_no_orphaned_medical_history_panel(): void
    {
        $html = $this->recordsHtml();

        $this->assertStringNotContainsString('panel-medical-history', $html);
    }

    public function test_no_link_on_patient_records_targets_the_removed_tab(): void
    {
        $html = $this->recordsHtml();

        $this->assertStringNotContainsString('data-goto-tab="medical-history"', $html);
    }

    public function test_the_standalone_medical_history_page_is_still_the_destination(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Physician', 'status' => 'Active'])->save();

        $patient = Patient::create([
            'patient_no' => 'P-MH2-'.uniqid(),
            'first_name' => 'Standalone',
            'last_name' => 'Probe',
            'birth_date' => '1975-11-30',
            'gender' => 'Male',
        ]);

        // The page the retargeted links now point at must still render, with
        // the sections the removed panel used to duplicate.
        $this->actingAs($user->refresh())
            ->get(route('emr.medical-history', ['patient' => $patient->id]))
            ->assertOk()
            ->assertSee('Chronic Conditions', false);
    }

    public function test_every_remaining_tab_still_has_a_matching_panel(): void
    {
        $html = $this->recordsHtml();

        preg_match_all('/data-tab="([^"]+)"/', $html, $tabs);
        preg_match_all('/id="panel-([^"]+)"/', $html, $panels);

        $this->assertNotEmpty($tabs[1]);

        foreach ($tabs[1] as $tab) {
            $this->assertContains(
                $tab,
                $panels[1],
                "Tab '{$tab}' has no matching panel, so clicking it shows nothing."
            );
        }

        foreach ($panels[1] as $panel) {
            $this->assertContains(
                $panel,
                $tabs[1],
                "Panel '{$panel}' has no matching tab, so it is unreachable."
            );
        }
    }

    public function test_the_removed_panel_did_not_take_the_overview_data_with_it(): void
    {
        // Conditions, allergies and medications also appear in Overview and the
        // Diagnosis tab. Removing the duplicate tab must not remove the data.
        $html = $this->recordsHtml();

        $this->assertStringContainsString('panel-overview', $html);
        $this->assertStringContainsString('panel-diagnosis', $html);
        $this->assertStringContainsString('panel-medications', $html);
    }
}