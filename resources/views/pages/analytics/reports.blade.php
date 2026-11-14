@extends('layouts.app')

@section('title', 'Reports')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/reports.css') }}">
    <style>
        .rp-generating { opacity: 0.6; pointer-events: none; }
           /* A report with no artifact yet: clicking regenerates and downloads it,
              so the affordance is dashed rather than plain, and the title says so. */
           .rp-download-pending { opacity: .65; border-bottom: 1px dashed currentColor; }
        .rp-schedule-actions { display: flex; gap: 6px; }
        .rp-schedule-actions button, .rp-schedule-actions a { background: none; border: 1px solid var(--border-color, #e5e7eb); border-radius: 6px; padding: 4px 8px; cursor: pointer; font-size: 12px; color: var(--text-secondary); transition: all 0.15s; }
        .rp-schedule-actions button:hover, .rp-schedule-actions a:hover { background: var(--bg-secondary, #f8fafc); border-color: var(--text-secondary); }
        .rp-schedule-actions .danger:hover { color: #dc2626; border-color: #dc2626; }
        .rp-schedule-actions .toggle-active { color: #16a34a; border-color: #16a34a; }
        .modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.4); z-index: 1000; justify-content: center; align-items: center; }
        .modal-overlay.active { display: flex; }
        .modal-box { background: #fff; border-radius: 12px; padding: 24px; width: 100%; max-width: 480px; box-shadow: 0 20px 60px rgba(0,0,0,0.15); }
        .modal-box h3 { margin: 0 0 16px; font-size: 16px; font-weight: 600; }
        .modal-box label { display: block; font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 4px; text-transform: uppercase; letter-spacing: 0.5px; }
        .modal-box input, .modal-box select { width: 100%; padding: 8px 12px; border: 1px solid var(--border-color, #e5e7eb); border-radius: 8px; font-size: 13px; margin-bottom: 12px; }
        .modal-box .modal-actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 8px; }
        .modal-box .btn-modal { padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 500; cursor: pointer; border: 1px solid var(--border-color, #e5e7eb); background: #fff; }
        .modal-box .btn-modal.primary { background: var(--primary-color, #2563eb); color: #fff; border-color: var(--primary-color, #2563eb); }
        .rp-quick-report-card { cursor: pointer; transition: transform 0.15s, box-shadow 0.15s; }
        .rp-quick-report-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
    </style>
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
                <select class="rp-select" id="rpFilterCategory">
                    <option value="">All Categories</option>
                    <option value="Patient">Patient Reports</option>
                    <option value="Clinical">Clinical Reports</option>
                    <option value="Financial">Financial Reports</option>
                    <option value="Operational">Operational Reports</option>
                    <option value="Insurance">Insurance Reports</option>
                    <option value="Analytics">Analytics Reports</option>
                </select>
            </div>
            <div class="rp-field">
                {{-- Both filters are read by reports.js. They were previously
                     decorative: the selects had no name and nothing ever looked
                     at them, so choosing one appeared to do nothing. --}}
                <label for="rpFilterType">Report Type</label>
                <select class="rp-select" id="rpFilterType">
                    <option value="">All Types</option>
                    <option value="PDF">PDF</option>
                    <option value="CSV">CSV / Excel</option>
                </select>
            </div>
            <div class="rp-field rp-filters-actions">
                <button class="btn-rp-outline" id="rpClearFilters" data-no-global-action><i class="fa-solid fa-xmark"></i> Clear Filters</button>
            </div>
        </div>
    </div>

    <div class="rp-section-header">
        <h4>Quick Reports <span class="rp-section-sub"><i class="fa-solid fa-thumbtack"></i> Most used reports</span></h4>
    </div>

    @canEdit('analytics')
        <div class="rp-quick-reports-grid">
        <div class="rp-quick-report-card pinned" data-report-name="Readmission Intelligence Report" data-category="Analytics">
            <span class="rp-pinned-tag"><i class="fa-solid fa-thumbtack"></i> PINNED</span>
            <div class="rp-quick-report-icon"><i class="fa-solid fa-brain"></i></div>
            <h5>Readmission Intelligence Report</h5>
            <p>AI-powered predictive readmission analysis, risk distribution, and intervention insights.</p>
        </div>
        <div class="rp-quick-report-card" data-report-name="Admission & Discharge Report" data-category="Clinical">
            <div class="rp-quick-report-icon"><i class="fa-solid fa-bed"></i></div>
            <h5>Admission &amp; Discharge Report</h5>
            <p>Detailed report of admissions, discharges and length of stay.</p>
        </div>
        <div class="rp-quick-report-card" data-report-name="Patient Summary Report" data-category="Patient">
            <div class="rp-quick-report-icon"><i class="fa-solid fa-user-group"></i></div>
            <h5>Patient Summary Report</h5>
            <p>Overview of patient registration, demographics, and status.</p>
        </div>
        <div class="rp-quick-report-card" data-report-name="Financial Summary Report" data-category="Financial">
            <div class="rp-quick-report-icon"><i class="fa-solid fa-sack-dollar"></i></div>
            <h5>Financial Summary Report</h5>
            <p>Revenue, collections and receivables performance.</p>
        </div>
        <div class="rp-quick-report-card" data-report-name="Insurance Claims Report" data-category="Insurance">
            <div class="rp-quick-report-icon"><i class="fa-solid fa-shield-halved"></i></div>
            <h5>Insurance Claims Report</h5>
            <p>Claims status, approvals, rejections and aging analysis.</p>
        </div>
        <div class="rp-quick-report-card" data-report-name="Department Performance Report" data-category="Operational">
            <div class="rp-quick-report-icon"><i class="fa-solid fa-chart-column"></i></div>
            <h5>Department Performance Report</h5>
            <p>Operational KPIs and performance metrics by department.</p>
        </div>
    </div>
    @endcanEdit

    <div class="rp-main-grid">
        <div class="rp-left-col">
            <div class="rp-side-card">
                <h4>Report Categories</h4>
                <ul class="rp-category-list">
                    <li class="active" data-filter=""><span><i class="fa-regular fa-folder-open"></i> All Reports</span><strong>{{ number_format($reportsTotal) }}</strong></li>
                    <li data-filter="Patient"><span><i class="fa-solid fa-user-group"></i> Patient Reports</span><strong>{{ number_format($categoryCounts['Patient'] ?? 0) }}</strong></li>
                    <li data-filter="Clinical"><span><i class="fa-solid fa-notes-medical"></i> Clinical Reports</span><strong>{{ number_format($categoryCounts['Clinical'] ?? 0) }}</strong></li>
                    <li data-filter="Financial"><span><i class="fa-solid fa-sack-dollar"></i> Financial Reports</span><strong>{{ number_format($categoryCounts['Financial'] ?? 0) }}</strong></li>
                    <li data-filter="Operational"><span><i class="fa-solid fa-gears"></i> Operational Reports</span><strong>{{ number_format($categoryCounts['Operational'] ?? 0) }}</strong></li>
                    <li data-filter="Insurance"><span><i class="fa-solid fa-shield-halved"></i> Insurance Reports</span><strong>{{ number_format($categoryCounts['Insurance'] ?? 0) }}</strong></li>
                    <li data-filter="Analytics"><span><i class="fa-solid fa-chart-line"></i> Analytics Reports</span><strong>{{ number_format($categoryCounts['Analytics'] ?? 0) }}</strong></li>
                </ul>
            </div>
        </div>

        <div class="rp-right-col">
            <div class="rp-table-card">
                <div class="rp-table-header">
                    <h4>Generated Reports</h4>
                    <div class="rp-table-header-actions">
                        <div class="rp-search-box"><i class="fa-solid fa-magnifying-glass"></i><input type="text" placeholder="Search reports..." id="rpSearchBox" value="{{ $search }}" autocomplete="off"></div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="rp-table">
                        <thead>
                            <tr><th></th><th>Report Name</th><th>Category</th><th>Generated By</th><th>Date Generated</th><th>Date Range</th><th>Format</th><th>Size</th><th>Actions</th></tr>
                        </thead>
                        <tbody id="rpReportsBody">
                            @forelse ($reports as $report)
                                @php($icon = $reportIcon($report->category))
                                <tr data-category="{{ $report->category }}" data-format="{{ Str::upper($report->format) }}" data-name="{{ Str::lower($report->report_name) }}">
                                    <td><span class="rp-row-icon"><i class="fa-solid {{ $icon[0] }}"></i></span></td>
                                    <td><span class="rp-report-name">{{ $report->report_name }}</span></td>
                                    <td><span class="rp-cat-tag {{ $icon[1] }}">{{ $report->category }}</span></td>
                                    <td>{{ $report->generated_by }}</td>
                                    <td>{{ $report->generated_at ? $report->generated_at->format('M d, Y h:i A') : '--' }}</td>
                                    <td>{{ $report->resolvedPeriod() }}</td>
                                    <td><span class="rp-format-tag {{ Str::lower($report->format) }}">{{ $report->format }}</span></td>
                                    <td>{{ $report->humanSize() }}</td>
                                    {{-- A report with no artifact yet has nothing to download; the
                                         download action regenerates it on demand, so the link is
                                         honest about which of the two it is about to do. --}}
                                    <td>
                                        <div class="rp-row-actions">
                                            <button type="button" data-download-url="{{ route('analytics.reports.download', $report) }}" data-report-name="{{ $report->report_name }}" data-no-global-action
                                               title="{{ $report->hasArtifact() ? 'Download '.$report->format : 'Generate and download '.$report->format }}"
                                               class="rp-download-btn{{ $report->hasArtifact() ? '' : ' rp-download-pending' }}">
                                                <i class="fa-solid fa-download"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center">No generated reports found.</td>
                                </tr>
                            @endforelse
                            {{-- Shown by reports.js when the active filters exclude
                                 every row, so an empty result reads as "nothing
                                 matched" rather than "there are no reports". --}}
                            <tr id="rpNoMatches" style="display:none">
                                <td colspan="9" class="text-center">No reports match the current filters.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                @include('pages.analytics.partials.pagination-footer', ['paginator' => $reports])
            </div>

            <div class="rp-bottom-row">
                <div class="rp-side-card" style="flex:1;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                        <h4 style="margin:0;">Scheduled Reports</h4>
                        @canEdit('analytics')
                            <button class="btn-rp-outline small" id="rpAddScheduleBtn"><i class="fa-solid fa-plus"></i> Schedule</button>
                        @endcanEdit
                    </div>
                    <div class="table-responsive">
                        <table class="rp-schedule-table">
                            <thead><tr><th></th><th>Report</th><th>Frequency</th><th>Next Run</th><th>Last Run</th><th>Status</th><th>Actions</th></tr></thead>
                            <tbody id="rpScheduleBody">
                                @forelse ($scheduledReports as $schedule)
                                    <tr data-schedule-id="{{ $schedule->id }}">
                                        <td><i class="fa-regular fa-circle"></i></td>
                                        <td>
                                            {{ $schedule->report_name }}
                                            {{-- What this schedule actually produces. Without it the
                                                 row only said "Monthly Financial Summary" on a
                                                 weekly cadence, with no indication of the content. --}}
                                            <div style="font-size:11px;color:var(--text-secondary)">
                                                {{ $schedule->category ?: 'Analytics' }} &bull; {{ $schedule->format ?: 'PDF' }}
                                            </div>
                                        </td>
                                        <td>{{ $schedule->frequency }}</td>
                                        <td>
                                            {{ $schedule->next_run ? $schedule->next_run->format('M d, Y') : '--' }}
                                            @if ($schedule->isDue() && $schedule->isActive())
                                                <div style="font-size:11px;color:#b45309"><i class="fa-solid fa-clock"></i> due now</div>
                                            @endif
                                        </td>
                                        {{-- last_run is what turns "Active" into a claim you can check.
                                             It was not stored before, so a schedule could not be
                                             distinguished from one that had never produced anything. --}}
                                        <td>
                                            @if ($schedule->last_run)
                                                {{ $schedule->last_run->format('M d, Y H:i') }}
                                            @else
                                                <span style="color:var(--text-secondary)">Never</span>
                                            @endif
                                            @if ($schedule->last_error)
                                                <div style="font-size:11px;color:#dc2626" title="{{ $schedule->last_error }}">
                                                    <i class="fa-solid fa-triangle-exclamation"></i> {{ \Illuminate\Support\Str::limit($schedule->last_error, 40) }}
                                                </div>
                                            @endif
                                        </td>
                                        <td><span class="rp-status-pill {{ Str::lower($schedule->status) }}">{{ $schedule->status }}</span></td>
                                        <td>
                                            @canEdit('analytics')
                                                <div class="rp-schedule-actions">
                                                    <button class="rp-schedule-toggle" data-id="{{ $schedule->id }}" data-no-global-action title="{{ $schedule->status === 'Active' ? 'Pause' : 'Resume' }}">
                                                        <i class="fa-solid {{ $schedule->status === 'Active' ? 'fa-pause' : 'fa-play' }}"></i>
                                                    </button>
                                                    <button class="rp-schedule-delete danger" data-id="{{ $schedule->id }}" data-no-global-action title="Archive">
                                                        <i class="fa-solid fa-box-archive"></i>
                                                    </button>
                                                </div>
                                            @endcanEdit
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center">No scheduled reports.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @include('pages.analytics.partials.pagination-footer', ['paginator' => $scheduledReports])
                </div>

                <div class="rp-side-card" style="flex:1;">
                    <h4>Recent Report Activity</h4>
                    <ul class="rp-activity-list" id="rpActivityList">
                        @forelse ($recentReports as $report)
                            <li>
                                <span class="dot"></span>
                                <div>
                                    <p>{{ $report->generated_by }} generated {{ $report->report_name }}</p>
                                    <span>{{ $report->generated_at ? $report->generated_at->format('M d, Y h:i A') : '--' }}</span>
                                </div>
                            </li>
                        @empty
                            <li><span class="dot"></span><div><p>No recent activity.</p></div></li>
                        @endforelse
                    </ul>
                    @if (auth()->user()->canAccessModule('admin'))
                        <a href="{{ route('admin.activity-logs') }}" class="rp-link-more">View All Activity Logs <i class="fa-solid fa-arrow-right"></i></a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Schedule Report Modal -->
    @canEdit('analytics')
        <div class="modal-overlay" id="rpScheduleModal">
        <div class="modal-box">
            <h3>Schedule Report</h3>
            <form id="rpScheduleForm">
<label>Report Name</label>
                   <input type="text" name="report_name" required placeholder="e.g. Weekly Financial Summary">
                   {{-- Category and format decide what the scheduler actually builds.
                        Without them the form only recorded a name and a cadence. --}}
                   <label>Report Category</label>
                   <select name="category" required>
                       <option value="Patient">Patient Reports</option>
                       <option value="Financial" selected>Financial Reports</option>
                       <option value="Operational">Operational Reports</option>
                       <option value="Insurance">Insurance Reports</option>
                       <option value="Analytics">Analytics / Summary</option>
                   </select>
                   <label>Output Format</label>
                   <select name="format" required>
                       <option value="PDF" selected>PDF</option>
                       <option value="CSV">CSV</option>
                   </select>
                   <label>Frequency</label>
                <select name="frequency" required>
                    <option value="Daily">Daily</option>
                    <option value="Weekly">Weekly</option>
                    <option value="Monthly" selected>Monthly</option>
                    <option value="Quarterly">Quarterly</option>
                </select>
                <div class="modal-actions">
                    <button type="button" class="btn-modal" id="rpScheduleCancel">Cancel</button>
                    <button type="submit" class="btn-modal primary" data-no-global-action>Schedule</button>
                </div>
            </form>
        </div>
    @endcanEdit
    </div>

    <!-- Generate Report password gate: producing a report extracts hospital
         data into a portable file, so the operator re-enters their own login
         password (never a shared secret). Filled and submitted by reports.js. -->
    @canEdit('analytics')
        <div class="modal-overlay" id="rpGeneratePasswordModal">
        <div class="modal-box">
            <h3>Generate Report</h3>
            <p id="rpGeneratePasswordText" style="font-size:13px;color:var(--text-secondary);margin-bottom:12px;"></p>
            <form id="rpGeneratePasswordForm">
                <label>Your password <span class="text-danger">*</span></label>
                <input type="password" name="password" id="rpGeneratePasswordInput" autocomplete="current-password" required placeholder="Enter your login password">
                <p id="rpGeneratePasswordError" style="display:none;font-size:12.5px;color:#b91c1c;margin-bottom:12px;"></p>
                <div class="modal-actions">
                    <button type="button" class="btn-modal" id="rpGeneratePasswordCancel">Cancel</button>
                    <button type="submit" class="btn-modal primary" data-no-global-action>Generate report</button>
                </div>
            </form>
        </div>
        </div>
    @endcanEdit

    <!-- Download password gate: taking a report file out needs the same
         re-authentication. Open to every analytics role that may download. -->
    <div class="modal-overlay" id="rpDownloadPasswordModal">
    <div class="modal-box">
        <h3>Download Report</h3>
        <p id="rpDownloadPasswordText" style="font-size:13px;color:var(--text-secondary);margin-bottom:12px;"></p>
        <form id="rpDownloadPasswordForm">
            <label>Your password <span class="text-danger">*</span></label>
            <input type="password" name="password" id="rpDownloadPasswordInput" autocomplete="current-password" required placeholder="Enter your login password">
            <p id="rpDownloadPasswordError" style="display:none;font-size:12.5px;color:#b91c1c;margin-bottom:12px;"></p>
            <div class="modal-actions">
                <button type="button" class="btn-modal" id="rpDownloadPasswordCancel">Cancel</button>
                {{-- data-no-global-action: the global click fallback in app.js used
                     to see the label "Download", find no data-export-url, and open
                     the browser print dialog on top of the real fetch download. --}}
                <button type="submit" class="btn-modal primary" data-no-global-action>Download</button>
            </div>
        </form>
    </div>
    </div>

@endsection

@push('scripts')
    <script>
        window.reportsRoutes = {
            generate: '{{ route("analytics.reports.generate") }}',
            scheduleStore: '{{ route("analytics.reports.schedule.store") }}',
            csrfToken: '{{ csrf_token() }}'
        };
        window.reportsUrls = {
            scheduleBase: '{{ url("analytics/reports/schedule") }}'
        };
    </script>
    <script src="{{ vasset('assets/js/reports.js') }}"></script>
@endpush
