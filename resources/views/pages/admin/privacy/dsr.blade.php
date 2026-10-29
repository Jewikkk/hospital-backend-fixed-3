@extends('layouts.app')

@section('title', 'Data Subject Requests')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Privacy &amp; Data Protection <span class="page-title-sep">/</span> Data Subject Requests</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('admin.privacy.index') }}">Privacy &amp; Data Protection</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Requests</span>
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

    <div class="alert alert-info" role="alert" style="margin:0 0 16px;">
        <i class="fa-solid fa-circle-info"></i>
        Internal working target: {{ $targetDays }} days (SAS setting, pending DPO approval).
        This is an operational target — not a statutory deadline.
    </div>

    <form method="GET" action="{{ route('admin.privacy.requests') }}" class="archive-search">
        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by patient…">
        <select name="status" class="form-control" style="max-width:200px;">
            <option value="">All statuses</option>
            @foreach (['Submitted', 'In Review', 'Resolved', 'Rejected', 'Withdrawn'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>#</th><th>Patient</th><th>Type</th><th>Received</th><th>Target</th><th>Status</th><th>Officer</th></tr></thead>
            <tbody>
                @forelse ($requests as $req)
                    <tr>
                        <td><a href="{{ route('admin.privacy.requests.show', $req) }}">#{{ $req->id }}</a></td>
                        <td>{{ $req->patient->full_name ?? '' }}<br><small>{{ $req->patient->patient_no ?? '' }}</small></td>
                        <td>{{ $req->type }}</td>
                        <td>{{ $req->received_on?->format('M d, Y') ?? '—' }}</td>
                        <td>
                            {{ $req->target_on?->format('M d, Y') ?? '—' }}
                            @if ($req->isOverdueTarget())
                                <br><span class="status overdue">Past target</span>
                            @endif
                        </td>
                        <td><span class="status {{ Str::lower($req->status) }}">{{ $req->status }}</span></td>
                        <td>{{ $req->assigned_officer_name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center">No requests.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $requests->firstItem() ?? 0 }} to {{ $requests->lastItem() ?? 0 }} of {{ number_format($requests->total()) }} entries</p>
    </div>

@endsection
