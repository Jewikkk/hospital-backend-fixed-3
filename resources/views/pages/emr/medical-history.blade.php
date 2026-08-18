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

    <div class="mh-page-header">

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

            <button class="btn-mh" onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $patient->id]) }}'">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Patient Records
            </button>

            <button class="btn-mh" onclick="window.print()">
                <i class="fa-solid fa-print"></i>
                Print History
            </button>

            <button class="btn-mh primary" data-bs-toggle="modal" data-bs-target="#addMedicalHistoryModal">
                <i class="fa-solid fa-plus"></i>
                Add Medical History
            </button>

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
                    <span><i class="fa-solid fa-phone"></i> {{ $patient->contact_number }}</span>
                    <span><i class="fa-regular fa-envelope"></i> {{ $patient->email }}</span>
                    <span><i class="fa-solid fa-location-dot"></i> {{ $patient->address }}</span>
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
                <h6>Dr. Maria Santos</h6>
            </div>

            <div class="patient-info-block">
                <p>Last Admission</p>
                <h6>July 10, 2026</h6>
            </div>

            <div class="patient-info-block">
                <p>Last Discharge</p>
                <h6>July 13, 2026</h6>
            </div>

        </div>

    </div>

    <ul class="nav mh-tabs" id="mhTabs" role="tablist">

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

    <div class="tab-content">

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
                        <a href="#" class="mh-summary-link">View Details</a>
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
                            <button><i class="fa-solid fa-ellipsis"></i></button>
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
                    <button class="btn-mh primary" style="padding:8px 16px;font-size:13px;"><i class="fa-solid fa-plus"></i> Add Condition</button>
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
                    <button class="btn-mh primary" style="padding:8px 16px;font-size:13px;"><i class="fa-solid fa-plus"></i> Add Surgery</button>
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
                    <button class="btn-mh primary" style="padding:8px 16px;font-size:13px;"><i class="fa-solid fa-plus"></i> Add Allergy</button>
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
                    <button class="btn-mh primary" style="padding:8px 16px;font-size:13px;"><i class="fa-solid fa-plus"></i> Add Medication</button>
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
                    <button class="btn-mh primary" style="padding:8px 16px;font-size:13px;"><i class="fa-solid fa-plus"></i> Add Record</button>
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
                    <button class="btn-mh primary" style="padding:8px 16px;font-size:13px;"><i class="fa-solid fa-plus"></i> Add Immunization</button>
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
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
                        <tbody>
                            <tr>
                                <td style="width:220px;color:var(--text-light);">Marital Status</td>
                                <td>Married</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Occupation</td>
                                <td>Office Employee</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Living Situation</td>
                                <td>Lives with spouse and 2 children</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Education</td>
                                <td>College Graduate</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-lifestyle" role="tabpanel">
            <div class="mh-panel">
                <div class="mh-panel-header">
                    <h5>Lifestyle</h5>
                </div>
                <div class="table-responsive">
                    <table class="mh-table">
                        <tbody>
                            <tr>
                                <td style="width:220px;color:var(--text-light);">Smoking Status</td>
                                <td><span class="mh-pill resolved">Former Smoker (Quit 2015)</span></td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Alcohol Use</td>
                                <td>Occasional, social drinking</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Exercise</td>
                                <td>3x per week, brisk walking</td>
                            </tr>
                            <tr>
                                <td style="color:var(--text-light);">Diet</td>
                                <td>Low-salt, low-sugar diabetic diet</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-notes" role="tabpanel">
            <div class="mh-notes-card" style="width:100%;">
                <div class="mh-notes-header">
                    <h5><i class="fa-regular fa-note-sticky"></i> Clinical Notes</h5>
                    <button class="btn-mh primary" style="padding:8px 16px;font-size:13px;"><i class="fa-solid fa-plus"></i> Add Note</button>
                </div>
                <div class="mh-notes-body">
                    <p>Patient has a history of hypertension and diabetes. Monitor blood pressure and blood sugar levels regularly. Advise low-salt diet and regular exercise.</p>
                </div>
                <div class="mh-notes-footer">
                    <strong>Added by:</strong> Dr. Maria Santos&nbsp;&nbsp;|&nbsp;&nbsp;<strong>Date:</strong> July 10, 2026 10:15 AM
                </div>
            </div>
        </div>

    </div>

    <div class="modal fade" id="addMedicalHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                    <h5 class="modal-title" style="font-weight:700;">Add Medical History Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Record Type</label>
                        <select class="form-select">
                            <option>Chronic Condition</option>
                            <option>Past Surgery</option>
                            <option>Allergy</option>
                            <option>Medication</option>
                            <option>Family History</option>
                            <option>Immunization</option>
                            <option>Clinical Note</option>
                        </select>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Title / Condition Name</label>
                            <input type="text" class="form-control" placeholder="e.g. Hypertension">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Date</label>
                            <input type="date" class="form-control">
                        </div>
                    </div>
                    <div class="mb-3 mt-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" rows="3" placeholder="Additional details..."></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                    <button type="button" class="btn-mh" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn-mh primary">Save Record</button>
                </div>
            </div>
        </div>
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
    </script>
@endpush