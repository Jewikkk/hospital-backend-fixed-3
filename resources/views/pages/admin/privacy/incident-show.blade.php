@extends('layouts.app')

@section('title', 'Incident #' . $incident->id)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Incident #{{ $incident->id }} — {{ $incident->title }}</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('admin.privacy.incidents') }}">Incident Register</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">#{{ $incident->id }}</span>
            </p>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:0 0 16px;">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin:0 0 16px;">
            <ul style="margin:0;padding-left:18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="table-responsive">
        <table class="table align-middle">
            <tbody>
                <tr><th>Discovered</th><td>{{ $incident->discovered_at?->format('M d, Y h:i A') ?? '—' }}</td></tr>
                <tr><th>Affected data</th><td style="white-space:normal;">{{ $incident->affected_data ?? '—' }}</td></tr>
                <tr><th>Assessment</th><td style="white-space:normal;">{{ $incident->assessment ?? '—' }}</td></tr>
                <tr><th>Actions taken</th><td style="white-space:normal;">{{ $incident->actions_taken ?? '—' }}</td></tr>
                <tr><th>Reported by</th><td>{{ $incident->reported_by ?? '—' }}</td></tr>
                <tr>
                    <th>Notification clock</th>
                    <td>
                        {{ $incident->notification_status }}
                        @if ($incident->notification_due_at)
                            (due {{ $incident->notification_due_at->format('M d, Y h:i A') }})
                        @endif
                        @if ($incident->isNotificationOverdue())
                            <span class="status overdue">Deadline passed</span>
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="table-responsive" style="margin-top:16px;">
        <form action="{{ route('admin.privacy.incidents.update', $incident) }}" method="POST">
            @include('partials.idem-key')
            @csrf
            <table class="table align-middle">
                <tbody>
                    <tr>
                        <th>Status</th>
                        <td>
                            <select name="status" class="form-control" style="max-width:240px;" required>
                                @foreach (['Open', 'Investigating', 'Contained', 'Resolved'] as $status)
                                    <option value="{{ $status }}" @selected($incident->status === $status)>{{ $status }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Severity</th>
                        <td>
                            <select name="severity" class="form-control" style="max-width:240px;" required>
                                @foreach (['Low', 'Medium', 'High', 'Critical'] as $severity)
                                    <option value="{{ $severity }}" @selected($incident->severity === $severity)>{{ $severity }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                    <tr><th>Assessment</th><td><textarea name="assessment" class="form-control" rows="3">{{ old('assessment', $incident->assessment) }}</textarea></td></tr>
                    <tr><th>Assigned officer</th><td><input type="text" name="assigned_officer_name" class="form-control" style="max-width:240px;" maxlength="255" value="{{ old('assigned_officer_name', $incident->assigned_officer_name) }}"></td></tr>
                    <tr>
                        <th>Notification status</th>
                        <td>
                            <select name="notification_status" class="form-control" style="max-width:240px;" required>
                                @foreach (['Not required', 'Pending review', 'Sent'] as $ns)
                                    <option value="{{ $ns }}" @selected($incident->notification_status === $ns)>{{ $ns }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                    <tr><th>Actions taken</th><td><textarea name="actions_taken" class="form-control" rows="3">{{ old('actions_taken', $incident->actions_taken) }}</textarea></td></tr>
                    <tr><td colspan="2"><button type="submit" class="btn-outline-pill" data-no-global-action>Save changes</button></td></tr>
                </tbody>
            </table>
        </form>
    </div>

    <div class="table-responsive" style="margin-top:16px;">
        <table class="table align-middle">
            <thead><tr><th colspan="4">Patient notifications (approved notices are the only incident content a patient ever sees)</th></tr></thead>
            <tbody>
                @forelse ($incident->notifications as $notification)
                    <tr>
                        <td>{{ $notification->patient->patient_no ?? '' }}</td>
                        <td>{{ $notification->title }}<br><small>{{ \Illuminate\Support\Str::limit($notification->body, 120) }}</small></td>
                        <td><span class="status {{ Str::lower($notification->status) }}">{{ $notification->status }}</span></td>
                        <td>
                            @if ($notification->status === 'Approved')
                                <form action="{{ route('admin.privacy.notifications.withdraw', $notification) }}" method="POST" style="display:inline;" onsubmit="return confirm('Withdraw this notification? The patient will no longer see it.');">
                                    @include('partials.idem-key')
                                    @csrf
                                    <button type="submit" class="btn-outline-pill" data-no-global-action>Withdraw</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center">No notifications for this incident.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-responsive" style="margin-top:16px;">
        <form action="{{ route('admin.privacy.incidents.notify', $incident) }}" method="POST">
            @include('partials.idem-key')
            @csrf
            <table class="table align-middle">
                <tbody>
                    <tr><th colspan="2">Approve a notification for one affected patient</th></tr>
                    <tr><th>Patient ID (internal)</th><td><input type="number" name="patient_id" class="form-control" style="max-width:240px;" required min="1"></td></tr>
                    <tr><th>Title</th><td><input type="text" name="title" class="form-control" required maxlength="255"></td></tr>
                    <tr><th>Body</th><td><textarea name="body" class="form-control" rows="4" required maxlength="2000" placeholder="Patient-safe wording only. No investigation notes, no other patients, no evidence."></textarea></td></tr>
                    <tr><td colspan="2"><button type="submit" class="btn-outline-pill" data-no-global-action>Approve notification</button></td></tr>
                </tbody>
            </table>
        </form>
    </div>

@endsection
