@extends('layouts.app')

@section('title', 'Admin Archive')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Security &amp; Administration <span class="page-title-sep">/</span> Archive</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Administration</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Archive</span>
            </p>
        </div>
        <div class="page-header-actions">
            <a href="{{ route('admin.users-roles') }}" class="btn-outline-pill"><i class="fa-solid fa-arrow-left"></i> Users &amp; Roles</a>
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

    <div class="alert alert-info" role="alert" style="margin:0 0 16px;">
        <i class="fa-solid fa-shield-halved"></i>
        Archived accounts cannot sign in — all sessions and API tokens were revoked at archive time. Restore returns the account (the user must log in again). Permanent deletion is reserved for System Administrators and requires your password plus a reason.
    </div>

    <form method="GET" action="{{ route('admin.archive') }}" class="archive-search">
        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by name, email, or employee ID…">
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>

    <div class="table-responsive">
        <table class="ur-table">
            <thead>
                <tr><th>Employee ID</th><th>Full Name</th><th>Role</th><th>Email</th><th>Archived At</th><th>Actions</th></tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>{{ $user->emp_id }}</td>
                        <td>{{ $user->name }}</td>
                        <td>{{ $user->role }}</td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->deleted_at?->format('M d, Y') }} <br><small>{{ $user->deleted_at?->format('h:i A') }}</small></td>
                        <td>
                            @canEdit('admin')
                                <div class="ur-row-actions">
                                    <form action="{{ route('admin.users.restore', $user) }}" method="POST" style="display:inline;" onsubmit="return confirm(@js('Restore '.$user->name.'\'s account? They will be able to sign in again with their existing password.'));">
                                        @csrf
                                        <button type="submit" title="Restore" data-no-global-action><i class="fa-solid fa-rotate-left"></i></button>
                                    </form>

                                    @if (auth()->user()->role === 'System Administrator')
                                        <button type="button" title="Permanently delete" data-no-global-action
                                                data-bs-toggle="modal" data-bs-target="#forceDeleteUserModal-{{ $user->id }}">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    @endif
                                </div>
                            @else
                                <span class="text-muted">View only</span>
                            @endcanEdit

                            {{-- Step-up dialog: System Administrator password + mandatory reason. --}}
                            @if (auth()->user()->role === 'System Administrator')
                                <div class="modal fade" id="forceDeleteUserModal-{{ $user->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form action="{{ route('admin.users.force-delete', $user) }}" method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Permanently delete {{ $user->name }}</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="text-danger">
                                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                                        This permanently destroys the account for
                                                        <strong>{{ $user->email }}</strong> ({{ $user->emp_id }}).
                                                        This cannot be undone. Audit log entries are preserved.
                                                    </p>
                                                    <div class="mb-3">
                                                        <label class="form-label">Your password</label>
                                                        <input type="password" name="password" class="form-control" autocomplete="current-password" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Reason (required)</label>
                                                        <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Why is this account being permanently deleted?"></textarea>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" class="btn btn-danger">Permanently delete</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center">No archived accounts.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $users->firstItem() ?? 0 }} to {{ $users->lastItem() ?? 0 }} of {{ number_format($users->total()) }} entries</p>
        <div class="pagination-controls">
            @if ($users->onFirstPage())
                <span class="page-btn disabled"><i class="fa-solid fa-chevron-left"></i></span>
            @else
                <a class="page-btn" href="{{ $users->previousPageUrl() }}"><i class="fa-solid fa-chevron-left"></i></a>
            @endif
            <span class="page-btn active">{{ $users->currentPage() }}</span>
            @if ($users->hasMorePages())
                <a class="page-btn" href="{{ $users->nextPageUrl() }}"><i class="fa-solid fa-chevron-right"></i></a>
            @else
                <span class="page-btn disabled"><i class="fa-solid fa-chevron-right"></i></span>
            @endif
        </div>
    </div>

@endsection
