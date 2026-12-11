@extends('layouts.app')

@section('title', 'Users & Roles')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/users-roles.css') }}">
@endpush

@section('content')

    @php
        $roleClasses = [
            'System Administrator' => 'sysadmin',
            'Hospital Administrator' => 'hospadmin',
            'Medical Records Officer' => 'recordsofficer',
            'Billing Officer' => 'billing',
            'Cashier / Finance Officer' => 'cashier',
            'Claims Officer' => 'claims',
            'Physician' => 'physician',
            'Nurse' => 'nurse',
            'Data Analyst' => 'analyst',
            'Department Head' => 'depthead',
        ];
    @endphp

    <div class="ur-header-row no-print">
        <div>
            <div class="ur-title-row">
                <h1 class="ur-title">Users &amp; Roles</h1>
                <span class="ur-verified-badge"><i class="fa-solid fa-shield-halved"></i></span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Administration</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Users &amp; Roles</span>
            </p>
        </div>

        <div class="ur-header-actions">
            @canEdit('admin')
                <button class="btn-ur-primary" data-bs-toggle="modal" data-bs-target="#addUserModal"><i class="fa-solid fa-plus"></i> Add User</button>
            @endcanEdit
            <button class="btn-ur-outline" data-no-global-action onclick="window.print()"><i class="fa-solid fa-download"></i> Export Users</button>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:16px 0;">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin:16px 0;">
            <ul style="margin:0;padding-left:18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @canEdit('admin')
        <!-- Add User Modal -->
        <div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form id="addUserForm" action="{{ route('admin.users.store') }}" method="POST" data-check-url="{{ route('admin.users.check-availability') }}" novalidate>
                    @csrf
                    {{-- Set by the sidebar "Pending Account Requests" card when the form is opened from a partner request; empty on normal manual entries. --}}
                    <input type="hidden" name="account_request_id" id="ur-add-request-id" value="{{ old('account_request_id') }}">
                    <div class="modal-header">
                        <h5 class="modal-title">Add User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" style="padding:20px 24px;">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Full Name <span style="color:var(--danger-red);">*</span></label>
                                <input type="text" name="name" id="ur-add-name" class="form-control" value="{{ old('name') }}" required autocomplete="name" placeholder="e.g. Juan Dela Cruz">
                                <div class="ur-validation-feedback" id="ur-feedback-name" data-field="name"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email <span style="color:var(--danger-red);">*</span></label>
                                <input type="email" name="email" id="ur-add-email" class="form-control" value="{{ old('email') }}" required autocomplete="email" placeholder="e.g. juan@hospital.local">
                                <div class="ur-validation-feedback" id="ur-feedback-email" data-field="email"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Employee ID <span style="color:var(--danger-red);">*</span></label>
                                <input type="text" name="emp_id" id="ur-add-emp-id" class="form-control" value="{{ old('emp_id') }}" placeholder="e.g. EMP-0013" required autocomplete="off">
                                <div class="ur-validation-feedback" id="ur-feedback-emp-id" data-field="emp_id"></div>
                                <small style="font-size:11px;color:var(--text-light);">Must be unique — we’ll check instantly as you type.</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Department <span style="color:var(--danger-red);">*</span></label>
                                <select name="department" id="ur-add-department" class="form-select" required>
                                    <option value="" disabled {{ old('department') ? '' : 'selected' }}>Select department</option>
                                    @foreach($departments as $dept)
                                        <option value="{{ $dept }}" @selected(old('department') === $dept)>{{ $dept }}</option>
                                    @endforeach
                                </select>
                                <div class="ur-validation-feedback" id="ur-feedback-department" data-field="department"></div>
                                <small style="font-size:11px;color:var(--text-light);">{{ count($departments) }} departments in system — pick for quick input.</small>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Role <span style="color:var(--danger-red);">*</span></label>
                                <select name="role" id="ur-add-role" class="form-select" required>
                                    <option value="" disabled selected>Select a role</option>
                                    @foreach ($roles as $roleOption)
                                        <option value="{{ $roleOption }}" @selected(old('role') === $roleOption)>{{ $roleOption }}</option>
                                    @endforeach
                                </select>
                                <div class="ur-validation-feedback" id="ur-feedback-role" data-field="role"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Initial Password <span style="color:var(--danger-red);">*</span></label>
                                <input type="password" name="password" id="ur-add-password" class="form-control" minlength="8" required autocomplete="new-password" placeholder="Min. 8 characters">
                                <div class="ur-validation-feedback" id="ur-feedback-password" data-field="password"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Confirm Password <span style="color:var(--danger-red);">*</span></label>
                                <input type="password" name="password_confirmation" id="ur-add-password-confirm" class="form-control" minlength="8" required autocomplete="new-password" placeholder="Repeat password">
                                <div class="ur-validation-feedback" id="ur-feedback-password-confirm" data-field="password_confirmation"></div>
                            </div>
                            <div class="col-12">
                                <ul id="ur-password-checklist" class="ur-password-checklist" aria-live="polite">
                                    <li data-rule="length"><i class="fa-regular fa-circle"></i> At least 8 characters</li>
                                    <li data-rule="upper"><i class="fa-regular fa-circle"></i> Uppercase letter (A-Z)</li>
                                    <li data-rule="lower"><i class="fa-regular fa-circle"></i> Lowercase letter (a-z)</li>
                                    <li data-rule="number"><i class="fa-regular fa-circle"></i> Number (0-9)</li>
                                    <li data-rule="symbol"><i class="fa-regular fa-circle"></i> Special character (!@#$…)</li>
                                </ul>
                            </div>
                            <div class="col-12 d-none" id="ur-hr3-monitor-note">
                                <p style="font-size:12px;color:var(--text-secondary);margin:0;"><strong>HR3 monitor-only account:</strong> this creates a synced record only — the person logs in to HR3, not to HIMS, and Lock/Archive here controls their HR3 access. The password fields above are ignored.</p>
                            </div>
                            <div class="col-12">
                                <p style="font-size:12px;color:var(--text-secondary);margin:0;">Account is created as Active and ready to log in immediately — share the initial password with the user securely and have them change it after first login.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="ur-create-btn" data-no-global-action>Create Account</button>
                    </div>
                </form>
            </div>
        </div>
    @endcanEdit
    </div>

    <p class="ur-subtitle">Manage user accounts, access permissions, and security across the Hospital Information Management System.</p>

    <form id="urFilterForm" class="ur-filters no-print" method="GET" action="{{ route('admin.users-roles') }}" data-ajax-url="{{ route('admin.users-roles.data') }}">
        @php
            // 'Unassigned' is a valid filter target (self-registered accounts) even
            // though assignableRoles() deliberately excludes it from the Add/Edit UI.
            $filterRoles = array_merge($roles, ['Unassigned']);
        @endphp
        <div class="ur-filters-grid ur-filters-grid-2x2">
            <div class="ur-field">
                <label for="ur-filter-search">Search User</label>
                <div class="ur-input-icon"><i class="fa-solid fa-magnifying-glass"></i><input type="text" id="ur-filter-search" name="search" placeholder="Search by name, email, or employee ID..." value="{{ request('search') }}" autocomplete="off"></div>
            </div>
            <div class="ur-field">
                <label for="ur-filter-role">Role</label>
                <select class="ur-select full" id="ur-filter-role" name="role">
                    <option value="">All Roles</option>
                    @foreach ($filterRoles as $roleOption)
                        <option value="{{ $roleOption }}" @selected(request('role') === $roleOption)>{{ $roleOption }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ur-field">
                <label for="ur-filter-department">Department</label>
                <select class="ur-select full" id="ur-filter-department" name="department">
                    <option value="">All Departments</option>
                    @foreach ($departments as $dept)
                        <option value="{{ $dept }}" @selected(request('department') === $dept)>{{ $dept }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ur-field">
                <label for="ur-filter-status">Status</label>
                <select class="ur-select full" id="ur-filter-status" name="status">
                    <option value="">All Status</option>
                    @foreach (['Active', 'Pending', 'Locked'] as $statusOption)
                        <option value="{{ $statusOption }}" @selected(request('status') === $statusOption)>{{ $statusOption }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ur-field ur-filters-actions">
                <button type="submit" class="btn-ur-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <a href="{{ route('admin.users-roles') }}" class="btn-ur-outline" id="urResetFilters"><i class="fa-solid fa-arrows-rotate"></i> Reset</a>
            </div>
        </div>
    </form>

    <div class="ur-kpi-strip no-print">

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon violet"><i class="fa-solid fa-users"></i></div>
            <p class="ur-kpi-label">Total Users</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['total_users']) }}</h3>
            @php $d = $deltas['total_users'] ?? 0; @endphp
            <div class="ur-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkTotalUsers"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon green"><i class="fa-solid fa-user-check"></i></div>
            <p class="ur-kpi-label">Active Users</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['active_users']) }}</h3>
            @php $d = $deltas['active_users'] ?? 0; @endphp
            <div class="ur-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkActiveUsers"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon blue"><i class="fa-solid fa-user-shield"></i></div>
            <p class="ur-kpi-label">Administrators</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['admins']) }}</h3>
            @php $d = $deltas['admins'] ?? 0; @endphp
            <div class="ur-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkAdmins"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon purple"><i class="fa-solid fa-user-nurse"></i></div>
            <p class="ur-kpi-label">Clinical Staff</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['clinical_staff']) }}</h3>
            @php $d = $deltas['clinical_staff'] ?? 0; @endphp
            <div class="ur-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkClinicalStaff"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon pink"><i class="fa-solid fa-lock"></i></div>
            <p class="ur-kpi-label">Locked Accounts</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['locked']) }}</h3>
            @php $d = $deltas['locked'] ?? 0; @endphp
            <div class="ur-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkLocked"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon orange"><i class="fa-regular fa-envelope"></i></div>
            <p class="ur-kpi-label">Pending Invitations</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['pending_inv']) }}</h3>
            @php $d = $deltas['pending_inv'] ?? 0; @endphp
            <div class="ur-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkPendingInv"></canvas></div>
        </div>

    </div>

    <div class="ur-main-grid">

        <div class="ur-table-card">
            <div class="ur-table-header">
                <h4>Users</h4>
                <div class="ur-show-entries"><span>Show</span><select class="ur-select small" id="ur-per-page"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select><span>entries</span></div>
            </div>

            <div id="urTableWrap">
                @include('pages.admin.partials.users-table')
            </div>

            <div class="ur-table-footer" id="urPaginationFooter">
                @include('pages.admin.partials.users-pagination')
            </div>
        </div>

        <div class="ur-sidebar">

            <div class="ur-side-card ur-requests-card">
                <div class="ur-side-card-header-row">
                    <div class="ur-requests-title">
                        <h4 style="margin-bottom:0;">Pending Account Requests</h4>
                        <span class="ur-requests-badge {{ ($pendingAccountRequestCount ?? 0) > 0 ? 'hot' : '' }}">{{ number_format($pendingAccountRequestCount ?? 0) }}</span>
                    </div>
                    @canEdit('admin')
                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <form method="POST" action="{{ route('admin.corehr.sync') }}" style="margin:0;" onsubmit="return confirm('Import new accounts from HR1 into this queue?');">
                                @csrf
                                <button type="submit" class="ur-sync-btn" data-no-global-action title="Import new HR1 (Core HR) accounts into this queue">
                                    <i class="fa-solid fa-arrows-rotate"></i><span>Sync HR1</span>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.supplychain.sync') }}" style="margin:0;" onsubmit="return confirm('Pull pending account requests from Supply Chain (LOG1) into this queue?');">
                                @csrf
                                <button type="submit" class="ur-sync-btn" data-no-global-action title="Pull pending Supply Chain (LOG1) account requests into this queue">
                                    <i class="fa-solid fa-arrows-rotate"></i><span>Sync LOG1</span>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.hr3.sync') }}" style="margin:0;" onsubmit="return confirm('Import new accounts from HR3 into this queue?');">
                                @csrf
                                <button type="submit" class="ur-sync-btn" data-no-global-action title="Import new HR3 (Performance & Development) accounts into this queue">
                                    <i class="fa-solid fa-arrows-rotate"></i><span>Sync HR3</span>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.fleet.sync') }}" style="margin:0;" onsubmit="return confirm('Pull pending account requests from Fleet Management (LOG2) into this queue?');">
                                @csrf
                                <button type="submit" class="ur-sync-btn" data-no-global-action title="Pull pending Fleet Management (LOG2) account requests into this queue">
                                    <i class="fa-solid fa-arrows-rotate"></i><span>Sync LOG2</span>
                                </button>
                            </form>
                        </div>
                    @endcanEdit
                </div>
                <p class="ur-requests-sub">Pushed by SPRS / IBMS / Core HR / LOG1 / HR3 / LOG2, or imported from HR1, Supply Chain, HR3 and Fleet.</p>
                <ul class="ur-requests-list">
                    @forelse($pendingAccountRequests ?? [] as $accountRequest)
                        <li class="ur-request-item">
                            <div class="ur-request-head">
                                <span class="ur-request-source">{{ strtoupper($accountRequest->source) }}</span>
                                <span class="ur-request-time">{{ $accountRequest->created_at?->diffForHumans() }}</span>
                            </div>
                            <p class="ur-request-name">{{ $accountRequest->name }}</p>
                            <p class="ur-request-meta">{{ $accountRequest->email }} &middot; {{ $accountRequest->emp_id }}<br>{{ $accountRequest->department }}</p>
                            @if($accountRequest->suggested_role)
                                <span class="ur-request-role"><i class="fa-solid fa-user-tag"></i> {{ $accountRequest->suggested_role }}</span>
                            @endif
                            @canEdit('admin')
                                <div class="ur-request-actions">
                                    <button type="button" class="btn-ur-primary ur-request-review" data-no-global-action
                                            data-bs-toggle="modal" data-bs-target="#addUserModal"
                                            data-request-id="{{ $accountRequest->id }}"
                                            data-source="{{ $accountRequest->source }}"
                                            data-name="{{ $accountRequest->name }}"
                                            data-email="{{ $accountRequest->email }}"
                                            data-emp-id="{{ $accountRequest->emp_id }}"
                                            data-department="{{ $accountRequest->department }}"
                                            data-role="{{ $accountRequest->suggested_role }}">
                                        <i class="fa-solid fa-user-plus"></i> Review &amp; Create
                                    </button>
                                    <form method="POST" action="{{ route('admin.account-requests.dismiss', $accountRequest) }}"
                                          onsubmit="return confirm('Dismiss this request for {{ $accountRequest->name }}? It stays in the database as Dismissed.');">
                                        @csrf
                                        <button type="submit" class="ur-request-dismiss" title="Dismiss request" aria-label="Dismiss request"><i class="fa-solid fa-xmark"></i></button>
                                    </form>
                                </div>
                            @endcanEdit
                        </li>
                    @empty
                        <li class="ur-requests-empty"><i class="fa-regular fa-circle-check"></i> No integration requests pending.</li>
                    @endforelse
                </ul>
                @if (($pendingAccountRequestCount ?? 0) > ($pendingAccountRequests?->count() ?? 0))
                    <p class="ur-requests-more">+{{ $pendingAccountRequestCount - $pendingAccountRequests->count() }} older request(s) not shown</p>
                @endif
            </div>

            <div class="ur-side-card">
                <h4>Role Distribution</h4>
                <div class="ur-donut-wrap">
                    <canvas id="roleDistributionDonut"></canvas>
                    <div class="ur-donut-center"><strong>{{ number_format($stats['total_users']) }}</strong><p>Total Users</p></div>
                </div>
                <ul class="ur-mini-legend">
                    @php
                        $roleDotColors = [
                            'System Administrator' => '#7C5CFC',
                            'Hospital Administrator' => '#2563EB',
                            'Medical Records Officer' => '#15803D',
                            'Billing Officer' => '#D97706',
                            'Cashier / Finance Officer' => '#0FA98A',
                            'Claims Officer' => '#E0538A',
                            'Department Head' => '#0AA6C9',
                            'Physician' => '#94A3B8',
                            'Nurse' => '#B45309',
                            'Data Analyst' => '#475569',
                        ];
                    @endphp
                    @foreach($roleLabels ?? [] as $i => $label)
                        <li><span class="lbl"><span class="dot" style="background:{{ $roleDotColors[$label] ?? '#94A3B8' }};"></span>{{ $label }}</span><strong>{{ number_format($stats[$roleClasses[$label] ?? 'total_users'] ?? 0) }} ({{ $rolePercentages[$i] ?? 0 }}%)</strong></li>
                    @endforeach
                </ul>
            </div>

            <div class="ur-side-card">
                <h4>Security Summary</h4>
                <ul class="ur-summary-list">
                    <li><span class="icon blue"><i class="fa-solid fa-fingerprint"></i></span><div><p>MFA Enabled Users</p><strong>{{ number_format($securityStats['mfa_enabled'] ?? 0) }}</strong></div><span class="pct">{{ $stats['total_users'] > 0 ? number_format(($securityStats['mfa_enabled'] ?? 0) / $stats['total_users'] * 100, 1) : 0 }}%</span></li>
                    <li><span class="icon red"><i class="fa-solid fa-lock"></i></span><div><p>Locked Accounts</p><strong>{{ number_format($stats['locked']) }}</strong></div><span class="pct">{{ $stats['total_users'] > 0 ? number_format($stats['locked'] / $stats['total_users'] * 100, 1) : 0 }}%</span></li>
                    <li><span class="icon orange"><i class="fa-solid fa-triangle-exclamation"></i></span><div><p>Failed Login Attempts (Today)</p><strong>{{ number_format($securityStats['failed_logins_today'] ?? 0) }}</strong></div></li>
                    <li><span class="icon violet"><i class="fa-solid fa-key"></i></span><div><p>Passwords Expiring (&le; 14 days)</p><strong>{{ number_format($securityStats['passwords_expiring'] ?? 0) }}</strong></div></li>
                    <li><span class="icon green"><i class="fa-solid fa-desktop"></i></span><div><p>Active Sessions</p><strong>{{ number_format($securityStats['active_sessions'] ?? 0) }}</strong></div></li>
                </ul>
            </div>

            <div class="ur-side-card">
                <div class="ur-side-card-header-row">
                    <h4 style="margin-bottom:0;">Recent User Activities</h4>
                    <a href="{{ route('admin.activity-logs') }}" class="ur-link-more">View All</a>
                </div>
                <ul class="ur-activity-list">
                    @forelse($recentActivity ?? [] as $activity)
                    <li class="cd-activity-item">
                        <span class="cd-activity-dot blue"></span>
                        <div>
                            <p>{{ $activity['action'] }}</p>
                            <span>{{ $activity['time'] }}</span>
                        </div>
                    </li>
                    @empty
                    <li class="cd-activity-item"><div><p>No recent activity</p></div></li>
                    @endforelse
                </ul>
            </div>

        </div>

    </div>

    <div class="ur-matrix-card">
        <div class="ur-table-header">
            <h4>Role Permission Matrix <i class="fa-regular fa-circle-question" style="color:var(--text-light);font-size:12px;"></i></h4>
            <div class="ur-matrix-legend">
                <span><i class="fa-solid fa-check" style="color:var(--primary);"></i> Full Access</span>
                <span><i class="fa-solid fa-circle" style="color:var(--info);font-size:8px;"></i> Read Only</span>
                <span><i class="fa-solid fa-circle" style="color:var(--border-muted);font-size:8px;"></i> No Access</span>
                <span>&mdash; Not Applicable</span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="ur-matrix-table">
                <thead>
                    <tr>
                        <th>Modules / Features</th>
                        <th>System Administrator</th><th>Hospital Administrator</th><th>Medical Records Officer</th>
                        <th>Billing Officer</th><th>Cashier / Finance Officer</th><th>Claims Officer</th>
                        <th>Department Head</th><th>Physician</th><th>Nurse</th><th>Data Analyst</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>Dashboard</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td></tr>
                    <tr><td>Electronic Medical Records</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="read">&#9679;</td></tr>
                    <tr><td>Billing &amp; Discharge</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="read">&#9679;</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="none">&#9679;</td><td class="read">&#9679;</td><td class="read">&#9679;</td></tr>
                    <tr><td>Insurance Claims</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="full">&#10003;</td><td class="none">&#9679;</td><td class="read">&#9679;</td><td class="none">&#9679;</td><td class="dash">&mdash;</td></tr>
                    <tr><td>Healthcare Analytics</td><td class="full">&#10003;</td><td class="full">&#10003;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="read">&#9679;</td><td class="full">&#10003;</td><td class="read">&#9679;</td><td class="none">&#9679;</td><td class="full">&#10003;</td></tr>
                    <tr><td>Administration</td><td class="full">&#10003;</td><td class="dash">&mdash;</td><td class="dash">&mdash;</td><td class="dash">&mdash;</td><td class="dash">&mdash;</td><td class="dash">&mdash;</td><td class="dash">&mdash;</td><td class="dash">&mdash;</td><td class="dash">&mdash;</td><td class="dash">&mdash;</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="ur-bottom-row">

        <div class="ur-bottom-card">
            <span class="ur-bottom-icon violet"><i class="fa-solid fa-user-group"></i></span>
            <p>Total Roles</p>
            <strong>10</strong>
            <span class="ur-bottom-sub">Defined roles</span>
        </div>

        <div class="ur-bottom-card">
            <span class="ur-bottom-icon blue"><i class="fa-solid fa-shield-halved"></i></span>
            <p>Custom Permissions</p>
            <strong>87</strong>
            <span class="ur-bottom-sub">Across all roles</span>
        </div>

        <div class="ur-bottom-card">
            <span class="ur-bottom-icon green"><i class="fa-solid fa-desktop"></i></span>
            <p>Active Sessions</p>
            <strong>186</strong>
            <span class="ur-bottom-sub">Users online</span>
        </div>

        <div class="ur-bottom-card">
            <span class="ur-bottom-icon orange"><i class="fa-regular fa-file-lines"></i></span>
            <p>Audit Log Entries <span class="sub">(Today)</span></p>
            <strong>312</strong>
            <a href="{{ route('admin.activity-logs') }}" class="ur-bottom-link">View logs <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="ur-policy-card">
            <p class="ur-policy-title"><i class="fa-solid fa-key"></i> Password Policy</p>
            <ul class="ur-policy-list">
                <li><span>Minimum 8 characters</span><span class="tag req">Required</span></li>
                <li><span>Uppercase, lowercase, number &amp; symbol</span><span class="tag req">Required</span></li>
                <li><span>Password expiration (90 days)</span><span class="tag on">Enabled</span></li>
                <li><span>Account lockout (5 failed attempts)</span><span class="tag on">Enabled</span></li>
            </ul>
        </div>

    </div>

    <div class="ur-footer-bar">
        <span>Last Updated: May 31, 2026 02:20 PM</span>
        <span>All times are in Asia/Manila (GMT+8)</span>
        <span class="right">Data is automatically synced across all modules and subsystems.</span>
    </div>

@endsection

@push('scripts')
    <script>
        window.urChartData = {
            labels: @json($chartLabels ?? []),
            totalUsers: @json($chartTotalUsers ?? []),
            activeUsers: @json($chartActiveUsers ?? []),
            admins: @json($chartAdmins ?? []),
            clinical: @json($chartClinical ?? []),
            locked: @json($chartLocked ?? []),
            pending: @json($chartPending ?? [])
        };
        window.urRoleData = {
            labels: @json($roleLabels ?? []),
            percentages: @json($rolePercentages ?? [])
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ vasset('assets/js/users-roles.js') }}"></script>
    <script>
        // Partner account requests → Add User prefill. Opening the modal
        // from a "Review & Create" button copies the integration payload
        // into the existing form fields and tags the submission with the
        // request id (hidden account_request_id input); opening from the
        // plain Add User button starts without one. A programmatic reopen
        // (validation errors, old() values) is left untouched.
        document.addEventListener('DOMContentLoaded', function () {
            var modalEl = document.getElementById('addUserModal');
            if (!modalEl) return;
            if (!document.getElementById('addUserForm') || !window.bootstrap) return;

            function setField(id, value) {
                var el = document.getElementById(id);
                if (!el) return;
                el.value = value || '';
                // Let the live availability/label checks react like a typed value.
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }

            modalEl.addEventListener('show.bs.modal', function (e) {
                var src = e.relatedTarget;
                if (!src || !src.dataset) return;
                var reqInput = document.getElementById('ur-add-request-id');
                if (!reqInput) return;
                var monitorNote = document.getElementById('ur-hr3-monitor-note');
                if (src.classList && src.classList.contains('ur-request-review')) {
                    reqInput.value = src.dataset.requestId || '';
                    setField('ur-add-name', src.dataset.name);
                    setField('ur-add-email', src.dataset.email);
                    setField('ur-add-emp-id', src.dataset.empId);
                    setField('ur-add-department', src.dataset.department);
                    setField('ur-add-role', src.dataset.role);
                    // Pulled HR3 accounts convert to monitor-only records
                    // (Locked, password ignored) — warn before submitting.
                    if (monitorNote) monitorNote.classList.toggle('d-none', src.dataset.source !== 'hr3');
                } else {
                    reqInput.value = '';
                    if (monitorNote) monitorNote.classList.add('d-none');
                }
            });
        });
    </script>
    @if ($errors->any())
    <script>
        // If Add/Edit User validation failed, the page reloaded with the
        // modal closed by default — reopen it so the person doesn't lose
        // context on what they were filling in.
        document.addEventListener('DOMContentLoaded', function () {
            var modalEl = document.getElementById('addUserModal');
            if (modalEl && window.bootstrap) {
                new bootstrap.Modal(modalEl).show();
            }
        });
    </script>
    @endif
@endpush