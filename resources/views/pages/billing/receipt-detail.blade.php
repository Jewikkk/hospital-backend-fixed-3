@extends('layouts.app')

@section('title', 'Receipt ' . $payment->receipt_no)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claim-detail.css') }}">
@endpush

@section('content')

    <div class="cd-header-row">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Receipt Detail</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $payment->receipt_no }}</span>
            </p>
        </div>
        <div class="cd-header-actions">
            <a href="{{ url()->previous() }}" class="btn-cdoc-outline"><i class="fa-solid fa-arrow-left"></i> Back to List</a>
        </div>
    </div>

    @php
        $isReversal = $payment->status === 'Refunded';
        $isVoidReversal = $isReversal && $payment->payment_method === 'Void';
        $reversalLabel = $isVoidReversal ? ' — Void' : ($isReversal ? ' — Refund' : '');
        $linkedInvoiceLabel = $payment->invoice
            ? $payment->invoice->invoice_no . ($payment->invoice->trashed() ? ' (Voided)' : '')
            : '-';
    @endphp

    <div class="cd-detail-grid">

        <div class="cd-main-col">

            <div class="cd-card">
                <div class="cd-card-header">
                    <h4>Receipt Information</h4>
                    <span class="cd-status-pill {{ Str::lower($payment->status) }}">{{ $payment->status }}{{ $reversalLabel }}</span>
                </div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Receipt Number</label><strong>{{ $payment->receipt_no }}</strong></div>
                        <div><label>Payment Date</label><strong>{{ \App\Services\LocaleSettings::formatDate($payment->payment_date) }}</strong></div>
                        <div><label>Payment Method</label><strong>{{ $payment->payment_method }}</strong></div>
                        <div><label>Status</label><strong>{{ $payment->status }}{{ $reversalLabel }}</strong></div>
                    </div>
                    @if ($isReversal)
                        <p class="text-muted" style="margin:12px 0 0;">This receipt is a {{ $isVoidReversal ? 'void' : 'refund' }} reversal. It stays listed for audit but is excluded from collection totals.</p>
                    @endif
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Patient Information</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Patient Name</label><strong>{{ $payment->patient->full_name ?? '-' }}</strong></div>
                        <div><label>Patient No.</label><strong>{{ $payment->patient->patient_no ?? '-' }}</strong></div>
                        <div><label>Payer</label><strong>{{ $payment->payer ?? '-' }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Payment Details</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Amount Paid</label><strong class="text-success">{{ \App\Services\LocaleSettings::money($payment->amount_paid) }}</strong></div>
                        <div><label>Linked Invoice</label><strong>{{ $linkedInvoiceLabel }}</strong></div>
                        @if ($payment->invoice)
                            <div><label>Invoice Total</label><strong>{{ \App\Services\LocaleSettings::money($payment->invoice->total_amount) }}</strong></div>
                            <div><label>Invoice Balance</label><strong>{{ \App\Services\LocaleSettings::money($payment->invoice->balance) }}</strong></div>
                        @endif
                    </div>
                </div>
            </div>

        </div>

        <div class="cd-sidebar">
            <div class="cd-side-card">
                <h4>Quick Actions</h4>
                <a href="{{ route('billing.receipts') }}" class="btn-cdoc-outline full-width"><i class="fa-solid fa-arrow-left"></i> Back to Receipts</a>
                @if ($payment->invoice && !$payment->invoice->trashed())
                    <a href="{{ route('billing.invoices.show', $payment->invoice) }}" class="btn-cdoc-outline full-width"><i class="fa-solid fa-file-invoice"></i> View Invoice</a>
                @endif
            </div>
        </div>

    </div>

@endsection
