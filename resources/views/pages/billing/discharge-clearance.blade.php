@extends('layouts.app')

@section('title', 'Discharge Clearance')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/discharge-clearance.css') }}">
@endpush

@section('content')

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
            {{-- The header "Finalize Discharge" button was removed. It always
                 posted to $clearances->first() regardless of which row the
                 user had selected, so it could discharge a different patient
                 than the one on screen. Finalize now lives in the detail panel
                 for the selected row and in each table row. --}}
        </div>
        @endcanEdit
    </div>

    <p class="dc-subtitle">Verify every tracked department clearance, then finalize the discharge from the row you intend to discharge.</p>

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
            {{-- The three cards above compute their trend from the controller;
                 these two had the change hardcoded, so the arrow pointed at a
                 number that was never measured. --}}
            <div class="dc-kpi-trend flat"><span style="color:var(--text-light);font-weight:500;">no day-over-day comparison</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkPharmacy"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon cyan"><i class="fa-regular fa-clock"></i></div>
            <p class="dc-kpi-label">Average Clearance Time</p>
            <h3 class="dc-kpi-value">{{ $stats['avg_time'] }} hrs</h3>
            <div class="dc-kpi-trend flat"><span style="color:var(--text-light);font-weight:500;">no day-over-day comparison</span></div>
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

            <div id="dcTableWrap">
                @include('pages.billing.partials.discharge-clearance-table', [
                    'clearances' => $clearances,
                    'balanceSettled' => $balanceSettled,
                    'selectedClearanceId' => $selectedClearance?->id,
                ])
            </div>

        </div>

        <div id="dcPanelSlot">
            @include('pages.billing.partials.discharge-clearance-panel', [
                'clearance' => $selectedClearance,
                'balanceSettled' => $balanceSettled,
                'runningBills' => $runningBills ?? [],
            ])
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

            @php
                // Bar widths were fixed at 100/69/31% whatever the counts
                // were, so the bars and the numbers beside them disagreed.
                $bottlenecks = [
                    ['label' => 'Billing', 'count' => $stats['billing'], 'color' => 'var(--danger-red)'],
                    ['label' => 'Insurance Claims', 'count' => $stats['insurance'], 'color' => 'var(--warning)'],
                    ['label' => 'Pharmacy', 'count' => $stats['pharmacy'], 'color' => 'var(--info)'],
                ];
                $bottleneckTotal = $clearances->count();
                $bottleneckMax = max(1, max(array_column($bottlenecks, 'count')));
            @endphp

            <ul class="dc-bottleneck-list">
                @foreach ($bottlenecks as $bottleneck)
                    <li class="dc-bottleneck-row">
                        <div class="top">
                            <span>{{ $bottleneck['label'] }}</span>
                            <span>{{ $bottleneck['count'] }}@if ($bottleneckTotal > 0) ({{ number_format(($bottleneck['count'] / $bottleneckTotal) * 100) }}%)@endif</span>
                        </div>
                        <div class="dc-bottleneck-bar"><span style="width:{{ round(($bottleneck['count'] / $bottleneckMax) * 100, 1) }}%;background:{{ $bottleneck['color'] }};"></span></div>
                    </li>
                @endforeach
            </ul>
        </div>

    </div>

    @canEdit('billing')
        <!-- Open Clearance Modal -->
        <div class="modal fade" id="openClearanceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('billing.discharge-clearance.store') }}" method="POST">
                        @include('partials.idem-key')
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
    <script src="{{ vasset('assets/js/discharge-clearance.js') }}"></script>
@endpush