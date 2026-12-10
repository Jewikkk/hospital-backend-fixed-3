@extends('layouts.app')

@section('title', 'Patient Records')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/patient-records.css') }}">
@endpush

@section('content')

    {{-- Resolved once, below: the banner and the script at the foot of the page both
     need to agree, and asking $errors twice is how a rejected save ends up
     shouting in one place while the dialog stays shut in the other. --}}
@php
    $anthropometricsFailed = $errors->has('height_cm') || $errors->has('weight_kg');
@endphp

    {{-- Measurement errors are also surfaced here, not only inside the modal. A
         rejected save that reports itself solely inside a dialog the redirect just
         closed looks exactly like a save that silently did nothing. --}}
    @if ($anthropometricsFailed)
        <div class="alert alert-danger" role="alert" style="margin:0 0 14px">
            <strong>Those measurements were not saved.</strong>
            <ul style="margin:6px 0 0;padding-left:18px">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $initials = static function ($name) {
            return collect(explode(' ', $name))->take(2)->map(fn ($word) => strtoupper(mb_substr($word, 0, 1)))->implode('');
        };
        $pill = static function ($status) {
            return match (true) {
                in_array($status, ['Active', 'Mild', 'Ongoing', 'Confirmed', 'Normal', 'Completed', 'Resolved']) => 'pill-green',
                in_array($status, ['Moderate', 'High', 'Pending Review', 'Urgent']) => 'pill-orange',
                in_array($status, ['Severe', 'Discontinued', 'Inactive', 'Cancelled', 'Critical']) => 'pill-red',
                default => 'pill-blue',
            };
        };
    @endphp

    <div class="page-header-row no-print">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Patient Records</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('emr.patient-registry') }}">Patient Records</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $patient->full_name }}</span>
            </p>
        </div>

        <div class="page-header-actions">
            <button class="btn-outline-pill" data-no-global-action onclick="window.location.href='{{ route('emr.patient-registry') }}'">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Patient List
            </button>
            <button class="btn-outline-pill" data-no-global-action onclick="window.location.href='{{ route('emr.patients.summary', ['patient' => $patient->id]) }}'">
                <i class="fa-solid fa-layer-group"></i>
                Patient Summary
            </button>
            <button class="btn-outline-pill" data-print-target="#pr-printable" data-print-title="PATIENT MEDICAL RECORD">
                <i class="fa-solid fa-print"></i>
                Print Record
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success" style="margin:12px 0;">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" style="margin:12px 0;">
            <ul style="margin:0;padding-left:18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="profile-banner mb-4 printable" id="pr-printable">

        <div class="profile-banner-avatar">{{ $initials($patient->full_name) }}</div>

        <div class="profile-banner-main">
            <div class="profile-banner-name">
                {{ $patient->full_name }}
                <span class="status {{ Str::lower($patient->status) }}">{{ $patient->status }}</span>
            </div>
            <p class="profile-banner-meta">
                Patient ID: <strong>{{ $patient->patient_no }}</strong>
                <span class="meta-sep">|</span>
                Age: <strong>{{ $patient->age }}</strong>
                <span class="meta-sep">|</span>
                <strong>{{ $patient->gender }}</strong>
                <span class="meta-sep">|</span>
                Blood Type: <strong>{{ $patient->blood_type ?? '--' }}</strong>
            </p>
            <p class="profile-banner-contact">
                <span><i class="fa-solid fa-phone"></i> @canEdit('emr'){{ $patient->contact_number }}@else{{ \App\Services\PiiMasker::maskPhone($patient->contact_number) }}@endcanEdit</span>
                <span><i class="fa-regular fa-envelope"></i> @canEdit('emr'){{ $patient->email }}@else{{ \App\Services\PiiMasker::maskEmail($patient->email) }}@endcanEdit</span>
                <span><i class="fa-solid fa-location-dot"></i> @canEdit('emr'){{ $patient->full_address }}@else — @endcanEdit</span>
            </p>
        </div>

        <div class="profile-banner-facts">
            <div>
                <p class="fact-label">Admission Date</p>
                <p class="fact-value">
                    @if($latestAdmission)
                        {{ $latestAdmission->admission_date ? $latestAdmission->admission_date->format('F d, Y h:i A') : '-' }}
                        <span style="font-size:11px;color:var(--text-light);margin-left:6px;">{{ $latestAdmission->admission_no }}</span>
                    @else
                        No admission
                    @endif
                </p>
            </div>
            <div>
                <p class="fact-label">Attending Physician</p>
                <p class="fact-value">{{ $latestAdmission->attending_physician ?? '—' }}</p>
            </div>
            <div>
                <p class="fact-label">Room / Bed</p>
                <p class="fact-value">
                    @if($latestAdmission && $latestAdmission->room)
                        Room {{ $latestAdmission->room }} / Bed {{ $latestAdmission->bed ?? '-' }}
                    @else
                        —
                    @endif
                </p>
            </div>
        </div>

    </div>

    {{-- PatientCare / EMRS metadata. Only opaque references are exchanged:
         no names, contact details, addresses or clinical narratives arrive
         through this integration, so this panel deliberately shows refs only. --}}
    <div class="analytics-card mb-4">
        <div class="analytics-header">
            <h4>External Records <span style="font-size:12px;font-weight:500;color:var(--text-light);">— PatientCare / EMRS</span></h4>
        </div>
        <div style="padding:16px;">
            @if (! $externalRef && $externalEncounters->isEmpty())
                <p class="text-muted" style="margin:0;">
                    No external records linked to this patient. Mapping is provided by the partner's patient_ref export.
                </p>
            @else
                @if ($externalRef)
                    <p style="margin:0 0 10px;font-size:12.5px;color:var(--text-light);">
                        Opaque patient reference: <strong>{{ $externalRef->patient_ref }}</strong>
                    </p>
                @endif
                @forelse ($externalEncounters as $encounter)
                    <div style="padding:10px 0;border-top:1px solid var(--border);">
                        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                            <span class="status outpatient">{{ $encounter->encounter_type ?: 'ENCOUNTER' }}</span>
                            <strong style="font-size:13px;">{{ $encounter->encounter_ref }}</strong>
                            <span class="text-muted" style="font-size:12px;">
                                {{ $encounter->started_at ? $encounter->started_at->format('M d, Y h:i A') : '—' }}
                                @if ($encounter->ended_at) &ndash; {{ $encounter->ended_at->format('M d, Y h:i A') }} @endif
                            </span>
                            @if ($encounter->diagnosis_code)
                                <span class="text-muted" style="font-size:12px;">ICD: {{ $encounter->diagnosis_code }}</span>
                            @endif
                            <span class="status emrs">{{ $encounter->status }}</span>
                        </div>
                        @foreach ($encounter->dischargeSummaries as $summary)
                            <div style="margin:6px 0 0 18px;font-size:12px;color:var(--text-light);">
                                <i class="fa-solid fa-arrow-right"></i>
                                Discharge {{ $summary->discharge_ref }}
                                @if ($summary->discharged_at) — {{ $summary->discharged_at->format('M d, Y h:i A') }} @endif
                            </div>
                        @endforeach
                    </div>
                @empty
                    <p class="text-muted" style="margin:0;">Patient is mapped, but no encounters have been received yet.</p>
                @endforelse

                @if (isset($externalDocuments) && $externalDocuments->isNotEmpty())
                    <div style="margin-top:12px;">
                        <p style="margin:0 0 6px;font-size:12px;font-weight:600;color:var(--text-light);">Clinical documents (opaque references)</p>
                        @foreach ($externalDocuments as $document)
                            <div style="padding:6px 0;border-top:1px solid var(--border);font-size:12px;">
                                <span class="status emrs">{{ $document->status }}</span>
                                <strong>{{ $document->document_ref }}</strong>
                                <span class="text-muted">on {{ $document->encounter_ref }}</span>
                                @if ($document->source) <span class="text-muted">· {{ $document->source }}</span> @endif
                                <span class="text-muted">· {{ $document->created_at->format('M d, Y h:i A') }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif

                <p style="margin:10px 0 0;font-size:12px;color:var(--text-light);">
                    Only opaque references and document status cross this boundary; no clinical narrative or remote file is exchanged.
                </p>
            @endif
        </div>
    </div>

    <div class="record-tabs mb-4">
        <button class="record-tab active" data-tab="overview"><i class="fa-solid fa-user"></i> Overview</button>
        
        <button class="record-tab" data-tab="vital-signs"><i class="fa-solid fa-heart-pulse"></i> Vital Signs</button>
        <button class="record-tab" data-tab="diagnosis"><i class="fa-solid fa-stethoscope"></i> Diagnosis</button>
        <button class="record-tab" data-tab="laboratory"><i class="fa-solid fa-flask"></i> Laboratory</button>
        <button class="record-tab" data-tab="medications"><i class="fa-solid fa-pills"></i> Medications</button>
        <button class="record-tab" data-tab="prescriptions"><i class="fa-regular fa-file-lines"></i> Prescriptions</button>
        <button class="record-tab" data-tab="clinical-notes"><i class="fa-regular fa-note-sticky"></i> Clinical Notes</button>
        <button class="record-tab" data-tab="attachments"><i class="fa-solid fa-paperclip"></i> Attachments</button>
    </div>

    <div class="record-tab-panels">

        <div class="record-tab-panel active" id="panel-overview">

            <div class="analytics-card mb-4">
                <div class="analytics-header">
                    <h4>Current Visit Summary</h4>
                </div>

                {{-- Labels match what the values actually hold. This card previously
                     called an admission diagnosis the "Chief Complaint" (a
                     complaint is what the patient reports on arrival; nothing
                     here records it), put the admission's Admitted/Discharged
                     status under a heading reading "Condition", rendered a
                     discharge date as the "Discharge Plan", and listed every
                     chronic condition the patient has ever had under a
                     heading reading simply "Diagnosis".

                     The admission's own diagnosis and status are different
                     facts from the patient's registration status, so both are
                     shown and both are named. The Diagnosis tab carries the
                     per-condition table with dates and clinician. --}}
                <div class="visit-summary-grid">
                    <div>
                        <p class="fact-label">Admission Diagnosis</p>
                        <p class="fact-value">{{ $latestAdmission->diagnosis ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="fact-label">Chronic Conditions</p>
                        <p class="fact-value">{{ $conditions->isNotEmpty() ? $conditions->pluck('condition')->implode(', ') : '—' }}</p>
                    </div>
                    <div>
                        <p class="fact-label">Patient Status</p>
                        <span class="status {{ Str::lower($patient->status) }}">{{ $patient->status }}</span>
                    </div>
                    <div>
                        <p class="fact-label">Visit Status</p>
                        <span class="status stable">{{ $latestAdmission ? $latestAdmission->status : '—' }}</span>
                    </div>
                    <div>
                        <p class="fact-label">Discharge Date</p>
                        <p class="fact-value">{{ $latestAdmission && $latestAdmission->discharge_date ? $latestAdmission->discharge_date->format('F d, Y') : ($latestAdmission ? 'Not discharged' : '—') }}</p>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4 align-items-stretch">

                <div class="col-lg-5">
                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Timeline of Current Visit</h4>
                        </div>

                        <ul class="visit-timeline">

                            @forelse ($admissions->take(5) as $admission)
                                <li @if($loop->last) class="last" @endif>
                                    <span class="timeline-icon blue"><i class="fa-regular fa-square-check"></i></span>
                                    <div class="timeline-content">
                                        <h6>Admission — {{ $admission->admission_no }}</h6>
                                        <p class="timeline-datetime">{{ $admission->admission_date ? $admission->admission_date->format('F d, Y h:i A') : '-' }}</p>
                                        <p class="timeline-desc">{{ $admission->diagnosis ?? ($admission->department ?? $admission->admission_type) }}</p>
                                    </div>
                                    <span class="timeline-doctor">{{ $admission->attending_physician ?? '—' }}</span>
                                </li>
                            @empty
                                <li class="last">
                                    <div class="timeline-content">
                                        <h6>No visits recorded</h6>
                                        <p class="timeline-desc">Admissions for this patient will appear here.</p>
                                    </div>
                                </li>
                            @endforelse

                        </ul>

                        {{-- The Medical History tab was removed as a duplicate of the
                             standalone page. This link used to target that tab, which
                             held no timeline at all. --}}
                        <a href="{{ route('emr.medical-history', ['patient' => $patient->id]) }}" class="btn-view-full-timeline">View Full Medical History</a>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="d-flex flex-column gap-4 h-100">

                        <div class="analytics-card">
                            <div class="analytics-header">
                                <h4>Active Medications</h4>
                                <a href="#" class="card-link-more small-link" data-goto-tab="medications">View All</a>
                            </div>

                            <ul class="medication-list">
                                @forelse ($medications->where('status', '!=', 'Discontinued') as $medication)
                                    <li>
                                        <span class="med-dot"></span>
                                        <div class="med-info">
                                            <h6>{{ $medication->medication }}</h6>
                                            <p>{{ $medication->dosage }} &bull; {{ $medication->frequency }}</p>
                                        </div>
                                        <span class="pill {{ $pill($medication->status) }}">{{ $medication->status }}</span>
                                    </li>
                                @empty
                                    <li>
                                        <p class="m-0">No active medications.</p>
                                    </li>
                                @endforelse
                            </ul>
                        </div>

                        <div class="analytics-card flex-grow-1">
                            <div class="analytics-header">
                                <h4>Allergies</h4>
                            </div>
                            @forelse ($allergies as $allergy)
                                <ul class="medication-list">
                                    <li>
                                        <span class="med-dot"></span>
                                        <div class="med-info">
                                            <h6>{{ $allergy->allergen }}</h6>
                                            <p>{{ $allergy->reaction }}</p>
                                        </div>
                                        <span class="pill {{ $pill($allergy->severity) }}">{{ $allergy->severity }}</span>
                                    </li>
                                </ul>
                            @empty
                                <p class="allergy-ok"><i class="fa-solid fa-shield-heart"></i> No known allergies</p>
                            @endforelse
                        </div>

                    </div>
                </div>

                <div class="col-lg-3">
                    <div class="d-flex flex-column gap-4 h-100">

                        <div class="analytics-card">
                            <div class="analytics-header">
                                <h4>Patient Summary</h4>
                                @canEdit('emr')
                                    <button type="button" class="btn-outline-small" data-bs-toggle="modal" data-bs-target="#anthropometricsModal"
                                            title="Record height and weight, from which BMI is calculated">
                                        <i class="fa-solid fa-ruler-combined"></i> Measure
                                    </button>
                                @endcanEdit
                            </div>
                            <ul class="kv-list">
                                <li><span>Date of Birth</span><strong>{{ $patient->birth_date ? $patient->birth_date->format('F d, Y') . ' (' . $patient->age . ')' : '-' }}</strong></li>
                                <li><span>Gender</span><strong>{{ $patient->gender }}</strong></li>
                                <li><span>Blood Type</span><strong>{{ $patient->blood_type ?? '—' }}</strong></li>
                                {{-- BMI is derived from height_cm and weight_kg by the model. It is
                                     never stored, so this figure cannot disagree with the two
                                     measurements shown beside it. --}}
                                <li>
                                    <span>Height / Weight</span>
                                    <strong>
                                        @if ($patient->hasAnthropometrics())
                                            {{ rtrim(rtrim(number_format((float) $patient->height_cm, 1), '0'), '.') }} cm
                                            &bull;
                                            {{ rtrim(rtrim(number_format((float) $patient->weight_kg, 1), '0'), '.') }} kg
                                        @else
                                            {{-- The path to recording a measurement belongs on the value itself,
                                                 not only on a button in the card header. --}}
                                            <a href="#" data-bs-toggle="modal" data-bs-target="#anthropometricsModal">Not measured &mdash; record now</a>
                                        @endif
                                    </strong>
                                </li>
                                <li>
                                    <span>BMI @if ($patient->bmi !== null) <small style="color:var(--text-secondary)">(kg/m&sup2;)</small> @endif</span>
                                    <strong>
                                        @if ($patient->bmi === null)
                                            {{-- "Not calculated" rather than a dash. A dash next to a
                                                 label reads as a value of zero, which is a clinical claim. --}}
                                            <span style="color:var(--text-secondary);font-weight:400">Not calculated</span>
                                        @else
                                            <span style="font-size:15px">{{ number_format($patient->bmi, 1) }}</span>
                                            <span class="bmi-flag bmi-{{ $patient->bmi_flag }}">{{ $patient->bmi_category }}</span>
                                            @if ($patient->anthropometrics_recorded_at)
                                                <br><small style="color:var(--text-secondary);font-weight:400">
                                                    measured {{ $patient->anthropometrics_recorded_at->format('M d, Y') }}
                                                    @if ($patient->anthropometrics_recorded_by)
                                                        by {{ $patient->anthropometrics_recorded_by }}
                                                    @endif
                                                </small>
                                            @endif
                                        @endif
                                    </strong>
                                </li>
                                <li><span>Civil Status</span><strong>{{ $socialHistory->marital_status ?? '—' }}</strong></li>
                                <li><span>Occupation</span><strong>{{ $socialHistory->occupation ?? '—' }}</strong></li>
                                <li><span>Contact Number</span><strong>@canEdit('emr'){{ $patient->contact_number ?? '—' }}@else{{ $patient->contact_number ? \App\Services\PiiMasker::maskPhone($patient->contact_number) : '—' }}@endcanEdit</strong></li>
                                <li><span>Emergency Contact</span><strong>@canEdit('emr'){{ $patient->emergency_contact ?? '—' }}@else{{ $patient->emergency_contact ? \App\Services\PiiMasker::maskPhone($patient->emergency_contact) : '—' }}@endcanEdit</strong></li>
                                <li><span>Address</span><strong>@canEdit('emr'){{ $patient->full_address ?? '—' }}@else — @endcanEdit</strong></li>
                            </ul>
                        </div>

                        <div class="analytics-card">
                            <div class="analytics-header">
                                <h4>Recent Visits</h4>
                                <a href="{{ route('emr.medical-history', ['patient' => $patient->id]) }}" class="card-link-more small-link">View All</a>
                            </div>
                            <ul class="recent-visits-list">
                                @forelse ($admissions->take(3) as $admission)
                                    <li>
                                        <div class="rv-top">
                                            <strong>{{ $admission->admission_date ? $admission->admission_date->format('M d, Y') : '-' }}@if($admission->discharge_date) &ndash; {{ $admission->discharge_date->format('M d, Y') }}@else &ndash; Present @endif</strong>
                                            <span class="pill {{ $admission->status === 'Admitted' ? 'pill-green' : 'pill-blue' }}">{{ $admission->status }}</span>
                                        </div>
                                        <p>{{ $admission->diagnosis ?? ($admission->department ?? 'Admission ' . $admission->admission_no) }}</p>
                                    </li>
                                @empty
                                    <li><p class="m-0">No recorded visits yet.</p></li>
                                @endforelse
                            </ul>
                        </div>

                        {{-- The "Important Notes" card is gone. It rendered
                             $notes->take(1) — the newest note — which the
                             Clinical Notes tab already lists in full, in the
                             same order, with the same author and timestamp. The
                             newest note therefore appeared three times on this
                             page. The Clinical Assessment card in the Diagnosis
                             tab used $notes->first() and is gone for the same
                             reason; its admission-diagnosis fallback duplicated
                             the Current Diagnosis table beside it.

                             The Clinical Notes tab keeps the data and the Add
                             Note action. --}}

                    </div>
                </div>

            </div>

        </div>

        <div class="record-tab-panel" id="panel-vital-signs">

            <div class="analytics-card mb-4">
                <div class="analytics-header">
                    <h4>Latest Vital Signs</h4>
                    @if ($vitals->isNotEmpty())
                        <span class="pill pill-blue">Recorded {{ $vitals->first()->recorded_at->format('F j, Y') }} &bull; {{ $vitals->first()->recorded_at->format('h:i A') }}</span>
                    @endif
                </div>
                <div class="visit-summary-grid">
                    <div>
                        <p class="fact-label">Blood Pressure</p>
                        <p class="fact-value">{{ $vitals->first()->blood_pressure ?? '--' }} mmHg</p>
                    </div>
                    <div>
                        <p class="fact-label">Heart Rate</p>
                        <p class="fact-value">{{ $vitals->first()->heart_rate ?? '--' }} bpm</p>
                    </div>
                    <div>
                        <p class="fact-label">Temperature</p>
                        <p class="fact-value">{{ $vitals->first()->temperature ?? '--' }} &deg;C</p>
                    </div>
                    <div>
                        <p class="fact-label">Respiratory Rate</p>
                        <p class="fact-value">{{ $vitals->first()->respiratory_rate ?? '--' }} breaths/min</p>
                    </div>
                    <div>
                        <p class="fact-label">Oxygen Saturation</p>
                        <p class="fact-value">{{ $vitals->first()->o2_sat ?? '--' }}%</p>
                    </div>
                </div>
            </div>

            <div class="analytics-card">
                <div class="analytics-header">
                    <h4>Vital Signs History</h4>
                </div>
                <div class="table-responsive">
                    <table class="table table-clean">
                        <thead>
                            <tr>
                                <th>Date / Time</th>
                                <th>Blood Pressure</th>
                                <th>Heart Rate</th>
                                <th>Temp</th>
                                <th>RR</th>
                                <th>O2 Sat</th>
                                <th>Recorded By</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($vitals as $vital)
                                <tr>
                                    <td>{{ $vital->recorded_at ? $vital->recorded_at->format('M d, Y') : '-' }} &nbsp;{{ $vital->recorded_at ? $vital->recorded_at->format('h:i A') : '' }}</td>
                                    <td>{{ $vital->blood_pressure }} mmHg</td>
                                    <td>{{ $vital->heart_rate }} bpm</td>
                                    <td>{{ $vital->temperature }} &deg;C</td>
                                    <td>{{ $vital->respiratory_rate }}</td>
                                    <td>{{ $vital->o2_sat }}%</td>
                                    <td>{{ $vital->recorded_by }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center">No vital signs recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <div class="record-tab-panel" id="panel-diagnosis">

            <div class="analytics-card mb-4">
                <div class="analytics-header">
                    <h4>Current Diagnosis</h4>
                </div>
                <div class="table-responsive">
                    <table class="table table-clean">
                        <thead>
                            <tr>
                                <th>Diagnosis</th>
                                <th>Type</th>
                                <th>Diagnosed By</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if($conditions->isNotEmpty())
                                @foreach ($conditions as $condition)
                                    <tr>
                                        <td>{{ $condition->condition }}</td>
                                        <td><span class="pill pill-blue">{{ $condition->status }}</span></td>
                                        <td>{{ $latestAdmission->attending_physician ?? '—' }}</td>
                                        <td>{{ $condition->diagnosis_date ? $condition->diagnosis_date->format('M d, Y') : '-' }}</td>
                                        <td><span class="pill {{ $pill($condition->status) }}">{{ $condition->status }}</span></td>
                                    </tr>
                                @endforeach
                            @elseif($latestAdmission && $latestAdmission->diagnosis)
                                <tr>
                                    <td>{{ $latestAdmission->diagnosis }}</td>
                                    <td><span class="pill pill-blue">{{ $latestAdmission->admission_no }}</span></td>
                                    <td>{{ $latestAdmission->attending_physician ?? '—' }}</td>
                                    <td>{{ $latestAdmission->admission_date ? $latestAdmission->admission_date->format('M d, Y') : '-' }}</td>
                                    <td><span class="pill pill-green">{{ $latestAdmission->status }}</span></td>
                                </tr>
                            @else
                                <tr>
                                    <td colspan="5" class="text-center">No diagnosis recorded.</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <div class="record-tab-panel" id="panel-laboratory">

            <div class="analytics-card">
                <div class="analytics-header">
                    <h4>Laboratory Results</h4>
                    <a href="{{ route('emr.laboratory-results') }}" class="card-link-more small-link">Full Lab Records</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-clean">
                        <thead>
                            <tr>
                                <th>Test</th>
                                <th>Result</th>
                                <th>Normal Range</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($labRequests as $labRequest)
                                <tr>
                                    <td>{{ $labRequest->test_type }}</td>
                                    <td>
                                        @forelse ($labRequest->results->take(2) as $labResult)
                                            <div>{{ $labResult->parameter }}: {{ $labResult->result }}</div>
                                        @empty
                                            <span class="text-light">Awaiting results</span>
                                        @endforelse
                                        @if ($labRequest->results->count() > 2)
                                            <a href="{{ route('emr.laboratory-results.show', $labRequest) }}" class="small-link">View all {{ $labRequest->results->count() }} results</a>
                                        @endif
                                    </td>
                                    <td>{{ $labRequest->results->first()->reference_range ?? '—' }}</td>
                                    <td>{{ $labRequest->date_requested ? $labRequest->date_requested->format('M d, Y') : '-' }}</td>
                                    <td><span class="pill {{ $pill($labRequest->status) }}">{{ $labRequest->status }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center">No laboratory requests recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <div class="record-tab-panel" id="panel-medications">

            <div class="analytics-card">
                <div class="analytics-header">
                    <h4>Medications</h4>
                </div>
                <div class="table-responsive">
                    <table class="table table-clean">
                        <thead>
                            <tr>
                                <th>Medication</th>
                                <th>Dosage</th>
                                <th>Frequency</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Prescribed By</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($medications as $medication)
                                <tr>
                                    <td>{{ $medication->medication }}</td>
                                    <td>{{ $medication->dosage }}</td>
                                    <td>{{ $medication->frequency }}</td>
                                    <td>{{ $medication->start_date ? $medication->start_date->format('M d, Y') : '—' }}</td>
                                    <td>{{ $medication->end_date ? $medication->end_date->format('M d, Y') : '—' }}</td>
                                    <td>{{ $medication->prescribed_by ?: '—' }}</td>
                                    <td><span class="pill {{ $pill($medication->status) }}">{{ $medication->status }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center">No medications recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <div class="record-tab-panel" id="panel-prescriptions">

            <div class="analytics-card">
                <div class="analytics-header">
                    <h4>Prescriptions</h4>
                    <a href="{{ route('emr.prescriptions') }}" class="card-link-more small-link">Full Prescriptions Page</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-clean">
                        <thead>
                            <tr>
                                <th>Prescription No.</th>
                                <th>Date</th>
                                <th>Prescribed By</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($prescriptions as $prescription)
                                <tr>
                                    <td>{{ $prescription->rx_no }}</td>
                                    <td>{{ $prescription->date_prescribed ? $prescription->date_prescribed->format('M d, Y') : '-' }}</td>
                                    <td>{{ $prescription->prescribed_by ?? '—' }}</td>
                                    <td><span class="pill {{ $pill($prescription->status) }}">{{ $prescription->status }}</span></td>
                                    <td><a href="{{ route('emr.prescriptions.show', $prescription) }}" class="card-link-more small-link">View</a></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center">No prescriptions recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <div class="record-tab-panel" id="panel-clinical-notes">

            <div class="analytics-card mb-4">
                <div class="analytics-header">
                    <h4>Clinical Notes</h4>
                    @canEdit('emr')
                        <a href="#" class="card-link-more small-link" data-bs-toggle="modal" data-bs-target="#addNoteModal">Add Note</a>
                    @endcanEdit
                </div>
                @forelse ($notes as $note)
                    <div class="important-note-box {{ !$loop->last ? 'mb-3' : '' }}">
                        <p>{{ $note->note }}</p>
                        <p class="note-meta">{{ $note->authored_by ? $note->authored_by . ' &nbsp;&bull;&nbsp; ' : '' }}{{ $note->created_at->format('M d, Y, h:i A') }}</p>
                    </div>
                @empty
                    <div class="important-note-box">
                        <p>No clinical notes recorded yet.</p>
                    </div>
                @endforelse
            </div>

        </div>

        <div class="record-tab-panel" id="panel-attachments">

            <div class="analytics-card">
                <div class="analytics-header">
                    <h4>Document Attachments</h4>
                </div>

                {{-- There is no attachments table, model or upload endpoint
                     behind this tab. It previously rendered four hardcoded
                     files with invented dates and sizes for every patient.
                     Show an honest empty state until storage exists. --}}
                <p class="m-0 text-center" style="padding:32px 16px;color:var(--text-light);">No documents on file for this patient.</p>
            </div>

        </div>

    </div>

    @canEdit('emr')
        <div class="modal fade" id="addNoteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.patient-records.notes.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Add Clinical Note</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Note <span class="text-danger">*</span></label>
                            <textarea name="note" class="form-control" rows="5" placeholder="Enter clinical note..." required></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Authored By</label>
                            <input type="text" name="authored_by" class="form-control" placeholder="e.g. Dr. Maria Santos">
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-outline-small" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Note</button>
                    </div>
                </form>
            </div>
        </div>
        {{-- This closes .modal itself. Without it the browser keeps parsing, and
             the next modal on the page becomes a CHILD of #addNoteModal - which is
             display:none until shown, so opening it appears to do nothing. The
             unclosed div was harmless while it was the last modal here. --}}
        </div>
    @endcanEdit

    @canEdit('emr')
        {{-- Anthropometrics are measured once and belong to the patient rather than
             to a visit, so they are edited here rather than on the vital signs
             chart. There is no BMI field: it is computed from the two below. --}}
        <div class="modal fade" id="anthropometricsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.patients.anthropometrics.update', $patient) }}" method="POST" data-no-global-action>
                    @csrf
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Record Height &amp; Weight</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        @if ($errors->any() && ($errors->has('height_cm') || $errors->has('weight_kg')))
                            <div class="alert alert-danger py-2 px-3" style="font-size:13px;">
                                @foreach ($errors->all() as $error)
                                    <div>{{ $error }}</div>
                                @endforeach
                            </div>
                        @endif

                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label" for="anthroHeight">Height (cm)</label>
                                <input type="number" step="0.1" min="30" max="250" id="anthroHeight" name="height_cm"
                                       class="form-control" value="{{ old('height_cm', $patient->height_cm) }}"
                                       placeholder="e.g. 170">
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="anthroWeight">Weight (kg)</label>
                                <input type="number" step="0.1" min="1" max="400" id="anthroWeight" name="weight_kg"
                                       class="form-control" value="{{ old('weight_kg', $patient->weight_kg) }}"
                                       placeholder="e.g. 70">
                            </div>
                        </div>

                        <p class="mt-3 mb-0" style="font-size:12px;color:var(--text-secondary);">
                            Both or neither &mdash; BMI cannot be calculated from one measurement.
                            Leave both blank to clear the record.
                            BMI is calculated from these two values and is never entered by hand.
                        </p>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-outline-small" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Measurements</button>
                    </div>
                </form>
            </div>
        </div>
        </div>
    @endcanEdit
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ vasset('assets/js/patient-records.js') }}"></script>
    <script>
        // Persist last viewed patient for seamless return via sidebar
        try { localStorage.setItem('emr_last_patient_id', '{{ $patient->id }}'); sessionStorage.setItem('emr_last_patient_id', '{{ $patient->id }}'); } catch(e){}

        // A rejected measurement used to look like nothing happened: the errors
        // were rendered inside the modal, which was closed by the redirect. Reopen
        // it, and shout on the page too, so the reason is visible either way.
        (function () {
            var failed = @json($anthropometricsFailed);
            if (!failed || !window.bootstrap) return;
            var el = document.getElementById('anthropometricsModal');
            if (el) new bootstrap.Modal(el).show();
        })();
    </script>
@endpush
