@extends('layouts.app')

@section('title', 'Users & Roles')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/users-roles.css') }}">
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

    <div class="ur-header-row">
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
            <button class="btn-ur-primary" data-bs-toggle="modal" data-bs-target="#addUserModal"><i class="fa-solid fa-plus"></i> Add User</button>
            <button class="btn-ur-outline"><i class="fa-solid fa-download"></i> Export Users</button>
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

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('admin.users.store') }}" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Add User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3"><label class="form-label">Full Name</label><input type="text" name="name" class="form-control" value="{{ old('name') }}" required></div>
                        <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ old('email') }}" required></div>
                        <div class="mb-3"><label class="form-label">Employee ID</label><input type="text" name="emp_id" class="form-control" value="{{ old('emp_id') }}" placeholder="e.g. EMP-0013" required></div>
                        <div class="mb-3"><label class="form-label">Department</label><input type="text" name="department" class="form-control" value="{{ old('department') }}" required></div>
                        <div class="mb-3">
                            <label class="form-label">Role</label>
                            <select name="role" class="form-select" required>
                                <option value="" disabled selected>Select a role</option>
                                @foreach ($roles as $roleOption)
                                    <option value="{{ $roleOption }}" @selected(old('role') === $roleOption)>{{ $roleOption }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3"><label class="form-label">Initial Password</label><input type="password" name="password" class="form-control" minlength="8" required></div>
                        <div class="mb-3"><label class="form-label">Confirm Password</label><input type="password" name="password_confirmation" class="form-control" minlength="8" required></div>
                        <p style="font-size:12px;color:var(--text-secondary);margin:0;">Account is created as Active and ready to log in immediately — share the initial password with the user securely and have them change it after first login.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Create Account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <p class="ur-subtitle">Manage user accounts, access permissions, and security across the Hospital Information Management System.</p>

    <div class="ur-filters">
        <div class="ur-filters-grid ur-filters-grid-2x2">
            <div class="ur-field">
                <label>Search User</label>
                <div class="ur-input-icon"><i class="fa-solid fa-magnifying-glass"></i><input type="text" placeholder="Search by name, email, or employee ID..."></div>
            </div>
            <div class="ur-field"><label>Role</label><select class="ur-select full"><option>All Roles</option></select></div>
            <div class="ur-field"><label>Department</label><select class="ur-select full"><option>All Departments</option></select></div>
            <div class="ur-field"><label>Status</label><select class="ur-select full"><option>All Status</option></select></div>
            <div class="ur-field ur-filters-actions">
                <button class="btn-ur-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-ur-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</button>
            </div>
        </div>
    </div>

    <div class="ur-kpi-strip">

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon violet"><i class="fa-solid fa-users"></i></div>
            <p class="ur-kpi-label">Total Users</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['total_users']) }}</h3>
            <div class="ur-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 12.5% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkTotalUsers"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon green"><i class="fa-solid fa-user-check"></i></div>
            <p class="ur-kpi-label">Active Users</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['active_users']) }}</h3>
            <div class="ur-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 8.7% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkActiveUsers"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon blue"><i class="fa-solid fa-user-shield"></i></div>
            <p class="ur-kpi-label">Administrators</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['admins']) }}</h3>
            <div class="ur-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 7.1% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkAdmins"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon purple"><i class="fa-solid fa-user-nurse"></i></div>
            <p class="ur-kpi-label">Clinical Staff</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['clinical_staff']) }}</h3>
            <div class="ur-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 10.3% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkClinicalStaff"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon pink"><i class="fa-solid fa-lock"></i></div>
            <p class="ur-kpi-label">Locked Accounts</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['locked']) }}</h3>
            <div class="ur-kpi-trend danger"><i class="fa-solid fa-arrow-down"></i> 11.1% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkLocked"></canvas></div>
        </div>

        <div class="ur-kpi-card">
            <div class="ur-kpi-icon orange"><i class="fa-regular fa-envelope"></i></div>
            <p class="ur-kpi-label">Pending Invitations</p>
            <h3 class="ur-kpi-value">{{ number_format($stats['pending_inv']) }}</h3>
            <div class="ur-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 20.0% <span>vs last month</span></div>
            <div class="ur-kpi-spark"><canvas id="sparkPendingInv"></canvas></div>
        </div>

    </div>

    <div class="ur-main-grid">

        <div class="ur-table-card">
            <div class="ur-table-header">
                <h4>Users</h4>
                <div class="ur-show-entries"><span>Show</span><select class="ur-select small"><option>10</option></select><span>entries</span></div>
            </div>

            <div class="table-responsive">
                <table class="ur-table">
                    <thead>
                        <tr><th><input type="checkbox"></th><th>Employee ID</th><th>Full Name</th><th>Role</th><th>Department</th><th>Email</th><th>Last Login</th><th>MFA</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>

                        @forelse ($users as $user)
                            <tr>
                                <td><input type="checkbox"></td>
                                <td>{{ $user->emp_id }}</td>
                                <td><div class="ur-user-cell"><img src="https://ui-avatars.com/api/?name={{ urlencode($user->name) }}&background=2563EB&color=fff" alt=""><span>{{ $user->name }}</span></div></td>
                                <td><span class="ur-role-tag {{ $roleClasses[$user->role] ?? 'physician' }}">{{ $user->role }}</span></td>
                                <td>{{ $user->department }}</td>
                                <td>{{ $user->email }}</td>
                                <td>@if ($user->last_login_at){{ $user->last_login_at->format('M d, Y') }}<br><small>{{ $user->last_login_at->format('h:i A') }}</small>@else-@endif</td>
                                <td>@if ($user->mfa)<span class="ur-mfa-pill enabled"><i class="fa-solid fa-circle-check"></i> Enabled</span>@else<span class="ur-mfa-pill disabled"><i class="fa-regular fa-circle"></i> Disabled</span>@endif</td>
                                <td><span class="ur-status-pill {{ Str::lower($user->status) }}">{{ $user->status }}</span></td>
                                <td>
                                    <div class="ur-row-actions">
                                        <button type="button" title="Edit" data-bs-toggle="modal" data-bs-target="#editUserModal-{{ $user->id }}"><i class="fa-regular fa-pen-to-square"></i></button>
                                        <form action="{{ route('admin.users.toggle-lock', $user) }}" method="POST" style="display:inline;" onsubmit="return confirm('{{ $user->status === 'Locked' ? 'Unlock' : 'Lock' }} {{ $user->name }}\'s account?');">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" title="{{ $user->status === 'Locked' ? 'Unlock' : 'Lock' }}" data-no-global-action><i class="fa-solid {{ $user->status === 'Locked' ? 'fa-lock-open' : 'fa-lock' }}"></i></button>
                                        </form>
                                        <form action="{{ route('admin.users.destroy', $user) }}" method="POST" style="display:inline;" onsubmit="return confirm('Permanently delete {{ $user->name }}\'s account? This cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" title="Delete" data-no-global-action><i class="fa-regular fa-trash-can"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>

                            <!-- Edit User Modal (one per row, pre-filled) -->
                            <div class="modal fade" id="editUserModal-{{ $user->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <form action="{{ route('admin.users.update', $user) }}" method="POST">
                                            @csrf
                                            @method('PUT')
                                            <div class="modal-header">
                                                <h5 class="modal-title">Edit User — {{ $user->name }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <div class="mb-3"><label class="form-label">Full Name</label><input type="text" name="name" class="form-control" value="{{ $user->name }}" required></div>
                                                <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ $user->email }}" required></div>
                                                <div class="mb-3"><label class="form-label">Employee ID</label><input type="text" name="emp_id" class="form-control" value="{{ $user->emp_id }}" required></div>
                                                <div class="mb-3"><label class="form-label">Department</label><input type="text" name="department" class="form-control" value="{{ $user->department }}" required></div>
                                                <div class="mb-3">
                                                    <label class="form-label">Role</label>
                                                    <select name="role" class="form-select" required>
                                                        @foreach ($roles as $roleOption)
                                                            <option value="{{ $roleOption }}" @selected($user->role === $roleOption)>{{ $roleOption }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-primary">Save Changes</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center">No users found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="ur-table-footer">
                <span class="showing">Showing 1 to {{ $users->count() }} of {{ number_format($stats['total_users']) }} entries</span>
                <div class="ur-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button><button>2</button><button>3</button><button>4</button><button>5</button>
                    <span class="ellipsis">&hellip;</span><button>30</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>
        </div>

        <div class="ur-sidebar">

            <div class="ur-side-card">
                <h4>Role Distribution</h4>
                <div class="ur-donut-wrap">
                    <canvas id="roleDistributionDonut"></canvas>
                    <div class="ur-donut-center"><strong>{{ number_format($stats['total_users']) }}</strong><p>Total Users</p></div>
                </div>
                <ul class="ur-mini-legend">
                    <li><span class="lbl"><span class="dot" style="background:#7C5CFC;"></span>System Administrator</span><strong>15 (5.0%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>Hospital Administrator</span><strong>22 (7.4%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#0AA66A;"></span>Medical Records Officer</span><strong>28 (9.4%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#D97706;"></span>Billing Officer</span><strong>35 (11.7%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>Cashier / Finance Officer</span><strong>30 (10.1%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#E0538A;"></span>Claims Officer</span><strong>26 (8.7%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#0AA6C9;"></span>Department Head</span><strong>20 (6.7%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>Physician</span><strong>68 (22.8%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#B45309;"></span>Nurse</span><strong>38 (12.8%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#475569;"></span>Data Analyst</span><strong>16 (5.4%)</strong></li>
                </ul>
            </div>

            <div class="ur-side-card">
                <h4>Security Summary</h4>
                <ul class="ur-summary-list">
                    <li><span class="icon blue"><i class="fa-solid fa-fingerprint"></i></span><div><p>MFA Enabled Users</p><strong>248</strong></div><span class="pct">83.2%</span></li>
                    <li><span class="icon red"><i class="fa-solid fa-lock"></i></span><div><p>Locked Accounts</p><strong>{{ number_format($stats['locked']) }}</strong></div><span class="pct">2.7%</span></li>
                    <li><span class="icon orange"><i class="fa-solid fa-triangle-exclamation"></i></span><div><p>Failed Login Attempts (Today)</p><strong>23</strong></div></li>
                    <li><span class="icon violet"><i class="fa-solid fa-key"></i></span><div><p>Passwords Expiring (&le; 14 days)</p><strong>19</strong></div></li>
                    <li><span class="icon green"><i class="fa-solid fa-desktop"></i></span><div><p>Active Sessions</p><strong>186</strong></div></li>
                </ul>
            </div>

            <div class="ur-side-card">
                <div class="ur-side-card-header-row">
                    <h4 style="margin-bottom:0;">Recent User Activities</h4>
                    <a href="{{ route('admin.activity-logs') }}" class="ur-link-more">View All</a>
                </div>
                <ul class="ur-activity-list">
                    <li><span class="dot"></span><div><p>Juan Dela Cruz logged in</p><span>May 31, 2026 02:15 PM</span></div></li>
                    <li><span class="dot"></span><div><p>New user Mark Garcia created</p><span>May 31, 2026 10:02 AM</span></div></li>
                    <li><span class="dot"></span><div><p>Password reset for Maria Santos</p><span>May 30, 2026 09:58 AM</span></div></li>
                    <li><span class="dot"></span><div><p>Role updated for Ana Lopez</p><span>May 30, 2026 04:21 PM</span></div></li>
                    <li><span class="dot"></span><div><p>Account locked for EMP-0091</p><span>May 30, 2026 11:12 AM</span></div></li>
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
    <script src="{{ asset('assets/js/users-roles.js') }}"></script>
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