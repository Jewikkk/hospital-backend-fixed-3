@extends('layouts.app')

@section('title', 'Invoice ' . $invoice->invoice_no)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/claim-detail.css') }}">
@endpush

@section('content')

    <div class="cd-header-row">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Invoice Detail</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $invoice->invoice_no }}</span>
            </p>
        </div>
        <div class="cd-header-actions">
            <a href="{{ url()->previous() }}" class="btn-cdoc-outline"><i class="fa-solid fa-arrow-left"></i> Back to List</a>
        </div>
    </div>

    <div class="cd-detail-grid">

        <div class="cd-main-col">

            <div class="cd-card">
                <div class="cd-card-header">
                    <h4>Invoice Information</h4>
                    <span class="cd-status-pill {{ Str::lower($invoice->status) }}">{{ $invoice->status }}</span>
                </div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Invoice Number</label><strong>{{ $invoice->invoice_no }}</strong></div>
                        <div><label>Invoice Date</label><strong>{{ $invoice->invoice_date ? $invoice->invoice_date->format('M d, Y') : '-' }}</strong></div>
                        <div><label>Department</label><strong>{{ $invoice->department }}</strong></div>
                        <div><label>Status</label><strong>{{ $invoice->status }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Patient Information</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Patient Name</label><strong>{{ $invoice->patient->full_name ?? '-' }}</strong></div>
                        <div><label>Patient No.</label><strong>{{ $invoice->patient->patient_no ?? '-' }}</strong></div>
                        <div><label>Admission</label><strong>{{ $invoice->admission ? $invoice->admission->id : '-' }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Financial Summary</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Total Amount</label><strong>&#8369;{{ number_format($invoice->total_amount, 2) }}</strong></div>
                        <div><label>Paid Amount</label><strong class="text-success">&#8369;{{ number_format($invoice->paid_amount, 2) }}</strong></div>
                        <div><label>Balance</label><strong class="text-danger">&#8369;{{ number_format($invoice->balance, 2) }}</strong></div>
                    </div>
                </div>
            </div>

            @if ($invoice->items->count())
                <div class="cd-card">
                    <div class="cd-card-header"><h4>Line Items ({{ $invoice->items->count() }})</h4></div>
                    <div class="cd-card-body">
                        <table class="cd-table">
                            <thead><tr><th>Description</th><th class="text-end">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($invoice->items as $item)
                                    <tr>
                                        <td>{{ $item->description }}</td>
                                        <td class="text-end">&#8369;{{ number_format($item->amount, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr><td><strong>Total</strong></td><td class="text-end"><strong>&#8369;{{ number_format($invoice->total_amount, 2) }}</strong></td></tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            @endif

        </div>

        <div class="cd-sidebar">
            <div class="cd-side-card">
                <h4>Quick Actions</h4>
                <a href="{{ route('billing.billing') }}" class="btn-cdoc-outline full-width"><i class="fa-solid fa-arrow-left"></i> Back to Invoices</a>
            </div>
        </div>

    </div>

@endsection
