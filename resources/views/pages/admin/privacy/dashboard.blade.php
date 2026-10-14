@extends('layouts.app')

@section('title', 'Privacy & Data Protection')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Security &amp; Administration <span class="page-title-sep">/</span> Privacy &amp; Data Protection</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Security &amp; Administration</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Privacy &amp; Data Protection</span>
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
        <i class="fa-solid fa-shield-halved"></i>
        Privacy governance under the Data Privacy Act of 2012 (RA 10173). Health information is sensitive personal information.
        Retention periods, consent requirements and incident procedures require validation by the hospital Data Protection Officer —
        nothing here certifies legal compliance.
    </div>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr><th>Area</th><th>Needs attention</th><th>Open</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td><a href="{{ route('admin.privacy.requests') }}">Data subject requests</a></td>
                    <td>{{ $overdueRequests }} past internal target</td>
                    <td>{{ $openRequests }} open</td>
                </tr>
                <tr>
                    <td><a href="{{ route('admin.privacy.incidents') }}">Privacy incidents</a></td>
                    <td>{{ $incidentsAwaitingReview }} awaiting notification review</td>
                    <td>{{ $openIncidents }} open</td>
                </tr>
                <tr>
                    <td><a href="{{ route('admin.privacy.accounts') }}">Portal accounts</a></td>
                    <td>{{ $pendingAccounts }} awaiting verification</td>
                    <td>—</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="table-responsive" style="margin-top:16px;">
        <table class="table align-middle">
            <thead><tr><th colspan="3">Recent data-subject requests</th></tr></thead>
            <tbody>
                @forelse ($recentRequests as $req)
                    <tr>
                        <td><a href="{{ route('admin.privacy.requests.show', $req) }}">#{{ $req->id }} — {{ $req->type }}</a></td>
                        <td>{{ $req->patient->patient_no ?? '' }}</td>
                        <td><span class="status {{ Str::lower($req->status) }}">{{ $req->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center">No requests yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-responsive" style="margin-top:16px;">
        <table class="table align-middle">
            <thead><tr><th colspan="3">Recent privacy incidents</th></tr></thead>
            <tbody>
                @forelse ($recentIncidents as $incident)
                    <tr>
                        <td><a href="{{ route('admin.privacy.incidents.show', $incident) }}">#{{ $incident->id }} — {{ $incident->title }}</a></td>
                        <td>{{ $incident->severity }}</td>
                        <td><span class="status {{ Str::lower($incident->status) }}">{{ $incident->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center">No incidents recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-responsive" style="margin-top:16px;">
        <table class="table align-middle">
            <thead><tr><th>Manage</th></tr></thead>
            <tbody>
                <tr><td><a href="{{ route('admin.privacy.notices') }}">Privacy notices &amp; policies</a> · <a href="{{ route('admin.privacy.consents') }}">Consent records</a> · <a href="{{ route('admin.privacy.retention') }}">Retention &amp; disposal policies</a></td></tr>
            </tbody>
        </table>
    </div>

@endsection
