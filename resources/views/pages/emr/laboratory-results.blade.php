@extends('layouts.app')

@section('title', 'Laboratory Results')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/laboratory-results.css') }}">
@endpush

@section('content')

    <div class="page-header-row no-print">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Laboratory Results</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Laboratory Results</span>
            </p>
        </div>

        <div class="page-header-actions">
            @canEdit('emr')
                <button class="btn-primary-pill" data-bs-toggle="modal" data-bs-target="#addLabRequestModal">
                    <i class="fa-solid fa-plus"></i>
                    New Lab Request
                </button>
            @endcanEdit
        </div>
    </div>

    <div class="row g-4 mb-4 no-print">

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-flask-vial"></i></div>
                <p class="stat-label">Total Requests</p>
                </div>
                <h2 class="stat-value">{{ number_format($stats['total_requests']) }}</h2>
                <div class="mini-sparkline"><canvas id="totalTestsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
                <p class="stat-label">Pending Tests</p>
                </div>
                <h2 class="stat-value">{{ $stats['pending'] }}</h2>
                <div class="mini-sparkline"><canvas id="pendingTestsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-microscope"></i></div>
                <p class="stat-label">Processing</p>
                </div>
                <h2 class="stat-value">{{ $stats['processing'] }}</h2>
                <div class="mini-sparkline"><canvas id="processingSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div>
                <p class="stat-label">Released</p>
                </div>
                <h2 class="stat-value">{{ $stats['released'] }}</h2>
                <div class="mini-sparkline"><canvas id="releasedSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <p class="stat-label">Critical Results</p>
                </div>
                <h2 class="stat-value text-danger">{{ $stats['critical'] }}</h2>
                <div class="mini-sparkline"><canvas id="criticalSparkline"></canvas></div>
            </div>
        </div>

    </div>

    <div class="lab-filter-card mb-4 no-print">

        <form id="labListFilters" action="{{ route('emr.laboratory-results') }}" method="GET">
        <div class="row g-3">

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Search</label>
                <div class="lab-search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search patient, test, or ID...">
                </div>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Test Category</label>
                <select class="lab-filter-field" name="test_type">
                    <option value="">All Categories</option>
                    @foreach ($testCategories as $category)
                        <option value="{{ $category }}" @selected(request('test_type') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Status</label>
                <select class="lab-filter-field" name="status">
                    <option value="">All Status</option>
                    @foreach (['Pending', 'Processing', 'Released', 'Cancelled'] as $s)
                        <option value="{{ $s }}" @selected(request('status') === $s)>{{ $s }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Priority</label>
                <select class="lab-filter-field" name="priority">
                    <option value="">All Priorities</option>
                    @foreach (['Routine', 'Urgent', 'High'] as $p)
                        <option value="{{ $p }}" @selected(request('priority') === $p)>{{ $p }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6 lab-filter-actions">
                <button type="submit" class="btn-lab-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button type="button" class="btn-lab-reset" onclick="window.location.href='{{ route('emr.laboratory-results') }}'"><i class="fa-solid fa-rotate-left"></i> Reset</button>
            </div>

        </div>
        </form>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-8 no-print">

            <div class="row g-4 h-100">

                <div class="col-lg-6">
                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Daily Laboratory Tests</h4>
                            <span class="pill pill-blue">Last 7 days</span>
                        </div>
                        <div class="chart-wrapper-small">
                            <canvas id="dailyLabTestsChart"></canvas>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Test Category Distribution</h4>
                            {{-- The period selects here had no name, no form and no
                                 listener; the donut is all-time, so "This Month" was
                                 false as well as inert. Labelled from the real window. --}}
                            <span class="pill pill-blue">All time</span>
                        </div>

                        <div class="lab-donut-wrapper">
                            <div class="donut-wrapper lab-donut">
                                <canvas id="testCategoryDonutChart"></canvas>
                                <div class="donut-center">
                                    <h2>{{ number_format($labCharts['donut']['total']) }}</h2>
                                    {{-- This counts laboratory_requests, not analytes. A single
                                         CBC request carries 8 results, so "Total Tests" was
                                         counting something different from the Total Requests
                                         KPI two cards up, over the same table. --}}
                                    <p>Total Requests</p>
                                </div>
                            </div>

                            <ul class="lab-category-legend">
                                @forelse ($labCharts['donut']['labels'] as $index => $categoryName)
                                    <li>
                                        <span class="dot" style="background: {{ $labCharts['donut']['colors'][$index] }}"></span>
                                        {{ $categoryName }}
                                        <b>{{ $labCharts['donut']['total'] > 0 ? round(($labCharts['donut']['counts'][$index] / $labCharts['donut']['total']) * 100) : 0 }}%</b>
                                        <small>({{ number_format($labCharts['donut']['counts'][$index]) }})</small>
                                    </li>
                                @empty
                                    <li><span class="dot" style="background: var(--text-light)"></span> No laboratory requests yet</li>
                                @endforelse
                            </ul>
                        </div>

                    </div>
                </div>

                <div class="col-12">

                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Laboratory Requests</h4>
                        </div>

                        <div id="labTableWrap">
                            @include('pages.emr.partials.lab-table')
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-xl-4">

            {{-- The preview card is a partial rendered server-side and swapped
                 in whole. It used to be inline and patched from data-*
                 attributes on row click without re-rendering the results
                 table, so a clicked row showed the new patient's name above
                 the previous patient's results, and blanked the admission
                 number to "-". Matches the prescriptions contract. --}}
            <div id="labPreviewSlot">
                @include('pages.emr.partials.lab-preview')
            </div>

        </div>

    </div>

    <div class="analytics-card mb-4 no-print">
        <div class="analytics-header">
            <h4>Recent Laboratory Activities</h4>
            {{-- admin.activity-logs is module:admin. Every non-admin EMR role
                 got a 403 here. Prescriptions guards the identical link. --}}
            @if (auth()->user()->canAccessModule('admin'))
                <a href="{{ route('admin.activity-logs') }}" class="card-link-more small-link">View All Activities</a>
            @endif
        </div>

            <div class="lab-activity-strip">

                @forelse ($recentActivities as $activity)
                    <div class="lab-activity-item">
                        <div class="activity-icon {{ $activity->status === 'Released' ? 'green-soft' : ($activity->status === 'Cancelled' ? 'red-soft' : 'blue-soft') }}"><i class="fa-solid fa-flask"></i></div>
                        <div class="activity-text">
                            <h6>{{ $activity->test_type }} — {{ $activity->status }}</h6>
                            <p>{{ $activity->patient->full_name ?? '—' }}</p>
                            <span class="activity-time">{{ $activity->updated_at ? $activity->updated_at->diffForHumans() : '' }}</span>
                        </div>
                    </div>
                @empty
                    <div class="lab-activity-item">
                        <div class="activity-text">
                            <h6>No laboratory activity yet</h6>
                            <p>New requests will appear here.</p>
                        </div>
                    </div>
                @endforelse

            </div>
    </div>

    @canEdit('emr')
        <div class="modal fade" id="addLabRequestModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.laboratory-results.store') }}" method="POST">
                    @csrf
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">New Lab Request</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="lab-filter-label">Patient <span class="text-danger">*</span></label>
                                <select name="patient_id" class="lab-filter-field" required>
                                    <option value="">Select patient...</option>
                                    @if(isset($patients))
                                        @foreach ($patients as $p)
                                            <option value="{{ $p->id }}">{{ $p->full_name }} ({{ $p->patient_no }})</option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="lab-filter-label">Test Type <span class="text-danger">*</span></label>
                                <select name="test_type" class="lab-filter-field" required>
                                    <option value="">Select test type...</option>
                                    <option>Complete Blood Count</option>
                                    <option>Blood Chemistry</option>
                                    <option>Urinalysis</option>
                                    <option>Lipid Profile</option>
                                    <option>Microbiology</option>
                                    <option>Coagulation Study</option>
                                    <option>Thyroid Function</option>
                                    <option>Hepatitis Panel</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="lab-filter-label">Department</label>
                                <select class="lab-filter-field" data-combo-select="labDepartment" data-required="0">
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
                                <input type="text" name="department" id="labDepartment" class="lab-filter-field mt-2" placeholder="Specify department..." style="display:none;">
                            </div>
                            <div class="col-md-4">
                                <label class="lab-filter-label">Requested By</label>
                                <input type="text" name="requested_by" class="lab-filter-field" placeholder="e.g. Dr. Santos">
                            </div>
                            <div class="col-md-4">
                                <label class="lab-filter-label">Priority</label>
                                <select name="priority" class="lab-filter-field">
                                    <option value="Routine">Routine</option>
                                    <option value="Urgent">Urgent</option>
                                    <option value="High">High</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-lab-secondary" style="padding:8px 16px;font-size:13px;" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-lab-primary" style="padding:8px 16px;font-size:13px;">Create Request</button>
                    </div>
                </form>
            </div>
        </div>
    @endcanEdit
    </div>

@endsection

@push('scripts')
    <script>window.labChartData = @json($labCharts);</script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/laboratory-results.js') }}"></script>
@endpush
