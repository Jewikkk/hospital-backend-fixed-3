@extends('layouts.app')

@section('title', 'Medical History')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/medical-records.css') }}">
@endpush

@section('content')

    @php
        $initials = static function ($name) {
            return collect(explode(' ', $name))->take(2)->map(fn ($word) => strtoupper(mb_substr($word, 0, 1)))->implode('');
        };
        $mhPill = static function ($status) {
            return match ($status) {
                'Up to date' => 'uptodate',
                'Completed' => 'completed',
                'Ongoing' => 'ongoing',
                'Discontinued' => 'discontinued',
                default => Str::lower($status),
            };
        };
    @endphp

    <div class="mh-page-header no-print">

        <div>
            <h1 class="mh-title">
                Electronic Medical Records
                <span class="mh-title-sep">/</span>
                <span class="mh-title-sub">Medical History</span>
            </h1>

            <div class="mh-breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right"></i>
                <a href="{{ route('emr.patient-registry') }}">Electronic Medical Records</a>
                <i class="fa-solid fa-chevron-right"></i>
                <a href="{{ route('emr.medical-history', ['patient' => $patient->id]) }}">Medical History</a>
                <i class="fa-solid fa-chevron-right"></i>
                <span class="current">{{ $patient->full_name }}</span>
            </div>
        </div>

        <div class="mh-header-actions">

            <button class="btn-mh" data-no-global-action onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $patient->id]) }}'">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Patient Records
            </button>

            <button class="btn-mh" data-print-target="#mh-printable" data-print-title="MEDICAL HISTORY SUMMARY">
                <i class="fa-solid fa-print"></i>
                Print History
            </button>

            @canEdit('emr')
                <button class="btn-mh primary" data-bs-toggle="modal" data-bs-target="#addConditionModal">
                    <i class="fa-solid fa-plus"></i>
                    Add Medical History
                </button>
            @endcanEdit

        </div>

    </div>

    <div class="patient-banner">

        <div class="patient-banner-left">

            <div class="patient-avatar">{{ $initials($patient->full_name) }}</div>

            <div>

                <div class="patient-name-row">
                    <h3>{{ $patient->full_name }}</h3>
                    <span class="patient-status-badge {{ Str::lower($patient->status) }}">{{ $patient->status }}</span>
                </div>

                <div class="patient-meta-row">
                    <span>Patient ID: <strong>{{ $patient->patient_no }}</strong></span>
                    <span>Age: <strong>{{ $patient->age }}</strong></span>
                    <span>{{ $patient->gender }}</span>
                    <span>Blood Type: <strong>{{ $patient->blood_type ?? '--' }}</strong></span>
                </div>

                <div class="patient-contact-row">
                    <span><i class="fa-solid fa-phone"></i> @canEdit('emr'){{ $patient->contact_number }}@else{{ \App\Services\PiiMasker::maskPhone($patient->contact_number) }}@endcanEdit</span>
                    <span><i class="fa-regular fa-envelope"></i> @canEdit('emr'){{ $patient->email }}@else{{ \App\Services\PiiMasker::maskEmail($patient->email) }}@endcanEdit</span>
                    <span><i class="fa-solid fa-location-dot"></i> @canEdit('emr'){{ $patient->address }}@else — @endcanEdit</span>
                </div>

            </div>

        </div>

        <div class="patient-banner-right">

            <div class="patient-info-block">
                <p>Date of Birth</p>
                <h6>{{ $patient->birth_date ? $patient->birth_date->format('F d, Y') . ' (' . $patient->age . ')' : '--' }}</h6>
            </div>

            <div class="patient-info-block">
                <p>Attending Physician</p>
                <h6>{{ $latestAdmission->attending_physician ?? '—' }}</h6>
            </div>

            <div class="patient-info-block">
                <p>Last Admission</p>
                <h6>{{ $latestAdmission && $latestAdmission->admission_date ? $latestAdmission->admission_date->format('M d, Y') : '—' }}</h6>
            </div>

            <div class="patient-info-block">
                <p>Last Discharge</p>
                <h6>{{ $latestAdmission && $latestAdmission->discharge_date ? $latestAdmission->discharge_date->format('M d, Y') : ($latestAdmission ? 'Admitted' : '—') }}</h6>
            </div>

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

    <ul class="nav mh-tabs no-print" id="mhTabs" role="tablist">

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn active" data-bs-toggle="tab" data-bs-target="#tab-summary" type="button" role="tab">
                <i class="fa-solid fa-clipboard-list"></i> Summary
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-chronic" type="button" role="tab">
                <i class="fa-solid fa-heart-pulse"></i> Chronic Conditions
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-surgeries" type="button" role="tab">
                <i class="fa-solid fa-user-doctor"></i> Past Surgeries
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-allergies" type="button" role="tab">
                <i class="fa-solid fa-triangle-exclamation"></i> Allergies
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-medications" type="button" role="tab">
                <i class="fa-solid fa-pills"></i> Medications History
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-family" type="button" role="tab">
                <i class="fa-solid fa-people-roof"></i> Family History
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-immunization" type="button" role="tab">
                <i class="fa-solid fa-syringe"></i> Immunization
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-social" type="button" role="tab">
                <i class="fa-solid fa-house-medical"></i> Social History
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-lifestyle" type="button" role="tab">
                <i class="fa-solid fa-person-walking"></i> Lifestyle
            </button>
        </li>

        <li class="nav-item" role="presentation">
            <button class="mh-tab-btn" data-bs-toggle="tab" data-bs-target="#tab-notes" type="button" role="tab">
                <i class="fa-regular fa-note-sticky"></i> Notes
            </button>
        </li>

    </ul>

    <div class="tab-content printable" id="mh-printable">

        <div class="tab-pane fade show active" id="tab-summary" role="tabpanel">

            <h5 class="mb-3" style="font-weight:700;color:var(--text-dark);">Medical History Summary</h5>

            <div class="row g-4 mb-4">

                <div class="col-xl-4 col-lg-4 col-md-6">
                    <div class="mh-summary-tile">
                        <div class="mh-summary-icon teal"><i class="fa-solid fa-heart-pulse"></i></div>
                        <div>
                            <p class="mh-summary-label">Chronic Conditions</p>
                            <h3 class="mh-summary-value">{{ $conditions->count() }}</h3>
                        </div>
                        <a href="#" class="mh-summary-link" onclick="showTab('tab-chronic'); return false;">View Details</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6">
                    <div class="mh-summary-tile">
                        <div class="mh-summary-icon orange"><i class="fa-solid fa-user-doctor"></i></div>
                        <div>
                            <p class="mh-summary-label">Past Surgeries</p>
                            <h3 class="mh-summary-value">{{ $surgeries->count() }}</h3>
                        </div>
                        <a href="#" class="mh-summary-link" onclick="showTab('tab-surgeries'); return false;">View Details</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6">
                    <div class="mh-summary-tile">
                        <div class="mh-summary-icon purple"><i class="fa-solid fa-triangle-exclamation"></i></div>
                        <div>
                            <p class="mh-summary-label">Allergies</p>
                            <h3 class="mh-summary-value">{{ $allergies->count() }}</h3>
                        </div>
                        <a href="#" class="mh-summary-link" onclick="showTab('tab-allergies'); return false;">View Details</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6">
                    <div class="mh-summary-tile">
                        <div class="mh-summary-icon gold"><i class="fa-solid fa-pills"></i></div>
                        <div>
                            <p class="mh-summary-label">Current Medications</p>
                            <h3 class="mh-summary-value">{{ $medications->count() }}</h3>
                        </div>
                        <a href="#" class="mh-summary-link" onclick="showTab('tab-medications'); return false;">View Details</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6">
                    <div class="mh-summary-tile">
                        <div class="mh-summary-icon blue"><i class="fa-regular fa-calendar-check"></i></div>
                        <div>
                            <p class="mh-summary-label">Total Admissions</p>
                            <h3 class="mh-summary-value">{{ $patient->admissions()->count() }}</h3>
                        </div>
                        <a href="#" class="mh-summary-link" onclick="showTab('tab-admissions'); return false;">View Details</a>
                    </div>
                </div>

            </div>

            <div class="row g-4 mb-4 align-items-stretch">

                <div class="col-lg-8">
                    <div class="mh-panel h-100">
                        <div class="mh-panel-header">
                            <h5>Chronic Conditions</h5>
                            <a href="#" onclick="showTab('tab-chronic'); return false;">View All</a>
                        </div>

                        <div class="table-responsive">
                            <table class="mh-table">
                                <thead>
                                    <tr>
                                        <th>Condition</th>
                                        <th>Diagnosis Date</th>
                                        <th>Status</th>
                                        <th>Severity</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($conditions as $condition)
                                        <tr>
                                            <td>{{ $condition->condition }}</td>
                                            <td>{{ $condition->diagnosis_date ? $condition->diagnosis_date->format('M d, Y') : '-' }}</td>
                                            <td><span class="mh-pill {{ Str::lower($condition->status) }}">{{ $condition->status }}</span></td>
                                            <td><span class="mh-pill {{ Str::lower($condition->severity) }}">{{ $condition->severity }}</span></td>
                                            <td>{{ $condition->notes }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center">No chronic conditions recorded.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="mh-notes-card">
                        <div class="mh-notes-header">
                            <h5><i class="fa-regular fa-note-sticky"></i> Important Notes</h5>
                        </div>
                        <div class="mh-notes-body">
                            <p>Patient has a history of hypertension and diabetes. Monitor blood pressure and blood sugar levels regularly. Advise low-salt diet and regular exercise.</p>
                        </div>
                        <div class="mh-notes-footer">
                            <strong>Added by:</strong> Dr. Maria Santos<br>
                            <strong>Date:</strong> July 10, 2026 10:15 AM
                        </div>
                    </div>
                </div>

            </div>

            <div class="row g-4 mb-4 align-items-stretch">

                <div class="col-lg-6">
                    <div class="mh-panel h-100">
                        <div class="mh-panel-header">
                            <h5>Past Surgeries</h5>
                            <a href="#" onclick="showTab('tab-surgeries'); return false;">View All</a>
                        </div>

                        <div class="table-responsive">
                            <table class="mh-table">
                                <thead>
                                    <tr>
                                        <th>Surgery / Procedure</th>
                                        <th>Surgery Date</th>
                                        <th>Surgeon</th>
                                        <th>Facility</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($surgeries as $surgery)
                                        <tr>
                                            <td>{{ $surgery->procedure }}</td>
                                            <td>{{ $surgery->surgery_date ? $surgery->surgery_date->format('M d, Y') : '-' }}</td>
                                            <td>{{ $surgery->surgeon }}</td>
                                            <td>{{ $surgery->facility }}</td>
                                            <td>{{ $surgery->notes }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center">No past surgeries recorded.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="mh-panel h-100">
                        <div class="mh-panel-header">
                            <h5>Allergies</h5>
                            <a href="#" onclick="showTab('tab-allergies'); return false;">View All</a>
                        </div>

                        <div class="table-responsive">
                            <table class="mh-table">
                                <thead>
                                    <tr>
                                        <th>Allergen</th>
                                        <th>Reaction</th>
                                        <th>Severity</th>
                                        <th>Date Identified</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($allergies as $allergy)
                                        <tr>
                                            <td>{{ $allergy->allergen }}</td>
                                            <td>{{ $allergy->reaction }}</td>
                                            <td><span class="mh-pill {{ Str::lower($allergy->severity) }}">{{ $allergy->severity }}</span></td>
                                            <td>{{ $allergy->date_identified ? $allergy->date_identified->format('M d, Y') : '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center">No known allergies.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>

            <div class="row g-4 mb-4 align-items-stretch">

                <div class="col-lg-6">
                    <div class="mh-panel h-100">
                        <div class="mh-panel-header">
                            <h5>Family History</h5>
                            <a href="#" onclick="showTab('tab-family'); return false;">View All</a>
                        </div>

                        <div class="table-responsive">
                            <table class="mh-table">
                                <thead>
                                    <tr>
                                        <th>Condition</th>
                                        <th>Relation</th>
                                        <th>Family Member</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($familyHistory as $family)
                                        <tr>
                                            <td>{{ $family->condition }}</td>
                                            <td>{{ $family->relation }}</td>
                                            <td>{{ $family->family_member }}</td>
                                            <td><span class="mh-pill {{ Str::lower($family->notes) }}">{{ $family->notes }}</span></td>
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

                <div class="col-lg-6">
                    <div class="mh-panel h-100">
                        <div class="mh-panel-header">
                            <h5>Immunization History</h5>
                            <a href="#" onclick="showTab('tab-immunization'); return false;">View All</a>
                        </div>

                        <div class="table-responsive">
                            <table class="mh-table">
                                <thead>
                                    <tr>
                                        <th>Vaccine</th>
                                        <th>Date Administered</th>
                                        <th>Next Due</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($immunizations as $immunization)
                                        <tr>
                                            <td>{{ $immunization->vaccine }}</td>
                                            <td>{{ $immunization->date_administered ? $immunization->date_administered->format('M d, Y') : '-' }}</td>
                                            <td>{{ $immunization->next_due ? $immunization->next_due->format('M d, Y') : '-' }}</td>
                                            <td><span class="mh-pill {{ $mhPill($immunization->status) }}">{{ $immunization->status }}</span></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center">No immunizations recorded.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>

            <div class="row g-4 mb-4">

                <div class="col-12">
                    <div class="mh-panel">
                        <div class="mh-panel-header">
                            <h5>Medications History</h5>
                            <a href="#" onclick="showTab('tab-medications'); return false;">View All</a>
                        </div>

                        <div class="table-responsive">
                            <table class="mh-table">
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
                                            <td>{{ $medication->end_date ? $medication->end_date->format('M d, Y') : '-' }}</td>
                                            <td>{{ $medication->prescribed_by }}</td>
                                            <td><span class="mh-pill {{ Str::lower($medication->status) }}">{{ $medication->status }}</span></td>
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

            </div>

        </div>

        <div class="tab-pane fade" id="tab-chronic" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Chronic Conditions</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#addConditionModal"><i class="fa-solid fa-plus"></i> Add Condition</button>@endcanEdit
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
                        <thead>
                            <tr>
                                <th>Condition</th>
                                <th>Diagnosis Date</th>
                                <th>Status</th>
                                <th>Severity</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($conditions as $condition)
                                <tr>
                                    <td>{{ $condition->condition }}</td>
                                    <td>{{ $condition->diagnosis_date ? $condition->diagnosis_date->format('M d, Y') : '-' }}</td>
                                    <td><span class="mh-pill {{ Str::lower($condition->status) }}">{{ $condition->status }}</span></td>
                                    <td><span class="mh-pill {{ Str::lower($condition->severity) }}">{{ $condition->severity }}</span></td>
                                    <td>{{ $condition->notes }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center">No chronic conditions recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-surgeries" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Past Surgeries</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#addSurgeryModal"><i class="fa-solid fa-plus"></i> Add Surgery</button>@endcanEdit
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
                        <thead>
                            <tr>
                                <th>Surgery / Procedure</th>
                                <th>Surgery Date</th>
                                <th>Surgeon</th>
                                <th>Facility</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($surgeries as $surgery)
                                <tr>
                                    <td>{{ $surgery->procedure }}</td>
                                    <td>{{ $surgery->surgery_date ? $surgery->surgery_date->format('M d, Y') : '-' }}</td>
                                    <td>{{ $surgery->surgeon }}</td>
                                    <td>{{ $surgery->facility }}</td>
                                    <td>{{ $surgery->notes }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center">No past surgeries recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-allergies" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Allergies</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#addAllergyModal"><i class="fa-solid fa-plus"></i> Add Allergy</button>@endcanEdit
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
                        <thead>
                            <tr>
                                <th>Allergen</th>
                                <th>Reaction</th>
                                <th>Severity</th>
                                <th>Date Identified</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($allergies as $allergy)
                                <tr>
                                    <td>{{ $allergy->allergen }}</td>
                                    <td>{{ $allergy->reaction }}</td>
                                    <td><span class="mh-pill {{ Str::lower($allergy->severity) }}">{{ $allergy->severity }}</span></td>
                                    <td>{{ $allergy->date_identified ? $allergy->date_identified->format('M d, Y') : '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center">No known allergies.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-medications" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Medications History</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#addMedicationModal"><i class="fa-solid fa-plus"></i> Add Medication</button>@endcanEdit
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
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
                                    <td>{{ $medication->end_date ? $medication->end_date->format('M d, Y') : '-' }}</td>
                                    <td>{{ $medication->prescribed_by }}</td>
                                    <td><span class="mh-pill {{ Str::lower($medication->status) }}">{{ $medication->status }}</span></td>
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

        <div class="tab-pane fade" id="tab-family" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Family History</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#addFamilyHistoryModal"><i class="fa-solid fa-plus"></i> Add Record</button>@endcanEdit
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
                        <thead>
                            <tr>
                                <th>Condition</th>
                                <th>Relation</th>
                                <th>Family Member</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($familyHistory as $family)
                                <tr>
                                    <td>{{ $family->condition }}</td>
                                    <td>{{ $family->relation }}</td>
                                    <td>{{ $family->family_member }}</td>
                                    <td><span class="mh-pill {{ Str::lower($family->notes) }}">{{ $family->notes }}</span></td>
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

        <div class="tab-pane fade" id="tab-immunization" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Immunization History</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#addImmunizationModal"><i class="fa-solid fa-plus"></i> Add Immunization</button>@endcanEdit
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
                        <thead>
                            <tr>
                                <th>Vaccine</th>
                                <th>Date Administered</th>
                                <th>Next Due</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($immunizations as $immunization)
                                <tr>
                                    <td>{{ $immunization->vaccine }}</td>
                                    <td>{{ $immunization->date_administered ? $immunization->date_administered->format('M d, Y') : '-' }}</td>
                                    <td>{{ $immunization->next_due ? $immunization->next_due->format('M d, Y') : '-' }}</td>
                                    <td><span class="mh-pill {{ $mhPill($immunization->status) }}">{{ $immunization->status }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center">No immunizations recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-social" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Social History</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#editSocialHistoryModal"><i class="fa-solid fa-pen"></i> {{ $socialHistory ? 'Edit' : 'Add' }} Social History</button>@endcanEdit
                </div>
                @if(session('success'))
                    <div class="alert alert-success m-3" style="margin:12px;">{{ session('success') }}</div>
                @endif
                <div class="table-responsive">
                    <table class="mh-table">
                        <tbody>
                            <tr>
                                <td style="width:220px;color:var(--text-light);">Marital Status</td>
                                <td>{{ $socialHistory->marital_status ?? '—' }}</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Occupation</td>
                                <td>{{ $socialHistory->occupation ?? '—' }}</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Living Situation</td>
                                <td>{{ $socialHistory->living_situation ?? '—' }}</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Education</td>
                                <td>{{ $socialHistory->education ?? '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                @if(!$socialHistory)
                    <p style="padding:12px;color:var(--text-light);font-size:13px;">No social history recorded yet. Click “Add Social History” to create one.</p>
                @endif
            </div>
        </div>

        <div class="tab-pane fade" id="tab-lifestyle" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Lifestyle</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#editLifestyleModal"><i class="fa-solid fa-pen"></i> {{ $lifestyle ? 'Edit' : 'Add' }} Lifestyle</button>@endcanEdit
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
                        <tbody>
                            <tr>
                                <td style="width:220px;color:var(--text-light);">Smoking Status</td>
                                <td>
                                    @if($lifestyle && $lifestyle->smoking_status)
                                        <span class="mh-pill {{ Str::lower(str_replace(' ', '-', $lifestyle->smoking_status)) }}">{{ $lifestyle->smoking_status }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Alcohol Use</td>
                                <td>{{ $lifestyle->alcohol_use ?? '—' }}</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Exercise</td>
                                <td>{{ $lifestyle->exercise ?? '—' }}</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Diet</td>
                                <td>{{ $lifestyle->diet ?? '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                @if(!$lifestyle)
                    <p style="padding:12px;color:var(--text-light);font-size:13px;">No lifestyle data yet. Click “Add Lifestyle” to create one.</p>
                @endif
            </div>
        </div>

        <div class="tab-pane fade" id="tab-notes" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5><i class="fa-regular fa-note-sticky"></i> Clinical Notes</h5>
                    @canEdit('emr')<button class="btn-mh primary" style="padding:8px 16px;font-size:13px;" data-bs-toggle="modal" data-bs-target="#addMedicalHistoryNoteModal"><i class="fa-solid fa-plus"></i> Add Note</button>@endcanEdit
                </div>
                @forelse($notes as $note)
                    <div class="mh-notes-card" style="width:100%;margin-bottom:12px;">
                        <div class="mh-notes-body">
                            <p>{{ $note->note }}</p>
                        </div>
                        <div class="mh-notes-footer" style="padding:10px 16px;">
                            <strong>Added by:</strong> {{ $note->authored_by ?? 'Unknown' }}&nbsp;&nbsp;|&nbsp;&nbsp;<strong>Date:</strong> {{ $note->created_at ? $note->created_at->format('M d, Y h:i A') : '-' }}
                        </div>
                    </div>
                @empty
                    <p style="padding:16px;color:var(--text-light);">No clinical notes yet. Click “Add Note” to create one.</p>
                @endforelse
            </div>
        </div>

    </div>

    @canEdit('emr')
        <div class="modal fade" id="addConditionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.conditions.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Add Chronic Condition</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label">Condition Name <span class="text-danger">*</span></label>
                                <input type="text" name="condition" class="form-control" placeholder="e.g. Hypertension" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Diagnosis Date</label>
                                <input type="date" name="diagnosis_date" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="Active">Active</option>
                                    <option value="Resolved">Resolved</option>
                                    <option value="Chronic">Chronic</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Severity</label>
                                <select name="severity" class="form-select">
                                    <option value="Mild">Mild</option>
                                    <option value="Moderate" selected>Moderate</option>
                                    <option value="Severe">Severe</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="3" placeholder="Additional details..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save Condition</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addSurgeryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.surgeries.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Add Past Surgery</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label">Surgery / Procedure <span class="text-danger">*</span></label>
                                <input type="text" name="procedure" class="form-control" placeholder="e.g. Appendectomy" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Surgery Date <span class="text-danger">*</span></label>
                                <input type="date" name="surgery_date" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Surgeon <span class="text-danger">*</span></label>
                                <input type="text" name="surgeon" class="form-control" placeholder="e.g. Dr. Santos" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Facility</label>
                                <input type="text" name="facility" class="form-control" placeholder="e.g. St. Luke's Medical Center">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="3" placeholder="Additional details..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save Surgery</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addAllergyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.allergies.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Add Allergy</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Allergen <span class="text-danger">*</span></label>
                                <input type="text" name="allergen" class="form-control" placeholder="e.g. Penicillin" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Reaction <span class="text-danger">*</span></label>
                                <input type="text" name="reaction" class="form-control" placeholder="e.g. Skin rash, anaphylaxis" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Severity</label>
                                <select name="severity" class="form-select">
                                    <option value="Mild">Mild</option>
                                    <option value="Moderate">Moderate</option>
                                    <option value="Severe">Severe</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Date Identified</label>
                                <input type="date" name="date_identified" class="form-control">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save Allergy</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addMedicationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.medications.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Add Medication</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Medication <span class="text-danger">*</span></label>
                                <input type="text" name="medication" class="form-control" placeholder="e.g. Metformin" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Dosage <span class="text-danger">*</span></label>
                                <input type="text" name="dosage" class="form-control" placeholder="e.g. 500mg" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Frequency <span class="text-danger">*</span></label>
                                <input type="text" name="frequency" class="form-control" placeholder="e.g. Twice daily" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Start Date <span class="text-danger">*</span></label>
                                <input type="date" name="start_date" class="form-control" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">End Date</label>
                                <input type="date" name="end_date" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Prescribed By</label>
                                <input type="text" name="prescribed_by" class="form-control" placeholder="e.g. Dr. Reyes">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="Active">Active</option>
                                    <option value="Completed">Completed</option>
                                    <option value="Discontinued">Discontinued</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save Medication</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addFamilyHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.family-history.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Add Family History</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Condition <span class="text-danger">*</span></label>
                                <input type="text" name="condition" class="form-control" placeholder="e.g. Diabetes" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Family Member <span class="text-danger">*</span></label>
                                <input type="text" name="family_member" class="form-control" placeholder="e.g. Father" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Relation <span class="text-danger">*</span></label>
                                <input type="text" name="relation" class="form-control" placeholder="e.g. Paternal" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="3" placeholder="Additional details..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addImmunizationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.immunizations.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Add Immunization</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Vaccine <span class="text-danger">*</span></label>
                                <input type="text" name="vaccine" class="form-control" placeholder="e.g. COVID-19 Vaccine" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="Completed">Completed</option>
                                    <option value="Up to date">Up to date</option>
                                    <option value="Ongoing">Ongoing</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Date Administered <span class="text-danger">*</span></label>
                                <input type="date" name="date_administered" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Next Due</label>
                                <input type="date" name="next_due" class="form-control">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save Immunization</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Social History Modal -->
    <div class="modal fade" id="editSocialHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.social-history.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">{{ $socialHistory ? 'Edit' : 'Add' }} Social History</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Marital Status</label>
                                <select name="marital_status" class="form-select">
                                    <option value="">Select...</option>
                                    @foreach(['Single','Married','Divorced','Widowed','Separated'] as $opt)
                                        <option value="{{ $opt }}" @selected(old('marital_status', $socialHistory->marital_status ?? '') === $opt)>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Occupation</label>
                                <input type="text" name="occupation" class="form-control" placeholder="e.g. Office Employee" value="{{ old('occupation', $socialHistory->occupation ?? '') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Living Situation</label>
                                <input type="text" name="living_situation" class="form-control" placeholder="e.g. Lives with spouse and 2 children" value="{{ old('living_situation', $socialHistory->living_situation ?? '') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Education</label>
                                <input type="text" name="education" class="form-control" placeholder="e.g. College Graduate" value="{{ old('education', $socialHistory->education ?? '') }}">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Lifestyle Modal -->
    <div class="modal fade" id="editLifestyleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.lifestyle.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">{{ $lifestyle ? 'Edit' : 'Add' }} Lifestyle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Smoking Status</label>
                                <input type="text" name="smoking_status" class="form-control" placeholder="e.g. Former Smoker (Quit 2015)" value="{{ old('smoking_status', $lifestyle->smoking_status ?? '') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Alcohol Use</label>
                                <input type="text" name="alcohol_use" class="form-control" placeholder="e.g. Occasional, social drinking" value="{{ old('alcohol_use', $lifestyle->alcohol_use ?? '') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Exercise</label>
                                <input type="text" name="exercise" class="form-control" placeholder="e.g. 3x per week, brisk walking" value="{{ old('exercise', $lifestyle->exercise ?? '') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Diet</label>
                                <input type="text" name="diet" class="form-control" placeholder="e.g. Low-salt, low-sugar diabetic diet" value="{{ old('diet', $lifestyle->diet ?? '') }}">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Medical History Note Modal -->
    <div class="modal fade" id="addMedicalHistoryNoteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.medical-history.notes.store') }}" method="POST">
                    @csrf
                    <input type="hidden" name="patient_id" value="{{ $patient->id }}">
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">Add Clinical Note</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Note <span class="text-danger">*</span></label>
                            <textarea name="note" class="form-control" rows="5" placeholder="Enter clinical note..." required>{{ old('note') }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Authored By</label>
                            <input type="text" name="authored_by" class="form-control" placeholder="e.g. Dr. Maria Santos" value="{{ old('authored_by') }}">
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-mh primary">Save Note</button>
                    </div>
                </form>
            </div>
        </div>
    @endcanEdit
    </div>

@endsection

@push('scripts')
    <script>
        function showTab(tabId) {
            const trigger = document.querySelector(`[data-bs-target="#${tabId}"]`);
            if (trigger) {
                const tab = new bootstrap.Tab(trigger);
                tab.show();
                window.scrollTo({ top: 0, behavior: "smooth" });
            }
        }
        // Persist last viewed patient for seamless return via sidebar
        try { localStorage.setItem('emr_last_patient_id', '{{ $patient->id }}'); sessionStorage.setItem('emr_last_patient_id', '{{ $patient->id }}'); } catch(e){}
    </script>
@endpush