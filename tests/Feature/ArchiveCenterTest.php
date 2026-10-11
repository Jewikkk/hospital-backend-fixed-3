<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\ArchiveEvent;
use App\Models\Claim;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\ScheduledReport;
use App\Models\ServiceCatalog;
use App\Models\User;
use App\Services\BillGenerator;
use App\Services\ChargeCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Archive Center: one read-only hub, module-specific eligibility.
 *
 * - Center lists archived rows per visible module with reasons; old
 *   per-module archive routes redirect to it.
 * - Every archive/restore needs a reason; eligibility is enforced
 *   server-side (patients with active stays/balances, live claims,
 *   active schedules, sole-current drafts).
 * - Claims archive through soft deletes; archiving an approved claim
 *   voids its credits so it cannot keep reducing the balance.
 */
class ArchiveCenterTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-AC-'.uniqid(),
            'first_name' => 'Archive',
            'last_name' => 'Center',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
    }

    private function makeAdmission(Patient $patient): Admission
    {
        return Admission::create([
            'admission_no' => 'ADM-AC-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2)->setTime(9, 0),
            'discharge_date' => null,
            'admission_type' => 'Emergency',
            'department' => 'Surgery',
            'status' => 'Admitted',
        ]);
    }

    private function priceList(): void
    {
        ChargeCatalog::flush();
        ServiceCatalog::create(['code' => 'ROOM', 'name' => 'Room & Board', 'category' => ServiceCatalog::CATEGORY_ROOM, 'unit' => 'day', 'price' => 1000.00, 'department' => 'Surgery']);
        ServiceCatalog::create(['code' => 'PF', 'name' => 'Professional Fee', 'category' => ServiceCatalog::CATEGORY_PROFESSIONAL, 'unit' => 'procedure', 'price' => 2000.00, 'department' => 'Surgery']);
        ServiceCatalog::create(['code' => 'CBC', 'name' => 'CBC', 'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test', 'price' => 500.00]);
    }

    private function makeClaim(Patient $patient, string $status = 'Rejected'): Claim
    {
        return Claim::create([
            'claim_no' => 'CLM-AC-'.uniqid(),
            'patient_id' => $patient->id,
            'insurance_provider' => 'PhilHealth',
            'date_filed' => now()->toDateString(),
            'status' => $status,
        ]);
    }

    // ---- Center access -----------------------------------------------------

    public function test_center_needs_a_module_and_lists_reasons(): void
    {
        $this->get(route('archive.center'))->assertRedirect('/login');

        $unassigned = $this->makeUser('Unassigned');
        $this->actingAs($unassigned)->get(route('archive.center'))->assertForbidden();

        $admin = $this->makeUser('System Administrator');
        $patient = $this->makePatient();
        $this->actingAs($admin)->post(route('emr.patients.archive', $patient), ['reason' => 'Duplicate test record']);

        $page = $this->actingAs($admin)->get(route('archive.center'))->assertOk();
        $page->assertSee('Archive Center', false);
        $page->assertSee($patient->patient_no, false);
        $page->assertSee('Duplicate test record', false);
        $page->assertSee('Total Archived', false);
        $page->assertSee('Restored This Month', false);
    }

    public function test_center_module_filter_search_and_status(): void
    {
        $admin = $this->makeUser('System Administrator');
        $patient = $this->makePatient();
        $this->actingAs($admin)->post(route('emr.patients.archive', $patient), ['reason' => 'Duplicate test record']);

        $filtered = $this->actingAs($admin)
            ->get(route('archive.center', ['module' => 'emrs', 'search' => $patient->patient_no]))
            ->assertOk();
        $filtered->assertSee($patient->patient_no, false);

        $miss = $this->actingAs($admin)
            ->get(route('archive.center', ['module' => 'emrs', 'search' => 'NO-SUCH-RECORD']))
            ->assertOk();
        $miss->assertSee('No archived records found.', false);

        // Other modules see none of the patient.
        $claimsView = $this->actingAs($admin)
            ->get(route('archive.center', ['module' => 'hics']))
            ->assertOk();
        $claimsView->assertSee('No archived records found.', false);
    }

    // ---- Patients: blocks + restricted override -----------------------------

    public function test_patient_with_active_admission_blocked_for_ordinary_role_but_overridable_by_admin(): void
    {
        $physician = $this->makeUser('Physician');
        $admin = $this->makeUser('System Administrator');
        $patient = $this->makePatient();
        $this->makeAdmission($patient);

        $this->actingAs($physician)
            ->post(route('emr.patients.archive', $patient), ['reason' => 'Trying anyway'])
            ->assertSessionHasErrors('archive');
        $this->assertNull($patient->fresh()->deleted_at);

        // Ordinary role cannot override either.
        $this->actingAs($physician)
            ->post(route('emr.patients.archive', $patient), ['reason' => 'Trying anyway', 'override' => true])
            ->assertSessionHasErrors('archive');
        $this->assertNull($patient->fresh()->deleted_at);

        // Restricted exception: admin + explicit override + reason.
        $this->actingAs($admin)
            ->post(route('emr.patients.archive', $patient), ['reason' => 'Policy exception 42', 'override' => true])
            ->assertSessionHasNoErrors();
        $this->assertSoftDeleted('patients', ['id' => $patient->id]);
        $this->assertDatabaseHas('archive_events', [
            'record_type' => 'patient',
            'record_id' => $patient->id,
            'action' => 'archive',
            'reason' => 'Policy exception 42',
        ]);
    }

    public function test_patient_with_outstanding_balance_blocked(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient();
        Invoice::create([
            'invoice_no' => 'INV-AC-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Surgery',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000.00,
            'paid_amount' => 0,
            'status' => 'Unpaid',
        ]);

        $this->actingAs($physician)
            ->post(route('emr.patients.archive', $patient), ['reason' => 'Trying anyway'])
            ->assertSessionHasErrors('archive');
        $this->assertNull($patient->fresh()->deleted_at);
    }

    // ---- Claims -------------------------------------------------------------

    public function test_live_claim_cannot_archive_but_rejected_can(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $admin = $this->makeUser('System Administrator');
        $patient = $this->makePatient();
        $pending = $this->makeClaim($patient, 'Pending');

        $this->actingAs($officer)
            ->post(route('claims.archive', $pending), ['reason' => 'Trying anyway'])
            ->assertSessionHasErrors('archive');
        $this->assertNull($pending->fresh()->deleted_at);

        $rejected = $this->makeClaim($patient, 'Rejected');
        $this->actingAs($officer)
            ->post(route('claims.archive', $rejected), ['reason' => 'Duplicate claim entry'])
            ->assertRedirect(route('archive.center', ['module' => 'hics']));
        $this->assertSoftDeleted('claims', ['id' => $rejected->id]);

        // Archived claims leave the pending list and appear in the Center.
        $this->assertNull(Claim::find($rejected->id));
        $center = $this->actingAs($admin)->get(route('archive.center', ['module' => 'hics']))->assertOk();
        $center->assertSee($rejected->claim_no, false);
        $center->assertSee('Duplicate claim entry', false);

        // Restore needs a reason and brings the claim back.
        $this->actingAs($officer)
            ->post(route('claims.restore', $rejected), ['reason' => 'Needed again'])
            ->assertSessionHasNoErrors();
        $this->assertNull($rejected->fresh()->deleted_at);
        $this->assertDatabaseHas('archive_events', [
            'record_type' => 'claim',
            'record_id' => $rejected->id,
            'action' => 'restore',
        ]);
    }

    // ---- Drafts: superseded only ---------------------------------------------

    public function test_sole_current_draft_cannot_be_discarded(): void
    {
        $this->priceList();
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient);

        $result = app(BillGenerator::class)->ensureDraft($patient, $admission->fresh());
        $draft = $result['invoice'];
        $this->assertNotNull($draft);

        $this->actingAs($officer)
            ->post(route('billing.invoices.discard', $draft), ['reason' => 'Trying anyway'])
            ->assertSessionHasErrors('draft');
        $this->assertNull($draft->fresh()->deleted_at);
        $this->assertNotNull($draft->fresh()->open_draft_key);
    }

    public function test_stale_draft_can_be_discarded_and_frees_the_key(): void
    {
        $this->priceList();
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient);

        $draft = app(BillGenerator::class)->ensureDraft($patient, $admission->fresh())['invoice'];

        // New chart activity makes the draft stale (superseded).
        LaboratoryRequest::create([
            'request_no' => 'LAB-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'test_type' => 'CBC',
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => 'Released',
            'date_requested' => now()->subDay(),
        ]);

        $this->actingAs($officer)
            ->post(route('billing.invoices.discard', $draft), ['reason' => 'Superseded draft'])
            ->assertSessionHasNoErrors();

        $trashed = $draft->fresh();
        $this->assertSoftDeleted('invoices', ['id' => $draft->id]);
        $this->assertNull($trashed->open_draft_key);
        $this->assertDatabaseHas('archive_events', [
            'record_type' => 'draft',
            'record_id' => $draft->id,
            'action' => 'discard',
        ]);

        // A fresh draft can be generated for the stay again.
        $again = app(BillGenerator::class)->ensureDraft($patient, $admission->fresh());
        $this->assertTrue($again['created']);
    }

    public function test_finalized_invoice_cannot_be_discarded(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = Invoice::create([
            'invoice_no' => 'INV-AC-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Surgery',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000.00,
            'paid_amount' => 0,
            'status' => 'Unpaid',
        ]);

        $this->actingAs($officer)
            ->post(route('billing.invoices.discard', $invoice), ['reason' => 'Trying anyway'])
            ->assertSessionHasErrors('draft');
        $this->assertNull($invoice->fresh()->deleted_at);
    }

    // ---- Schedules + events ---------------------------------------------------

    public function test_schedule_restore_requires_reason_and_events_accumulate(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $schedule = ScheduledReport::create([
            'report_name' => 'Center probe schedule',
            'frequency' => 'weekly',
            'next_run' => now()->addWeek()->toDateString(),
            'status' => 'Paused',
        ]);

        $this->actingAs($analyst)->post(route('analytics.reports.schedule.archive', $schedule), ['reason' => 'Superseded export']);
        $this->actingAs($analyst)
            ->post(route('analytics.reports.schedule.restore', $schedule))
            ->assertSessionHasErrors('reason');
        $this->assertNotNull($schedule->fresh()->deleted_at);

        $this->actingAs($analyst)
            ->post(route('analytics.reports.schedule.restore', $schedule), ['reason' => 'Needed again'])
            ->assertSessionHasNoErrors();
        $this->assertNull($schedule->fresh()->deleted_at);

        // History is append-only: archive + restore both preserved.
        $this->assertSame(2, ArchiveEvent::where('record_type', 'schedule')->where('record_id', $schedule->id)->count());
    }
}
