<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\InsuranceCredit;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use App\Services\BillingSettings;
use App\Services\MfaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The seeder must actually produce a usable demo.
 *
 * Nothing else in the suite runs the seeder, and the README documents only
 * `php artisan migrate --force` — so the seed path had no coverage at all and
 * could rot silently. These assertions are deliberately about *reachability*:
 * a seed run that fills tables but locks every login out of the app is not a
 * working demo, and that failure mode is invisible from row counts alone.
 */
class SeederSmokeTest extends TestCase
{
    use RefreshDatabase;

    private function runSeeder(): void
    {
        $this->seed(DatabaseSeeder::class);
    }

    public function test_the_seeder_completes_without_error(): void
    {
        $this->runSeeder();

        // Core entities every screen and the analytics layer depend on.
        $this->assertGreaterThan(0, User::count());
        $this->assertGreaterThan(0, Patient::count());
        $this->assertGreaterThan(0, \App\Models\Admission::count());
        $this->assertGreaterThan(0, \App\Models\Invoice::count());
        $this->assertGreaterThan(0, \App\Models\Payment::count());
        $this->assertGreaterThan(0, \App\Models\Claim::count());
        $this->assertGreaterThan(0, \App\Models\ClaimDocument::count());
    }

    public function test_every_seeded_invoice_has_line_items(): void
    {
        $this->runSeeder();

        foreach (\App\Models\Invoice::with('items')->get() as $invoice) {
            $this->assertGreaterThan(
                0,
                $invoice->items->count(),
                "Invoice {$invoice->invoice_no} was seeded with no line items, so its total has nothing to itemise."
            );
        }
    }

    public function test_every_seeded_payment_belongs_to_its_invoices_patient(): void
    {
        // storePayment enforces this ("The selected invoice does not belong to
        // the chosen patient"), so seeded data that violates it is a state the
        // application itself considers impossible.
        $this->runSeeder();

        $mismatched = \App\Models\Payment::query()
            ->join('invoices', 'payments.invoice_id', '=', 'invoices.id')
            ->whereNull('invoices.deleted_at')
            ->whereColumn('payments.patient_id', '!=', 'invoices.patient_id')
            ->count();

        $this->assertSame(
            0,
            $mismatched,
            'Seeded payments must pay their own patient\'s invoice, as storePayment now requires.'
        );
    }

    public function test_seeded_admissions_are_not_discharged_before_admission(): void
    {
        // averageLengthOfStay() does not clamp, so a negative stay silently
        // drags the headline ALOS figure down.
        $this->runSeeder();

        $impossible = \App\Models\Admission::query()
            ->whereNotNull('discharge_date')
            ->whereColumn('discharge_date', '<', 'admission_date')
            ->count();

        $this->assertSame(0, $impossible, 'An admission cannot be discharged before it starts.');
    }

    public function test_seeded_invoices_carry_a_due_date(): void
    {
        // Invoice::isPastDue() returns false for a null due date, so an invoice
        // seeded without one can never become Overdue and the nightly
        // billing:refresh-overdue command has nothing to act on.
        $this->runSeeder();

        $this->assertSame(0, \App\Models\Invoice::whereNull('due_date')->count());
    }

    public function test_no_seeded_user_is_blocked_from_the_app_by_mfa(): void
    {
        // The original failure: all three mfa_required_* gates were on while
        // nothing set two_factor_confirmed_at, so EnsureMfaEnrolled redirected
        // all 12 logins — including the System Administrator — to MFA setup and
        // nobody could reach a module page.
        $this->runSeeder();

        $blocked = User::query()
            ->get()
            ->filter(fn (User $user) => MfaService::requiresMfa($user) && ! MfaService::hasEnabledMfa($user))
            ->pluck('name');

        $this->assertSame(
            [],
            $blocked->values()->all(),
            'A seeded account must be able to log in and use the app without first enrolling MFA.'
        );
    }

    public function test_the_seeded_system_administrator_can_reach_a_module_page(): void
    {
        $this->runSeeder();

        $admin = User::where('role', 'System Administrator')->firstOrFail();
        $this->assertFalse($admin->hasEnabledMfa());

        // The real proof that EnsureMfaEnrolled let the request through is the
        // 200: the gate would have answered 302 to profile.edit?tab=security.
        // Asserting on the string is unreliable — the navbar carries a
        // permanent "Security (MFA)" link to that same route in every page.
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }

    public function test_the_mfa_label_never_claims_enabled_for_an_unenrolled_account(): void
    {
        // users.mfa is a display-only column (User.php:120) that MfaService
        // keeps in sync on real enrolment, and users-table.blade.php renders
        // it. Seeding 'Enabled' against a null two_factor_confirmed_at made
        // Users & Roles report MFA for accounts that had none.
        $this->runSeeder();

        $liars = User::query()
            ->where('mfa', 'Enabled')
            ->whereNull('two_factor_confirmed_at')
            ->pluck('name');

        $this->assertSame([], $liars->values()->all());
    }

    public function test_at_least_one_active_account_exists_per_demoable_role(): void
    {
        $this->runSeeder();

        foreach (['System Administrator', 'Billing Officer', 'Claims Officer'] as $role) {
            $active = User::where('role', $role)->where('status', 'Active')->count();
            $this->assertGreaterThan(0, $active, "No active seeded login for {$role}.");
        }
    }

    /**
     * ---- Billing ledger reconciliation ----
     *
     * The seeder used to declare invoice totals and then create line items from
     * a fixed five-entry list sliced by rand(), so the Subtotal shown in
     * invoice-detail had nothing to do with the Total beside it — PHP 21,300
     * against 120,450, on all ten invoices. Payments were drawn as
     * rand(500, 45000) against a random invoice, ignoring that invoice's
     * balance, which left nine of ten with paid_amount disagreeing with the
     * payments recorded against them, by up to PHP 114,525.
     *
     * Both invariants below are the app's own, taken from storeInvoice and
     * from the refund path at BillingController:2003-2010.
     */

    /**
     * ---- Bills derived from the chart ----
     *
     * seedBilling() used to assemble each invoice from a private copy of the
     * room and physician rates and charge a flat "3200 if the patient ever had a
     * lab request" — a rate list that existed nowhere else in the codebase, and a
     * laboratory charge identical for one cheap urinalysis and for a full panel
     * plus a PCR. It also wrote 'Unpaid' straight in, so the demo data never
     * passed through the draft-to-receivable transition the application
     * enforces.
     *
     * It now calls BillGenerator and InvoiceFinalizer, so every seeded line
     * names the price-list row it came from and the clinical record it came
     * from. These are the assertions that would fail if that regressed to typed
     * numbers.
     */
    public function test_every_seeded_bill_was_priced_from_the_catalog_with_provenance(): void
    {
        $this->runSeeder();

        // withDrafts(): a draft is half-generated on purpose and must satisfy
        // the same provenance rules, so the review queue cannot contain a bill
        // whose numbers nobody can account for.
        $invoices = \App\Models\Invoice::withDrafts()->with('items')->get();

        $this->assertGreaterThan(0, $invoices->count());

        foreach ($invoices as $invoice) {
            foreach ($invoice->items as $item) {
                $this->assertNotNull(
                    $item->catalog_item_id,
                    "{$invoice->invoice_no}: the line '{$item->description}' has no price-list row behind it, so its {$item->amount} came from nowhere."
                );
                $this->assertNotNull(
                    $item->source_type,
                    "{$invoice->invoice_no}: the line '{$item->description}' records no source, so it cannot be traced to an admission, a lab result or a dispensed drug."
                );
                $this->assertNotSame(
                    \App\Models\InvoiceItem::SOURCE_MANUAL,
                    $item->source_type,
                    "{$invoice->invoice_no}: a seeded line is hand-entered, which is the thing the seeder no longer does."
                );
                $this->assertGreaterThan(
                    0,
                    (float) $item->amount,
                    "{$invoice->invoice_no}: '{$item->description}' was billed at zero. An unpriced charge has to be reported to the reviewer, not billed as free."
                );
            }
        }
    }

    public function test_every_seeded_receivable_was_finalized_rather_than_declared(): void
    {
        $this->runSeeder();

        foreach (\App\Models\Invoice::get() as $invoice) {
            $this->assertNotNull(
                $invoice->finalized_at,
                "{$invoice->invoice_no} is receivable but carries no finalization, so it skipped the posting step the application requires."
            );
            $this->assertNull(
                $invoice->open_draft_key,
                "{$invoice->invoice_no} is finalized but still holds a draft key, which would block a fresh draft for that stay."
            );
        }
    }

    public function test_at_least_one_seeded_bill_charges_for_lab_or_pharmacy_work(): void
    {
        $this->runSeeder();

        $clinical = \App\Models\InvoiceItem::whereIn('source_type', [
            \App\Models\InvoiceItem::SOURCE_LAB,
            \App\Models\InvoiceItem::SOURCE_PHARMACY,
        ])->count();

        $this->assertGreaterThan(
            0,
            $clinical,
            'No seeded bill carries a laboratory or pharmacy line, so the derivation the whole feature rests on is invisible in the demo.'
        );
    }

    public function test_a_stay_still_open_is_left_with_an_unreviewed_draft(): void
    {
        $this->runSeeder();

        // The review queue a billing officer opens has to have something in it.
        $open = \App\Models\Admission::whereNull('discharge_date')->get();
        $this->assertGreaterThan(0, $open->count());

        foreach ($open as $admission) {
            $draft = \App\Models\Invoice::drafts()
                ->where('admission_id', $admission->id)
                ->first();

            $this->assertNotNull(
                $draft,
                "Admission {$admission->admission_no} is still in the ward but has no draft bill waiting for review."
            );
            $this->assertNull(
                $draft->finalized_at,
                "Admission {$admission->admission_no} is still open, so its bill must not be receivable yet."
            );
        }
    }

    public function test_a_draft_is_not_money(): void
    {
        $this->runSeeder();

        $drafts = \App\Models\Invoice::withDrafts()->where('status', \App\Models\Invoice::STATUS_DRAFT)->get();
        $this->assertGreaterThan(0, $drafts->count());

        $balance = new \App\Services\PatientBalance;

        foreach ($drafts as $draft) {
            // What the patient owes, computed without the draft in sight: the
            // global scope on Invoice already hides it, so this is the figure
            // the balance has to reproduce.
            //
            // Asserting a flat zero would be wrong - these patients have
            // finalized bills of their own. What matters is that the draft
            // contributes nothing to their balance.
            $receivableIds = \App\Models\Invoice::where('patient_id', $draft->patient_id)->pluck('id');

            $expected = (float) \App\Models\Invoice::where('patient_id', $draft->patient_id)->sum('total_amount')
                - (float) Payment::whereIn('invoice_id', $receivableIds)
                    ->where('status', Payment::STATUS_COMPLETED)->sum('amount_paid')
                - (float) InsuranceCredit::where('patient_id', $draft->patient_id)->counting()->sum('amount');

            $this->assertEqualsWithDelta(
                $expected,
                (float) $balance->outstanding($draft->patient_id),
                0.01,
                "{$draft->invoice_no} is an unreviewed draft, so it must not change what the patient owes."
            );
        }
    }

    public function test_no_seeded_patient_is_left_owing_a_negative_balance(): void
    {
        $this->runSeeder();

        $balance = new \App\Services\PatientBalance;

        foreach (Patient::pluck('id') as $patientId) {
            $outstanding = (float) $balance->outstanding($patientId);

            $this->assertGreaterThanOrEqual(
                0,
                $outstanding,
                "Patient {$patientId} owes ".number_format($outstanding, 2).', which means something was counted twice - most likely an insurance credit raised against a bill already settled in cash.'
            );
        }
    }

    public function test_no_seeded_claim_asks_for_more_than_is_still_owed(): void
    {
        $this->runSeeder();

        foreach (Claim::get() as $claim) {
            $billed = (float) \App\Models\Invoice::where('invoices.patient_id', $claim->patient_id)
                ->when($claim->admission_id, fn ($q) => $q->where('invoices.admission_id', $claim->admission_id))
                ->sum('total_amount');

            $paid = (float) \App\Models\Invoice::where('invoices.patient_id', $claim->patient_id)
                ->when($claim->admission_id, fn ($q) => $q->where('invoices.admission_id', $claim->admission_id))
                ->join('payments', 'payments.invoice_id', '=', 'invoices.id')
                ->where('payments.status', Payment::STATUS_COMPLETED)
                ->sum('payments.amount_paid');

            $this->assertGreaterThan(
                0,
                $billed - $paid,
                "{$claim->claim_no} is filed against a stay with nothing left owing, so it asks an insurer to pay for a bill already collected."
            );

            $this->assertLessThanOrEqual(
                $billed - $paid + 0.01,
                (float) $claim->amount_claimed,
                "{$claim->claim_no} claims more than the patient still owes on that stay."
            );
        }
    }

    public function test_every_seeded_invoice_total_is_the_sum_of_its_line_items(): void
    {
        $this->runSeeder();

        foreach (\App\Models\Invoice::with('items')->get() as $invoice) {
            $pricing = BillingSettings::computeInvoiceTotal(
                $invoice->items->map(fn ($item) => ['amount' => $item->amount])->toArray()
            );

            $this->assertEqualsWithDelta(
                $pricing['total'],
                (float) $invoice->total_amount,
                0.01,
                "{$invoice->invoice_no}: its Total does not match its own line items, so the Subtotal printed beside it is a different number."
            );
        }
    }

    public function test_every_seeded_paid_amount_equals_its_completed_payments(): void
    {
        $this->runSeeder();

        foreach (\App\Models\Invoice::all() as $invoice) {
            $completed = Payment::where('invoice_id', $invoice->id)
                ->where('status', Payment::STATUS_COMPLETED)
                ->sum('amount_paid');

            $this->assertEqualsWithDelta(
                $completed,
                (float) $invoice->paid_amount,
                0.01,
                "{$invoice->invoice_no}: paid_amount does not match the payments actually recorded against it."
            );
        }
    }

    public function test_no_seeded_invoice_collects_more_than_it_billed(): void
    {
        $this->runSeeder();

        foreach (\App\Models\Invoice::all() as $invoice) {
            $this->assertLessThanOrEqual(
                (float) $invoice->total_amount + 0.01,
                (float) $invoice->paid_amount,
                "{$invoice->invoice_no} collects more than it charged."
            );
        }
    }

    public function test_seeded_payment_values_are_ones_the_app_itself_accepts(): void
    {
        // GCash, Maya, BDO Bank and Credit Card were seeded, and the payment
        // form rejects all four — so the payments dashboard's headline donut was
        // labelled with the very providers the narrowing removed, while Card and
        // E-wallet had no examples at all.
        $this->runSeeder();

        $this->assertSame(
            0,
            Payment::whereNotIn('payment_method', BillingSettings::paymentMethods())->count(),
            'A seeded payment uses a method the payment form cannot record.'
        );

        $this->assertSame(
            0,
            Payment::whereNotIn('payer', BillingSettings::genericPayers())->count(),
            'A seeded payment uses a payer outside the canonical list.'
        );
    }

    public function test_the_refund_demo_case_is_a_real_paired_reversal(): void
    {
        // Refunds used to be picked at random from a status list, which is how
        // they ended up against invoices marked Paid in full. The controller's
        // own refund marks the original AND writes a reversal.
        $this->runSeeder();

        $refunds = Payment::where('status', Payment::STATUS_REFUNDED)->get();

        $this->assertGreaterThanOrEqual(
            2,
            $refunds->count(),
            'Refund reconciliation is undemonstrable without a paired original and reversal.'
        );

        foreach ($refunds as $refund) {
            $this->assertIsInt($refund->invoice_id, "{$refund->receipt_no} is not tied to an invoice.");
            $this->assertGreaterThan(0, (float) $refund->amount_paid);
        }

        // A refund must never still be counted in its invoice's paid_amount.
        foreach (\App\Models\Invoice::all() as $invoice) {
            $completed = Payment::where('invoice_id', $invoice->id)
                ->where('status', Payment::STATUS_COMPLETED)
                ->sum('amount_paid');
            $this->assertEqualsWithDelta($completed, (float) $invoice->paid_amount, 0.01);
        }
    }

    public function test_outbound_mail_is_off_in_the_demo_seed(): void
    {
        // Patient addresses are seeded at @mail.com, a live free-mail provider,
        // and both of these were '1' — so clicking Send on a demo invoice would
        // have mailed a real third party.
        $this->runSeeder();

        foreach (['send_invoice_email', 'notify_claim_status'] as $key) {
            $this->assertSame(
                '0',
                (string) \App\Models\Setting::where('setting_key', $key)->value('setting_value'),
                "{$key} must default to off in a seed whose patient addresses are deliverable."
            );
        }
    }

    public function test_the_invoice_ledger_spans_more_than_one_week(): void
    {
        // Every seeded invoice used to carry a July date, so the receivables
        // aging chart had a single filled bucket.
        $this->runSeeder();

        $dates = \App\Models\Invoice::pluck('invoice_date')
            ->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->toDateString())
            ->unique();

        $this->assertGreaterThanOrEqual(
            4,
            $dates->count(),
            'Invoices all landing on one or two dates makes the aging report a single bar.'
        );
    }

    /**
     * ---- Claims ----
     *
     * Claim amounts used to be typed in independently of billing, so two of the
     * four Approved claims asked the insurer for more than that patient was ever
     * billed — which raiseInsuranceCredit() refuses outright.
     */

    public function test_no_seeded_claim_exceeds_what_the_patient_was_billed(): void
    {
        $this->runSeeder();

        foreach (\App\Models\Claim::with('patient')->get() as $claim) {
            $billed = (float) \App\Models\Invoice::where('patient_id', $claim->patient_id)->sum('total_amount');

            $this->assertGreaterThan(0, $billed, "{$claim->claim_no} is filed against a patient with no invoice at all.");

            $this->assertLessThanOrEqual(
                $billed + 0.01,
                (float) $claim->amount_claimed,
                "{$claim->claim_no} claims more than this patient was ever billed."
            );
        }
    }

    public function test_every_seeded_approved_claim_has_an_insurance_credit(): void
    {
        // Without a credit the approved-claim settlement flow is unreachable
        // and the discharge gate charges a patient cash for insurer-covered care.
        $this->runSeeder();

        $approved = \App\Models\Claim::where('status', 'Approved')->get();

        $this->assertGreaterThan(0, $approved->count(), 'No approved claim to demo settlement with.');

        foreach ($approved as $claim) {
            $credit = InsuranceCredit::where('claim_id', $claim->id)
                ->where('status', '!=', InsuranceCredit::STATUS_VOID)
                ->first();

            $this->assertNotNull(
                $credit,
                "{$claim->claim_no} is approved but raised no credit, so claim-detail prints 'No credit raised'."
            );
            $this->assertEqualsWithDelta(
                (float) $claim->amount_approved,
                (float) $credit->amount,
                0.01,
                "{$claim->claim_no}: its credit should be what the insurer approved."
            );
        }
    }

    public function test_seeded_credits_never_exceed_what_the_patient_was_billed(): void
    {
        // The exact guard raiseInsuranceCredit() throws on.
        $this->runSeeder();

        foreach (\App\Models\Patient::all() as $patient) {
            $billed = (float) \App\Models\Invoice::where('patient_id', $patient->id)->sum('total_amount');
            $credited = (float) InsuranceCredit::where('patient_id', $patient->id)->counting()->sum('amount');

            $this->assertLessThanOrEqual(
                $billed + 0.01,
                $credited,
                "{$patient->patient_no} is credited more than billed, which the approval flow refuses to create."
            );
        }
    }

    public function test_seeded_claim_values_are_ones_the_app_itself_writes(): void
    {
        // The old seed used 'Submit Documents', 'Assign Reviewer',
        // 'Await Approval', 'Verify Documents', 'Process Payment',
        // 'Submit Appeal' and a literal 'None' — none of which
        // ClaimsController ever assigns — and 'Pending' as a payment_status
        // where the app only writes 'Awaiting Remittance'.
        $this->runSeeder();

        $canonical = ['For Review', 'Record Insurance Payment', 'Assess appeal eligibility'];

        $offending = \App\Models\Claim::whereNotIn('next_action', $canonical)->pluck('next_action');

        $this->assertSame(
            [],
            $offending->unique()->values()->all(),
            'A seeded next_action value is one the application cannot produce.'
        );

        $offendingPayments = \App\Models\Claim::whereNotNull('payment_status')
            ->whereNotIn('payment_status', ['Paid', 'Partially Paid', 'Awaiting Remittance'])
            ->pluck('payment_status');

        $this->assertSame([], $offendingPayments->unique()->values()->all());
    }

    public function test_no_two_seeded_live_claims_share_an_admission_and_type(): void
    {
        // dedupe_key is unique, so a duplicate pair means filing a replacement
        // claim on that admission fails.
        $this->runSeeder();

        $duplicates = \App\Models\Claim::query()
            ->whereNotNull('dedupe_key')
            ->select('admission_id', 'claim_type', \Illuminate\Support\Facades\DB::raw('COUNT(*) n'))
            ->groupBy('admission_id', 'claim_type')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $this->assertCount(
            0,
            $duplicates,
            'Two live claims share an admission and type, which the dedupe key forbids.'
        );
    }

public function test_rejected_claims_release_their_dedupe_key(): void
    {
        // A rejected claim is no longer live, so a legitimate re-file must
        // still be allowed.
        $this->runSeeder();

        $this->assertSame(
            0,
            Claim::where('status', 'Rejected')->whereNotNull('dedupe_key')->count(),
            'A rejected claim still holds its dedupe key, blocking a re-file.'
        );
    }

    /**
     * ---- Clinical and safety ----
     *
     * None of these render wrong. They are the details a clinician notices.
     */

    public function test_only_seeded_physicians_are_the_attending_physician_of_record(): void
    {
        // The seeder named a Hospital Administrator, a Cashier, a Data Analyst
        // and a Medical Records Officer as the attending clinician, all with a
        // "Dr." prefix.
        $this->runSeeder();

        $physicians = User::where('role', 'Physician')->pluck('name')
            ->map(fn ($name) => trim(str_replace('Dr. ', '', $name)));

        $this->assertGreaterThan(0, $physicians->count(), 'No seeded Physician to admit under.');

        $offenders = \App\Models\Admission::distinct()->pluck('attending_physician')
            ->reject(function ($name) use ($physicians) {
                return $name !== null
                    && $physicians->contains(trim(str_replace('Dr. ', '', $name)));
            })
            ->values();

        $this->assertSame(
            [],
            $offenders->all(),
            'A non-physician is the attending physician of record: '.implode(', ', $offenders->all())
        );
    }

    public function test_paediatric_admissions_hold_patients_who_are_children(): void
    {
        // Pediatrics was drawn from the same flat department list as the rest,
        // which put a 41-year-old on a paediatric ward.
        $this->runSeeder();

        $paediatric = \App\Models\Admission::with('patient')->where('department', 'Pediatrics')->get();

        $this->assertGreaterThan(0, $paediatric->count(), 'Paediatrics has no admissions at all.');

        foreach ($paediatric as $admission) {
            $ageAtAdmission = \Illuminate\Support\Carbon::parse($admission->admission_date)
                ->diffInYears(\Illuminate\Support\Carbon::parse($admission->patient->birth_date));

            $this->assertLessThan(
                18,
                $ageAtAdmission,
                "{$admission->admission_no} is a paediatric admission for a {$ageAtAdmission}-year-old."
            );
        }
    }

    public function test_no_admission_predates_the_patient_record(): void
    {
        // 42 admissions were recorded up to 180 days before the patient was
        // registered.
        $this->runSeeder();

        foreach (\App\Models\Admission::with('patient')->get() as $admission) {
            $this->assertLessThanOrEqual(
                $admission->admission_date->copy()->startOfDay(),
                $admission->patient->created_at->copy()->startOfDay(),
                "{$admission->admission_no} is dated before the patient record was created."
            );
        }
    }

    public function test_patient_status_agrees_with_the_beds_they_hold(): void
    {
        // Three patients were Inpatient with no open admission while one was
        // Discharged while still holding an open bed.
        $this->runSeeder();

        foreach (Patient::with('admissions')->get() as $patient) {
            $open = $patient->admissions->contains(fn ($a) => $a->discharge_date === null);

            $this->assertSame(
                $open ? 'Inpatient' : 'Discharged',
                $patient->status,
                "{$patient->patient_no} is {$patient->status} but ".($open ? 'holds an open bed' : 'holds no open bed').'.'
            );
        }
    }

    public function test_no_two_patients_share_an_identical_family_history(): void
    {
        // seedClinicalHistory() declared $first/$last/$dob/$gender and used
        // none of them, so both demo patients got the same two relatives —
        // including patient 1's surname on patient 2.
        $this->runSeeder();

        $bundles = Patient::query()
            ->with('familyHistory')
            ->whereHas('familyHistory')
            ->get()
            ->mapWithKeys(fn ($patient) => [
                $patient->id => $patient->familyHistory
                    ->sortBy('id')
                    ->map(fn ($row) => $row->family_member.'|'.$row->relation.'|'.$row->condition)
                    ->implode(','),
            ]);

        $this->assertGreaterThanOrEqual(
            2,
            $bundles->count(),
            'Need at least two patients with history to compare.'
        );

        $duplicates = $bundles->duplicates()->filter()->values();

        $this->assertSame(
            [],
            $duplicates->all(),
            'Two patients have byte-identical family history, so one is wearing the other’s relatives.'
        );
    }

    public function test_a_family_member_carries_the_patient_own_surname(): void
    {
        $this->runSeeder();

        foreach (\App\Models\PatientFamilyHistory::with('patient')->get() as $row) {
            $last = $row->patient->last_name;
            $this->assertStringEndsWith(
                ' '.$last,
                $row->family_member,
                "'{$row->family_member}' does not carry the patient's own surname '{$last}'."
            );
        }
    }

    public function test_the_seed_provides_patients_who_can_be_admitted_to_paediatrics(): void
    {
        // Without this the age constraint above would just mean Pediatrics is
        // permanently empty.
        $this->runSeeder();

        $this->assertGreaterThan(
            0,
            Patient::whereDate('birth_date', '>', now()->subYears(18)->toDateString())->count(),
            'No seeded patient is under 18, so Pediatrics can never hold a real admission.'
        );
    }

    /**
     * ---- Claim documents ----
     *
     * Documents walked the claim list and the filename list at different rates,
     * so one claim form was attached to three unrelated claims while the claim
     * it was named after had none.
     */

    public function test_every_claim_form_is_attached_to_the_claim_it_is_named_after(): void
    {
        $this->runSeeder();

        $forms = ClaimDocument::where('document_type', 'Claim Form')->get();

        $this->assertGreaterThan(0, $forms->count());

        foreach ($forms as $form) {
            $claim = Claim::find($form->claim_id);

            $this->assertNotNull($claim, "{$form->document_name} is attached to a claim that no longer exists.");

            $this->assertSame(
                'Claim Form '.$claim->claim_no.'.pdf',
                $form->document_name,
                "A claim form named for {$claim->claim_no} is attached to a different claim."
            );
        }
    }

    public function test_every_claim_has_a_claim_form_of_its_own(): void
    {
        $this->runSeeder();

        $without = Claim::whereDoesntHave('documents', fn ($q) => $q->where('document_type', 'Claim Form'))
            ->pluck('claim_no');

        $this->assertSame(
            [],
            $without->values()->all(),
            'A claim has no claim form attached to it: '.implode(', ', $without->all())
        );
    }

    public function test_no_claim_document_predates_the_claim_it_belongs_to(): void
    {
        // Documents were dated now()-subDays($i) regardless of the claim, so
        // supporting papers predated claims filed months earlier.
        $this->runSeeder();

        $offenders = \Illuminate\Support\Facades\DB::table('claim_documents as d')
            ->join('claims as c', 'd.claim_id', '=', 'c.id')
            ->whereColumn('d.date_uploaded', '<', 'c.date_filed')
            ->count();

        $this->assertSame(0, $offenders, 'A claim document is dated before its claim was filed.');
    }

    public function test_no_claim_document_is_dated_in_the_future(): void
    {
        $this->runSeeder();

        $this->assertSame(
            0,
            ClaimDocument::whereDate('date_uploaded', '>', now()->toDateString())->count(),
            'A claim document is dated in the future.'
        );
    }
}
