@extends('layouts.app')

@section('title', 'Patient Records')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/patient-records.css') }}">
@endpush

@section('content')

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
                <span><i class="fa-solid fa-location-dot"></i> @canEdit('emr'){{ $patient->address }}@else — @endcanEdit</span>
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

    <div class="record-tabs mb-4">
        <button class="record-tab active" data-tab="overview"><i class="fa-solid fa-user"></i> Overview</button>
        <button class="record-tab" data-tab="medical-history"><i class="fa-solid fa-notes-medical"></i> Medical History</button>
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

                <div class="visit-summary-grid">
                    <div>
                        <p class="fact-label">Chief Complaint</p>
                        <p class="fact-value">{{ $latestAdmission->diagnosis ?? ($conditions->first()->condition ?? '—') }}</p>
                    </div>
                    <div>
                        <p class="fact-label">Diagnosis</p>
                        <p class="fact-value">{{ $conditions->isNotEmpty() ? $conditions->pluck('condition')->implode(', ') : ($latestAdmission->diagnosis ?? '—') }}</p>
                    </div>
                    <div>
                        <p class="fact-label">Status</p>
                        <span class="status {{ Str::lower($patient->status) }}">{{ $patient->status }}</span>
                    </div>
                    <div>
                        <p class="fact-label">Condition</p>
                        <span class="status stable">{{ $latestAdmission ? $latestAdmission->status : '—' }}</span>
                    </div>
                    <div>
                        <p class="fact-label">Discharge Plan</p>
                        <p class="fact-value">{{ $latestAdmission && $latestAdmission->discharge_date ? $latestAdmission->discharge_date->format('F d, Y') : ($latestAdmission ? 'Admitted — no discharge date set' : '—') }}</p>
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

                        <button class="btn-view-full-timeline" data-goto-tab="medical-history">View Full Timeline</button>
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
                            </div>
                            <ul class="kv-list">
                                <li><span>Date of Birth</span><strong>{{ $patient->birth_date ? $patient->birth_date->format('F d, Y') . ' (' . $patient->age . ')' : '-' }}</strong></li>
                                <li><span>Gender</span><strong>{{ $patient->gender }}</strong></li>
                                <li><span>Blood Type</span><strong>{{ $patient->blood_type ?? '—' }}</strong></li>
                                <li><span>Civil Status</span><strong>{{ $socialHistory->marital_status ?? '—' }}</strong></li>
                                <li><span>Occupation</span><strong>{{ $socialHistory->occupation ?? '—' }}</strong></li>
                                <li><span>Contact Number</span><strong>@canEdit('emr'){{ $patient->contact_number ?? '—' }}@else{{ $patient->contact_number ? \App\Services\PiiMasker::maskPhone($patient->contact_number) : '—' }}@endcanEdit</strong></li>
                                <li><span>Emergency Contact</span><strong>@canEdit('emr'){{ $patient->emergency_contact ?? '—' }}@else{{ $patient->emergency_contact ? \App\Services\PiiMasker::maskPhone($patient->emergency_contact) : '—' }}@endcanEdit</strong></li>
                                <li><span>Address</span><strong>@canEdit('emr'){{ $patient->address ?? '—' }}@else — @endcanEdit</strong></li>
                            </ul>
                        </div>

                        <div class="analytics-card">
                            <div class="analytics-header">
                                <h4>Recent Visits</h4>
                                <a href="#" class="card-link-more small-link" data-goto-tab="medical-history">View All</a>
                            </div>
                            <ul class="recent-visits-list">
                                @forelse ($admissions->take(3) as $admission)
                                    <li>
                                        <div class="rv-top">
                                            <strong>{{ $admission->admission_date ? $admission->admission_date->format('M d, Y') : '-' }}@if($admission->discharge_date) &ndash; {{ $admission->discharge_date->format('M d, Y') }}@else &ndash; Present @endif</strong>
                                            <span class="pill {{ $admission->status === 'Admitted' ? 'pill-green' : 'pill-blue' }}">{{ $admission->status === 'Admitted' ? $patient->status : $admission->status }}</span>
                                        </div>
                                        <p>{{ $admission->diagnosis ?? ($admission->department ?? 'Admission ' . $admission->admission_no) }}</p>
                                    </li>
                                @empty
                                    <li><p class="m-0">No recorded visits yet.</p></li>
                                @endforelse
                            </ul>
                        </div>

                        <div class="analytics-card flex-grow-1">
                            <div class="analytics-header">
                                <h4>Important Notes</h4>
                                @canEdit('emr')
                                    <a href="#" class="card-link-more small-link" data-bs-toggle="modal" data-bs-target="#addNoteModal">Add Note</a>
                                @endcanEdit
                            </div>
                            @forelse ($notes->take(1) as $note)
                                <div class="important-note-box">
                                    <p>{{ $note->note }}</p>
                                    <p class="note-meta">{{ $note->authored_by ? $note->authored_by . ' &nbsp;&bull;&nbsp; ' : '' }}{{ $note->created_at->format('M d, Y') }}</p>
                                </div>
                            @empty
                                <div class="important-note-box">
                                    <p>No notes recorded yet.</p>
                                </div>
                            @endforelse
                        </div>

                    </div>
                </div>

            </div>

        </div>

        <div class="record-tab-panel" id="panel-medical-history">

            <div class="row g-4 mb-4 align-items-stretch">

                <div class="col-lg-7">
                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Chronic Conditions</h4>
                            <a href="{{ route('emr.medical-history', ['patient' => $patient->id]) }}" class="card-link-more small-link">Full History</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-clean">
                                <thead>
                                    <tr>
                                        <th>Condition</th>
                                        <th>Diagnosed</th>
                                        <th>Status</th>
                                        <th>Severity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($conditions as $condition)
                                        <tr>
                                            <td>{{ $condition->condition }}</td>
                                            <td>{{ $condition->diagnosis_date ? $condition->diagnosis_date->format('M d, Y') : '-' }}</td>
                                            <td><span class="pill {{ $pill($condition->status) }}">{{ $condition->status }}</span></td>
                                            <td><span class="pill {{ $pill($condition->severity) }}">{{ $condition->severity }}</span></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center">No chronic conditions recorded.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Allergies</h4>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-clean">
                                <thead>
                                    <tr>
                                        <th>Allergen</th>
                                        <th>Reaction</th>
                                        <th>Severity</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($allergies as $allergy)
                                        <tr>
                                            <td>{{ $allergy->allergen }}</td>
                                            <td>{{ $allergy->reaction }}</td>
                                            <td><span class="pill {{ $pill($allergy->severity) }}">{{ $allergy->severity }}</span></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" class="text-center">No known allergies.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>

            <div class="analytics-card mb-4">
                <div class="analytics-header">
                    <h4>Visit History</h4>
                </div>
                <ul class="recent-visits-list">
                    @forelse ($admissions as $admission)
                        <li>
                            <div class="rv-top">
                                <strong>{{ $admission->admission_date ? $admission->admission_date->format('M d, Y') : '-' }}@if($admission->discharge_date) &ndash; {{ $admission->discharge_date->format('M d, Y') }}@else &ndash; Present @endif</strong>
                                <span class="pill {{ $admission->status === 'Admitted' ? 'pill-green' : 'pill-blue' }}">{{ $admission->status }}</span>
                            </div>
                            <p>{{ $admission->diagnosis ?? ($admission->department ?? 'Admission ' . $admission->admission_no) }}@if($admission->attending_physician) &bull; {{ $admission->attending_physician }}@endif</p>
                        </li>
                    @empty
                        <li><p class="m-0">No admission history yet.</p></li>
                    @endforelse
                </ul>
            </div>

            <div class="analytics-card">
                <div class="analytics-header">
                    <h4>Family History</h4>
                </div>
                <div class="table-responsive">
                    <table class="table table-clean">
                        <thead>
                            <tr>
                                <th>Condition</th>
                                <th>Relation</th>
                                <th>Family Member</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($familyHistory as $family)
                                <tr>
                                    <td>{{ $family->condition }}</td>
                                    <td>{{ $family->relation }}</td>
                                    <td>{{ $family->family_member }}</td>
                                    <td>{{ $family->notes ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center">No family history recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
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
                    <div>
                        <p class="fact-label">Weight</p>
                        <p class="fact-value">—</p>
                    </div>
                    <div>
                        <p class="fact-label">Height</p>
                        <p class="fact-value">—</p>
                    </div>
                    <div>
                        <p class="fact-label">BMI</p>
                        <p class="fact-value">—</p>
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
                                <th>ICD-10 Code</th>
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
                                        <td>—</td>
                                        <td><span class="pill pill-blue">{{ $condition->status }}</span></td>
                                        <td>{{ $latestAdmission->attending_physician ?? '—' }}</td>
                                        <td>{{ $condition->diagnosis_date ? $condition->diagnosis_date->format('M d, Y') : '-' }}</td>
                                        <td><span class="pill {{ $pill($condition->status) }}">{{ $condition->status }}</span></td>
                                    </tr>
                                @endforeach
                            @elseif($latestAdmission && $latestAdmission->diagnosis)
                                <tr>
                                    <td>{{ $latestAdmission->diagnosis }}</td>
                                    <td>—</td>
                                    <td><span class="pill pill-blue">{{ $latestAdmission->admission_no }}</span></td>
                                    <td>{{ $latestAdmission->attending_physician ?? '—' }}</td>
                                    <td>{{ $latestAdmission->admission_date ? $latestAdmission->admission_date->format('M d, Y') : '-' }}</td>
                                    <td><span class="pill pill-green">{{ $latestAdmission->status }}</span></td>
                                </tr>
                            @else
                                <tr>
                                    <td colspan="6" class="text-center">No diagnosis recorded.</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="analytics-card">
                <div class="analytics-header">
                    <h4>Clinical Assessment</h4>
                </div>
                <div class="important-note-box">
                    @if($notes->isNotEmpty())
                        <p>{{ $notes->first()->note }}</p>
                        <p class="note-meta">{{ $notes->first()->authored_by ? $notes->first()->authored_by . ' &nbsp;&bull;&nbsp; ' : '' }}{{ $notes->first()->created_at ? $notes->first()->created_at->format('F d, Y, h:i A') : '' }}</p>
                    @elseif($latestAdmission && $latestAdmission->diagnosis)
                        <p>{{ $latestAdmission->diagnosis }}{{ $latestAdmission->department ? ' — ' . $latestAdmission->department : '' }}</p>
                        <p class="note-meta">{{ $latestAdmission->attending_physician ? $latestAdmission->attending_physician . ' &nbsp;&bull;&nbsp; ' : '' }}{{ $latestAdmission->admission_date ? $latestAdmission->admission_date->format('F d, Y') : '' }}</p>
                    @else
                        <p>No clinical assessment recorded yet.</p>
                    @endif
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
                                    <td>{{ $labRequest->request_no }}</td>
                                    <td>—</td>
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
                                    <td>{{ $medication->start_date ? $medication->start_date->format('M d, Y') : '-' }}</td>
                                    <td>{{ $medication->end_date ? $medication->end_date->format('M d, Y') : '&ndash;' }}</td>
                                    <td>{{ $medication->prescribed_by }}</td>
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
                                <th>Pharmacy</th>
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
                                    <td>—</td>
                                    <td><span class="pill {{ $pill($prescription->status) }}">{{ $prescription->status }}</span></td>
                                    <td><a href="{{ route('emr.prescriptions.show', $prescription) }}" class="card-link-more small-link">View</a></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center">No prescriptions recorded.</td>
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

                <div class="attachments-grid">

                    <div class="attachment-card">
                        <span class="attachment-icon pdf"><i class="fa-solid fa-file-pdf"></i> PDF</span>
                        <p class="attachment-name">Admission Form.pdf</p>
                        <p class="attachment-meta">July 10, 2026 &bull; 245 KB</p>
                    </div>

                    <div class="attachment-card">
                        <span class="attachment-icon pdf"><i class="fa-solid fa-file-pdf"></i> PDF</span>
                        <p class="attachment-name">Consent Form.pdf</p>
                        <p class="attachment-meta">July 10, 2026 &bull; 180 KB</p>
                    </div>

                    <div class="attachment-card">
                        <span class="attachment-icon jpg"><i class="fa-solid fa-file-image"></i> JPG</span>
                        <p class="attachment-name">Lab Request Slip.jpg</p>
                        <p class="attachment-meta">July 10, 2026 &bull; 135 KB</p>
                    </div>

                    <div class="attachment-card">
                        <span class="attachment-icon pdf"><i class="fa-solid fa-file-pdf"></i> PDF</span>
                        <p class="attachment-name">ECG Result.pdf</p>
                        <p class="attachment-meta">July 10, 2026 &bull; 210 KB</p>
                    </div>

                    <div class="attachment-upload">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <p>Upload Document</p>
                        <span>or drag and drop</span>
                    </div>

                </div>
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
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Note</button>
                    </div>
                </form>
            </div>
        </div>
    @endcanEdit
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/patient-records.js') }}"></script>
    <script>
        // Persist last viewed patient for seamless return via sidebar
        try { localStorage.setItem('emr_last_patient_id', '{{ $patient->id }}'); sessionStorage.setItem('emr_last_patient_id', '{{ $patient->id }}'); } catch(e){}
    </script>
@endpush