@extends('layouts.app')

@section('title', 'Request #' . $dsr->id)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Request #{{ $dsr->id }} — {{ $dsr->type }}</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('admin.privacy.requests') }}">Data Subject Requests</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">#{{ $dsr->id }}</span>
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
                <tr><th>Patient</th><td>{{ $dsr->patient->full_name ?? '' }} ({{ $dsr->patient->patient_no ?? '' }})</td></tr>
                <tr><th>Filed by</th><td>{{ $dsr->filed_by_name ?? '—' }}</td></tr>
                <tr><th>Details</th><td style="white-space:normal;">{{ $dsr->details }}</td></tr>
                <tr><th>About</th><td>{{ $dsr->related_label ?? 'General' }}</td></tr>
                <tr><th>Received</th><td>{{ $dsr->received_on?->format('M d, Y') ?? '—' }}</td></tr>
                <tr><th>Internal target</th><td>{{ $dsr->target_on?->format('M d, Y') ?? '—' }}</td></tr>
            </tbody>
        </table>
    </div>

    <div class="table-responsive" style="margin-top:16px;">
        <form action="{{ route('admin.privacy.requests.update', $dsr) }}" method="POST">
            @include('partials.idem-key')
            @csrf
            <table class="table align-middle">
                <tbody>
                    <tr>
                        <th>Status</th>
                        <td>
                            <select name="status" class="form-control" style="max-width:240px;" required>
                                @foreach (['Submitted', 'In Review', 'Resolved', 'Rejected', 'Withdrawn'] as $status)
                                    <option value="{{ $status }}" @selected($dsr->status === $status)>{{ $status }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Assigned officer</th>
                        <td><input type="text" name="assigned_officer_name" class="form-control" style="max-width:240px;" maxlength="255" value="{{ old('assigned_officer_name', $dsr->assigned_officer_name) }}"></td>
                    </tr>
                    <tr>
                        <th>Resolution</th>
                        <td><textarea name="resolution" class="form-control" rows="4" maxlength="2000">{{ old('resolution', $dsr->resolution) }}</textarea></td>
                    </tr>
                    <tr>
                        <td colspan="2"><button type="submit" class="btn-outline-pill" data-no-global-action>Save changes</button></td>
                    </tr>
                </tbody>
            </table>
        </form>
    </div>

@endsection
