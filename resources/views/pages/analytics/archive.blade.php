@extends('layouts.app')

@section('title', 'Analytics Archive')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Healthcare Analytics <span class="page-title-sep">/</span> Archive</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Healthcare Analytics</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Archive</span>
            </p>
        </div>
        <div class="page-header-actions">
            <a href="{{ route('analytics.reports') }}" class="btn-outline-pill"><i class="fa-solid fa-arrow-left"></i> Reports</a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:16px 0;">{!! session('status') !!}</div>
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
        Archived schedules no longer run. Restore reactivates them on their original cadence. Permanent deletion is reserved for System Administrators and requires your password plus a reason.
    </div>

    <form method="GET" action="{{ route('analytics.archive') }}" class="archive-search">
        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by report name, frequency, or status…">
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>

    <div class="table-responsive">
        <table class="rp-schedule-table">
            <thead>
                <tr><th>Report Name</th><th>Frequency</th><th>Next Run</th><th>Status</th><th>Archived At</th><th>Actions</th></tr>
            </thead>
            <tbody>
                @forelse ($schedules as $schedule)
                    <tr>
                        <td>{{ $schedule->report_name }}</td>
                        <td>{{ $schedule->frequency }}</td>
                        <td>{{ $schedule->next_run ? $schedule->next_run->format('M d, Y') : '--' }}</td>
                        <td><span class="rp-status-pill {{ Str::lower($schedule->status) }}">{{ $schedule->status }}</span></td>
                        <td>{{ $schedule->deleted_at?->format('M d, Y') }} <br><small>{{ $schedule->deleted_at?->format('h:i A') }}</small></td>
                        <td>
                            @canEdit('analytics')
                                <div class="rp-schedule-actions">
                                    <form action="{{ route('analytics.reports.schedule.restore', $schedule) }}" method="POST" style="display:inline;" onsubmit="return confirm(@js('Restore the \"'.$schedule->report_name.'\" schedule?'));">
                                        @csrf
                                        <button type="submit" title="Restore" data-no-global-action><i class="fa-solid fa-rotate-left"></i></button>
                                    </form>

                                    @if (auth()->user()->role === 'System Administrator')
                                        <button type="button" class="danger" title="Permanently delete" data-no-global-action
                                                data-bs-toggle="modal" data-bs-target="#forceDeleteScheduleModal-{{ $schedule->id }}">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    @endif
                                </div>
                            @else
                                <span class="text-muted">View only</span>
                            @endcanEdit

                            @if (auth()->user()->role === 'System Administrator')
                                <div class="modal fade" id="forceDeleteScheduleModal-{{ $schedule->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form action="{{ route('analytics.reports.schedule.force-delete', $schedule) }}" method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Permanently delete schedule</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="text-danger">
                                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                                        Permanently delete <strong>{{ $schedule->report_name }}</strong>?
                                                        This cannot be undone.
                                                    </p>
                                                    <div class="mb-3">
                                                        <label class="form-label">Your password</label>
                                                        <input type="password" name="password" class="form-control" autocomplete="current-password" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Reason (required)</label>
                                                        <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Why is this schedule being permanently deleted?"></textarea>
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
                    <tr><td colspan="6" class="text-center">No archived schedules.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $schedules->firstItem() ?? 0 }} to {{ $schedules->lastItem() ?? 0 }} of {{ number_format($schedules->total()) }} entries</p>
        <div class="pagination-controls">
            @if ($schedules->onFirstPage())
                <span class="page-btn disabled"><i class="fa-solid fa-chevron-left"></i></span>
            @else
                <a class="page-btn" href="{{ $schedules->previousPageUrl() }}"><i class="fa-solid fa-chevron-left"></i></a>
            @endif
            <span class="page-btn active">{{ $schedules->currentPage() }}</span>
            @if ($schedules->hasMorePages())
                <a class="page-btn" href="{{ $schedules->nextPageUrl() }}"><i class="fa-solid fa-chevron-right"></i></a>
            @else
                <span class="page-btn disabled"><i class="fa-solid fa-chevron-right"></i></span>
            @endif
        </div>
    </div>

@endsection
