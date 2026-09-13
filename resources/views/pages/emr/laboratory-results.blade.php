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
                            <select class="analytics-filter">
                                <option>This Week</option>
                                <option>Last Week</option>
                                <option>This Month</option>
                            </select>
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
                            <select class="analytics-filter">
                                <option>This Month</option>
                                <option>Last Month</option>
                            </select>
                        </div>

                        <div class="lab-donut-wrapper">
                            <div class="donut-wrapper lab-donut">
                                <canvas id="testCategoryDonutChart"></canvas>
                                <div class="donut-center">
                                    <h2>{{ number_format($labCharts['donut']['total']) }}</h2>
                                    <p>Total Tests</p>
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

            <div class="analytics-card h-100 lab-preview-card printable" id="lab-preview-card">

                <div class="analytics-header">
                    <h4>Laboratory Result Preview</h4>
                    <a href="{{ $previewLabRequest ? route('emr.laboratory-results.show', $previewLabRequest) : '#' }}" class="card-link-more small-link" id="lab-preview-view-full" style="{{ $previewLabRequest ? '' : 'display:none;' }}">View Full</a>
                </div>

                @if($previewLabRequest)
                    @php
                        $previewPatient = $previewLabRequest->patient;
                        $previewAdmission = $previewPatient ? \App\Models\Admission::where('patient_id', $previewPatient->id)->orderByDesc('admission_date')->first() : null;
                        $hasCritical = $previewLabRequest->results->contains(fn($r) => Str::lower($r->interpretation) === 'critical');
                        $hasAbnormal = $previewLabRequest->results->contains(fn($r) => in_array(Str::lower($r->interpretation), ['high','low','abnormal']));
                        $overall = $hasCritical ? 'critical' : ($hasAbnormal ? 'abnormal' : 'normal');
                    @endphp
                    <div class="lab-preview-patient" id="lab-preview-patient-block">
                        <img id="lab-preview-avatar" src="https://ui-avatars.com/api/?name={{ urlencode($previewPatient->full_name ?? 'Patient') }}&background=0AA66A&color=fff" alt="Patient">
                        <div>
                            <h5 id="lab-preview-patient-name">{{ $previewPatient->full_name ?? '—' }}</h5>
                            <p>ID: <span id="lab-preview-patient-no">{{ $previewPatient->patient_no ?? '—' }}</span> <span class="badge-gender {{ Str::lower($previewPatient->gender ?? '') }}" id="lab-preview-gender">{{ $previewPatient->gender ?? '—' }}</span> <span id="lab-preview-age">{{ $previewPatient->age ?? '—' }}</span> years</p>
                            <p>Blood Type: <span id="lab-preview-blood-type">{{ $previewPatient->blood_type ?? '—' }}</span> &nbsp; Admission No.: <span id="lab-preview-admission-no">{{ $previewAdmission->admission_no ?? '—' }}</span></p>
                            <p>Attending Physician: <span id="lab-preview-physician">{{ $previewAdmission->attending_physician ?? $previewLabRequest->requested_by ?? '—' }}</span></p>
                        </div>
                    </div>

                    <div class="lab-preview-test-header">
                        <div>
                            <h6><span id="lab-preview-test-type">{{ $previewLabRequest->test_type }}</span> <small style="font-weight:400;color:var(--text-light);">(<span id="lab-preview-request-no">{{ $previewLabRequest->request_no }}</span>)</small></h6>
                        </div>
                        <span class="badge-status {{ Str::lower($previewLabRequest->status) }}" id="lab-preview-status">{{ $previewLabRequest->status }}</span>
                    </div>

                    <div class="lab-preview-meta">
                        <span>Specimen Date: <span id="lab-preview-date">{{ $previewLabRequest->date_requested ? $previewLabRequest->date_requested->format('M d, Y h:i A') : '—' }}</span></span>
                        @if($previewLabRequest->status === 'Released')
                            <span>Released: {{ $previewLabRequest->updated_at ? $previewLabRequest->updated_at->format('M d, Y h:i A') : $previewLabRequest->date_requested->format('M d, Y h:i A') }}</span>
                        @endif
                    </div>

                    <div class="table-responsive lab-result-table-wrap">
                        <table class="table lab-result-table">
                            <thead>
                                <tr>
                                    <th>Test Parameter</th>
                                    <th>Result</th>
                                    <th>Reference Range</th>
                                    <th>Interpretation</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($previewLabRequest->results as $result)
                                    <tr>
                                        <td>{{ $result->parameter }}</td>
                                        <td>{{ $result->result }}</td>
                                        <td>{{ $result->reference_range }}</td>
                                        <td class="{{ Str::lower($result->interpretation) }}">{{ $result->interpretation }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center">No results yet ({{ $previewLabRequest->status }})</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <p class="lab-section-label">Result Interpretation</p>

                    <div class="lab-interpretation-btns">
                        <button type="button" class="interp-btn normal {{ $overall === 'normal' ? 'active' : '' }}" data-no-global-action>Normal</button>
                        <button type="button" class="interp-btn abnormal {{ $overall === 'abnormal' ? 'active' : '' }}" data-no-global-action>Abnormal</button>
                        <button type="button" class="interp-btn critical {{ $overall === 'critical' ? 'active' : '' }}" data-no-global-action>Critical</button>
                    </div>

                    <p class="lab-section-label">Doctor's Notes</p>
                    <div class="lab-notes-box">
                        @if($previewLabRequest->status === 'Released')
                            @if($overall === 'critical')
                                Critical value detected — requires immediate clinical correlation and repeat testing.
                            @elseif($overall === 'abnormal')
                                Some parameters outside reference range. Correlate clinically and consider follow-up.
                            @else
                                Patient is in good condition. No further action required.
                            @endif
                        @else
                            Result is {{ $previewLabRequest->status }}. Awaiting laboratory processing and verification.
                        @endif
                        <small style="display:block;margin-top:8px;color:var(--text-light);">Requested by {{ $previewLabRequest->requested_by ?? '—' }} • {{ $previewLabRequest->department ?? '—' }} • Priority: {{ $previewLabRequest->priority }}</small>
                    </div>

                    <div class="lab-signoff">
                        <div>
                            <p class="lab-signoff-label">Released By:</p>
                            <div class="lab-signoff-person">
                                <img src="https://ui-avatars.com/api/?name={{ urlencode($previewLabRequest->requested_by ?? 'Lab') }}&background=ECFDF5&color=0AA66A" alt="">
                                <div>
                                    <h6>{{ $previewLabRequest->requested_by ?? 'Lab Staff' }}</h6>
                                    <small>Medical Technologist</small>
                                </div>
                            </div>
                        </div>
                        <div>
                            <p class="lab-signoff-label">Verified By:</p>
                            <div class="lab-signoff-person">
                                <img src="https://ui-avatars.com/api/?name={{ urlencode($previewAdmission->attending_physician ?? $previewLabRequest->requested_by ?? 'Doctor') }}&background=ECFDF5&color=0AA66A" alt="">
                                <div>
                                    <h6>{{ $previewAdmission->attending_physician ?? $previewLabRequest->requested_by ?? '—' }}</h6>
                                    <small>Pathologist</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="lab-preview-actions no-print">
                        <a href="{{ route('emr.laboratory-results.show', $previewLabRequest) }}" class="btn-lab-secondary"><i class="fa-solid fa-eye"></i> View Detail</a>
                        <button class="btn-lab-secondary" data-print-target="#lab-preview-card" data-print-title="LABORATORY RESULT REPORT"><i class="fa-solid fa-print"></i> Print Report</button>
                    </div>
                @else
                    <div style="padding:32px;text-align:center;color:var(--text-light);">
                        <i class="fa-solid fa-flask" style="font-size:28px;margin-bottom:12px;display:block;"></i>
                        <p>No laboratory request to preview. Create a request or adjust filters.</p>
                        @canEdit('emr')
                            <button class="btn-primary-pill mt-3" data-bs-toggle="modal" data-bs-target="#addLabRequestModal"><i class="fa-solid fa-plus"></i> New Lab Request</button>
                        @endcanEdit
                    </div>
                @endif

            </div>

        </div>

    </div>

    <div class="analytics-card mb-4 no-print">
        <div class="analytics-header">
            <h4>Recent Laboratory Activities</h4>
            <a href="{{ route('admin.activity-logs') }}" class="card-link-more small-link">View All Activities</a>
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