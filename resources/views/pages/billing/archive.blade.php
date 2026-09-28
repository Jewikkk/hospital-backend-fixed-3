@extends('layouts.app')

@section('title', 'Billing Archive')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/archive.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Billing &amp; Discharge <span class="page-title-sep">/</span> Archive</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Archive</span>
            </p>
        </div>
        <div class="page-header-actions">
            <a href="{{ route('billing.billing') }}" class="btn-outline-pill"><i class="fa-solid fa-arrow-left"></i> Billing</a>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:16px 0;">{{ session('status') }}</div>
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
        Voided invoices are excluded from ledger sums and listings. Restoring (un-voiding) re-admits the invoice into the ledger and requires the same supervisor PIN and reason as voiding. Financial records are never permanently deleted; the original reversal payment is preserved as history.
    </div>

    <form method="GET" action="{{ route('billing.archive') }}" class="archive-search">
        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by invoice no or patient…">
        <button type="submit" class="btn-outline-pill"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>Invoice No</th>
                    <th>Patient</th>
                    <th>Total</th>
                    <th>Paid</th>
                    <th>Status</th>
                    <th>Voided At</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    <tr>
                        <td>{{ $invoice->invoice_no }}</td>
                        <td>
                            @if ($invoice->patient)
                                {{ $invoice->patient->full_name }} <br><small>{{ $invoice->patient->patient_no }}</small>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ number_format((float) $invoice->total_amount, 2) }}</td>
                        <td>{{ number_format((float) $invoice->paid_amount, 2) }}</td>
                        <td><span class="status {{ Str::lower($invoice->status) }}">{{ $invoice->status }}</span></td>
                        <td>{{ $invoice->deleted_at?->format('M d, Y') }} <br><small>{{ $invoice->deleted_at?->format('h:i A') }}</small></td>
                        <td>
                            @canEdit('billing')
                                <button type="button" class="btn-outline-pill" data-bs-toggle="modal" data-bs-target="#restoreInvoiceModal-{{ $invoice->id }}">
                                    <i class="fa-solid fa-rotate-left"></i> Restore
                                </button>

                                {{-- Step-up: same supervisor PIN + reason as voiding (it changes ledger sums). --}}
                                <div class="modal fade" id="restoreInvoiceModal-{{ $invoice->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form action="{{ route('billing.invoices.restore', $invoice) }}" method="POST">
                        @include('partials.idem-key')
                                                @csrf
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Restore invoice {{ $invoice->invoice_no }}</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p>
                                                        This un-voids the invoice and returns it to the billing ledger
                                                        ({{ number_format((float) $invoice->total_amount, 2) }}).
                                                        The original reversal payment is kept as financial history.
                                                    </p>
                                                    <div class="mb-3">
                                                        <label class="form-label">Supervisor PIN</label>
                                                        <input type="password" name="supervisor_pin" class="form-control" autocomplete="off" required minlength="4" maxlength="72">
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Reason (required)</label>
                                                        <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Why is this invoice being restored?"></textarea>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" class="btn btn-primary">Restore invoice</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <span class="text-muted">View only</span>
                            @endcanEdit
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center">No archived (voided) invoices.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-pagination">
        <p>Showing {{ $invoices->firstItem() ?? 0 }} to {{ $invoices->lastItem() ?? 0 }} of {{ number_format($invoices->total()) }} entries</p>
        <div class="pagination-controls">
            @if ($invoices->onFirstPage())
                <span class="page-btn disabled"><i class="fa-solid fa-chevron-left"></i></span>
            @else
                <a class="page-btn" href="{{ $invoices->previousPageUrl() }}"><i class="fa-solid fa-chevron-left"></i></a>
            @endif
            <span class="page-btn active">{{ $invoices->currentPage() }}</span>
            @if ($invoices->hasMorePages())
                <a class="page-btn" href="{{ $invoices->nextPageUrl() }}"><i class="fa-solid fa-chevron-right"></i></a>
            @else
                <span class="page-btn disabled"><i class="fa-solid fa-chevron-right"></i></span>
            @endif
        </div>
    </div>

@endsection
