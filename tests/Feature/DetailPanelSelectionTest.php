<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The billing detail panels used to be fed by "$rows->first()". Clicking a row
 * only toggled a CSS class, so the panel kept describing the first row while
 * another row looked picked - and the panel is what carries the Void and Refund
 * forms. Highlighting invoice B while the Void button still pointed at invoice A
 * is a way to void the wrong invoice.
 *
 * These guards pin the fix: the panel follows an explicit selection, the table
 * and panel travel in one payload so they cannot disagree, and the privileged
 * forms bind to the selected record.
 */
class DetailPanelSelectionTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, ?string $department = null, ?string $name = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(array_filter([
            'role' => $role,
            'status' => 'Active',
            'department' => $department,
            'name' => $name,
        ], fn ($v) => $v !== null))->save();

        return $user->refresh();
    }

    private function makePatient(string $suffix = 'A'): Patient
    {
        return Patient::create([
            'patient_no' => 'P-DPS-'.strtoupper($suffix).'-'.uniqid(),
            'first_name' => 'Panel',
            'last_name' => $suffix,
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
    }

    private function makeInvoice(Patient $patient, float $total, string $status = 'Unpaid', string $department = 'Cardiology'): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'INV-DPS-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => $department,
            'invoice_date' => now()->toDateString(),
            'total_amount' => $total,
            'paid_amount' => 0.0,
            'status' => $status,
        ]);
    }

    private function makePayment(Invoice $invoice, Patient $patient, float $amount, string $status = 'Completed'): Payment
    {
        return Payment::create([
            'receipt_no' => 'RCPT-DPS-'.uniqid(),
            'invoice_id' => $invoice->id,
            'patient_id' => $patient->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'payer' => 'Patient',
            'amount_paid' => $amount,
            'status' => $status,
        ]);
    }

    // ---- Invoices ---------------------------------------------------------

    public function test_invoice_panel_follows_the_selected_row_not_the_first(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $first = $this->makeInvoice($patient, 1000.00);
        $second = $this->makeInvoice($patient, 2500.00);

        $html = $this->actingAs($officer)
            ->get(route('billing.billing', ['invoice_id' => $second->id]))
            ->assertOk()
            ->getContent();

        // Both invoices are listed in the table, so their amounts both appear.
        // What must not happen is the privileged action following the first row.
        $this->assertStringContainsString($first->invoice_no, $html);
        $this->assertStringContainsString($second->invoice_no, $html);
        $this->assertStringContainsString(route('billing.invoices.void', $second), $html);
        $this->assertStringNotContainsString(route('billing.invoices.void', $first), $html);
    }

    public function test_invoice_panel_defaults_to_the_first_row_when_nothing_is_selected(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $first = $this->makeInvoice($patient, 1000.00);
        $this->makeInvoice($patient, 2500.00);

        $this->actingAs($officer)
            ->get(route('billing.billing'))
            ->assertOk()
            ->assertSee($first->invoice_no);
    }

    public function test_invoice_ajax_payload_carries_both_the_table_and_the_panel(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $second = $this->makeInvoice($patient, 2500.00);

        $html = $this->actingAs($officer)
            ->get(route('billing.billing', ['invoice_id' => $second->id]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->getContent();

        // The JS swaps both nodes from one response; a payload missing either
        // would leave the highlight and the panel describing different invoices.
        $this->assertStringContainsString('id="invoiceTableWrap"', $html);
        $this->assertStringContainsString('id="bill-summary-printable"', $html);
        $this->assertStringContainsString($second->invoice_no, $html);
    }

    public function test_invoice_void_form_binds_to_the_selected_invoice(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 1000.00);
        $second = $this->makeInvoice($patient, 2500.00);

        $this->actingAs($officer)
            ->get(route('billing.billing', ['invoice_id' => $second->id]))
            ->assertOk()
            ->assertSee(route('billing.invoices.void', $second), false);
    }

    public function test_invoice_row_carries_its_id_and_the_selection_is_marked(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $first = $this->makeInvoice($patient, 1000.00);
        $second = $this->makeInvoice($patient, 2500.00);

        $html = $this->actingAs($officer)
            ->get(route('billing.billing', ['invoice_id' => $second->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-invoice-id="'.$first->id.'"', $html);
        $this->assertMatchesRegularExpression(
            '/<tr[^>]*data-invoice-id="'.$second->id.'"[^>]*class="[^"]*selected/',
            $html,
            'The selected row should be marked so the panel and the highlight agree.'
        );
    }

    public function test_a_selection_excluded_by_the_active_filter_shows_no_invoice(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->makeInvoice($patient, 1000.00);
        $unpaid = $this->makeInvoice($patient, 2500.00);

        // No Paid invoice exists, so the Unpaid one cannot be selected. The
        // panel must say so rather than quietly falling back to another invoice.
        $this->actingAs($officer)
            ->get(route('billing.billing', ['status' => 'Paid', 'invoice_id' => $unpaid->id]))
            ->assertOk()
            ->assertSee('No invoice selected');
    }

    // ---- Payments ---------------------------------------------------------

    public function test_payment_panel_follows_the_selected_row(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);
        $this->makePayment($invoice, $patient, 100.00);
        $second = $this->makePayment($invoice, $patient, 400.00);

        $html = $this->actingAs($officer)
            ->get(route('billing.payments', ['payment_id' => $second->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($second->receipt_no, $html);

        // The refund form must name the selected receipt, not the first one.
        $this->assertStringContainsString(route('billing.payments.refund', $second), $html);
    }

    public function test_payment_panel_does_not_describe_the_first_row(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);
        $first = $this->makePayment($invoice, $patient, 111.00);
        $second = $this->makePayment($invoice, $patient, 654.00);

        $html = $this->actingAs($officer)
            ->get(route('billing.payments', ['payment_id' => $second->id]))
            ->assertOk()
            ->getContent();

        // The first receipt is still listed in the table; it must not be the
        // one the panel and its refund action refer to.
        $this->assertStringContainsString($first->receipt_no, $html);
        $this->assertStringNotContainsString(route('billing.payments.refund', $first), $html);
    }

    public function test_payment_ajax_payload_carries_both_the_table_and_the_panel(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);
        $payment = $this->makePayment($invoice, $patient, 250.00);

        $html = $this->actingAs($officer)
            ->get(route('billing.payments', ['payment_id' => $payment->id]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="paymentsTableWrap"', $html);
        $this->assertStringContainsString('id="pay-details-printable"', $html);
    }

    public function test_payment_refund_button_is_absent_for_a_reversed_payment(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);
        $reversed = $this->makePayment($invoice, $patient, 250.00, 'Refunded');

        $this->actingAs($officer)
            ->get(route('billing.payments', ['payment_id' => $reversed->id]))
            ->assertOk()
            ->assertDontSee(route('billing.payments.refund', $reversed), false);
    }

    // ---- Receipts ---------------------------------------------------------

    public function test_receipt_panel_follows_the_selected_row(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);
        $this->makePayment($invoice, $patient, 100.00);
        $second = $this->makePayment($invoice, $patient, 650.00);

        $this->actingAs($officer)
            ->get(route('billing.receipts', ['receipt_id' => $second->id]))
            ->assertOk()
            ->assertSee($second->receipt_no);
    }

    public function test_receipt_ajax_payload_carries_both_the_table_and_the_panel(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);
        $payment = $this->makePayment($invoice, $patient, 250.00);

        $html = $this->actingAs($officer)
            ->get(route('billing.receipts', ['receipt_id' => $payment->id]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="receiptsTableWrap"', $html);
        $this->assertStringContainsString('id="rc-details-printable"', $html);
    }

    // ---- Scoping ----------------------------------------------------------

    /**
     * The billing table and panel only.
     *
     * The page layout also renders a hospital-wide notification feed that
     * mentions invoice numbers as they are created. That is a separate, global
     * concern, so scoping assertions look at the billing grid rather than the
     * whole document.
     */
    private function billingRegion(string $html): string
    {
        $start = strpos($html, 'id="bill-main-grid"');
        $end = strpos($html, 'bill-analytics-row');

        return $start === false
            ? $html
            : substr($html, $start, ($end === false ? strlen($html) : $end) - $start);
    }

    /**
     * The selection parameter must not become a way to read an invoice outside
     * the caller's department. READ-level roles are scoped by
     * InvoicePolicy::scopeViewable, so an id from another department never
     * enters the result set and so cannot resolve as a selection.
     */
    public function test_a_read_only_officer_cannot_select_an_invoice_from_another_department(): void
    {
        $reader = $this->makeUser('Claims Officer', 'Cardiology');
        $theirPatient = $this->makePatient('A');
        $mine = $this->makeInvoice($theirPatient, 1000.00, 'Unpaid', 'Cardiology');

        $otherPatient = $this->makePatient('B');
        $theirs = $this->makeInvoice($otherPatient, 9999.00, 'Unpaid', 'Neurology');

        $region = $this->billingRegion($this->actingAs($reader)
            ->get(route('billing.billing', ['invoice_id' => $theirs->id]))
            ->assertOk()
            ->getContent());

        $this->assertStringNotContainsString($theirs->invoice_no, $region);
        $this->assertStringContainsString($mine->invoice_no, $region);
        $this->assertStringContainsString('No invoice selected', $region);
    }

    public function test_a_read_only_officer_cannot_select_another_departments_invoice_via_the_ajax_payload(): void
    {
        $reader = $this->makeUser('Claims Officer', 'Cardiology');
        $otherPatient = $this->makePatient('B');
        $theirs = $this->makeInvoice($otherPatient, 9999.00, 'Unpaid', 'Neurology');

        $region = $this->billingRegion($this->actingAs($reader)
            ->get(route('billing.billing', ['invoice_id' => $theirs->id]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->getContent());

        $this->assertStringNotContainsString($theirs->invoice_no, $region);
        $this->assertStringNotContainsString('9,999.00', $region);
    }

    public function test_a_read_only_officer_is_offered_no_void_form_at_all(): void
    {
        $reader = $this->makeUser('Claims Officer', 'Cardiology');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00, 'Unpaid', 'Cardiology');

        $this->actingAs($reader)
            ->get(route('billing.billing', ['invoice_id' => $invoice->id]))
            ->assertOk()
            ->assertDontSee('Void Invoice');
    }

    public function test_quick_links_point_at_the_selected_patient(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);

        $html = $this->actingAs($officer)
            ->get(route('billing.billing', ['invoice_id' => $invoice->id]))
            ->assertOk()
            ->getContent();

        // These used to be patched once on page load by script, which meant the
        // links kept pointing at the previously selected patient.
        $this->assertStringContainsString(route('billing.patient-ledger', $patient), $html);
        $this->assertStringContainsString(route('billing.statement-of-account', $patient), $html);
    }
}
