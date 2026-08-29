@extends('layouts.app')

@section('title', 'Activity Logs')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/activity-logs.css') }}">
@endpush

@section('content')

    <div class="al-header-row">
        <div>
            <div class="al-title-row">
                <h1 class="al-title">Activity Logs</h1>
                <span class="al-verified-badge"><i class="fa-solid fa-shield-halved"></i></span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Administration</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Activity Logs</span>
            </p>
        </div>

        <div class="al-header-actions">
            <span class="al-date-range"><i class="fa-regular fa-calendar"></i> {{ now()->startOfMonth()->format('M d, Y') }} &ndash; {{ now()->endOfMonth()->format('M d, Y') }}</span>
            <span class="al-live-badge"><span class="dot"></span> Real-time</span>
            <button class="btn-al-outline"><i class="fa-solid fa-download"></i> Export Logs</button>
        </div>
    </div>

    <p class="al-subtitle">Monitor and review all system activities, changes, and security events across the HIMS.</p>

    <form id="al-filter-form" class="al-filters" method="GET" action="{{ route('admin.activity-logs') }}" data-ajax-url="{{ route('admin.activity-logs.data') }}">
        <div class="al-filters-grid">
            <div class="al-field">
                <label>Keyword</label>
                <div class="al-input-icon"><i class="fa-solid fa-magnifying-glass"></i><input type="text" name="search" placeholder="Search user, action, module..." value="{{ request('search') }}"></div>
            </div>
            <div class="al-field">
                <label>User</label>
                <select class="al-select" name="user">
                    <option value="">All Users</option>
                    @foreach ($filterOptions['users'] as $u)
                        <option {{ request('user') === $u ? 'selected' : '' }}>{{ $u }}</option>
                    @endforeach
                </select>
            </div>
            <div class="al-field">
                <label>Module</label>
                <select class="al-select" name="module">
                    <option value="">All Modules</option>
                    @foreach ($filterOptions['modules'] as $m)
                        <option {{ request('module') === $m ? 'selected' : '' }}>{{ $m }}</option>
                    @endforeach
                </select>
            </div>
            <div class="al-field">
                <label>Action</label>
                <select class="al-select" name="action">
                    <option value="">All Actions</option>
                    @foreach ($filterOptions['actions'] as $a)
                        <option {{ request('action') === $a ? 'selected' : '' }}>{{ $a }}</option>
                    @endforeach
                </select>
            </div>
            <div class="al-field">
                <label>Severity</label>
                <select class="al-select" name="severity">
                    <option value="">All Severity</option>
                    @foreach ($filterOptions['severities'] as $s)
                        <option {{ request('severity') === $s ? 'selected' : '' }}>{{ $s }}</option>
                    @endforeach
                </select>
            </div>
            <div class="al-field">
                <label>Status</label>
                <select class="al-select" name="status">
                    <option value="">All Status</option>
                    @foreach ($filterOptions['statuses'] as $st)
                        <option {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                    @endforeach
                </select>
            </div>
            <div class="al-field">
                <label>From</label>
                <input type="date" class="al-select" name="date_from" value="{{ request('date_from') }}">
            </div>
            <div class="al-field">
                <label>To</label>
                <input type="date" class="al-select" name="date_to" value="{{ request('date_to') }}">
            </div>
        </div>
        <div class="al-filters-actions" style="margin-top:12px; display:flex; gap:8px;">
            <button type="submit" class="btn-al-outline"><i class="fa-solid fa-filter"></i> Apply Filters</button>
            <a href="{{ route('admin.activity-logs') }}" class="btn-al-outline"><i class="fa-solid fa-xmark"></i> Clear</a>
        </div>
    </form>

    <div class="al-kpi-strip">

        <div class="al-kpi-card">
            <div class="al-kpi-icon green"><i class="fa-regular fa-pen-to-square"></i></div>
            <p class="al-kpi-label">Total Activities</p>
            <h3 class="al-kpi-value">{{ number_format($stats['total_activities']) }}</h3>
            @php $d = $deltas['total_activities'] ?? 0; @endphp
            <div class="al-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkTotalActivities"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon blue"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="al-kpi-label">Successful Activities</p>
            <h3 class="al-kpi-value">{{ number_format($stats['successful']) }}</h3>
            @php $d = $deltas['successful'] ?? 0; @endphp
            <div class="al-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkSuccessful"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon orange"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <p class="al-kpi-label">Warning Activities</p>
            <h3 class="al-kpi-value">{{ number_format($stats['warning']) }}</h3>
            @php $d = $deltas['warning'] ?? 0; @endphp
            <div class="al-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkWarning"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon pink"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <p class="al-kpi-label">Critical Activities</p>
            <h3 class="al-kpi-value">{{ number_format($stats['critical']) }}</h3>
            @php $d = $deltas['critical'] ?? 0; @endphp
            <div class="al-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkCritical"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon violet"><i class="fa-solid fa-users"></i></div>
            <p class="al-kpi-label">Unique Users</p>
            <h3 class="al-kpi-value">{{ number_format($stats['unique_users']) }}</h3>
            @php $d = $deltas['unique_users'] ?? 0; @endphp
            <div class="al-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkUniqueUsers"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon teal"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="al-kpi-label">Failed Attempts</p>
            <h3 class="al-kpi-value">{{ number_format($stats['failed_attempts']) }}</h3>
            @php $d = $deltas['failed_attempts'] ?? 0; @endphp
            <div class="al-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkFailedAttempts"></canvas></div>
        </div>

    </div>

    <div class="al-main-grid">

        <div class="al-table-card">
            <div class="al-table-header">
                <h4>Activity Log Records</h4>
                <div class="al-show-entries">
                    <span>Show</span>
                    <select class="al-select small" id="al-per-page">
                        <option value="10" {{ request('per_page', 15) == 10 ? 'selected' : '' }}>10</option>
                        <option value="15" {{ request('per_page', 15) == 15 ? 'selected' : '' }}>15</option>
                        <option value="25" {{ request('per_page', 15) == 25 ? 'selected' : '' }}>25</option>
                        <option value="50" {{ request('per_page', 15) == 50 ? 'selected' : '' }}>50</option>
                    </select>
                    <span>entries</span>
                    <button class="al-refresh-btn" id="al-refresh"><i class="fa-solid fa-rotate"></i></button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="al-table">
                    <thead><tr><th>Time &amp; Date <i class="fa-solid fa-sort"></i></th><th>User</th><th>Action</th><th>Module</th><th>Details</th><th>IP Address</th><th>Device / Browser</th><th>Severity</th><th>Status</th></tr></thead>
                    <tbody id="al-table-body">
                        @include('pages.admin.activity-logs-table', ['logs' => $logs])
                    </tbody>
                </table>
            </div>

            <div class="al-table-footer" id="al-pagination-footer">
                @include('pages.admin.activity-logs-pagination', ['logs' => $logs])
            </div>
        </div>

        <div class="al-sidebar">

            <div class="al-side-card">
                <h4>Activity Overview <span class="sub">(by Severity)</span></h4>
                <div class="al-donut-wrap">
                    <canvas id="activityOverviewDonut"></canvas>
                    <div class="al-donut-center"><strong>{{ number_format($stats['total_activities']) }}</strong><p>Total</p></div>
                </div>
                <ul class="al-mini-legend">
                    <li><span class="lbl"><span class="dot" style="background:var(--info);"></span>Info</span><strong>{{ number_format($stats['successful']) }} ({{ $stats['total_activities'] > 0 ? number_format(($stats['successful'] / $stats['total_activities']) * 100, 1) : 0 }}%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>Warning</span><strong>{{ number_format($stats['warning']) }} ({{ $stats['total_activities'] > 0 ? number_format(($stats['warning'] / $stats['total_activities']) * 100, 1) : 0 }}%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:var(--danger-red);"></span>Critical</span><strong>{{ number_format($stats['critical']) }} ({{ $stats['total_activities'] > 0 ? number_format(($stats['critical'] / $stats['total_activities']) * 100, 1) : 0 }}%)</strong></li>
                </ul>
            </div>

            <div class="al-side-card">
                <div class="al-side-card-header-row"><h4 style="margin-bottom:0;">Recent Critical Activities</h4><a href="{{ route('admin.activity-logs') }}" class="al-link-more">View All</a></div>
                <ul class="al-critical-list">
                    @foreach($criticalActivities as $activity)
                    <li class="cd-activity-item">
                        <span class="cd-activity-dot red"></span>
                        <div>
                            <p>{{ $activity->action }}</p>
                            <span>{{ $activity->logged_at->timezone('Asia/Manila')->format('M d h:i A') }}</span>
                        </div>
                    </li>
                    @endforeach
                </ul>
            </div>

            <div class="al-side-card">
                <div class="al-side-card-header-row"><h4 style="margin-bottom:0;">Top User Activity <span class="sub">(This Month)</span></h4><a href="{{ route('admin.activity-logs') }}" class="al-link-more">View All</a></div>
                <ul class="al-bar-list">
                    @php $maxCount = $topUsers instanceof \Illuminate\Support\Collection ? ($topUsers->isNotEmpty() ? $topUsers->max() : 1) : (count($topUsers) > 0 ? max($topUsers) : 1); @endphp
                    @foreach($topUsers as $user => $count)
                    <li class="al-bar-row"><span class="al-bar-label">{{ $user }}</span><div class="al-bar-track"><span class="al-bar-fill" style="width:{{ $maxCount > 0 ? ($count / $maxCount * 100) : 0 }}%;"></span></div><span class="al-bar-amount">{{ number_format($count) }}</span></li>
                    @endforeach
                </ul>
            </div>

            <div class="al-side-card">
                <h4>Log Categories</h4>
                <ul class="al-category-list">
                    @foreach($logCategories as $cat)
                    <li><span class="name">{{ $cat->module }}</span><span class="count">{{ number_format($cat->cnt) }}</span></li>
                    @endforeach
                </ul>
            </div>

            <div class="al-side-card">
                <h4>Export &amp; Archive</h4>
                <div class="al-export-grid">
                    <button class="al-export-btn"><i class="fa-solid fa-download"></i><strong>Export Logs</strong><span>Export filtered logs in CSV, Excel or PDF</span></button>
                </div>
            </div>

        </div>

    </div>

    <div class="al-details-card">
        <div class="al-details-header">
            <span class="al-log-icon info"><i class="fa-regular fa-pen-to-square"></i></span>
            <div><strong>Updated Patient Record</strong><span class="al-severity-pill info">Info</span></div>
        </div>
        <p class="al-details-sub">User updated patient demographic information.</p>

        <div class="al-details-grid">
            <div><p>User</p><strong>Maria Santos</strong></div>
            <div><p>Role</p><strong>Hospital Administrator</strong></div>
            <div><p>Module</p><strong>Electronic Medical Records</strong></div>
            <div><p>Time &amp; Date</p><strong>May 31, 2026 02:15 PM (2 minutes ago)</strong></div>
        </div>

        <p class="al-additional-title">Additional Information</p>
        <div class="al-details-grid">
            <div><p>Patient ID</p><strong>P-2026-00125</strong></div>
            <div><p>Record Type</p><strong>Demographics</strong></div>
            <div><p>Changes Made</p><strong>Address, Phone Number, Emergency Contact</strong></div>
            <div><p>Device / Browser</p><strong>Chrome 125.0 on Windows 11</strong></div>
            <div><p>Location</p><strong>Manila, Philippines</strong></div>
            <div><p>Session ID</p><strong>sess_20260531_021512_7f8d2</strong></div>
            <div><p>IP Address</p><strong>192.168.1.45</strong></div>
            <div><p>Status</p><span class="al-status-pill success">Success</span></div>
        </div>
    </div>

    <div class="al-footer-bar">
        <span>Last Updated: {{ now()->format('M d, Y h:i A') }}</span>
        <span>All times are in Asia/Manila (GMT+8)</span>
        <span class="right">Logs are retained for 365 days as per hospital policy.</span>
    </div>

@endsection

@push('scripts')
    <script>
        window.alChartData = {
            labels: @json($chartLabels ?? []),
            total: @json($chartTotal ?? []),
            successful: @json($chartSuccessful ?? []),
            warning: @json($chartWarning ?? []),
            critical: @json($chartCritical ?? []),
            uniqueUsers: @json($chartUniqueUsers ?? []),
            failed: @json($chartFailed ?? [])
        };
        window.alSeverityData = @json($severityPercentages ?? []);
        window.alTopUsers = @json($topUsers ?? []);
        window.alLogCategories = @json($logCategories ?? []);
        window.alCriticalActivities = @json($criticalActivities ?? []);
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/activity-logs.js') }}"></script>
@endpush
