@extends('layouts.app')

@section('title', 'Portal Accounts')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Privacy &amp; Data Protection <span class="page-title-sep">/</span> Portal Accounts</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <a href="{{ route('admin.privacy.index') }}">Privacy &amp; Data Protection</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Portal Accounts</span>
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
        Verify identity out-of-band per hospital procedure first, then link the account to exactly one patient record.
        Linking also activates the account and records a Portal Access consent. Never link without verification.
    </div>

    <form method="GET" action="{{ route('admin.privacy.accounts') }}" class="archive-search">
        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by name or email…">
        <select name="status" class="form-control" style="max-width:200px;">
            <option value="">All statuses</option>
            @foreach (['Pending', 'Active', 'Locked'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Account</th><th>Verified email</th><th>Linked record</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse ($accounts as $account)
                    <tr>
                        <td>{{ $account->name }}<br><small>{{ $account->email }}</small></td>
                        <td>{{ $account->email_verified_at ? 'Yes' : 'No' }}</td>
                        <td>{{ $account->patient?->patient_no ?? '—' }}</td>
                        <td><span class="status {{ Str::lower($account->status) }}">{{ $account->status }}</span></td>
                        <td>
                            <div class="row-actions">
                                <button type="button" data-bs-toggle="modal" data-bs-target="#linkAccountModal-{{ $account->id }}">Link &amp; activate</button>
                                @if ($account->status === 'Locked')
                                    <form action="{{ route('admin.privacy.accounts.unlock', $account) }}" method="POST" style="display:inline;">
                                        @include('partials.idem-key')
                                        @csrf
                                        <button type="submit" data-no-global-action>Unlock</button>
                                    </form>
                                @else
                                    <form action="{{ route('admin.privacy.accounts.lock', $account) }}" method="POST" style="display:inline;">
                                        @include('partials.idem-key')
                                        @csrf
                                        <button type="submit" data-no-global-action>Lock</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center">No portal accounts.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $accounts->firstItem() ?? 0 }} to {{ $accounts->lastItem() ?? 0 }} of {{ number_format($accounts->total()) }} entries</p>
    </div>

    @foreach ($accounts as $account)
        <div class="modal fade" id="linkAccountModal-{{ $account->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('admin.privacy.accounts.link', $account) }}" method="POST">
                        @include('partials.idem-key')
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Link {{ $account->email }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>Confirm identity was verified per hospital procedure, then enter the verified patient record ID (internal).</p>
                            <div class="mb-3"><label class="form-label">Patient ID (internal) <span class="text-danger">*</span></label><input type="number" name="patient_id" class="form-control" required min="1"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" data-no-global-action>Link &amp; activate</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

@endsection
