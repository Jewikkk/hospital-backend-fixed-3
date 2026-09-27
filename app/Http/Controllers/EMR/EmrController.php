<?php

namespace App\Http\Controllers\EMR;

use App\Http\Controllers\Controller;

use App\Http\Requests\Emr\ImportPatientsRequest;
use App\Http\Requests\Emr\StorePatientRequest;
use App\Models\ActivityLog;
use App\Models\Admission;
use App\Models\Appointment;
use App\Models\LaboratoryRequest;
use App\Models\LaboratoryResult;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientFamilyHistory;
use App\Models\PatientImmunization;
use App\Models\PatientLifestyle;
use App\Models\PatientMedication;
use App\Models\PatientNote;
use App\Models\PatientSocialHistory;
use App\Models\PatientSurgery;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use App\Models\VitalSign;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class EmrController extends Controller
{
    public function showPrescription(Prescription $prescription)
    {
        $prescription->load(['patient', 'items']);
        return view('pages.emr.prescription-detail', compact('prescription'));
    }

    public function showLabRequest(LaboratoryRequest $labRequest)
    {
        $labRequest->load(['patient', 'results']);
        return view('pages.emr.lab-request-detail', compact('labRequest'));
    }

    /**
     * Record a result row for a lab request. The first result moves a
     * Pending request to Processing automatically.
     */
    public function storeLabResult(Request $request, LaboratoryRequest $labRequest)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'parameter' => ['required', 'string', 'max:255'],
            'result' => ['required', 'string', 'max:255'],
            'reference_range' => ['nullable', 'string', 'max:255'],
            'interpretation' => ['nullable', 'string', 'max:50'],
        ]);

        $result = $labRequest->results()->create($validated);

        if ($labRequest->status === 'Pending') {
            $labRequest->update(['status' => 'Processing']);
        }

        $this->logPatientActivity(
            $request,
            "Recorded lab result {$validated['parameter']} for request {$labRequest->request_no}",
            'Info',
            json_encode(['request_id' => $labRequest->id, 'request_no' => $labRequest->request_no, 'parameter' => $validated['parameter']])
        );

        return back()->with('status', "Result '{$result->parameter}' recorded for {$labRequest->request_no}.");
    }

    /**
     * Move a lab request through Processing / Released / Cancelled.
     * Released and Cancelled are terminal.
     */
    public function updateLabRequestStatus(Request $request, LaboratoryRequest $labRequest)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'status' => ['required', \Illuminate\Validation\Rule::in(['Processing', 'Released', 'Cancelled'])],
        ]);

        if (in_array($labRequest->status, ['Released', 'Cancelled'], true)) {
            return back()->withErrors(['status' => "Request {$labRequest->request_no} is already {$labRequest->status} and cannot be reopened."]);
        }

        $labRequest->update(['status' => $validated['status']]);

        $this->logPatientActivity(
            $request,
            "Marked lab request {$labRequest->request_no} as {$validated['status']}",
            'Info',
            json_encode(['request_id' => $labRequest->id, 'request_no' => $labRequest->request_no, 'status' => $validated['status']])
        );

        return back()->with('status', "Request {$labRequest->request_no} marked as {$validated['status']}.");
    }

    /**
     * Move a prescription through Pending Review / Dispensed / Cancelled.
     * Dispensed and Cancelled are terminal; dispensing stamps the
     * turnaround clock. Pending Review is the pharmacy handoff between
     * a newly written (Pending) prescription and dispensing — without it
     * the Pending Review KPI/filter/chart can never move.
     */
    public function updatePrescriptionStatus(Request $request, Prescription $prescription)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'status' => ['required', \Illuminate\Validation\Rule::in(['Pending Review', 'Dispensed', 'Cancelled'])],
        ]);

        if (in_array($prescription->status, ['Dispensed', 'Cancelled'], true)) {
            return back()->withErrors(['status' => "Prescription {$prescription->rx_no} is already {$prescription->status}."]);
        }

        if ($prescription->status === 'Pending Review' && $validated['status'] === 'Pending Review') {
            return back()->withErrors(['status' => "Prescription {$prescription->rx_no} is already pending review."]);
        }

        $prescription->update(['status' => $validated['status']]);

        $this->logPatientActivity(
            $request,
            "Marked prescription {$prescription->rx_no} as {$validated['status']}",
            'Info',
            json_encode(['prescription_id' => $prescription->id, 'rx_no' => $prescription->rx_no, 'status' => $validated['status']])
        );

        return back()->with('status', "Prescription {$prescription->rx_no} marked as {$validated['status']}.");
    }

    public function patientRegistry()
    {
        $search = trim((string) request('search'));
        $status = request('status');
        $gender = request('gender');
        $ageGroup = request('age');

        $query = Patient::withCount('admissions');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('patient_no', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (in_array($status, ['Inpatient', 'Outpatient', 'Discharged'])) {
            $query->where('status', $status);
        }

        if (in_array($gender, ['Male', 'Female'])) {
            $query->where('gender', $gender);
        }

        if (in_array($ageGroup, ['0-17', '18-40', '41-60', '60-plus'])) {
            $now = now();
            switch ($ageGroup) {
                case '0-17':
                    $query->whereDate('birth_date', '>', $now->copy()->subYears(17));
                    break;
                case '18-40':
                    $query->whereDate('birth_date', '<=', $now->copy()->subYears(17))
                        ->whereDate('birth_date', '>', $now->copy()->subYears(40));
                    break;
                case '41-60':
                    $query->whereDate('birth_date', '<=', $now->copy()->subYears(40))
                        ->whereDate('birth_date', '>', $now->copy()->subYears(60));
                    break;
                case '60-plus':
                    $query->whereDate('birth_date', '<=', $now->copy()->subYears(60));
                    break;
            }
        }

        $patients = $query->orderByDesc('created_at')->paginate(10)->withQueryString();

        // Live search / instant pagination: return only the table partial.
        if (request()->ajax()) {
            return view('pages.emr.partials.patient-table', compact('patients'))->render();
        }

        $totalPatients = Patient::count();
        $activePatients = Patient::where('status', '!=', 'Discharged')->count();
        $inpatients = Patient::where('status', 'Inpatient')->count();
        $outpatients = Patient::where('status', 'Outpatient')->count();
        $discharged = Patient::where('status', 'Discharged')->count();

        $totalLastMonth = Patient::where('created_at', '<', now()->startOfMonth())->count();
        $newToday = Patient::whereDate('created_at', today())->count();
        $newYesterday = Patient::whereDate('created_at', today()->subDay())->count();
        $dischargedLastMonth = Patient::where('status', 'Discharged')
            ->where('created_at', '<', now()->startOfMonth())->count();

        $stats = [
            'total_patients' => $totalPatients,
            'total_delta' => $totalLastMonth > 0
                ? round((($totalPatients - $totalLastMonth) / $totalLastMonth) * 100, 1) : 0,
            'new_patients' => $newToday,
            'new_delta' => $newYesterday > 0
                ? round((($newToday - $newYesterday) / $newYesterday) * 100, 1) : 0,
            'active_patients' => $activePatients,
            'active_pct' => $totalPatients > 0 ? round(($activePatients / $totalPatients) * 100, 1) : 0,
            'inpatients' => $inpatients,
            'inpatients_pct' => $totalPatients > 0 ? round(($inpatients / $totalPatients) * 100, 1) : 0,
            'outpatients' => $outpatients,
            'outpatients_pct' => $totalPatients > 0 ? round(($outpatients / $totalPatients) * 100, 1) : 0,
            'discharged' => $discharged,
            'discharged_delta' => $dischargedLastMonth > 0
                ? round((($discharged - $dischargedLastMonth) / $dischargedLastMonth) * 100, 1) : 0,
        ];

        $summaryPatient = Patient::orderByDesc('created_at')->first();
        $recentPatients = Patient::orderByDesc('created_at')->limit(3)->get();

        // Keep the display panel on the patient the user actually touched:
        // explicit ?summary= wins, then the last-viewed session id, then the
        // newest registration. Without this, editing an older row would snap
        // the panel back to the newest patient after the reload.
        $summaryId = request('summary') ?? session('last_patient_id') ?? session('emr_last_patient_id');
        if ($summaryId && ($explicit = Patient::find($summaryId))) {
            $summaryPatient = $explicit;
        }

        return view('pages.emr.patient-registry', compact('patients', 'stats', 'summaryPatient', 'recentPatients'));
    }

    /**
     * Live JSON for the registry Patient Summary panel. Same Patient model
     * fields the patient-records and medical-history banners render from,
     * so an edit is reflected in the panel without a full page reload.
     * PII masking mirrors the blade (@canEdit('emr')).
     */
    public function patientSummary(Patient $patient)
    {
        abort_unless(auth()->user()->canAccessModule('emr'), 403, 'You do not have access to patient records.');

        $canEdit = auth()->user()->canEditModule('emr');
        $maskPhone = fn ($v) => $v ? \App\Services\PiiMasker::maskPhone($v) : '-';
        $maskEmail = fn ($v) => $v ? \App\Services\PiiMasker::maskEmail($v) : '-';

        $initials = collect(explode(' ', $patient->full_name))->take(2)
            ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '--';

        return response()->json([
            'id' => $patient->id,
            'full_name' => $patient->full_name,
            'initials' => $initials,
            'patient_no' => $patient->patient_no,
            'status' => $patient->status,
            'age' => $patient->age,
            'gender' => $patient->gender,
            'blood_type' => $patient->blood_type ?? '-',
            'birth_date' => $patient->birth_date ? $patient->birth_date->format('M d, Y') : '-',
            'contact' => $canEdit ? ($patient->contact_number ?? '-') : ($patient->contact_number ? $maskPhone($patient->contact_number) : '-'),
            'email' => $canEdit ? ($patient->email ?? '-') : ($patient->email ? $maskEmail($patient->email) : '-'),
            'address' => $canEdit ? ($patient->address ?? '-') : '—',
            'emergency_contact' => $canEdit ? ($patient->emergency_contact ?? '-') : ($patient->emergency_contact ? $maskPhone($patient->emergency_contact) : '-'),
            'last_visit' => $patient->last_visit_at ? $patient->last_visit_at->format('M d, Y') : '-',
        ]);
    }

    protected function validatedPatientData(StorePatientRequest $request): array
    {
        return $request->validated();
    }

    protected function nextPatientNo(): string
    {
        // Issue #50 close-out: atomic counter via billing_sequences (P-).
        // Serializes concurrent creators on the row lock; unique exists-loop
        // remains as backstop (same pattern as BillingController).
        return \Illuminate\Support\Facades\DB::transaction(function () {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $row = \Illuminate\Support\Facades\DB::table('billing_sequences')
                    ->where('name', 'P-')->lockForUpdate()->first();
                if ($row) {
                    $next = (int) $row->last_number + 1;
                    \Illuminate\Support\Facades\DB::table('billing_sequences')
                        ->where('name', 'P-')->update(['last_number' => $next, 'updated_at' => now()]);

                    $candidate = 'P-' . str_pad((string) $next, 7, '0', STR_PAD_LEFT);
                    if (! \App\Models\Patient::withTrashed()->where('patient_no', $candidate)->exists()) {
                        return $candidate;
                    }
                    continue;
                }

                $max = (int) \App\Models\Patient::withTrashed()->where('patient_no', 'like', 'P-%')
                    ->get(['patient_no'])
                    ->map(fn ($p) => (int) substr($p->patient_no, 2))
                    ->max();
                $next = $max + 1;
                try {
                    \Illuminate\Support\Facades\DB::table('billing_sequences')->insert([
                        'name' => 'P-', 'last_number' => $next,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } catch (\Illuminate\Database\QueryException $e) {
                    // Lost first-create race: retry and take the locked path.
                    continue;
                }

                $candidate = 'P-' . str_pad((string) $next, 7, '0', STR_PAD_LEFT);
                if (! \App\Models\Patient::withTrashed()->where('patient_no', $candidate)->exists()) {
                    return $candidate;
                }
            }

            // Fallback: legacy scan (should be unreachable).
            $last = \App\Models\Patient::withTrashed()->orderByDesc('patient_no')->value('patient_no');
            $num = $last ? ((int) substr($last, 2)) + 1 : 1;
            do {
                $candidate = 'P-' . str_pad((string) $num, 7, '0', STR_PAD_LEFT);
                $num++;
            } while (\App\Models\Patient::withTrashed()->where('patient_no', $candidate)->exists());

            return $candidate;
        });
    }

    protected function logPatientActivity(Request $request, string $action, string $severity = 'Info', array|string|null $details = null): void
    {
        \App\Services\AuditLogger::log($action, 'EMR', $details, $severity, 'Success', $request->user());
    }

    public function storePatient(StorePatientRequest $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $data = $request->validated();

        $patient = Patient::create(array_merge($data, ['patient_no' => $this->nextPatientNo()]));

        $this->logPatientActivity(
            $request,
            "Registered new patient {$patient->full_name} ({$patient->patient_no})",
            'Info',
            json_encode(['patient_id' => $patient->id, 'patient_no' => $patient->patient_no, 'name' => $patient->full_name])
        );

        session(['last_patient_id' => $patient->id, 'emr_last_patient_id' => $patient->id]);

        return redirect()->route('emr.patient-registry', ['summary' => $patient->id])
            ->with('status', "Patient {$patient->full_name} registered successfully.");
    }

    public function updatePatient(StorePatientRequest $request, Patient $patient)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $data = $request->validated();
        $old = $patient->only(array_keys($data));

        $patient->update($data);

        $changed = collect($data)->reject(fn ($v, $k) => ($old[$k] ?? null) === $v)
            ->mapWithKeys(fn ($v, $k) => [$k => ['old' => $old[$k] ?? null, 'new' => $v]])
            ->toArray();

        $this->logPatientActivity(
            $request,
            "Updated patient {$patient->full_name} ({$patient->patient_no})",
            'Info',
            json_encode(['patient_id' => $patient->id, 'patient_no' => $patient->patient_no, 'name' => $patient->full_name, 'changed_fields' => $changed])
        );

        session(['last_patient_id' => $patient->id, 'emr_last_patient_id' => $patient->id]);

        return redirect()->route('emr.patient-registry', ['summary' => $patient->id])
            ->with('status', "Patient {$patient->full_name} updated successfully.");
    }

    /**
     * Admit a patient: creates an Admitted stay. One active admission per
     * patient — a second admit while one is open is rejected.
     */
    public function storeAdmission(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'admission_date' => ['required', 'date', 'before_or_equal:today'],
            'admission_type' => ['required', \Illuminate\Validation\Rule::in(['Emergency', 'Elective', 'Observation', 'Transfer'])],
            'diagnosis' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'room' => ['nullable', 'string', 'max:50'],
            'bed' => ['nullable', 'string', 'max:50'],
            'attending_physician' => ['nullable', 'string', 'max:255'],
        ]);

        $patient = \App\Models\Patient::findOrFail($validated['patient_id']);

        $active = \App\Models\Admission::where('patient_id', $patient->id)
            ->where('status', 'Admitted')
            ->first();
        if ($active) {
            return back()->withErrors(['patient_id' => "Patient {$patient->full_name} is already admitted ({$active->admission_no}). Discharge first before a new admission."])->withInput();
        }

        $admission = \App\Models\Admission::create([
            'admission_no' => \App\Models\Admission::nextAdmissionNo(),
            'patient_id' => $patient->id,
            'admission_date' => $validated['admission_date'],
            'admission_type' => $validated['admission_type'],
            'diagnosis' => $validated['diagnosis'] ?? null,
            'department' => $validated['department'] ?? null,
            'room' => $validated['room'] ?? null,
            'bed' => $validated['bed'] ?? null,
            'attending_physician' => $validated['attending_physician'] ?? null,
            'status' => 'Admitted',
        ]);

        // Keep the registry in step: admitted patients read Inpatient with a
        // fresh last-visit stamp (discharge flips them back — see finalize).
        $patient->update(['status' => 'Inpatient', 'last_visit_at' => $validated['admission_date']]);

        $this->logPatientActivity(
            $request,
            "Admitted patient {$patient->full_name} ({$patient->patient_no}) as {$admission->admission_no}",
            'Info',
            json_encode(['patient_id' => $patient->id, 'admission_id' => $admission->id, 'admission_no' => $admission->admission_no])
        );

        return back()->with('status', "Patient {$patient->full_name} admitted ({$admission->admission_no}).");
    }

    /**
     * Archive (soft-delete) a patient — reversible, no data is destroyed.
     * Patients are NEVER hard-deleted (medical retention): there is no
     * force-delete route or method for this entity.
     */
    public function archivePatient(Request $request, Patient $patient)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        if ($patient->trashed()) {
            return back()->with('status', "Patient {$patient->full_name} is already archived.");
        }

        $name = $patient->full_name;
        $patientNo = $patient->patient_no;
        $patientId = $patient->id;

        $patient->delete();

        $this->logPatientActivity(
            $request,
            "Archived patient {$name} ({$patientNo})",
            'Warning',
            json_encode(['patient_id' => $patientId, 'patient_no' => $patientNo, 'name' => $name])
        );

        return back()->with('status', "Patient {$name} archived. Restore from EMR &gt; Archive.");
    }

    /** Restore an archived patient back into the registry. */
    public function restorePatient(Request $request, Patient $patient)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        abort_unless($patient->trashed(), 422, 'Patient is not archived.');

        $patient->restore();

        $this->logPatientActivity(
            $request,
            "Restored patient {$patient->full_name} ({$patient->patient_no})",
            'Info',
            json_encode(['patient_id' => $patient->id, 'patient_no' => $patient->patient_no])
        );

        return back()->with('status', "Patient {$patient->full_name} restored to the registry.");
    }

    /** Archive page — lists soft-deleted (archived) patients only. */
    public function archivedPatients(Request $request)
    {
        $search = trim((string) $request->input('search'));

        $query = Patient::onlyTrashed()->withCount('admissions');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('patient_no', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%");
            });
        }

        $patients = $query->orderByDesc('deleted_at')->paginate(10)->withQueryString();

        return view('pages.emr.archive', compact('patients'));
    }

    /**
     * Canonical CSV column order, used only when a file has no header row.
     */
    private const IMPORT_COLUMNS = [
        'first_name', 'middle_name', 'last_name', 'birth_date', 'gender',
        'contact_number', 'email', 'address', 'blood_type',
        'emergency_contact', 'status',
    ];

    /**
     * Header spellings accepted for each canonical column. Files written by
     * hand or exported from other systems rarely use our exact field names,
     * so every column is resolved by matching its header against this list
     * instead of assuming a fixed position. Single-word aliases are kept
     * distinctive on purpose: a generic "no" or "id" would also match real
     * patient data and turn a data row into a header.
     */
    private const IMPORT_HEADER_ALIASES = [
        'patient_no' => ['patientno', 'patientnumber', 'patientid', 'recordno', 'recordnumber', 'mrn'],
        'first_name' => ['firstname', 'givenname', 'forename', 'fname'],
        'middle_name' => ['middlename', 'middlenameinitial'],
        'last_name' => ['lastname', 'familyname', 'surname', 'lname'],
        'birth_date' => ['birthdate', 'dateofbirth', 'dob'],
        'gender' => ['gender', 'sex'],
        'contact_number' => ['contactnumber', 'phonenumber', 'cellphone', 'telephone', 'mobile', 'contact', 'phone'],
        'email' => ['email', 'emailaddress', 'e-mail'],
        'address' => ['address', 'homeaddress', 'residentialaddress', 'streetaddress'],
        'blood_type' => ['bloodtype', 'bloodgroup'],
        'emergency_contact' => ['emergencycontact', 'emergencycontactnumber', 'emergencyphone', 'emergency'],
        'status' => ['patientstatus', 'status'],
    ];

    /** Columns without which a row cannot become a patient. */
    private const IMPORT_REQUIRED = ['first_name', 'last_name', 'birth_date'];

    /** Accepted birth date formats, unambiguous ones first. */
    private const IMPORT_DATE_FORMATS = [
        'Y-m-d', 'Y/m/d', 'Y-m-d H:i:s', 'Y/m/d H:i:s',
        'd-m-Y', 'm-d-Y', 'd/m/Y', 'm/d/Y', 'm/d/Y h:i A', 'd/m/Y h:i A',
    ];

    public function importPatients(ImportPatientsRequest $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $request->validated();

        $rows = $this->parseCsv($request->file('patients_csv')->getRealPath());

        if (count($rows) === 0) {
            return back()->withErrors(['patients_csv' => 'The CSV file does not contain any rows.']);
        }

        // A header row lets us resolve columns by name. Without one we fall
        // back to the documented positional order.
        $hasHeader = $this->importRowIsHeader($rows[0]);
        $columnMap = $hasHeader ? $this->importColumnMap($rows[0]) : null;

        if ($hasHeader) {
            array_shift($rows);

            $missing = array_values(array_filter(
                self::IMPORT_REQUIRED,
                fn (string $column) => ! isset($columnMap[$column])
            ));

            if ($missing) {
                return back()->withErrors([
                    'patients_csv' => 'The CSV header is missing required column(s): ' . implode(', ', $missing) . '.',
                ]);
            }
        }

        if (count($rows) === 0) {
            return back()->withErrors(['patients_csv' => 'The CSV file does not contain any data rows.']);
        }

        // Header-less files may still carry a leading patient_no column.
        if (! $hasHeader && $this->importRowHasPatientNo($rows[0])) {
            $columnMap = ['patient_no' => 0];
            foreach (self::IMPORT_COLUMNS as $offset => $column) {
                $columnMap[$column] = $offset + 1;
            }
        } else {
            $columnMap = $columnMap ?? array_flip(self::IMPORT_COLUMNS);
        }

        $imported = 0;
        $skipped = [];
        $reasons = [];

        foreach ($rows as $index => $row) {
            $lineNumber = $index + ($hasHeader ? 2 : 1);
            $data = $this->importRowValues($row, $columnMap);

            if (in_array('', $data['__required'], true)) {
                $skipped[] = $lineNumber;
                $reasons[$lineNumber] = 'missing first name, last name or birth date';
                continue;
            }

            $birthDate = $this->importBirthDate($data['birth_date']);
            if ($birthDate === null) {
                $skipped[] = $lineNumber;
                $reasons[$lineNumber] = 'unreadable birth date';
                continue;
            }

            if ($birthDate->isFuture()) {
                $skipped[] = $lineNumber;
                $reasons[$lineNumber] = 'birth date is in the future';
                continue;
            }

            $patientNo = $this->importPatientNo($data['patient_no']);
            if ($patientNo === false) {
                $skipped[] = $lineNumber;
                $reasons[$lineNumber] = 'patient number already exists';
                continue;
            }

            try {
                Patient::create([
                    'patient_no' => $patientNo ?: $this->nextPatientNo(),
                    'first_name' => $data['first_name'],
                    'middle_name' => $data['middle_name'] ?: null,
                    'last_name' => $data['last_name'],
                    'birth_date' => $birthDate->toDateString(),
                    'gender' => $this->importGender($data['gender']),
                    'contact_number' => $data['contact_number'] ?: null,
                    'email' => $data['email'] ?: null,
                    'address' => $data['address'] ?: null,
                    'blood_type' => $data['blood_type'] ?: null,
                    'emergency_contact' => $data['emergency_contact'] ?: null,
                    'status' => $this->importStatus($data['status']),
                ]);
            } catch (\Throwable $e) {
                $skipped[] = $lineNumber;
                $reasons[$lineNumber] = 'could not be saved';
                report($e);
                continue;
            }

            $imported++;
        }

        \App\Services\AuditLogger::log(
            "Imported {$imported} patients from CSV",
            'EMR',
            ['imported' => $imported, 'skipped_rows' => $skipped],
            'Info', 'Success', $request->user()
        );

        if ($imported === 0) {
            $message = 'No patients were imported.';
            if (count($skipped) > 0) {
                $message .= ' All ' . count($skipped) . ' data row(s) were skipped: ' . $this->importSkipSummary($reasons) . '.';
            }

            return back()->withErrors(['patients_csv' => $message]);
        }

        $message = "Imported {$imported} patient(s) successfully.";
        if (count($skipped) > 0) {
            $message .= ' Skipped ' . count($skipped) . ' row(s): ' . $this->importSkipSummary($reasons) . '.';
        }

        return back()->with('status', $message);
    }

    /**
     * Reduce a header cell to a comparable token: "First Name" and
     * "first_name" both become "firstname".
     */
    protected function normalizeImportHeader(string $cell): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower(trim($cell)));
    }

    /**
     * A row is a header when at least two of its cells name known columns
     * and none of them reads as a date. Birth date is a required column, so
     * a real data row always carries one -- that keeps a patient whose
     * name happens to look like a column heading from being dropped.
     */
    protected function importRowIsHeader(array $row): bool
    {
        $known = array_merge(...array_values(self::IMPORT_HEADER_ALIASES));
        $matches = 0;

        foreach ($row as $cell) {
            $value = (string) $cell;

            if ($this->importTryFormats($value) !== null) {
                return false;
            }

            if (in_array($this->normalizeImportHeader($value), $known, true)) {
                $matches++;
            }
        }

        return $matches >= 2;
    }

    /**
     * Build canonical column => cell index from a header row. The first
     * column wins if a file names the same field twice.
     *
     * @return array<string, int>
     */
    protected function importColumnMap(array $header): array
    {
        $map = [];

        foreach (self::IMPORT_HEADER_ALIASES as $column => $aliases) {
            foreach ($aliases as $alias) {
                foreach ($header as $index => $cell) {
                    if ($this->normalizeImportHeader((string) $cell) === $alias) {
                        $map[$column] ??= $index;
                        break 2;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Header-less files may lead with a patient_no (e.g. P-0001245).
     */
    protected function importRowHasPatientNo(array $row): bool
    {
        return str_starts_with(trim((string) ($row[0] ?? '')), 'P-');
    }

    /**
     * Pull the canonical fields out of one CSV row. Columns the file does
     * not provide come back empty, and extra cells are ignored, so rows of
     * differing widths never break the import.
     *
     * @param  array<string, int>  $columnMap
     * @return array<string, string>
     */
    protected function importRowValues(array $row, array $columnMap): array
    {
        $columns = array_merge(['patient_no'], self::IMPORT_COLUMNS);
        $values = [];

        foreach ($columns as $column) {
            $values[$column] = isset($columnMap[$column], $row[$columnMap[$column]])
                ? trim((string) $row[$columnMap[$column]])
                : '';
        }

        $values['__required'] = array_map(
            fn (string $column) => $values[$column],
            self::IMPORT_REQUIRED
        );

        return $values;
    }

    /** Parse a birth date from any of the accepted formats, else null. */
    protected function importBirthDate(string $value): ?\Carbon\Carbon
    {
        if ($value === '') {
            return null;
        }

        $strict = $this->importTryFormats($value);
        if ($strict !== null) {
            return $strict;
        }

        try {
            return \Carbon\Carbon::parse($value)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Parse strictly against the accepted formats, with no loose fallback,
     * so a free-text cell is never mistaken for a date.
     */
    protected function importTryFormats(string $value): ?\Carbon\Carbon
    {
        if ($value === '') {
            return null;
        }

        foreach (self::IMPORT_DATE_FORMATS as $format) {
            try {
                $parsed = \Carbon\Carbon::createFromFormat($format, $value);
            } catch (\Throwable $e) {
                continue;
            }

            if ($parsed->format($format) === $value) {
                return $parsed->startOfDay();
            }
        }

        return null;
    }

    /**
     * Keep a patient number from the file when it is usable, otherwise
     * signal that one should be generated. Returns false when the number
     * is already taken, which must skip the row rather than abort the run.
     */
    protected function importPatientNo(string $value): string|false
    {
        if ($value === '') {
            return '';
        }

        if (Patient::withTrashed()->where('patient_no', $value)->exists()) {
            return false;
        }

        return $value;
    }

    protected function importGender(string $value): string
    {
        $gender = ucfirst(strtolower(trim($value)));

        return in_array($gender, ['Male', 'Female', 'Other'], true) ? $gender : 'Other';
    }

    protected function importStatus(string $value): string
    {
        $status = ucfirst(strtolower(trim($value)));

        return in_array($status, ['Inpatient', 'Outpatient', 'Discharged'], true) ? $status : 'Outpatient';
    }

    /**
     * Collapse per-row skip reasons into a short, readable list.
     *
     * @param  array<int, string>  $reasons
     */
    protected function importSkipSummary(array $reasons): string
    {
        $counts = array_count_values($reasons);
        $parts = [];

        foreach ($counts as $reason => $count) {
            $parts[] = $count === 1 ? "1 row {$reason}" : "{$count} rows {$reason}";
        }

        return implode('; ', $parts);
    }

    protected function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $rows = [];

        if ($handle === false) {
            return $rows;
        }

        $first = true;
        while (($row = fgetcsv($handle)) !== false) {
            if ($first && isset($row[0])) {
                $row[0] = str_replace("\xEF\xBB\xBF", '', $row[0]);
                $first = false;
            }
            $rows[] = array_map(fn ($cell) => trim($cell ?? ''), $row);
        }

        fclose($handle);

        return array_values(array_filter($rows, fn ($row) => !empty(array_filter($row))));
    }

    public function patientRecords(Request $request)
    {
        // Persist last viewed patient so revisiting via sidebar without ?patient= still shows data
        $requestedId = $request->input('patient');
        $patient = null;
        if ($requestedId) {
            $patient = Patient::find($requestedId);
            if ($patient) {
                session(['last_patient_id' => $patient->id, 'emr_last_patient_id' => $patient->id]);
            }
        }
        if (! $patient) {
            $fallbackId = session('last_patient_id') ?? session('emr_last_patient_id');
            if ($fallbackId) {
                $patient = Patient::find($fallbackId);
            }
        }

        if (! $patient) {
            return view('pages.emr.patient-records-no-patient');
        }
        // Ensure session is refreshed for next visit
        session(['last_patient_id' => $patient->id, 'emr_last_patient_id' => $patient->id]);

        // Defense-in-depth: verify the user has at least read access to the
        // EMR module (the route middleware already enforces this, but an
        // explicit check here prevents accidental bypass if middleware order
        // changes).
        abort_unless(
            $request->user()->canAccessModule('emr'),
            403,
            'You do not have access to patient records.'
        );

        $this->logPatientActivity(
            $request,
            "Viewed patient records for {$patient->full_name} ({$patient->patient_no})",
            'Info',
            json_encode(['patient_id' => $patient->id, 'patient_no' => $patient->patient_no])
        );

        $conditions = PatientCondition::where('patient_id', $patient->id)->get();
        $allergies = PatientAllergy::where('patient_id', $patient->id)->get();
        $vitals = VitalSign::where('patient_id', $patient->id)->orderByDesc('recorded_at')->get();
        $medications = PatientMedication::where('patient_id', $patient->id)->get();
        $notes = PatientNote::where('patient_id', $patient->id)->orderByDesc('created_at')->get();
        $latestAdmission = Admission::where('patient_id', $patient->id)->orderByDesc('admission_date')->first();
        // Same identity/clinical sources the registry summary panel and the
        // medical-history page render from — keeps all three views in step.
        $admissions = Admission::where('patient_id', $patient->id)->orderByDesc('admission_date')->get();
        $prescriptions = Prescription::where('patient_id', $patient->id)->orderByDesc('date_prescribed')->get();
        $familyHistory = PatientFamilyHistory::where('patient_id', $patient->id)->get();
        $socialHistory = PatientSocialHistory::where('patient_id', $patient->id)->first();
        $labRequests = LaboratoryRequest::where('patient_id', $patient->id)->orderByDesc('date_requested')->get();

        return view('pages.emr.patient-records', compact('patient', 'conditions', 'allergies', 'vitals', 'medications', 'notes', 'latestAdmission', 'admissions', 'prescriptions', 'familyHistory', 'socialHistory', 'labRequests'));
    }

    public function storeNote(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'note' => 'required|string',
            'authored_by' => 'nullable|string|max:255',
        ]);

        PatientNote::create($validated);

        return redirect()->route('emr.patient-records', ['patient' => $request->patient_id])
            ->with('success', 'Note added successfully.');
    }

    public function admissionHistory()
    {
        $search = trim((string) request('search'));
        $status = request('status');
        $type = request('admission_type');
        $card = request('card');

        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();

        $query = Admission::with('patient');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('admission_no', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhere('attending_physician', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($status, ['Admitted', 'Discharged'])) {
            $query->where('status', $status);
        }

        if (in_array($type, ['Emergency', 'Elective', 'Observation', 'Transfer'])) {
            $query->where('admission_type', $type);
        }

        // Stat cards act as quick filters for the table.
        if ($card === 'this_month') {
            $query->where('admission_date', '>=', $startOfMonth);
        } elseif ($card === 'readmissions') {
            $query->whereIn('patient_id', $this->readmissionPatientIdsSince($now->copy()->subDays(30)));
        }

        $admissions = $query->orderByDesc('admission_date')->paginate(10)->withQueryString();

        // Live search / instant pagination: return only the table partial.
        if (request()->ajax()) {
            return view('pages.emr.partials.admission-table', compact('admissions'))->render();
        }

        $totalAdmissions = Admission::count();
        $totalBeforeMonth = Admission::where('admission_date', '<', $startOfMonth)->count();
        $thisMonth = Admission::where('admission_date', '>=', $startOfMonth)->count();
        $lastMonth = Admission::where('admission_date', '>=', $startOfLastMonth)
            ->where('admission_date', '<', $startOfMonth)->count();

        $stayLengths = function ($start = null, $end = null) {
            $q = Admission::whereNotNull('admission_date')->whereNotNull('discharge_date');
            if ($start) {
                $q->where('admission_date', '>=', $start);
            }
            if ($end) {
                $q->where('admission_date', '<', $end);
            }
            return $q->get()->map(fn ($a) => max(1, $a->admission_date->diffInDays($a->discharge_date)));
        };
        $avgStay = round($stayLengths()->avg() ?? 0, 1);
        $avgStayThisMonth = round($stayLengths($startOfMonth)->avg() ?? 0, 1);
        $avgStayLastMonth = round($stayLengths($startOfLastMonth, $startOfMonth)->avg() ?? 0, 1);

        $readmissionIds30 = $this->readmissionPatientIdsSince($now->copy()->subDays(30));
        $readmissionIdsThisMonth = $this->readmissionPatientIdsSince($startOfMonth);
        $readmissionIdsLastMonth = $this->readmissionPatientIdsSince($startOfLastMonth);

        $patientsInWindow = Admission::where('admission_date', '>=', $now->copy()->subDays(30))
            ->pluck('patient_id')->unique()->count();
        $patientsInLastMonth = Admission::where('admission_date', '>=', $startOfLastMonth)
            ->where('admission_date', '<', $startOfMonth)
            ->pluck('patient_id')->unique()->count();

        $rate = $patientsInWindow > 0 ? round(($readmissionIds30->count() / $patientsInWindow) * 100, 1) : 0;
        $rateLastMonth = $patientsInLastMonth > 0 ? round(($readmissionIdsLastMonth->count() / $patientsInLastMonth) * 100, 1) : 0;

        $stats = [
            'total_admissions' => $totalAdmissions,
            'total_delta' => $totalBeforeMonth > 0
                ? round((($totalAdmissions - $totalBeforeMonth) / $totalBeforeMonth) * 100, 1) : 0,
            'this_month' => $thisMonth,
            'this_month_delta' => $lastMonth > 0
                ? round((($thisMonth - $lastMonth) / $lastMonth) * 100, 1) : 0,
            'avg_stay' => $avgStay,
            'avg_stay_delta' => round($avgStayThisMonth - $avgStayLastMonth, 1),
            'readmissions_30' => $readmissionIds30->count(),
            'readmissions_30_delta' => $readmissionIdsLastMonth->count() > 0
                ? round((($readmissionIds30->count() - $readmissionIdsLastMonth->count()) / $readmissionIdsLastMonth->count()) * 100, 1) : 0,
            'readmission_rate' => $rate,
            'readmission_rate_delta' => $rateLastMonth > 0
                ? round((($rate - $rateLastMonth) / $rateLastMonth) * 100, 1) : 0,
        ];

        $detailsAdmission = Admission::with('patient')->orderByDesc('admission_date')->first();

        $typeCounts = Admission::selectRaw('admission_type, COUNT(*) as total')
            ->groupBy('admission_type')
            ->pluck('total', 'admission_type');

        $typeTotal = max(1, array_sum($typeCounts->all()));

        $admissionTypes = collect(['Emergency', 'Elective', 'Observation', 'Transfer'])->map(function ($t) use ($typeCounts, $typeTotal) {
            $count = (int) ($typeCounts[$t] ?? 0);
            return [
                'type' => $t,
                'count' => $count,
                'pct' => round(($count / $typeTotal) * 100, 1),
            ];
        });

        return view('pages.emr.admission-history', compact('admissions', 'stats', 'detailsAdmission', 'admissionTypes'));
    }

    public function exportAdmissionHistory(Request $request)
    {
        // Export requires Full access to the EMR module.
        abort_unless(
            $request->user()->canEditModule('emr'),
            403,
            'You do not have permission to export admission data.'
        );

        $search = trim((string) $request->input('search'));
        $status = request('status');
        $type = request('admission_type');
        $card = request('card');

        $now = now();
        $startOfMonth = $now->copy()->startOfMonth();

        $query = Admission::with('patient');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('admission_no', 'like', "%{$search}%")
                    ->orWhere('diagnosis', 'like', "%{$search}%")
                    ->orWhere('attending_physician', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($status, ['Admitted', 'Discharged'])) {
            $query->where('status', $status);
        }

        if (in_array($type, ['Emergency', 'Elective', 'Observation', 'Transfer'])) {
            $query->where('admission_type', $type);
        }

        if ($card === 'this_month') {
            $query->where('admission_date', '>=', $startOfMonth);
        } elseif ($card === 'readmissions') {
            $query->whereIn('patient_id', $this->readmissionPatientIdsSince($now->copy()->subDays(30)));
        }

        $admissions = $query->orderByDesc('admission_date')->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="admission-history-' . now()->format('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($admissions) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Admission No', 'Patient No', 'Patient Name', 'Admission Date',
                'Discharge Date', 'Diagnosis', 'Type', 'Status', 'Attending Physician',
            ]);

            foreach ($admissions as $admission) {
                fputcsv($handle, [
                    $admission->admission_no,
                    $admission->patient->patient_no ?? '',
                    $admission->patient->full_name ?? '',
                    $admission->admission_date?->format('M d, Y'),
                    $admission->discharge_date?->format('M d, Y') ?? '-',
                    $admission->diagnosis,
                    $admission->admission_type,
                    $admission->status,
                    $admission->attending_physician,
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    protected function readmissionPatientIdsSince($since)
    {
        return Admission::where('admission_date', '>=', $since)
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) >= 2')
            ->pluck('patient_id');
    }

    public function medicalHistory(Request $request)
    {
        // Persist last viewed patient for seamless back-navigation
        $requestedId = $request->input('patient');
        $patient = null;
        if ($requestedId) {
            $patient = Patient::find($requestedId);
            if ($patient) {
                session(['last_patient_id' => $patient->id, 'emr_last_patient_id' => $patient->id]);
            }
        }
        if (! $patient) {
            $fallbackId = session('last_patient_id') ?? session('emr_last_patient_id');
            if ($fallbackId) {
                $patient = Patient::find($fallbackId);
            }
        }

        if (! $patient) {
            return view('pages.emr.medical-history-no-patient');
        }
        session(['last_patient_id' => $patient->id, 'emr_last_patient_id' => $patient->id]);

        // Defense-in-depth: verify EMR module access.
        abort_unless(
            $request->user()->canAccessModule('emr'),
            403,
            'You do not have access to medical history records.'
        );

        $this->logPatientActivity(
            $request,
            "Viewed medical history for {$patient->full_name} ({$patient->patient_no})",
            'Info',
            json_encode(['patient_id' => $patient->id, 'patient_no' => $patient->patient_no])
        );

        $conditions = PatientCondition::where('patient_id', $patient->id)->get();
        $surgeries = PatientSurgery::where('patient_id', $patient->id)->get();
        $allergies = PatientAllergy::where('patient_id', $patient->id)->get();
        $familyHistory = PatientFamilyHistory::where('patient_id', $patient->id)->get();
        $immunizations = PatientImmunization::where('patient_id', $patient->id)->get();
        $medications = PatientMedication::where('patient_id', $patient->id)->get();
        $socialHistory = PatientSocialHistory::where('patient_id', $patient->id)->first();
        $lifestyle = PatientLifestyle::where('patient_id', $patient->id)->first();
        $notes = PatientNote::where('patient_id', $patient->id)->orderByDesc('created_at')->get();
        $latestAdmission = Admission::where('patient_id', $patient->id)->orderByDesc('admission_date')->first();

        return view('pages.emr.medical-history', compact('patient', 'conditions', 'surgeries', 'allergies', 'familyHistory', 'immunizations', 'medications', 'socialHistory', 'lifestyle', 'notes', 'latestAdmission'));
    }

    public function storeCondition(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'condition' => 'required|string|max:255',
            'diagnosis_date' => 'nullable|date',
            'status' => 'nullable|string|max:50',
            'severity' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
        ]);

        PatientCondition::create($validated);

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Condition added successfully.');
    }

    public function storeSurgery(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'procedure' => 'required|string|max:255',
            'surgery_date' => 'required|date',
            'surgeon' => 'required|string|max:255',
            'facility' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        PatientSurgery::create($validated);

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Surgery added successfully.');
    }

    public function storeAllergy(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'allergen' => 'required|string|max:255',
            'reaction' => 'required|string|max:255',
            'severity' => 'nullable|string|max:50',
            'date_identified' => 'nullable|date',
        ]);

        PatientAllergy::create($validated);

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Allergy added successfully.');
    }

    public function storeMedication(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'medication' => 'required|string|max:255',
            'dosage' => 'required|string|max:255',
            'frequency' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date',
            'prescribed_by' => 'nullable|string|max:255',
            'status' => 'nullable|string|max:50',
        ]);

        PatientMedication::create($validated);

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Medication added successfully.');
    }

    public function storeImmunization(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'vaccine' => 'required|string|max:255',
            'date_administered' => 'required|date',
            'next_due' => 'nullable|date',
            'status' => 'nullable|string|max:50',
        ]);

        PatientImmunization::create($validated);

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Immunization added successfully.');
    }

    public function storeFamilyHistory(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'condition' => 'required|string|max:255',
            'relation' => 'required|string|max:255',
            'family_member' => 'required|string|max:255',
            'notes' => 'nullable|string',
        ]);

        PatientFamilyHistory::create($validated);

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Family history record added successfully.');
    }

    public function storeSocialHistory(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'marital_status' => 'nullable|string|max:50',
            'occupation' => 'nullable|string|max:255',
            'living_situation' => 'nullable|string|max:255',
            'education' => 'nullable|string|max:255',
        ]);

        PatientSocialHistory::updateOrCreate(
            ['patient_id' => $validated['patient_id']],
            $validated
        );

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Social history saved successfully.');
    }

    public function storeLifestyle(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'smoking_status' => 'nullable|string|max:255',
            'alcohol_use' => 'nullable|string|max:255',
            'exercise' => 'nullable|string|max:255',
            'diet' => 'nullable|string|max:255',
        ]);

        PatientLifestyle::updateOrCreate(
            ['patient_id' => $validated['patient_id']],
            $validated
        );

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Lifestyle saved successfully.');
    }

    public function storeMedicalHistoryNote(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'note' => 'required|string',
            'authored_by' => 'nullable|string|max:255',
        ]);

        PatientNote::create($validated);

        return redirect()->route('emr.medical-history', ['patient' => $request->patient_id])
            ->with('success', 'Note added successfully.');
    }

    public function laboratoryResults()
    {
        $search = trim((string) request('search'));
        $status = request('status');
        $priority = request('priority');
        $testType = request('test_type');

        $query = LaboratoryRequest::with('patient');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('request_no', 'like', "%{$search}%")
                    ->orWhere('test_type', 'like', "%{$search}%")
                    ->orWhere('requested_by', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($status, ['Pending', 'Processing', 'Released', 'Cancelled'])) {
            $query->where('status', $status);
        }

        if (in_array($priority, ['Routine', 'Urgent', 'High'])) {
            $query->where('priority', $priority);
        }

        if ($testType !== '' && $testType !== null) {
            $query->where('test_type', $testType);
        }

        $requests = $query->orderByDesc('date_requested')->paginate(10)->withQueryString();

        if (request()->ajax()) {
            return view('pages.emr.partials.lab-table', compact('requests'))->render();
        }

        $totalRequests = LaboratoryRequest::count();
        $pendingCount = LaboratoryRequest::where('status', 'Pending')->count();
        $processingCount = LaboratoryRequest::where('status', 'Processing')->count();
        $releasedCount = LaboratoryRequest::where('status', 'Released')->count();
        // Critical = urgent requests still open (same High|Urgent definition
        // the chart uses) plus any released result read as Critical.
        $criticalCount = LaboratoryRequest::whereIn('priority', ['High', 'Urgent'])
            ->where('status', '!=', 'Released')->count()
            + LaboratoryResult::where('interpretation', 'Critical')
                ->whereHas('request', fn ($q) => $q->where('status', 'Released'))->count();

        $stats = [
            'total_requests' => $totalRequests,
            'pending' => $pendingCount,
            'processing' => $processingCount,
            'released' => $releasedCount,
            'critical' => $criticalCount,
        ];

        $patients = Patient::orderBy('last_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'patient_no']);

        $labCharts = $this->laboratoryChartData();
        $testCategories = LaboratoryRequest::select('test_type')->distinct()->orderBy('test_type')->pluck('test_type');
        $recentActivities = LaboratoryRequest::with('patient:id,first_name,last_name')
            ->orderByDesc('updated_at')->take(6)->get(['id', 'request_no', 'patient_id', 'test_type', 'status', 'updated_at']);

        // Dynamic preview: first request on current page, or preview_lab query param, with results
        $previewLabRequest = null;
        if ($requests->isNotEmpty()) {
            $previewId = request()->input('preview_lab', $requests->first()->id);
            $previewLabRequest = LaboratoryRequest::with(['patient', 'results'])->find($previewId);
            if (!$previewLabRequest) {
                $previewLabRequest = LaboratoryRequest::with(['patient', 'results'])->find($requests->first()->id);
            }
            // Attach admission for preview if available
            if ($previewLabRequest && $previewLabRequest->patient) {
                $previewLabRequest->patient->loadMissing('admissions');
            }
        }

        return view('pages.emr.laboratory-results', compact('requests', 'stats', 'patients', 'labCharts', 'previewLabRequest', 'testCategories', 'recentActivities'));
    }

    public function prescriptions()
    {
        $search = trim((string) request('search'));
        $status = request('status');
        $priority = request('priority');

        $query = Prescription::with(['patient', 'items']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('rx_no', 'like', "%{$search}%")
                    ->orWhere('prescribed_by', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($p) use ($search) {
                        $p->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_no', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($status, ['Pending', 'Pending Review', 'Dispensed', 'Cancelled'])) {
            $query->where('status', $status);
        }

        if (in_array($priority, ['Routine', 'High'])) {
            $query->where('priority', $priority);
        }

        $prescriptions = $query->orderByDesc('date_prescribed')->paginate(10)->withQueryString();

        if (request()->ajax()) {
            return view('pages.emr.partials.prescription-table', compact('prescriptions'))->render();
        }

        $stats = [
            'total' => Prescription::count(),
            'today' => Prescription::whereDate('date_prescribed', today())->count(),
            'pending_review' => Prescription::where('status', 'Pending Review')->count(),
            'dispensed_today' => Prescription::where('status', 'Dispensed')->whereDate('updated_at', today())->count(),
            'pending' => Prescription::where('status', 'Pending')->count(),
            'cancelled' => Prescription::where('status', 'Cancelled')->count(),
        ];

        $patients = Patient::orderBy('last_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'patient_no']);
        $recentRxActivity = Prescription::with('patient:id,first_name,last_name')
            ->orderByDesc('updated_at')->take(6)->get(['id', 'rx_no', 'patient_id', 'status', 'updated_at']);

        $rxChartData = $this->prescriptionChartData();

        // Dynamic preview: first prescription on current page, or preview_rx query param, with items and patient admission
        $previewPrescription = null;
        if ($prescriptions->isNotEmpty()) {
            $previewId = request()->input('preview_rx', $prescriptions->first()->id);
            $previewPrescription = Prescription::with(['patient', 'items'])->find($previewId);
            if (!$previewPrescription) {
                $previewPrescription = Prescription::with(['patient', 'items'])->find($prescriptions->first()->id);
            }
        }

        return view('pages.emr.prescriptions', [
            'prescriptions' => $prescriptions,
            'stats' => $stats,
            'patients' => $patients,
            'rxCharts' => $rxChartData['series'],
            'avgTurnaroundMinutes' => $rxChartData['avg_turnaround_minutes'],
            'previewPrescription' => $previewPrescription,
            'recentRxActivity' => $recentRxActivity,
        ]);
    }

    public function storeLabRequest(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'test_type' => 'required|string|max:255',
            'department' => 'nullable|string|max:255',
            'requested_by' => 'nullable|string|max:255',
            'priority' => 'nullable|string|max:50',
        ]);

        $validated['request_no'] = 'LR-' . strtoupper(uniqid());
        $validated['status'] = 'Pending';
        $validated['date_requested'] = now();

        LaboratoryRequest::create($validated);

        return redirect()->route('emr.laboratory-results')
            ->with('success', 'Lab request created successfully.');
    }

    public function storePrescription(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'prescribed_by' => 'nullable|string|max:255',
            'date_prescribed' => 'required|date',
            'priority' => 'nullable|string|max:50',
            'items' => 'required|array|min:1',
            'items.*.medication' => 'required|string|max:255',
            'items.*.dosage' => 'required|string|max:255',
            'items.*.route' => 'nullable|string|max:255',
            'items.*.frequency' => 'nullable|string|max:255',
            'items.*.duration' => 'nullable|string|max:255',
        ]);

        $prescription = Prescription::create([
            'rx_no' => 'RX-' . strtoupper(uniqid()),
            'patient_id' => $validated['patient_id'],
            'prescribed_by' => $validated['prescribed_by'] ?? null,
            'date_prescribed' => $validated['date_prescribed'],
            'priority' => $validated['priority'] ?? 'Routine',
            'status' => 'Pending',
        ]);

        foreach ($validated['items'] as $item) {
            $prescription->items()->create($item);
        }

        return redirect()->route('emr.prescriptions')
            ->with('success', 'Prescription created successfully.');
    }

    public function appointments(Request $request)
    {
        $perPage = min((int) $request->input('per_page', 10), 100);
        $query = Appointment::with('patient');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('physician', 'like', "%{$search}%")
                  ->orWhere('reason', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('patient', function ($pq) use ($search) {
                      $pq->where('first_name', 'like', "%{$search}%")
                         ->orWhere('last_name', 'like', "%{$search}%")
                         ->orWhere('patient_no', 'like', "%{$search}%");
                  });
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('physician')) {
            $query->where('physician', $request->input('physician'));
        }
        if ($request->filled('date')) {
            $query->whereDate('scheduled_at', $request->input('date'));
        }

        $appointments = $query->orderByDesc('scheduled_at')->paginate($perPage)->withQueryString();

        $stats = [
            'total' => Appointment::count(),
            'today' => Appointment::whereDate('scheduled_at', today())->whereIn('status', ['Scheduled', 'Confirmed'])->count(),
            'scheduled' => Appointment::where('status', 'Scheduled')->count(),
            'completed' => Appointment::where('status', 'Completed')->count(),
            'cancelled' => Appointment::where('status', 'Cancelled')->count(),
        ];

        $patients = Patient::orderBy('last_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'patient_no']);
        $physicians = User::where('role', 'Physician')->where('status', 'Active')->orderBy('name')->get(['id', 'name']);

        return view('pages.emr.appointments', compact('appointments', 'stats', 'patients', 'physicians'));
    }

    /**
     * AJAX endpoint — returns only the table rows + pagination for
     * a filtered/sorted appointments query.
     */
    public function appointmentsData(Request $request)
    {
        $perPage = min((int) $request->input('per_page', 10), 100);
        $query = Appointment::with('patient');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('physician', 'like', "%{$search}%")
                  ->orWhere('reason', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('patient', function ($pq) use ($search) {
                      $pq->where('first_name', 'like', "%{$search}%")
                         ->orWhere('last_name', 'like', "%{$search}%")
                         ->orWhere('patient_no', 'like', "%{$search}%");
                  });
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('physician')) {
            $query->where('physician', $request->input('physician'));
        }
        if ($request->filled('date')) {
            $query->whereDate('scheduled_at', $request->input('date'));
        }

        $appointments = $query->orderByDesc('scheduled_at')->paginate($perPage)->withQueryString();

        $html = view('pages.emr.partials.appointment-table', compact('appointments'))->render();
        $pagination = view('pages.emr.partials.appointment-pagination', compact('appointments'))->render();

        return response()->json(['html' => $html, 'pagination' => $pagination]);
    }

    public function storeAppointment(Request $request)
    {
        abort_unless(auth()->user()->canEditModule('emr'), 403, 'You do not have permission to modify medical records.');

        $validated = $request->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'physician' => ['required', 'string', 'max:255'],
            'scheduled_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $appointment = Appointment::create($validated);

        \App\Services\AuditLogger::log(
            "Scheduled an appointment for {$appointment->patient->full_name} with {$appointment->physician} on {$appointment->scheduled_at->format('M d, Y h:i A')}",
            'EMR',
            ['appointment_id' => $appointment->id, 'patient_id' => $appointment->patient_id],
            'Info', 'Success', $request->user()
        );

        return redirect()->route('emr.appointments')
            ->with('success', "Appointment scheduled for {$appointment->patient->full_name} on {$appointment->scheduled_at->format('M d, Y h:i A')}.");
    }

    /**
     * Real counts backing the Laboratory Results charts.
     *
     * The 7-day window is anchored on the most recent request (falling back
     * to today on an empty table) so seeded/demo data still renders a
     * meaningful trend; with live data the anchor is simply "now".
     */
    private function laboratoryChartData(): array
    {
        $anchor = LaboratoryRequest::max('date_requested');
        $anchor = $anchor ? Carbon::parse($anchor)->startOfDay() : now()->startOfDay();
        $windowStart = $anchor->copy()->subDays(6);

        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $anchor->copy()->subDays($i);
            $days[$day->toDateString()] = [
                'label' => $day->format('D'),
                'total' => 0,
                'pending' => 0,
                'processing' => 0,
                'released' => 0,
                'critical' => 0,
            ];
        }

        LaboratoryRequest::query()
            ->whereBetween('date_requested', [$windowStart->copy()->startOfDay(), $anchor->copy()->endOfDay()])
            ->get(['date_requested', 'status', 'priority'])
            ->each(function ($request) use (&$days) {
                $key = Carbon::parse($request->date_requested)->toDateString();

                if (!isset($days[$key])) {
                    return;
                }

                $bucket = &$days[$key];
                $bucket['total']++;

                $statusKey = strtolower((string) $request->status);
                if (isset($bucket[$statusKey])) {
                    $bucket[$statusKey]++;
                }

                if (in_array($request->priority, ['High', 'Urgent']) && $request->status !== 'Released') {
                    $bucket['critical']++;
                }
            });

        // Test category distribution across all requests (top 5 + Others).
        $categoryRows = LaboratoryRequest::query()
            ->selectRaw('test_type, COUNT(*) AS total')
            ->groupBy('test_type')
            ->orderByDesc('total')
            ->get();

        $palette = ['#0AA66A', '#2563EB', '#F59E0B', '#7DD3C0', '#8B5CF6'];
        $topCategories = $categoryRows->take(5);
        $othersCount = $categoryRows->skip(5)->sum('total');

        $donutLabels = $topCategories->pluck('test_type')->all();
        $donutCounts = $topCategories->pluck('total')->map(fn ($count) => (int) $count)->all();
        $donutColors = array_slice(array_merge($palette, ['#94A3B8']), 0, count($donutLabels));

        if ($othersCount > 0) {
            $donutLabels[] = 'Others';
            $donutCounts[] = (int) $othersCount;
            $donutColors[] = '#94A3B8';
        }

        return [
            'dailyLabels' => array_column($days, 'label'),
            'dailyTotals' => array_map('intval', array_column($days, 'total')),
            'sparkTotal' => array_map('intval', array_column($days, 'total')),
            'sparkPending' => array_map('intval', array_column($days, 'pending')),
            'sparkProcessing' => array_map('intval', array_column($days, 'processing')),
            'sparkReleased' => array_map('intval', array_column($days, 'released')),
            'sparkCritical' => array_map('intval', array_column($days, 'critical')),
            'donut' => [
                'labels' => $donutLabels,
                'counts' => $donutCounts,
                'colors' => $donutColors,
                'total' => (int) $categoryRows->sum('total'),
            ],
        ];
    }

    /**
     * Real counts backing the Prescriptions sparklines plus an average
     * turnaround proxy (created -> last updated for Dispensed prescriptions),
     * mirroring the collection-time proxy used in BillingController.
     */
    private function prescriptionChartData(): array
    {
        $anchor = Prescription::max('date_prescribed');
        $anchor = $anchor ? Carbon::parse($anchor)->startOfDay() : now()->startOfDay();
        $windowStart = $anchor->copy()->subDays(6);

        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $anchor->copy()->subDays($i);
            $days[$day->toDateString()] = [
                'today' => 0,
                'pending_review' => 0,
                'dispensed' => 0,
                'pending' => 0,
                'cancelled' => 0,
                'turnaround_sum' => 0.0,
                'turnaround_n' => 0,
            ];
        }

        Prescription::query()
            ->whereBetween('date_prescribed', [$windowStart->toDateString(), $anchor->toDateString()])
            ->get(['date_prescribed', 'status', 'created_at', 'updated_at'])
            ->each(function ($prescription) use (&$days) {
                $key = Carbon::parse($prescription->date_prescribed)->toDateString();

                if (!isset($days[$key])) {
                    return;
                }

                $bucket = &$days[$key];
                $bucket['today']++;

                switch ($prescription->status) {
                    case 'Pending Review':
                        $bucket['pending_review']++;
                        break;
                    case 'Dispensed':
                        $bucket['dispensed']++;
                        break;
                    case 'Pending':
                        $bucket['pending']++;
                        break;
                    case 'Cancelled':
                        $bucket['cancelled']++;
                        break;
                }

                if ($prescription->status === 'Dispensed') {
                    $minutes = max(0.0, (float) $prescription->created_at->diffInMinutes($prescription->updated_at));
                    $bucket['turnaround_sum'] += $minutes;
                    $bucket['turnaround_n']++;
                }
            });

        $dispensed = Prescription::where('status', 'Dispensed')->get(['created_at', 'updated_at']);
        $avgTurnaroundMinutes = $dispensed->isNotEmpty()
            ? (int) round($dispensed->avg(fn ($p) => max(0.0, (float) $p->created_at->diffInMinutes($p->updated_at))))
            : 0;

        return [
            'series' => [
                'today' => array_map('intval', array_column($days, 'today')),
                'pendingReview' => array_map('intval', array_column($days, 'pending_review')),
                'dispensed' => array_map('intval', array_column($days, 'dispensed')),
                'pending' => array_map('intval', array_column($days, 'pending')),
                'cancelled' => array_map('intval', array_column($days, 'cancelled')),
                'turnaround' => array_map(
                    fn ($day) => $day['turnaround_n'] > 0 ? (int) round($day['turnaround_sum'] / $day['turnaround_n']) : 0,
                    array_values($days)
                ),
            ],
            'avg_turnaround_minutes' => $avgTurnaroundMinutes,
        ];
    }
}