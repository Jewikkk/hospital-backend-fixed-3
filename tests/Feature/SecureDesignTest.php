<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Admission;
use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Policies\InvoicePolicy;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Issue #50 Secure Design — regression guards.
 *
 * - Discharge checklist blocks finalize until all items Cleared.
 * - Void workflow requires step-up verification on the operator's own account,
 *   records a reversal plus an audit diff attributed to that operator.
 * - Idempotency-Key replays without duplicating rows; sequences increment.
 * - InvoicePolicy department scoping for read-only roles.
 * - CSP report-only headers, PII encryption at rest, IP fail-closed.
 */
class SecureDesignTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, ?string $department = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active', 'department' => $department])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-SEC-'.uniqid(),
            'first_name' => 'Secure',
            'last_name' => 'Design',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
    }

    private function makeInvoice(Patient $patient, float $total, float $paid = 0.0, string $department = 'Cardiology'): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'INV-SEC-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => $department,
            'invoice_date' => now()->toDateString(),
            'total_amount' => $total,
            'paid_amount' => $paid,
            'status' => 'Unpaid',
        ]);
    }

    private function makeClearance(Patient $patient): DischargeClearance
    {
        $clearance = DischargeClearance::create(['patient_id' => $patient->id]);
        $clearance->forceFill(['status' => 'Ready for Discharge', 'progress' => 50])->save();

        return $clearance->refresh();
    }

    /**
     * A user with no second factor enrolled satisfies a step-up by re-entering
     * their password, which UserFactory sets to exactly 'password'.
     *
     * There used to be a `void_supervisor_pin_hash` setting here instead: one
     * bcrypt hash shared by every member of staff who knew it, recording nobody.
     * An invoice void left no trace of who authorized it. Step-up verification is
     * per-account, so the audit row names the operator.
     */
    private function stepUpPassword(): string
    {
        return 'password';
    }

    public function test_void_success_with_step_up_records_reversal_and_audit(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00, 400.00);

        $response = $this->actingAs($officer)->post(route('billing.invoices.void', $invoice), [
            'password' => $this->stepUpPassword(),
            'reason' => 'Duplicate entry',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSoftDeleted('invoices', ['id' => $invoice->id]);

        $reversal = Payment::where('invoice_id', $invoice->id)->where('status', 'Refunded')->firstOrFail();
        $this->assertSame(400.0, (float) $reversal->amount_paid);

        // Voided invoice drops out of outstanding.
        $outstanding = (float) Invoice::where('patient_id', $patient->id)->sum('total_amount')
            - (float) Invoice::where('patient_id', $patient->id)->sum('paid_amount');
        $this->assertSame(0.0, round($outstanding, 2));

        $this->assertDatabaseHas('activity_logs', ['action' => "Voided invoice {$invoice->invoice_no} (reason: Duplicate entry)"]);

        // The whole point of replacing the shared PIN: the authorization is
        // attributable to the account that performed it.
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Step-up verification passed',
            'user_id' => $officer->id,
        ]);
    }

    public function test_void_rejects_a_wrong_password(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $invoice = $this->makeInvoice($this->makePatient(), 1000.00, 400.00);

        $this->actingAs($officer)->post(route('billing.invoices.void', $invoice), [
            'password' => 'not-the-password',
            'reason' => 'Fraud attempt',
        ])->assertSessionHasErrors('step_up');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'deleted_at' => null]);
        $this->assertSame(0, Payment::where('invoice_id', $invoice->id)->count());
    }

    public function test_void_requires_a_reason_and_a_verification(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $invoice = $this->makeInvoice($this->makePatient(), 1000.00);

        $this->actingAs($officer)->post(route('billing.invoices.void', $invoice), [
            'password' => $this->stepUpPassword(),
        ])->assertSessionHasErrors('reason');

        $this->actingAs($officer)->post(route('billing.invoices.void', $invoice), [
            'reason' => 'No verification supplied.',
        ])->assertSessionHasErrors('step_up');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'deleted_at' => null]);
    }

    public function test_void_denied_over_json_when_verification_fails(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $invoice = $this->makeInvoice($this->makePatient(), 1000.00);

        $this->actingAs($officer)->postJson(route('billing.invoices.void', $invoice), [
            'password' => 'wrong',
            'reason' => 'No step-up',
        ])->assertStatus(422);

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'deleted_at' => null]);
    }

    public function test_the_shared_supervisor_pin_is_gone_from_the_codebase(): void
    {
        // It could be used by anyone who knew it and recorded nobody, so it must
        // not linger as a second way in beside the per-account check.
        $sources = collect([
            base_path('app'),
            base_path('resources/views'),
            base_path('routes'),
            base_path('database/seeders'),
        ])->flatMap(fn (string $dir) => str_contains($dir, '/views')
            ? collect(File::allFiles($dir))
            : File::allFiles($dir));

        $offenders = $sources
            ->filter(fn ($file) => str_contains((string) $file, 'stepup-fields.blade.php') === false)
            ->filter(fn ($file) => str_contains(file_get_contents($file->getPathname()), 'void_supervisor_pin'))
            ->map(fn ($file) => str_replace(base_path().'\\', '', $file->getPathname()))
            ->values();

        $this->assertSame([], $offenders->all(), 'The shared supervisor PIN is still referenced in: '.$offenders->implode(', '));
    }

    /**
     * No view may call out to a public avatar service for a person.
     *
     * Every patient avatar was an <img> pointing at randomuser.me or i.pravatar.cc.
     * Those serve photographs of strangers, so each row of the billing ledger, the
     * payments panel and the discharge clearance list was displaying a stock
     * photograph as the identity of a named patient - a fabricated identifier, in a
     * system whose whole argument is that its figures are not fabricated.
     *
     * It also meant a third-party request per row, carrying a patient's name to
     * somebody else's server, on pages a hospital network may not be able to reach
     * at all. Avatars are now a monogram rendered from the name in
     * partials/avatar.blade.php.
     */
    public function test_no_view_fetches_a_picture_of_a_person_from_the_internet(): void
    {
        $services = ['randomuser.me', 'i.pravatar.cc', 'ui-avatars.com', 'gravatar.com', 'pravatar.com'];

        $offenders = collect(File::allFiles(base_path('resources/views')))
            ->filter(function ($file) use ($services) {
                $source = (string) file_get_contents($file->getPathname());

                foreach ($services as $service) {
                    if (str_contains($source, $service)) {
                        return true;
                    }
                }

                return false;
            })
            ->map(fn ($file) => str_replace(base_path().'\\', '', $file->getPathname()))
            ->values();

        $this->assertSame(
            [],
            $offenders->all(),
            'These views fetch an avatar of a real person from a third-party service: '.$offenders->implode(', ')
        );

        // And the replacement has to actually be used, or the guard above would
        // also be satisfied by every avatar having been deleted.
        $this->assertStringContainsString(
            'class="avatar',
            (string) file_get_contents(base_path('resources/views/partials/avatar.blade.php')),
            'The monogram partial must render the avatar class the stylesheet targets.'
        );
    }

    public function test_the_step_up_fields_are_labelled_and_never_placeholder_only(): void
    {
        // Placeholder-only inputs are the reason this was rewritten: a placeholder
        // is not an accessible name, and it disappears the moment the box has a
        // value - which for a reason box is the moment it matters most.
        $source = (string) file_get_contents(
            base_path('resources/views/pages/billing/partials/stepup-fields.blade.php')
        );

        $this->assertStringContainsString('<label for="{{ $stepUpId }}-reason">', $source);
        $this->assertStringContainsString('<label for="{{ $stepUpId }}-password">', $source);
        $this->assertStringContainsString('class="stepup-field"', $source);

        // Included once per invoice on the Archive page, so the ids have to be
        // parameterised or every row after the first labels the first row's input.
        $this->assertStringContainsString('$stepUpId', $source);

        // And the styling must be somewhere all three including pages load. It used
        // to live only in billing.css, which the Payments page does not.
        $this->assertStringContainsString(
            'components/stepup.css',
            (string) file_get_contents(base_path('public/assets/css/app.css')),
            'The step-up field styles must be a globally imported component.'
        );
    }

    public function test_finalize_blocked_when_checklist_pending(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $clearance = $this->makeClearance($this->makePatient());

        $response = $this->actingAs($officer)->postJson(
            route('billing.discharge-clearance.finalize', $clearance)
        );

        $response->assertStatus(422);
        $this->assertSame(50, (int) $clearance->refresh()->progress);
    }

    public function test_clear_items_then_finalize_succeeds(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $clearance = $this->makeClearance($this->makePatient());

        foreach ($clearance->checklistItems as $item) {
            $this->actingAs($officer)
                ->post(route('billing.discharge-clearance.items.clear', $item))
                ->assertSessionHasNoErrors();
        }

        $this->assertTrue($clearance->refresh()->checklistItems->every->isCleared());

        $this->actingAs($officer)
            ->post(route('billing.discharge-clearance.finalize', $clearance))
            ->assertSessionHasNoErrors();

        $this->assertSame(100, (int) $clearance->refresh()->progress);
    }

    public function test_reopen_item_returns_to_pending(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $clearance = $this->makeClearance($this->makePatient());
        $item = $clearance->checklistItems()->firstOrFail();

        $this->actingAs($officer)->post(route('billing.discharge-clearance.items.clear', $item));
        $this->assertTrue($item->refresh()->isCleared());

        $this->actingAs($officer)->post(route('billing.discharge-clearance.items.reopen', $item));
        $this->assertSame('Pending', $item->refresh()->status);
    }

    public function test_idempotency_key_prevents_duplicate_payment(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();
        $invoice = $this->makeInvoice($patient, 1000.00);

        $payload = [
            'patient_id' => $patient->id,
            'invoice_id' => $invoice->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'amount_paid' => 100.00,
        ];

        $this->actingAs($officer)->post(route('billing.payments.store'), $payload, ['Idempotency-Key' => 'test-key-12345'])
            ->assertSessionHasNoErrors();
        // Replay with the same key — same response, no second row.
        $this->actingAs($officer)->post(route('billing.payments.store'), $payload, ['Idempotency-Key' => 'test-key-12345'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());
    }

    public function test_sequences_increment_across_invoices(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $patient = $this->makePatient();

        $payload = [
            'patient_id' => $patient->id,
            'department' => 'Cardiology',
            'invoice_date' => now()->toDateString(),
            'items' => [['description' => 'Service', 'amount' => 100.00]],
        ];

        $this->actingAs($officer)->post(route('billing.invoices.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($officer)->post(route('billing.invoices.store'), $payload)->assertSessionHasNoErrors();

        // withDrafts(): two invoices created back to back are both Drafts, and the
        // sequence is consumed on insert regardless of status. Reading them
        // without the opt-in would find nothing and the assertion below would
        // pass vacuously.
        $numbers = Invoice::withDrafts()->orderBy('id')->pluck('invoice_no')->all();
        $this->assertCount(2, $numbers);
        $this->assertNotSame($numbers[0], $numbers[1]);
        $this->assertSame(
            (int) substr($numbers[0], -4) + 1,
            (int) substr($numbers[1], -4)
        );
        $this->assertGreaterThanOrEqual(2, (int) DB::table('billing_sequences')->sum('last_number'));
    }

    public function test_read_only_role_scoped_to_own_department(): void
    {
        // Nurse (billing READ) in Surgery cannot view a Cardiology invoice.
        $nurse = $this->makeUser('Nurse', 'Surgery');
        $invoice = $this->makeInvoice($this->makePatient(), 500.00);

        $this->actingAs($nurse)
            ->get(route('billing.invoices.show', $invoice))
            ->assertForbidden();

        // Same-department read access passes the policy.
        $nurse->forceFill(['department' => 'Cardiology'])->save();
        $this->actingAs($nurse)
            ->get(route('billing.invoices.show', $invoice))
            ->assertOk();
    }

    public function test_admin_bypasses_department_scope(): void
    {
        $admin = $this->makeUser('System Administrator', 'Information Technology');
        $invoice = $this->makeInvoice($this->makePatient(), 500.00);

        $this->actingAs($admin)
            ->get(route('billing.invoices.show', $invoice))
            ->assertOk();
    }

    public function test_care_team_can_view_cross_department_invoice(): void
    {
        $patient = $this->makePatient();
        $admission = Admission::create([
            'admission_no' => 'ADM-SEC-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now(),
            'department' => 'Cardiology',
            'attending_physician' => 'Dr Care Team',
        ]);
        $invoice = Invoice::create([
            'invoice_no' => 'INV-SEC-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Cardiology',
            'invoice_date' => now()->toDateString(),
            'total_amount' => 500.00,
            'paid_amount' => 0,
            'status' => 'Unpaid',
        ]);

        $nurse = $this->makeUser('Nurse', 'Surgery');
        $nurse->forceFill(['name' => 'Dr Care Team'])->save();

        $this->actingAs($nurse)
            ->get(route('billing.invoices.show', $invoice))
            ->assertOk();
    }

    public function test_billing_list_filtered_to_department(): void
    {
        $nurse = $this->makeUser('Nurse', 'Surgery');
        $this->makeInvoice($this->makePatient(), 100.00, 0, 'Cardiology');
        $surgeryInvoice = $this->makeInvoice($this->makePatient(), 200.00, 0, 'Surgery');

        $response = $this->actingAs($nurse)->get(route('billing.billing'));
        $response->assertOk();
        // Detail gate already covered; list must not leak other depts.
        $this->assertTrue(
            InvoicePolicy::scopeViewable(Invoice::query(), $nurse)->where('id', $surgeryInvoice->id)->exists()
        );
        $this->assertFalse(
            InvoicePolicy::scopeViewable(Invoice::query(), $nurse)->where('department', 'Cardiology')->exists()
        );
    }

    public function test_audit_masks_json_string_details(): void
    {
        $officer = $this->makeUser('Billing Officer');
        AuditLogger::log(
            'String payload check', 'Billing',
            json_encode(['email' => 'doc@example.com', 'patient_id' => 1]),
            'Info', 'Success', $officer
        );

        $row = ActivityLog::orderByDesc('id')->firstOrFail();
        $this->assertStringNotContainsString('doc@example.com', (string) $row->details);
    }

    public function test_void_already_voided_is_denied(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $invoice = $this->makeInvoice($this->makePatient(), 500.00);

        $this->actingAs($officer)->post(route('billing.invoices.void', $invoice), [
            'password' => $this->stepUpPassword(), 'reason' => 'First void',
        ])->assertSessionHasNoErrors();

        $this->actingAs($officer)->post(route('billing.invoices.void', $invoice->id), [
            'password' => $this->stepUpPassword(), 'reason' => 'Second void',
        ])->assertNotFound();
    }

    public function test_ip_cidr_whitelist_allows_range(): void
    {
        Setting::updateOrCreate(['setting_key' => 'ip_restriction'], ['setting_value' => 'Enabled', 'group' => 'security']);
        Setting::updateOrCreate(['setting_key' => 'ip_whitelist'], ['setting_value' => '10.0.0.0/24', 'group' => 'security']);
        $officer = $this->makeUser('Billing Officer');

        $this->actingAs($officer)
            ->call('GET', route('dashboard'), [], [], [], ['REMOTE_ADDR' => '10.0.0.55'])
            ->assertOk();

        $this->actingAs($officer)
            ->call('GET', route('dashboard'), [], [], [], ['REMOTE_ADDR' => '192.168.9.9'])
            ->assertRedirect(route('login'));
    }

    public function test_csp_report_only_headers_present(): void
    {
        $officer = $this->makeUser('Billing Officer');

        $response = $this->actingAs($officer)->get(route('dashboard'));

        $response->assertOk();
        $csp = $response->headers->get('Content-Security-Policy-Report-Only', '');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString('report-uri', $csp);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_patient_pii_encrypted_at_rest(): void
    {
        $patient = $this->makePatient();
        $patient->address = '123 Secret St';
        $patient->emergency_contact = 'Jane Doe 09170000000';
        $patient->save();

        $raw = DB::table('patients')->where('id', $patient->id)->first();
        $this->assertNotSame('123 Secret St', $raw->address);
        $this->assertNotSame('Jane Doe 09170000000', $raw->emergency_contact);

        $this->assertSame('123 Secret St', $patient->refresh()->address);
        $this->assertSame('Jane Doe 09170000000', $patient->refresh()->emergency_contact);
    }

    public function test_ip_restriction_fail_closed_off_loopback(): void
    {
        Setting::updateOrCreate(['setting_key' => 'ip_restriction'], ['setting_value' => 'Enabled', 'group' => 'security']);
        $officer = $this->makeUser('Billing Officer');

        // Non-loopback with enabled-but-empty whitelist is denied.
        $this->actingAs($officer)
            ->call('GET', route('dashboard'), [], [], [], ['REMOTE_ADDR' => '10.0.0.5'])
            ->assertRedirect(route('login'));

        // Loopback recovery path still works.
        $this->actingAs($officer)->get(route('dashboard'))->assertOk();
    }
}
