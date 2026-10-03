@extends('layouts.app')

@section('title', 'Patient Ledger — ' . $patient->full_name)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/claim-detail.css') }}">
    <style>
        .ledger-balance-positive { color: var(--text-success, #16a34a); }
        .ledger-balance-negative { color: var(--text-danger, #dc2626); }
        .ledger-summary-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-bottom: 1.5rem; }
        .ledger-summary-card { background: var(--bg-card, #fff); border: 1px solid var(--border-color, #e5e7eb); border-radius: 10px; padding: 1rem 1.25rem; }
        .ledger-summary-card label { font-size: 12px; color: var(--text-secondary, #6b7280); display: block; margin-bottom: 4px; }
        .ledger-summary-card .value { font-size: 20px; font-weight: 700; }
        .ledger-summary-card .value.green { color: var(--text-success, #16a34a); }
        .ledger-summary-card .value.orange { color: var(--text-warning, #f59e0b); }
        .ledger-summary-card .value.red { color: var(--text-danger, #dc2626); }
        .ledger-table { width: 100%; border-collapse: collapse; }
        .ledger-table th { background: var(--bg-table-header, #f9fafb); padding: 10px 12px; font-size: 12px; text-transform: uppercase; color: var(--text-secondary, #6b7280); border-bottom: 1px solid var(--border-color, #e5e7eb); text-align: left; }
        .ledger-table td { padding: 12px; border-bottom: 1px solid var(--border-color, #f3f4f6); font-size: 13px; }
        .ledger-table tr:last-child td { border-bottom: none; }
        .ledger-table .debit { color: var(--text-danger, #dc2626); }
        .ledger-table .credit { color: var(--text-success, #16a34a); }
        .ledger-table .type-badge { display: inline-block; padding: 2px 8px; border-radius: 6px; font-size: 11px; font-weight: 600; }
        .ledger-table .type-badge.invoice { background: #ede9fe; color: #7c3aed; }
        .ledger-table .type-badge.payment { background: #d1fae5; color: #059669; }
        @media print { .cd-header-actions, .btn-cdoc-outline { display: none !important; } }
    </style>
@endpush

@section('content')

    <div class="cd-header-row no-print">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Patient Ledger</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $patient->full_name }}</span>
            </p>
        </div>
        <div class="cd-header-actions">
            <button data-print-target="#ledger-printable" data-print-title="PATIENT LEDGER" class="btn-cdoc-outline"><i class="fa-solid fa-print"></i> Print</button>
            <a href="{{ route('billing.statement-of-account', $patient) }}" class="btn-cdoc-outline"><i class="fa-regular fa-file-lines"></i> Statement of Account</a>
            <a href="{{ route('billing.billing') }}" class="btn-cdoc-outline"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </div>
    </div>

    <div class="cd-main-col printable" id="ledger-printable">

            <div class="cd-card">
                <div class="cd-card-header"><h4>Patient Information</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Patient Name</label><strong>{{ $patient->full_name }}</strong></div>
                        <div><label>Patient No.</label><strong>{{ $patient->patient_no ?? '-' }}</strong></div>
                        <div><label>Gender</label><strong>{{ $patient->gender ?? '-' }}</strong></div>
                        <div><label>Age</label><strong>{{ $patient->age ?? '-' }} years</strong></div>
                    </div>
                </div>
            </div>

            <div class="ledger-summary-grid">
                <div class="ledger-summary-card">
                    <label>Total Charges</label>
                    <div class="value red">&#8369;{{ number_format($totalCharges, 2) }}</div>
                </div>
                <div class="ledger-summary-card">
                    <label>Total Payments</label>
                    <div class="value green">&#8369;{{ number_format($totalPayments, 2) }}</div>
                </div>
                <div class="ledger-summary-card">
                    <label>Insurance Covered</label>
                    <div class="value green">&#8369;{{ number_format($totalInsured, 2) }}</div>
                </div>
                <div class="ledger-summary-card">
                    <label>Outstanding Balance</label>
                    <div class="value {{ $outstandingBalance > 0 ? 'orange' : 'green' }}">&#8369;{{ number_format($outstandingBalance, 2) }}</div>
                </div>
            </div>

            <p style="margin:.25rem 0 1rem;font-size:11px;color:var(--text-secondary)">
                The balance is charges less payments less insurance approved &mdash; the same figure the discharge clearance screen uses.
                @if ($unappliedCash > 0)
                    A further &#8369;{{ number_format($unappliedCash, 2) }} was received in advance and is not yet applied to a bill.
                @endif
            </p>

            <div class="cd-card">
                <div class="cd-card-header">
                    <h4>Transaction History</h4>
                    <span style="font-size:12px;color:var(--text-secondary)">{{ $transactions->count() }} transaction(s)</span>
                </div>
                <div class="cd-card-body" style="padding:0;">
                    <table class="ledger-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Reference</th>
                                <th>Description</th>
                                <th style="text-align:right">Debit</th>
                                <th style="text-align:right">Credit</th>
                                <th style="text-align:right">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($transactions as $tx)
                                <tr>
                                    <td>{{ $tx['date'] instanceof \Carbon\Carbon ? $tx['date']->format('M d, Y') : $tx['date'] }}</td>
                                    <td><span class="type-badge {{ Str::lower($tx['type']) }}">{{ $tx['type'] }}</span></td>
                                    <td>{{ $tx['reference'] }}</td>
                                    <td>{{ $tx['description'] }}</td>
                                    <td class="debit" style="text-align:right">{{ $tx['debit'] > 0 ? '&#8369;' . number_format($tx['debit'], 2) : '-' }}</td>
                                    <td class="credit" style="text-align:right">{{ $tx['credit'] > 0 ? '&#8369;' . number_format($tx['credit'], 2) : '-' }}</td>
                                    <td style="text-align:right;font-weight:600" class="{{ $tx['balance'] >= 0 ? 'ledger-balance-positive' : 'ledger-balance-negative' }}">&#8369;{{ number_format($tx['balance'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="text-align:center;padding:2rem;color:var(--text-secondary)">No transactions found for this patient.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

@endsection
