@extends('layouts.app')

@section('title', 'Activity Logs')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/activity-logs.css') }}">
@endpush

@section('content')

    @php
        $moduleClasses = [
            'Electronic Medical Records' => 'emr',
            'Billing & Discharge' => 'billing',
            'Insurance Claims' => 'insurance',
            'Healthcare Analytics' => 'analytics',
            'Authentication' => 'auth',
            'Administration' => 'admin',
        ];
        $severityClasses = [
            'Info' => 'info',
            'Warning' => 'warning',
            'Critical' => 'critical',
        ];
    @endphp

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
            <span class="al-date-range"><i class="fa-regular fa-calendar"></i> May 01, 2026 &ndash; May 31, 2026</span>
            <span class="al-live-badge"><span class="dot"></span> Real-time</span>
            <button class="btn-al-outline"><i class="fa-solid fa-download"></i> Export Logs</button>
        </div>
    </div>

    <p class="al-subtitle">Monitor and review all system activities, changes, and security events across the HIMS.</p>

    <div class="al-filters">
        <div class="al-filters-grid">
            <div class="al-field">
                <label>Keyword</label>
                <div class="al-input-icon"><i class="fa-solid fa-magnifying-glass"></i><input type="text" placeholder="Search user, action, module..."></div>
            </div>
            <div class="al-field"><label>User</label><select class="al-select"><option>All Users</option></select></div>
            <div class="al-field"><label>Module</label><select class="al-select"><option>All Modules</option></select></div>
            <div class="al-field"><label>Action</label><select class="al-select"><option>All Actions</option></select></div>
            <div class="al-field"><label>Severity</label><select class="al-select"><option>All Severity</option></select></div>
            <div class="al-field"><label>Status</label><select class="al-select"><option>All Status</option></select></div>
        </div>
    </div>

    <div class="al-kpi-strip">

        <div class="al-kpi-card">
            <div class="al-kpi-icon green"><i class="fa-regular fa-pen-to-square"></i></div>
            <p class="al-kpi-label">Total Activities</p>
            <h3 class="al-kpi-value">{{ number_format($stats['total_activities']) }}</h3>
            <div class="al-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 18.6% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkTotalActivities"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon blue"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="al-kpi-label">Successful Activities</p>
            <h3 class="al-kpi-value">{{ number_format($stats['successful']) }}</h3>
            <div class="al-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 16.2% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkSuccessful"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon orange"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <p class="al-kpi-label">Warning Activities</p>
            <h3 class="al-kpi-value">{{ number_format($stats['warning']) }}</h3>
            <div class="al-kpi-trend danger"><i class="fa-solid fa-arrow-down"></i> 8.1% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkWarning"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon pink"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <p class="al-kpi-label">Critical Activities</p>
            <h3 class="al-kpi-value">{{ number_format($stats['critical']) }}</h3>
            <div class="al-kpi-trend danger"><i class="fa-solid fa-arrow-down"></i> 12.5% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkCritical"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon violet"><i class="fa-solid fa-users"></i></div>
            <p class="al-kpi-label">Unique Users</p>
            <h3 class="al-kpi-value">{{ number_format($stats['unique_users']) }}</h3>
            <div class="al-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 9.3% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkUniqueUsers"></canvas></div>
        </div>

        <div class="al-kpi-card">
            <div class="al-kpi-icon teal"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="al-kpi-label">Failed Attempts</p>
            <h3 class="al-kpi-value">{{ number_format($stats['failed_attempts']) }}</h3>
            <div class="al-kpi-trend up"><i class="fa-solid fa-arrow-down"></i> 14.7% <span>vs Apr 01-30</span></div>
            <div class="al-kpi-spark"><canvas id="sparkFailedAttempts"></canvas></div>
        </div>

    </div>

    <div class="al-main-grid">

        <div class="al-table-card">
            <div class="al-table-header">
                <h4>Activity Log Records</h4>
                <div class="al-show-entries"><span>Show</span><select class="al-select small"><option>10</option></select><span>entries</span><button class="al-refresh-btn"><i class="fa-solid fa-rotate"></i></button></div>
            </div>

            <div class="table-responsive">
                <table class="al-table">
                    <thead><tr><th>Time &amp; Date <i class="fa-solid fa-sort"></i></th><th>User</th><th>Action</th><th>Module</th><th>Details</th><th>IP Address</th><th>Device / Browser</th><th>Severity</th><th>Status</th></tr></thead>
                    <tbody>

                        @forelse ($logs as $log)
                            <tr>
                                <td><span class="al-log-icon {{ $severityClasses[$log->severity] ?? 'info' }}"><i class="fa-regular fa-pen-to-square"></i></span>{{ $log->logged_at->format('M d, Y h:i A') }}<br><small>{{ $log->device }}</small></td>
                                <td><div class="al-user-cell"><img src="https://ui-avatars.com/api/?name={{ urlencode($log->user) }}&background=2563EB&color=fff" alt=""><div><strong>{{ $log->user }}</strong><span>User</span></div></div></td>
                                <td>{{ $log->action }}</td>
                                <td><span class="al-module-tag {{ $moduleClasses[$log->module] ?? 'emr' }}">{{ $log->module }}</span></td>
                                <td>{{ $log->details }}</td>
                                <td>{{ $log->ip_address }}</td>
                                <td>{{ $log->device }}</td>
                                <td><span class="al-severity-pill {{ $severityClasses[$log->severity] ?? 'info' }}">{{ $log->severity }}</span></td>
                                <td><span class="al-status-pill {{ Str::lower($log->status) }}">{{ $log->status }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center">No activity logs found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="al-table-footer">
                <span class="showing">Showing 1 to {{ $logs->count() }} of {{ number_format($stats['total_activities']) }} entries</span>
                <div class="al-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button><button>2</button><button>3</button><button>4</button><button>5</button>
                    <span class="ellipsis">&hellip;</span><button>1,246</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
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
                <div class="al-side-card-header-row"><h4 style="margin-bottom:0;">Recent Critical Activities</h4><a href="#" class="al-link-more">View All</a></div>
                <ul class="al-critical-list">
                    <li><span class="icon"><i class="fa-solid fa-user-shield"></i></span><div><strong>Role Permission Changed</strong><p>User: Ana Lopez</p></div><span class="time">01:35 PM</span></li>
                    <li><span class="icon"><i class="fa-solid fa-lock"></i></span><div><strong>User Account Locked</strong><p>User: test.user1</p></div><span class="time">01:28 PM</span></li>
                    <li><span class="icon"><i class="fa-solid fa-triangle-exclamation"></i></span><div><strong>Multiple Failed Login Attempts</strong><p>IP: 192.168.1.200</p></div><span class="time">01:24 PM</span></li>
                    <li><span class="icon"><i class="fa-solid fa-gear"></i></span><div><strong>System Settings Modified</strong><p>By: System Administrator</p></div><span class="time">12:56 PM</span></li>
                </ul>
            </div>

            <div class="al-side-card">
                <div class="al-side-card-header-row"><h4 style="margin-bottom:0;">Top User Activity <span class="sub">(This Month)</span></h4><a href="#" class="al-link-more">View All</a></div>
                <ul class="al-bar-list">
                    <li class="al-bar-row"><span class="al-bar-label">Maria Santos</span><div class="al-bar-track"><span class="al-bar-fill" style="width:100%;"></span></div><span class="al-bar-amount">1,245</span></li>
                    <li class="al-bar-row"><span class="al-bar-label">Pedro Reyes</span><div class="al-bar-track"><span class="al-bar-fill" style="width:88%;"></span></div><span class="al-bar-amount">1,102</span></li>
                    <li class="al-bar-row"><span class="al-bar-label">Ana Lopez</span><div class="al-bar-track"><span class="al-bar-fill" style="width:79%;"></span></div><span class="al-bar-amount">987</span></li>
                    <li class="al-bar-row"><span class="al-bar-label">Dr. Jose Tan</span><div class="al-bar-track"><span class="al-bar-fill" style="width:69%;"></span></div><span class="al-bar-amount">856</span></li>
                    <li class="al-bar-row"><span class="al-bar-label">Mark Garcia</span><div class="al-bar-track"><span class="al-bar-fill" style="width:51%;"></span></div><span class="al-bar-amount">632</span></li>
                </ul>
            </div>

            <div class="al-side-card">
                <h4>Log Categories</h4>
                <ul class="al-category-list">
                    <li><i class="fa-solid fa-user-shield"></i><span>User Management</span><strong>2,145</strong></li>
                    <li><i class="fa-solid fa-notes-medical"></i><span>Patient Records</span><strong>3,652</strong></li>
                    <li><i class="fa-solid fa-sack-dollar"></i><span>Billing &amp; Payments</span><strong>2,589</strong></li>
                    <li><i class="fa-solid fa-shield-halved"></i><span>Claims &amp; Insurance</span><strong>1,786</strong></li>
                    <li><i class="fa-solid fa-lock"></i><span>System &amp; Security</span><strong>2,286</strong></li>
                </ul>
            </div>

            <div class="al-side-card">
                <h4>Export &amp; Archive</h4>
                <div class="al-export-grid">
                    <button class="al-export-btn"><i class="fa-solid fa-download"></i><strong>Export Logs</strong><span>Export filtered logs in CSV, Excel or PDF</span></button>
                    <button class="al-export-btn"><i class="fa-solid fa-box-archive"></i><strong>Archive Logs</strong><span>Archive old logs for storage management</span></button>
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
        <span>Last Updated: May 31, 2026 02:17 PM</span>
        <span>All times are in Asia/Manila (GMT+8)</span>
        <span class="right">Logs are retained for 365 days as per hospital policy.</span>
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/activity-logs.js') }}"></script>
@endpush