<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\DischargeChecklistItem;
use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Discharge clearance safety.
 *
 * The page used to render a detail panel and a header "Finalize" button that
 * both acted on $clearances->first() while the panel displayed whichever row
 * the user had clicked — so reading one patient's details and pressing
 * Finalize could discharge a different one. Row clicks only toggled a CSS
 * class, so nothing ever corrected it.
 *
 * These tests pin the panel to the selected record, keep Finalize in one
 * unambiguous place, and lock in the void/balance behaviour that an earlier
 * audit reported backwards (voided invoices drop out of the balance via
 * Eloquent's default SoftDeletes scope, so they must not block discharge).
 */
class BillingSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Billing Officer'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(string $first = 'Alpha', string $last = 'One'): Patient
    {
        return Patient::create([
            'patient_no' => 'P-SAFE-'.uniqid(),
            'first_name' => $first,
            'last_name' => $last,
            'birth_date' => '1985-04-04',
            'gender' => 'Male',
            'status' => 'Inpatient',
        ]);
    }

    private function makeAdmission(Patient $patient, string $no): Admission
    {
        return Admission::create([
            'admission_no' => $no,
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2),
            'status' => 'Admitted',
        ]);
    }

    private function makeInvoice(Patient $patient, float $total, float $paid = 0.0): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'INV-SAFE-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => $total,
            'paid_amount' => $paid,
            'status' => $paid >= $total && $total > 0 ? 'Paid' : 'Unpaid',
        ]);
    }

    private function makeClearance(Patient $patient, Admission $admission, string $status = 'Ready for Review'): DischargeClearance
    {
        $clearance = DischargeClearance::create([
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);
        $clearance->forceFill(['status' => $status, 'progress' => 0])->save();

        return $clearance->refresh();
    }

    private function clearAllItems(DischargeClearance $clearance): void
    {
        foreach (DischargeChecklistItem::TYPES as $type) {
            $item = DischargeChecklistItem::firstOrCreate(
                ['clearance_id' => $clearance->id, 'type' => $type],
                ['status' => DischargeChecklistItem::STATUS_PENDING]
            );
            $item->update([
                'status' => DischargeChecklistItem::STATUS_CLEARED,
                'cleared_by' => 'Test',
                'cleared_at' => now(),
            ]);
        }
    }

    private function firstErrorKey(): string
    {
        $errors = session('errors');
        $bag = is_array($errors)
            ? ($errors['default']['messages'] ?? [])
            : $errors->getBag('default')->toArray();

        return implode(',', array_keys($bag));
    }

    /**
     * @return array{0: \DOMXPath, 1: \DOMDocument}
     */
    private function xpath(string $html): array
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        return [new \DOMXPath($dom), $dom];
    }

    /** Action URLs of every form inside an element id. */
    private function formActionsIn(string $html, string $elementId, string $needle = ''): array
    {
        [$xpath] = $this->xpath($html);

        $query = "//*[@id='{$elementId}']//form";
        if ($needle !== '') {
            $query .= "[contains(@action, '{$needle}')]";
        }

        $actions = [];
        foreach ($xpath->query($query) as $form) {
            $actions[] = $form->getAttribute('action');
        }

        return $actions;
    }

    // ---------------------------------------------------------------
    // A1 — the panel must describe the selected patient
    // ---------------------------------------------------------------

    public function test_panel_finalize_targets_the_selected_clearance_not_the_first(): void
    {
        $user = $this->makeUser();
        $alpha = $this->makePatient('Alpha', 'One');
        $beta = $this->makePatient('Bravo', 'Two');
        $first = $this->makeClearance($alpha, $this->makeAdmission($alpha, 'ADM-SAFE-1'));
        $this->makeClearance($beta, $this->makeAdmission($beta, 'ADM-SAFE-2'));

        // Without an explicit selection the panel falls back to the first row
        // on the page, which is a different patient than the one requested.
        $html = $this->actingAs($user)
            ->get(route('billing.discharge-clearance', ['clearance_id' => $first->id]))
            ->assertOk()
            ->getContent();

        // The table legitimately lists every patient, so both assertions are
        // scoped to the detail panel via the DOM.
        [$xpath] = $this->xpath($html);

        $panelName = $xpath->query("//*[@id='dcPanelSlot']//h6")->item(0);
        $this->assertNotNull($panelName, 'The detail panel should be rendered.');
        $this->assertSame(
            'Alpha One',
            trim($panelName->textContent),
            'The panel must show the selected patient, not whichever row is first.'
        );

        $this->assertSame(
            [route('billing.discharge-clearance.finalize', $first)],
            $this->formActionsIn($html, 'dcPanelSlot', '/finalize'),
            'The panel Finalize form must post to the selected clearance, and to no other.'
        );
    }

    public function test_finalizing_from_the_panel_discharges_the_selected_patient(): void
    {
        $user = $this->makeUser();
        $alpha = $this->makePatient('Alpha', 'One');
        $beta = $this->makePatient('Bravo', 'Two');

        $alphaAdmission = $this->makeAdmission($alpha, 'ADM-SAFE-A');
        $betaAdmission = $this->makeAdmission($beta, 'ADM-SAFE-B');
        $this->makeAdmission($alpha, 'ADM-SAFE-A2');

        $alphaClearance = $this->makeClearance($alpha, $alphaAdmission);
        $this->makeClearance($beta, $betaAdmission);

        $this->makeInvoice($alpha, 1000, 1000);
        $this->makeInvoice($beta, 1000, 1000);
        $this->clearAllItems($alphaClearance);

        $this->actingAs($user)
            ->post(route('billing.discharge-clearance.finalize', $alphaClearance))
            ->assertRedirect();

        $this->assertSame(
            'Ready for Discharge',
            $alphaClearance->refresh()->status,
            'The selected patient should be discharged.'
        );
        $this->assertNotSame(
            'Ready for Discharge',
            DischargeClearance::where('patient_id', $beta->id)->first()->status,
            'A different patient must not be discharged by finalizing someone else.'
        );
    }

    public function test_header_no_longer_carries_a_finalize_button(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'ADM-SAFE-H');
        $this->makeClearance($patient, $admission);

        $html = $this->actingAs($user)->get(route('billing.discharge-clearance'))->assertOk()->getContent();

        // The header action row had its own Finalize form bound to
        // $clearances->first(), duplicating the panel's and disagreeing with
        // whatever row was selected. Finalize is now the panel's job only.
        [$xpath] = $this->xpath($html);

        $headerFinalize = $xpath->query(
            "//div[contains(concat(' ', normalize-space(@class), ' '), ' dc-header-actions ')]//form[contains(@action, 'discharge-clearance/finalize')]"
        );
        $this->assertSame(
            0,
            $headerFinalize->length,
            'The header must not contain a Finalize form; it duplicated the panel and could target a different patient.'
        );

        $this->assertCount(
            1,
            $this->formActionsIn($html, 'dcPanelSlot', '/finalize'),
            'Exactly one Finalize form should exist in the page, inside the detail panel.'
        );
    }

    // ---------------------------------------------------------------
    // A4 — a voided invoice must NOT block discharge
    // ---------------------------------------------------------------

    public function test_voided_invoice_does_not_block_discharge(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'ADM-SAFE-V');
        $clearance = $this->makeClearance($patient, $admission);
        $this->clearAllItems($clearance);

        // An invoice that is voided (soft-deleted) must drop out of the
        // balance. Invoice uses SoftDeletes and patientOutstanding() has no
        // withTrashed(), so this already worked — an earlier audit claimed
        // the opposite and proposed adding withTrashed(), which would have
        // re-introduced the block this test guards.
        $voided = $this->makeInvoice($patient, 5000, 0);
        $voided->delete();

        $this->actingAs($user)
            ->post(route('billing.discharge-clearance.finalize', $clearance))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Ready for Discharge', $clearance->refresh()->status);
    }

    public function test_unpaid_invoice_still_blocks_discharge(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'ADM-SAFE-U');
        $clearance = $this->makeClearance($patient, $admission);
        $this->clearAllItems($clearance);
        $this->makeInvoice($patient, 5000, 0);

        $this->actingAs($user)
            ->post(route('billing.discharge-clearance.finalize', $clearance))
            ->assertRedirect()
            ->assertSessionHasErrors('outstanding');

        $this->assertNotSame('Ready for Discharge', $clearance->refresh()->status);
    }

    // ---------------------------------------------------------------
    // A5 — a blocked reason must be reported against the right field
    // ---------------------------------------------------------------

    public function test_pending_checklist_block_is_reported_as_a_checklist_problem_not_a_balance_problem(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'ADM-SAFE-C');
        $clearance = $this->makeClearance($patient, $admission, 'Ready for Review');

        $this->makeInvoice($patient, 1000, 1000);
        // Checklist deliberately left pending.

        $this->actingAs($user)
            ->post(route('billing.discharge-clearance.finalize', $clearance))
            ->assertRedirect();

        $this->assertStringContainsString(
            'checklist',
            $this->firstErrorKey(),
            'A pending-checklist block was mislabelled as an outstanding balance.'
        );
    }

    // ---------------------------------------------------------------
    // A2 / A3 / A6 — nothing fabricated may be presented as recorded
    // ---------------------------------------------------------------

    public function test_page_contains_no_fabricated_clearance_data(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'ADM-SAFE-F');
        $this->makeClearance($patient, $admission);

        $html = $this->actingAs($user)->get(route('billing.discharge-clearance'))->assertOk()->getContent();

        $fabricated = [
            'Approved at 09:05 AM',            // static checklist timestamp
            'Maxicare Approved',               // static checklist insurer
            '100% coverage',                   // static checklist coverage
            'TRANS CORE',                      // static system
            'AI Discharge Recommendation',     // fabricated AI block
            'Readmission risk score',          // fabricated score
            '(Private)',                       // hardcoded room type
            '10:00 AM',                        // hardcoded discharge time
            'of 8 items pending',              // stale 8-item progress math
            'Automatically verify all',        // overclaimed automation
        ];

        foreach ($fabricated as $needle) {
            $this->assertStringNotContainsString($needle, $html, "'{$needle}' is fabricated data still being rendered.");
        }
    }

    public function test_progress_note_counts_real_tracked_items(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'ADM-SAFE-P');
        $clearance = $this->makeClearance($patient, $admission);

        $html = $this->actingAs($user)->get(route('billing.discharge-clearance'))->assertOk()->getContent();

        $this->assertStringContainsString(
            count(DischargeChecklistItem::TYPES).' of '.count(DischargeChecklistItem::TYPES).' items pending',
            $html,
            'The progress note must count the four tracked items, not the removed static eight.'
        );
        $this->assertNotNull($clearance->refresh());
    }

    // ---------------------------------------------------------------
    // A7 — Notify Patient only after the discharge is actually complete
    // ---------------------------------------------------------------

    public function test_notify_patient_is_hidden_until_the_clearance_is_finalized(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'ADM-SAFE-N');
        $clearance = $this->makeClearance($patient, $admission, 'Waiting Billing');
        $notifyUrl = route('billing.discharge-clearance.notify', $clearance);

        $html = $this->actingAs($user)->get(route('billing.discharge-clearance'))->assertOk()->getContent();

        $this->assertStringNotContainsString(
            $notifyUrl,
            $html,
            'Notify Patient must not be offered while the clearance is still Waiting Billing.'
        );

        // Move it past the status gate, settle it, then finalize.
        $clearance->forceFill(['status' => 'Ready for Review'])->save();
        $this->clearAllItems($clearance);
        $this->makeInvoice($patient, 500, 500);
        $this->actingAs($user)->post(route('billing.discharge-clearance.finalize', $clearance))->assertRedirect();
        $this->assertSame('Ready for Discharge', $clearance->refresh()->status);

        $after = $this->actingAs($user)->get(route('billing.discharge-clearance'))->assertOk()->getContent();
        $this->assertStringContainsString($notifyUrl, $after, 'Notify Patient should be offered once discharged.');
    }
}
