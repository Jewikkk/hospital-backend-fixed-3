<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Issue #50 Phase 1 — billing financial-integrity regression guards.
 *
 * - finalizeDischarge hard-blocks (422) when outstanding > 0.01 and cannot
 *   be bypassed via direct POST.
 * - Sequential payments cannot push collected money past the invoice total
 *   (overpayment guard inside the locked transaction).
 * - updateInvoice refuses totals below the already-paid amount.
 * - InvoicePolicy denies invoice views to roles without billing access.
 */
class BillingTest extends TestCase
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
            'patient_no' => 'P-TEST-'.uniqid(),
            'first_name' => 'Test',
            'last_name' => 'Patient',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
    }

    private function makeInvoice(Patient $patient, float $total, float $paid = 0.0): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'INV-TEST-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => $total,
            'paid_amount' => $paid,
            'status' => $paid >= $total && $total > 0 ? 'Paid' : 'Unpaid',
        ]);
    }

    private function makeClearance(Patient $patient, ?Admission $admission = null): DischargeClearance
    {
        $clearance = DischargeClearance::create([
            'patient_id' => $patient->id,
            'admission_id' => $admission?->id,
        ]);
        // Ready-for-review state: past the department checklist gate so the
        // outstanding-balance block is what gets exercised.
        $clearance->forceFill(['status' => 'Ready for Discharge', 'progress' => 50])->save();

        return $clearance->refresh();
    }

    public function test_finalize_blocked_with_422_when_outstanding(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-TEST-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now(),
        ]);
        $this->makeInvoice($patient, 1000.00, 200.00);
        $clearance = $this->makeClearance($patient, $admission);

        // Direct POST (no referer/session errors bag) — must still block.
        $response = $this->actingAs($officer)->postJson(
            route('billing.discharge-clearance.finalize', $clearance)
        );

        $response->assertStatus(422);
        $response->assertJsonPath('errors.outstanding.0', fn ($msg) => str_contains($msg, '800.00'));

        // Blocked: progress untouched (not forced to 100) and admission open.
        $this->assertSame(50, (int) $clearance->refresh()->progress);
        $this->assertNotEquals('Discharged', $admission->refresh()->status);
    }

    public function test_finalize_succeeds_when_settled(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-TEST-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now(),
        ]);
        $clearance = $this->makeClearance($patient, $admission);

        // Secure Design: tracked checklist must be Cleared before finalize.
        foreach ($clearance->checklistItems as $item) {
            $this->actingAs($officer)
                ->post(route('billing.discharge-clearance.items.clear', $item))
                ->assertSessionHasNoErrors();
        }

        $response = $this->actingAs($officer)->post(
            route('billing.discharge-clearance.finalize', $clearance)
        );

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertEquals('Ready for Discharge', $clearance->refresh()->status);
        $this->assertSame(100, (int) $clearance->refresh()->progress);
        $this->assertEquals('Discharged', $admission->refresh()->status);
    }

    public function test_store_payment_rejects_overpayment(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);

        $response = $this->actingAs($officer)->post(route('billing.payments.store'), [
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 1000.02,
        ]);

        $response->assertSessionHasErrors('amount_paid');
        $this->assertSame(0, Payment::count());
        $this->assertSame(0.0, (float) $invoice->refresh()->paid_amount);
    }

    public function test_sequential_payments_cannot_exceed_total(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);

        $payload = [
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
        ];

        $this->actingAs($officer)->post(route('billing.payments.store'), $payload + ['amount_paid' => 600.00])
            ->assertSessionHasNoErrors();

        // Only 400 remains — a second 500 payment must be rejected.
        $this->actingAs($officer)->post(route('billing.payments.store'), $payload + ['amount_paid' => 500.00])
            ->assertSessionHasErrors('amount_paid');

        $collected = (float) Payment::where('invoice_id', $invoice->id)
            ->where('status', 'Completed')
            ->sum('amount_paid');
        $this->assertLessThanOrEqual(1000.00, $collected);
        $this->assertSame(600.0, round($collected, 2));
    }

    public function test_update_invoice_rejects_total_below_paid(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00, 600.00);

        $response = $this->actingAs($officer)->put(route('billing.invoices.update', $invoice), [
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'status' => 'Partially Paid',
            'items' => [['description' => 'Discounted service', 'amount' => 500.00]],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertSame(1000.0, (float) $invoice->refresh()->total_amount);
    }

    public function test_physician_cannot_view_invoice(): void
    {
        // Physician has billing=NONE in the role matrix.
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);

        $this->actingAs($physician)
            ->get(route('billing.invoices.show', $invoice))
            ->assertForbidden();
    }

    public function test_billing_officer_can_view_invoice(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);

        $this->actingAs($officer)
            ->get(route('billing.invoices.show', $invoice))
            ->assertOk();
    }
}
