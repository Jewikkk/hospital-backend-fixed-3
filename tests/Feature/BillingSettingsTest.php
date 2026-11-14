<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Concerns\FinalizesInvoices;
use Tests\TestCase;

/**
 * System Settings > Billing + Insurance wiring: saved preferences must
 * actually drive numbering, totals, due dates, and automation toggles.
 */
class BillingSettingsTest extends TestCase
{
    use FinalizesInvoices;
    use RefreshDatabase;

    private function makeUser(string $role)
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-BSET-'.uniqid(),
            'first_name' => 'Billing',
            'last_name' => 'Settings',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
    }

    private function set(string $key, string $value, string $group = 'billing'): void
    {
        Setting::updateOrCreate(['setting_key' => $key], ['setting_value' => $value, 'group' => $group]);
        BillingSettings::flushCache();
    }

    private function invoicePayload(Patient $patient, float $amount = 1000.00): array
    {
        return [
            'patient_id' => $patient->id,
            'department' => 'Internal Medicine',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Service', 'amount' => $amount]],
        ];
    }

    public function test_custom_invoice_and_receipt_prefixes_are_used(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->set('invoice_prefix', 'BILL-');
        $this->set('receipt_prefix', 'RCT-');
        $this->set('default_tax_rate', '0');
        $this->set('send_invoice_email', '0');

        $this->actingAs($officer)->post(route('billing.invoices.store'), $this->invoicePayload($patient))
            ->assertSessionHasNoErrors();
        $invoice = Invoice::withDrafts()->latest('id')->first();
        $this->assertStringStartsWith('BILL-', $invoice->invoice_no);

        $invoice = $this->finalizeInvoice($invoice, 'Prefix fixture.');
        $this->actingAs($officer)->post(route('billing.payments.store'), [
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => (float) $invoice->total_amount,
        ])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('RCT-', Payment::latest('id')->first()->receipt_no);
    }

    public function test_tax_rounding_and_due_date_applied_on_create(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->set('default_tax_rate', '12');
        $this->set('rounding_method', 'Round to nearest ₱0.01', 'billing');
        $this->set('late_payment_grace_period', '7');
        $this->set('default_payment_terms', 'Due in 7 days');
        $this->set('send_invoice_email', '0');

        $this->actingAs($officer)->post(route('billing.invoices.store'), $this->invoicePayload($patient, 1000.00))
            ->assertSessionHasNoErrors();

        $invoice = Invoice::withDrafts()->latest('id')->first();
        $this->assertSame(1120.0, (float) $invoice->total_amount);
        $this->assertSame(12.0, (float) $invoice->tax_rate);
        $this->assertSame(120.0, (float) $invoice->tax_amount);
        $this->assertEquals(now()->addDays(7)->toDateString(), $invoice->due_date->toDateString());
    }

    public function test_payment_default_status_follows_auto_receipt_toggle(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->set('default_tax_rate', '0');
        $this->set('send_invoice_email', '0');

        $this->set('auto_generate_receipt', '1');
        $this->actingAs($officer)->post(route('billing.invoices.store'), $this->invoicePayload($patient))
            ->assertSessionHasNoErrors();
        $invoice = $this->finalizeInvoice(
            Invoice::withDrafts()->latest('id')->first(),
            'Receipt toggle fixture.'
        );
        $this->assertSame(Invoice::STATUS_UNPAID, $invoice->status, 'A payment needs a receivable, not a draft.');
        $this->actingAs($officer)->post(route('billing.payments.store'), [
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => (float) $invoice->total_amount,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Completed', Payment::latest('id')->first()->status);

        $this->set('auto_generate_receipt', '0');
        $this->actingAs($officer)->post(route('billing.invoices.store'), $this->invoicePayload($patient))
            ->assertSessionHasNoErrors();
        $invoice2 = $this->finalizeInvoice(
            Invoice::withDrafts()->latest('id')->first(),
            'Receipt toggle fixture, second pass.'
        );
        $this->actingAs($officer)->post(route('billing.payments.store'), [
            'patient_id' => $patient->id,
            'invoice_id' => $invoice2->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => (float) $invoice2->total_amount,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Pending', Payment::latest('id')->first()->status);
    }

    public function test_a_draft_cannot_take_payment(): void
    {
        // Money must not be accepted against a bill nobody has reviewed.
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $this->set('default_tax_rate', '0');

        $this->actingAs($officer)->post(route('billing.invoices.store'), $this->invoicePayload($patient))
            ->assertSessionHasNoErrors();
        $draft = Invoice::withDrafts()->latest('id')->first();

        $this->actingAs($officer)->post(route('billing.payments.store'), [
            'patient_id' => $patient->id,
            'invoice_id' => $draft->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => (float) $draft->total_amount,
        ])->assertSessionHasErrors('invoice_id');

        $this->assertSame(0, Payment::count(), 'No receipt may be issued against a draft.');
    }

    public function test_receipts_page_renders_with_linked_admission(): void
    {
        // Mirror browser behavior (AppServiceProvider enables prevention in
        // non-prod, but the flag is off under phpunit): any lazy load throws.
        Model::preventLazyLoading(true);
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-BSET-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now(),
        ]);
        // Two invoices + two receipts: Eloquent only arms lazy-load
        // prevention when hydrating multiple rows, matching the real page.
        foreach (['Cash', 'GCash'] as $i => $method) {
            $invoice = Invoice::create([
                'invoice_no' => 'INV-BSET-'.$i.'-'.uniqid(),
                'patient_id' => $patient->id,
                'admission_id' => $admission->id,
                'department' => 'Internal Medicine',
                'invoice_date' => now()->toDateString(),
                'total_amount' => 500.00,
                'status' => 'Unpaid',
            ]);
            Payment::create([
                'receipt_no' => 'RCPT-BSET-'.$i.'-'.uniqid(),
                'invoice_id' => $invoice->id,
                'patient_id' => $patient->id,
                'payment_date' => now()->toDateString(),
                'payment_method' => $method,
                'amount_paid' => 100.00,
                'status' => 'Completed',
            ]);
        }

        // Regression: summary panel reads invoice->admission; with lazy
        // loading disabled this threw LazyLoadingViolationException.
        $this->actingAs($officer)->get(route('billing.receipts'))->assertOk();
    }

    public function test_claim_number_follows_custom_format(): void
    {
        $this->set('claim_number_format', 'HMO-YYYY-###', 'insurance');

        $no = Claim::nextClaimNo();
        $this->assertMatchesRegularExpression('/^HMO-'.now()->format('Y').'-\d{3}$/', $no);
    }

    public function test_approve_blocked_until_documents_verified(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();
        $this->set('require_claim_doc_verification', '1', 'insurance');
        $this->set('notify_claim_status', '0', 'insurance');

        $claim = Claim::create([
            'claim_no' => 'CLM-BSET-'.uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
        ]);
        ClaimDocument::create([
            'claim_id' => $claim->id,
            'document_name' => 'form.pdf',
            'date_uploaded' => now()->toDateString(),
            'status' => 'Pending',
        ]);

        $this->actingAs($officer)->post(route('claims.approve', $claim))
            ->assertSessionHas('error');
        $this->assertSame('Pending', $claim->refresh()->status);

        $this->set('require_claim_doc_verification', '0', 'insurance');
        $this->actingAs($officer)->post(route('claims.approve', $claim))
            ->assertSessionHasNoErrors();
        $this->assertSame('Approved', $claim->refresh()->status);
    }

    public function test_verifying_last_document_auto_submits_when_enabled(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();
        $this->set('auto_submit_claims', '1', 'insurance');

        $claim = Claim::create([
            'claim_no' => 'CLM-BSET-'.uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
            'status' => 'Awaiting Requirements',
        ]);
        $doc = ClaimDocument::create([
            'claim_id' => $claim->id,
            'document_name' => 'form.pdf',
            'date_uploaded' => now()->toDateString(),
            'status' => 'Pending',
        ]);

        $this->actingAs($officer)->post(route('claims.documents.verify', $doc), ['status' => 'Verified'])
            ->assertSessionHasNoErrors();

        $claim->refresh();
        $this->assertSame('Verified', $doc->refresh()->status);
        $this->assertSame('Pending', $claim->status);
        $this->assertSame('For Review', $claim->next_action);
    }

    public function test_upload_respects_configured_max_file_size(): void
    {
        $officer = $this->makeUser('Claims Officer');
        $patient = $this->makePatient();
        $this->set('max_file_size', '5', 'documents');

        $claim = Claim::create([
            'claim_no' => 'CLM-BSET-'.uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
        ]);

        // 6MB exceeds the 5MB setting.
        $this->actingAs($officer)->post(route('claims.documents.store'), [
            'claim_id' => $claim->id,
            'document' => UploadedFile::fake()->create('big.pdf', 6144, 'application/pdf'),
        ])->assertSessionHasErrors('document');
    }
}
