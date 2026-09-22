@extends('layouts.app')

@section('title', 'EMR Archive')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Archive</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Archive</span>
            </p>
        </div>
        <div class="page-header-actions">
            <a href="{{ route('emr.patient-registry') }}" class="btn-outline-pill"><i class="fa-solid fa-arrow-left"></i> Patient Registry</a>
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
        Archived patients are hidden from the registry, searches, and exports. Their records and history are preserved and restored as a whole. Patients are never permanently deleted.
    </div>

    <form method="GET" action="{{ route('emr.archive') }}" class="archive-search">
        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by patient no, first name, or last name…">
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>

    <div class="table-responsive">
        <table class="table align-middle patient-table">
            <thead>
                <tr>
                    <th>Patient ID</th>
                    <th>Patient Name</th>
                    <th>Age</th>
                    <th>Gender</th>
                    <th>Status</th>
                    <th>Archived At</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($patients as $patient)
                    <tr>
                        <td>{{ $patient->patient_no }}</td>
                        <td>{{ $patient->full_name }}</td>
                        <td>{{ $patient->age }}</td>
                        <td>{{ $patient->gender }}</td>
                        <td><span class="status {{ Str::lower($patient->status) }}">{{ $patient->status }}</span></td>
                        <td>{{ $patient->deleted_at?->format('M d, Y') }} <br><small>{{ $patient->deleted_at?->format('h:i A') }}</small></td>
                        <td class="row-actions-cell">
                            @canEdit('emr')
                                <div class="row-actions">
                                    <form action="{{ route('emr.patients.restore', $patient) }}" method="POST" style="display:inline;" onsubmit="return confirm(@js('Restore '.$patient->full_name.' ('.$patient->patient_no.') back to the patient registry?'));">
                                        @csrf
                                        <button type="submit" title="Restore" data-no-global-action><i class="fa-solid fa-rotate-left"></i> Restore</button>
                                    </form>
                                </div>
                            @else
                                <span class="text-muted" title="Read-only access">View only</span>
                            @endcanEdit
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center">No archived patients.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $patients->firstItem() ?? 0 }} to {{ $patients->lastItem() ?? 0 }} of {{ number_format($patients->total()) }} entries</p>
        <div class="pagination-controls">
            @if ($patients->onFirstPage())
                <span class="page-btn disabled"><i class="fa-solid fa-chevron-left"></i></span>
            @else
                <a class="page-btn" href="{{ $patients->previousPageUrl() }}"><i class="fa-solid fa-chevron-left"></i></a>
            @endif
            <span class="page-btn active">{{ $patients->currentPage() }}</span>
            @if ($patients->hasMorePages())
                <a class="page-btn" href="{{ $patients->nextPageUrl() }}"><i class="fa-solid fa-chevron-right"></i></a>
            @else
                <span class="page-btn disabled"><i class="fa-solid fa-chevron-right"></i></span>
            @endif
        </div>
    </div>

@endsection
