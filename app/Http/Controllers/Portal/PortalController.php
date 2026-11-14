<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Admission;
use App\Models\DataSubjectRequest;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\PatientAccount;
use App\Models\PatientNotification;
use App\Models\Payment;
use App\Models\Prescription;
use App\Models\Setting;
use App\Policies\Portal\PortalRecordPolicy;
use App\Services\AuditLogger;
use App\Services\PasswordPolicy;
use App\Services\PatientBalance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Patient Portal: the patient's own records, nothing else's.
 *
 * Every list is scoped to the verified linked patient_id and every
 * single-record view passes PortalRecordPolicy — ownership is enforced on
 * the backend per request, never by hidden buttons. Clinical and billing
 * rows are strictly read-only; corrections travel through data-subject
 * requests. Only Released labs and Dispensed prescriptions are visible,
 * matching the billable-state rule the rest of the system already uses:
 * anything not yet handed over is not shown.
 */
class PortalController extends Controller
{
    private function account(): PatientAccount
    {
        /** @var PatientAccount $account */
        $account = Auth::guard('patient')->user();

        return $account;
    }

    private function patientId(): int
    {
        return (int) $this->account()->patient_id;
    }

    /**
     * Backend ownership check. 404 (not 403) when the row exists but is
     * not theirs, so record IDs cannot be probed for existence.
     */
    private function authorizeOwnership(object $record): void
    {
        abort_unless(
            (new PortalRecordPolicy)->view($this->account(), $record),
            404
        );
    }

    // ---- Waiting room ------------------------------------------------------

    public function pending(): View
    {
        return view('portal.pending', ['account' => Auth::guard('patient')->user()]);
    }

    // ---- Dashboard ----------------------------------------------------------

    public function dashboard(): View
    {
        $patientId = $this->patientId();

        $balance = new PatientBalance;

        return view('portal.dashboard', [
            'patient' => $this->account()->patient()->firstOrFail(),
            'visits' => Admission::where('patient_id', $patientId)->count(),
            'labCount' => LaboratoryRequest::where('patient_id', $patientId)->where('status', 'Released')->count(),
            'rxCount' => Prescription::where('patient_id', $patientId)->where('status', 'Dispensed')->count(),
            'outstanding' => $balance->outstanding($patientId),
            'openRequests' => DataSubjectRequest::where('patient_id', $patientId)
                ->whereIn('status', [DataSubjectRequest::STATUS_SUBMITTED, DataSubjectRequest::STATUS_IN_REVIEW])
                ->count(),
            'unreadNotifications' => PatientNotification::where('patient_id', $patientId)
                ->where('status', PatientNotification::STATUS_APPROVED)
                ->count(),
        ]);
    }

    // ---- My Records ----------------------------------------------------------

    public function records(Request $request): View
    {
        $admissions = Admission::with('patient:id,patient_no,first_name,last_name')
            ->where('patient_id', $this->patientId())
            ->orderByDesc('admission_date')
            ->paginate(10)
            ->withQueryString();

        return view('portal.records', ['admissions' => $admissions]);
    }

    public function showAdmission(Admission $admission): View
    {
        abort_if((int) $admission->patient_id !== $this->patientId(), 404);
        $this->authorizeOwnership($admission);
        // Everything the detail page reads, eager-loaded: lazy loading is
        // an exception outside production.
        $admission->loadMissing([
            'patient:id,patient_no,first_name,middle_name,last_name,birth_date,gender,blood_type,height_cm,weight_kg',
            'patient.conditions:id,patient_id,condition,diagnosis_date,status,severity',
            'patient.allergies:id,patient_id,allergen,reaction,severity,date_identified',
            'patient.surgeries:id,patient_id,procedure,surgery_date,surgeon,facility',
            'patient.immunizations:id,patient_id,vaccine,date_administered,next_due,status',
        ]);

        return view('portal.admission', ['admission' => $admission]);
    }

    // ---- Lab results (Released only) ------------------------------------------

    public function labs(): View
    {
        $labs = LaboratoryRequest::with('results')
            ->where('patient_id', $this->patientId())
            ->where('status', 'Released')
            ->orderByDesc('date_requested')
            ->paginate(10)
            ->withQueryString();

        return view('portal.labs', ['labs' => $labs]);
    }

    public function showLab(LaboratoryRequest $lab): View
    {
        abort_if((int) $lab->patient_id !== $this->patientId() || $lab->status !== 'Released', 404);
        $this->authorizeOwnership($lab);
        $lab->loadMissing('results');

        return view('portal.lab', ['lab' => $lab]);
    }

    // ---- Prescriptions (Dispensed only) ------------------------------------------

    public function prescriptions(): View
    {
        $prescriptions = Prescription::with('items')
            ->where('patient_id', $this->patientId())
            ->where('status', 'Dispensed')
            ->orderByDesc('date_prescribed')
            ->paginate(10)
            ->withQueryString();

        return view('portal.prescriptions', ['prescriptions' => $prescriptions]);
    }

    public function showPrescription(Prescription $prescription): View
    {
        abort_if((int) $prescription->patient_id !== $this->patientId() || $prescription->status !== 'Dispensed', 404);
        $this->authorizeOwnership($prescription);
        $prescription->loadMissing('items');

        return view('portal.prescription', ['prescription' => $prescription]);
    }

    // ---- Billing (own finalized invoices, receipts, balance) ----------

    public function billing(): View
    {
        $patientId = $this->patientId();
        $balance = new PatientBalance;

        $invoices = Invoice::with('items')
            ->where('patient_id', $patientId)
            ->orderByDesc('invoice_date')
            ->paginate(10)
            ->withQueryString();

        $payments = Payment::where('patient_id', $patientId)
            ->where('status', Payment::STATUS_COMPLETED)
            ->orderByDesc('payment_date')
            ->take(10)
            ->get();

        $insuranceCovered = $balance->insuranceCovered($patientId);

        return view('portal.billing', [
            'invoices' => $invoices,
            'payments' => $payments,
            'billed' => $balance->billed($patientId),
            'paid' => $balance->paid($patientId),
            'insuranceCovered' => $insuranceCovered,
            'outstanding' => $balance->outstanding($patientId),
        ]);
    }

    public function showInvoice(Invoice $invoice): View
    {
        abort_if((int) $invoice->patient_id !== $this->patientId(), 404);
        // Drafts are unreviewed internal work, never patient-facing.
        abort_if($invoice->isDraft(), 404);
        $this->authorizeOwnership($invoice);
        $invoice->loadMissing(['items', 'admission:id,admission_no']);

        return view('portal.invoice', ['invoice' => $invoice]);
    }

    // ---- Notifications (approved, addressed to them, nothing else) ----------

    public function notifications(): View
    {
        // Only Approved rows for this patient. Draft/Withdrawn rows and
        // every investigation column stay invisible: the query selects the
        // notification's own columns, never the incident's.
        $notifications = PatientNotification::where('patient_id', $this->patientId())
            ->where('status', PatientNotification::STATUS_APPROVED)
            ->orderByDesc('approved_at')
            ->paginate(10)
            ->withQueryString();

        return view('portal.notifications', ['notifications' => $notifications]);
    }

    // ---- Data subject requests (own only; corrections via request) ----------

    public function requests(): View
    {
        $patientId = $this->patientId();

        $requests = DataSubjectRequest::where('patient_id', $patientId)
            ->orderByDesc('received_on')
            ->paginate(10)
            ->withQueryString();

        // The patient picks which of their own records a correction (or
        // access/copy) concerns — or "general". Options are capped; the
        // reference is re-validated for ownership on submit regardless.
        $relatedOptions = [
            'visits' => Admission::where('patient_id', $patientId)
                ->orderByDesc('admission_date')->take(100)
                ->get(['id', 'admission_no', 'admission_date']),
            'labs' => LaboratoryRequest::where('patient_id', $patientId)
                ->where('status', 'Released')
                ->orderByDesc('date_requested')->take(100)
                ->get(['id', 'test_type', 'date_requested']),
            'prescriptions' => Prescription::where('patient_id', $patientId)
                ->where('status', 'Dispensed')
                ->orderByDesc('date_prescribed')->take(100)
                ->get(['id', 'date_prescribed']),
            'invoices' => Invoice::where('patient_id', $patientId)
                ->orderByDesc('invoice_date')->take(100)
                ->get(['id', 'invoice_no', 'invoice_date']),
        ];

        return view('portal.requests', ['requests' => $requests, 'relatedOptions' => $relatedOptions]);
    }

    public function showRequest(DataSubjectRequest $dsr): View
    {
        abort_if((int) $dsr->patient_id !== $this->patientId(), 404);
        $this->authorizeOwnership($dsr);

        return view('portal.request', ['dsr' => $dsr]);
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:Access,Correction,Copy'],
            'details' => ['required', 'string', 'max:2000'],
            'related' => ['nullable', 'string', 'max:64', 'regex:/^(general|(admission|lab|prescription|invoice):\d+)$/'],
        ]);

        $account = $this->account();
        $targetDays = (int) (Setting::where('setting_key', 'dsr_target_days')->value('setting_value') ?? 15);

        // The reference is only a pointer the reviewer reads — but it must
        // still be theirs, or one patient could file requests annotated
        // with another patient's record numbers.
        $related = $this->resolveRelatedReference($validated['related'] ?? null);

        $dsr = DataSubjectRequest::create([
            'patient_id' => $account->patient_id,
            'filed_by_account_id' => $account->id,
            'filed_by_name' => $account->name,
            'type' => $validated['type'],
            'details' => $validated['details'],
            'related_type' => $related['type'],
            'related_id' => $related['id'],
            'related_label' => $related['label'],
            'status' => DataSubjectRequest::STATUS_SUBMITTED,
            'received_on' => now()->toDateString(),
            'target_on' => now()->addDays(max(1, $targetDays))->toDateString(),
        ]);

        AuditLogger::log(
            "Portal data-subject request filed ({$dsr->type})",
            'Patient Portal',
            ['request_id' => $dsr->id, 'type' => $dsr->type, 'patient_id' => $account->patient_id],
            'Info', 'Success', $account
        );

        return redirect()->route('portal.requests.show', $dsr)
            ->with('status', "Request #{$dsr->id} received. The hospital will review it and respond here.");
    }

    /**
     * Resolve a "type:id" reference into a labeled pointer, or nulls for
     * general requests. Ownership is re-checked: the row must be the
     * filer's and, for labs/prescriptions/invoices, in a patient-visible
     * state — mirroring the section rules, so a request cannot smuggle in
     * a reference to a hidden row.
     *
     * @return array{type: string|null, id: int|null, label: string|null}
     */
    private function resolveRelatedReference(?string $raw): array
    {
        $none = ['type' => null, 'id' => null, 'label' => null];

        if ($raw === null || $raw === '' || $raw === 'general') {
            return $none;
        }

        [$kind, $id] = explode(':', $raw, 2) + [null, null];
        $id = (int) $id;
        $patientId = $this->patientId();

        if ($id <= 0) {
            return $none;
        }

        return match ($kind) {
            'admission' => ($row = Admission::where('id', $id)->where('patient_id', $patientId)->first())
                ? ['type' => 'admission', 'id' => $row->id, 'label' => 'Visit '.$row->admission_no]
                : $none,
            'lab' => ($row = LaboratoryRequest::where('id', $id)->where('patient_id', $patientId)->where('status', 'Released')->first())
                ? ['type' => 'lab', 'id' => $row->id, 'label' => 'Lab '.$row->test_type]
                : $none,
            'prescription' => ($row = Prescription::where('id', $id)->where('patient_id', $patientId)->where('status', 'Dispensed')->first())
                ? ['type' => 'prescription', 'id' => $row->id, 'label' => 'Prescription of '.$row->date_prescribed?->format('M d, Y')]
                : $none,
            'invoice' => ($row = Invoice::where('id', $id)->where('patient_id', $patientId)->first())
                ? ($row->isDraft()
                    ? $none
                    : ['type' => 'invoice', 'id' => $row->id, 'label' => 'Invoice '.$row->invoice_no])
                : $none,
            default => $none,
        };
    }

    /**
     * Withdraw an open request. Own rows in an open state only; resolved,
     * rejected and already-withdrawn rows are history and stay put.
     */
    public function withdrawRequest(Request $request, DataSubjectRequest $dsr): RedirectResponse
    {
        abort_if((int) $dsr->patient_id !== $this->patientId(), 404);
        $this->authorizeOwnership($dsr);
        abort_unless($dsr->isOpen(), 422, 'Only open requests can be withdrawn.');

        $dsr->forceFill(['status' => DataSubjectRequest::STATUS_WITHDRAWN])->save();

        AuditLogger::log(
            "Portal data-subject request #{$dsr->id} withdrawn",
            'Patient Portal',
            ['request_id' => $dsr->id, 'patient_id' => $this->patientId()],
            'Info', 'Success', $this->account()
        );

        return redirect()->route('portal.requests')->with('status', "Request #{$dsr->id} withdrawn.");
    }

    // ---- Security (own password change) ----------

    public function security(): View
    {
        return view('portal.security');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password:patient'],
            'password' => PasswordPolicy::rules(),
        ]);

        $account = $this->account();
        $account->forceFill(['password' => Hash::make($request->password)])->save();

        AuditLogger::log('Portal password changed', 'Patient Portal', ['account_id' => $account->id], 'Warning', 'Success', $account);

        return back()->with('status', 'Password updated.');
    }

    // ---- Access history (own record views, from the audit trail) ----------

    public function accessHistory(): View
    {
        $patientId = $this->patientId();

        $events = ActivityLog::where('details', 'like', '%"patient_id":'.$patientId.'%')
            ->orWhere('details', 'like', '%"patient_id":"'.$patientId.'"%')
            ->orderByDesc('logged_at')
            ->paginate(10)
            ->withQueryString();

        return view('portal.access-history', ['events' => $events]);
    }
}
