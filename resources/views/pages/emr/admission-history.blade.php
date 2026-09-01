@extends('layouts.app')

@section('title', 'Admission History')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/admission-history.css') }}">
@endpush

@section('content')

    @php
        $initials = static function ($name) {
            return collect(explode(' ', $name))->take(2)->map(fn ($word) => strtoupper(mb_substr($word, 0, 1)))->implode('');
        };

        $deltaLabel = static function ($delta, $suffix = '%') {
            if ($delta > 0) {
                return '+' . $delta . $suffix;
            }
            if ($delta < 0) {
                return $delta . $suffix;
            }
            return '0.0' . $suffix;
        };

        $deltaClass = static function ($delta, $color = null) {
            if ($delta == 0) {
                return 'neutral';
            }
            $base = $delta > 0 ? 'up' : 'down';
            return $color && $delta > 0 ? $base . ' ' . $color : $base;
        };

        $typeColors = ['Emergency' => '#D62828', 'Elective' => '#2563EB', 'Observation' => '#F59E0B', 'Transfer' => '#0AA66A'];
        $donutLabels = $admissionTypes->pluck('type')->all();
        $donutValues = $admissionTypes->pluck('count')->all();
        $donutColors = collect($donutLabels)->map(fn ($t) => $typeColors[$t] ?? '#0AA66A')->all();
    @endphp

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Admission History</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Admission History</span>
            </p>
        </div>

        <div class="page-header-actions">
            <button class="btn-outline-pill" data-export-url="{{ route('emr.admission-history.export') }}">
                <i class="fa-solid fa-arrow-down-to-line"></i>
                Export Report
            </button>
            <button class="btn-primary-pill" data-no-global-action>
                <i class="fa-solid fa-filter"></i>
                Filter
            </button>
        </div>
    </div>

    <div class="row g-4 mb-4">

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-user-plus"></i></div>
                <p class="stat-label">Total Admissions</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['total_admissions']) }}</h2>
                <p class="stat-delta {{ $deltaClass($stats['total_delta']) }}">{{ $deltaLabel($stats['total_delta']) }} from last month</p>
                <div class="mini-sparkline"><canvas id="totalAdmissionsSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card {{ request('card') === 'this_month' ? 'active' : '' }}" data-card="this_month" role="button" tabindex="0" title="Filter admissions this month">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-cart-shopping"></i></div>
                <p class="stat-label">This Month</p>
                </div>
                <h2 class="stat-value">{{ $stats['this_month'] }}</h2>
                <p class="stat-delta {{ $deltaClass($stats['this_month_delta']) }}">{{ $deltaLabel($stats['this_month_delta']) }} from last month</p>
                <div class="mini-sparkline"><canvas id="thisMonthSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon purple"><i class="fa-solid fa-user-group"></i></div>
                <p class="stat-label">Average Length of Stay</p>
                </div>
                <h2 class="stat-value">{{ $stats['avg_stay'] }} days</h2>
                <p class="stat-delta {{ $deltaClass($stats['avg_stay_delta']) }}">{{ $deltaLabel($stats['avg_stay_delta'], ' days') }} from last month</p>
                <div class="mini-sparkline"><canvas id="avgStaySpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card {{ request('card') === 'readmissions' ? 'active' : '' }}" data-card="readmissions" role="button" tabindex="0" title="Filter patients readmitted within 30 days">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-chart-line"></i></div>
                <p class="stat-label">Readmissions <span class="stat-label-sub">(30 days)</span></p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['readmissions_30']) }}</h2>
                <p class="stat-delta {{ $deltaClass($stats['readmissions_30_delta'], 'orange-text') }}">{{ $deltaLabel($stats['readmissions_30_delta']) }} from last month</p>
                <div class="mini-sparkline"><canvas id="readmissions30Spark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon rose"><i class="fa-solid fa-heart-pulse"></i></div>
                <p class="stat-label">Re-admission Rate</p>
                </div>
                <h2 class="stat-value">{{ $stats['readmission_rate'] }}%</h2>
                <p class="stat-delta {{ $deltaClass($stats['readmission_rate_delta'], 'danger-text') }}">{{ $deltaLabel($stats['readmission_rate_delta']) }} from last month</p>
                <div class="mini-sparkline"><canvas id="readmissionRateSpark"></canvas></div>
            </div>
        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-9">
            <div class="analytics-card h-100">

                <div class="analytics-header">
                    <h4>Admission History List</h4>
                </div>

                <form id="admissionListFilters" action="{{ route('emr.admission-history') }}" method="GET" class="patient-list-filters">
                    <input type="hidden" name="card" value="{{ request('card') }}">

                    <div class="search-box table-search">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Search by patient name, ID, or diagnosis...">
                    </div>

                    <select class="analytics-filter" name="status">
                        <option value="">All Status</option>
                        <option value="Admitted" @selected(request('status') === 'Admitted')>Admitted</option>
                        <option value="Discharged" @selected(request('status') === 'Discharged')>Discharged</option>
                    </select>

                    <select class="analytics-filter" name="admission_type">
                        <option value="">All Admission Type</option>
                        <option value="Emergency" @selected(request('admission_type') === 'Emergency')>Emergency</option>
                        <option value="Elective" @selected(request('admission_type') === 'Elective')>Elective</option>
                        <option value="Observation" @selected(request('admission_type') === 'Observation')>Observation</option>
                        <option value="Transfer" @selected(request('admission_type') === 'Transfer')>Transfer</option>
                    </select>
                </form>

                <div id="admissionTableWrap">
                    @include('pages.emr.partials.admission-table')
                </div>

            </div>
        </div>

        <div class="col-xl-3">
            <div class="analytics-card h-100 patient-summary-card">

                <div class="analytics-header">
                    <h4>Admission Details</h4>
                </div>

                <div class="patient-summary-head">
                    <div class="patient-avatar" id="ad-summary-avatar">{{ $detailsAdmission ? $initials($detailsAdmission->patient->full_name) : '--' }}</div>
                    <div>
                        <div class="patient-summary-name" id="ad-summary-name">
                            <span id="ad-summary-fullname">{{ $detailsAdmission->patient->full_name ?? 'No admission selected' }}</span>
                            @if ($detailsAdmission)
                                <span class="status {{ Str::lower($detailsAdmission->status) }}" id="ad-summary-status">{{ $detailsAdmission->status }}</span>
                            @else
                                <span id="ad-summary-status" style="display:none;"></span>
                            @endif
                        </div>
                        <p class="patient-summary-sub" id="ad-summary-sub">@if ($detailsAdmission) Patient ID: {{ $detailsAdmission->patient->patient_no }} &bull; Age {{ $detailsAdmission->patient->age }} &bull; {{ $detailsAdmission->patient->gender }} @endif</p>
                    </div>
                </div>

                <ul class="patient-summary-list">
                    <li><div class="ps-label">Admission ID</div><div class="ps-value" id="ad-summary-admission-no">{{ $detailsAdmission->admission_no ?? '-' }}</div></li>
                    <li><div class="ps-label">Admission Date</div><div class="ps-value" id="ad-summary-admission-date">{{ $detailsAdmission && $detailsAdmission->admission_date ? $detailsAdmission->admission_date->format('F d, Y') : '-' }}</div></li>
                    <li><div class="ps-label">Discharge Date</div><div class="ps-value" id="ad-summary-discharge-date">{{ $detailsAdmission && $detailsAdmission->discharge_date ? $detailsAdmission->discharge_date->format('F d, Y') : '-' }}</div></li>
                    <li><div class="ps-label">Admission Type</div><div class="ps-value" id="ad-summary-type">{{ $detailsAdmission->admission_type ?? '-' }}</div></li>
                    <li><div class="ps-label">Diagnosis</div><div class="ps-value" id="ad-summary-diagnosis">{{ $detailsAdmission->diagnosis ?? '-' }}</div></li>
                    <li><div class="ps-label">Room / Bed</div><div class="ps-value" id="ad-summary-room-bed">{{ $detailsAdmission ? ($detailsAdmission->room . ' / ' . $detailsAdmission->bed) : '--' }}</div></li>
                    <li><div class="ps-label">Attending Physician</div><div class="ps-value" id="ad-summary-physician">{{ $detailsAdmission->attending_physician ?? '-' }}</div></li>
                    <li><div class="ps-label">Bill Status</div><div class="ps-value"><span class="pill pill-green">Paid</span></div></li>
                </ul>

                <button class="btn-readmission-intel" id="ad-view-full-btn" data-no-global-action onclick="if(this.dataset.patientId) window.location.href='{{ url('emr/patient-records') }}?patient=' + this.dataset.patientId;" data-patient-id="{{ $detailsAdmission->patient_id ?? '' }}" style="{{ $detailsAdmission ? '' : 'display:none;' }}">
                    View Full Record
                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                </button>

            </div>
        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-lg-4">
            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4>Admission Trend</h4>
                    <select class="analytics-filter">
                        <option>This Month</option>
                        <option>Last Month</option>
                        <option>This Year</option>
                    </select>
                </div>
                <div class="chart-wrapper-small">
                    <canvas id="admissionTrendMiniChart"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4>Admission by Type</h4>
                    <select class="analytics-filter">
                        <option>This Month</option>
                        <option>Last Month</option>
                        <option>This Year</option>
                    </select>
                </div>

                <div class="donut-with-legend">
                    <div class="donut-wrapper small-donut">
                        <canvas id="admissionTypeDonutChart"
                            data-labels="{{ json_encode($donutLabels) }}"
                            data-values="{{ json_encode($donutValues) }}"
                            data-colors="{{ json_encode($donutColors) }}"></canvas>
                        <div class="donut-center">
                            <h2>{{ number_format($stats['total_admissions']) }}</h2>
                            <p>Total</p>
                        </div>
                    </div>

                    <ul class="risk-legend">
                        @foreach ($admissionTypes as $type)
                            <li>
                                <span class="dot" style="background:{{ $typeColors[$type['type']] }}"></span>
                                <span class="risk-name">{{ $type['type'] }}</span>
                                <span class="risk-count">{{ $type['count'] }}</span>
                                <span class="risk-pct">({{ $type['pct'] }}&nbsp;%)</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4>Top Diagnosis</h4>
                    <select class="analytics-filter">
                        <option>This Month</option>
                        <option>Last Month</option>
                        <option>This Year</option>
                    </select>
                </div>

                <ul class="diagnosis-bar-list">
                    <li>
                        <div class="diagnosis-bar-top">
                            <span>Hypertension</span>
                            <span>32 (20.5%)</span>
                        </div>
                        <div class="diagnosis-bar-track"><div class="diagnosis-bar-fill" style="width:82%"></div></div>
                    </li>
                    <li>
                        <div class="diagnosis-bar-top">
                            <span>Pneumonia</span>
                            <span>26 (16.7%)</span>
                        </div>
                        <div class="diagnosis-bar-track"><div class="diagnosis-bar-fill" style="width:67%"></div></div>
                    </li>
                    <li>
                        <div class="diagnosis-bar-top">
                            <span>Diabetes Mellitus</span>
                            <span>22 (14.1%)</span>
                        </div>
                        <div class="diagnosis-bar-track"><div class="diagnosis-bar-fill" style="width:56%"></div></div>
                    </li>
                    <li>
                        <div class="diagnosis-bar-top">
                            <span>Dengue Fever</span>
                            <span>18 (11.5%)</span>
                        </div>
                        <div class="diagnosis-bar-track"><div class="diagnosis-bar-fill" style="width:46%"></div></div>
                    </li>
                    <li>
                        <div class="diagnosis-bar-top">
                            <span>Acute Bronchitis</span>
                            <span>12 (7.7%)</span>
                        </div>
                        <div class="diagnosis-bar-track"><div class="diagnosis-bar-fill" style="width:31%"></div></div>
                    </li>
                </ul>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/admission-history.js') }}"></script>
@endpush