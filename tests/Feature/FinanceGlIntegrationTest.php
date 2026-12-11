<?php

namespace Tests\Feature;

use App\Jobs\PostGlEntryJob;
use App\Models\Claim;
use App\Models\GlJournalOutbox;
use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use App\Services\FinanceGlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * BDMS -> FIN-CORE GL contract.
 *
 * Pins the inbound/outbound boundary: event -> balanced journal entry, stable
 * idempotency keys, claim payout as one receipt (never a second CLM posting),
 * and the delivery status machine on 2xx/4xx/5xx responses.
 */
class FinanceGlIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Hooks dispatch PostGlEntryJob after commit. Faking the queue keeps
        // the payload tests offline; delivery is tested by calling the job
        // directly with Http::fake() below.
        Queue::fake();

        config()->set('finance.enabled', true);
        config()->set('finance.base_url', 'https://finance.test');
        config()->set('finance.gl_path', '/api/gl/journal-entries');
        config()->set('finance.api_key', 'outbound-secret');
        config()->set('finance.inbound_token', 'report-token');
    }

    private function patient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-FIN-'.uniqid(),
            'first_name' => 'Fin',
            'last_name' => 'Test',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
            'status' => 'Outpatient',
        ]);
    }

    private function invoice(Patient $patient, float $total = 1180.0, float $tax = 180.0): Invoice
    {
        $invoice = Invoice::create([
            'invoice_no' => 'INV-FIN-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'total_amount' => $total,
            'tax_amount' => $tax,
            'tax_rate' => 18,
            'paid_amount' => 0,
            'status' => Invoice::STATUS_UNPAID,
            'finalized_at' => now(),
        ]);

        InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'description' => 'Consultation',
            'quantity' => 1,
            'unit_price' => 1000,
            'amount' => 1000,
        ]);

        return $invoice;
    }

    private function payment(Patient $patient, ?Invoice $invoice, float $amount, string $status = 'Completed'): Payment
    {
        return Payment::create([
            'receipt_no' => 'RCPT-FIN-'.uniqid(),
            'invoice_id' => $invoice?->id,
            'patient_id' => $patient->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'payer' => 'Patient',
            'amount_paid' => $amount,
            'status' => $status,
        ]);
    }

    public function test_nothing_is_enqueued_while_the_feature_is_off(): void
    {
        config()->set('finance.enabled', false);

        app(FinanceGlService::class)->invoiceFinalized($this->invoice($this->patient()));

        $this->assertSame(0, GlJournalOutbox::count());
    }

    public function test_finalized_invoice_creates_a_balanced_journal_entry(): void
    {
        $invoice = $this->invoice($this->patient());

        app(FinanceGlService::class)->invoiceFinalized($invoice);

        $row = GlJournalOutbox::firstOrFail();
        $this->assertSame('invoice.finalized', $row->event_type);
        $this->assertSame($invoice->invoice_no.':finalized', $row->event_key);
        $this->assertSame('1180.00', (string) $row->amount);

        $payload = $row->payload;
        $this->assertSame('INV', $payload['document']['type']);
        $this->assertSame($payload['total_debit'], $payload['total_credit']);
        $this->assertSame('1180.00', $payload['total_debit']);
        $this->assertSame('1100-AR', $payload['lines'][0]['account_code']);
        $this->assertSame('1180.00', $payload['lines'][0]['debit']);
        $this->assertSame('4000-REV', $payload['lines'][1]['account_code']);
        $this->assertSame('1000.00', $payload['lines'][1]['credit']);
        $this->assertSame('2100-OUTVAT', $payload['lines'][2]['account_code']);
        $this->assertSame('180.00', $payload['lines'][2]['credit']);
    }

    public function test_the_same_event_key_never_creates_two_entries(): void
    {
        $invoice = $this->invoice($this->patient());
        $service = app(FinanceGlService::class);

        $service->invoiceFinalized($invoice);
        $service->invoiceFinalized($invoice);

        $this->assertSame(1, GlJournalOutbox::count());
    }

    public function test_completed_payment_posts_cash_against_receivable(): void
    {
        $patient = $this->patient();
        $invoice = $this->invoice($patient);
        $payment = $this->payment($patient, $invoice, 500);

        app(FinanceGlService::class)->paymentCompleted($payment);

        $row = GlJournalOutbox::firstOrFail();
        $this->assertSame('payment.completed', $row->event_type);
        $this->assertSame($payment->receipt_no.':completed', $row->event_key);
        $this->assertSame('1000-CASH', $row->payload['lines'][0]['account_code']);
        $this->assertSame('500.00', $row->payload['lines'][0]['debit']);
        $this->assertSame('1100-AR', $row->payload['lines'][1]['account_code']);
        $this->assertSame('500.00', $row->payload['lines'][1]['credit']);
    }

    public function test_insurance_remittance_is_one_receipt_linked_to_the_claim(): void
    {
        $patient = $this->patient();
        $claim = Claim::create([
            'claim_no' => 'CLM-FIN-'.uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
        ]);
        $credit = InsuranceCredit::create([
            'claim_id' => $claim->id,
            'patient_id' => $patient->id,
            'amount' => 700,
            'status' => InsuranceCredit::STATUS_PENDING,
        ]);
        $payment = $this->payment($patient, null, 700);
        $payment->forceFill(['payment_method' => 'Insurance'])->save();
        $credit->forceFill(['payment_id' => $payment->id, 'status' => InsuranceCredit::STATUS_SETTLED])->save();

        app(FinanceGlService::class)->paymentCompleted($payment, $claim->claim_no);

        $this->assertSame(1, GlJournalOutbox::count());
        $row = GlJournalOutbox::firstOrFail();
        $this->assertSame('payment.completed', $row->event_type);
        $this->assertSame($claim->claim_no, $row->claim_no);
        $this->assertSame($claim->claim_no, $row->payload['links']['claim_no']);
        // Cash actually arrived from the insurer: debit the remittance
        // (cash) account, credit Patient AR. No approval-time reclass is
        // posted by BDMS, so Patient AR is the correct credit leg.
        $this->assertSame('1000-CASH', $row->payload['lines'][0]['account_code']);
        $this->assertSame('1100-AR', $row->payload['lines'][1]['account_code']);
        $this->assertSame('700.00', $row->payload['lines'][1]['credit']);
    }

    public function test_refund_and_void_generate_reversing_entries(): void
    {
        $patient = $this->patient();
        $invoice = $this->invoice($patient);
        $original = $this->payment($patient, $invoice, 500);
        $reversal = $this->payment($patient, $invoice, 500, 'Refunded');

        app(FinanceGlService::class)->paymentRefunded($reversal, $original);
        app(FinanceGlService::class)->invoiceVoided($invoice);

        $keys = GlJournalOutbox::pluck('event_key')->all();
        $this->assertContains($reversal->receipt_no.':refunded', $keys);
        $this->assertContains($invoice->invoice_no.':voided', $keys);

        $refund = GlJournalOutbox::where('event_type', 'payment.refunded')->firstOrFail();
        $this->assertSame('1100-AR', $refund->payload['lines'][0]['account_code']);
        $this->assertSame('500.00', $refund->payload['lines'][0]['debit']);
        $this->assertSame($original->receipt_no, $refund->payload['links']['original_receipt_no']);

        $void = GlJournalOutbox::where('event_type', 'invoice.voided')->firstOrFail();
        $this->assertSame('0.00', $void->payload['lines'][0]['credit']);
        $this->assertSame('1180.00', $void->payload['total_credit']);
    }

    public function test_unbalanced_entry_is_refused_and_never_dispatched(): void
    {
        // Corrupt invoice: tax larger than the total makes "revenue" negative,
        // which used to flow straight onto the wire. The guard must refuse it,
        // persist it REJECTED for a human, dispatch nothing — and not throw,
        // because this hook runs inside the billing transaction.
        $invoice = $this->invoice($this->patient(), 100.0, 180.0);

        app(FinanceGlService::class)->invoiceFinalized($invoice);

        $row = GlJournalOutbox::firstOrFail();
        $this->assertSame(GlJournalOutbox::STATUS_REJECTED, $row->status);
        $this->assertStringContainsString('refused', (string) $row->last_error);
        Queue::assertNothingPushed();
    }

    public function test_delivery_revalidates_the_payload_before_sending(): void
    {
        Http::fake();

        $row = GlJournalOutbox::create([
            'event_key' => 'INV-UNBALANCED:finalized',
            'event_type' => 'invoice.finalized',
            'document_type' => 'INV',
            'document_no' => 'INV-UNBALANCED',
            'amount' => 100,
            'status' => GlJournalOutbox::STATUS_PENDING,
            'payload' => [
                'idempotency_key' => 'INV-UNBALANCED:finalized',
                'request_id' => 'req-unbalanced',
                'total_debit' => '100.00',
                'total_credit' => '90.00',
                'lines' => [
                    ['account_code' => '1100-AR', 'debit' => '100.00', 'credit' => '0.00', 'memo' => 'x'],
                    ['account_code' => '4000-REV', 'debit' => '0.00', 'credit' => '90.00', 'memo' => 'y'],
                ],
            ],
        ]);

        (new PostGlEntryJob($row->id))->handle();

        $this->assertSame(GlJournalOutbox::STATUS_REJECTED, $row->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_restore_reinstates_the_voided_cash_leg(): void
    {
        $patient = $this->patient();
        $invoice = $this->invoice($patient);
        $voidReversal = $this->payment($patient, $invoice, 500, 'Refunded');
        $voidReversal->forceFill(['payment_method' => 'Void'])->save();

        app(FinanceGlService::class)->paymentRestored($voidReversal, $invoice);

        $row = GlJournalOutbox::firstOrFail();
        $this->assertSame('payment.restored', $row->event_type);
        $this->assertSame($voidReversal->receipt_no.':restored', $row->event_key);
        $this->assertSame($invoice->invoice_no, $row->payload['links']['invoice_no']);
        $this->assertSame('1000-CASH', $row->payload['lines'][0]['account_code']);
        $this->assertSame('500.00', $row->payload['lines'][0]['debit']);
        $this->assertSame('1100-AR', $row->payload['lines'][1]['account_code']);
        $this->assertSame('500.00', $row->payload['lines'][1]['credit']);
    }

    public function test_zero_value_void_reversal_posts_no_restore_entry(): void
    {
        $patient = $this->patient();
        $invoice = $this->invoice($patient);
        $voidReversal = $this->payment($patient, $invoice, 0, 'Refunded');
        $voidReversal->forceFill(['payment_method' => 'Void'])->save();

        app(FinanceGlService::class)->paymentRestored($voidReversal, $invoice);

        $this->assertSame(0, GlJournalOutbox::count());
    }

    public function test_status_command_reports_attention_via_exit_code(): void
    {
        $this->artisan('finance:status')->assertExitCode(0);

        GlJournalOutbox::create([
            'event_key' => 'INV-STALE:finalized',
            'event_type' => 'invoice.finalized',
            'document_type' => 'INV',
            'document_no' => 'INV-STALE',
            'amount' => 100,
            'status' => GlJournalOutbox::STATUS_FAILED,
            'payload' => ['lines' => []],
        ]);

        $this->artisan('finance:status')->assertExitCode(1);
    }

    public function test_successful_post_marks_the_entry_posted(): void
    {
        Http::fake(['*' => Http::response(['status' => 'POSTED', 'gl_entry_id' => 'GL-1'], 200)]);

        $row = GlJournalOutbox::create([
            'event_key' => 'INV-TEST:finalized',
            'event_type' => 'invoice.finalized',
            'document_type' => 'INV',
            'document_no' => 'INV-TEST',
            'amount' => 100,
            'payload' => ['idempotency_key' => 'INV-TEST:finalized', 'request_id' => 'req-1', 'total_debit' => '100.00', 'total_credit' => '100.00', 'lines' => [['account_code' => '1100-AR', 'debit' => '100.00', 'credit' => '0.00', 'memo' => 'x'], ['account_code' => '4000-REV', 'debit' => '0.00', 'credit' => '100.00', 'memo' => 'y']]],
        ]);

        (new PostGlEntryJob($row->id))->handle();

        $row->refresh();
        $this->assertSame(GlJournalOutbox::STATUS_POSTED, $row->status);
        $this->assertSame('GL-1', $row->gl_entry_id);
        $this->assertSame(1, $row->attempts);

        Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', 'INV-TEST:finalized')
            && $request->hasHeader('Authorization', 'Bearer outbound-secret'));
    }

    public function test_client_error_is_terminal(): void
    {
        Http::fake(['*' => Http::response(['message' => 'bad account code'], 422)]);

        $row = GlJournalOutbox::create([
            'event_key' => 'INV-BAD:finalized',
            'event_type' => 'invoice.finalized',
            'document_type' => 'INV',
            'document_no' => 'INV-BAD',
            'amount' => 100,
            'payload' => ['idempotency_key' => 'INV-BAD:finalized', 'request_id' => 'req-2', 'total_debit' => '100.00', 'total_credit' => '100.00', 'lines' => [['account_code' => '1100-AR', 'debit' => '100.00', 'credit' => '0.00', 'memo' => 'x'], ['account_code' => '4000-REV', 'debit' => '0.00', 'credit' => '100.00', 'memo' => 'y']]],
        ]);

        (new PostGlEntryJob($row->id))->handle();

        $row->refresh();
        $this->assertSame(GlJournalOutbox::STATUS_REJECTED, $row->status);
        $this->assertStringContainsString('422', (string) $row->last_error);
    }

    public function test_server_error_is_retryable(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);

        $row = GlJournalOutbox::create([
            'event_key' => 'INV-RETRY:finalized',
            'event_type' => 'invoice.finalized',
            'document_type' => 'INV',
            'document_no' => 'INV-RETRY',
            'amount' => 100,
            'payload' => ['idempotency_key' => 'INV-RETRY:finalized', 'request_id' => 'req-3', 'total_debit' => '100.00', 'total_credit' => '100.00', 'lines' => [['account_code' => '1100-AR', 'debit' => '100.00', 'credit' => '0.00', 'memo' => 'x'], ['account_code' => '4000-REV', 'debit' => '0.00', 'credit' => '100.00', 'memo' => 'y']]],
        ]);

        try {
            (new PostGlEntryJob($row->id))->handle();
            $this->fail('A 5xx must be rethrown so the queue retries it.');
        } catch (RequestException) {
            // expected
        }

        $row->refresh();
        $this->assertSame(GlJournalOutbox::STATUS_PENDING, $row->status);
        $this->assertSame(1, $row->attempts);
        $this->assertNotNull($row->next_attempt_at);
    }

    public function test_admin_can_review_and_requeue_a_failed_entry(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        $row = GlJournalOutbox::create([
            'event_key' => 'INV-FAILED:finalized',
            'event_type' => 'invoice.finalized',
            'document_type' => 'INV',
            'document_no' => 'INV-FAILED',
            'amount' => 100,
            'payload' => ['idempotency_key' => 'INV-FAILED:finalized', 'request_id' => 'req-4', 'lines' => []],
            'status' => GlJournalOutbox::STATUS_FAILED,
            'attempts' => 3,
            'last_error' => 'connection refused',
        ]);

        $this->actingAs($admin)->get(route('admin.finance-outbox'))
            ->assertOk()
            ->assertSee('INV-FAILED:finalized');

        $this->actingAs($admin)->post(route('admin.finance-outbox.retry', $row))
            ->assertRedirect();

        $row->refresh();
        $this->assertSame(GlJournalOutbox::STATUS_PENDING, $row->status);
        $this->assertSame(0, $row->attempts);
        Queue::assertPushed(PostGlEntryJob::class);
    }

    public function test_non_admin_cannot_open_the_integration_outbox(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Billing Officer', 'status' => 'Active'])->save();

        $this->actingAs($user)->get(route('admin.finance-outbox'))->assertForbidden();
    }

    public function test_pull_report_rejects_a_human_session_even_with_a_valid_token(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Billing Officer', 'status' => 'Active'])->save();

        $this->actingAs($user)->withToken('report-token')
            ->getJson('/api/v1/integrations/finance/billing-report')
            ->assertStatus(403)
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_pull_report_requires_the_partner_token(): void
    {
        $patient = $this->patient();
        $this->invoice($patient, 1180, 180);
        $this->payment($patient, null, 500);

        $this->getJson('/api/v1/integrations/finance/billing-report')
            ->assertStatus(401);

        $response = $this->withToken('report-token')
            ->getJson('/api/v1/integrations/finance/billing-report?date_from='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('success', true);

        $response->assertJsonPath('data.kpis.billed', '1180.00');
        $response->assertJsonPath('data.kpis.cash_collected', '500.00');
        $this->assertCount(1, $response->json('data.invoices'));
        $this->assertSame('P-FIN-'.substr($patient->patient_no, 6), $response->json('data.invoices.0.patient_ref'));
    }
}
