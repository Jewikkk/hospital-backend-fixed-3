<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreInvoiceRequest;
use App\Http\Requests\Billing\StorePaymentRequest;
use App\Http\Requests\Billing\UpdateInvoiceRequest;
use App\Mail\InvoiceCreated;
use App\Models\Admission;
use App\Models\ArchiveEvent;
use App\Models\DischargeChecklistItem;
use App\Models\DischargeClearance;
use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Models\Payment;
use App\Policies\InvoicePolicy;
use App\Services\ArchiveEligibility;
use App\Services\ArchiveEvents;
use App\Services\AuditLogger;
use App\Services\BillGenerator;
use App\Services\BillingSequence;
use App\Services\BillingSettings;
use App\Services\ChargeSet;
use App\Services\FinanceGlService;
use App\Services\InvoiceFinalizer;
use App\Services\MfaService;
use App\Services\NotificationSettings;
use App\Services\PatientBalance;
use App\Services\RunningBill;
use App\Services\StepUp;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    /**
     * The two shapes a patient account can be rendered as. See
     * accountLedger(): same money, two documents.
     */
    public const PROFILE_LEDGER = 'ledger';

    public const PROFILE_STATEMENT = 'statement';

    public function patientLedger(Request $request, Patient $patient)
    {
        // IDOR defense: verify billing module access.
        abort_unless(
            $request->user()->canAccessModule('billing'),
            403,
            'You do not have access to this patient ledger.'
        );

        // Issue #50 close-out: READ roles see only viewable invoices.
        $invoiceQuery = InvoicePolicy::scopeViewable(
            Invoice::where('patient_id', $patient->id),
            $request->user()
        );
        $viewableIds = (clone $invoiceQuery)->pluck('id')->all();
        $allCount = Invoice::where('patient_id', $patient->id)->count();
        if ($allCount > 0 && count($viewableIds) === 0
            && ! $request->user()->canEditModule('billing')
            && ! $request->user()->canEditModule('admin')) {
            abort(403, 'You do not have access to this patient ledger.');
        }

        $ledger = $this->accountLedger(
            $patient,
            $viewableIds ?: [0],
            self::PROFILE_LEDGER,
            $this->ledgerWindowStart($request),
            $this->ledgerWindowEnd($request),
        );

        // Issue #50 Secure Design — audit ledger views (who looked at whose ledger).
        $this->logBillingActivity($request, "Viewed patient ledger for patient #{$patient->id}", 'Info', json_encode(['patient_id' => $patient->id]));

        return view('pages.billing.patient-ledger', array_merge($ledger, ['patient' => $patient]));
    }

    public function statementOfAccount(Request $request, Patient $patient)
    {
        // IDOR defense: verify billing module access.
        abort_unless(
            $request->user()->canAccessModule('billing'),
            403,
            'You do not have access to this statement of account.'
        );

        // Issue #50 close-out: READ roles see only viewable invoices.
        $viewableIds = InvoicePolicy::scopeViewable(
            Invoice::where('patient_id', $patient->id),
            $request->user()
        )->pluck('id')->all();
        $allCount = Invoice::where('patient_id', $patient->id)->count();
        if ($allCount > 0 && count($viewableIds) === 0
            && ! $request->user()->canEditModule('billing')
            && ! $request->user()->canEditModule('admin')) {
            abort(403, 'You do not have access to this statement of account.');
        }

        $ledger = $this->accountLedger($patient, $viewableIds ?: [0], self::PROFILE_STATEMENT);

        // Issue #50 Secure Design — audit statement views.
        $this->logBillingActivity($request, "Viewed statement of account for patient #{$patient->id}", 'Info', json_encode(['patient_id' => $patient->id]));

        return view('pages.billing.statement-of-account', array_merge($ledger, ['patient' => $patient]));
    }

    /**
     * Ledger date-window bounds.
     *
     * Invalid or inverted input is dropped rather than clamped, so a mangled
     * query string shows the full history instead of an empty window that looks
     * like the patient owes nothing.
     */
    private function ledgerWindowStart(Request $request): ?Carbon
    {
        $raw = trim((string) $request->input('date_from', ''));
        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function ledgerWindowEnd(Request $request): ?Carbon
    {
        $raw = trim((string) $request->input('date_to', ''));
        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw)->endOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The patient's account, shaped for whichever document asked for it.
     *
     * Both pages used to build their own rows from invoices and payments alone,
     * so an insured patient read as though they owed the full invoice: the
     * approved claim that had already taken PHP 40,000 off their balance
     * appeared nowhere on the statement standing next to the discharge screen
     * that had cleared them. Insurance credits are rows here now, and the
     * balance card at the top is PatientBalance's, which is the same number the
     * discharge gate uses - one definition, every screen.
     *
     * The two documents then diverge, because they answer different questions:
     *
     *   'ledger'    an operational working document. Money grouped by admission,
     *                so a cashier can see which stay a charge belongs to, with a
     *                date window that rebases the running balance.
     *   'statement' a formal document handed to a patient. No running balance,
     *                no grouping: a dated list of what was billed, an aging
     *                breakdown of what is still owed and by how long, and terms.
     *
     * They used to render identical numbers, which made the second page look
     * like a duplicate rather than a different document.
     *
     * @param  array<int,int>  $viewableIds
     * @return array<string,mixed>
     */
    private function accountLedger(
        Patient $patient,
        array $viewableIds,
        string $profile = self::PROFILE_LEDGER,
        ?Carbon $dateFrom = null,
        ?Carbon $dateTo = null
    ): array {
        // Kept as models: the statement needs the invoice's own date, total and
        // paid_amount to age it, not the ledger's running-balance row.
        $invoiceModels = Invoice::whereIn('id', $viewableIds)
            ->with('admission:id,admission_no,department,admission_date,discharge_date,status')
            ->orderBy('invoice_date')
            ->get();

        $invoices = $invoiceModels
            ->map(fn ($inv) => [
                'date' => $inv->invoice_date,
                'type' => 'Invoice',
                'reference' => $inv->invoice_no,
                'description' => $inv->department.' — '.$inv->invoice_no,
                'debit' => (float) $inv->total_amount,
                'credit' => 0.0,
                'status' => $inv->status,
                // Which stay this charge belongs to, so the ledger can group by
                // admission and the statement can age it.
                'admission_id' => $inv->admission_id,
                'admission_no' => $inv->admission?->admission_no,
                'admission' => $inv->admission,
            ]);

        // invoice and invoice.admission are eager loaded: the rows below read the
        // admission a payment settled, and AppServiceProvider disables lazy
        // loading outside production, so a lazy read here is a 500, not a
        // slow query. withTrashed because a payment against a voided invoice
        // still belongs to that stay and should not lose its attribution.
        $payments = Payment::with([
            'invoice' => fn ($q) => $q->withTrashed()->with(
                'admission:id,admission_no,department,admission_date,discharge_date,status'
            ),
        ])
            ->where('patient_id', $patient->id)
            ->orderBy('payment_date')
            ->get()
            ->map(fn ($pay) => [
                'date' => $pay->payment_date,
                'type' => $pay->status === Payment::STATUS_REFUNDED
                    ? 'Reversal ('.($pay->payment_method === 'Void' ? 'Void' : 'Refund').')'
                    : 'Payment',
                'reference' => $pay->receipt_no,
                'description' => 'Payment via '.$pay->payment_method.($pay->payer ? " ({$pay->payer})" : ''),
                'debit' => 0.0,
                // Collected lens: only Completed payments credit the
                // ledger. Pending rows and Refunded reversals stay
                // visible with their status badge but credit 0.
                'credit' => $pay->status === Payment::STATUS_COMPLETED ? (float) $pay->amount_paid : 0.0,
                'status' => $pay->status,
                'admission_id' => $pay->invoice?->admission_id,
                'admission_no' => $pay->invoice?->admission?->admission_no,
                'admission' => $pay->invoice?->admission,
            ]);

        // Insurance: a credit the patient no longer owes. Void credits are
        // excluded because a withdrawn approval stops crediting, exactly as it
        // does in PatientBalance.
        $credits = InsuranceCredit::with('claim.admission:id,admission_no,department')
            ->where('patient_id', $patient->id)
            ->where('status', '!=', InsuranceCredit::STATUS_VOID)
            ->orderBy('created_at')
            ->get()
            ->map(fn ($credit) => [
                'date' => $credit->settled_on ?? $credit->created_at?->copy()->startOfDay(),
                'type' => 'Insurance Credit',
                'reference' => $credit->claim?->claim_no ?? '—',
                'description' => ($credit->claim?->insurance_provider ?? 'Insurer').' — approved, '
                    .($credit->status === InsuranceCredit::STATUS_SETTLED ? 'remitted' : 'awaiting remittance'),
                'debit' => 0.0,
                'credit' => (float) $credit->amount,
                'status' => $credit->status,
                'admission_id' => $credit->claim?->admission_id,
                'admission_no' => $credit->claim?->admission?->admission_no,
                'admission' => $credit->claim?->admission,
            ]);

        $transactions = $invoices->concat($payments)->concat($credits)->sortBy('date')->values();

        // A ledger window is a filter over when money moved, so the running
        // balance has to start from the balance carried into the window rather
        // than from zero - otherwise the last row contradicts the balance card.
        $openingBalance = 0.0;
        if ($dateFrom) {
            $openingBalance = round(
                $transactions
                    ->filter(fn ($tx) => $tx['date'] && $tx['date']->lt($dateFrom))
                    ->sum(fn ($tx) => $tx['debit'] - $tx['credit']),
                2
            );
        }

        $windowed = $transactions;
        if ($dateFrom || $dateTo) {
            $windowed = $transactions->filter(function ($tx) use ($dateFrom, $dateTo) {
                $date = $tx['date'];

                return $date
                    && (! $dateFrom || $date->gte($dateFrom))
                    && (! $dateTo || $date->lte($dateTo));
            })->values();
        }

        $running = $openingBalance;
        $windowed = $windowed->map(function ($tx) use (&$running) {
            $running += $tx['debit'] - $tx['credit'];
            $tx['balance'] = round($running, 2);

            return $tx;
        });

        // The full history, with a running balance, stays available for the
        // statement: a formal document shows activity to date, not a window.
        $fullRunning = 0.0;
        $transactions = $transactions->map(function ($tx) use (&$fullRunning) {
            $fullRunning += $tx['debit'] - $tx['credit'];
            $tx['balance'] = round($fullRunning, 2);

            return $tx;
        });

        $balance = new PatientBalance;

        $shared = [
            'transactions' => $transactions,
            'totalCharges' => $balance->billed($patient->id),
            'totalPayments' => $balance->paid($patient->id),
            'totalInsured' => $balance->insuranceCovered($patient->id),
            // The account balance, not the cash ledger's own running total. The
            // two differ only where cash was taken before there was a bill to
            // apply it to (an advance payment, an insurer remittance at patient
            // level), which is cash in hand and not a settled invoice.
            'outstandingBalance' => $balance->outstanding($patient->id),
            // Advance cash reduces the ledger's running total but is not yet
            // against any invoice, so the difference is stated rather than left
            // to be discovered.
            'unappliedCash' => round(
                (float) Payment::where('patient_id', $patient->id)
                    ->whereNull('invoice_id')
                    ->where('status', Payment::STATUS_COMPLETED)
                    ->sum('amount_paid'),
                2
            ),
            'profile' => $profile,
        ];

        return $profile === self::PROFILE_STATEMENT
            ? $shared + $this->statementProfile($invoiceModels, $patient)
            : $shared + $this->ledgerProfile($windowed, $transactions, $dateFrom, $dateTo, $openingBalance);
    }

    /**
     * Ledger-only additions: the same money grouped by the stay it belongs to,
     * so a cashier asking "which admission is this charge for?" gets an answer
     * without leaving the page.
     *
     * @return array<string,mixed>
     */
    private function ledgerProfile($windowed, $all, ?Carbon $dateFrom, ?Carbon $dateTo, float $openingBalance): array
    {
        $stays = $windowed
            ->groupBy(fn ($tx) => $tx['admission_no'] ?? 'Patient-level')
            ->map(function ($rows, $key) {
                $first = $rows->first();

                return [
                    'label' => $key === 'Patient-level' ? 'Patient-level (not tied to a stay)' : $key,
                    'unallocated' => $key === 'Patient-level',
                    'department' => $first['admission']->department ?? null,
                    'admitted_at' => $first['admission']->admission_date ?? null,
                    'discharged_at' => $first['admission']->discharge_date ?? null,
                    'transactions' => $rows->values(),
                    'charges' => round((float) $rows->sum('debit'), 2),
                    'credits' => round((float) $rows->sum('credit'), 2),
                    // Closing position of this stay alone, which is not the same
                    // as the patient's balance: other stays have their own rows.
                    'balance' => round((float) $rows->sum(fn ($tx) => $tx['debit'] - $tx['credit']), 2),
                ];
            })
            ->sortByDesc(fn ($stay) => $stay['charges'])
            ->values();

        return [
            'windowTransactions' => $windowed,
            'openingBalance' => $openingBalance,
            'stays' => $stays,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'windowLabel' => $dateFrom || $dateTo
                ? trim(($dateFrom ? $dateFrom->format('M d, Y') : 'Start').' to '.($dateTo ? $dateTo->format('M d, Y') : 'Today'))
                : 'All activity to date',
            // What the window filtered out, so a narrowed ledger does not look
            // like a patient who stopped owing money.
            'windowExcludedCount' => $all->count() - $windowed->count(),
        ];
    }

    /**
     * Statement-only additions: a dated position per invoice plus an aging
     * breakdown, which is what makes this a document rather than a second ledger.
     *
     * @return array<string,mixed>
     */
    private function statementProfile($invoices, Patient $patient): array
    {
        $today = today();

        $lines = $invoices
            ->map(function ($inv) use ($today) {
                $balance = round((float) $inv->total_amount - (float) $inv->paid_amount, 2);
                $days = $inv->invoice_date
                    ? (int) $inv->invoice_date->startOfDay()->diffInDays($today->startOfDay(), false)
                    : 0;

                return [
                    'invoice_no' => $inv->invoice_no,
                    'date' => $inv->invoice_date,
                    'department' => $inv->department,
                    'status' => $inv->status,
                    'total' => round((float) $inv->total_amount, 2),
                    'paid' => round((float) $inv->paid_amount, 2),
                    'balance' => $balance,
                    'days_outstanding' => max(0, $days),
                    // Ageing is driven by the invoice, not by the last payment,
                    // because that is the date the debt was incurred.
                    'bucket' => $balance <= 0.0 ? 'settled' : $this->agingBucket($days),
                ];
            })
            ->sortBy('date')
            ->values();

        $buckets = ['current' => 0.0, 'd1_30' => 0.0, 'd31_60' => 0.0, 'd61_90' => 0.0, 'd90_plus' => 0.0];
        foreach ($lines as $line) {
            if ($line['bucket'] !== 'settled') {
                $buckets[$line['bucket']] += $line['balance'];
            }
        }
        foreach ($buckets as $key => $amount) {
            $buckets[$key] = round($amount, 2);
        }

        $aged = round(array_sum($buckets), 2);

        return [
            'asOf' => $today,
            'periodLabel' => 'Account activity to date',
            'statementLines' => $lines,
            'aging' => $buckets,
            'agingTotal' => $aged,
            // The aged column is per invoice; the account balance also nets off
            // insurance. Where those differ the difference is printed, not left
            // for the patient to find.
            'agingUnreconciled' => round(
                (new PatientBalance)->outstanding($patient->id) - $aged,
                2
            ),
        ];
    }

    /** Days since the invoice date -> aging bucket key. */
    private function agingBucket(int $days): string
    {
        return match (true) {
            $days <= 0 => 'current',
            $days <= 30 => 'd1_30',
            $days <= 60 => 'd31_60',
            $days <= 90 => 'd61_90',
            default => 'd90_plus',
        };
    }

    public function showInvoice(Request $request, Invoice $invoice)
    {
        // Object-level authorization via InvoicePolicy (issue #50 Phase 1).
        // Currently enforces billing module access; department/care-team
        // scoping extends the policy without touching this controller.
        Gate::authorize('view', $invoice);

        // Drafts are excluded by the model's global scope, so the binding is
        // re-resolved explicitly rather than assumed. withTrashed() is
        // deliberately NOT used here: a voided invoice belongs on the archive
        // page, and its direct URL should stay dead.
        $invoice = Invoice::withDrafts()->findOrFail($invoice->id);

        $invoice->load(['patient', 'admission', 'items']);
        // Issue #50 Secure Design - audit invoice views.
        $this->logBillingActivity($request, "Viewed invoice {$invoice->invoice_no}", 'Info', json_encode(['invoice_id' => $invoice->id, 'invoice_no' => $invoice->invoice_no]));
        $patients = Patient::orderBy('last_name')->orderBy('first_name')->get(['id', 'patient_no', 'first_name', 'middle_name', 'last_name']);
        $admissions = Admission::with('patient:id,patient_no,first_name,last_name')->orderByDesc('admission_date')->limit(100)->get(['id', 'admission_no', 'patient_id', 'department']);
        $departments = Invoice::withDrafts()->select('department')->distinct()->orderBy('department')->pluck('department');

        return view('pages.billing.invoice-detail', compact('invoice', 'patients', 'admissions', 'departments'));
    }

    public function showReceipt(Request $request, Payment $payment)
    {
        // Object-level authorization via InvoicePolicy when the receipt is
        // linked to an invoice; otherwise module-level access + audit.
        $payment->loadMissing(['invoice' => fn ($q) => $q->withTrashed()]);
        if ($payment->invoice) {
            Gate::authorize('view', $payment->invoice);
        } else {
            abort_unless(
                $request->user()->canAccessModule('billing'),
                403,
                'You do not have access to this receipt.'
            );
        }

        $payment->load(['patient', 'invoice' => fn ($q) => $q->withTrashed()]);
        // Issue #50 Secure Design — audit receipt views.
        $this->logBillingActivity($request, "Viewed receipt {$payment->receipt_no}", 'Info', json_encode(['payment_id' => $payment->id, 'receipt_no' => $payment->receipt_no]));

        return view('pages.billing.receipt-detail', compact('payment'));
    }

    public function billing(Request $request)
    {
        abort_unless($request->user()->canAccessModule('billing'), 403, 'You do not have access to billing.');

        $search = trim((string) $request->input('search'));
        $status = $request->input('status');
        $department = $request->input('department');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $minAmount = $request->input('min_amount');
        $maxAmount = $request->input('max_amount');

        // withDrafts(): this is the working list. A draft is not money, but the
        // officer reviewing it has to be able to find it, so drafts are opted
        // back in here explicitly. Every aggregate on this page keeps the
        // default scope and stays receivable-only.
        $query = Invoice::withDrafts()->with(['patient', 'admission']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($status, Invoice::ALL_STATUSES, true)) {
            $query->where('status', $status);
        }

        if ($department !== null && $department !== '') {
            $query->where('department', $department);
        }

        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('invoice_date', '>=', $dateFrom);
        }

        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('invoice_date', '<=', $dateTo);
        }

        if ($minAmount !== null && is_numeric($minAmount)) {
            $query->where('total_amount', '>=', (float) $minAmount);
        }

        if ($maxAmount !== null && is_numeric($maxAmount)) {
            $query->where('total_amount', '<=', (float) $maxAmount);
        }

        // Issue #50 close-out: READ roles see only own department OR care-team.
        $query = InvoicePolicy::scopeViewable($query, $request->user());

        $invoices = $query->orderByDesc('invoice_date')->paginate(10)->withQueryString();

        // The summary panel follows an explicit selection rather than "the
        // first row". Row clicks send invoice_id so the panel, its Download
        // button and the Void action always describe the same invoice. A
        // selection that is no longer in the filtered set resolves to null and
        // the panel says so, rather than quietly falling back to another
        // invoice the user never picked.
        $selectedInvoiceId = $request->input('invoice_id');
        $selectedInvoice = $selectedInvoiceId
            ? $invoices->firstWhere('id', (int) $selectedInvoiceId)
            : $invoices->first();

        if ($request->ajax()) {
            return view('pages.billing.partials.invoice-results', [
                'invoices' => $invoices,
                'selectedInvoice' => $selectedInvoice,
                'selectedInvoiceId' => $selectedInvoice?->id,
            ])->render();
        }

        // Real proxy: avg days between an invoice being raised and being
        // marked Paid (using updated_at as the paid timestamp, since
        // there's no separate "paid_at" column in this schema).
        $paidInvoices = Invoice::where('status', 'Paid')->get(['invoice_date', 'updated_at']);
        $avgCollectionDays = $paidInvoices->isNotEmpty()
            ? round($paidInvoices->avg(fn ($i) => $i->invoice_date->diffInDays($i->updated_at)), 1)
            : 0;

        $yesterday = Carbon::yesterday()->toDateString();
        $pct = fn ($today, $yesterday) => $yesterday > 0 ? round((($today - $yesterday) / $yesterday) * 100, 1) : 0;
        $prevPaidInvoices = Invoice::whereDate('invoice_date', $yesterday)->get(['invoice_date', 'updated_at']);
        $prevAvgCollection = $prevPaidInvoices->where('status', 'Paid')->isNotEmpty()
            ? round($prevPaidInvoices->where('status', 'Paid')->avg(fn ($i) => $i->invoice_date->diffInDays($i->updated_at)), 1)
            : 0;

        $stats = [
            // Money lens: only Completed payments count as collected.
            // Pending rows are listed but excluded; Refunded rows are
            // labeled reversals (listed, excluded from money sums).
            'total_revenue_today' => Payment::collected()->whereDate('payment_date', '=', today(), 'and')->sum('amount_paid'),
            'outstanding_balance' => Invoice::sum('total_amount') - Invoice::sum('paid_amount'),
            'invoices_generated' => Invoice::whereDate('invoice_date', '=', today(), 'and')->count(),
            'paid_invoices_today' => Invoice::whereDate('invoice_date', '=', today(), 'and')->where('status', 'Paid')->count(),
            'overdue_invoices' => Invoice::where('status', 'Overdue')->count(),
            'avg_collection_time' => $avgCollectionDays,
            // Counted, never summed. Bills waiting on review are work in the
            // queue, so the number belongs on the page - but they are not
            // receivables, so they stay out of outstanding_balance and every
            // total below. Invoice::query() carries the draft-excluding scope.
            'drafts_awaiting_review' => Invoice::drafts()->count(),
            'deltas' => [
                'revenue' => $pct(
                    (float) Payment::collected()->whereDate('payment_date', today())->sum('amount_paid'),
                    (float) Payment::collected()->whereDate('payment_date', $yesterday)->sum('amount_paid')
                ),
                'outstanding' => $pct(
                    (float) Invoice::sum('total_amount') - (float) Invoice::sum('paid_amount'),
                    (float) Invoice::whereDate('created_at', '<=', $yesterday.' 23:59:59')->sum('total_amount')
                        - (float) Invoice::whereDate('created_at', '<=', $yesterday.' 23:59:59')->sum('paid_amount')
                ),
                'generated' => $pct(
                    Invoice::whereDate('invoice_date', today())->count(),
                    Invoice::whereDate('invoice_date', $yesterday)->count()
                ),
                'paid' => $pct(
                    Invoice::whereDate('invoice_date', today())->where('status', 'Paid')->count(),
                    Invoice::whereDate('invoice_date', $yesterday)->where('status', 'Paid')->count()
                ),
                'overdue' => $pct(
                    Invoice::where('status', 'Overdue')->count(),
                    Invoice::where('status', 'Overdue')->whereDate('updated_at', '<=', $yesterday.' 23:59:59')->count()
                ),
                'collection_time' => round($avgCollectionDays - $prevAvgCollection, 1),
            ],
            // Whole-ledger aggregates so the analytics cards stay correct
            // while the table itself is paginated/filtered. Two labeled
            // lenses: invoice lens (billed / invoice-paid, matches the
            // discharge finalize gate) and payment lens (collected =
            // Completed payments only).
            'total_billed' => (float) Invoice::sum('total_amount'),
            'total_collected' => (float) Invoice::sum('paid_amount'),
            'total_invoice_paid' => (float) Invoice::sum('paid_amount'),
            'total_collected_payments' => (float) Payment::collected()->sum('amount_paid'),
            'total_reversals' => (float) Payment::reversals()->sum('amount_paid'),
            'collection_rate_invoice' => (float) Invoice::sum('total_amount') > 0
                ? round((float) Invoice::sum('paid_amount') / (float) Invoice::sum('total_amount') * 100, 1)
                : 0,
            'collection_rate_payments' => (float) Invoice::sum('total_amount') > 0
                ? round((float) Payment::collected()->sum('amount_paid') / (float) Invoice::sum('total_amount') * 100, 1)
                : 0,
        ];

        // Filter dropdown only, so drafts are included: a department that has bills
        // awaiting review must still be selectable. The revenue breakdown below
        // keeps the default scope, because that one is money.
        $departments = Invoice::withDrafts()
            ->select('department')
            ->distinct()
            ->orderBy('department')
            ->pluck('department');

        $revenueByDept = Invoice::query()
            ->selectRaw('department, SUM(total_amount) AS billed, COUNT(*) AS invoice_count')
            ->groupBy('department')
            ->orderByDesc('billed')
            ->limit(6)
            ->get();

        $recentActivity = Invoice::orderByDesc('invoice_date')->orderByDesc('id')->take(5)->get(['invoice_no', 'invoice_date']);

        $billingCharts = $this->billingChartSeries();

        // Donut palette is shared with the blade legend below the chart.
        $deptPalette = ['#0AA66A', '#2563EB', '#F59E0B', '#7C5CFC', '#E0538A', '#94A3B8'];
        $topRevenueDepts = $revenueByDept->take(count($deptPalette))->values();
        $billingCharts['deptDonut'] = [
            'labels' => $topRevenueDepts->pluck('department')->all(),
            'values' => $topRevenueDepts->pluck('billed')->map(fn ($v) => (float) $v)->all(),
            'colors' => $topRevenueDepts->map(fn ($_, $i) => $deptPalette[$i])->all(),
        ];

        // Data for Create Invoice modal + Receive Payment modal
        $patients = Patient::orderBy('last_name')->orderBy('first_name')->get(['id', 'patient_no', 'first_name', 'middle_name', 'last_name']);
        $admissions = Admission::with('patient:id,patient_no,first_name,last_name')
            ->orderByDesc('admission_date')
            ->limit(100)
            ->get(['id', 'admission_no', 'patient_id', 'department']);
        $unpaidInvoices = Invoice::whereIn('status', ['Unpaid', 'Partially Paid', 'Overdue'])
            ->orderByDesc('invoice_date')
            ->limit(100)
            ->get(['id', 'invoice_no', 'patient_id', 'total_amount', 'paid_amount', 'status']);

        // Running bills: live per-stay estimates for still-admitted patients.
        // Capped at the 25 most recent active stays: each preview prices the
        // chart (labs, prescriptions, room through today), so an uncapped
        // list would fan out into hundreds of queries on a census page.
        $activeStays = Admission::with('patient:id,patient_no,first_name,middle_name,last_name')
            ->where('status', 'Admitted')
            ->orderByDesc('admission_date')
            ->limit(25)
            ->get();
        $runningBills = app(RunningBill::class)->forAdmissions($activeStays);
        $runningAsOf = now();

        return view('pages.billing.billing', compact(
            'invoices',
            'stats',
            'departments',
            'revenueByDept',
            'recentActivity',
            'billingCharts',
            'patients',
            'admissions',
            'unpaidInvoices',
            'selectedInvoice',
            'selectedInvoiceId',
            'runningBills',
            'runningAsOf'
        ));
    }

    public function payments(Request $request)
    {
        abort_unless($request->user()->canAccessModule('billing'), 403, 'You do not have access to billing.');

        // Invoice is eager-loaded withTrashed for display only (voided
        // invoices stay out of money sums/joins; their invoice_no is
        // still shown labeled as voided on reversal rows).
        $query = Payment::with(['patient', 'invoice' => fn ($q) => $q->withTrashed()]);

        $this->applyPaymentFilters($query);

        $payments = $query->orderByDesc('payment_date')->paginate(10)->withQueryString();

        // Explicit selection, not "the first row": the panel carries a Refund
        // action, so it must always describe the receipt the user clicked.
        $selectedPaymentId = $request->input('payment_id');
        $selectedPayment = $selectedPaymentId
            ? $payments->firstWhere('id', (int) $selectedPaymentId)
            : $payments->first();

        if ($request->ajax()) {
            return view('pages.billing.partials.payment-results', [
                'payments' => $payments,
                'selectedPayment' => $selectedPayment,
                'selectedPaymentId' => $selectedPayment?->id,
            ])->render();
        }

        // Real proxy: avg minutes between a payment record being created
        // and marked Completed (created_at -> updated_at).
        $completed = Payment::where('status', 'Completed')->get(['created_at', 'updated_at']);
        $avgProcessingMinutes = $completed->isNotEmpty()
            ? round($completed->avg(fn ($p) => max(0, $p->created_at->diffInMinutes($p->updated_at))), 1)
            : 0;

        $totalBilled = (float) Invoice::sum('total_amount');
        $totalInvoicePaid = (float) Invoice::sum('paid_amount');
        $totalCollectedPayments = (float) Payment::collected()->sum('amount_paid');

        $stats = [
            // Money lens: Completed payments only. Pending rows are
            // listed but excluded; Refunded rows are labeled reversals
            // (listed, excluded from money sums, own stat lines below).
            'collections' => Payment::collected()->whereDate('payment_date', today())->sum('amount_paid'),
            'success' => Payment::whereDate('payment_date', today())->where('status', 'Completed')->count(),
            'pending' => Payment::where('status', 'Pending')->count(),
            'refunds' => Payment::reversals()->sum('amount_paid'),
            'average' => Payment::collected()->avg('amount_paid'),
            'processing' => $avgProcessingMinutes,
            'collection_rate' => $totalBilled > 0 ? round(($totalInvoicePaid / $totalBilled) * 100, 1) : 0,
            'collection_rate_invoice' => $totalBilled > 0 ? round(($totalInvoicePaid / $totalBilled) * 100, 1) : 0,
            'collection_rate_payments' => $totalBilled > 0 ? round(($totalCollectedPayments / $totalBilled) * 100, 1) : 0,
            // Whole-ledger totals so the analytics cards stay correct
            // while the table itself is paginated/filtered.
            'total_collected' => $totalCollectedPayments,
            'total_invoice_paid' => $totalInvoicePaid,
            'total_refunds' => (float) Payment::reversals()->sum('amount_paid'),
            'net_collected' => $totalCollectedPayments,
            'payment_count' => Payment::count(),
            'collected_count' => Payment::collected()->count(),
            'reversals_count' => Payment::reversals()->count(),
        ];

        $paymentsCharts = $this->paymentsChartSeries();
        $methodBreakdown = $this->paymentSlices('payment_method');

        // Top paying departments across the whole ledger (mirrors the
        // invoice department via each payment's linked invoice).
        $deptBreakdown = Invoice::query()
            ->join('payments', function ($join) {
                $join->on('payments.invoice_id', '=', 'invoices.id')
                    ->where('payments.status', '=', 'Completed');
            })
            ->selectRaw("COALESCE(invoices.department, 'Unassigned') AS department, SUM(payments.amount_paid) AS amount")
            ->groupBy('department')
            ->orderByDesc('amount')
            ->limit(5)
            ->get();

        $recentPayments = Payment::with('patient')->orderByDesc('payment_date')->orderByDesc('id')->take(6)->get();

        $methods = Payment::query()->select('payment_method')->distinct()->orderBy('payment_method')->pluck('payment_method');
        $payers = Payment::query()->select('payer')->distinct()->orderBy('payer')->pluck('payer');
        $departments = Invoice::query()->select('department')->distinct()->orderBy('department')->pluck('department');

        $today = Carbon::now()->startOfDay();
        $yesterdayStart = Carbon::yesterday()->startOfDay();
        $yesterdayEnd = Carbon::yesterday()->endOfDay();

        $todayReceived = (float) Payment::collected()->where('payment_date', '>=', $today)->sum('amount_paid');
        $yesterdayReceived = (float) Payment::collected()->whereBetween('payment_date', [$yesterdayStart, $yesterdayEnd])->sum('amount_paid');

        $todaySuccessful = Payment::where('payment_date', '>=', $today)->where('status', 'Completed')->count();
        $yesterdaySuccessful = Payment::whereBetween('payment_date', [$yesterdayStart, $yesterdayEnd])->where('status', 'Completed')->count();

        $todayPending = Payment::where('payment_date', '>=', $today)->where('status', 'Pending')->count();
        $yesterdayPending = Payment::whereBetween('payment_date', [$yesterdayStart, $yesterdayEnd])->where('status', 'Pending')->count();

        $todayRefunds = (float) Payment::reversals()->where('payment_date', '>=', $today)->sum('amount_paid');
        $yesterdayRefunds = (float) Payment::reversals()->whereBetween('payment_date', [$yesterdayStart, $yesterdayEnd])->sum('amount_paid');

        $todayCount = Payment::collected()->where('payment_date', '>=', $today)->count();
        $yesterdayCount = Payment::collected()->whereBetween('payment_date', [$yesterdayStart, $yesterdayEnd])->count();
        $todayAvg = $todayCount > 0 ? $todayReceived / $todayCount : 0;
        $yesterdayAvg = $yesterdayCount > 0 ? $yesterdayReceived / $yesterdayCount : 0;

        $deltas = [
            'total_received' => $yesterdayReceived > 0 ? round((($todayReceived - $yesterdayReceived) / $yesterdayReceived) * 100, 1) : 0,
            'check_payments' => $yesterdaySuccessful > 0 ? round((($todaySuccessful - $yesterdaySuccessful) / $yesterdaySuccessful) * 100, 1) : 0,
            'credit_card' => $yesterdayPending > 0 ? round((($todayPending - $yesterdayPending) / $yesterdayPending) * 100, 1) : 0,
            'online_payments' => $yesterdayRefunds > 0 ? round((($todayRefunds - $yesterdayRefunds) / $yesterdayRefunds) * 100, 1) : 0,
            'refunds' => $yesterdayAvg > 0 ? round((($todayAvg - $yesterdayAvg) / $yesterdayAvg) * 100, 1) : 0,
        ];

        // Data for Record Payment modal
        $patients = Patient::orderBy('last_name')->orderBy('first_name')->get(['id', 'patient_no', 'first_name', 'middle_name', 'last_name']);
        $unpaidInvoices = Invoice::whereIn('status', ['Unpaid', 'Partially Paid', 'Overdue'])
            ->orderByDesc('invoice_date')
            ->limit(100)
            ->get(['id', 'invoice_no', 'patient_id', 'total_amount', 'paid_amount', 'status']);

        return view('pages.billing.payments', compact(
            'payments',
            'stats',
            'paymentsCharts',
            'methodBreakdown',
            'deptBreakdown',
            'recentPayments',
            'methods',
            'payers',
            'departments',
            'deltas',
            'patients',
            'unpaidInvoices',
            'selectedPayment',
            'selectedPaymentId'
        ));
    }

    /**
     * CSV export of the filtered payment list (same filters as the page,
     * applied by applyPaymentFilters).
     */
    public function exportPayments(Request $request)
    {
        // Export requires Full access to the billing module.
        abort_unless(
            $request->user()->canEditModule('billing'),
            403,
            'You do not have permission to export payment data.'
        );

        $query = Payment::with(['patient', 'invoice' => fn ($q) => $q->withTrashed()]);

        $this->applyPaymentFilters($query);

        $payments = $query->orderByDesc('payment_date')->get();

        // Issue #50 close-out: audit exports.
        $this->logBillingActivity($request, "Exported {$payments->count()} payments to CSV", 'Info', ['count' => $payments->count()]);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="payments-'.now()->format('Y-m-d').'.csv"',
        ];

        $callback = function () use ($payments) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Receipt No', 'Invoice No', 'Patient No', 'Patient Name', 'Payment Date',
                'Payment Method', 'Payer', 'Amount Paid', 'Status', 'Reversal Type',
            ]);

            foreach ($payments as $payment) {
                $invoiceLabel = $payment->invoice->invoice_no ?? '-';
                if ($payment->invoice && $payment->invoice->trashed()) {
                    $invoiceLabel .= ' (Voided)';
                }
                $reversalType = $payment->status !== Payment::STATUS_REFUNDED
                    ? ''
                    : ($payment->payment_method === 'Void' ? 'Void' : 'Refund');
                fputcsv($handle, [
                    $payment->receipt_no,
                    $invoiceLabel,
                    $payment->patient->patient_no ?? '',
                    $payment->patient->full_name ?? '',
                    $payment->payment_date?->format('Y-m-d'),
                    $payment->payment_method,
                    $payment->payer,
                    number_format((float) $payment->amount_paid, 2, '.', ''),
                    $payment->status,
                    $reversalType,
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Shared payment filters for the Payments page and its CSV export.
     */
    private function applyPaymentFilters($query): void
    {
        $search = trim((string) request('search'));
        $status = request('status');
        $method = request('method');
        $payer = request('payer');
        $department = request('department');
        $dateFrom = request('date_from');
        $dateTo = request('date_to');
        $minAmount = request('min_amount');
        $maxAmount = request('max_amount');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('receipt_no', 'like', "%{$search}%")
                    ->orWhere('payer', 'like', "%{$search}%")
                    ->orWhereHas('invoice', function ($i) use ($search) {
                        $i->where('invoice_no', 'like', "%{$search}%");
                    })
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($status, ['Completed', 'Pending', 'Refunded'])) {
            $query->where('status', $status);
        }

        if ($method !== null && $method !== '') {
            $query->where('payment_method', $method);
        }

        if ($payer !== null && $payer !== '') {
            $query->where('payer', $payer);
        }

        if ($department !== null && $department !== '') {
            $query->whereHas('invoice', fn ($i) => $i->where('department', $department));
        }

        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('payment_date', '>=', $dateFrom);
        }

        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('payment_date', '<=', $dateTo);
        }

        if ($minAmount !== null && is_numeric($minAmount)) {
            $query->where('amount_paid', '>=', (float) $minAmount);
        }

        if ($maxAmount !== null && is_numeric($maxAmount)) {
            $query->where('amount_paid', '<=', (float) $maxAmount);
        }
    }

    public function dischargeClearance(Request $request)
    {
        abort_unless($request->user()->canAccessModule('billing'), 403, 'You do not have access to billing.');

        $search = trim((string) $request->input('search'));
        $status = $request->input('status');
        $physician = $request->input('physician');
        $department = $request->input('department');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $query = DischargeClearance::with(['patient', 'admission', 'checklistItems']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('attending_physician', 'like', "%{$search}%")
                    ->orWhere('room', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    })
                    ->orWhereHas('admission', function ($a) use ($search) {
                        $a->where('admission_no', 'like', "%{$search}%");
                    });
            });
        }

        $validStatuses = ['Ready for Discharge', 'Ready for Review', 'Waiting Billing', 'Pending Insurance', 'Pending Pharmacy', 'Pending Laboratory'];

        if (in_array($status, $validStatuses)) {
            $query->where('status', $status);
        }

        if ($physician !== null && $physician !== '') {
            $query->where('attending_physician', $physician);
        }

        if ($department !== null && $department !== '') {
            $query->whereHas('admission', fn ($a) => $a->where('department', $department));
        }

        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('discharge_date', '>=', $dateFrom);
        }

        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('discharge_date', '<=', $dateTo);
        }

        $clearances = $query->orderByDesc('last_updated')->paginate(10)->withQueryString();

        // Settlement hint (read-only): per-patient invoice balance for the
        // current page, so rows can show "Balance settled — ready to clear"
        // without auto-advancing the manual checklist workflow. Same
        // invoice lens as the finalize gate (billed - paid <= 0.01).
        $balanceSettled = $this->billStateMapForClearances($clearances);

        // The detail panel follows an explicit selection rather than "the
        // first row". Row clicks send clearance_id so the panel and its
        // Finalize action always describe the same record.
        $selectedClearanceId = $request->input('clearance_id');
        $selectedClearance = $selectedClearanceId
            ? $clearances->firstWhere('id', (int) $selectedClearanceId)
            : $clearances->first();

        // Running bills for the stays on this page: live per-admission
        // estimates (finalized + unbilled-through-today - paid - insurance),
        // so the panel can show the pre-discharge total before anything is
        // finalized. Reuses the clearance's patient to skip a reload.
        $runningBills = $this->runningBillsForClearances($clearances);

        if ($request->ajax()) {
            return view('pages.billing.partials.discharge-clearance-results', [
                'clearances' => $clearances,
                'balanceSettled' => $balanceSettled,
                'selectedClearance' => $selectedClearance,
                'selectedClearanceId' => $selectedClearance?->id,
                'runningBills' => $runningBills,
            ])->render();
        }

        // Real proxy: avg hours between record creation and last update
        // for clearances that reached "Ready for Discharge".
        $ready = DischargeClearance::where('status', 'Ready for Discharge')->get(['created_at', 'last_updated']);
        $avgClearanceHours = $ready->isNotEmpty()
            ? round($ready->avg(fn ($c) => max(0, $c->created_at->diffInHours($c->last_updated ?? $c->created_at))), 1)
            : 0;

        // Same proxy restricted to the previous calendar month, for the
        // month-over-month comparison under the clearance time chart.
        $prevMonthReady = DischargeClearance::where('status', 'Ready for Discharge')
            ->whereBetween('created_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])
            ->get(['created_at', 'last_updated']);
        $prevMonthAvgHours = $prevMonthReady->isNotEmpty()
            ? round($prevMonthReady->avg(fn ($c) => max(0, $c->created_at->diffInHours($c->last_updated ?? $c->created_at))), 1)
            : 0;

        $stats = [
            'waiting' => DischargeClearance::where('status', 'Waiting Billing')->count(),
            'ready' => DischargeClearance::where('status', 'Ready for Discharge')->count(),
            'billing' => DischargeClearance::where('status', 'Waiting Billing')->count(),
            'insurance' => DischargeClearance::where('status', 'Pending Insurance')->count(),
            'pharmacy' => DischargeClearance::where('status', 'Pending Pharmacy')->count(),
            'avg_time' => $avgClearanceHours,
            'prev_month_avg_time' => $prevMonthAvgHours,
        ];

        $dischargeCharts = $this->dischargeChartSeries();
        $statusMix = $this->dischargeStatusMix();

        $physicians = DischargeClearance::query()
            ->select('attending_physician')
            ->distinct()
            ->orderBy('attending_physician')
            ->pluck('attending_physician');

        $departments = Admission::query()
            ->select('department')
            ->distinct()
            ->orderBy('department')
            ->pluck('department');

        $today = Carbon::now()->startOfDay();
        $yesterdayStart = Carbon::yesterday()->startOfDay();
        $yesterdayEnd = Carbon::yesterday()->endOfDay();

        $todayWaiting = DischargeClearance::where('status', 'Waiting Billing')->where('created_at', '>=', $today)->count();
        $yesterdayWaiting = DischargeClearance::where('status', 'Waiting Billing')->whereBetween('created_at', [$yesterdayStart, $yesterdayEnd])->count();

        $todayReady = DischargeClearance::where('status', 'Ready for Discharge')->where('created_at', '>=', $today)->count();
        $yesterdayReady = DischargeClearance::where('status', 'Ready for Discharge')->whereBetween('created_at', [$yesterdayStart, $yesterdayEnd])->count();

        $todayBilling = DischargeClearance::where('status', 'Waiting Billing')->where('last_updated', '>=', $today)->count();
        $yesterdayBilling = DischargeClearance::where('status', 'Waiting Billing')->whereBetween('last_updated', [$yesterdayStart, $yesterdayEnd])->count();

        $todayInsurance = DischargeClearance::where('status', 'Pending Insurance')->where('last_updated', '>=', $today)->count();
        $yesterdayInsurance = DischargeClearance::where('status', 'Pending Insurance')->whereBetween('last_updated', [$yesterdayStart, $yesterdayEnd])->count();

        $deltas = [
            'pending_clearances' => $yesterdayWaiting > 0 ? round((($todayWaiting - $yesterdayWaiting) / $yesterdayWaiting) * 100, 1) : 0,
            'approved_today' => $yesterdayReady > 0 ? round((($todayReady - $yesterdayReady) / $yesterdayReady) * 100, 1) : 0,
            'completed_today' => $yesterdayBilling > 0 ? round((($todayBilling - $yesterdayBilling) / $yesterdayBilling) * 100, 1) : 0,
            'cancelled_today' => $yesterdayInsurance > 0 ? round((($todayInsurance - $yesterdayInsurance) / $yesterdayInsurance) * 100, 1) : 0,
        ];

        // Data for the Open Clearance modal: patients + still-admitted stays.
        $patients = Patient::orderBy('last_name')->orderBy('first_name')->get(['id', 'patient_no', 'first_name', 'last_name']);
        $openAdmissions = Admission::with('patient:id,patient_no,first_name,last_name')
            ->where('status', 'Admitted')
            ->orderByDesc('admission_date')
            ->limit(100)
            ->get(['id', 'admission_no', 'patient_id', 'room', 'bed', 'attending_physician']);

        return view('pages.billing.discharge-clearance', compact(
            'clearances',
            'balanceSettled',
            'runningBills',
            'selectedClearance',
            'stats',
            'dischargeCharts',
            'statusMix',
            'physicians',
            'departments',
            'deltas',
            'patients',
            'openAdmissions'
        ));
    }

    /**
     * Open a discharge clearance for an admitted patient. One open
     * clearance per admission — the finalize flow closes it.
     */
    public function storeClearance(Request $request)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to manage discharges.');

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'room' => ['nullable', 'string', 'max:50'],
            'bed' => ['nullable', 'string', 'max:50'],
            'attending_physician' => ['nullable', 'string', 'max:255'],
            'discharge_date' => ['nullable', 'date'],
        ]);

        if (! empty($validated['admission_id'])) {
            $admission = Admission::find($validated['admission_id']);
            if ($admission && (int) $admission->patient_id !== (int) $validated['patient_id']) {
                return back()->withErrors(['admission_id' => 'The selected admission does not belong to the chosen patient.'])->withInput();
            }
            $open = DischargeClearance::where('admission_id', $admission->id)
                ->where('status', '!=', 'Ready for Discharge')
                ->first();
            if ($open) {
                return back()->withErrors(['admission_id' => "Admission {$admission->admission_no} already has an open clearance."])->withInput();
            }
        }

        $clearance = DischargeClearance::create([
            'patient_id' => $validated['patient_id'],
            'admission_id' => $validated['admission_id'] ?? null,
            'room' => $validated['room'] ?? null,
            'bed' => $validated['bed'] ?? null,
            'attending_physician' => $validated['attending_physician'] ?? null,
            'discharge_date' => $validated['discharge_date'] ?? null,
        ]);
        $clearance->forceFill(['status' => 'Waiting Billing', 'progress' => 0, 'last_updated' => now()])->save();

        $this->logBillingActivity($request, "Opened discharge clearance for patient #{$clearance->patient_id}".($clearance->admission ? " ({$clearance->admission->admission_no})" : ''), 'Info', json_encode(['clearance_id' => $clearance->id, 'patient_id' => $clearance->patient_id, 'admission_id' => $clearance->admission_id]));

        return back()->with('status', 'Discharge clearance opened and queued for billing review.');
    }

    public function receipts(Request $request)
    {
        abort_unless($request->user()->canAccessModule('billing'), 403, 'You do not have access to billing.');

        // withTrashed invoice: display-only, so voided invoice numbers
        // render labeled instead of '-'.
        $query = Payment::with(['patient', 'invoice' => fn ($q) => $q->withTrashed(), 'invoice.admission']);

        $this->applyPaymentFilters($query);

        $receipts = $query->orderByDesc('payment_date')->paginate(10)->withQueryString();

        $selectedReceiptId = $request->input('receipt_id');
        $selectedReceipt = $selectedReceiptId
            ? $receipts->firstWhere('id', (int) $selectedReceiptId)
            : $receipts->first();

        if ($request->ajax()) {
            return view('pages.billing.partials.receipt-results', [
                'receipts' => $receipts,
                'selectedReceipt' => $selectedReceipt,
                'selectedReceiptId' => $selectedReceipt?->id,
            ])->render();
        }

        $stats = [
            // Listed counts include every receipt row; money sums use the
            // collected lens (Completed only). Reversals stay visible and
            // labeled via their Refunded status, excluded from money.
            'issued' => Payment::whereDate('payment_date', today())->count(),
            'total_amount' => Payment::collected()->whereDate('payment_date', today())->sum('amount_paid'),
            'month_receipts' => Payment::whereMonth('payment_date', now()->month)->count(),
            'month_amount' => Payment::collected()->whereMonth('payment_date', now()->month)->sum('amount_paid'),
            'refunds' => Payment::reversals()->sum('amount_paid'),
            'average' => Payment::collected()->avg('amount_paid'),
            'net_collected' => Payment::collected()->whereMonth('payment_date', now()->month)->sum('amount_paid'),
        ];

        $receiptsCharts = $this->receiptsChartSeries();
        $methodBreakdown = $this->paymentSlices('payment_method');

        // Top receiving departments across the whole ledger (mirrors the
        // invoice department via each receipt's linked invoice).
        $deptBreakdown = Invoice::query()
            ->join('payments', function ($join) {
                $join->on('payments.invoice_id', '=', 'invoices.id')
                    ->where('payments.status', '=', 'Completed');
            })
            ->selectRaw("COALESCE(invoices.department, 'Unassigned') AS department, SUM(payments.amount_paid) AS amount")
            ->groupBy('department')
            ->orderByDesc('amount')
            ->limit(5)
            ->get();

        $methods = Payment::query()->select('payment_method')->distinct()->orderBy('payment_method')->pluck('payment_method');
        $payers = Payment::query()->select('payer')->distinct()->orderBy('payer')->pluck('payer');
        $departments = Invoice::query()->select('department')->distinct()->orderBy('department')->pluck('department');

        $recentReceipts = Payment::with(['patient', 'invoice.admission'])->orderByDesc('payment_date')->orderByDesc('id')->take(6)->get();

        // Compute deltas for receipts stats
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
        $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();
        $issuedThisMonth = Payment::where('payment_date', '>=', $startOfMonth)->count();
        $issuedLastMonth = Payment::whereBetween('payment_date', [$startOfLastMonth, $endOfLastMonth])->count();
        $amountThisMonth = (float) Payment::collected()->where('payment_date', '>=', $startOfMonth)->sum('amount_paid');
        $amountLastMonth = (float) Payment::collected()->whereBetween('payment_date', [$startOfLastMonth, $endOfLastMonth])->sum('amount_paid');
        $refundsThisMonth = (float) Payment::reversals()->where('payment_date', '>=', $startOfMonth)->sum('amount_paid');
        $refundsLastMonth = (float) Payment::reversals()->whereBetween('payment_date', [$startOfLastMonth, $endOfLastMonth])->sum('amount_paid');
        $collectedCountThisMonth = Payment::collected()->where('payment_date', '>=', $startOfMonth)->count();
        $collectedCountLastMonth = Payment::collected()->whereBetween('payment_date', [$startOfLastMonth, $endOfLastMonth])->count();
        $avgThisMonth = $collectedCountThisMonth > 0 ? $amountThisMonth / $collectedCountThisMonth : 0;
        $avgLastMonth = $collectedCountLastMonth > 0 ? $amountLastMonth / $collectedCountLastMonth : 0;

        // Today vs yesterday deltas
        $yesterday = Carbon::yesterday();
        $yesterdayStart = $yesterday->copy()->startOfDay();
        $yesterdayEnd = $yesterday->copy()->endOfDay();
        $todayIssued = Payment::whereDate('payment_date', today())->count();
        $yesterdayIssued = Payment::whereBetween('payment_date', [$yesterdayStart, $yesterdayEnd])->count();
        $todayAmount = (float) Payment::collected()->whereDate('payment_date', today())->sum('amount_paid');
        $yesterdayAmount = (float) Payment::collected()->whereBetween('payment_date', [$yesterdayStart, $yesterdayEnd])->sum('amount_paid');

        $deltas = [
            'issued_today' => $yesterdayIssued > 0 ? round((($todayIssued - $yesterdayIssued) / $yesterdayIssued) * 100, 1) : 0,
            'total_amount_today' => $yesterdayAmount > 0 ? round((($todayAmount - $yesterdayAmount) / $yesterdayAmount) * 100, 1) : 0,
            'issued' => $issuedLastMonth > 0 ? round((($issuedThisMonth - $issuedLastMonth) / $issuedLastMonth) * 100, 1) : 0,
            'total_amount' => $amountLastMonth > 0 ? round((($amountThisMonth - $amountLastMonth) / $amountLastMonth) * 100, 1) : 0,
            'month_receipts' => $issuedLastMonth > 0 ? round((($issuedThisMonth - $issuedLastMonth) / $issuedLastMonth) * 100, 1) : 0,
            'month_amount' => $amountLastMonth > 0 ? round((($amountThisMonth - $amountLastMonth) / $amountLastMonth) * 100, 1) : 0,
            'refunds' => $refundsLastMonth > 0 ? round((($refundsThisMonth - $refundsLastMonth) / $refundsLastMonth) * 100, 1) : 0,
            'average' => $avgLastMonth > 0 ? round((($avgThisMonth - $avgLastMonth) / $avgLastMonth) * 100, 1) : 0,
        ];

        return view('pages.billing.receipts', compact(
            'receipts',
            'stats',
            'receiptsCharts',
            'methodBreakdown',
            'deptBreakdown',
            'recentReceipts',
            'methods',
            'payers',
            'departments',
            'deltas',
            'selectedReceipt',
            'selectedReceiptId'
        ));
    }

    /**
     * CSV export of the filtered receipts list (same filters as the page,
     * applied by applyPaymentFilters).
     */
    public function exportReceipts(Request $request)
    {
        // Export requires Full access to the billing module.
        abort_unless(
            $request->user()->canEditModule('billing'),
            403,
            'You do not have permission to export receipt data.'
        );

        $query = Payment::with(['patient', 'invoice' => fn ($q) => $q->withTrashed(), 'invoice.admission']);

        $this->applyPaymentFilters($query);

        $receipts = $query->orderByDesc('payment_date')->get();

        // Issue #50 close-out: audit exports.
        $this->logBillingActivity($request, "Exported {$receipts->count()} receipts to CSV", 'Info', ['count' => $receipts->count()]);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="receipts-'.now()->format('Y-m-d').'.csv"',
        ];

        $callback = function () use ($receipts) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Receipt No', 'Invoice No', 'Patient No', 'Patient Name', 'Payment Date',
                'Payment Method', 'Payer', 'Amount Paid', 'Status', 'Reversal Type',
            ]);

            foreach ($receipts as $receipt) {
                $invoiceLabel = $receipt->invoice->invoice_no ?? '-';
                if ($receipt->invoice && $receipt->invoice->trashed()) {
                    $invoiceLabel .= ' (Voided)';
                }
                $reversalType = $receipt->status !== Payment::STATUS_REFUNDED
                    ? ''
                    : ($receipt->payment_method === 'Void' ? 'Void' : 'Refund');
                fputcsv($handle, [
                    $receipt->receipt_no,
                    $invoiceLabel,
                    $receipt->patient->patient_no ?? '',
                    $receipt->patient->full_name ?? '',
                    $receipt->payment_date?->format('Y-m-d'),
                    $receipt->payment_method,
                    $receipt->payer,
                    number_format((float) $receipt->amount_paid, 2, '.', ''),
                    $receipt->status,
                    $reversalType,
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function billingReports(Request $request)
    {
        abort_unless($request->user()->canAccessModule('billing'), 403, 'You do not have access to billing.');

        // The report filter bar was six dropdowns and two buttons that
        // submitted nothing: the selects carried no name attributes, the
        // "Apply" button was not in a form, and this method read no request
        // parameters. Every figure below therefore described the whole
        // ledger no matter what was selected. The filters are honoured now.
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'department' => ['nullable', 'string', 'max:255'],
            'payer' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['nullable', 'string', 'max:255'],
            'report_type' => ['nullable', Rule::in(['collections', 'outstanding', 'refunds'])],
        ]);

        $invoiceQuery = Invoice::with('patient')->orderByDesc('invoice_date');

        if (! empty($filters['date_from'])) {
            $invoiceQuery->whereDate('invoice_date', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $invoiceQuery->whereDate('invoice_date', '<=', $filters['date_to']);
        }
        if (! empty($filters['department'])) {
            $invoiceQuery->where('department', $filters['department']);
        }

        $invoices = $invoiceQuery->get();

        // Payer and method only exist on payments, so they narrow the
        // payment-derived figures rather than the invoice-derived ones.
        $paymentQuery = Payment::query();
        if (! empty($filters['date_from'])) {
            $paymentQuery->whereDate('payment_date', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $paymentQuery->whereDate('payment_date', '<=', $filters['date_to']);
        }
        if (! empty($filters['payer'])) {
            $paymentQuery->where('payer', $filters['payer']);
        }
        if (! empty($filters['payment_method'])) {
            $paymentQuery->where('payment_method', $filters['payment_method']);
        }

        $reportType = $filters['report_type'] ?? null;
        $scopeNote = $this->reportScopeNote($filters, $reportType);

        $byDept = $invoices->groupBy('department')->map(fn ($g) => [
            'name' => $g->first()->department ?? 'Unassigned',
            'billed' => $g->sum('total_amount'),
            // Invoice lens (renamed): paid amounts posted to invoices.
            // Matches the discharge finalize gate (outstanding = billed - paid).
            'collected' => $g->sum('paid_amount'),
            'invoice_paid' => $g->sum('paid_amount'),
            'outstanding' => $g->sum('total_amount') - $g->sum('paid_amount'),
            'count' => $g->count(),
        ])->sortByDesc('billed')->values();

        $grandBilled = (float) $invoices->sum('total_amount');
        $grandCollected = (float) $invoices->sum('paid_amount');
        $grandInvoicePaid = $grandCollected;
        // Payment lens: Completed payments only (reversals excluded, listed
        // separately). Honours the payer/method/date filters.
        $grandCollectedPayments = (float) (clone $paymentQuery)->where('status', Payment::STATUS_COMPLETED)->sum('amount_paid');
        $grandReversals = (float) (clone $paymentQuery)->where('status', Payment::STATUS_REFUNDED)->sum('amount_paid');

        // Donut palettes are shared with billing-reports.js legends.
        $deptPalette = ['#0AA66A', '#2563EB', '#F59E0B', '#7C5CFC', '#E0538A', '#0AA6C9', '#94A3B8'];
        $topDepartments = $byDept->take(7)->values();

        $reportsCharts = $this->billingReportsChartSeries();
        $reportsCharts['deptDonut'] = [
            'labels' => $topDepartments->pluck('name')->all(),
            'values' => $topDepartments->pluck('billed')->map(fn ($v) => (float) $v)->all(),
            'colors' => $topDepartments->map(fn ($_, $i) => $deptPalette[$i] ?? '#94A3B8')->all(),
        ];
        $donutBase = clone $paymentQuery;
        $reportsCharts['payerDonut'] = $this->slicesFrom($donutBase, 'payer', 3);
        $reportsCharts['methodDonut'] = $this->slicesFrom($donutBase, 'payment_method', 5);
        $reportsCharts['statusDonut'] = $this->statusMixFrom($invoices);

        // Compute deltas for billing reports
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
        $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();
        $billedThisMonth = (float) (clone $invoiceQuery)->where('invoice_date', '>=', $startOfMonth)->sum('total_amount');
        $billedLastMonth = (float) Invoice::whereBetween('invoice_date', [$startOfLastMonth, $endOfLastMonth])->sum('total_amount');
        $collectedThisMonth = (float) (clone $paymentQuery)->where('status', Payment::STATUS_COMPLETED)->where('payment_date', '>=', $startOfMonth)->sum('amount_paid');
        $collectedLastMonth = (float) (clone $paymentQuery)->where('status', Payment::STATUS_COMPLETED)->whereBetween('payment_date', [$startOfLastMonth, $endOfLastMonth])->sum('amount_paid');
        $invoicesThisMonth = (clone $invoiceQuery)->where('invoice_date', '>=', $startOfMonth)->count();
        $invoicesLastMonth = Invoice::whereBetween('invoice_date', [$startOfLastMonth, $endOfLastMonth])->count();
        $outstandingThisMonth = $billedThisMonth - $collectedThisMonth;
        $outstandingLastMonth = $billedLastMonth - $collectedLastMonth;
        $overdueThisMonth = (clone $invoiceQuery)->where('status', 'Overdue')->where('invoice_date', '>=', $startOfMonth)->count();
        $overdueLastMonth = Invoice::where('status', 'Overdue')->whereBetween('invoice_date', [$startOfLastMonth, $endOfLastMonth])->count();
        $paidThisMonth = (clone $invoiceQuery)->where('status', 'Paid')->where('invoice_date', '>=', $startOfMonth)->count();
        $paidLastMonth = Invoice::where('status', 'Paid')->whereBetween('invoice_date', [$startOfLastMonth, $endOfLastMonth])->count();

        $deltas = [
            'total_billed' => $billedLastMonth > 0 ? round((($billedThisMonth - $billedLastMonth) / $billedLastMonth) * 100, 1) : 0,
            'total_collected' => $collectedLastMonth > 0 ? round((($collectedThisMonth - $collectedLastMonth) / $collectedLastMonth) * 100, 1) : 0,
            'total_outstanding' => $outstandingLastMonth > 0 ? round((($outstandingThisMonth - $outstandingLastMonth) / abs($outstandingLastMonth)) * 100, 1) : 0,
            'invoices_generated' => $invoicesLastMonth > 0 ? round((($invoicesThisMonth - $invoicesLastMonth) / $invoicesLastMonth) * 100, 1) : 0,
            'overdue_invoices' => $overdueLastMonth > 0 ? round((($overdueThisMonth - $overdueLastMonth) / $overdueLastMonth) * 100, 1) : 0,
            'paid_invoices' => $paidLastMonth > 0 ? round((($paidThisMonth - $paidLastMonth) / $paidLastMonth) * 100, 1) : 0,
        ];

        return view('pages.billing.billing-reports', [
            'invoices' => $invoices,
            'byDept' => $byDept,
            'grandBilled' => $grandBilled,
            'grandCollected' => $grandCollected,
            'grandInvoicePaid' => $grandInvoicePaid,
            'grandCollectedPayments' => $grandCollectedPayments,
            'grandReversals' => $grandReversals,
            'grandOutstanding' => $grandBilled - $grandCollected,
            'grandCount' => $invoices->count(),
            'payerMix' => $reportsCharts['payerDonut'],
            'methodMix' => $reportsCharts['methodDonut'],
            'statusMix' => $reportsCharts['statusDonut'],
            'reportsCharts' => $reportsCharts,
            'deltas' => $deltas,
            // Filter options are built from what is actually on file rather
            // than a hardcoded list that silently went stale.
            'reportDepartments' => Invoice::whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
            'reportPayers' => Payment::whereNotNull('payer')->distinct()->orderBy('payer')->pluck('payer'),
            'reportMethods' => Payment::whereNotNull('payment_method')->distinct()->orderBy('payment_method')->pluck('payment_method'),
            'reportScopeNote' => $scopeNote,
            'reportFiltered' => count(array_filter($filters)) > 0,
        ]);
    }

    /**
     * Plain-English description of what the current report filter is showing,
     * so a filtered report is never mistaken for the whole ledger.
     */
    private function reportScopeNote(array $filters, ?string $reportType): string
    {
        $parts = [];

        if (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
            $parts[] = trim(($filters['date_from'] ?? 'start').' to '.($filters['date_to'] ?? 'today'));
        }
        if (! empty($filters['department'])) {
            $parts[] = $filters['department'];
        }
        if (! empty($filters['payer'])) {
            $parts[] = $filters['payer'];
        }
        if (! empty($filters['payment_method'])) {
            $parts[] = $filters['payment_method'].' payments';
        }
        $parts[] = match ($reportType) {
            'collections' => 'collections only',
            'outstanding' => 'outstanding only',
            'refunds' => 'refunds only',
            default => 'all activity',
        };

        return implode(', ', $parts);
    }

    /**
     * Store a new invoice with line items.
     *
     * Every invoice is now created as a Draft and stays that way until someone
     * with billing authority finalizes it. The create form used to carry a
     * status dropdown that defaulted to Unpaid but also offered Paid, so the
     * operator could mark a bill settled on the same screen that was inventing
     * its line items - producing a row claiming a patient had paid, with
     * paid_amount at 0 and no payment behind it. Status is no longer an input
     * to creating an invoice; it is derived from what actually happens to it.
     */
    public function storeInvoice(StoreInvoiceRequest $request)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to create invoices.');

        $validated = $request->validated();

        // If admission_id given, ensure it belongs to the selected patient
        if (! empty($validated['admission_id'])) {
            $admission = Admission::find($validated['admission_id']);
            if ($admission && (int) $admission->patient_id !== (int) $validated['patient_id']) {
                return back()->withErrors(['admission_id' => 'The selected admission does not belong to the chosen patient.'])->withInput();
            }
        }

        $pricing = BillingSettings::computeInvoiceTotal($validated['items']);
        $total = $pricing['total'];
        $invoiceDate = $validated['invoice_date'];
        $patientId = (int) $validated['patient_id'];
        $admissionId = $validated['admission_id'] ?? null;

        $invoice = DB::transaction(function () use ($validated, $pricing, $total, $invoiceDate, $patientId, $admissionId) {
            // Lock sequence generation inside transaction to prevent duplicate invoice_no under concurrency
            $invoiceNo = app(BillingSequence::class)->nextInvoiceNo();

            $inv = Invoice::create([
                'invoice_no' => $invoiceNo,
                'patient_id' => $patientId,
                'admission_id' => $admissionId,
                'department' => $validated['department'],
                'invoice_date' => $invoiceDate,
                'due_date' => BillingSettings::dueDateFor($invoiceDate)->toDateString(),
                'total_amount' => $total,
                'tax_rate' => $pricing['tax_rate'],
                'tax_amount' => $pricing['tax_amount'],
                'paid_amount' => 0,
                'status' => Invoice::STATUS_DRAFT,
                // Deliberately no open_draft_key here. That key is the
                // no-duplicates guarantee for *generated* bills, where two
                // people clicking Generate Bill for the same stay must land on
                // one document. A manually entered invoice is already an
                // explicit, individual act by a person, and two departments may
                // legitimately bill the same patient on the same day - so
                // reserving a per-stay key for these would block real work
                // without preventing any actual duplicate. BillGenerator is the
                // only writer of this column.
            ]);

            foreach ($validated['items'] as $item) {
                $inv->items()->create([
                    'description' => $item['description'],
                    'amount' => (float) $item['amount'],
                    // Typed by a person in this form, as opposed to generated
                    // from an EMR record. See BillGenerator for the other kind.
                    'source_type' => InvoiceItem::SOURCE_MANUAL,
                ]);
            }

            return $inv;
        });

        $this->logBillingActivity($request, "Created draft invoice {$invoice->invoice_no} for patient #{$invoice->patient_id} (PHP ".number_format($total, 2).')', 'Info', json_encode(['invoice_id' => $invoice->id, 'invoice_no' => $invoice->invoice_no, 'patient_id' => $invoice->patient_id, 'subtotal' => $pricing['subtotal'], 'tax_rate' => $pricing['tax_rate'], 'tax_amount' => $pricing['tax_amount'], 'total' => $total, 'due_date' => $invoice->due_date?->toDateString()]));

        return back()->with('status', "Draft invoice {$invoice->invoice_no} created (PHP ".number_format($total, 2).($pricing['tax_rate'] > 0 ? ", incl. {$pricing['tax_rate']}% VAT" : '').'). It is not yet receivable — review it and finalize it to post it.');
    }

    /**
     * Update an existing invoice (edit workflow).
     *
     * Only drafts are editable. A finalized invoice is a receivable someone
     * approved, and rewriting its lines after the fact would change what a
     * patient has been told they owe and what a claim was filed against. An
     * error on a posted invoice is corrected by voiding it (which needs
     * step-up authorization) and reissuing, so the original stays visible
     * instead of being quietly rewritten.
     */
    public function updateInvoice(UpdateInvoiceRequest $request, Invoice $invoice)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to edit invoices.');
        Gate::authorize('update', $invoice);

        // Resolve drafts explicitly: the global scope hides them, so the route
        // model binding above would never have produced one.
        $invoice = Invoice::withDrafts()->findOrFail($invoice->id);

        if (! $invoice->isDraft()) {
            return back()->withErrors([
                'status' => "Invoice {$invoice->invoice_no} is already finalized. Void it and reissue if it needs correcting.",
            ]);
        }

        $validated = $request->validated();

        if (! empty($validated['admission_id'])) {
            $admission = Admission::find($validated['admission_id']);
            if ($admission && (int) $admission->patient_id !== (int) $validated['patient_id']) {
                return back()->withErrors(['admission_id' => 'The selected admission does not belong to the chosen patient.'])->withInput();
            }
        }

        $pricing = BillingSettings::computeInvoiceTotal($validated['items']);
        $total = $pricing['total'];

        try {
            DB::transaction(function () use ($invoice, $validated, $pricing, $total) {
                // Pessimistic lock — prevents concurrent payment bumping paid_amount between check and update
                $locked = Invoice::withDrafts()->where('id', $invoice->id)->lockForUpdate()->firstOrFail();

                if ($total < (float) $locked->paid_amount) {
                    throw new \RuntimeException('Total amount cannot be less than already-paid amount (PHP '.number_format($locked->paid_amount, 2).'). Record a refund/adjustment instead.');
                }

                // A draft stays a draft. It was already asserted above, but the
                // assertion is outside this transaction, so re-check under the
                // lock: a finalize landing between the two must not be undone
                // by an edit that was submitted before it.
                if (! $locked->isDraft()) {
                    throw new \RuntimeException("Invoice {$locked->invoice_no} was finalized while you were editing it. Reload it and make your changes on a new draft.");
                }

                $locked->update([
                    'patient_id' => $validated['patient_id'],
                    'admission_id' => $validated['admission_id'] ?? null,
                    'department' => $validated['department'],
                    'invoice_date' => $validated['invoice_date'],
                    'due_date' => BillingSettings::dueDateFor($validated['invoice_date'])->toDateString(),
                    'total_amount' => $total,
                    'tax_rate' => $pricing['tax_rate'],
                    'tax_amount' => $pricing['tax_amount'],
                ]);

                // Replace line items atomically. The source record behind each
                // generated line is re-derived on regenerate, so an adjustment
                // made here is a human override - keep the link so the bill can
                // still explain itself.
                $locked->items()->delete();
                foreach ($validated['items'] as $item) {
                    $locked->items()->create([
                        'description' => $item['description'],
                        'amount' => (float) $item['amount'],
                        'source_type' => $item['source_type'] ?? InvoiceItem::SOURCE_MANUAL,
                        'source_id' => $item['source_id'] ?? null,
                        'catalog_item_id' => $item['catalog_item_id'] ?? null,
                        'quantity' => $item['quantity'] ?? null,
                        'unit_price' => $item['unit_price'] ?? null,
                    ]);
                }

                // Refresh outer model for logging/response
                $invoice->refresh();
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        $this->logBillingActivity($request, "Updated draft invoice {$invoice->invoice_no}", 'Info', json_encode(['invoice_id' => $invoice->id, 'invoice_no' => $invoice->invoice_no]));

        return back()->with('status', "Draft invoice {$invoice->invoice_no} updated. Finalize it to post it as a receivable.");
    }

    /**
     * Generate this patient's bill from the chart.
     *
     * Reachable from the Billing page and from the Discharge Clearance panel, and
     * both call BillGenerator::ensureDraft() - the same method, which returns the
     * existing draft for a stay rather than making a second one. That is why the
     * two buttons can never produce two invoices for one admission.
     *
     * Idempotency middleware is not the thing making that safe: it replays a repeat
     * of the *same* submission. Two people clicking for the same stay are two
     * different submissions, and the guarantee there comes from the unique index on
     * open_draft_key plus the patient row lock inside the generator.
     */
    public function generateBill(Request $request)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to generate invoices.');

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'admission_id' => ['nullable', 'exists:admissions,id'],
        ]);

        $patient = Patient::findOrFail($validated['patient_id']);
        $admission = ! empty($validated['admission_id']) ? Admission::find($validated['admission_id']) : null;

        if ($admission && (int) $admission->patient_id !== (int) $patient->id) {
            return back()->withErrors([
                'admission_id' => 'The selected admission does not belong to the chosen patient.',
            ])->withInput();
        }

        $result = app(BillGenerator::class)->ensureDraft($patient, $admission);
        $invoice = $result['invoice'];
        $charges = $result['charges'];

        if (! $invoice) {
            // Nothing priced means nothing was assembled. The gaps still have to be
            // named, because "no bill" on its own is not something a billing officer
            // can act on - they need to know which charge is missing a price.
            return back()->with(
                'status',
                'No chargeable activity found, so no draft was created.'
                .($charges->hasUnpriced() ? ' '.$this->unpricedNotice($charges) : '')
            );
        }

        $this->logBillingActivity(
            $request,
            $result['created']
                ? "Generated draft invoice {$invoice->invoice_no} for patient #{$patient->id} from the chart"
                : "Opened existing draft invoice {$invoice->invoice_no} for patient #{$patient->id}",
            'Info',
            json_encode([
                'invoice_id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no,
                'patient_id' => $patient->id,
                'admission_id' => $admission?->id,
                'created' => $result['created'],
                'lines' => $charges->count(),
                'unpriced' => count($charges->unpriced),
                'subtotal' => $charges->subtotal(),
            ])
        );

        $note = $charges->hasUnpriced()
            ? ' '.$this->unpricedNotice($charges)
            : '';

        return back()->with(
            'status',
            ($result['created']
                ? "Draft {$invoice->invoice_no} generated with {$charges->count()} line".($charges->count() === 1 ? '' : 's').'.'
                : "Draft {$invoice->invoice_no} already exists for this stay.").$note
        );
    }

    /**
     * Rebuild a draft from the chart, throwing away manual adjustments.
     *
     * Deliberately a separate action from generateBill: regenerating discards lines a
     * person typed by hand, which must be their decision and not a side effect of
     * pressing the same button twice.
     */
    public function regenerateBill(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to generate invoices.');

        try {
            $result = app(BillGenerator::class)->regenerate($invoice);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        $draft = $result['invoice'];
        $charges = $result['charges'];

        $this->logBillingActivity(
            $request,
            "Regenerated draft invoice {$draft->invoice_no} from the chart",
            'Warning',
            json_encode([
                'invoice_id' => $draft->id,
                'invoice_no' => $draft->invoice_no,
                'lines' => $charges->count(),
                'unpriced' => count($charges->unpriced),
                'subtotal' => $charges->subtotal(),
            ])
        );

        $note = $charges->hasUnpriced() ? ' '.$this->unpricedNotice($charges) : '';

        return back()->with(
            'status',
            "Draft {$draft->invoice_no} rebuilt from the chart with {$charges->count()} line".($charges->count() === 1 ? '' : 's').'. Any manual adjustments were discarded.'.$note
        );
    }

    private function unpricedNotice(ChargeSet $charges): string
    {
        $labels = collect($charges->unpriced)->pluck('description')->unique()->take(4);

        return count($charges->unpriced).' recorded charge'.(count($charges->unpriced) === 1 ? '' : 's')
            .' could not be priced and '.($labels->implode(', '))
            .' '.($labels->count() === 1 ? 'is' : 'are')
            .' not on the draft — nothing was billed at zero. Price them on the Price List page, then regenerate.';
    }

    /**
     * Post a reviewed draft as a receivable.
     *
     * This is the gate that makes automatic billing safe. Before it, an invoice
     * became money the instant it was inserted - which is why the create form
     * had to be a careful manual act. Now the assembled bill waits as a Draft,
     * invisible to every balance, KPI and the discharge gate, until someone with
     * billing authority re-proves who they are and says so.
     *
     * The step-up is the account's own second factor, so invoices.finalized_by
     * and the audit log both name the person who authorized the receivable. The
     * shared supervisor PIN that used to guard the reverse operation is gone in
     * the same change - see StepUp.
     *
     * Safe to double-click: a second call finds the invoice already finalized
     * and says so rather than reposting it.
     */
    public function finalizeInvoice(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to finalize invoices.');

        // withDrafts: the global scope hides drafts, so the route binding would
        // never resolve the very thing this action is for.
        $invoice = Invoice::withDrafts()->findOrFail($invoice->id);

        // Already-posted bills are a no-op, not an error: the finalize button
        // can legitimately be double-submitted, and the idempotency middleware
        // does not cover a second request after a redirect.
        if (! $invoice->isDraft()) {
            return back()->with('status', "Invoice {$invoice->invoice_no} is already finalized and receivable.");
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'code' => ['nullable', 'string', 'max:16'],
            'password' => ['nullable', 'string', 'max:255'],
        ], [
            'reason.required' => 'Say why this bill is being finalized - it is recorded in the audit log.',
        ]);

        $stepUp = new StepUp;
        $context = [
            'invoice_no' => $invoice->invoice_no,
            'invoice_id' => $invoice->id,
            'total_amount' => (float) $invoice->total_amount,
            'reason' => $validated['reason'],
        ];

        if (! $stepUp->canStepUp($request->user())) {
            return $this->stepUpDenied(
                $request,
                'Step-up verification requires multi-factor authentication, which is not set up on your account. Enrol in Profile → Security, or ask an administrator to relax the requirement.'
            );
        }

        if (! $stepUp->isFresh($request)) {
            // No second factor enrolled and the requirement is off: fall back
            // to the password, which is the step-up this app already uses for
            // its force-delete actions. Verified here rather than by a
            // `current_password` rule, because the alternative field is the
            // MFA code and only one of the two is present.
            if (! MfaService::hasEnabledMfa($request->user())) {
                if (! $request->filled('password') || ! Hash::check((string) $validated['password'], $request->user()->password)) {
                    AuditLogger::log('Failed step-up verification', 'Security', [
                        'step_up_action' => StepUp::ACTION_FINALIZE,
                    ] + $context, 'Warning', 'Failed', $request->user());

                    return $this->stepUpDenied($request, 'That password is not correct.');
                }

                $stepUp->markVerified($request, $request->user(), StepUp::ACTION_FINALIZE, $context, 'password');
            } elseif (! $stepUp->verify($request, (string) ($validated['code'] ?? ''), StepUp::ACTION_FINALIZE, $context)) {
                return $this->stepUpDenied($request, 'That verification code is not valid.');
            }
        }

        // The posting itself lives in InvoiceFinalizer so that the seeder posts
        // its bills through the same code. Step-up stays here, because
        // re-authentication belongs to the request and the person making it.
        $locked = (new InvoiceFinalizer)->finalize($invoice, $request->user(), $validated['reason']);

        $emailNote = $this->maybeEmailInvoice($locked);

        return back()->with('status', "Invoice {$invoice->invoice_no} finalized and posted as a receivable".($emailNote ? $emailNote : '.'));
    }

    /**
     * Denial message for a failed step-up, matching voidDenied()'s two shapes:
     * JSON callers get a 422, form callers get a flashed error.
     */
    private function stepUpDenied(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'errors' => ['step_up' => [$message]],
            ], 422);
        }

        return back()->withErrors(['step_up' => $message])->withInput();
    }

    /**
     * Record a payment against an invoice/patient.
     */
    public function storePayment(StorePaymentRequest $request)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to record payments.');

        $validated = $request->validated();
        $applyTo = $validated['apply_to'] ?? 'selected';

        if ($applyTo === 'selected' && ! empty($validated['invoice_id'])) {
            $tmpInvoice = Invoice::find($validated['invoice_id']);
            if ($tmpInvoice && (int) $tmpInvoice->patient_id !== (int) $validated['patient_id']) {
                return back()->withErrors(['invoice_id' => 'The selected invoice does not belong to the chosen patient.'])->withInput();
            }
        }

        // Money must not be taken against a bill nobody has reviewed. The
        // payment dropdown only offers receivables, so this is a guard against
        // a hand-posted invoice_id rather than a normal path — but without it
        // the lookup below would silently resolve a draft to null and post the
        // payment with no invoice attached.
        if (! empty($validated['invoice_id'])) {
            $target = Invoice::withDrafts()->find($validated['invoice_id']);

            if ($target && $target->isDraft()) {
                return back()->withErrors([
                    'invoice_id' => "Invoice {$target->invoice_no} is a draft. Finalize it before taking payment.",
                ])->withInput();
            }
        }

        // Settling a whole account in one submission is the common case at a
        // cashier window; the invoice dropdown could only ever retire one
        // bill, so a patient with three open invoices needed three
        // submissions and a wrong allocation was easy to make.
        if ($applyTo === 'all_open') {
            return $this->storePaymentAcrossInvoices($request, $validated);
        }

        $payment = null;
        try {
            $payment = DB::transaction(function () use ($validated) {
                $invoiceLocked = null;
                if (! empty($validated['invoice_id'])) {
                    $invoiceLocked = Invoice::where('id', $validated['invoice_id'])->lockForUpdate()->firstOrFail();
                    $outstanding = round((float) $invoiceLocked->total_amount - (float) $invoiceLocked->paid_amount, 2);
                    if (($validated['status'] ?? 'Completed') === 'Completed' && (float) $validated['amount_paid'] > $outstanding + 0.01) {
                        throw new \RuntimeException('Payment exceeds outstanding balance (PHP '.number_format($outstanding, 2).').');
                    }
                }

                $receiptNo = app(BillingSequence::class)->nextReceiptNo();
                // "Auto-generate receipt on full payment": ON (default) completes the
                // receipt immediately; OFF leaves it Pending for manual confirmation.
                // An explicit status choice in the form always wins.
                $status = $validated['status'] ?? (BillingSettings::autoGenerateReceipt() ? 'Completed' : 'Pending');

                $pay = Payment::create([
                    'receipt_no' => $receiptNo,
                    'invoice_id' => $validated['invoice_id'] ?? null,
                    'patient_id' => $validated['patient_id'],
                    'payment_date' => $validated['payment_date'],
                    'payment_method' => $validated['payment_method'],
                    'payer' => $validated['payer'] ?? 'Patient',
                    'amount_paid' => (float) $validated['amount_paid'],
                    'status' => $status,
                ]);

                if ($invoiceLocked && $status === 'Completed') {
                    $invoiceLocked->paid_amount = round((float) $invoiceLocked->paid_amount + (float) $pay->amount_paid, 2);
                    $balance = round((float) $invoiceLocked->total_amount - (float) $invoiceLocked->paid_amount, 2);
                    if ($balance <= 0.01) {
                        $invoiceLocked->status = 'Paid';
                        $invoiceLocked->paid_amount = (float) $invoiceLocked->total_amount;
                    } elseif ((float) $invoiceLocked->paid_amount > 0) {
                        $invoiceLocked->status = 'Partially Paid';
                    }
                    $invoiceLocked->save();
                }

                // Settling the last peso has to take an Overdue invoice back
                // out of that status, or a paid bill keeps showing as overdue
                // on the dashboard and in receivables.
                if ($invoiceLocked) {
                    $invoiceLocked->refreshOverdueStatus() && $invoiceLocked->save();
                }

                return $pay;
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['amount_paid' => $e->getMessage()])->withInput();
        }

        $this->logBillingActivity($request, "Recorded payment {$payment->receipt_no} (PHP ".number_format($payment->amount_paid, 2).") via {$payment->payment_method}", 'Info', json_encode(['payment_id' => $payment->id, 'receipt_no' => $payment->receipt_no, 'invoice_id' => $payment->invoice_id, 'patient_id' => $payment->patient_id, 'amount' => $payment->amount_paid]));

        // Only completed receipts move money. A Pending receipt is parked
        // until completePayment() turns it into a posting.
        if ($payment->status === Payment::STATUS_COMPLETED) {
            app(FinanceGlService::class)->paymentCompleted($payment);
        }

        return back()->with('status', "Payment {$payment->receipt_no} recorded successfully.");
    }

    /**
     * Apply one payment across every open invoice of a patient, oldest first.
     *
     * One receipt is written per invoice it retires, so each receipt still
     * points at the bill it paid and can be refunded on its own. Anything
     * left over once the open invoices are cleared becomes a single
     * patient-level advance payment rather than being silently dropped.
     */
    private function storePaymentAcrossInvoices(Request $request, array $validated)
    {
        $amount = round((float) $validated['amount_paid'], 2);
        $status = $validated['status'] ?? (BillingSettings::autoGenerateReceipt() ? 'Completed' : 'Pending');

        try {
            $result = DB::transaction(function () use ($validated, $amount, $status) {
                // Locked in a fixed order: two cashiers settling the same
                // patient's account concurrently would otherwise be able to
                // deadlock on a different row order.
                $invoices = Invoice::where('patient_id', $validated['patient_id'])
                    ->whereIn('status', ['Unpaid', 'Partially Paid', 'Overdue'])
                    ->orderBy('invoice_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($invoices->isEmpty()) {
                    throw new \RuntimeException('This patient has no open invoice to apply the payment to.');
                }

                $totalOpen = round($invoices->sum(fn ($i) => round((float) $i->total_amount - (float) $i->paid_amount, 2)), 2);

                if ($status === 'Completed' && $amount > $totalOpen + 0.01) {
                    throw new \RuntimeException('Payment exceeds the total outstanding balance of PHP '.number_format($totalOpen, 2).'.');
                }

                $receiptNo = fn () => app(BillingSequence::class)->nextReceiptNo();
                $common = [
                    'patient_id' => $validated['patient_id'],
                    'payment_date' => $validated['payment_date'],
                    'payment_method' => $validated['payment_method'],
                    'payer' => $validated['payer'] ?? 'Patient',
                    'status' => $status,
                ];

                $created = [];
                $applied = 0.0;

                if ($status === 'Completed') {
                    foreach ($invoices as $invoice) {
                        if ($amount - $applied <= 0.01) {
                            break;
                        }

                        $balance = round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2);
                        if ($balance <= 0.01) {
                            continue;
                        }

                        $appliedHere = min($amount - $applied, $balance);

                        $payment = Payment::create($common + [
                            'receipt_no' => $receiptNo(),
                            'invoice_id' => $invoice->id,
                            'amount_paid' => round($appliedHere, 2),
                        ]);

                        $invoice->paid_amount = round((float) $invoice->paid_amount + $appliedHere, 2);
                        $invoice->status = $invoice->paid_amount + 0.01 >= (float) $invoice->total_amount
                            ? 'Paid'
                            : 'Partially Paid';
                        // Still past its due date, so it stays in receivables
                        // even though a payment just landed on it.
                        $invoice->refreshOverdueStatus();
                        $invoice->save();

                        $applied = round($applied + $appliedHere, 2);
                        $created[] = $payment;
                    }
                } else {
                    // A pending receipt is not money yet, so it is parked at
                    // patient level and applied when it is completed.
                    $created[] = Payment::create($common + [
                        'receipt_no' => $receiptNo(),
                        'invoice_id' => null,
                        'amount_paid' => $amount,
                    ]);
                }

                $advance = 0.0;
                if ($status === 'Completed' && $amount - $applied > 0.01) {
                    $advance = round($amount - $applied, 2);
                    $created[] = Payment::create($common + [
                        'receipt_no' => $receiptNo(),
                        'invoice_id' => null,
                        'amount_paid' => $advance,
                    ]);
                }

                return ['payments' => $created, 'applied' => $applied, 'advance' => $advance, 'invoices' => $invoices->count()];
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['amount_paid' => $e->getMessage()])->withInput();
        }

        $this->logBillingActivity(
            $request,
            'Applied payment of PHP '.number_format($amount, 2)." across {$result['invoices']} open invoice(s) via {$validated['payment_method']}",
            'Info',
            json_encode([
                'patient_id' => $validated['patient_id'],
                'amount' => $amount,
                'applied' => $result['applied'],
                'advance' => $result['advance'],
                'receipts' => collect($result['payments'])->pluck('receipt_no')->all(),
            ])
        );

        // One receipt per retired invoice (plus any patient-level advance).
        // Each is its own GL posting, keyed by its receipt number.
        foreach ($result['payments'] as $createdPayment) {
            if ($createdPayment->status === Payment::STATUS_COMPLETED) {
                app(FinanceGlService::class)->paymentCompleted($createdPayment);
            }
        }

        $message = $result['advance'] > 0
            ? sprintf(
                'Payment applied: PHP %s across %d invoice(s), with PHP %s held as an advance.',
                number_format($result['applied'], 2),
                $result['invoices'],
                number_format($result['advance'], 2)
            )
            : sprintf('Payment of PHP %s applied across %d invoice(s).', number_format($result['applied'], 2), $result['invoices']);

        return back()->with('status', $message);
    }

    /**
     * Record an insurer's remittance against an approved claim.
     *
     * The credit was raised at approval time so the patient was not blocked
     * from discharge; this is where the money actually arrives. It converts
     * the credit into a real Payment and stamps the claim, which previously
     * had payment_status written exactly once in the whole codebase (to
     * 'Pending') and date_paid never written at all.
     */
    public function recordInsurancePayment(Request $request, InsuranceCredit $credit)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to record insurance payments.');

        $validated = $request->validate([
            'amount_received' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'payment_date' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:100'],
        ]);

        $amount = round((float) $validated['amount_received'], 2);

        try {
            $result = DB::transaction(function () use ($credit, $amount, $validated) {
                $locked = InsuranceCredit::where('id', $credit->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== InsuranceCredit::STATUS_PENDING) {
                    throw new \RuntimeException("This credit is {$locked->status} and cannot be settled again.");
                }

                $outstandingCredit = (float) $locked->amount;
                if ($amount > $outstandingCredit + 0.01) {
                    throw new \RuntimeException(sprintf(
                        'Remittance of PHP %s exceeds the outstanding insurance credit of PHP %s.',
                        number_format($amount, 2),
                        number_format($outstandingCredit, 2)
                    ));
                }

                $credit->loadMissing('claim');

                $payment = Payment::create([
                    'receipt_no' => app(BillingSequence::class)->nextReceiptNo(),
                    // Insurance money settles the claim, not a single invoice,
                    // so it is posted at patient level.
                    'invoice_id' => null,
                    'patient_id' => $locked->patient_id,
                    'payment_date' => $validated['payment_date'] ?? now()->toDateString(),
                    'payment_method' => 'Insurance',
                    'payer' => $locked->claim?->insurance_provider ?? 'Insurance',
                    'amount_paid' => $amount,
                    'status' => Payment::STATUS_COMPLETED,
                ]);

                $settleDate = $validated['payment_date'] ?? now()->toDateString();

                $locked->update([
                    'status' => InsuranceCredit::STATUS_SETTLED,
                    'payment_id' => $payment->id,
                    'settled_on' => $settleDate,
                    'note' => trim(($validated['reference_no'] ?? '') !== ''
                        ? 'Reference: '.$validated['reference_no']
                        : ($locked->note ?? null)),
                ]);

                $claim = $locked->claim;
                if ($claim) {
                    $fullySettled = $amount >= $outstandingCredit - 0.01;
                    $claim->update([
                        'payment_status' => $fullySettled ? 'Paid' : 'Partially Paid',
                        'date_paid' => $settleDate,
                        'next_action' => $fullySettled ? 'Reimbursed' : 'Awaiting remaining remittance',
                    ]);
                }

                return [
                    'payment' => $payment,
                    'claim' => $claim,
                    'fully_settled' => $amount >= $outstandingCredit - 0.01,
                ];
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['amount_received' => $e->getMessage()])->withInput();
        }

        $this->logBillingActivity(
            $request,
            "Recorded insurance remittance {$result['payment']->receipt_no} (PHP ".number_format($amount, 2).') for claim '.($result['claim']?->claim_no ?? '—'),
            'Info',
            json_encode([
                'payment_id' => $result['payment']->id,
                'receipt_no' => $result['payment']->receipt_no,
                'credit_id' => $credit->id,
                'claim_no' => $result['claim']?->claim_no,
                'amount' => $amount,
            ])
        );

        // Claim payout is this receipt, not a second journal entry: the claim
        // number travels as a link so the GL sees the reimbursement once.
        app(FinanceGlService::class)->paymentCompleted(
            $result['payment'],
            $result['claim']?->claim_no
        );

        return back()->with('status', $result['fully_settled']
            ? "Insurance remittance {$result['payment']->receipt_no} recorded. The claim is now marked as paid."
            : "Insurance remittance {$result['payment']->receipt_no} recorded. The claim is partially paid.");
    }

    /**
     * Complete a pending payment: applies it to the linked invoice under
     * row lock with the same overpayment guard as storePayment.
     */
    public function completePayment(Request $request, Payment $payment)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to record payments.');

        if ($payment->status !== 'Pending') {
            return back()->withErrors(['status' => "Payment {$payment->receipt_no} is already {$payment->status}."]);
        }

        try {
            DB::transaction(function () use ($payment) {
                $locked = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'Pending') {
                    throw new \RuntimeException("Payment {$locked->receipt_no} is already {$locked->status}.");
                }
                $invoiceLocked = $locked->invoice_id
                    ? Invoice::where('id', $locked->invoice_id)->lockForUpdate()->first()
                    : null;
                if ($invoiceLocked) {
                    $outstanding = round((float) $invoiceLocked->total_amount - (float) $invoiceLocked->paid_amount, 2);
                    if ((float) $locked->amount_paid > $outstanding + 0.01) {
                        throw new \RuntimeException('Payment exceeds outstanding balance (PHP '.number_format($outstanding, 2).').');
                    }
                    $invoiceLocked->paid_amount = round((float) $invoiceLocked->paid_amount + (float) $locked->amount_paid, 2);
                    $balance = round((float) $invoiceLocked->total_amount - (float) $invoiceLocked->paid_amount, 2);
                    $invoiceLocked->status = $balance <= 0.01 ? 'Paid' : 'Partially Paid';
                    if ($balance <= 0.01) {
                        $invoiceLocked->paid_amount = (float) $invoiceLocked->total_amount;
                    }
                    $invoiceLocked->save();
                }
                if ($invoiceLocked) {
                    $invoiceLocked->refreshOverdueStatus() && $invoiceLocked->save();
                }
                $locked->update(['status' => 'Completed']);
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        $this->logBillingActivity($request, "Completed payment {$payment->receipt_no}", 'Info', json_encode(['payment_id' => $payment->id, 'receipt_no' => $payment->receipt_no]));

        // The local model still holds Pending; refresh before deciding to post.
        if ($payment->refresh()->status === Payment::STATUS_COMPLETED) {
            app(FinanceGlService::class)->paymentCompleted($payment);
        }

        return back()->with('status', "Payment {$payment->receipt_no} completed and applied.");
    }

    /**
     * Finalize a discharge clearance — marks it Ready for Discharge (100% progress)
     * and closes the linked admission.
     */
    public function finalizeDischarge(Request $request, DischargeClearance $clearance)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to finalize discharges.');

        $clearance->load(['patient', 'admission']);

        if ($clearance->status === 'Ready for Discharge' && (int) $clearance->progress === 100) {
            return back()->with('status', 'Discharge is already finalized.');
        }

        // Checklist validation — Billing must not be pending; Insurance/Pharmacy/Lab must not be pending
        $nonReadyStatuses = ['Waiting Billing', 'Pending Insurance', 'Pending Pharmacy', 'Pending Laboratory'];
        if (in_array($clearance->status, $nonReadyStatuses, true)) {
            return $this->dischargeBlocked($request, 'status', 'Discharge cannot be finalized while status is "'.$clearance->status.'". Clear all department clearances first.');
        }

        // Outstanding balance — BLOCK when > 0 (owner requirement, issue #50).
        // Fast-path pre-check; the authoritative check runs inside the
        // transaction below under row locks to close the TOCTOU race where
        // an invoice/payment lands between check and finalize.
        //
        // Reads the shared PatientBalance, which also nets off approved
        // insurance. Previously this summed invoices only, so a patient whose
        // claim was fully approved still owed the full amount in cash.
        $balance = new PatientBalance;
        $outstanding = $balance->outstandingForDischarge($clearance->patient_id);
        if ($outstanding > PatientBalance::EPSILON) {
            return $this->dischargeBlocked($request, 'outstanding', 'Cannot finalize discharge with outstanding balance PHP '.number_format($outstanding, 2).'. Settle all invoices before discharge.');
        }

        // Which field a block belongs to. Every RuntimeException thrown inside
        // the transaction used to be reported as 'outstanding', so a pending
        // checklist was mislabelled as a balance problem.
        $blockedKey = 'outstanding';

        try {
            DB::transaction(function () use ($clearance, &$blockedKey) {
                // Pessimistic lock to prevent double finalize
                $locked = DischargeClearance::where('id', $clearance->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'Ready for Discharge' && (int) $locked->progress === 100) {
                    return;
                }
                if (in_array($locked->status, ['Waiting Billing', 'Pending Insurance', 'Pending Pharmacy', 'Pending Laboratory'], true)) {
                    $blockedKey = 'status';
                    throw new \RuntimeException('Discharge cannot be finalized while status is "'.$locked->status.'". Clear all department clearances first.');
                }
                // Issue #50 Secure Design — tracked checklist must be all
                // Cleared. Missing rows (legacy clearances) are created as
                // Pending, which blocks until explicitly cleared.
                foreach (DischargeChecklistItem::TYPES as $type) {
                    DischargeChecklistItem::firstOrCreate(
                        ['clearance_id' => $locked->id, 'type' => $type],
                        ['status' => DischargeChecklistItem::STATUS_PENDING]
                    );
                }
                $pendingItems = DischargeChecklistItem::where('clearance_id', $locked->id)
                    ->where('status', '!=', DischargeChecklistItem::STATUS_CLEARED)
                    ->pluck('type')
                    ->all();
                if ($pendingItems !== []) {
                    $blockedKey = 'checklist';
                    throw new \RuntimeException('Cannot finalize discharge with pending clearances: '.implode(', ', $pendingItems).'. Clear all department checklists first.');
                }
                // Authoritative outstanding check under lock: locking the
                // patient's invoice rows serializes against storePayment /
                // updateInvoice row locks, so concurrent charges cannot slip
                // through after the pre-check above.
                // Authoritative outstanding check under lock. Locking the
                // patient's invoice rows serializes against storePayment /
                // updateInvoice row locks, so concurrent charges cannot slip
                // through after the pre-check above. The arithmetic itself
                // comes from the shared PatientBalance so this gate, the
                // ledger and the statement of account cannot disagree — the
                // old inline sum ignored payments settled at patient level
                // (including insurance), which blocked valid discharges.
                Invoice::where('patient_id', $locked->patient_id)->lockForUpdate()->get(['id']);
                $lockedOutstanding = (new PatientBalance)->outstandingForDischarge($locked->patient_id);
                if ($lockedOutstanding > PatientBalance::EPSILON) {
                    throw new \RuntimeException('Cannot finalize discharge with outstanding balance PHP '.number_format($lockedOutstanding, 2).'. Settle all invoices before discharge.');
                }
                // Use forceFill for guarded status/progress fields (not mass-assignable from request)
                $locked->forceFill([
                    'status' => 'Ready for Discharge',
                    'progress' => 100,
                    'last_updated' => now(),
                    'discharge_date' => $locked->discharge_date ?? now()->toDateString(),
                ])->save();

                if ($locked->admission) {
                    $admissionLocked = Admission::where('id', $locked->admission->id)->lockForUpdate()->first();
                    if ($admissionLocked) {
                        $admissionLocked->update([
                            'discharge_date' => $admissionLocked->discharge_date ?? now(),
                            'status' => 'Discharged',
                        ]);
                    }
                }
                // Registry mirror of the admit-time sync in storeAdmission.
                Patient::where('id', $locked->patient_id)->update(['status' => 'Discharged']);
                $clearance->refresh();
                $clearance->load(['patient', 'admission']);
            });
        } catch (\RuntimeException $e) {
            return $this->dischargeBlocked($request, $blockedKey, $e->getMessage());
        }

        $this->logBillingActivity($request, "Finalized discharge for {$clearance->patient->full_name} ({$clearance->patient->patient_no}) — ".($clearance->admission->admission_no ?? 'no admission'), 'Info', json_encode(['clearance_id' => $clearance->id, 'patient_id' => $clearance->patient_id, 'admission_id' => $clearance->admission_id, 'outstanding_balance' => $outstanding]));

        return back()->with('status', 'Discharge finalized for '.$clearance->patient->full_name.'.');
    }

    /**
     * Patient-level outstanding balance.
     *
     * Now a thin delegate to PatientBalance. It used to be its own
     * implementation (sum(total) - sum(paid) over invoices) that the ledger,
     * the statement of account and the dashboard KPI each duplicated with
     * subtly different definitions.
     */
    private function patientOutstanding(?int $patientId): float
    {
        return (new PatientBalance)->outstanding($patientId);
    }

    /**
     * Per-patient bill state for the discharge clearance panel.
     *
     * Answers the question the Billing checklist step actually turns on: has this
     * patient's bill been raised, is a draft sitting waiting on someone, and what
     * do they still owe?
     *
     * The balance comes from PatientBalance rather than a raw SUM over the
     * invoices table. The two disagree whenever insurance is involved - this one
     * subtracts approved coverage, the other does not - and a hint that says
     * "balance outstanding" beside a gate that is about to wave the patient
     * through is worse than no hint at all.
     *
     * @return array<int, array{draft: Invoice|null, receivables: int, outstanding: float, settled: bool}>
     */
    private function billStateMapForClearances($clearances): array
    {
        $patientIds = collect($clearances instanceof Paginator
            ? $clearances->items()
            : $clearances)
            ->map(fn ($c) => $c->patient_id ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($patientIds)) {
            return [];
        }

        $drafts = Invoice::drafts()
            ->whereIn('patient_id', $patientIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('patient_id');

        // No withDrafts(): a receivables count that included drafts would tell a
        // reviewer a patient owes money for a bill nobody has approved.
        $receivableCounts = Invoice::query()
            ->whereIn('patient_id', $patientIds)
            ->selectRaw('patient_id, COUNT(*) as total')
            ->groupBy('patient_id')
            ->pluck('total', 'patient_id');

        $balance = new PatientBalance;
        $state = [];

        foreach ($patientIds as $id) {
            $outstanding = $balance->outstandingForDischarge((int) $id);
            $state[$id] = [
                'draft' => $drafts->get($id)?->first(),
                'receivables' => (int) ($receivableCounts[$id] ?? 0),
                'outstanding' => $outstanding,
                'settled' => $outstanding <= PatientBalance::EPSILON,
            ];
        }

        return $state;
    }

    /**
     * Live per-stay running bills for the clearances on screen, keyed by
     * admission id. Read-only previews (RunningBill writes nothing), so the
     * panel can show the pre-discharge total while the stay is still open.
     *
     * @return array<int, array<string,mixed>>
     */
    private function runningBillsForClearances($clearances): array
    {
        $items = $clearances instanceof Paginator
            ? $clearances->items()
            : (is_iterable($clearances) ? collect($clearances)->all() : []);

        $admissions = [];
        foreach ($items as $clearance) {
            $admission = $clearance->admission ?? null;
            if (! $admission) {
                continue;
            }
            // The clearance already carries the patient; reuse it so the
            // preview does not reload the same row per admission.
            if (! $admission->relationLoaded('patient') && $clearance->relationLoaded('patient') && $clearance->patient) {
                $admission->setRelation('patient', $clearance->patient);
            }
            $admissions[(int) $admission->id] = $admission;
        }

        if (empty($admissions)) {
            return [];
        }

        return app(RunningBill::class)->forAdmissions(array_values($admissions));
    }

    /**
     * Printable running-bill slip for one stay. Read-only: pricing the chart
     * must never create a draft or move a balance.
     */
    public function runningBillSlip(Request $request, Admission $admission)
    {
        abort_unless($request->user()->canAccessModule('billing'), 403, 'You do not have access to billing.');

        $admission->load(['patient']);
        $running = app(RunningBill::class)->forAdmission($admission);

        $this->logBillingActivity(
            $request,
            "Viewed running bill slip for admission {$admission->admission_no}",
            'Info',
            json_encode(['admission_id' => $admission->id, 'patient_id' => $admission->patient_id])
        );

        return view('pages.billing.running-bill-slip', [
            'admission' => $admission,
            'patient' => $admission->patient,
            'running' => $running,
        ]);
    }

    /**
     * Hard block response for finalizeDischarge denials (issue #50).
     * JSON/API callers get a literal 422; web form posts redirect back
     * with the message in the error bag. Either way the discharge is NOT
     * finalized and a direct POST cannot bypass the check.
     */
    private function dischargeBlocked(Request $request, string $key, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => [$key => [$message]]], 422);
        }

        return back()->withErrors([$key => $message]);
    }

    /**
     * Mark one tracked checklist item Cleared (issue #50 Secure Design).
     */
    public function clearChecklistItem(Request $request, DischargeChecklistItem $item)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to clear checklist items.');

        $item->load('clearance');
        if ($item->clearance && $item->clearance->status === 'Ready for Discharge' && (int) $item->clearance->progress === 100) {
            return back()->withErrors(['checklist' => 'Clearance is already finalized; the checklist is locked.']);
        }

        $item->update([
            'status' => DischargeChecklistItem::STATUS_CLEARED,
            'cleared_by' => $request->user()->name ?? $request->user()->email,
            'cleared_at' => now(),
        ]);
        $this->advanceClearanceWorkflow($item->clearance);

        $this->logBillingActivity($request, "Cleared {$item->type} checklist for clearance #{$item->clearance_id}", 'Info', json_encode(['item_id' => $item->id, 'clearance_id' => $item->clearance_id, 'type' => $item->type]));

        return back()->with('status', "{$item->type} clearance marked Cleared.");
    }

    /**
     * Reopen one tracked checklist item back to Pending.
     */
    public function reopenChecklistItem(Request $request, DischargeChecklistItem $item)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to reopen checklist items.');

        $item->load('clearance');
        if ($item->clearance && $item->clearance->status === 'Ready for Discharge' && (int) $item->clearance->progress === 100) {
            return back()->withErrors(['checklist' => 'Clearance is already finalized; the checklist is locked.']);
        }

        $item->update([
            'status' => DischargeChecklistItem::STATUS_PENDING,
            'cleared_by' => null,
            'cleared_at' => null,
        ]);
        $this->advanceClearanceWorkflow($item->clearance);

        $this->logBillingActivity($request, "Reopened {$item->type} checklist for clearance #{$item->clearance_id}", 'Warning', json_encode(['item_id' => $item->id, 'clearance_id' => $item->clearance_id, 'type' => $item->type]));

        return back()->with('status', "{$item->type} clearance reopened as Pending.");
    }

    /**
     * Advance a clearance along Waiting Billing → Pending Insurance →
     * Pending Pharmacy → Pending Laboratory → Ready for Review as its
     * department checklist items clear (or move back when reopened).
     * Progress mirrors the cleared share; finalize takes it from there.
     */
    private function advanceClearanceWorkflow(?DischargeClearance $clearance): void
    {
        if (! $clearance || ($clearance->status === 'Ready for Discharge' && (int) $clearance->progress === 100)) {
            return;
        }

        $items = $clearance->checklistItems()->get(['type', 'status'])->keyBy('type');
        $waitingFor = [
            'Billing' => 'Waiting Billing',
            'Insurance' => 'Pending Insurance',
            'Pharmacy' => 'Pending Pharmacy',
            'Lab' => 'Pending Laboratory',
        ];
        $cleared = 0;
        $status = 'Ready for Review';
        foreach (DischargeChecklistItem::TYPES as $type) {
            if (($items[$type]->status ?? null) === DischargeChecklistItem::STATUS_CLEARED) {
                $cleared++;

                continue;
            }
            $status = $waitingFor[$type];
            break;
        }

        $clearance->forceFill([
            'status' => $status,
            'progress' => (int) round(($cleared / max(1, count(DischargeChecklistItem::TYPES))) * 100),
            'last_updated' => now(),
        ])->save();
    }

    /**
     * Notify the patient that their discharge clearance is ready. Uses
     * the SMS log transport when SMS notifications are ON.
     */
    public function notifyClearancePatient(Request $request, DischargeClearance $clearance)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to manage discharges.');

        $clearance->loadMissing('patient');
        $phone = trim((string) ($clearance->patient->contact_number ?? ''));
        if ($phone !== '' && NotificationSettings::sendSms($phone, "Your discharge clearance is {$clearance->status}.")) {
            $this->logBillingActivity($request, "Notified patient for clearance #{$clearance->id}", 'Info', json_encode(['clearance_id' => $clearance->id]));

            return back()->with('status', 'Patient notified (SMS logged).');
        }

        return back()->withErrors(['notify' => 'Could not notify: SMS notifications are off or the patient has no contact number.']);
    }

    /**
     * Refund a completed payment: records a Refunded reversal and backs
     * the amount out of the linked invoice (floored at zero, status
     * recomputed). Requires step-up authorization, like invoice voids.
     *
     * A `reason` is now required here too. It was not before, which meant the
     * one financial reversal that could move cash without an explanation was
     * also the one that left no record of why.
     */
    public function refundPayment(Request $request, Payment $payment)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to record payments.');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'code' => ['nullable', 'string', 'max:16'],
            'password' => ['nullable', 'string', 'max:255'],
        ], [
            'reason.required' => 'Say why this payment is being refunded - it is recorded in the audit log.',
        ]);

        if ($payment->status === 'Refunded') {
            return back()->withErrors(['status' => "Payment {$payment->receipt_no} is already refunded."]);
        }
        if ($payment->status !== 'Completed') {
            return back()->withErrors(['status' => 'Only completed payments can be refunded. Complete the payment first.']);
        }

        if ($denied = $this->requireStepUp($request, StepUp::ACTION_REFUND, [
            'receipt_no' => $payment->receipt_no,
            'payment_id' => $payment->id,
            'amount' => (float) $payment->amount_paid,
            'reason' => $validated['reason'],
        ])) {
            return $denied;
        }

        DB::transaction(function () use ($payment) {
            $locked = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();
            $reversal = Payment::create([
                'receipt_no' => app(BillingSequence::class)->nextReceiptNo(),
                'invoice_id' => $locked->invoice_id,
                'patient_id' => $locked->patient_id,
                'payment_date' => now()->toDateString(),
                'payment_method' => $locked->payment_method,
                'payer' => $locked->payer,
                'amount_paid' => (float) $locked->amount_paid,
                'status' => 'Refunded',
            ]);
            $locked->update(['status' => 'Refunded']);

            // GL reversal: DR AR / CR cash. The original receipt stays in the
            // GL as history; the new Refunded receipt carries the reversal.
            app(FinanceGlService::class)->paymentRefunded($reversal, $locked);

            if ($locked->invoice_id) {
                $invoiceLocked = Invoice::where('id', $locked->invoice_id)->lockForUpdate()->first();
                if ($invoiceLocked) {
                    $invoiceLocked->paid_amount = max(0, round((float) $invoiceLocked->paid_amount - (float) $locked->amount_paid, 2));
                    $paid = (float) $invoiceLocked->paid_amount;
                    $total = (float) $invoiceLocked->total_amount;
                    $invoiceLocked->status = $paid <= 0 ? 'Unpaid' : ($paid < $total ? 'Partially Paid' : 'Paid');
                    $invoiceLocked->save();
                }
            }

            $this->logBillingActivity(request(), "Refunded payment {$locked->receipt_no} as {$reversal->receipt_no}", 'Warning', json_encode(['payment_id' => $locked->id, 'reversal_no' => $reversal->receipt_no]));
        });

        return back()->with('status', "Payment {$payment->receipt_no} refunded.");
    }

    /**
     * Step-up gate shared by void, restore and refund.
     *
     * This replaced a single shared supervisor PIN: one bcrypt hash in the
     * settings table that any member of staff who knew it could use, recording
     * nobody. A financial correction whose audit trail cannot say who authorized
     * it is not an audit trail, so the secret became the operator's own second
     * factor and the attribution became real.
     *
     * @param  string  $action  one of the StepUp::ACTION_* constants
     * @param  array<string,mixed>  $context  what is being authorized
     */
    private function requireStepUp(Request $request, string $action, array $context): mixed
    {
        $stepUp = new StepUp;

        if (! $stepUp->canStepUp($request->user())) {
            return $this->stepUpDenied(
                $request,
                'This action requires multi-factor authentication, which is not set up on your account. Enrol in Profile to Security first.'
            );
        }

        // A fresh verification from moments ago covers a burst of related work -
        // clearing a queue of bills - without demanding a code per row. It stays
        // bound to this account, so a session that changed user does not inherit
        // the previous user's step-up.
        if ($stepUp->isFresh($request)) {
            return null;
        }

        if (! MfaService::hasEnabledMfa($request->user())) {
            // No second factor enrolled and the requirement is off, so fall back
            // to the password: the step-up this application already uses for its
            // two force-delete actions.
            $password = (string) $request->input('password', '');

            if ($password === '' || ! Hash::check($password, $request->user()->password)) {
                return $this->stepUpDenied(
                    $request,
                    'Confirm this action with your MFA code or your password.'
                );
            }

            $stepUp->markVerified($request, $request->user(), $action, $context, 'password');

            return null;
        }

        if (! $stepUp->verify($request, (string) $request->input('code', ''), $action, $context)) {
            return $this->stepUpDenied($request, 'That verification code is not valid.');
        }

        return null;
    }

    /**
     * Discard a superseded draft into the archive.
     *
     * Only superseded drafts are eligible (stale against the chart, covered
     * by a finalized bill, or duplicated by another draft for the same
     * stay) — the stay's sole current draft can never be discarded, and
     * finalized invoices leave through a controlled void instead. A
     * mandatory reason is recorded and the draft key is cleared first, so
     * the unique index frees up and the discarded row can never be
     * mistaken for the stay's live draft again.
     */
    public function discardDraft(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to discard drafts.');

        $invoice = Invoice::withDrafts()->findOrFail($invoice->id);

        if ($invoice->trashed()) {
            return back()->with('status', "Draft {$invoice->invoice_no} is already discarded.");
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $eligibility = app(ArchiveEligibility::class)->forDraft($invoice);

        if (! $eligibility['eligible']) {
            return back()->withErrors(['draft' => implode(' ', $eligibility['blocks'])])->withInput();
        }

        try {
            DB::transaction(function () use ($request, $invoice, $validated) {
                $locked = Invoice::withDrafts()->where('id', $invoice->id)->lockForUpdate()->firstOrFail();

                if (! $locked->isDraft()) {
                    throw new \RuntimeException("Invoice {$locked->invoice_no} is no longer a draft.");
                }

                $eligibility = app(ArchiveEligibility::class)->forDraft($locked);

                if (! $eligibility['eligible']) {
                    throw new \RuntimeException(implode(' ', $eligibility['blocks']));
                }

                $locked->forceFill(['open_draft_key' => null])->save();
                $locked->delete();

                ArchiveEvents::record(
                    $locked,
                    'draft',
                    'Billing & Discharge',
                    ArchiveEvent::ACTION_DISCARD,
                    $validated['reason'],
                    $request->user(),
                    $locked->invoice_no
                );
            });
        } catch (\RuntimeException $e) {
            return back()->withErrors(['draft' => $e->getMessage()])->withInput();
        }

        $this->logBillingActivity($request, "Discarded superseded draft {$invoice->invoice_no}", 'Warning', json_encode(['invoice_id' => $invoice->id, 'invoice_no' => $invoice->invoice_no, 'reason' => $validated['reason']]));

        return back()->with('status', "Draft {$invoice->invoice_no} discarded to the archive.");
    }

    /**
     * Void an invoice (issue #50 Secure Design).
     *
     * Requires Full billing access plus step-up authorization: the operator's own
     * MFA code, or their password when no second factor is enrolled. This used to
     * be a shared supervisor PIN held in the settings table, which anyone who knew
     * it could use and which recorded nobody.
     *
     * Records a Refunded reversal payment and soft-deletes the invoice so it drops
     * out of ledger sums while history is preserved. Full before/after diff goes
     * to the audit log.
     */
    public function voidInvoice(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to void invoices.');
        if ($invoice->trashed()) {
            return $this->voidDenied($request, 'Invoice is already voided.');
        }

        // A draft was never a receivable, so voiding it - which writes a reversal
        // payment and hides the invoice behind a step-up authorization - would be
        // the wrong instrument for discarding an unreviewed bill.
        if ($invoice->isDraft()) {
            return back()->withErrors([
                'status' => "Invoice {$invoice->invoice_no} is still a draft, so there is nothing to void. Discard it instead.",
            ]);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'code' => ['nullable', 'string', 'max:16'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        if ($denied = $this->requireStepUp($request, StepUp::ACTION_VOID, [
            'invoice_no' => $invoice->invoice_no,
            'invoice_id' => $invoice->id,
            'total_amount' => (float) $invoice->total_amount,
            'paid_amount' => (float) $invoice->paid_amount,
            'reason' => $validated['reason'],
        ])) {
            return $denied;
        }

        $payment = null;
        DB::transaction(function () use ($request, $invoice, $validated, &$payment) {
            $locked = Invoice::withDrafts()->where('id', $invoice->id)->lockForUpdate()->firstOrFail();
            $before = $locked->only(['invoice_no', 'patient_id', 'total_amount', 'paid_amount', 'status']);

            $payment = Payment::create([
                'receipt_no' => app(BillingSequence::class)->nextReceiptNo(),
                'invoice_id' => $locked->id,
                'patient_id' => $locked->patient_id,
                'payment_date' => now()->toDateString(),
                'payment_method' => 'Void',
                'payer' => 'System',
                'amount_paid' => (float) $locked->paid_amount,
                'status' => 'Refunded',
            ]);

            // Two entries: remove the receivable/revenue recognition, then
            // reverse any cash that had been collected against it. A voided
            // unpaid bill only produces the first entry.
            app(FinanceGlService::class)->invoiceVoided($locked);
            app(FinanceGlService::class)->paymentRefunded($payment, null);

            $locked->delete();

            ArchiveEvents::record(
                $locked,
                'invoice',
                'Billing & Discharge',
                ArchiveEvent::ACTION_ARCHIVE,
                $validated['reason'],
                $request->user(),
                $locked->invoice_no
            );

            $this->logBillingActivity($request, "Voided invoice {$locked->invoice_no} (reason: {$validated['reason']})", 'Warning', json_encode([
                'invoice_id' => $locked->id,
                'before' => $before,
                'after' => ['deleted' => true, 'reversal_receipt' => $payment->receipt_no, 'reversed_amount' => $before['paid_amount'], 'reason' => $validated['reason']],
            ]));
        });

        return back()->with('status', "Invoice {$invoice->invoice_no} voided. Reversal recorded as {$payment->receipt_no}.");
    }

    /**
     * Pre-condition denial for void/restore, before any step-up is attempted.
     *
     * Kept separate from stepUpDenied() because these are state errors - already
     * voided, not voided - and not failed verifications. Error key stays
     * `supervisor_pin` for compatibility with the existing callers and tests; the
     * PIN is gone but the key is what a JS caller is still reading.
     */
    private function voidDenied(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => ['supervisor_pin' => [$message]]], 422);
        }

        return back()->withErrors(['supervisor_pin' => $message]);
    }

    /**
     * Archive Center owns the listing now; this route stays as a deep link.
     * Invoices are archive-only: no force-delete path exists (financial
     * retention), so the only action here is un-void/restore.
     */
    public function archivedInvoices(Request $request)
    {
        return redirect()->route('archive.center', ['module' => 'bdms', 'search' => $request->input('search')]);
    }

    /**
     * Un-void (restore) a voided invoice. Same step-up as voiding, because it
     * re-admits the invoice into the receivable book. The original reversal
     * payment is intentionally kept as immutable financial history - Refunded rows
     * stay out of sums.
     */
    public function restoreInvoice(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to restore invoices.');

        if (! $invoice->trashed()) {
            return $this->voidDenied($request, 'Invoice is not voided.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'code' => ['nullable', 'string', 'max:16'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        if ($denied = $this->requireStepUp($request, StepUp::ACTION_RESTORE, [
            'invoice_no' => $invoice->invoice_no,
            'invoice_id' => $invoice->id,
            'total_amount' => (float) $invoice->total_amount,
            'reason' => $validated['reason'],
        ])) {
            return $denied;
        }

        $invoiceNo = $invoice->invoice_no;

        DB::transaction(function () use ($request, $invoice, $validated) {
            $locked = Invoice::withTrashed()->where('id', $invoice->id)->lockForUpdate()->firstOrFail();
            if (! $locked->trashed()) {
                return;
            }

            $locked->restore();

            // A restored finalized bill re-enters the receivable book and needs
            // a re-posting entry. A restored draft never was a receivable.
            if (! $locked->isDraft()) {
                app(FinanceGlService::class)->invoiceRestored($locked);

                // Voiding a paid bill also reversed its cash (DR AR / CR cash).
                // Restore must reinstate that leg or the GL keeps the cash
                // "returned" while the bill stands again. Keyed by the void
                // receipt, so repeat void/restore cycles stay idempotent.
                $voidReversal = Payment::where('invoice_id', $locked->id)
                    ->where('payment_method', 'Void')
                    ->where('status', Payment::STATUS_REFUNDED)
                    ->where('amount_paid', '>', 0)
                    ->latest('id')
                    ->first();
                if ($voidReversal) {
                    app(FinanceGlService::class)->paymentRestored($voidReversal, $locked);
                }
            }

            // Un-discarding a draft revives its draft key only when the stay
            // has no live draft holding it; otherwise the restored draft
            // behaves like a manual draft (regenerable, never colliding).
            if ($locked->isDraft() && ! $locked->open_draft_key) {
                $key = Invoice::draftKey((int) $locked->patient_id, $locked->admission_id, $locked->invoice_date?->toDateString());
                $taken = Invoice::withDrafts()->where('open_draft_key', $key)->exists();
                if (! $taken) {
                    $locked->forceFill(['open_draft_key' => $key])->save();
                }
            }

            ArchiveEvents::record(
                $locked,
                'invoice',
                'Billing & Discharge',
                ArchiveEvent::ACTION_RESTORE,
                $validated['reason'],
                $request->user(),
                $locked->invoice_no
            );

            $this->logBillingActivity($request, "Restored invoice {$locked->invoice_no} (reason: {$validated['reason']})", 'Warning', json_encode([
                'invoice_id' => $locked->id,
                'action' => 'un-void',
                'reason' => $validated['reason'],
            ]));
        });

        return back()->with('status', "Invoice {$invoiceNo} restored.");
    }

    /**
     * CSV export of the filtered invoice list (same filters as billing() page).
     */
    public function exportInvoices(Request $request)
    {
        abort_unless($request->user()->canEditModule('billing'), 403, 'You do not have permission to export invoice data.');

        // Mirrors billing(), drafts included: an export that silently dropped the
        // bills currently awaiting review would understate what is outstanding.
        $query = Invoice::withDrafts()->with(['patient', 'admission']);
        $search = trim((string) $request->input('search'));
        $status = $request->input('status');
        $department = $request->input('department');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $minAmount = $request->input('min_amount');
        $maxAmount = $request->input('max_amount');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }
        if (in_array($status, Invoice::ALL_STATUSES, true)) {
            $query->where('status', $status);
        }
        if ($department !== null && $department !== '') {
            $query->where('department', $department);
        }
        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $query->whereDate('invoice_date', '>=', $dateFrom);
        }
        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $query->whereDate('invoice_date', '<=', $dateTo);
        }
        if ($minAmount !== null && is_numeric($minAmount)) {
            $query->where('total_amount', '>=', (float) $minAmount);
        }
        if ($maxAmount !== null && is_numeric($maxAmount)) {
            $query->where('total_amount', '<=', (float) $maxAmount);
        }

        $invoices = $query->orderByDesc('invoice_date')->get();

        // Issue #50 close-out: audit exports (overwrite + audit log tradeoff).
        $this->logBillingActivity($request, "Exported {$invoices->count()} invoices to CSV", 'Info', ['count' => $invoices->count()]);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="invoices-'.now()->format('Y-m-d').'.csv"',
        ];

        $callback = function () use ($invoices) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Invoice No', 'Patient No', 'Patient Name', 'Admission No', 'Department', 'Invoice Date', 'Total Amount', 'Paid Amount', 'Balance', 'Status']);
            foreach ($invoices as $invoice) {
                fputcsv($handle, [
                    $invoice->invoice_no,
                    $invoice->patient->patient_no ?? '',
                    $invoice->patient->full_name ?? '',
                    $invoice->admission->admission_no ?? '',
                    $invoice->department,
                    $invoice->invoice_date?->format('Y-m-d'),
                    number_format((float) $invoice->total_amount, 2, '.', ''),
                    number_format((float) $invoice->paid_amount, 2, '.', ''),
                    number_format((float) $invoice->balance, 2, '.', ''),
                    $invoice->status,
                ]);
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Email the invoice copy when System Settings > Billing >
     * "Send invoice copy to patient email" is ON. Never throws: missing
     * email, misconfigured mailer, and transport errors only skip + note.
     */
    private function maybeEmailInvoice(Invoice $invoice): string
    {
        if (! NotificationSettings::email()) {
            return '';
        }
        if (! BillingSettings::sendInvoiceEmail()) {
            return '';
        }

        try {
            $invoice->loadMissing('patient');
            $email = trim((string) ($invoice->patient->email ?? ''));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return ' Email skipped (no patient email).';
            }
            Mail::to($email)->send(new InvoiceCreated($invoice));

            return " Emailed to {$email}.";
        } catch (\Throwable $e) {
            report($e);

            return ' Email skipped (mailer error).';
        }
    }

    private function logBillingActivity(Request $request, string $action, string $severity = 'Info', array|string|null $details = null): void
    {
        AuditLogger::log($action, 'Billing & Discharge', $details, $severity, 'Success', $request->user());
    }

    /**
     * Seven day buckets ("Y-m-d" => "M d") ending on the most recent record
     * date of the given column (falling back to today on an empty table) so
     * seeded/demo data still renders meaningful trends.
     */
    private function weekDates(string $table, string $column): array
    {
        $max = \DB::table($table)->max($column);
        $anchor = $max ? Carbon::parse($max)->startOfDay() : now()->startOfDay();

        $dates = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $anchor->copy()->subDays($i);
            $dates[$day->toDateString()] = $day->format('M d');
        }

        return $dates;
    }

    private function emptySeries(array $dates, int|float $fill = 0): array
    {
        return array_fill_keys(array_keys($dates), $fill);
    }

    /**
     * Group payments by the given column, returning the biggest slices plus
     * an "Others" remainder, each with a chart color.
     */
    private function paymentSlices(string $column, int $take = 5): array
    {
        return $this->slicesFrom(Payment::collected(), $column, $take);
    }

    /**
     * Same as paymentSlices(), but over a caller-supplied base query so a
     * filtered report's donuts describe the filtered set rather than the
     * whole ledger.
     */
    private function slicesFrom($base, string $column, int $take = 5): array
    {
        // SECURITY: whitelist column to prevent raw SQL injection via interpolated identifier
        if (! in_array($column, ['payment_method', 'payer'], true)) {
            throw new \InvalidArgumentException('Invalid payment slice column.');
        }

        $palette = ['#0AA66A', '#2563EB', '#F59E0B', '#7C5CFC', '#0AA6C9'];

        $groups = (clone $base)
            ->where('status', Payment::STATUS_COMPLETED)
            ->selectRaw("COALESCE(`{$column}`, 'Unknown') AS slice_name, SUM(amount_paid) AS slice_total")
            ->groupBy('slice_name')
            ->orderByDesc('slice_total')
            ->get();

        $top = $groups->take($take);
        $othersTotal = (float) $groups->skip($take)->sum('slice_total');

        $slices = $top->map(fn ($group, $i) => [
            'name' => $group->slice_name,
            'value' => (float) $group->slice_total,
            'color' => $palette[$i] ?? '#94A3B8',
        ])->values()->all();

        if ($othersTotal > 0) {
            $slices[] = ['name' => 'Others', 'value' => $othersTotal, 'color' => '#94A3B8'];
        }

        return $slices;
    }

    private function invoiceStatusMix(): array
    {
        return $this->statusMixFrom(null);
    }

    /**
     * Status mix for the billing donut.
     *
     * Keeps the default scope, so drafts are excluded: this donut describes
     * the receivable book, and a bill nobody has approved is not part of it.
     * Draft counts are surfaced separately on the page instead.
     */
    private function statusMixFrom($invoices = null): array
    {
        $query = Invoice::query();
        if ($invoices !== null) {
            $query->whereIn('id', $invoices->pluck('id'));
        }

        $counts = $query
            ->selectRaw('status, COUNT(*) AS status_count')
            ->groupBy('status')
            ->pluck('status_count', 'status');

        $colors = [
            'Paid' => '#0AA66A',
            'Partially Paid' => '#2563EB',
            'Unpaid' => '#F59E0B',
            'Overdue' => '#D62828',
        ];

        $mix = [];
        foreach ($colors as $status => $color) {
            $count = (int) ($counts[$status] ?? 0);
            if ($count > 0) {
                $mix[] = ['name' => $status, 'value' => $count, 'color' => $color];
            }
        }

        // Any status outside the standard workflow still gets a slice.
        foreach ($counts as $status => $count) {
            if (! array_key_exists($status, $colors) && (int) $count > 0) {
                $mix[] = ['name' => $status, 'value' => (int) $count, 'color' => '#94A3B8'];
            }
        }

        return $mix;
    }

    private function dischargeStatusMix(): array
    {
        $counts = DischargeClearance::query()
            ->selectRaw('status, COUNT(*) AS status_count')
            ->groupBy('status')
            ->pluck('status_count', 'status');

        $colors = [
            'Ready for Discharge' => '#0AA66A',
            'Waiting Billing' => '#F59E0B',
            'Pending Insurance' => '#7C5CFC',
            'Pending Pharmacy' => '#D62828',
            'Pending Laboratory' => '#2563EB',
        ];

        $mix = [];
        foreach ($colors as $status => $color) {
            $count = (int) ($counts[$status] ?? 0);
            if ($count > 0) {
                $mix[] = ['name' => $status, 'value' => $count, 'color' => $color];
            }
        }

        foreach ($counts as $status => $count) {
            if (! array_key_exists($status, $colors) && (int) $count > 0) {
                $mix[] = ['name' => $status, 'value' => (int) $count, 'color' => '#94A3B8'];
            }
        }

        return $mix;
    }

    private function billingChartSeries(): array
    {
        $dates = $this->weekDates('invoices', 'invoice_date');
        $windowStart = Carbon::parse(array_key_first($dates))->startOfDay();

        $collections = $this->emptySeries($dates);
        Payment::collected()->get(['payment_date', 'amount_paid'])->each(function ($payment) use (&$collections) {
            $key = $payment->payment_date?->toDateString();
            if ($key !== null && isset($collections[$key])) {
                $collections[$key] += (float) $payment->amount_paid;
            }
        });

        $generated = $this->emptySeries($dates);
        $paid = $this->emptySeries($dates);
        $overdue = $this->emptySeries($dates);
        $collectionDaysSum = $this->emptySeries($dates);
        $collectionDaysCount = $this->emptySeries($dates);
        $billedDelta = $this->emptySeries($dates);

        Invoice::where('invoice_date', '>=', $windowStart->toDateString())
            ->get(['invoice_date', 'status', 'total_amount', 'updated_at'])
            ->each(function ($invoice) use (&$generated, &$paid, &$overdue, &$collectionDaysSum, &$collectionDaysCount, &$billedDelta) {
                $key = $invoice->invoice_date?->toDateString();

                if ($key === null || ! isset($generated[$key])) {
                    return;
                }

                $generated[$key]++;
                $billedDelta[$key] += (float) $invoice->total_amount;

                if ($invoice->status === 'Paid') {
                    $paid[$key]++;
                    $collectionDaysSum[$key] += max(0, $invoice->invoice_date->diffInDays($invoice->updated_at));
                    $collectionDaysCount[$key]++;
                }

                if ($invoice->status === 'Overdue') {
                    $overdue[$key]++;
                }
            });

        // Running outstanding balance across the window (billed - collected).
        $billedRunning = (float) Invoice::where('invoice_date', '<', $windowStart->toDateString())->sum('total_amount');
        $collectedRunning = (float) Payment::collected()->where('payment_date', '<', $windowStart->toDateString())->sum('amount_paid');

        $outstanding = [];
        foreach (array_keys($dates) as $key) {
            $billedRunning += $billedDelta[$key];
            $collectedRunning += $collections[$key];
            $outstanding[$key] = round($billedRunning - $collectedRunning, 2);
        }

        return [
            'labels' => array_values($dates),
            'revenue' => array_map(fn ($v) => round($v, 2), array_values($collections)),
            'outstanding' => array_values($outstanding),
            'invoicesGenerated' => array_values($generated),
            'paidInvoices' => array_values($paid),
            'overdueInvoices' => array_values($overdue),
            'avgCollectionDays' => array_map(
                fn ($sum, $count) => $count > 0 ? round($sum / $count, 1) : 0,
                array_values($collectionDaysSum),
                array_values($collectionDaysCount)
            ),
        ];
    }

    private function paymentsChartSeries(): array
    {
        $dates = $this->weekDates('payments', 'payment_date');

        $collections = $this->emptySeries($dates);
        $success = $this->emptySeries($dates);
        $pending = $this->emptySeries($dates);
        $refunds = $this->emptySeries($dates);
        $amountSum = $this->emptySeries($dates);
        $amountCount = $this->emptySeries($dates);
        $processingSum = $this->emptySeries($dates);
        $processingCount = $this->emptySeries($dates);

        Payment::get(['payment_date', 'status', 'amount_paid', 'created_at', 'updated_at'])
            ->each(function ($payment) use (&$collections, &$success, &$pending, &$refunds, &$amountSum, &$amountCount, &$processingSum, &$processingCount) {
                $key = $payment->payment_date?->toDateString();

                if ($key === null || ! isset($collections[$key])) {
                    return;
                }

                // Collected lens: Completed payments only. Pending rows are
                // listed but excluded; Refunded rows are labeled reversals
                // tracked in $refunds below.
                if ($payment->status === 'Completed') {
                    $collections[$key] += (float) $payment->amount_paid;
                    $amountSum[$key] += (float) $payment->amount_paid;
                    $amountCount[$key]++;
                }

                if ($payment->status === 'Completed') {
                    $success[$key]++;
                    $processingSum[$key] += max(0, $payment->created_at->diffInMinutes($payment->updated_at));
                    $processingCount[$key]++;
                } elseif ($payment->status === 'Pending') {
                    $pending[$key]++;
                } elseif ($payment->status === 'Refunded') {
                    $refunds[$key] += (float) $payment->amount_paid;
                }
            });

        return [
            'labels' => array_values($dates),
            'collections' => array_map(fn ($v) => round($v, 2), array_values($collections)),
            'success' => array_values($success),
            'pending' => array_values($pending),
            'refunds' => array_map(fn ($v) => round($v, 2), array_values($refunds)),
            'average' => array_map(
                fn ($sum, $count) => $count > 0 ? round($sum / $count, 2) : 0,
                array_values($amountSum),
                array_values($amountCount)
            ),
            'processing' => array_map(
                fn ($sum, $count) => $count > 0 ? round($sum / $count, 1) : 0,
                array_values($processingSum),
                array_values($processingCount)
            ),
        ];
    }

    private function receiptsChartSeries(): array
    {
        $dates = $this->weekDates('payments', 'payment_date');

        $issued = $this->emptySeries($dates);
        $amount = $this->emptySeries($dates);
        $refunds = $this->emptySeries($dates);
        $amountSum = $this->emptySeries($dates);
        $amountCount = $this->emptySeries($dates);

        Payment::get(['payment_date', 'status', 'amount_paid'])
            ->each(function ($payment) use (&$issued, &$amount, &$refunds, &$amountSum, &$amountCount) {
                $key = $payment->payment_date?->toDateString();

                if ($key === null || ! isset($issued[$key])) {
                    return;
                }

                $issued[$key]++;
                // Money arms use the collected lens (Completed only);
                // reversals stay visible in lists, excluded from money.
                if ($payment->status === 'Completed') {
                    $amount[$key] += (float) $payment->amount_paid;
                    $amountSum[$key] += (float) $payment->amount_paid;
                    $amountCount[$key]++;
                }

                if ($payment->status === 'Refunded') {
                    $refunds[$key] += (float) $payment->amount_paid;
                }
            });

        // Month-style cards trend better as cumulative figures.
        $issuedCumulative = [];
        $amountCumulative = [];
        $refundsCumulative = [];
        $runningIssued = 0;
        $runningAmount = 0.0;
        $runningRefunds = 0.0;

        foreach (array_keys($dates) as $key) {
            $runningIssued += $issued[$key];
            $runningAmount += $amount[$key];
            $runningRefunds += $refunds[$key];

            $issuedCumulative[$key] = $runningIssued;
            $amountCumulative[$key] = round($runningAmount, 2);
            $refundsCumulative[$key] = round($runningRefunds, 2);
        }

        return [
            'labels' => array_values($dates),
            'issued' => array_values($issued),
            'issuedTrend' => array_values($issuedCumulative),
            'amountTrend' => array_values($amountCumulative),
            'refundsTrend' => array_values($refundsCumulative),
            'amount' => array_map(fn ($v) => round($v, 2), array_values($amount)),
            'average' => array_map(
                fn ($sum, $count) => $count > 0 ? round($sum / $count, 2) : 0,
                array_values($amountSum),
                array_values($amountCount)
            ),
        ];
    }

    private function dischargeChartSeries(): array
    {
        $dates = $this->weekDates('discharge_clearances', 'created_at');

        $waiting = $this->emptySeries($dates);
        $ready = $this->emptySeries($dates);
        $insurance = $this->emptySeries($dates);
        $pharmacy = $this->emptySeries($dates);
        $hoursSum = $this->emptySeries($dates);
        $hoursCount = $this->emptySeries($dates);

        DischargeClearance::get(['status', 'created_at', 'last_updated'])
            ->each(function ($clearance) use (&$waiting, &$ready, &$insurance, &$pharmacy, &$hoursSum, &$hoursCount) {
                $key = $clearance->created_at?->toDateString();

                if ($key === null || ! isset($waiting[$key])) {
                    return;
                }

                switch ($clearance->status) {
                    case 'Waiting Billing':
                        $waiting[$key]++;
                        break;
                    case 'Ready for Discharge':
                        $ready[$key]++;
                        break;
                    case 'Pending Insurance':
                        $insurance[$key]++;
                        break;
                    case 'Pending Pharmacy':
                        $pharmacy[$key]++;
                        break;
                }

                if ($clearance->status === 'Ready for Discharge') {
                    $hoursSum[$key] += max(0, $clearance->created_at->diffInHours($clearance->last_updated ?? $clearance->created_at));
                    $hoursCount[$key]++;
                }
            });

        return [
            'labels' => array_values($dates),
            'waiting' => array_values($waiting),
            'ready' => array_values($ready),
            'insurance' => array_values($insurance),
            'pharmacy' => array_values($pharmacy),
            'avgTimeHours' => array_map(
                fn ($sum, $count) => $count > 0 ? round($sum / $count, 1) : 0,
                array_values($hoursSum),
                array_values($hoursCount)
            ),
        ];
    }

    private function billingReportsChartSeries(): array
    {
        $dates = $this->weekDates('invoices', 'invoice_date');
        $windowStart = Carbon::parse(array_key_first($dates))->startOfDay();

        $billedDelta = $this->emptySeries($dates);
        $billSum = $this->emptySeries($dates);
        $billCount = $this->emptySeries($dates);

        Invoice::where('invoice_date', '>=', $windowStart->toDateString())
            ->get(['invoice_date', 'total_amount'])
            ->each(function ($invoice) use (&$billedDelta, &$billSum, &$billCount) {
                $key = $invoice->invoice_date?->toDateString();

                if ($key === null || ! isset($billedDelta[$key])) {
                    return;
                }

                $billedDelta[$key] += (float) $invoice->total_amount;
                $billSum[$key] += (float) $invoice->total_amount;
                $billCount[$key]++;
            });

        $collected = $this->emptySeries($dates);
        $refunds = $this->emptySeries($dates);

        Payment::get(['payment_date', 'status', 'amount_paid'])
            ->each(function ($payment) use (&$collected, &$refunds) {
                $key = $payment->payment_date?->toDateString();

                if ($key === null || ! isset($collected[$key])) {
                    return;
                }

                // Collected lens: Completed only; reversals labeled below.
                if ($payment->status === 'Completed') {
                    $collected[$key] += (float) $payment->amount_paid;
                }

                if ($payment->status === 'Refunded') {
                    $refunds[$key] += (float) $payment->amount_paid;
                }
            });

        $billedRunning = (float) Invoice::where('invoice_date', '<', $windowStart->toDateString())->sum('total_amount');
        $collectedRunning = (float) Payment::collected()->where('payment_date', '<', $windowStart->toDateString())->sum('amount_paid');

        $outstanding = [];
        $rate = [];

        foreach (array_keys($dates) as $key) {
            $billedRunning += $billedDelta[$key];
            $collectedRunning += $collected[$key];

            $outstanding[$key] = round($billedRunning - $collectedRunning, 2);
            $rate[$key] = $billedRunning > 0 ? round(($collectedRunning / $billedRunning) * 100, 1) : 0;
        }

        return [
            'labels' => array_values($dates),
            'billed' => array_map(fn ($v) => round($v, 2), array_values($billedDelta)),
            'collected' => array_map(fn ($v) => round($v, 2), array_values($collected)),
            'outstanding' => array_values($outstanding),
            'refunds' => array_map(fn ($v) => round($v, 2), array_values($refunds)),
            'rate' => array_values($rate),
            'avgBill' => array_map(
                fn ($sum, $count) => $count > 0 ? round($sum / $count, 2) : 0,
                array_values($billSum),
                array_values($billCount)
            ),
        ];
    }
}
