@extends('layouts.app')

@section('title', 'Retention & Disposal Policies')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Privacy &amp; Data Protection <span class="page-title-sep">/</span> Retention &amp; Disposal</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('admin.privacy.index') }}">Privacy &amp; Data Protection</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Retention</span>
            </p>
        </div>
        <div class="page-header-actions">
            <button class="btn-outline-pill" data-bs-toggle="modal" data-bs-target="#retentionModal"><i class="fa-solid fa-plus"></i> New rule</button>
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
        Documented rules only — enforcement stays with the existing jobs (archive-only patients/invoices, audit retention, backup pruning).
        A rule governs disposal only after DPO sign-off is recorded.
    </div>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Record type</th><th>Retention period</th><th>Archival rule</th><th>Disposal</th><th>DPO sign-off</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse ($policies as $policy)
                    <tr>
                        <td>{{ $policy->record_type }}</td>
                        <td>{{ $policy->retention_period }}</td>
                        <td style="white-space:normal;">{{ $policy->archival_rule ?? '—' }}</td>
                        <td style="white-space:normal;">{{ $policy->disposal_procedure ?? '—' }}</td>
                        <td>
                            @if ($policy->dpo_signed_at)
                                <span class="status active">{{ $policy->dpo_sign_off }} · {{ $policy->dpo_signed_at->format('M d, Y') }}</span>
                            @else
                                <span class="status draft">Awaiting DPO</span>
                            @endif
                        </td>
                        <td>
                            @unless ($policy->dpo_signed_at)
                                <form action="{{ route('admin.privacy.retention.sign', $policy) }}" method="POST" style="display:inline;">
                                    @include('partials.idem-key')
                                    @csrf
                                    <button type="submit" class="btn-outline-pill" data-no-global-action>Record DPO sign-off</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                    @if ($policy->legal_basis_note)
                        <tr><td colspan="6"><small>Basis note: {{ $policy->legal_basis_note }}</small></td></tr>
                    @endif
                @empty
                    <tr><td colspan="6" class="text-center">No retention rules documented yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $policies->firstItem() ?? 0 }} to {{ $policies->lastItem() ?? 0 }} of {{ number_format($policies->total()) }} entries</p>
    </div>

    <div class="modal fade" id="retentionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('admin.privacy.retention.store') }}" method="POST">
                    @include('partials.idem-key')
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">New retention rule</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3"><label class="form-label">Record type <span class="text-danger">*</span></label><input type="text" name="record_type" class="form-control" required maxlength="255" placeholder="e.g. Patient records"></div>
                        <div class="mb-3"><label class="form-label">Retention period <span class="text-danger">*</span></label><input type="text" name="retention_period" class="form-control" required maxlength="255" placeholder="e.g. 15 years after last visit"></div>
                        <div class="mb-3"><label class="form-label">Archival rule</label><textarea name="archival_rule" class="form-control" rows="2"></textarea></div>
                        <div class="mb-3"><label class="form-label">Disposal procedure</label><textarea name="disposal_procedure" class="form-control" rows="2"></textarea></div>
                        <div class="mb-3"><label class="form-label">Legal basis note</label><input type="text" name="legal_basis_note" class="form-control" maxlength="500"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Save rule</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection
