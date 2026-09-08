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
                        <p class="fact-value">Severe headache, dizziness and elevated blood pressure</p>
                    </div>
                    <div>
                        <p class="fact-label">Diagnosis</p>
                        <p class="fact-value">Hypertension, Type 2 Diabetes Mellitus</p>
                    </div>
                    <div>
                        <p class="fact-label">Status</p>
                        <span class="status {{ Str::lower($patient->status) }}">{{ $patient->status }}</span>
                    </div>
                    <div>
                        <p class="fact-label">Condition</p>
                        <span class="status stable">Stable</span>
                    </div>
                    <div>
                        <p class="fact-label">Discharge Plan</p>
                        <p class="fact-value">July 13, 2026 (Expected)</p>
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

                            <li>
                                <span class="timeline-icon blue"><i class="fa-regular fa-square-check"></i></span>
                                <div class="timeline-content">
                                    <h6>Admission</h6>
                                    <p class="timeline-datetime">July 10, 2026 &nbsp;09:30 AM</p>
                                    <p class="timeline-desc">Patient admitted to the hospital</p>
                                </div>
                                <span class="timeline-doctor">Dr. Maria Santos</span>
                            </li>

                            <li>
                                <span class="timeline-icon blue"><i class="fa-regular fa-clock"></i></span>
                                <div class="timeline-content">
                                    <h6>Initial Assessment</h6>
                                    <p class="timeline-datetime">July 10, 2026 &nbsp;10:15 AM</p>
                                    <p class="timeline-desc">Initial assessment and vital signs recorded</p>
                                </div>
                                <span class="timeline-doctor">Dr. Maria Santos</span>
                            </li>

                            <li>
                                <span class="timeline-icon blue"><i class="fa-solid fa-vial"></i></span>
                                <div class="timeline-content">
                                    <h6>Laboratory Tests</h6>
                                    <p class="timeline-datetime">July 10, 2026 &nbsp;11:00 AM</p>
                                    <p class="timeline-desc">Blood works and urine tests ordered</p>
                                </div>
                                <span class="timeline-doctor">Dr. Maria Santos</span>
                            </li>

                            <li>
                                <span class="timeline-icon orange"><i class="fa-solid fa-circle-check"></i></span>
                                <div class="timeline-content">
                                    <h6>Diagnostic Confirmed</h6>
                                    <p class="timeline-datetime">July 10, 2026 &nbsp;02:30 PM</p>
                                    <p class="timeline-desc">Hypertension, Type 2 Diabetes Mellitus</p>
                                </div>
                                <span class="timeline-doctor">Dr. Maria Santos</span>
                            </li>

                            <li class="last">
                                <span class="timeline-icon red"><i class="fa-solid fa-suitcase-medical"></i></span>
                                <div class="timeline-content">
                                    <h6>Treatment Started</h6>
                                    <p class="timeline-datetime">July 10, 2026 &nbsp;03:00 PM</p>
                                    <p class="timeline-desc">Medication and treatment plan initiated</p>
                                </div>
                                <span class="timeline-doctor">Dr. Maria Santos</span>
                            </li>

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
                                <li><span>Civil Status</span><strong>Married</strong></li>
                                <li><span>Occupation</span><strong>Office Worker</strong></li>
                                <li><span>Nationality</span><strong>Filipino</strong></li>
                                <li><span>Religion</span><strong>Catholic</strong></li>
                                <li><span>PhilHealth ID</span><strong>12-345678901-2</strong></li>
                                <li><span>Emergency Contact</span><strong>@canEdit('emr'){{ $patient->emergency_contact }}@else{{ \App\Services\PiiMasker::maskPhone($patient->emergency_contact) }}@endcanEdit</strong></li>
                            </ul>
                        </div>

                        <div class="analytics-card">
                            <div class="analytics-header">
                                <h4>Recent Visits</h4>
                                <a href="#" class="card-link-more small-link" data-goto-tab="medical-history">View All</a>
                            </div>
                            <ul class="recent-visits-list">
                                <li>
                                    <div class="rv-top">
                                        <strong>July 10, 2026 &ndash; Present</strong>
                                        <span class="pill pill-green">Inpatient</span>
                                    </div>
                                    <p>Hypertension, Type 2 Diabetes Mellitus</p>
                                </li>
                                <li>
                                    <div class="rv-top">
                                        <strong>May 15 &ndash; May 17, 2026</strong>
                                        <span class="pill pill-blue">Outpatient</span>
                                    </div>
                                    <p>Upper Respiratory Infection</p>
                                </li>
                                <li>
                                    <div class="rv-top">
                                        <strong>March 03, 2026</strong>
                                        <span class="pill pill-blue">Outpatient</span>
                                    </div>
                                    <p>Follow-up Checkup</p>
                                </li>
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
                    <li>
                        <div class="rv-top">
                            <strong>July 10, 2026 &ndash; Present</strong>
                            <span class="pill pill-green">Inpatient</span>
                        </div>
                        <p>Hypertension, Type 2 Diabetes Mellitus &bull; Dr. Maria Santos</p>
                    </li>
                    <li>
                        <div class="rv-top">
                            <strong>May 15 &ndash; May 17, 2026</strong>
                            <span class="pill pill-blue">Outpatient</span>
                        </div>
                        <p>Upper Respiratory Infection &bull; Dr. Maria Santos</p>
                    </li>
                    <li>
                        <div class="rv-top">
                            <strong>March 03, 2026</strong>
                            <span class="pill pill-blue">Outpatient</span>
                        </div>
                        <p>Follow-up Checkup &bull; Dr. Maria Santos</p>
                    </li>
                    <li>
                        <div class="rv-top">
                            <strong>September 18, 2025</strong>
                            <span class="pill pill-blue">Outpatient</span>
                        </div>
                        <p>Annual Physical Examination &bull; Dr. R. Gomez</p>
                    </li>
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
                            <tr>
                                <td>Hypertension</td>
                                <td>Father</td>
                                <td>Pedro Dela Cruz</td>
                                <td><span class="pill pill-blue">Deceased</span></td>
                            </tr>
                            <tr>
                                <td>Type 2 Diabetes</td>
                                <td>Mother</td>
                                <td>Anna Dela Cruz</td>
                                <td><span class="pill pill-green">Alive</span></td>
                            </tr>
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
                        <p class="fact-value">78 kg</p>
                    </div>
                    <div>
                        <p class="fact-label">Height</p>
                        <p class="fact-value">170 cm</p>
                    </div>
                    <div>
                        <p class="fact-label">BMI</p>
                        <p class="fact-value">27.0 (Overweight)</p>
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
                            <tr>
                                <td>Essential Hypertension</td>
                                <td>I10</td>
                                <td><span class="pill pill-blue">Primary</span></td>
                                <td>Dr. Maria Santos</td>
                                <td>Jul 10, 2026</td>
                                <td><span class="pill pill-green">Confirmed</span></td>
                            </tr>
                            <tr>
                                <td>Type 2 Diabetes Mellitus</td>
                                <td>E11.9</td>
                                <td><span class="pill pill-orange">Secondary</span></td>
                                <td>Dr. Maria Santos</td>
                                <td>Jul 10, 2026</td>
                                <td><span class="pill pill-green">Confirmed</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="analytics-card">
                <div class="analytics-header">
                    <h4>Clinical Assessment</h4>
                </div>
                <div class="important-note-box">
                    <p>Patient presented with severe headache, dizziness, and elevated blood pressure. Assessment confirms poorly controlled hypertension in the context of existing Type 2 Diabetes Mellitus. Treatment plan initiated with antihypertensive medication and blood glucose monitoring.</p>
                    <p class="note-meta">Dr. Maria Santos &nbsp;&bull;&nbsp; July 10, 2026, 02:30 PM</p>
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
                            <tr>
                                <td>Fasting Blood Sugar</td>
                                <td>142 mg/dL</td>
                                <td>70 &ndash; 100 mg/dL</td>
                                <td>Jul 10, 2026</td>
                                <td><span class="pill pill-orange">High</span></td>
                            </tr>
                            <tr>
                                <td>HbA1c</td>
                                <td>7.8%</td>
                                <td>&lt; 5.7%</td>
                                <td>Jul 10, 2026</td>
                                <td><span class="pill pill-red">High</span></td>
                            </tr>
                            <tr>
                                <td>Total Cholesterol</td>
                                <td>215 mg/dL</td>
                                <td>&lt; 200 mg/dL</td>
                                <td>Jul 10, 2026</td>
                                <td><span class="pill pill-orange">High</span></td>
                            </tr>
                            <tr>
                                <td>Creatinine</td>
                                <td>0.9 mg/dL</td>
                                <td>0.6 &ndash; 1.2 mg/dL</td>
                                <td>Jul 10, 2026</td>
                                <td><span class="pill pill-green">Normal</span></td>
                            </tr>
                            <tr>
                                <td>Complete Blood Count</td>
                                <td>Within normal limits</td>
                                <td>&mdash;</td>
                                <td>Jul 10, 2026</td>
                                <td><span class="pill pill-green">Normal</span></td>
                            </tr>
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
                            <tr>
                                <td>RX-2026-0071</td>
                                <td>Jul 11, 2026 09:15 AM</td>
                                <td>Dr. Maria Santos</td>
                                <td>Main Pharmacy</td>
                                <td><span class="pill pill-green">Dispensed</span></td>
                                <td><a href="{{ route('emr.prescriptions') }}" class="card-link-more small-link">View</a></td>
                            </tr>
                            <tr>
                                <td>RX-2026-0058</td>
                                <td>May 15, 2026 02:20 PM</td>
                                <td>Dr. Maria Santos</td>
                                <td>Main Pharmacy</td>
                                <td><span class="pill pill-green">Dispensed</span></td>
                                <td><a href="{{ route('emr.prescriptions') }}" class="card-link-more small-link">View</a></td>
                            </tr>
                            <tr>
                                <td>RX-2026-0033</td>
                                <td>Mar 03, 2026 10:05 AM</td>
                                <td>Dr. Maria Santos</td>
                                <td>Main Pharmacy</td>
                                <td><span class="pill pill-orange">Pending Review</span></td>
                                <td><a href="{{ route('emr.prescriptions') }}" class="card-link-more small-link">View</a></td>
                            </tr>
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