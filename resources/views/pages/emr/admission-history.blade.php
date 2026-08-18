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
        $detailsAdmission = $admissions->first();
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
            <button class="btn-outline-pill">
                <i class="fa-solid fa-arrow-down-to-line"></i>
                Export Report
            </button>
            <button class="btn-primary-pill">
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
                <p class="stat-delta up">+12.5% from last month</p>
                <div class="mini-sparkline"><canvas id="totalAdmissionsSpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-cart-shopping"></i></div>
                <p class="stat-label">This Month</p>
                </div>
                <h2 class="stat-value">{{ $stats['this_month'] }}</h2>
                <p class="stat-delta up">+8.2% from last month</p>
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
                <p class="stat-delta down">-0.3 days from last month</p>
                <div class="mini-sparkline"><canvas id="avgStaySpark"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-chart-line"></i></div>
                <p class="stat-label">Readmissions <span class="stat-label-sub">(30 days)</span></p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['readmissions_30']) }}</h2>
                <p class="stat-delta up orange-text">+5.7% from last month</p>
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
                <p class="stat-delta up danger-text">+1.2% from last month</p>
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

                <div class="patient-list-filters">
                    <div class="search-box table-search">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" placeholder="Search by patient name, ID, or diagnosis...">
                    </div>

                    <select class="analytics-filter">
                        <option>All Status</option>
                        <option>Admitted</option>
                        <option>Discharged</option>
                    </select>

                    <select class="analytics-filter">
                        <option>All Admission Type</option>
                        <option>Emergency</option>
                        <option>Elective</option>
                        <option>Observation</option>
                        <option>Transfer</option>
                    </select>

                    <button class="date-range-btn">
                        <span>Select Date Range</span>
                        <i class="fa-regular fa-calendar"></i>
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle admission-table">
                        <thead>
                            <tr>
                                <th>Admission ID</th>
                                <th>Patient Name</th>
                                <th>Admission Date</th>
                                <th>Discharge Date</th>
                                <th>Admission Type</th>
                                <th>Diagnosis</th>
                                <th>Length of Stay</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>

                            @forelse ($admissions as $admission)
                                <tr>
                                    <td>{{ $admission->admission_no }}</td>
                                    <td>{{ $admission->patient->full_name }}</td>
                                    <td>{{ $admission->admission_date ? $admission->admission_date->format('M d, Y') : '-' }}</td>
                                    <td>{{ $admission->discharge_date ? $admission->discharge_date->format('M d, Y') : '-' }}</td>
                                    <td><span class="type-badge {{ Str::lower($admission->admission_type) }}">{{ $admission->admission_type }}</span></td>
                                    <td>{{ $admission->diagnosis }}</td>
                                    <td>
                                        @if ($admission->admission_date && $admission->discharge_date)
                                            {{ $admission->admission_date->diffInDays($admission->discharge_date) }} days
                                        @else
                                            Ongoing
                                        @endif
                                    </td>
                                    <td><span class="status {{ Str::lower($admission->status) }}">{{ $admission->status }}</span></td>
                                    <td class="row-actions">
                                        <button onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $admission->patient_id]) }}'"><i class="fa-regular fa-eye"></i></button>
                                        <button><i class="fa-solid fa-table-cells"></i></button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center">No admission records found.</td>
                                </tr>
                            @endforelse

                        </tbody>
                    </table>
                </div>

                <div class="table-pagination">
                    <p>Showing 1 to {{ $admissions->count() }} of {{ number_format($stats['total_admissions']) }} entries</p>
                    <div class="pagination-controls">
                        <button class="page-btn"><i class="fa-solid fa-chevron-left"></i></button>
                        <button class="page-btn active">1</button>
                        <button class="page-btn">2</button>
                        <button class="page-btn">3</button>
                        <span class="page-ellipsis">&hellip;</span>
                        <button class="page-btn">156</button>
                        <button class="page-btn"><i class="fa-solid fa-chevron-right"></i></button>
                    </div>
                </div>

            </div>
        </div>

        <div class="col-xl-3">
            <div class="analytics-card h-100 patient-summary-card">

                <div class="analytics-header">
                    <h4>Admission Details</h4>
                    <button class="btn-icon-plain"><i class="fa-solid fa-ellipsis"></i></button>
                </div>

                <div class="patient-summary-head">
                    <div class="patient-avatar">{{ $detailsAdmission ? $initials($detailsAdmission->patient->full_name) : '--' }}</div>
                    <div>
                        <div class="patient-summary-name">
                            {{ $detailsAdmission->patient->full_name ?? 'No admission selected' }}
                            @if ($detailsAdmission)
                                <span class="status {{ Str::lower($detailsAdmission->status) }}">{{ $detailsAdmission->status }}</span>
                            @endif
                        </div>
                        <p class="patient-summary-sub">@if ($detailsAdmission) Patient ID: {{ $detailsAdmission->patient->patient_no }} &bull; Age {{ $detailsAdmission->patient->age }} &bull; {{ $detailsAdmission->patient->gender }} @endif</p>
                    </div>
                </div>

                <ul class="patient-summary-list">
                    <li><div class="ps-label">Admission ID</div><div class="ps-value">{{ $detailsAdmission->admission_no ?? '-' }}</div></li>
                    <li><div class="ps-label">Admission Date</div><div class="ps-value">{{ $detailsAdmission && $detailsAdmission->admission_date ? $detailsAdmission->admission_date->format('F d, Y') : '-' }}</div></li>
                    <li><div class="ps-label">Discharge Date</div><div class="ps-value">{{ $detailsAdmission && $detailsAdmission->discharge_date ? $detailsAdmission->discharge_date->format('F d, Y') : '-' }}</div></li>
                    <li><div class="ps-label">Admission Type</div><div class="ps-value">{{ $detailsAdmission->admission_type ?? '-' }}</div></li>
                    <li><div class="ps-label">Diagnosis</div><div class="ps-value">{{ $detailsAdmission->diagnosis ?? '-' }}</div></li>
                    <li><div class="ps-label">Room / Bed</div><div class="ps-value">{{ $detailsAdmission ? ($detailsAdmission->room . ' / ' . $detailsAdmission->bed) : '--' }}</div></li>
                    <li><div class="ps-label">Attending Physician</div><div class="ps-value">{{ $detailsAdmission->attending_physician ?? '-' }}</div></li>
                    <li><div class="ps-label">Bill Status</div><div class="ps-value"><span class="pill pill-green">Paid</span></div></li>
                </ul>

                @if ($detailsAdmission)
                    <button class="btn-readmission-intel" onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $detailsAdmission->patient_id]) }}'">
                        View Full Record
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    </button>
                @endif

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
                        <canvas id="admissionTypeDonutChart"></canvas>
                        <div class="donut-center">
                            <h2>{{ $stats['this_month'] }}</h2>
                            <p>Total</p>
                        </div>
                    </div>

                    <ul class="risk-legend">
                        <li>
                            <span class="dot" style="background:var(--danger-red)"></span>
                            <span class="risk-name">Emergency</span>
                            <span class="risk-count">68</span>
                            <span class="risk-pct">(43.6&nbsp;%)</span>
                        </li>
                        <li>
                            <span class="dot" style="background:var(--info)"></span>
                            <span class="risk-name">Elective</span>
                            <span class="risk-count">52</span>
                            <span class="risk-pct">(33.3&nbsp;%)</span>
                        </li>
                        <li>
                            <span class="dot" style="background:var(--warning)"></span>
                            <span class="risk-name">Observation</span>
                            <span class="risk-count">20</span>
                            <span class="risk-pct">(12.8&nbsp;%)</span>
                        </li>
                        <li>
                            <span class="dot" style="background:var(--primary)"></span>
                            <span class="risk-name">Transfer</span>
                            <span class="risk-count">16</span>
                            <span class="risk-pct">(10.3&nbsp;%)</span>
                        </li>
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