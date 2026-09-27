@extends('layouts.app')

@section('title', 'Patient Registry')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/patient-registry.css') }}">
@endpush

@section('content')

    @php
        $initialsName = static function ($name) {
            return collect(explode(' ', $name))->take(2)->map(fn ($word) => strtoupper(mb_substr($word, 0, 1)))->implode('');
        };

        $deltaLabel = static function ($value, $suffix) {
            if ($value == 0) {
                return ['class' => 'neutral', 'label' => '0% ' . $suffix];
            }
            return [
                'class' => $value > 0 ? 'up' : 'down',
                'label' => ($value > 0 ? '+' : '') . $value . '% ' . $suffix,
            ];
        };

        @endphp

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Patient Registry</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Patient Registry</span>
            </p>
        </div>

        <div class="page-header-actions">
            @canEdit('emr')
                <button class="btn-primary-pill" data-bs-toggle="modal" data-bs-target="#addPatientModal">
                    <i class="fa-solid fa-plus"></i>
                    Register New Patient
                </button>
                <button class="btn-outline-pill" data-bs-toggle="modal" data-bs-target="#importPatientsModal">
                    <i class="fa-solid fa-arrow-up-from-bracket"></i>
                    Import Patients
                </button>
            @endcanEdit
            <button class="btn-icon-square" data-no-global-action>
                <i class="fa-solid fa-sliders"></i>
            </button>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:16px 0;">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin:16px 0;">
            <ul style="margin:0;padding-left:18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4 mb-4">

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-user-plus"></i></div>
                <p class="stat-label">Total Patients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['total_patients']) }}</h2>
                <p class="stat-delta {{ $deltaLabel($stats['total_delta'], 'from last month')['class'] }}">{{ $deltaLabel($stats['total_delta'], 'from last month')['label'] }}</p>
                <div class="mini-sparkline"><canvas id="totalPatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-cart-shopping"></i></div>
                <p class="stat-label">New Patients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['new_patients']) }}</h2>
                <p class="stat-delta {{ $deltaLabel($stats['new_delta'], 'from yesterday')['class'] }}">{{ $deltaLabel($stats['new_delta'], 'from yesterday')['label'] }}</p>
                <div class="mini-sparkline"><canvas id="newPatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon purple"><i class="fa-solid fa-user-group"></i></div>
                <p class="stat-label">Active Patients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['active_patients']) }}</h2>
                <p class="stat-delta neutral">{{ $stats['active_pct'] }}% of total patients</p>
                <div class="mini-sparkline"><canvas id="activePatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-chart-line"></i></div>
                <p class="stat-label">Inpatients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['inpatients']) }}</h2>
                <p class="stat-delta neutral">{{ $stats['inpatients_pct'] }}% of total patients</p>
                <div class="mini-sparkline"><canvas id="inpatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon rose"><i class="fa-solid fa-heart-pulse"></i></div>
                <p class="stat-label">Outpatients</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['outpatients']) }}</h2>
                <p class="stat-delta neutral">{{ $stats['outpatients_pct'] }}% of total patients</p>
                <div class="mini-sparkline"><canvas id="outpatientsRegSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon teal"><i class="fa-solid fa-circle-plus"></i></div>
                <p class="stat-label">Discharged <span class="stat-label-sub">(This Month)</span></p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['discharged']) }}</h2>
                <p class="stat-delta {{ $deltaLabel($stats['discharged_delta'], 'from last month')['class'] }}">{{ $deltaLabel($stats['discharged_delta'], 'from last month')['label'] }}</p>
                <div class="mini-sparkline"><canvas id="dischargedRegSpark"></canvas></div>
            </div>
        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-9">
            <div class="analytics-card h-100">

                <div class="analytics-header">
                    <h4>Patient List</h4>
                </div>

                <form class="patient-list-filters" method="GET" action="{{ route('emr.patient-registry') }}" id="patientListFilters">
                    <div class="search-box table-search">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" name="search" placeholder="Search patient by name, ID, or contact..." value="{{ request('search') }}">
                    </div>

                    <select class="analytics-filter" name="status">
                        <option value="">All Status</option>
                        <option value="Inpatient" {{ request('status') === 'Inpatient' ? 'selected' : '' }}>Inpatient</option>
                        <option value="Outpatient" {{ request('status') === 'Outpatient' ? 'selected' : '' }}>Outpatient</option>
                        <option value="Discharged" {{ request('status') === 'Discharged' ? 'selected' : '' }}>Discharged</option>
                    </select>

                    <select class="analytics-filter" name="gender">
                        <option value="">All Gender</option>
                        <option value="Male" {{ request('gender') === 'Male' ? 'selected' : '' }}>Male</option>
                        <option value="Female" {{ request('gender') === 'Female' ? 'selected' : '' }}>Female</option>
                    </select>

                    <select class="analytics-filter" name="age">
                        <option value="">All Age Groups</option>
                        <option value="0-17" {{ request('age') === '0-17' ? 'selected' : '' }}>0&ndash;17</option>
                        <option value="18-40" {{ request('age') === '18-40' ? 'selected' : '' }}>18&ndash;40</option>
                        <option value="41-60" {{ request('age') === '41-60' ? 'selected' : '' }}>41&ndash;60</option>
                        <option value="60-plus" {{ request('age') === '60-plus' ? 'selected' : '' }}>60+</option>
                    </select>

                    <button class="btn-icon-square" type="submit" title="Apply filters" data-no-global-action>
                        <i class="fa-solid fa-sliders"></i>
                    </button>
                </form>

                <div id="patientTableWrap">
                    @include('pages.emr.partials.patient-table')
                </div>

            </div>
        </div>

        <div class="col-xl-3">
            <div class="analytics-card h-100 patient-summary-card" id="patientSummaryCard" data-summary-id="{{ $summaryPatient->id ?? '' }}">

                <div class="analytics-header">
                    <h4>Patient Summary</h4>
                </div>

                <div class="patient-summary-head">
                    <div class="patient-avatar" id="pr-summary-avatar">{{ $summaryPatient ? $initialsName($summaryPatient->full_name) : '--' }}</div>
                    <div>
                        <div class="patient-summary-name" id="pr-summary-name">
                            <span id="pr-summary-fullname">{{ $summaryPatient->full_name ?? 'No patient selected' }}</span>
                            @if ($summaryPatient)
                                <span class="status {{ Str::lower($summaryPatient->status) }}" id="pr-summary-status">{{ $summaryPatient->status }}</span>
                            @else
                                <span id="pr-summary-status" style="display:none;"></span>
                            @endif
                        </div>
                        <p class="patient-summary-sub" id="pr-summary-sub">@if ($summaryPatient) Age {{ $summaryPatient->age }} &bull; {{ $summaryPatient->gender }} @endif</p>
                    </div>
                </div>

                <ul class="patient-summary-list">
                    <li><div class="ps-label">Patient ID</div><div class="ps-value" id="pr-summary-patient-no">{{ $summaryPatient->patient_no ?? '-' }}</div></li>
                    <li><div class="ps-label">Contact Number</div><div class="ps-value" id="pr-summary-contact">@canEdit('emr'){{ $summaryPatient->contact_number ?? '-' }}@else{{ $summaryPatient ? \App\Services\PiiMasker::maskPhone($summaryPatient->contact_number) : '-' }}@endcanEdit</div></li>
                    <li><div class="ps-label">Email Address</div><div class="ps-value" id="pr-summary-email">@canEdit('emr'){{ $summaryPatient->email ?? '-' }}@else{{ $summaryPatient ? \App\Services\PiiMasker::maskEmail($summaryPatient->email) : '-' }}@endcanEdit</div></li>
                    <li><div class="ps-label">Address</div><div class="ps-value" id="pr-summary-address">@canEdit('emr'){{ $summaryPatient->address ?? '-' }}@else — @endcanEdit</div></li>
                    <li><div class="ps-label">Blood Type</div><div class="ps-value" id="pr-summary-blood">{{ $summaryPatient->blood_type ?? '-' }}</div></li>
                    <li><div class="ps-label">Emergency Contact</div><div class="ps-value" id="pr-summary-emergency">@canEdit('emr'){{ $summaryPatient->emergency_contact ?? '-' }}@else{{ $summaryPatient && $summaryPatient->emergency_contact ? \App\Services\PiiMasker::maskPhone($summaryPatient->emergency_contact) : '-' }}@endcanEdit</div></li>
                    <li><div class="ps-label">Last Visit</div><div class="ps-value" id="pr-summary-lastvisit">{{ $summaryPatient && $summaryPatient->last_visit_at ? $summaryPatient->last_visit_at->format('M d, Y') : '-' }}</div></li>
                </ul>

                <button class="btn-readmission-intel" id="pr-view-full-btn" data-no-global-action onclick="try{localStorage.setItem('emr_last_patient_id','{{ $summaryPatient->id ?? '' }}');sessionStorage.setItem('emr_last_patient_id','{{ $summaryPatient->id ?? '' }}');}catch(e){} if(this.dataset.patientId) window.location.href='{{ url('emr/patient-records') }}?patient=' + this.dataset.patientId;" data-patient-id="{{ $summaryPatient->id ?? '' }}" style="{{ $summaryPatient ? '' : 'display:none;' }}">
                    View Full Record
                    <i class="fa-solid fa-arrow-right"></i>
                </button>

            </div>
        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-6">
            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4>Quick Actions</h4>
                </div>

                <div class="quick-actions-grid quick-actions-grid-4">

                    @canEdit('emr')
                        <button class="quick-action-btn" data-bs-toggle="modal" data-bs-target="#addPatientModal">
                            <span class="quick-action-icon green-soft"><i class="fa-solid fa-user-plus"></i></span>
                            Register New Patient
                        </button>
                    @endcanEdit

                    <button class="quick-action-btn" data-quick-action="view-records">
                        <span class="quick-action-icon blue-soft"><i class="fa-regular fa-folder-open"></i></span>
                        View Patient Records
                    </button>

                    <button class="quick-action-btn" data-quick-action="print-id">
                        <span class="quick-action-icon purple-soft"><i class="fa-solid fa-id-card"></i></span>
                        Print Patient ID
                    </button>

                    @canEdit('emr')
                        <button class="quick-action-btn" data-bs-toggle="modal" data-bs-target="#importPatientsModal">
                            <span class="quick-action-icon teal-soft"><i class="fa-solid fa-arrow-up-from-bracket"></i></span>
                            Import Patient Data
                        </button>
                    @endcanEdit

                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4>Recent Registrations</h4>
                    <a href="{{ route('emr.patient-registry') }}" class="card-link-more small-link">View All</a>
                </div>

                <div class="recent-registrations-list">

                    @forelse ($recentPatients as $recent)
                        <div class="registration-item">
                            <span class="reg-dot"></span>
                            <span class="reg-name">{{ $recent->full_name }}</span>
                            <span class="reg-id">{{ $recent->patient_no }}</span>
                            <span class="reg-meta">{{ $recent->gender }}, {{ $recent->age }}</span>
                            <span class="reg-date">{{ $recent->created_at ? $recent->created_at->format('M d, Y') : '-' }}</span>
                        </div>
                    @empty
                        <div class="registration-item">
                            <span class="reg-dot"></span>
                            <span class="reg-name">No recent registrations</span>
                            <span class="reg-id">&ndash;</span>
                            <span class="reg-meta">&ndash;</span>
                            <span class="reg-date">&ndash;</span>
                        </div>
                    @endforelse

                </div>
            </div>
        </div>

    </div>

    <!-- Add Patient Modal -->
    @canEdit('emr')
        <div class="modal fade" id="addPatientModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('emr.patients.store') }}" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Register New Patient</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">First Name</label><input type="text" name="first_name" class="form-control" value="{{ old('first_name') }}" required></div>
                            <div class="col-md-6"><label class="form-label">Middle Name</label><input type="text" name="middle_name" class="form-control" value="{{ old('middle_name') }}"></div>
                            <div class="col-md-6"><label class="form-label">Last Name</label><input type="text" name="last_name" class="form-control" value="{{ old('last_name') }}" required></div>
                            <div class="col-md-6"><label class="form-label">Birth Date</label><input type="date" name="birth_date" class="form-control" value="{{ old('birth_date') }}" required></div>
                            <div class="col-md-6">
                                <label class="form-label">Gender</label>
                                <select name="gender" class="form-select" required>
                                    <option value="" disabled {{ old('gender') ? '' : 'selected' }}>Select gender</option>
                                    @foreach (['Male', 'Female', 'Other'] as $genderOption)
                                        <option value="{{ $genderOption }}" @selected(old('gender') === $genderOption)>{{ $genderOption }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6"><label class="form-label">Contact Number</label><input type="text" name="contact_number" class="form-control" value="{{ old('contact_number') }}"></div>
                            <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ old('email') }}"></div>
                            <div class="col-md-6"><label class="form-label">Address</label><input type="text" name="address" class="form-control" value="{{ old('address') }}"></div>
                            <div class="col-md-6">
                                <label class="form-label">Blood Type</label>
                                <select name="blood_type" class="form-select">
                                    <option value="">Not specified</option>
                                    @foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bloodOption)
                                        <option value="{{ $bloodOption }}" @selected(old('blood_type') === $bloodOption)>{{ $bloodOption }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6"><label class="form-label">Emergency Contact</label><input type="text" name="emergency_contact" class="form-control" value="{{ old('emergency_contact') }}"></div>
                            <div class="col-md-6">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select" required>
                                    @foreach (['Inpatient', 'Outpatient', 'Discharged'] as $statusOption)
                                        <option value="{{ $statusOption }}" @selected(old('status', 'Outpatient') === $statusOption)>{{ $statusOption }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <p style="font-size:12px;color:var(--text-secondary);margin:0;">A unique patient number (P-&hellip;) will be assigned automatically.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Register Patient</button>
                    </div>
                </form>
            </div>
        </div>
    @endcanEdit
    </div>

    @canEdit('emr')
        <!-- Admit Patient Modal (shared; populated from the row's Admit button) -->
        <div class="modal fade" id="admitPatientModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('emr.admissions.store') }}" method="POST" id="admitPatientForm">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Admit Patient — <span id="admitPatientName"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="patient_id" id="admitPatientId" value="{{ old('patient_id') }}">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Admission Date <span class="text-danger">*</span></label>
                                <input type="date" name="admission_date" class="form-control" value="{{ old('admission_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Admission Type <span class="text-danger">*</span></label>
                                <select name="admission_type" class="form-select" required>
                                    @foreach (['Emergency', 'Elective', 'Observation', 'Transfer'] as $typeOption)
                                        <option value="{{ $typeOption }}" @selected(old('admission_type') === $typeOption)>{{ $typeOption }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6"><label class="form-label">Department</label>
                                <select class="form-select" data-combo-select="admitDepartment" data-required="0">
                                    <option value="">Select department...</option>
                                    <option value="Internal Medicine">Internal Medicine</option>
                                    <option value="Pediatrics">Pediatrics</option>
                                    <option value="Surgery">Surgery</option>
                                    <option value="OB-Gyne">OB-Gyne</option>
                                    <option value="Cardiology">Cardiology</option>
                                    <option value="Orthopedics">Orthopedics</option>
                                    <option value="Neurology">Neurology</option>
                                    <option value="Emergency Medicine">Emergency Medicine</option>
                                    <option value="ICU / Critical Care">ICU / Critical Care</option>
                                    <option value="Laboratory">Laboratory</option>
                                    <option value="Radiology">Radiology</option>
                                    <option value="Outpatient (OPD)">Outpatient (OPD)</option>
                                    <option value="__other">Other (please specify)</option>
                                </select>
                                <input type="text" name="department" id="admitDepartment" class="form-control mt-2" value="{{ old('department') }}" placeholder="Specify department..." style="display:none;">
                            </div>
                            <div class="col-md-6"><label class="form-label">Diagnosis</label>
                                <select class="form-select" data-combo-select="admitDiagnosis" data-required="0">
                                    <option value="">Select diagnosis...</option>
                                    <option value="Hypertension">Hypertension</option>
                                    <option value="Type 2 Diabetes Mellitus">Type 2 Diabetes Mellitus</option>
                                    <option value="Community-Acquired Pneumonia">Community-Acquired Pneumonia</option>
                                    <option value="Acute Gastroenteritis">Acute Gastroenteritis</option>
                                    <option value="Dengue Fever">Dengue Fever</option>
                                    <option value="Asthma Exacerbation">Asthma Exacerbation</option>
                                    <option value="Urinary Tract Infection">Urinary Tract Infection</option>
                                    <option value="COPD Exacerbation">COPD Exacerbation</option>
                                    <option value="Acute Coronary Syndrome">Acute Coronary Syndrome</option>
                                    <option value="Stroke">Stroke</option>
                                    <option value="Chronic Kidney Disease">Chronic Kidney Disease</option>
                                    <option value="Pulmonary Tuberculosis">Pulmonary Tuberculosis</option>
                                    <option value="Typhoid Fever">Typhoid Fever</option>
                                    <option value="Cellulitis">Cellulitis</option>
                                    <option value="Gastritis">Gastritis</option>
                                    <option value="__other">Other (please specify)</option>
                                </select>
                                <input type="text" name="diagnosis" id="admitDiagnosis" class="form-control mt-2" value="{{ old('diagnosis') }}" placeholder="Specify diagnosis..." style="display:none;">
                            </div>
                            <div class="col-md-4"><label class="form-label">Room</label><input type="text" name="room" class="form-control" value="{{ old('room') }}"></div>
                            <div class="col-md-4"><label class="form-label">Bed</label><input type="text" name="bed" class="form-control" value="{{ old('bed') }}"></div>
                            <div class="col-md-4"><label class="form-label">Attending Physician</label><input type="text" name="attending_physician" class="form-control" value="{{ old('attending_physician') }}"></div>
                            <div class="col-12">
                                <p style="font-size:12px;color:var(--text-secondary);margin:0;">A unique admission number (ADM-&hellip;) will be assigned automatically. Patients with an open admission cannot be admitted again.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Admit Patient</button>
                    </div>
                </form>
            </div>
        </div>
        </div>
        <!-- Import Patients Modal -->
        <div class="modal fade" id="importPatientsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('emr.patients.import') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Import Patients</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">CSV File</label>
                            <input type="file" name="patients_csv" class="form-control" accept=".csv,.txt" required>
                        </div>
                        <p style="font-size:12px;color:var(--text-secondary);margin:0;">
                            Include a header row and columns are matched by name, in any order &mdash; extra columns are ignored.
                            Recognised columns: <code>patient_no</code> (optional; generated when blank),
                            <code>first_name</code>, <code>middle_name</code>, <code>last_name</code>,
                            <code>birth_date</code>, <code>gender</code>, <code>contact_number</code>, <code>email</code>,
                            <code>address</code>, <code>blood_type</code>, <code>emergency_contact</code>, <code>status</code>.
                            Without a header row, columns must follow that order.
                            Birth dates accept <code>Y-m-d</code>, <code>Y/m/d</code> and day-first
                            <code>d/m/Y</code> / <code>d-m-Y</code>; use <code>Y-m-d</code> to avoid ambiguous dates.
                            Rows missing a first name, last name or a valid birth date are skipped and reported.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action><i class="fa-solid fa-arrow-up-from-bracket"></i> Import</button>
                    </div>
                </form>
            </div>
        </div>
    @endcanEdit
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/patient-registry.js') }}"></script>
    <script>
        // Admit buttons live in the AJAX-reloaded table, so delegate from
        // the document and populate the shared admit modal per row.
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.admit-patient-btn');
            if (!btn) return;
            var idInput = document.getElementById('admitPatientId');
            var nameEl = document.getElementById('admitPatientName');
            if (idInput) idInput.value = btn.getAttribute('data-patient-id') || '';
            if (nameEl) {
                var name = btn.getAttribute('data-patient-name') || '';
                var no = btn.getAttribute('data-patient-no') || '';
                nameEl.textContent = no ? (name + ' (' + no + ')') : name;
            }
            var modalEl = document.getElementById('admitPatientModal');
            if (modalEl && window.bootstrap) {
                new bootstrap.Modal(modalEl).show();
            }
        });
    </script>
    @if ($errors->any())
    <script>
        // If Add/Import/Admit validation failed, the page reloaded with the
        // modal closed by default — reopen the relevant one so nothing is lost.
        document.addEventListener('DOMContentLoaded', function () {
            var modalEl = document.getElementById(
                @if ($errors->has('patients_csv')) 'importPatientsModal'
                @elseif ($errors->has('patient_id') || $errors->has('admission_date') || $errors->has('admission_type')) 'admitPatientModal'
                @else 'addPatientModal'
                @endif
            );
            if (modalEl && window.bootstrap) {
                new bootstrap.Modal(modalEl).show();
            }
        });
    </script>
    @endif
@endpush