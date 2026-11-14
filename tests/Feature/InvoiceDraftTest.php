<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingSettings;
use App\Services\PatientBalance;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A draft is not money.
 *
 * The invariant under test: an invoice nobody has reviewed must not be
 * receivable. It must be invisible to PatientBalance, to the receivables
 * sums, to the KPI strip, and to the discharge gate - because all of those
 * read `Invoice::` directly, and before this the only thing standing between a
 * half-assembled bill and a patient's balance was a human not typing the wrong
 * number.
 *
 * The counter-invariant matters just as much: finalizing must actually post the
 * bill, or the feature would just be a way to lose revenue.
 */
class InvoiceDraftTest extends TestCase
{
    use RefreshDatabase;

    private function billingUser(string $role = 'Billing Officer'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function patient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-DRAFT-'.uniqid(),
            'first_name' => 'Draft',
            'last_name' => 'Probe',
            'birth_date' => '1980-01-01',
            'gender' => 'Female',
        ]);
    }

    /**
     * Zero VAT, so assertions can compare against the line subtotal directly.
     *
     * The default setting is 12%, and computeInvoiceTotal adds it on top, so a
     * 4200.00 line posts as 4704.00. That is correct behaviour - the test just
     * has to say which it means.
     */
    private function noVat(): void
    {
        Setting::updateOrCreate(['setting_key' => 'default_tax_rate'], ['setting_value' => '0', 'group' => 'billing']);
        BillingSettings::flushCache();
    }

    private function draft(Patient $patient, float $amount = 5000.00): Invoice
    {
        $this->noVat();

        $invoice = Invoice::create([
            'invoice_no' => 'INV-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'total_amount' => $amount,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'paid_amount' => 0,
            'status' => Invoice::STATUS_DRAFT,
            'open_draft_key' => Invoice::draftKey($patient->id, null),
        ]);

        $invoice->items()->create([
            'description' => 'Room & Board',
            'amount' => $amount,
            'source_type' => InvoiceItem::SOURCE_MANUAL,
        ]);

        return $invoice;
    }

    // ---- Exclusion ---------------------------------------------------------

    public function test_a_draft_is_invisible_to_the_patient_balance(): void
    {
        $patient = $this->patient();
        $balance = new PatientBalance;

        $this->assertSame(0.0, $balance->billed($patient->id));
        $this->assertSame(0.0, $balance->outstanding($patient->id));
        $this->assertTrue($balance->isSettled($patient->id));

        $this->draft($patient, 5000.00);

        // Re-read: the draft must not have moved a single peso of state.
        $balance = new PatientBalance;
        $this->assertSame(0.0, $balance->billed($patient->id), 'A draft must not count as billed.');
        $this->assertSame(0.0, $balance->outstanding($patient->id));
    }

    public function test_a_draft_is_invisible_to_every_invoice_sum(): void
    {
        $patient = $this->patient();
        $draft = $this->draft($patient, 5000.00);

        $this->assertSame(0.0, (float) Invoice::sum('total_amount'));
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, Invoice::where('status', Invoice::STATUS_UNPAID)->count());

        // Opting in explicitly is the only way to see it.
        $this->assertSame(1, Invoice::withDrafts()->count());
        $this->assertSame(1, Invoice::drafts()->count());
        $this->assertTrue($draft->refresh()->isDraft());
    }

    public function test_a_draft_never_goes_overdue(): void
    {
        $draft = $this->draft($this->patient(), 5000.00);
        // Backdate it well past the grace period.
        $draft->forceFill([
            'invoice_date' => now()->subMonths(3)->startOfDay(),
            'due_date' => now()->subMonths(2)->startOfDay(),
        ])->save();

        $this->assertFalse($draft->refreshOverdueStatus(), 'refreshOverdueStatus must ignore drafts.');
        $this->assertSame(Invoice::STATUS_DRAFT, $draft->refresh()->status);
    }

    public function test_a_draft_does_not_block_a_discharge(): void
    {
        $patient = $this->patient();
        $admission = Admission::create([
            'admission_no' => 'ADM-DRAFT-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2),
            'admission_type' => 'Emergency',
            'department' => 'Internal Medicine',
        ]);

        $this->draft($patient, 99000.00);

        $user = $this->billingUser();
        $clearance = DischargeClearance::create([
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
        ]);
        foreach ($clearance->checklistItems as $item) {
            $this->actingAs($user)->post(route('billing.discharge-clearance.items.clear', $item->id));
        }

        $this->assertSame('Ready for Review', $clearance->refresh()->status);

        $this->actingAs($user)->post(route('billing.discharge-clearance.finalize', $clearance->id))
            ->assertSessionHasNoErrors();

        $this->assertSame('Ready for Discharge', $clearance->refresh()->status);
    }

    // ---- The no-duplicates guarantee ---------------------------------------

    public function test_the_database_refuses_a_second_draft_for_the_same_stay(): void
    {
        $patient = $this->patient();
        $key = Invoice::draftKey($patient->id, null);

        Invoice::create([
            'invoice_no' => 'INV-A-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 0,
            'status' => Invoice::STATUS_DRAFT,
            'open_draft_key' => $key,
        ]);

        // The uniqueness is enforced by an index, not by application code, so
        // two officers clicking Generate Bill at the same instant cannot both
        // win a check-then-insert race.
        $this->expectException(QueryException::class);

        Invoice::create([
            'invoice_no' => 'INV-B-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 0,
            'status' => Invoice::STATUS_DRAFT,
            'open_draft_key' => $key,
        ]);
    }

    public function test_finalizing_a_draft_frees_the_key_for_the_next_one(): void
    {
        $patient = $this->patient();
        $key = Invoice::draftKey($patient->id, null);

        $first = Invoice::create([
            'invoice_no' => 'INV-1-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 1000,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'status' => Invoice::STATUS_DRAFT,
            'open_draft_key' => $key,
        ]);

        $first->forceFill([
            'status' => Invoice::STATUS_UNPAID,
            'open_draft_key' => null,
            'finalized_at' => now(),
        ])->save();

        // Same key, now free: a later draft for the same stay is allowed.
        $second = Invoice::create([
            'invoice_no' => 'INV-2-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 0,
            'status' => Invoice::STATUS_DRAFT,
            'open_draft_key' => $key,
        ]);

        $this->assertSame(Invoice::STATUS_DRAFT, $second->refresh()->status);
    }

    // ---- Creation is always a draft ---------------------------------------

    public function test_a_new_invoice_is_always_created_as_a_draft(): void
    {
        $patient = $this->patient();

        $this->actingAs($this->billingUser())->post(route('billing.invoices.store'), [
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Room & Board', 'amount' => '1500.00']],
        ])->assertRedirect();

        $invoice = Invoice::withDrafts()->latest('id')->first();

        $this->assertSame(Invoice::STATUS_DRAFT, $invoice->status);
        $this->assertSame(0.0, (float) $invoice->paid_amount);
    }

    public function test_the_create_form_cannot_declare_a_bill_paid(): void
    {
        // It used to offer Paid in the status dropdown, which produced a row
        // that claimed a patient had settled a bill while paid_amount was 0
        // and no payment existed. Status is no longer an input at all.
        $patient = $this->patient();

        $this->actingAs($this->billingUser())->post(route('billing.invoices.store'), [
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'status' => 'Paid',
            'items' => [['description' => 'Room & Board', 'amount' => '1500.00']],
        ])->assertRedirect();

        $invoice = Invoice::withDrafts()->latest('id')->first();

        $this->assertSame(Invoice::STATUS_DRAFT, $invoice->status, 'A hand-picked Paid must be ignored.');
    }

    public function test_a_new_draft_does_not_email_the_patient(): void
    {
        // The old create path sent InvoiceCreated on insert. A draft is not a
        // bill yet, and mailing one out would tell a patient they owe money
        // nobody has approved.
        Setting::updateOrCreate(['setting_key' => 'send_invoice_email'], ['setting_value' => '1', 'group' => 'billing']);
        Setting::updateOrCreate(['setting_key' => 'email_notifications'], ['setting_value' => '1', 'group' => 'notifications']);

        $patient = $this->patient();

        Mail::fake();

        $this->actingAs($this->billingUser())->post(route('billing.invoices.store'), [
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Room & Board', 'amount' => '1500.00']],
        ]);

        Mail::assertNothingSent();
    }

    // ---- Editing -----------------------------------------------------------

    public function test_a_finalized_invoice_cannot_be_edited(): void
    {
        $patient = $this->patient();
        $draft = $this->draft($patient, 5000.00);
        $draft->forceFill([
            'status' => Invoice::STATUS_UNPAID,
            'open_draft_key' => null,
            'finalized_at' => now(),
        ])->save();

        $response = $this->actingAs($this->billingUser())->put(route('billing.invoices.update', $draft->id), [
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Room & Board', 'amount' => '1.00']],
        ]);

        $response->assertSessionHasErrors();
        $this->assertSame(5000.00, (float) $draft->refresh()->total_amount, 'A posted bill must not be rewritable.');
    }

    public function test_a_draft_can_be_adjusted(): void
    {
        $patient = $this->patient();
        $draft = $this->draft($patient, 5000.00);

        $this->actingAs($this->billingUser())->put(route('billing.invoices.update', $draft->id), [
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Room & Board', 'amount' => '4200.00']],
        ])->assertRedirect();

        $draft->refresh();
        $this->assertSame(Invoice::STATUS_DRAFT, $draft->status, 'Adjusting must not finalize a draft.');
        $this->assertSame(4200.00, (float) $draft->total_amount);
    }

    // ---- Finalization ------------------------------------------------------

    public function test_finalizing_posts_the_bill_as_a_receivable(): void
    {
        $patient = $this->patient();
        $draft = $this->draft($patient, 5000.00);

        $this->actingAs($this->billingUser())
            ->post(route('billing.invoices.finalize', $draft->id), [
                'reason' => 'Reviewed against the EMR.',
                'password' => $this->passwordFor($this->billingUser()),
            ])
            ->assertRedirect();

        $draft->refresh();
        $this->assertSame(Invoice::STATUS_UNPAID, $draft->status);
        $this->assertNotNull($draft->finalized_at);
        $this->assertNull($draft->open_draft_key, 'Finalizing must free the draft key.');
        $this->assertSame(5000.00, (float) (new PatientBalance)->outstanding($patient->id));
    }

    public function test_finalizing_requires_a_reason(): void
    {
        $draft = $this->draft($this->patient(), 5000.00);

        $this->actingAs($this->billingUser())
            ->post(route('billing.invoices.finalize', $draft->id), ['password' => 'whatever'])
            ->assertSessionHasErrors('reason');

        $this->assertSame(Invoice::STATUS_DRAFT, $draft->refresh()->status);
    }

    public function test_finalizing_twice_does_not_double_post(): void
    {
        $patient = $this->patient();
        $draft = $this->draft($patient, 5000.00);
        $user = $this->billingUser();

        $this->actingAs($user)->post(route('billing.invoices.finalize', $draft->id), [
            'reason' => 'First pass.',
            'password' => $this->passwordFor($user),
        ])->assertRedirect();

        // The second click must be a no-op, not a second receivable.
        $this->actingAs($user)->post(route('billing.invoices.finalize', $draft->id), [
            'reason' => 'Double submitted.',
            'password' => $this->passwordFor($user),
        ])->assertRedirect();

        $this->assertSame(1, Invoice::count());
        $this->assertSame(5000.00, (float) (new PatientBalance)->outstanding($patient->id));
    }

    public function test_a_wrong_password_does_not_finalize(): void
    {
        $draft = $this->draft($this->patient(), 5000.00);

        $this->actingAs($this->billingUser())
            ->post(route('billing.invoices.finalize', $draft->id), [
                'reason' => 'Attempt.',
                'password' => 'definitely-not-the-password',
            ])
            ->assertSessionHasErrors('step_up');

        $this->assertSame(Invoice::STATUS_DRAFT, $draft->refresh()->status);
    }

    public function test_finalizing_an_empty_draft_is_refused(): void
    {
        $patient = $this->patient();
        $invoice = Invoice::create([
            'invoice_no' => 'INV-EMPTY-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 0,
            'status' => Invoice::STATUS_DRAFT,
            'open_draft_key' => Invoice::draftKey($patient->id, null),
        ]);

        $user = $this->billingUser();

        $this->actingAs($user)->post(route('billing.invoices.finalize', $invoice->id), [
            'reason' => 'Nothing here.',
            'password' => $this->passwordFor($user),
        ]);

        $this->assertSame(Invoice::STATUS_DRAFT, $invoice->refresh()->status);
    }

    public function test_a_physician_cannot_finalize_a_bill(): void
    {
        $draft = $this->draft($this->patient(), 5000.00);
        $physician = User::factory()->create();
        $physician->forceFill(['role' => 'Physician', 'status' => 'Active'])->save();

        $this->actingAs($physician->refresh())
            ->post(route('billing.invoices.finalize', $draft->id), ['reason' => 'Trying.'])
            ->assertForbidden();

        $this->assertSame(Invoice::STATUS_DRAFT, $draft->refresh()->status);
    }

    public function test_finalizing_recomputes_the_total_from_the_lines(): void
    {
        // The lines can be adjusted by hand after generation, so the posted
        // total has to be the sum of what is on the bill - not whatever the
        // generator computed when the draft was first assembled.
        Setting::updateOrCreate(['setting_key' => 'default_tax_rate'], ['setting_value' => '0', 'group' => 'billing']);

        $patient = $this->patient();
        $draft = $this->draft($patient, 5000.00);
        $draft->items()->delete();
        $draft->items()->create(['description' => 'Room & Board (4 days)', 'amount' => 7200.00]);
        $draft->items()->create(['description' => 'Professional Fee', 'amount' => 6500.00]);
        $draft->forceFill(['total_amount' => 99999.00])->save();

        $user = $this->billingUser();

        $this->actingAs($user)->post(route('billing.invoices.finalize', $draft->id), [
            'reason' => 'Recomputed.',
            'password' => $this->passwordFor($user),
        ])->assertRedirect();

        $expected = BillingSettings::computeInvoiceTotal([['amount' => 7200.00], ['amount' => 6500.00]]);

        $this->assertSame($expected['total'], (float) $draft->refresh()->total_amount);
        $this->assertNotSame(99999.00, (float) $draft->refresh()->total_amount);
    }

    private function passwordFor(User $user): string
    {
        // UserFactory hashes exactly this string, and a user with no second
        // factor enrolled falls back to re-entering it for a step-up.
        return 'password';
    }
}
