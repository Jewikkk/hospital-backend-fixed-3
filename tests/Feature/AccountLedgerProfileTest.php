<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The patient ledger and the statement of account used to render the same
 * transaction table with the same four totals, so the second page read as a
 * duplicate rather than as a different document.
 *
 * They share one balance definition on purpose - that is the fix that stopped an
 * insured patient appearing to owe the full invoice - but they now answer
 * different questions:
 *
 *   ledger    working view, money grouped by hospital stay, filterable by date
 *   statement formal document, a position as at a date plus an aging breakdown
 *
 * These guards pin that split, and pin the thing that must not drift: both
 * documents still report PatientBalance's figure, which is the number the
 * discharge gate uses.
 *
 * Assertions run against the printable document rather than the whole page. The
 * layout renders a hospital-wide notification feed that names every invoice as
 * it is created, so a whole-page assertion would find a draft or a voided
 * invoice in the navigation instead of in the document.
 */
class AccountLedgerProfileTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Billing Officer'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-LEDGER-'.strtoupper(uniqid()),
            'first_name' => 'Ledger',
            'last_name' => 'Subject',
            'birth_date' => '1985-05-05',
            'gender' => 'Male',
        ]);
    }

    private function makeAdmission(Patient $patient, string $department, string $date): Admission
    {
        return Admission::create([
            'admission_no' => 'ADM-'.strtoupper(uniqid()),
            'patient_id' => $patient->id,
            'department' => $department,
            'admission_date' => $date,
            'status' => 'Admitted',
        ]);
    }

    private function makeInvoice(Patient $patient, Admission $admission, float $total, string $date, string $status = 'Unpaid'): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'INV-LEDGER-'.strtoupper(uniqid()),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => $admission->department,
            'invoice_date' => $date,
            'total_amount' => $total,
            'paid_amount' => 0.0,
            'status' => $status,
        ]);
    }

    private function makePayment(Invoice $invoice, Patient $patient, float $amount, string $date): Payment
    {
        return Payment::create([
            'receipt_no' => 'RCPT-LEDGER-'.strtoupper(uniqid()),
            'invoice_id' => $invoice->id,
            'patient_id' => $patient->id,
            'payment_date' => $date,
            'payment_method' => 'Cash',
            'payer' => 'Patient',
            'amount_paid' => $amount,
            'status' => 'Completed',
        ]);
    }

    private function makeCredit(Patient $patient, Admission $admission, float $amount): InsuranceCredit
    {
        $claim = Claim::create([
            'claim_no' => 'CLM-LEDGER-'.strtoupper(uniqid()),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'insurance_provider' => 'Test HMO',
            'amount_claimed' => $amount,
            'amount_approved' => $amount,
            'date_filed' => now()->subDays(2)->toDateString(),
            'status' => 'Approved',
        ]);

        return InsuranceCredit::create([
            'claim_id' => $claim->id,
            'patient_id' => $patient->id,
            'amount' => $amount,
            'status' => InsuranceCredit::STATUS_PENDING,
        ]);
    }

    private function ledgerHtml(User $user, Patient $patient, array $query = []): string
    {
        // route()'s third argument is $absolute, not extra query string, so the
        // window has to be merged into the parameter array by name.
        $html = $this->actingAs($user)
            ->get(route('billing.patient-ledger', ['patient' => $patient->id] + $query))
            ->assertOk()
            ->getContent();

        return $this->document($html, 'id="ledger-printable"');
    }

    private function statementHtml(User $user, Patient $patient): string
    {
        $html = $this->actingAs($user)
            ->get(route('billing.statement-of-account', $patient))
            ->assertOk()
            ->getContent();

        return $this->document($html, 'id="soa-printable"');
    }

    private function document(string $html, string $marker): string
    {
        $start = strpos($html, $marker);

        return $start === false ? $html : substr($html, $start);
    }

    // ---- The two documents are actually different -------------------------

    public function test_the_ledger_groups_money_by_hospital_stay(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $first = $this->makeAdmission($patient, 'Cardiology', now()->subDays(40)->toDateString());
        $second = $this->makeAdmission($patient, 'Neurology', now()->subDays(10)->toDateString());

        $invoiceA = $this->makeInvoice($patient, $first, 5000.00, now()->subDays(38)->toDateString());
        $invoiceB = $this->makeInvoice($patient, $second, 7000.00, now()->subDays(9)->toDateString());

        $html = $this->ledgerHtml($user, $patient);

        // Both admissions are headings, each carrying its own subtotal.
        $this->assertStringContainsString($first->admission_no, $html);
        $this->assertStringContainsString($second->admission_no, $html);
        $this->assertStringContainsString('Net for stay', $html);
        $this->assertStringContainsString(number_format(5000.00, 2), $html);
        $this->assertStringContainsString(number_format(7000.00, 2), $html);
        $this->assertStringContainsString($invoiceA->invoice_no, $html);
        $this->assertStringContainsString($invoiceB->invoice_no, $html);
    }

    /**
     * Regression guard for a 500 on both documents.
     *
     * The ledger rows read the admission a payment settled. Reading it without
     * eager loading throws LazyLoadingViolationException - but only once a
     * query returns more than one row, because that is when Builder::hydrate
     * marks the models strict (Builder.php: `if (count($items) > 1)`).
     *
     * A test with a single payment therefore passes against broken code, while
     * any real patient with several payments gets a 500. So these fixtures
     * deliberately create more than one payment per patient.
     */
    public function test_several_payments_do_not_lazy_load_and_break_either_document(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(30)->toDateString());

        $invoice = $this->makeInvoice($patient, $admission, 9000.00, now()->subDays(28)->toDateString());

        // Three rows in one result set is what makes the strictness apply.
        foreach ([1000.00, 1500.00, 250.00] as $index => $amount) {
            $this->makePayment(
                $invoice,
                $patient,
                $amount,
                now()->subDays(20 - $index)->toDateString()
            );
        }

        $this->assertGreaterThan(
            1,
            Payment::where('patient_id', $patient->id)->count(),
            'This test only bites when the payments query returns more than one row.'
        );

        $ledger = $this->ledgerHtml($user, $patient);
        $this->assertStringContainsString($admission->admission_no, $ledger);
        $this->assertStringNotContainsString('Patient-level (not tied to a stay)', $ledger);

        $this->assertStringContainsString(
            number_format(9000.00, 2),
            $this->statementHtml($user, $patient)
        );
    }

    /**
     * A payment against a voided invoice must still be attributed to the stay
     * it settled, so the attribution reads the invoice withTrashed.
     */
    public function test_a_payment_against_a_voided_invoice_still_names_its_stay(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(40)->toDateString());

        $voided = $this->makeInvoice($patient, $admission, 5000.00, now()->subDays(38)->toDateString());
        $this->makePayment($voided, $patient, 1000.00, now()->subDays(30)->toDateString());
        $this->makePayment($voided, $patient, 2000.00, now()->subDays(25)->toDateString());
        $voided->delete();

        $html = $this->ledgerHtml($user, $patient);

        // The invoice is gone from the money, but the payments that settled it
        // still belong to the admission, so the stay still shows a credit.
        $this->assertStringContainsString($admission->admission_no, $html);
        $this->assertStringNotContainsString($voided->invoice_no, $html);
    }

    public function test_a_payment_is_attributed_to_the_stay_it_settles(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(15)->toDateString());

        $invoice = $this->makeInvoice($patient, $admission, 6000.00, now()->subDays(14)->toDateString());
        $payment = $this->makePayment($invoice, $patient, 2500.00, now()->subDays(5)->toDateString());

        $html = $this->ledgerHtml($user, $patient);

        // The payment belongs to the admission it settled, so it must NOT be
        // parked in the patient-level bucket.
        $this->assertStringNotContainsString('Patient-level (not tied to a stay)', $html);
        $this->assertStringContainsString($admission->admission_no, $html);
        $this->assertStringContainsString($payment->receipt_no, $html);
    }

    public function test_money_not_tied_to_a_stay_is_kept_in_its_own_group(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        // Advance cash: collected, but posted against no invoice.
        Payment::create([
            'receipt_no' => 'RCPT-ADV-'.strtoupper(uniqid()),
            'invoice_id' => null,
            'patient_id' => $patient->id,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'payer' => 'Patient',
            'amount_paid' => 500.00,
            'status' => 'Completed',
        ]);

        $html = $this->ledgerHtml($user, $patient);

        // Grouped, but visibly not attributed to a stay, so a subtotal never
        // quietly implies it belongs to an admission.
        $this->assertStringContainsString('Patient-level (not tied to a stay)', $html);
        $this->assertStringContainsString('Not tied to a hospital stay', $html);
    }

    public function test_an_insurance_credit_is_attributed_to_its_claim_admission(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(20)->toDateString());

        $this->makeInvoice($patient, $admission, 9000.00, now()->subDays(19)->toDateString());
        $this->makeCredit($patient, $admission, 4000.00);

        $html = $this->ledgerHtml($user, $patient);

        $this->assertStringContainsString('Insurance Credit', $html);
        $this->assertStringContainsString('Test HMO', $html);
        // Grouped under the claim's admission rather than left unallocated.
        $this->assertStringNotContainsString('Patient-level (not tied to a stay)', $html);
    }

    // ---- Ledger date window ------------------------------------------------

    public function test_the_ledger_date_window_hides_earlier_activity(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(60)->toDateString());

        $old = $this->makeInvoice($patient, $admission, 1000.00, now()->subDays(55)->toDateString());
        $recent = $this->makeInvoice($patient, $admission, 2000.00, now()->subDays(5)->toDateString());

        $html = $this->ledgerHtml($user, $patient, [
            'date_from' => now()->subDays(10)->toDateString(),
            'date_to' => now()->toDateString(),
        ]);

        $this->assertStringContainsString($recent->invoice_no, $html);
        $this->assertStringNotContainsString($old->invoice_no, $html);

        // The running balance must not restart at zero, or the last row would
        // contradict the balance card.
        $this->assertStringContainsString('brought forward', $html);
        $this->assertStringContainsString('transaction(s) outside this range are hidden', $html);
    }

    public function test_a_mangled_date_is_ignored_rather_than_emptying_the_ledger(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(10)->toDateString());
        $invoice = $this->makeInvoice($patient, $admission, 1500.00, now()->subDays(9)->toDateString());

        $html = $this->ledgerHtml($user, $patient, ['date_from' => 'not-a-date']);

        $this->assertStringContainsString($invoice->invoice_no, $html);
        $this->assertStringContainsString('All activity to date', $html);
    }

    // ---- Statement: aging and the formal shape -----------------------------

    public function test_the_statement_ages_the_outstanding_balance(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(200)->toDateString());

        $this->makeInvoice($patient, $admission, 3000.00, now()->subDays(120)->toDateString());
        $settled = $this->makeInvoice($patient, $admission, 1000.00, now()->subDays(60)->toDateString(), 'Paid');
        $settled->forceFill(['paid_amount' => 1000.00])->save();

        $html = $this->statementHtml($user, $patient);

        $this->assertStringContainsString('Age of Outstanding Balance', $html);
        $this->assertStringContainsString('90+ days', $html);
        // The 120-day-old PHP 3,000 invoice lands in the 90+ bucket; the settled
        // one must not be aged at all.
        $this->assertStringContainsString(number_format(3000.00, 2), $html);
        $this->assertStringContainsString('Settled', $html);
    }

    public function test_the_statement_carries_terms_and_a_signature_line(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $html = $this->statementHtml($user, $patient);

        $this->assertStringContainsString('Terms and conditions', $html);
        $this->assertStringContainsString('Received and understood', $html);
    }

    public function test_the_statement_does_not_render_the_ledger_grouping(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(5)->toDateString());
        $this->makeInvoice($patient, $admission, 1200.00, now()->subDays(4)->toDateString());

        $html = $this->statementHtml($user, $patient);

        // A statement is not grouped by stay and carries no running balance.
        $this->assertStringNotContainsString('Net for stay', $html);
        $this->assertStringNotContainsString('Patient-level (not tied to a stay)', $html);
        $this->assertStringNotContainsString('Date Range', $html);
    }

    public function test_the_statement_states_the_period_and_the_as_at_date(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $html = $this->statementHtml($user, $patient);

        $this->assertStringContainsString('Account activity to date', $html);
        $this->assertStringContainsString(now()->format('F d, Y'), $html);
    }

    public function test_the_ledger_offers_a_date_window_the_statement_does_not(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        $this->assertStringContainsString('Date Range', $this->ledgerHtml($user, $patient));
        $this->assertStringNotContainsString('Date Range', $this->statementHtml($user, $patient));
    }

    // ---- The balance definition must not drift -----------------------------

    public function test_both_documents_report_the_same_outstanding_balance(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(30)->toDateString());

        $invoice = $this->makeInvoice($patient, $admission, 8000.00, now()->subDays(28)->toDateString());
        $invoice->forceFill(['paid_amount' => 2000.00, 'status' => 'Partially Paid'])->save();

        // Insurance moves the account balance without belonging to one invoice,
        // which is exactly the case the two documents used to disagree about.
        $this->makeCredit($patient, $admission, 1500.00);

        $expected = number_format(8000.00 - 2000.00 - 1500.00, 2);

        $this->assertStringContainsString($expected, $this->ledgerHtml($user, $patient));
        $this->assertStringContainsString($expected, $this->statementHtml($user, $patient));
    }

    public function test_the_statement_explains_the_gap_between_aging_and_the_balance(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(30)->toDateString());

        $invoice = $this->makeInvoice($patient, $admission, 8000.00, now()->subDays(28)->toDateString());
        $invoice->forceFill(['paid_amount' => 2000.00, 'status' => 'Partially Paid'])->save();
        $this->makeCredit($patient, $admission, 1500.00);

        $html = $this->statementHtml($user, $patient);

        // Aging works invoice by invoice and cannot see insurance credit, so the
        // difference has to be printed rather than quietly absorbed.
        $this->assertStringContainsString('insurance credit and advance', $html);
    }

    public function test_a_draft_never_reaches_either_document(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(3)->toDateString());

        $this->makeInvoice($patient, $admission, 2000.00, now()->subDays(2)->toDateString());
        $draft = $this->makeInvoice($patient, $admission, 9999.00, now()->toDateString(), 'Draft');

        foreach ([$this->ledgerHtml($user, $patient), $this->statementHtml($user, $patient)] as $html) {
            $this->assertStringNotContainsString($draft->invoice_no, $html, 'a draft leaked into a document');
            $this->assertStringNotContainsString(number_format(9999.00, 2), $html, 'a draft amount leaked');
        }
    }

    public function test_a_voided_invoice_leaves_both_documents(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, 'Cardiology', now()->subDays(6)->toDateString());

        $voided = $this->makeInvoice($patient, $admission, 4444.00, now()->subDays(5)->toDateString());
        $voided->delete();

        foreach ([$this->ledgerHtml($user, $patient), $this->statementHtml($user, $patient)] as $html) {
            $this->assertStringNotContainsString($voided->invoice_no, $html);
            $this->assertStringNotContainsString(number_format(4444.00, 2), $html);
        }
    }

    // ---- Scoping is unchanged by the split ---------------------------------

    public function test_the_statement_still_refuses_a_user_without_billing_access(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient();

        $this->actingAs($physician)
            ->get(route('billing.statement-of-account', $patient))
            ->assertForbidden();
    }

    public function test_a_department_scoped_reader_does_not_leak_another_departments_invoice(): void
    {
        $reader = User::factory()->create();
        $reader->forceFill([
            'role' => 'Claims Officer',
            'status' => 'Active',
            'department' => 'Cardiology',
        ])->save();
        $reader->refresh();

        $patient = $this->makePatient();
        $mine = $this->makeAdmission($patient, 'Cardiology', now()->subDays(5)->toDateString());
        $theirs = $this->makeAdmission($patient, 'Neurology', now()->subDays(5)->toDateString());

        $this->makeInvoice($patient, $mine, 1000.00, now()->subDays(4)->toDateString());
        $hidden = $this->makeInvoice($patient, $theirs, 8888.00, now()->subDays(4)->toDateString());

        $html = $this->ledgerHtml($reader, $patient);

        $this->assertStringContainsString('Cardiology', $html);
        $this->assertStringNotContainsString($hidden->invoice_no, $html);
        $this->assertStringNotContainsString(number_format(8888.00, 2), $html);
    }
}
