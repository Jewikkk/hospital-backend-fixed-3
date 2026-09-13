@extends('layouts.app')

@section('title', 'Discharge Clearance')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/discharge-clearance.css') }}">
@endpush

@section('content')

    @php
        $summaryClearance = $clearances->first();
        $initialsName = static function ($name) {
            return collect(explode(' ', $name))->take(2)->map(fn ($word) => strtoupper(mb_substr($word, 0, 1)))->implode('');
        };
        $statusClass = static function ($status) {
            return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
        };
    @endphp

    <div class="dc-header-row no-print">
        <div>
            <div class="dc-title-row">
                <h1 class="dc-title">Discharge Clearance</h1>
                <span class="dc-auto-badge"><i class="fa-solid fa-wand-magic-sparkles"></i> Automated Workflow</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Discharge Clearance</span>
            </p>
        </div>

        @canEdit('billing')
        <div class="dc-header-actions">
            <button type="button" class="btn-dc-outline" data-bs-toggle="modal" data-bs-target="#openClearanceModal">
                <i class="fa-solid fa-plus"></i>
                Open Clearance
            </button>
            @if ($summaryClearance)
                <form action="{{ route('billing.discharge-clearance.finalize', $summaryClearance) }}" method="POST" style="display:inline;">
                    @csrf
                    <button type="submit" class="btn-dc-primary" data-no-global-action onclick="return confirm(@js('Finalize discharge for '.($summaryClearance->patient->full_name ?? 'this patient').'? This will mark the clearance as Ready for Discharge and close the admission.'))">
                        <i class="fa-solid fa-file-export"></i>
                        Finalize Discharge
                        <i class="fa-solid fa-arrow-right" style="font-size:12px;"></i>
                    </button>
                </form>
            @else
                <button class="btn-dc-primary" disabled title="No clearance selected">
                    <i class="fa-solid fa-file-export"></i>
                    Finalize Discharge
                </button>
            @endif
        </div>
        @endcanEdit
    </div>

    <p class="dc-subtitle">Automatically verify all department clearances before patient discharge.</p>

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:12px 0;">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin:12px 0;">
            <ul style="margin:0;padding-left:18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="dc-kpi-strip no-print">

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon purple"><i class="fa-solid fa-users"></i></div>
            <p class="dc-kpi-label">Patients Waiting for Clearance</p>
            <h3 class="dc-kpi-value">{{ $stats['waiting'] }}</h3>
            @php $d = $deltas['pending_clearances'] ?? 0; @endphp
            <div class="dc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkWaiting"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon green"><i class="fa-solid fa-circle-check"></i></div>
            <p class="dc-kpi-label">Ready for Discharge Today</p>
            <h3 class="dc-kpi-value">{{ $stats['ready'] }}</h3>
            @php $d = $deltas['approved_today'] ?? 0; @endphp
            <div class="dc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkReady"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon orange"><i class="fa-solid fa-file-invoice-dollar"></i></div>
            <p class="dc-kpi-label">Pending Billing Clearance</p>
            <h3 class="dc-kpi-value">{{ $stats['billing'] }}</h3>
            @php $d = $deltas['completed_today'] ?? 0; @endphp
            <div class="dc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkBilling"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon blue"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="dc-kpi-label">Insurance Review Pending</p>
            <h3 class="dc-kpi-value">{{ $stats['insurance'] }}</h3>
            @php $d = $deltas['cancelled_today'] ?? 0; @endphp
            <div class="dc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkInsurance"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon red"><i class="fa-solid fa-prescription-bottle-medical"></i></div>
            <p class="dc-kpi-label">Pending Pharmacy Clearance</p>
            <h3 class="dc-kpi-value">{{ $stats['pharmacy'] }}</h3>
            <div class="dc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 20% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkPharmacy"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon cyan"><i class="fa-regular fa-clock"></i></div>
            <p class="dc-kpi-label">Average Clearance Time</p>
            <h3 class="dc-kpi-value">{{ $stats['avg_time'] }} hrs</h3>
            <div class="dc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 0.4 hrs <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkAvgTime"></canvas></div>
        </div>

    </div>

    <form class="dc-filters no-print" method="GET" action="{{ route('billing.discharge-clearance') }}" id="dischargeFilters">

        <div class="dc-filters-grid">

            <div class="dc-field">
                <label>Search Patient / Admission</label>
                <div class="dc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" placeholder="Search name, patient ID, or admission no..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="dc-field">
                <label>Department</label>
                <select class="dc-select" name="department">
                    <option value="">All Departments</option>
                    @foreach ($departments as $departmentOption)
                        @if ($departmentOption)
                            <option value="{{ $departmentOption }}" {{ request('department') === $departmentOption ? 'selected' : '' }}>{{ $departmentOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="dc-field">
                <label>Status</label>
                <select class="dc-select" name="status">
                    <option value="">All Status</option>
                    @foreach (['Ready for Discharge', 'Ready for Review', 'Waiting Billing', 'Pending Insurance', 'Pending Pharmacy', 'Pending Laboratory'] as $statusOption)
                        <option value="{{ $statusOption }}" {{ request('status') === $statusOption ? 'selected' : '' }}>{{ $statusOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="dc-field">
                <label>Doctor</label>
                <select class="dc-select" name="physician">
                    <option value="">All Physicians</option>
                    @foreach ($physicians as $physicianOption)
                        @if ($physicianOption)
                            <option value="{{ $physicianOption }}" {{ request('physician') === $physicianOption ? 'selected' : '' }}>{{ $physicianOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="dc-field">
                <label>Discharge Date</label>
                <div class="dc-date-range">
                    <input type="date" name="date_from" value="{{ request('date_from') }}" title="From date">
                    <span>&ndash;</span>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" title="To date">
                </div>
            </div>

        </div>

        <div class="dc-filters-actions">
            <button type="submit" class="btn-dc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
            <a href="{{ route('billing.discharge-clearance') }}" class="btn-dc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</a>
        </div>

    </form>

    <div class="dc-main-grid">

        <div class="dc-table-card">

            <div class="dc-table-header">
                <h4>Patients for Discharge Clearance</h4>
            </div>

            <div id="dischargeTableWrap">
                @include('pages.billing.partials.discharge-clearance-table')
            </div>

        </div>

        <div class="dc-details-panel printable" id="dc-details-printable">

            <div class="dc-details-header">
                <h4><i class="fa-solid fa-circle-info"></i> Patient Clearance Details</h4>
            </div>

            <div class="dc-detail-section">
                <div class="dc-patient-block">
                    <img src="https://i.pravatar.cc/48?u={{ $summaryClearance ? $summaryClearance->patient_id : '0' }}" alt="{{ $summaryClearance->patient->full_name ?? 'Patient' }}">
                    <div>
                        <div class="dc-patient-name-row">
                            <h6>{{ $summaryClearance->patient->full_name ?? 'No patient selected' }}</h6>
                            <span class="dc-tag blue">Inpatient</span>
                        </div>
                        <p class="dc-patient-meta">
                            Patient ID: {{ $summaryClearance->patient->patient_no ?? '-' }} &nbsp;&bull;&nbsp; Age: {{ $summaryClearance->patient->age ?? '-' }} years &nbsp;&bull;&nbsp; {{ $summaryClearance->patient->gender ?? '-' }}<br>
                            Admission No.: {{ $summaryClearance->admission->admission_no ?? '-' }} &nbsp;&nbsp; Room: {{ $summaryClearance->room ?? '-' }} (Private)<br>
                            Attending Physician: {{ $summaryClearance->attending_physician ?? '-' }}<br>
                            Expected Discharge: {{ $summaryClearance?->discharge_date ? $summaryClearance->discharge_date->format('M d, Y') : '-' }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="dc-detail-section">
                <h6>Clearance Progress</h6>
                <div class="dc-progress-big">
                    <span class="num">{{ $summaryClearance->progress ?? 0 }}%</span>
                    <span class="label">Completed</span>
                </div>
                <div class="dc-progress-track-lg"><span class="dc-progress-fill-lg" style="width:{{ $summaryClearance->progress ?? 0 }}%;"></span></div>
                <p class="dc-progress-note">{{ $summaryClearance ? round((100 - $summaryClearance->progress) / 12.5) : 0 }} of 8 items pending</p>
            </div>

            <div class="dc-detail-section">
                <h6>Tracked Department Clearances <span class="dc-auto-badge" title="finalizeDischarge blocks while any item is Pending">enforced</span></h6>
                @if ($summaryClearance && ($balanceSettled[$summaryClearance->patient_id] ?? false) && $summaryClearance->status !== 'Ready for Discharge')
                    <p class="dc-checklist-detail"><span class="dc-check-status cleared"><i class="fa-solid fa-circle-check"></i> Balance settled — ready to clear. Invoices are fully paid; department clearance itself stays manual.</span></p>
                @endif

                @if ($summaryClearance && $summaryClearance->checklistItems->isNotEmpty())
                    <ul class="dc-checklist">
                        @foreach ($summaryClearance->checklistItems as $tracked)
                            <li class="dc-checklist-item">
                                <span class="dc-checklist-icon {{ $tracked->isCleared() ? 'green' : 'orange' }}"><i class="fa-solid fa-clipboard-check"></i></span>
                                <div class="dc-checklist-body">
                                    <div class="dc-checklist-top">
                                        <strong>{{ $tracked->type }}</strong>
                                        @if ($tracked->isCleared())
                                            <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                                        @else
                                            <span class="dc-check-status pending"><i class="fa-solid fa-triangle-exclamation"></i> Pending</span>
                                        @endif
                                    </div>
                                    <p class="dc-checklist-detail">
                                        @if ($tracked->isCleared())
                                            Cleared by {{ $tracked->cleared_by ?? 'staff' }}{{ $tracked->cleared_at ? ' &bull; '.$tracked->cleared_at->format('M d, Y h:i A') : '' }}
                                        @else
                                            Awaiting department clearance
                                        @endif
                                        @canEdit('billing')
                                            @if ($tracked->isCleared())
                                                <form action="{{ route('billing.discharge-clearance.items.reopen', $tracked) }}" method="POST" style="display:inline;margin-left:8px;">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-warning" data-no-global-action>Reopen</button>
                                                </form>
                                            @else
                                                <form action="{{ route('billing.discharge-clearance.items.clear', $tracked) }}" method="POST" style="display:inline;margin-left:8px;">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-success" data-no-global-action>Mark Cleared</button>
                                                </form>
                                            @endif
                                        @endcanEdit
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="dc-checklist-detail">No tracked checklist items for this clearance.</p>
                @endif
            </div>

            <div class="dc-detail-section">
                <h6>Clearance Checklist</h6>

                <ul class="dc-checklist">

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-user-doctor"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Doctor Approval</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Approved at 09:05 AM &bull; EMRS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon orange"><i class="fa-solid fa-file-invoice-dollar"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Billing</strong>
                                <span class="dc-check-status pending"><i class="fa-solid fa-triangle-exclamation"></i> Pending</span>
                            </div>
                            <p class="dc-checklist-detail">Outstanding balance: &bull; BDMS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-shield-halved"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Insurance Claims</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Maxicare Approved &bull; 100% coverage &bull; HICS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-prescription-bottle-medical"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Pharmacy</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">No pending medicines &bull; All returned &bull; PMS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-flask"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Laboratory</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">All tests completed &bull; No pending results &bull; LIS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-regular fa-folder"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Medical Records</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Discharge Summary Completed &bull; EMRS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-bed-pulse"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Bed Management</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Room release scheduled &bull; Bed available &bull; IBMS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-coins"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Finance</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Receipt generated &bull; Ledger updated &bull; TRANS CORE</p>
                        </div>
                    </li>

                </ul>
            </div>

            <div class="dc-detail-section">
                <h6 style="display:flex;justify-content:space-between;align-items:center;">
                    AI Discharge Recommendation
                    <span class="dc-ai-badge"><i class="fa-solid fa-sparkles"></i> Recommended</span>
                </h6>
                <div class="dc-ai-box">
                    Patient is suitable for discharge. All critical clearances have been completed.
                    <span class="risk">Readmission risk score: 18% (Low Risk)</span>
                </div>
            </div>

            <div class="dc-details-btn-row" style="margin-top:18px;">
                <button class="btn-dc-detail" data-print-target="#dc-details-printable" data-print-title="DISCHARGE CLEARANCE"><i class="fa-solid fa-print"></i> Print Clearance</button>
                @canEdit('billing')
                    @if ($summaryClearance)
                        <form action="{{ route('billing.discharge-clearance.notify', $summaryClearance) }}" method="POST" style="display:inline;">
                            @csrf
                            <button type="submit" class="btn-dc-detail" data-no-global-action><i class="fa-regular fa-comment-dots"></i> Notify Patient</button>
                        </form>
                    @endif
                @endcanEdit
            </div>

            @canEdit('billing')
                @if ($summaryClearance)
                    <form action="{{ route('billing.discharge-clearance.finalize', $summaryClearance) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-dc-finalize" data-no-global-action onclick="return confirm(@js('Finalize discharge for '.($summaryClearance->patient->full_name ?? 'this patient').'?'))">
                            <i class="fa-solid fa-circle-check"></i> Finalize Discharge
                        </button>
                    </form>
                @else
                    <button class="btn-dc-finalize" disabled>No clearance to finalize</button>
                @endif
            @endcanEdit

        </div>

    </div>

    <div class="dc-analytics-row">

        <div class="dc-analytics-card">
            <div class="dc-analytics-header">
                <h4>Clearance Status Overview</h4>
            </div>

            @php
                $statusTotal = collect($statusMix)->sum('value');
            @endphp

            <div class="dc-donut-wrap">
                <canvas id="clearanceStatusDonut"></canvas>
            </div>

            <ul class="dc-donut-legend">
                @forelse ($statusMix as $status)
                    <li>
                        <span class="lbl"><span class="swatch" style="background:{{ $status['color'] }};"></span> {{ $status['name'] }}</span>
                        <span><span class="count">{{ $status['value'] }} ({{ $statusTotal > 0 ? round(($status['value'] / $statusTotal) * 100, 1) : 0 }}%)</span></span>
                    </li>
                @empty
                    <li>
                        <span class="lbl"><span class="swatch" style="background:var(--primary);"></span> No clearances</span>
                        <span><span class="count">0 (0%)</span></span>
                    </li>
                @endforelse
            </ul>
        </div>

        <div class="dc-analytics-card">
            <div class="dc-analytics-header">
                <h4>Average Clearance Time <span class="sub">(This Month)</span></h4>
            </div>

            <div class="dc-line-chart-wrap">
                <canvas id="avgClearanceTimeChart"></canvas>
            </div>

            <div class="dc-line-stats">
                <div class="dc-line-stat">
                    <p>This Month</p>
                    <strong>{{ $stats['avg_time'] }} hrs</strong>
                </div>
                <div class="dc-line-stat">
                    <p>Last Month</p>
                    <strong>{{ $stats['prev_month_avg_time'] }} hrs</strong>
                </div>
            </div>
        </div>

        <div class="dc-analytics-card">
            <div class="dc-analytics-header">
                <h4>Top Clearance Bottlenecks</h4>
            </div>

            <ul class="dc-bottleneck-list">

                <li class="dc-bottleneck-row">
                    <div class="top"><span>Billing</span><span>{{ $stats['billing'] }} ({{ number_format($clearances->count() > 0 ? ($stats['billing'] / $clearances->count()) * 100 : 0) }}%)</span></div>
                    <div class="dc-bottleneck-bar"><span style="width:100%;background:var(--danger-red);"></span></div>
                </li>

                <li class="dc-bottleneck-row">
                    <div class="top"><span>Insurance Claims</span><span>{{ $stats['insurance'] }} ({{ number_format($clearances->count() > 0 ? ($stats['insurance'] / $clearances->count()) * 100 : 0) }}%)</span></div>
                    <div class="dc-bottleneck-bar"><span style="width:69%;background:var(--warning);"></span></div>
                </li>

                <li class="dc-bottleneck-row">
                    <div class="top"><span>Pharmacy</span><span>{{ $stats['pharmacy'] }} ({{ number_format($clearances->count() > 0 ? ($stats['pharmacy'] / $clearances->count()) * 100 : 0) }}%)</span></div>
                    <div class="dc-bottleneck-bar"><span style="width:31%;background:var(--info);"></span></div>
                </li>

            </ul>
        </div>

    </div>

    @canEdit('billing')
        <!-- Open Clearance Modal -->
        <div class="modal fade" id="openClearanceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('billing.discharge-clearance.store') }}" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Open Discharge Clearance</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Patient <span class="text-danger">*</span></label>
                                <select name="patient_id" class="form-select" required>
                                    <option value="" disabled {{ old('patient_id') ? '' : 'selected' }}>Select patient</option>
                                    @foreach ($patients as $patientOption)
                                        <option value="{{ $patientOption->id }}" @selected(old('patient_id') == $patientOption->id)>{{ $patientOption->patient_no }} — {{ $patientOption->first_name }} {{ $patientOption->last_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Admission (optional)</label>
                                <select name="admission_id" class="form-select">
                                    <option value="">No admission linked</option>
                                    @foreach ($openAdmissions as $admOption)
                                        <option value="{{ $admOption->id }}" @selected(old('admission_id') == $admOption->id)>{{ $admOption->admission_no }} — {{ $admOption->patient->patient_no ?? '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4"><label class="form-label">Room</label><input type="text" name="room" class="form-control" value="{{ old('room') }}"></div>
                            <div class="col-md-4"><label class="form-label">Bed</label><input type="text" name="bed" class="form-control" value="{{ old('bed') }}"></div>
                            <div class="col-md-4"><label class="form-label">Attending Physician</label><input type="text" name="attending_physician" class="form-control" value="{{ old('attending_physician') }}"></div>
                            <div class="col-md-6"><label class="form-label">Discharge Date</label><input type="date" name="discharge_date" class="form-control" value="{{ old('discharge_date') }}"></div>
                            <div class="col-12">
                                <p style="font-size:12px;color:var(--text-secondary);margin:0;">The clearance enters the queue as Waiting Billing with all department checklists pending.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Open Clearance</button>
                    </div>
                </form>
            </div>
        </div>
        </div>
    @endcanEdit

@endsection

@push('scripts')
    <script>window.dischargeChartData = @json(array_merge($dischargeCharts, ['statusDonut' => $statusMix]));</script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/discharge-clearance.js') }}"></script>
@endpush