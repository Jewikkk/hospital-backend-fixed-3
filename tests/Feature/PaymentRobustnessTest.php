<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Payment robustness.
 *
 * Three defects, all of which let the ledger quietly disagree with itself:
 *
 *  - Overdue was a status eleven read sites filtered on (the dashboard tile,
 *    the billing KPI, the receivables chart, the "needs action" list) and
 *    nothing in the application ever set it. The only Overdue row that existed
 *    came straight from the seeder, so those figures were permanently zero
 *    while invoices sat past their due date. A grace-period setting and a
 *    due date were computed and then ignored.
 *
 *  - EnsureIdempotency was attached to every billing POST but read only the
 *    Idempotency-Key *header*. An HTML form cannot set a header, so the
 *    middleware was inert for every form in the app: double-clicking "Record
 *    Payment" charged the patient twice.
 *
 *  - The method dropdown offered GCash, Maya, BDO Bank and PhilHealth.
 *    PhilHealth is a payer, not a method, and naming specific providers made
 *    the ledger read as though the hospital only accepted those.
 */
class PaymentRobustnessTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Cashier / Finance Officer'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-PAY-'.uniqid(),
            'first_name' => 'Paying',
            'last_name' => 'Patient',
            'birth_date' => '1990-03-03',
            'gender' => 'Male',
            'status' => 'Outpatient',
        ]);
    }

    private function makeInvoice(Patient $patient, float $total, float $paid = 0.0, ?string $dueDate = null): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'INV-PAY-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'due_date' => $dueDate,
            'total_amount' => $total,
            'paid_amount' => $paid,
            'status' => $paid >= $total && $total > 0 ? 'Paid' : 'Unpaid',
        ]);
    }

    // ---- Overdue ---------------------------------------------------------

    public function test_a_past_due_invoice_is_flagged_overdue_by_the_command(): void
    {
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 0, now()->subDays(3)->toDateString());

        $this->assertSame('Unpaid', $invoice->status);

        $this->artisan('billing:refresh-overdue')->assertSuccessful();

        $this->assertSame('Overdue', $invoice->fresh()->status);
    }

    public function test_an_invoice_that_is_not_due_yet_is_left_alone(): void
    {
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 0, now()->addDays(10)->toDateString());

        $this->artisan('billing:refresh-overdue')->assertSuccessful();

        $this->assertSame('Unpaid', $invoice->fresh()->status);
    }

    public function test_an_invoice_due_today_is_not_yet_overdue(): void
    {
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 0, now()->toDateString());

        $this->artisan('billing:refresh-overdue')->assertSuccessful();

        $this->assertSame('Unpaid', $invoice->fresh()->status, 'Grace ends the day after the due date, not on it.');
    }

    public function test_an_invoice_with_no_due_date_is_never_overdue(): void
    {
        // "Due upon discharge" invoices have no due date. Marking them all
        // overdue the moment they were raised would be nonsense.
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 0, null);

        $this->artisan('billing:refresh-overdue')->assertSuccessful();

        $this->assertSame('Unpaid', $invoice->fresh()->status);
    }

    public function test_a_settled_invoice_is_not_flagged_overdue(): void
    {
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 5000, now()->subDays(30)->toDateString());
        $invoice->update(['status' => 'Paid']);

        $this->artisan('billing:refresh-overdue')->assertSuccessful();

        $this->assertSame('Paid', $invoice->fresh()->status);
    }

    public function test_running_the_command_twice_changes_nothing_the_second_time(): void
    {
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 0, now()->subDays(3)->toDateString());

        $this->artisan('billing:refresh-overdue')->assertSuccessful();
        $this->artisan('billing:refresh-overdue')
            ->expectsOutputToContain('Flagged 0 invoice(s) as Overdue')
            ->assertSuccessful();

        $this->assertSame('Overdue', $invoice->fresh()->status);
    }

    public function test_paying_a_past_due_invoice_clears_the_overdue_flag(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 0, now()->subDays(3)->toDateString());
        $invoice->refreshOverdueStatus() && $invoice->save();
        $this->assertSame('Overdue', $invoice->fresh()->status);

        $response = $this->actingAs($user)->post(route('billing.payments.store'), [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 5000,
            'status' => 'Completed',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('Paid', $invoice->fresh()->status, 'A paid bill must stop showing as overdue.');
    }

    public function test_a_partially_paid_invoice_stays_overdue(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 0, now()->subDays(3)->toDateString());
        $invoice->refreshOverdueStatus() && $invoice->save();

        $this->actingAs($user)->post(route('billing.payments.store'), [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 2000,
            'status' => 'Completed',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Overdue', $invoice->fresh()->status, 'Money is still owed past the due date.');
    }

    public function test_the_transition_never_overwrites_a_pending_invoice(): void
    {
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000, 0, now()->subDays(3)->toDateString());
        $invoice->update(['status' => 'Pending']);

        $this->artisan('billing:refresh-overdue')->assertSuccessful();

        $this->assertSame('Pending', $invoice->fresh()->status);
    }

    public function test_the_dashboard_overdue_tile_reflects_real_invoices(): void
    {
        $user = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 5000, 0, now()->subDays(3)->toDateString());
        $this->makeInvoice($patient, 7000, 0, now()->addDays(3)->toDateString());

        $this->artisan('billing:refresh-overdue')->assertSuccessful();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('kpi2', fn ($kpi) => $kpi['overdue_count'] === 1);
    }

    // ---- Idempotency -----------------------------------------------------

    public function test_a_double_submitted_payment_form_records_one_payment(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);
        $key = str()->random(32);

        $payload = [
            '_idem_key' => $key,
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Card',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ];

        $this->actingAs($user)->post(route('billing.payments.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('billing.payments.store'), $payload);

        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count(), 'The retry must not take a second payment.');
        $this->assertEquals(1000.0, (float) $invoice->fresh()->paid_amount);
    }

    public function test_a_replayed_submission_says_it_was_ignored(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);
        $key = str()->random(32);

        $payload = [
            '_idem_key' => $key,
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ];

        $this->actingAs($user)->post(route('billing.payments.store'), $payload)->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->post(route('billing.payments.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('status');
    }

    public function test_different_keys_are_treated_as_different_payments(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);

        foreach (range(1, 2) as $ignored) {
            $this->actingAs($user)->post(route('billing.payments.store'), [
                '_idem_key' => str()->random(32),
                'patient_id' => $patient->id,
                'invoice_id' => $invoice->id,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'Cash',
                'amount_paid' => 1000,
                'status' => 'Completed',
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(2, Payment::where('invoice_id', $invoice->id)->count());
    }

    public function test_a_validation_failure_is_not_cached_so_the_user_can_correct_it(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);
        $key = str()->random(32);

        $base = [
            '_idem_key' => $key,
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'status' => 'Completed',
        ];

        // Overpayment is rejected...
        $this->actingAs($user)
            ->post(route('billing.payments.store'), $base + ['amount_paid' => 999999])
            ->assertSessionHasErrors('amount_paid');

        // ...and the same key still works once the amount is corrected.
        $this->actingAs($user)
            ->post(route('billing.payments.store'), $base + ['amount_paid' => 1000])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());
    }

    public function test_a_request_without_a_key_is_still_accepted(): void
    {
        // Header-only clients and any form we have not patched yet must keep
        // working; the key is a protection, not a requirement.
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);

        $this->actingAs($user)->post(route('billing.payments.store'), [
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());
    }

    // ---- Payment methods -------------------------------------------------

    public function test_a_known_method_is_accepted(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);

        $this->actingAs($user)->post(route('billing.payments.store'), [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'E-wallet',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ])->assertSessionHasNoErrors();

        $this->assertSame('E-wallet', Payment::where('invoice_id', $invoice->id)->first()->payment_method);
    }

    public function test_an_insurer_cannot_be_recorded_as_a_payment_method(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);

        $this->actingAs($user)->post(route('billing.payments.store'), [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'PhilHealth',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ])->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Payment::where('invoice_id', $invoice->id)->count());
    }

    public function test_the_insurer_is_recorded_on_the_payer_not_the_method(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);

        $this->actingAs($user)->post(route('billing.payments.store'), [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Bank Transfer',
            'payer' => 'Maxicare',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ])->assertSessionHasNoErrors();

        $payment = Payment::where('invoice_id', $invoice->id)->first();
        $this->assertSame('Bank Transfer', $payment->payment_method);
        $this->assertSame('Maxicare', $payment->payer);
    }

    public function test_any_insurer_name_is_accepted_as_a_payer(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 5000);

        // The payer follows whichever insurer the claim belongs to, so the
        // field cannot be a fixed list.
        $this->actingAs($user)->post(route('billing.payments.store'), [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'payer' => 'A newly configured insurer',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ])->assertSessionHasNoErrors();

        $this->assertSame('A newly configured insurer', Payment::where('invoice_id', $invoice->id)->first()->payer);
    }

    public function test_legacy_method_names_still_render_a_chip(): void
    {
        // Rows written before the list was narrowed are still in the table
        // and must keep a sensible colour and icon.
        $this->assertSame('wallet', Payment::methodChip('GCash')[0]);
        $this->assertSame('wallet', Payment::methodChip('Maya')[0]);
        $this->assertSame('bank', Payment::methodChip('BDO Bank')[0]);
        $this->assertSame('card', Payment::methodChip('Credit Card')[0]);
        $this->assertSame('insurance', Payment::methodChip('PhilHealth')[0]);

        $this->assertSame('cash', Payment::methodChip('Cash')[0]);
        $this->assertSame('card', Payment::methodChip('Card')[0]);
        $this->assertSame('bank', Payment::methodChip('Bank Transfer')[0]);
        $this->assertSame('wallet', Payment::methodChip('E-wallet')[0]);
        $this->assertSame('insurance', Payment::methodChip('Insurance')[0]);
        $this->assertSame('cash', Payment::methodChip(null)[0]);
    }

    // ---- All-open-invoice allocation --------------------------------------

    private function payAcross(User $user, Patient $patient, float $amount, array $extra = [])
    {
        return $this->actingAs($user)->post(route('billing.payments.store'), $extra + [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'apply_to' => 'all_open',
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => $amount,
            'status' => 'Completed',
        ]);
    }

    public function test_one_payment_can_settle_every_open_invoice(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $first = $this->makeInvoice($patient, 3000);
        $second = $this->makeInvoice($patient, 2000);

        $this->payAcross($user, $patient, 5000)->assertSessionHasNoErrors();

        $this->assertSame(3000.0, (float) $first->fresh()->paid_amount);
        $this->assertSame(2000.0, (float) $second->fresh()->paid_amount);
        $this->assertSame('Paid', $first->fresh()->status);
        $this->assertSame('Paid', $second->fresh()->status);
    }

    public function test_each_invoice_gets_its_own_receipt(): void
    {
        // A receipt has to stay linked to the bill it paid, otherwise it
        // cannot be refunded or voided on its own.
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $first = $this->makeInvoice($patient, 3000);
        $second = $this->makeInvoice($patient, 2000);

        $this->payAcross($user, $patient, 5000);

        $this->assertSame(2, Payment::count());
        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            Payment::pluck('invoice_id')->all()
        );
    }

    public function test_allocation_walks_the_invoices_oldest_first(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $older = Invoice::create([
            'invoice_no' => 'INV-OLD-'.uniqid(),
            'patient_id' => $patient->id,
            'invoice_date' => now()->subDays(10)->toDateString(),
            'total_amount' => 3000,
            'status' => 'Unpaid',
        ]);
        $newer = $this->makeInvoice($patient, 2000);

        // Enough for the oldest bill only.
        $this->payAcross($user, $patient, 3000)->assertSessionHasNoErrors();

        $this->assertSame(3000.0, (float) $older->fresh()->paid_amount);
        $this->assertSame(0.0, (float) $newer->fresh()->paid_amount);
        $this->assertSame('Unpaid', $newer->fresh()->status);
    }

    public function test_a_partial_settlement_spread_across_invoices(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $first = $this->makeInvoice($patient, 3000);
        $second = $this->makeInvoice($patient, 2000);

        $this->payAcross($user, $patient, 4000)->assertSessionHasNoErrors();

        $this->assertSame(3000.0, (float) $first->fresh()->paid_amount);
        $this->assertSame(1000.0, (float) $second->fresh()->paid_amount);
        $this->assertSame('Partially Paid', $second->fresh()->status);
    }

    public function test_allocation_cannot_exceed_the_total_outstanding(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 3000);
        $this->makeInvoice($patient, 2000);

        $this->payAcross($user, $patient, 5001)->assertSessionHasErrors('amount_paid');

        $this->assertSame(0, Payment::count());
    }

    public function test_allocation_rejects_an_amount_past_the_combined_total(): void
    {
        // Allocating across open invoices means there is nothing left over by
        // construction, so a rejected amount must not be rounded away.
        // 1000.55 + 0.45 = 1001.00 outstanding in total.
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 1000.55);
        $this->makeInvoice($patient, 0.45);

        $this->payAcross($user, $patient, 1002.00)->assertSessionHasErrors('amount_paid');

        $this->assertSame(0, Payment::count());
    }

    public function test_allocation_spends_every_peso_across_awkward_amounts(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 1000.55);
        $this->makeInvoice($patient, 0.45);

        $this->payAcross($user, $patient, 1001.00)->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(1001.00, (float) Payment::sum('amount_paid'), 0.001);
        $this->assertSame(0.0, (float) (new \App\Services\PatientBalance)->outstanding($patient->id));
    }

    public function test_allocation_ignores_invoices_that_already_settle_up(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 1000, 1000, null); // already paid
        $open = $this->makeInvoice($patient, 2000);

        $this->payAcross($user, $patient, 2000)->assertSessionHasNoErrors();

        $this->assertSame(2.0, (float) $open->fresh()->paid_amount / 1000);
        $this->assertSame(1, Payment::count());
    }

    public function test_allocation_keeps_a_past_due_invoice_in_receivables(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $stale = $this->makeInvoice($patient, 5000, 0, now()->subDays(5)->toDateString());
        $stale->refreshOverdueStatus() && $stale->save();

        $this->payAcross($user, $patient, 2000)->assertSessionHasNoErrors();

        $this->assertSame('Overdue', $stale->fresh()->status, 'Money is still owed past the due date.');
    }

    public function test_allocation_rejects_a_patient_with_nothing_open(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $this->payAcross($user, $patient, 1000)->assertSessionHasErrors('amount_paid');

        $this->assertSame(0, Payment::count());
    }

    public function test_a_pending_all_open_payment_is_parked_until_it_is_completed(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 3000);

        $this->payAcross($user, $patient, 3000, ['status' => 'Pending'])->assertSessionHasNoErrors();

        $payment = Payment::first();
        $this->assertSame('Pending', $payment->status);
        $this->assertNull($payment->invoice_id, 'Unconfirmed money is not allocated to a bill yet.');
        $this->assertSame(0.0, (float) $invoice->fresh()->paid_amount, 'A pending receipt is not money collected.');
    }

    public function test_allocation_does_not_touch_another_patients_invoices(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $bystander = $this->makePatient();
        $mine = $this->makeInvoice($patient, 3000);
        $theirs = $this->makeInvoice($bystander, 9000);

        $this->payAcross($user, $patient, 3000)->assertSessionHasNoErrors();

        $this->assertSame(3000.0, (float) $mine->fresh()->paid_amount);
        $this->assertSame(0.0, (float) $theirs->fresh()->paid_amount);
    }

    public function test_the_invoice_picker_is_still_honoured_when_a_single_invoice_is_chosen(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $first = $this->makeInvoice($patient, 3000);
        $second = $this->makeInvoice($patient, 2000);

        $this->actingAs($user)->post(route('billing.payments.store'), [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'apply_to' => 'selected',
            'invoice_id' => $second->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 2000,
            'status' => 'Completed',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0.0, (float) $first->fresh()->paid_amount);
        $this->assertSame(2000.0, (float) $second->fresh()->paid_amount);
    }

    public function test_the_invoice_picker_still_rejects_another_patients_invoice(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $bystander = $this->makePatient();
        $theirs = $this->makeInvoice($bystander, 2000);

        $this->actingAs($user)->post(route('billing.payments.store'), [
            '_idem_key' => str()->random(32),
            'patient_id' => $patient->id,
            'apply_to' => 'selected',
            'invoice_id' => $theirs->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 1000,
            'status' => 'Completed',
        ])->assertSessionHasErrors('invoice_id');

        $this->assertSame(0, Payment::count());
    }
}
