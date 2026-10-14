@extends('layouts.app')

@section('title', 'Privacy Incidents')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Privacy &amp; Data Protection <span class="page-title-sep">/</span> Incident Register</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('admin.privacy.index') }}">Privacy &amp; Data Protection</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Incidents</span>
            </p>
        </div>
        <div class="page-header-actions">
            <button class="btn-outline-pill" data-bs-toggle="modal" data-bs-target="#incidentModal"><i class="fa-solid fa-plus"></i> Record incident</button>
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

    <div class="alert alert-info" role="alert" style="margin:0 0 16px;">
        <i class="fa-solid fa-shield-halved"></i>
        Staff-only register. Investigation notes and evidence never reach patients — what a patient may see travels only through an approved, addressed notification. NPC notification decisions stay with the privacy officer; nothing auto-submits.
    </div>

    <form method="GET" action="{{ route('admin.privacy.incidents') }}" class="archive-search">
        <select name="status" class="form-control" style="max-width:200px;">
            <option value="">All statuses</option>
            @foreach (['Open', 'Investigating', 'Contained', 'Resolved'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Filter</button>
    </form>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>#</th><th>Title</th><th>Discovered</th><th>Severity</th><th>Status</th><th>Notification</th></tr></thead>
            <tbody>
                @forelse ($incidents as $incident)
                    <tr>
                        <td><a href="{{ route('admin.privacy.incidents.show', $incident) }}">#{{ $incident->id }}</a></td>
                        <td>{{ $incident->title }}</td>
                        <td>{{ $incident->discovered_at?->format('M d, Y h:i A') ?? '—' }}</td>
                        <td><span class="status {{ $incident->severity === 'Critical' ? 'overdue' : ($incident->severity === 'High' ? 'pending' : 'draft') }}">{{ $incident->severity }}</span></td>
                        <td><span class="status {{ Str::lower($incident->status) }}">{{ $incident->status }}</span></td>
                        <td>
                            {{ $incident->notification_status }}
                            @if ($incident->isNotificationOverdue())
                                <br><span class="status overdue">Deadline passed</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center">No incidents recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $incidents->firstItem() ?? 0 }} to {{ $incidents->lastItem() ?? 0 }} of {{ number_format($incidents->total()) }} entries</p>
    </div>

    <div class="modal fade" id="incidentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('admin.privacy.incidents.store') }}" method="POST">
                    @include('partials.idem-key')
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Record privacy incident</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3"><label class="form-label">Title <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required maxlength="255"></div>
                        <div class="mb-3"><label class="form-label">Details</label><textarea name="details" class="form-control" rows="3"></textarea></div>
                        <div class="mb-3"><label class="form-label">Discovered at <span class="text-danger">*</span></label><input type="datetime-local" name="discovered_at" class="form-control" required></div>
                        <div class="mb-3"><label class="form-label">Affected data</label><textarea name="affected_data" class="form-control" rows="2" placeholder="Scope of personal data involved"></textarea></div>
                        <div class="mb-3">
                            <label class="form-label">Severity <span class="text-danger">*</span></label>
                            <select name="severity" class="form-control" required>
                                @foreach (['Low', 'Medium', 'High', 'Critical'] as $severity)
                                    <option value="{{ $severity }}">{{ $severity }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3"><label class="form-label">Assigned officer</label><input type="text" name="assigned_officer_name" class="form-control" maxlength="255"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Record incident</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection
