@php
    $currentPage = $users->currentPage();
    $lastPage = $users->lastPage();
    $pageNumbers = [];
    if ($lastPage <= 7) {
        $pageNumbers = range(1, $lastPage);
    } else {
        $pageNumbers = [1];
        $start = max(2, $currentPage - 2);
        $end = min($lastPage - 1, $currentPage + 2);
        if ($start > 2) {
            $pageNumbers[] = '...';
        }
        for ($i = $start; $i <= $end; $i++) {
            $pageNumbers[] = $i;
        }
        if ($end < $lastPage - 1) {
            $pageNumbers[] = '...';
        }
        $pageNumbers[] = $lastPage;
    }
@endphp

<div class="table-responsive">
    <table class="ur-table">
        <thead>
            <tr><th>Employee ID</th><th>Full Name</th><th>User Type</th><th>Role</th><th>Department</th><th>Email</th><th>Last Login</th><th>MFA</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>

            @forelse ($users as $user)
                <tr>
                    <td>{{ $user->emp_id }}</td>
                    <td><div class="ur-user-cell">@include('partials.avatar', ['name' => $user->name, 'size' => 32])<span>{{ $user->name }}</span></div></td>
                    <td><span class="ur-role-tag {{ $roleClasses[$user->role] ?? 'physician' }}">{{ $user->userTypeLabel() }}</span></td>
                    <td><span class="ur-role-tag {{ $roleClasses[$user->role] ?? 'physician' }}">{{ $user->role }}</span></td>
                    <td>{{ $user->department }}</td>
                    <td>{{ $user->email }}</td>
                    <td>@if ($user->last_login_at){{ $user->last_login_at->format('M d, Y') }}<br><small>{{ $user->last_login_at->format('h:i A') }}</small>@else-@endif</td>
                    <td>@if ($user->two_factor_confirmed_at)<span class="ur-mfa-pill enabled"><i class="fa-solid fa-circle-check"></i> Enabled</span>@else<span class="ur-mfa-pill disabled"><i class="fa-regular fa-circle"></i> Disabled</span>@endif</td>
                    <td><span class="ur-status-pill {{ Str::lower($user->status) }}" @if($user->hr3_monitor_only) title="HR3 monitor-only: cannot log in to HIMS; Lock/Archive here controls the HR3 login" @endif>{{ $user->status }}</span>@if($user->hr3_monitor_only)<span class="ur-status-pill locked" title="Monitor-only: login on HR3 only; Lock/Archive here controls HR3 access">HR3 monitor</span>@endif</td>
                    <td>
                        @canEdit('admin')
                            <div class="ur-row-actions">
                                <button type="button" title="Edit" data-bs-toggle="modal" data-bs-target="#editUserModal-{{ $user->id }}"><i class="fa-regular fa-pen-to-square"></i></button>
                                <form action="{{ route('admin.users.toggle-lock', $user) }}" method="POST" style="display:inline;" onsubmit="return confirm(@js(($user->status === 'Locked' ? 'Unlock ' : 'Lock ').$user->name.'\'s account?'));">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" title="{{ $user->status === 'Locked' ? 'Unlock' : 'Lock' }}" data-no-global-action><i class="fa-solid {{ $user->status === 'Locked' ? 'fa-lock-open' : 'fa-lock' }}"></i></button>
                                </form>
                                {{-- MFA resets live in System Settings > User & Security > MFA Management; the MFA column here is display-only. --}}
                                <button type="button" title="Archive" data-bs-toggle="modal" data-bs-target="#archiveUserModal-{{ $user->id }}" data-no-global-action><i class="fa-solid fa-box-archive"></i></button>
                            </div>
                        @endcanEdit
                    </td>
                </tr>

                <!-- Archive User Modal: reason required; sessions and tokens revoked. -->
                @canEdit('admin')
                    <div class="modal fade" id="archiveUserModal-{{ $user->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form action="{{ route('admin.users.archive', $user) }}" method="POST">
                                    @csrf
                                    <div class="modal-header">
                                        <h5 class="modal-title">Archive {{ $user->name }}'s account</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p style="font-size:13px;color:var(--text-secondary);">
                                            Sessions and API tokens will be revoked. The account moves to the
                                            Archive Center and can be restored (the user must log in again).
                                        </p>
                                        <div class="mb-3">
                                            <label class="form-label">Reason <span class="text-danger">*</span></label>
                                            <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Why is this account being archived?"></textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn btn-primary" data-no-global-action>Archive account</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endcanEdit

                <!-- Edit User Modal (one per row, pre-filled) -->
                @canEdit('admin')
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
                                    <div class="mb-3">
                                        <label class="form-label">Department</label>
                                        <select name="department" class="form-select" required>
                                            <option value="" disabled>Select department</option>
                                            @php
                                                $deptOptions = isset($departments) ? $departments : [];
                                                // ensure current value is in list even if not in system list
                                                if ($user->department && !in_array($user->department, $deptOptions, true)) {
                                                    $deptOptions[] = $user->department;
                                                    sort($deptOptions);
                                                }
                                            @endphp
                                            @foreach($deptOptions as $dept)
                                                <option value="{{ $dept }}" @selected($user->department === $dept)>{{ $dept }}</option>
                                            @endforeach
                                        </select>
                                    </div>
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
                @endcanEdit
                </div>
            @empty
                <tr>
                    <td colspan="11" class="text-center">No users found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>
