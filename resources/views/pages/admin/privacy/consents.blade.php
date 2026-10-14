@extends('layouts.app')

@section('title', 'Consent Records')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Privacy &amp; Data Protection <span class="page-title-sep">/</span> Consent Records</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('admin.privacy.index') }}">Privacy &amp; Data Protection</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Consents</span>
            </p>
        </div>
        <div class="page-header-actions">
            <button class="btn-outline-pill" data-bs-toggle="modal" data-bs-target="#consentModal"><i class="fa-solid fa-plus"></i> Record consent</button>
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
        Consent is recorded where required and is not the sole basis for every processing activity — see the published notice for the other bases.
    </div>

    <form method="GET" action="{{ route('admin.privacy.consents') }}" class="archive-search">
        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by patient…">
        <select name="type" class="form-control" style="max-width:220px;">
            <option value="">All types</option>
            @foreach (['Treatment', 'Portal Access', 'Disclosure Authorization'] as $type)
                <option value="{{ $type }}" @selected(request('type') === $type)>{{ $type }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Patient</th><th>Type</th><th>Notice version</th><th>Channel</th><th>Granted</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($consents as $consent)
                    <tr>
                        <td>{{ $consent->patient->full_name ?? '' }}<br><small>{{ $consent->patient->patient_no ?? '' }}</small></td>
                        <td>{{ $consent->type }}</td>
                        <td>{{ $consent->notice_version ?? '—' }}</td>
                        <td>{{ $consent->channel ?? '—' }}<br><small>{{ $consent->recorded_by ?? '' }}</small></td>
                        <td>{{ $consent->granted_at?->format('M d, Y') ?? '—' }}</td>
                        <td>
                            @if ($consent->isWithdrawn())
                                <span class="status rejected">Withdrawn {{ $consent->withdrawn_at?->format('M d, Y') }}</span>
                            @else
                                <span class="status active">Active</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center">No consent records.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $consents->firstItem() ?? 0 }} to {{ $consents->lastItem() ?? 0 }} of {{ number_format($consents->total()) }} entries</p>
    </div>

    <div class="modal fade" id="consentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('admin.privacy.consents.store') }}" method="POST">
                    @include('partials.idem-key')
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Record consent</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3"><label class="form-label">Patient ID (internal)</label><input type="number" name="patient_id" class="form-control" required min="1"></div>
                        <div class="mb-3">
                            <label class="form-label">Type</label>
                            <select name="type" class="form-control" required>
                                <option value="Treatment">Treatment</option>
                                <option value="Portal Access">Portal Access</option>
                                <option value="Disclosure Authorization">Disclosure Authorization</option>
                            </select>
                        </div>
                        <div class="mb-3"><label class="form-label">Channel</label><input type="text" name="channel" class="form-control" maxlength="100" placeholder="In person"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Record consent</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection
