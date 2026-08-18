@extends('layouts.app')

@section('title', 'Reports')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/reports.css') }}">
@endpush

@section('content')

    @php
        $reportIcon = static function ($category) {
            $c = Str::lower((string) $category);
            if (Str::contains($c, 'patient')) return ['fa-user-group', 'patient'];
            if (Str::contains($c, 'clinical')) return ['fa-notes-medical', 'clinical'];
            if (Str::contains($c, 'financial')) return ['fa-sack-dollar', 'financial'];
            if (Str::contains($c, 'operational')) return ['fa-gears', 'operational'];
            if (Str::contains($c, 'insurance')) return ['fa-shield-halved', 'insurance'];
            if (Str::contains($c, 'analytics')) return ['fa-chart-line', 'analytics'];
            return ['fa-file-lines', ''];
        };
    @endphp

    <div class="rp-header-row">
        <div>
            <div class="rp-title-row">
                <h1 class="rp-title">Reports</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Healthcare Analytics</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Reports</span>
            </p>
        </div>
    </div>

    <p class="rp-subtitle">Generate, view and export detailed reports and analytics across the hospital.</p>

    <div class="rp-filters">

        <div class="rp-filters-grid">

            <div class="rp-field">
                <label>Report Category</label>
                <select class="rp-select"><option>All Categories</option></select>
            </div>

            <div class="rp-field">
                <label>Report Type</label>
                <select class="rp-select"><option>All Types</option></select>
            </div>

            <div class="rp-field">
                <label>Department</label>
                <select class="rp-select"><option>All Departments</option></select>
            </div>

            <div class="rp-field">
                <label>Date Range</label>
                <button class="rp-date-btn"><span>May 01, 2026 - May 31, 2026</span><i class="fa-regular fa-calendar"></i></button>
            </div>

            <div class="rp-field">
                <label>Compare With (Optional)</label>
                <button class="rp-date-btn"><span>Apr 01, 2026 - Apr 30, 2026</span><i class="fa-solid fa-arrows-left-right"></i></button>
            </div>

            <div class="rp-field rp-filters-actions">
                <button class="btn-rp-outline"><i class="fa-solid fa-xmark"></i> Clear Filters</button>
                <button class="btn-rp-primary"><i class="fa-solid fa-plus"></i> Generate Custom Report</button>
            </div>

        </div>

    </div>

    <div class="rp-section-header">
        <h4>Quick Reports <span class="rp-section-sub"><i class="fa-solid fa-thumbtack"></i> Most used reports</span></h4>
        <a href="#" class="rp-link-more">View All Report Templates <i class="fa-solid fa-arrow-right"></i></a>
    </div>

    <div class="rp-quick-reports-grid">

        <div class="rp-quick-report-card pinned">
            <span class="rp-pinned-tag"><i class="fa-solid fa-thumbtack"></i> PINNED</span>
            <span class="rp-pin-toggle"><i class="fa-solid fa-star"></i></span>
            <div class="rp-quick-report-icon"><i class="fa-solid fa-brain"></i></div>
            <h5>Readmission Intelligence Report</h5>
            <p>AI-powered predictive readmission analysis, risk distribution, and intervention insights.</p>
            <button class="btn-rp-generate">Generate</button>
        </div>

        <div class="rp-quick-report-card">
            <span class="rp-pin-toggle"><i class="fa-regular fa-circle-question"></i></span>
            <div class="rp-quick-report-icon"><i class="fa-solid fa-bed"></i></div>
            <h5>Admission &amp; Discharge Report</h5>
            <p>Detailed report of admissions, discharges and length of stay.</p>
            <button class="btn-rp-generate">Generate</button>
        </div>

        <div class="rp-quick-report-card">
            <span class="rp-pin-toggle"><i class="fa-regular fa-circle-question"></i></span>
            <div class="rp-quick-report-icon"><i class="fa-solid fa-user-group"></i></div>
            <h5>Patient Summary Report</h5>
            <p>Overview of patient registration, demographics, and status.</p>
            <button class="btn-rp-generate">Generate</button>
        </div>

        <div class="rp-quick-report-card">
            <span class="rp-pin-toggle"><i class="fa-regular fa-circle-question"></i></span>
            <div class="rp-quick-report-icon"><i class="fa-solid fa-sack-dollar"></i></div>
            <h5>Financial Summary Report</h5>
            <p>Revenue, expenses, collections and financial performance.</p>
            <button class="btn-rp-generate">Generate</button>
        </div>

        <div class="rp-quick-report-card">
            <span class="rp-pin-toggle"><i class="fa-regular fa-circle-question"></i></span>
            <div class="rp-quick-report-icon"><i class="fa-solid fa-shield-halved"></i></div>
            <h5>Insurance Claims Report</h5>
            <p>Claims status, approvals, rejections and aging analysis.</p>
            <button class="btn-rp-generate">Generate</button>
        </div>

        <div class="rp-quick-report-card">
            <span class="rp-pin-toggle"><i class="fa-regular fa-circle-question"></i></span>
            <div class="rp-quick-report-icon"><i class="fa-solid fa-chart-column"></i></div>
            <h5>Department Performance Report</h5>
            <p>Operational KPIs and performance metrics by department.</p>
            <button class="btn-rp-generate">Generate</button>
        </div>

    </div>

    <div class="rp-main-grid">

        <div class="rp-left-col">

            <div class="rp-side-card">
                <h4>Report Categories</h4>
                <ul class="rp-category-list">
                    <li class="active"><span><i class="fa-regular fa-folder-open"></i> All Reports</span><strong>{{ $reports->count() }}</strong></li>
                    <li><span><i class="fa-solid fa-user-group"></i> Patient Reports</span><strong>12</strong></li>
                    <li><span><i class="fa-solid fa-notes-medical"></i> Clinical Reports</span><strong>10</strong></li>
                    <li><span><i class="fa-solid fa-sack-dollar"></i> Financial Reports</span><strong>10</strong></li>
                    <li><span><i class="fa-solid fa-gears"></i> Operational Reports</span><strong>9</strong></li>
                    <li><span><i class="fa-solid fa-shield-halved"></i> Insurance Reports</span><strong>6</strong></li>
                    <li><span><i class="fa-solid fa-chart-line"></i> Analytics Reports</span><strong>5</strong></li>
                </ul>
            </div>

            <div class="rp-side-card">
                <h4>Report Settings</h4>
                <ul class="rp-toggle-list">
                    <li><span>Include Charts &amp; Graphs</span><label class="rp-switch"><input type="checkbox" checked><span class="rp-slider"></span></label></li>
                    <li><span>Include Comparison Data</span><label class="rp-switch"><input type="checkbox" checked><span class="rp-slider"></span></label></li>
                    <li><span>Include Confidential Fields</span><label class="rp-switch"><input type="checkbox"><span class="rp-slider"></span></label></li>
                </ul>
            </div>

        </div>

        <div class="rp-right-col">

            <div class="rp-table-card">
                <div class="rp-table-header">
                    <h4>Generated Reports</h4>
                    <div class="rp-table-header-actions">
                        <div class="rp-search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" placeholder="Search reports..."></div>
                        <button class="btn-rp-outline small"><i class="fa-solid fa-filter"></i> Filter</button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="rp-table">
                        <thead>
                            <tr><th></th><th>Report Name</th><th>Category</th><th>Generated By</th><th>Date Generated</th><th>Date Range</th><th>Format</th><th>Size</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($reports as $report)
                                @php($icon = $reportIcon($report->category))
                                <tr>
                                    <td><span class="rp-row-icon"><i class="fa-solid {{ $icon[0] }}"></i></span></td>
                                    <td><span class="rp-report-name">{{ $report->report_name }}</span></td>
                                    <td><span class="rp-cat-tag {{ $icon[1] }}">{{ $report->category }}</span></td>
                                    <td>{{ $report->generated_by }}</td>
                                    <td>{{ $report->generated_at ? $report->generated_at->format('M d, Y h:i A') : '--' }}</td>
                                    <td>{{ $report->date_range }}</td>
                                    <td><span class="rp-format-tag {{ Str::lower($report->format) }}">{{ $report->format }}</span></td>
                                    <td>{{ $report->size }}</td>
                                    <td><div class="rp-row-actions"><button title="Download"><i class="fa-solid fa-download"></i></button><button title="More"><i class="fa-solid fa-ellipsis-vertical"></i></button></div></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center">No generated reports found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rp-bottom-row">

                <div class="rp-side-card">
                    <h4>Scheduled Reports</h4>
                    <div class="table-responsive">
                        <table class="rp-schedule-table">
                            <thead><tr><th></th><th>Report Name</th><th>Frequency</th><th>Next Run</th><th>Status</th><th>Actions</th></tr></thead>
                            <tbody>
                                <tr><td><i class="fa-regular fa-circle"></i></td><td>Daily Readmission Risk Report</td><td>Daily at 08:00 AM</td><td>Jun 01, 2026 08:00 AM</td><td><span class="rp-status-pill active">Active</span></td><td><div class="rp-row-actions"><button><i class="fa-regular fa-pen-to-square"></i></button><button><i class="fa-solid fa-ellipsis-vertical"></i></button></div></td></tr>
                                <tr><td><i class="fa-regular fa-circle"></i></td><td>Weekly Financial Summary</td><td>Weekly on Mon at 09:00 AM</td><td>Jun 02, 2026 09:00 AM</td><td><span class="rp-status-pill active">Active</span></td><td><div class="rp-row-actions"><button><i class="fa-regular fa-pen-to-square"></i></button><button><i class="fa-solid fa-ellipsis-vertical"></i></button></div></td></tr>
                                <tr><td><i class="fa-regular fa-circle"></i></td><td>Monthly Executive Report</td><td>Monthly on 1st at 10:00 AM</td><td>Jun 01, 2026 10:00 AM</td><td><span class="rp-status-pill active">Active</span></td><td><div class="rp-row-actions"><button><i class="fa-regular fa-pen-to-square"></i></button><button><i class="fa-solid fa-ellipsis-vertical"></i></button></div></td></tr>
                                <tr><td><i class="fa-regular fa-circle"></i></td><td>Quarterly Department Review</td><td>Quarterly</td><td>Jul 01, 2026 10:00 AM</td><td><span class="rp-status-pill active">Active</span></td><td><div class="rp-row-actions"><button><i class="fa-regular fa-pen-to-square"></i></button><button><i class="fa-solid fa-ellipsis-vertical"></i></button></div></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <a href="#" class="rp-link-more">View All Scheduled Reports <i class="fa-solid fa-arrow-right"></i></a>
                </div>

                <div class="rp-side-card">
                    <h4>Recent Report Activity</h4>
                    <ul class="rp-activity-list">
                        <li><span class="dot"></span><div><p>Administrator generated Financial Performance Report</p><span>May 31, 2026 01:35 PM</span></div></li>
                        <li><span class="dot"></span><div><p>Dr. Maria Santos generated Readmission Intelligence Report</p><span>May 31, 2026 02:20 PM</span></div></li>
                        <li><span class="dot"></span><div><p>Finance Officer generated Insurance Claims Summary</p><span>May 31, 2026 11:45 AM</span></div></li>
                        <li><span class="dot"></span><div><p>Administrator generated Executive Dashboard Summary</p><span>May 31, 2026 02:15 PM</span></div></li>
                        <li><span class="dot"></span><div><p>Dr. Jose Tan generated High Risk Patients List</p><span>May 31, 2026 10:50 AM</span></div></li>
                    </ul>
                    <a href="#" class="rp-link-more">View All Activity Logs <i class="fa-solid fa-arrow-right"></i></a>
                </div>

            </div>

        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/reports.js') }}"></script>
@endpush