<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Models\DataSubjectRequest;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\PatientNotification;
use App\Models\PrivacyIncident;
use App\Models\PrivacyNotice;
use App\Models\RetentionPolicy;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Privacy & Data Protection (SAS).
 *
 * Administrative home for RA 10173-oriented privacy governance: versioned
 * notices, consent records, data-subject request triage, the staff-only
 * incident register (with approved patient notifications as the sole
 * patient-visible derivative), documented retention rules, and portal
 * account verification/linking. Nothing here claims legal compliance —
 * periods and procedures require DPO validation.
 */
class PrivacyController extends Controller
{
    private function authorize(): void
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage privacy and data protection.');
    }

    private function log(string $action, array|string|null $details = null, string $severity = 'Info'): void
    {
        AuditLogger::log($action, 'Privacy & Data Protection', $details, $severity, 'Success', auth()->user());
    }

    // ---- Dashboard ----------------------------------------------------------

    public function index(): View
    {
        $this->authorize();

        return view('pages.admin.privacy.dashboard', [
            'openRequests' => DataSubjectRequest::whereIn('status', [DataSubjectRequest::STATUS_SUBMITTED, DataSubjectRequest::STATUS_IN_REVIEW])->count(),
            'overdueRequests' => DataSubjectRequest::whereIn('status', [DataSubjectRequest::STATUS_SUBMITTED, DataSubjectRequest::STATUS_IN_REVIEW])
                ->get(['target_on', 'status'])
                ->filter(fn ($r) => $r->isOverdueTarget())
                ->count(),
            'openIncidents' => PrivacyIncident::whereIn('status', [PrivacyIncident::STATUS_OPEN, PrivacyIncident::STATUS_INVESTIGATING])->count(),
            'incidentsAwaitingReview' => PrivacyIncident::where('notification_status', PrivacyIncident::NOTIFICATION_PENDING_REVIEW)->count(),
            'pendingAccounts' => PatientAccount::where('status', PatientAccount::STATUS_PENDING)->count(),
            'recentRequests' => DataSubjectRequest::with('patient:id,patient_no,first_name,last_name')
                ->orderByDesc('received_on')->take(5)->get(),
            'recentIncidents' => PrivacyIncident::orderByDesc('discovered_at')->take(5)->get(),
        ]);
    }

    // ---- Notices ----------------------------------------------------------

    public function notices(): View
    {
        $this->authorize();

        return view('pages.admin.privacy.notices', [
            'notices' => PrivacyNotice::orderByDesc('effective_at')->paginate(10)->withQueryString(),
        ]);
    }

    public function storeNotice(Request $request): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'version' => ['required', 'string', 'max:50'],
            'body' => ['required', 'string'],
            'effective_at' => ['nullable', 'date'],
        ]);

        $notice = PrivacyNotice::create($validated + [
            'published_by' => $request->user()->name,
        ]);

        $this->log("Published privacy notice {$notice->title} v{$notice->version}", ['notice_id' => $notice->id]);

        return back()->with('status', "Privacy notice v{$notice->version} saved.");
    }

    public function toggleNotice(Request $request, PrivacyNotice $notice): RedirectResponse
    {
        $this->authorize();

        $notice->forceFill(['is_published' => ! $notice->is_published])->save();
        $this->log(($notice->is_published ? 'Published' : 'Unpublished')." privacy notice {$notice->title} v{$notice->version}", ['notice_id' => $notice->id]);

        return back()->with('status', 'Notice visibility updated.');
    }

    // ---- Consents ----------------------------------------------------------

    public function consents(Request $request): View
    {
        $this->authorize();

        $query = Consent::with(['patient:id,patient_no,first_name,last_name', 'notice:id,title,version'])
            ->orderByDesc('granted_at');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->whereHas('patient', fn ($p) => $p
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('patient_no', 'like', "%{$search}%"));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        return view('pages.admin.privacy.consents', [
            'consents' => $query->paginate(10)->withQueryString(),
        ]);
    }

    public function storeConsent(Request $request): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'type' => ['required', 'in:Treatment,Portal Access,Disclosure Authorization'],
            'privacy_notice_id' => ['nullable', 'exists:privacy_notices,id'],
            'channel' => ['nullable', 'string', 'max:100'],
        ]);

        $notice = $validated['privacy_notice_id'] ?? null
            ? PrivacyNotice::find($validated['privacy_notice_id'])
            : PrivacyNotice::where('is_published', true)->orderByDesc('effective_at')->first();

        $consent = Consent::create([
            'patient_id' => $validated['patient_id'],
            'type' => $validated['type'],
            'privacy_notice_id' => $notice?->id,
            'notice_version' => $notice?->version,
            'channel' => $validated['channel'] ?? 'In person',
            'recorded_by' => $request->user()->name,
            'granted_at' => now(),
        ]);

        $this->log("Recorded {$consent->type} consent for patient #{$consent->patient_id}", ['consent_id' => $consent->id]);

        return back()->with('status', 'Consent recorded.');
    }

    // ---- Data subject requests ----------------------------------------------------------

    public function dsr(Request $request): View
    {
        $this->authorize();

        $query = DataSubjectRequest::with('patient:id,patient_no,first_name,last_name')
            ->orderByDesc('received_on');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->whereHas('patient', fn ($p) => $p
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('patient_no', 'like', "%{$search}%"));
        }

        return view('pages.admin.privacy.dsr', [
            'requests' => $query->paginate(10)->withQueryString(),
            'targetDays' => (int) (Setting::where('setting_key', 'dsr_target_days')->value('setting_value') ?? 15),
        ]);
    }

    public function showDsr(DataSubjectRequest $dsr): View
    {
        $this->authorize();
        $dsr->loadMissing('patient:id,patient_no,first_name,last_name');

        return view('pages.admin.privacy.dsr-show', ['dsr' => $dsr]);
    }

    public function updateDsr(Request $request, DataSubjectRequest $dsr): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'status' => ['required', 'in:Submitted,In Review,Resolved,Rejected,Withdrawn'],
            'assigned_officer_name' => ['nullable', 'string', 'max:255'],
            'resolution' => ['nullable', 'string', 'max:2000'],
        ]);

        $before = $dsr->only(['status', 'assigned_officer_name', 'resolution']);

        $dsr->forceFill([
            'status' => $validated['status'],
            'assigned_officer_name' => $validated['assigned_officer_name'] ?? $dsr->assigned_officer_name,
            'assigned_officer_id' => $validated['assigned_officer_name'] ?? null
                ? $request->user()->id
                : $dsr->assigned_officer_id,
            'resolution' => $validated['resolution'] ?? $dsr->resolution,
            'resolved_at' => in_array($validated['status'], [DataSubjectRequest::STATUS_RESOLVED, DataSubjectRequest::STATUS_REJECTED], true)
                ? now()
                : null,
        ])->save();

        $this->log("Updated data-subject request #{$dsr->id} to {$validated['status']}", [
            'request_id' => $dsr->id,
            'before' => $before,
            'resolution' => $validated['resolution'] ?? null,
        ]);

        return back()->with('status', "Request #{$dsr->id} updated to {$validated['status']}.");
    }

    // ---- Incidents (staff-only register) ----------------------------------------------------------

    public function incidents(Request $request): View
    {
        $this->authorize();

        $query = PrivacyIncident::orderByDesc('discovered_at');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return view('pages.admin.privacy.incidents', [
            'incidents' => $query->paginate(10)->withQueryString(),
        ]);
    }

    public function storeIncident(Request $request): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'details' => ['nullable', 'string'],
            'discovered_at' => ['required', 'date'],
            'affected_data' => ['nullable', 'string'],
            'severity' => ['required', 'in:Low,Medium,High,Critical'],
            'assigned_officer_name' => ['nullable', 'string', 'max:255'],
        ]);

        $incident = PrivacyIncident::create($validated + [
            'status' => PrivacyIncident::STATUS_OPEN,
            'notification_status' => PrivacyIncident::NOTIFICATION_NOT_REQUIRED,
            // NPC breach-notification clock runs 72 hours from discovery.
            // Tracked here; notification itself stays a human decision.
            'notification_due_at' => now()->parse($validated['discovered_at'])->addHours(72),
            'reported_by' => $request->user()->name,
        ]);

        $this->log("Opened privacy incident #{$incident->id}: {$incident->title}", ['incident_id' => $incident->id], 'Warning');

        return back()->with('status', "Incident #{$incident->id} opened. NPC notification due within 72 hours of discovery if applicable — a privacy officer decides.");
    }

    public function showIncident(PrivacyIncident $incident): View
    {
        $this->authorize();
        $incident->loadMissing(['notifications.patient:id,patient_no,first_name,last_name']);

        return view('pages.admin.privacy.incident-show', ['incident' => $incident]);
    }

    public function updateIncident(Request $request, PrivacyIncident $incident): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'status' => ['required', 'in:Open,Investigating,Contained,Resolved'],
            'severity' => ['required', 'in:Low,Medium,High,Critical'],
            'assessment' => ['nullable', 'string'],
            'assigned_officer_name' => ['nullable', 'string', 'max:255'],
            'notification_status' => ['required', 'in:Not required,Pending review,Sent'],
            'actions_taken' => ['nullable', 'string'],
        ]);

        $before = $incident->only(['status', 'severity', 'notification_status']);

        $incident->forceFill($validated)->save();

        $this->log("Updated privacy incident #{$incident->id}", [
            'incident_id' => $incident->id,
            'before' => $before,
        ], $validated['severity'] === 'Critical' ? 'Warning' : 'Info');

        return back()->with('status', "Incident #{$incident->id} updated.");
    }

    /**
     * Approve a patient notification for one affected patient.
     *
     * This is the ONLY path by which incident content reaches a patient:
     * an explicit, addressed, approved notice carrying just title + body.
     * Investigation notes and evidence never leave this screen.
     */
    public function approveNotification(Request $request, PrivacyIncident $incident): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $notification = PatientNotification::create([
            'privacy_incident_id' => $incident->id,
            'patient_id' => $validated['patient_id'],
            'title' => $validated['title'],
            'body' => $validated['body'],
            'status' => PatientNotification::STATUS_APPROVED,
            'approved_by' => $request->user()->name,
            'approved_at' => now(),
        ]);

        $this->log("Approved patient notification #{$notification->id} for incident #{$incident->id}", [
            'notification_id' => $notification->id,
            'patient_id' => $validated['patient_id'],
        ], 'Warning');

        return back()->with('status', 'Notification approved. The patient will see it in their portal.');
    }

    public function withdrawNotification(Request $request, PatientNotification $notification): RedirectResponse
    {
        $this->authorize();

        $notification->forceFill(['status' => PatientNotification::STATUS_WITHDRAWN])->save();
        $this->log("Withdrew patient notification #{$notification->id}", ['notification_id' => $notification->id], 'Warning');

        return back()->with('status', 'Notification withdrawn. It is hidden from the patient again.');
    }

    // ---- Retention ----------------------------------------------------------

    public function retention(): View
    {
        $this->authorize();

        return view('pages.admin.privacy.retention', [
            'policies' => RetentionPolicy::orderBy('record_type')->paginate(10)->withQueryString(),
        ]);
    }

    public function storeRetention(Request $request): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'record_type' => ['required', 'string', 'max:255'],
            'retention_period' => ['required', 'string', 'max:255'],
            'archival_rule' => ['nullable', 'string'],
            'disposal_procedure' => ['nullable', 'string'],
            'legal_basis_note' => ['nullable', 'string', 'max:500'],
        ]);

        $policy = RetentionPolicy::create($validated);
        $this->log("Documented retention rule for {$policy->record_type}", ['policy_id' => $policy->id]);

        return back()->with('status', 'Retention rule documented. DPO sign-off still required before it governs disposal.');
    }

    public function signRetention(Request $request, RetentionPolicy $policy): RedirectResponse
    {
        $this->authorize();

        $policy->forceFill([
            'dpo_sign_off' => $request->user()->name,
            'dpo_signed_at' => now(),
        ])->save();

        $this->log("DPO sign-off recorded for {$policy->record_type} retention rule", ['policy_id' => $policy->id]);

        return back()->with('status', 'DPO sign-off recorded.');
    }

    // ---- Portal account verification / linking ----------------------------------------------------------

    public function accounts(Request $request): View
    {
        $this->authorize();

        $query = PatientAccount::with('patient:id,patient_no,first_name,last_name')
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return view('pages.admin.privacy.accounts', [
            'accounts' => $query->paginate(10)->withQueryString(),
        ]);
    }

    /**
     * Patient picker for the link dialog: search by patient number or name.
     * Returns display fields for identity confirmation (never contact
     * details or clinical content); linking itself stays on linkAccount.
     */
    public function searchPatients(Request $request)
    {
        $this->authorize();

        // Explicit JSON failure like the analytics report gate: this app
        // limits framework JSON exception rendering to api/*, so a bare
        // validation failure here would 302 back and the fetch caller could
        // never tell "too short" from "no matches".
        try {
            $validated = $request->validate([
                'q' => ['required', 'string', 'min:2', 'max:100'],
            ]);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Type at least 2 characters to search.',
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        }

        $needle = trim($validated['q']);

        $patients = Patient::where(function ($q) use ($needle) {
            $q->where('patient_no', 'like', "%{$needle}%")
                ->orWhere('first_name', 'like', "%{$needle}%")
                ->orWhere('last_name', 'like', "%{$needle}%");
        })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(10)
            ->get(['id', 'patient_no', 'first_name', 'middle_name', 'last_name', 'birth_date', 'gender']);

        return response()->json([
            'patients' => $patients->map(fn ($p) => [
                'id' => $p->id,
                'patient_no' => $p->patient_no,
                'full_name' => $p->full_name,
                'birth_date' => $p->birth_date?->format('M d, Y'),
                'gender' => $p->gender,
            ])->all(),
        ]);
    }

    /**
     * Link a verified portal account to exactly one patient record and
     * activate it. Identity verification itself happens out-of-band per
     * hospital procedure; this records the link, never the proof.
     */
    public function linkAccount(Request $request, PatientAccount $account): RedirectResponse
    {
        $this->authorize();

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
        ]);

        $patient = Patient::findOrFail($validated['patient_id']);

        $account->forceFill([
            'patient_id' => $patient->id,
            'status' => PatientAccount::STATUS_ACTIVE,
        ])->save();

        Consent::firstOrCreate(
            [
                'patient_id' => $patient->id,
                'type' => Consent::TYPE_PORTAL_ACCESS,
                'withdrawn_at' => null,
            ],
            [
                'notice_version' => PrivacyNotice::where('is_published', true)->orderByDesc('effective_at')->value('version'),
                'channel' => 'Portal verification',
                'recorded_by' => $request->user()->name,
                'granted_at' => now(),
            ]
        );

        $this->log("Linked portal account {$account->email} to {$patient->patient_no} and activated it", [
            'account_id' => $account->id,
            'patient_id' => $patient->id,
        ], 'Warning');

        return back()->with('status', "Account linked to {$patient->patient_no} and activated.");
    }

    public function lockAccount(Request $request, PatientAccount $account): RedirectResponse
    {
        $this->authorize();

        $account->forceFill(['status' => PatientAccount::STATUS_LOCKED])->save();
        $this->log("Locked portal account {$account->email}", ['account_id' => $account->id], 'Warning');

        return back()->with('status', 'Portal account locked.');
    }

    public function unlockAccount(Request $request, PatientAccount $account): RedirectResponse
    {
        $this->authorize();

        $account->forceFill(['status' => $account->patient_id
            ? PatientAccount::STATUS_ACTIVE
            : PatientAccount::STATUS_PENDING])->save();
        $this->log("Unlocked portal account {$account->email}", ['account_id' => $account->id], 'Warning');

        return back()->with('status', 'Portal account unlocked.');
    }
}
