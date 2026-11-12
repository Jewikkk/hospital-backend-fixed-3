@extends('layouts.app')

@section('title', 'Patient Summary')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/patient-summary.css') }}">
@endpush

@section('content')
    @php
        $initials = collect(explode(' ', $patient->full_name))->take(2)
            ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '--';
        $money = fn ($v) => 'PHP '.number_format((float) $v, 2);
        $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('M d, Y') : '-';
        $pill = function ($status) {
            $s = strtolower((string) $status);
            return match (true) {
                str_contains($s, 'active'), str_contains($s, 'normal'), str_contains($s, 'completed'),
                str_contains($s, 'paid'), str_contains($s, 'approved'), str_contains($s, 'released') => 'pill-green',
                str_contains($s, 'pending'), str_contains($s, 'partial'), str_contains($s, 'processing'),
                str_contains($s, 'moderate') => 'pill-orange',
                str_contains($s, 'critical'), str_contains($s, 'severe'), str_contains($s, 'rejected'),
                str_contains($s, 'overdue'), str_contains($s, 'cancelled') => 'pill-red',
                default => 'pill-blue',
            };
        };
    @endphp

    <div class="page-header-row no-print">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Patient Summary</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right"></i>
                <a href="{{ route('emr.patient-registry') }}">Patient List</a>
                <i class="fa-solid fa-chevron-right"></i>
                <span class="current">{{ $patient->full_name }}</span>
            </p>
        </div>
        <div class="page-header-actions">
            <button class="btn-outline-pill" data-no-global-action onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $patient->id]) }}'">
                <i class="fa-solid fa-arrow-left"></i> Patient Records
            </button>
            <button class="btn-outline-pill" data-print-target="#patient-summary-printable" data-print-title="CENTRALIZED PATIENT SUMMARY">
                <i class="fa-solid fa-print"></i> Print Summary
            </button>
        </div>
    </div>

    <div id="patient-summary-printable">
        <div class="analytics-card mb-4">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="patient-avatar">{{ $initials }}</div>
                <div class="flex-grow-1">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h3 class="mb-0 patient-name">{{ $patient->full_name }}</h3>
                        <span class="pill {{ $pill($patient->status) }}">{{ $patient->status }}</span>
                    </div>
                    <p class="mb-0 patient-banner-meta">
                        {{ $patient->patient_no }} &bull; {{ $patient->age }} yrs &bull; {{ $patient->gender }}
                        &bull; Blood type {{ $patient->blood_type ?: '-' }}
                    </p>
                    <p class="mb-0 patient-banner-meta small">
                        Insurance:
                        <strong>{{ $patient->insuranceProvider?->name ?? 'Self-pay / no provider' }}</strong>
                        @if ($patient->insurancePackage)
                            &bull; {{ $patient->insurancePackage->name }}
                        @endif
                        @if ($patient->primary_care_program)
                            &bull; Primary care: {{ $patient->primary_care_program }}
                        @endif
                    </p>
                </div>
                <div class="text-end">
                    <small class="latest-department-label">Latest department</small>
                    <strong class="latest-department-value">{{ $latest_admission->department ?? '-' }}</strong>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="analytics-card h-100">
                    <p class="summary-stat-label">Admissions</p>
                    <p class="summary-stat-value">{{ $admissions->count() }}</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="analytics-card h-100">
                    <p class="summary-stat-label">Active conditions</p>
                    <p class="summary-stat-value">{{ $conditions->where('status', '!=', 'Resolved')->count() }}</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="analytics-card h-100">
                    <p class="summary-stat-label">Allergies</p>
                    <p class="summary-stat-value">{{ $allergies->count() }}</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="analytics-card h-100">
                    <p class="summary-stat-label">Outstanding balance</p>
                    <p class="summary-stat-value">{{ $balance ? $money($balance['outstanding']) : 'Restricted' }}</p>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="analytics-card h-100">
                    <div class="analytics-header"><h4>Admission History</h4></div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Admission</th><th>Department</th><th>Diagnosis</th><th>Physician</th><th>Dates</th><th>Status</th></tr></thead>
                            <tbody>
                            @forelse ($admissions as $admission)
                                <tr>
                                    <td>{{ $admission->admission_no }}</td>
                                    <td>{{ $admission->department ?: '-' }}</td>
                                    <td>{{ $admission->diagnosis ?: '-' }}</td>
                                    <td>{{ $admission->attending_physician ?: '-' }}</td>
                                    <td>{{ $date($admission->admission_date) }}<br><small>{{ $date($admission->discharge_date) }}</small></td>
                                    <td><span class="pill {{ $pill($admission->status) }}">{{ $admission->status }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">No admissions recorded.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="analytics-card h-100">
                    <div class="analytics-header"><h4>Latest Vital Signs</h4></div>
                    @if ($latest_vitals)
                        <div class="fact-grid">
                            <div><p class="fact-label">Blood pressure</p><p class="fact-value">{{ $latest_vitals->blood_pressure ?: '-' }} mmHg</p></div>
                            <div><p class="fact-label">Heart rate</p><p class="fact-value">{{ $latest_vitals->heart_rate ?: '-' }} bpm</p></div>
                            <div><p class="fact-label">Temperature</p><p class="fact-value">{{ $latest_vitals->temperature ?: '-' }} &deg;C</p></div>
                            <div><p class="fact-label">Respiratory rate</p><p class="fact-value">{{ $latest_vitals->respiratory_rate ?: '-' }} breaths/min</p></div>
                            <div><p class="fact-label">O2 saturation</p><p class="fact-value">{{ $latest_vitals->o2_sat ?: '-' }}%</p></div>
                            <div><p class="fact-label">Recorded</p><p class="fact-value">{{ $date($latest_vitals->recorded_at) }}</p></div>
                        </div>
                    @else
                        <p class="text-muted mb-0">No vital signs recorded.</p>
                    @endif
                </div>
            </div>

            <div class="col-lg-6">
                <div class="analytics-card h-100">
                    <div class="analytics-header"><h4>Conditions &amp; Allergies</h4></div>
                    <h6 class="mt-2">Conditions</h6>
                    <ul class="list-unstyled mb-3">
                        @forelse ($conditions as $condition)
                            <li class="d-flex justify-content-between gap-2 border-bottom py-1">
                                <span>{{ $condition->condition }} <small class="text-muted">({{ $date($condition->diagnosis_date) }})</small></span>
                                <span class="pill {{ $pill($condition->status) }}">{{ $condition->status ?: 'Recorded' }}</span>
                            </li>
                        @empty
                            <li class="text-muted">None recorded.</li>
                        @endforelse
                    </ul>
                    <h6>Allergies</h6>
                    <ul class="list-unstyled mb-0">
                        @forelse ($allergies as $allergy)
                            <li class="d-flex justify-content-between gap-2 border-bottom py-1">
                                <span>{{ $allergy->allergen }} <small class="text-muted">({{ $allergy->reaction }})</small></span>
                                <span class="pill {{ $pill($allergy->severity) }}">{{ $allergy->severity ?: 'Recorded' }}</span>
                            </li>
                        @empty
                            <li class="text-muted">None recorded.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="analytics-card h-100">
                    <div class="analytics-header"><h4>Active Medications</h4></div>
                    <ul class="list-unstyled mb-0">
                        @forelse ($medications as $medication)
                            <li class="border-bottom py-2">
                                <strong>{{ $medication->medication }}</strong>
                                <span class="text-muted">{{ $medication->dosage }} &bull; {{ $medication->frequency }}</span>
                                <span class="pill {{ $pill($medication->status) }} float-end">{{ $medication->status ?: 'Recorded' }}</span>
                            </li>
                        @empty
                            <li class="text-muted">None recorded.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="analytics-card h-100">
                    <div class="analytics-header"><h4>Laboratory Requests</h4></div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Request</th><th>Test</th><th>Requesting physician</th><th>Status</th></tr></thead>
                            <tbody>
                            @forelse ($lab_requests as $lab)
                                <tr>
                                    <td>{{ $lab->request_no }}<br><small>{{ $date($lab->date_requested) }}</small></td>
                                    <td>{{ $lab->test_type }}</td>
                                    <td>{{ $lab->requested_by ?: '-' }}</td>
                                    <td><span class="pill {{ $pill($lab->status) }}">{{ $lab->status }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted">No laboratory requests.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="analytics-card h-100">
                    <div class="analytics-header"><h4>Prescriptions</h4></div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Rx</th><th>Prescribed by</th><th>Date</th><th>Status</th></tr></thead>
                            <tbody>
                            @forelse ($prescriptions as $prescription)
                                <tr>
                                    <td>{{ $prescription->rx_no }}</td>
                                    <td>{{ $prescription->prescribed_by ?: '-' }}</td>
                                    <td>{{ $date($prescription->date_prescribed) }}</td>
                                    <td><span class="pill {{ $pill($prescription->status) }}">{{ $prescription->status }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted">No prescriptions.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            @if ($modules['billing'])
                <div class="col-lg-6">
                    <div class="analytics-card h-100">
                        <div class="analytics-header"><h4>Billing &amp; Payments</h4></div>
                        @if ($balance)
                            <p class="mb-2">
                                <span class="text-muted">Billed</span> <strong>{{ $money($balance['billed']) }}</strong> &bull;
                                <span class="text-muted">Paid</span> <strong>{{ $money($balance['paid']) }}</strong> &bull;
                                <span class="text-muted">Insurance</span> <strong>{{ $money($balance['insurance_covered']) }}</strong>
                            </p>
                        @endif
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead><tr><th>Invoice</th><th>Date</th><th>Total</th><th>Paid</th><th>Status</th></tr></thead>
                                <tbody>
                                @forelse ($invoices as $invoice)
                                    <tr>
                                        <td>{{ $invoice->invoice_no }}</td>
                                        <td>{{ $date($invoice->invoice_date) }}</td>
                                        <td>{{ $money($invoice->total_amount) }}</td>
                                        <td>{{ $money($invoice->paid_amount) }}</td>
                                        <td><span class="pill {{ $pill($invoice->status) }}">{{ $invoice->status }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted">No invoices.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            @if ($modules['claims'])
                <div class="col-lg-6">
                    <div class="analytics-card h-100">
                        <div class="analytics-header"><h4>Insurance Claims</h4></div>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead><tr><th>Claim</th><th>Provider</th><th>Filed</th><th>Claimed</th><th>Status</th></tr></thead>
                                <tbody>
                                @forelse ($claims as $claim)
                                    <tr>
                                        <td>{{ $claim->claim_no }}</td>
                                        <td>{{ $claim->insurance_provider ?: '-' }}</td>
                                        <td>{{ $date($claim->date_filed) }}</td>
                                        <td>{{ $money($claim->amount_claimed) }}</td>
                                        <td><span class="pill {{ $pill($claim->status) }}">{{ $claim->status }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted">No claims.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            <div class="col-12">
                <div class="analytics-card">
                    <div class="analytics-header"><h4>Clinical Notes</h4></div>
                    @forelse ($notes as $note)
                        <div class="note-row">
                            <div class="d-flex justify-content-between">
                                <strong>{{ $note->authored_by ?: 'Care team' }}</strong>
                                <small class="text-muted">{{ $date($note->created_at) }}</small>
                            </div>
                            <p class="mb-0">{{ $note->note }}</p>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No clinical notes recorded.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
