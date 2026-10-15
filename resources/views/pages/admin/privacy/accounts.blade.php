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
        <strong>Verification procedure:</strong> (1) the patient requests access and verifies their email;
        (2) verify identity out-of-band per hospital procedure; (3) search the record below and link exactly one
        patient — linking also activates the account and records a Portal Access consent.
        Never link without verification.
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
            <thead><tr><th>Account</th><th>Verification</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse ($accounts as $account)
                    <tr>
                        <td>{{ $account->name }}<br><small>{{ $account->email }}</small></td>
                        <td>
                            @if ($account->patient)
                                <span class="status active">Linked · {{ $account->patient->patient_no }}</span>
                            @elseif ($account->email_verified_at)
                                <span class="status pending">Email verified · awaiting link</span>
                            @else
                                <span class="status draft">Email unverified · unlinked</span>
                            @endif
                        </td>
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
                    <form action="{{ route('admin.privacy.accounts.link', $account) }}" method="POST" class="link-account-form" data-search-url="{{ route('admin.privacy.patients.search') }}">
                        @include('partials.idem-key')
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Link {{ $account->email }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>Search the verified patient record by number or name, confirm identity (birth date, gender), then link. Linking activates the account.</p>
                            <div class="mb-3">
                                <label class="form-label">Search patient <span class="text-danger">*</span></label>
                                <input type="text" class="form-control patient-search" placeholder="Patient number or name (min. 2 characters)" autocomplete="off">
                            </div>
                            <div class="list-group patient-results mb-3"></div>
                            <input type="hidden" name="patient_id" class="patient-id" value="">
                            <p class="patient-chosen" style="font-size:13px;"></p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" data-no-global-action disabled>Link &amp; activate</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.link-account-form').forEach(function (form) {
        var searchUrl = form.getAttribute('data-search-url');
        var input = form.querySelector('.patient-search');
        var results = form.querySelector('.patient-results');
        var hidden = form.querySelector('.patient-id');
        var chosen = form.querySelector('.patient-chosen');
        var submit = form.querySelector('button[type="submit"]');
        var timer = null;

        function render(list) {
            results.innerHTML = '';
            if (!list.length) {
                results.innerHTML = '<p class="text-muted" style="font-size:12.5px;">No matching patients.</p>';
                return;
            }
            list.forEach(function (p) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'list-group-item list-group-item-action';
                btn.textContent = p.patient_no + ' — ' + p.full_name + ' (' + (p.birth_date || '—') + ', ' + (p.gender || '—') + ')';
                btn.addEventListener('click', function () {
                    hidden.value = p.id;
                    chosen.textContent = 'Selected: ' + p.patient_no + ' — ' + p.full_name;
                    submit.disabled = false;
                    results.innerHTML = '';
                });
                results.appendChild(btn);
            });
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            hidden.value = '';
            chosen.textContent = '';
            submit.disabled = true;
            var q = input.value.trim();
            if (q.length < 2) { results.innerHTML = ''; return; }
            timer = setTimeout(function () {
                fetch(searchUrl + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                    .then(function (res) { return res.ok ? res.json() : { patients: [] }; })
                    .then(function (data) { render(data.patients || []); })
                    .catch(function () { results.innerHTML = ''; });
            }, 300);
        });
    });
});
</script>
@endpush
