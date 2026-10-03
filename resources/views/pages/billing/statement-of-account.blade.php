@extends('layouts.app')

@section('title', 'Statement of Account — ' . $patient->full_name)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/claim-detail.css') }}">
    <style>
        .type-badge { display: inline-block; padding: 3px 10px; border-radius: 6px; font-size: 11px; font-weight: 600; }
        .type-badge.invoice { background: #ede9fe; color: #7c3aed; }
        .type-badge.payment { background: #d1fae5; color: #059669; }
        .soa-info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 1.5rem; }
        .soa-info-block label { font-size: 12px; color: var(--text-secondary, #6b7280); display: block; margin-bottom: 2px; }
        .soa-info-block .val { font-size: 14px; font-weight: 600; }
        .soa-totals { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem; }
        .soa-totals-card { border: 1px solid var(--border-color, #e5e7eb); border-radius: 10px; padding: 1rem 1.25rem; text-align: center; }
        .soa-totals-card label { font-size: 12px; color: var(--text-secondary, #6b7280); display: block; margin-bottom: 4px; }
        .soa-totals-card .value { font-size: 20px; font-weight: 700; }
        .soa-totals-card .value.green { color: var(--text-success, #16a34a); }
        .soa-totals-card .value.red { color: var(--text-danger, #dc2626); }
        .soa-outstanding { background: var(--bg-warning, #fefce8); border: 1px solid var(--border-warning, #fde68a); border-radius: 10px; padding: 1rem 1.25rem; text-align: center; margin-bottom: 1.5rem; }
        .soa-outstanding label { font-size: 12px; color: var(--text-warning-dark, #92400e); display: block; margin-bottom: 4px; }
        .soa-outstanding .value { font-size: 24px; font-weight: 700; color: var(--text-warning, #b45309); }
        .soa-footer { text-align: center; font-size: 12px; color: var(--text-secondary, #9ca3af); border-top: 1px solid var(--border-color, #e5e7eb); padding-top: 1rem; margin-top: 2rem; }
        @media print { .cd-header-actions, .btn-cdoc-outline { display: none !important; } }
    </style>
@endpush

@section('content')

    <div class="cd-header-row no-print">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Statement of Account</h1>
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
            <button data-print-target="#soa-printable" data-print-title="STATEMENT OF ACCOUNT" class="btn-cdoc-outline"><i class="fa-solid fa-print"></i> Print</button>
            <a href="{{ route('billing.patient-ledger', $patient) }}" class="btn-cdoc-outline"><i class="fa-solid fa-book"></i> Patient Ledger</a>
            <a href="{{ route('billing.billing') }}" class="btn-cdoc-outline"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </div>
    </div>

    <div class="cd-main-col printable" id="soa-printable">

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

            <div class="soa-totals">
                <div class="soa-totals-card">
                    <label>Total Charges</label>
                    <div class="value red">&#8369;{{ number_format($totalCharges, 2) }}</div>
                </div>
                <div class="soa-totals-card">
                    <label>Total Payments</label>
                    <div class="value green">&#8369;{{ number_format($totalPayments, 2) }}</div>
                </div>
                <div class="soa-totals-card">
                    <label>Insurance Covered</label>
                    <div class="value green">&#8369;{{ number_format($totalInsured, 2) }}</div>
                </div>
            </div>

            <div class="soa-outstanding">
                <label>Outstanding Balance</label>
                <div class="value">&#8369;{{ number_format($outstandingBalance, 2) }}</div>
                <p style="margin:.35rem 0 0;font-size:11px;color:var(--text-secondary)">
                    Charges less payments less insurance approved &mdash; the same figure the discharge clearance screen uses.
                    @if ($unappliedCash > 0)
                        A further &#8369;{{ number_format($unappliedCash, 2) }} was received in advance and is not yet applied to a bill.
                    @endif
                </p>
            </div>

            <div class="cd-card">
                <div class="cd-card-header">
                    <h4>Transaction History</h4>
                    <span style="font-size:12px;color:var(--text-secondary)">{{ $transactions->count() }} transaction(s)</span>
                </div>
                <div class="cd-card-body" style="padding:0;">
                    <table class="cd-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Reference</th>
                                <th>Description</th>
                                <th class="text-end">Debit</th>
                                <th class="text-end">Credit</th>
                                <th class="text-end">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($transactions as $tx)
                                <tr>
                                    <td>{{ $tx['date'] instanceof \Carbon\Carbon ? $tx['date']->format('M d, Y') : $tx['date'] }}</td>
                                    <td><span class="type-badge {{ Str::lower($tx['type']) }}">{{ $tx['type'] }}</span></td>
                                    <td>{{ $tx['reference'] }}</td>
                                    <td>{{ $tx['description'] }}</td>
                                    <td class="text-end">{{ $tx['debit'] > 0 ? '&#8369;' . number_format($tx['debit'], 2) : '-' }}</td>
                                    <td class="text-end text-success">{{ $tx['credit'] > 0 ? '&#8369;' . number_format($tx['credit'], 2) : '-' }}</td>
                                    <td class="text-end" style="font-weight:600">&#8369;{{ number_format($tx['balance'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="text-align:center;padding:2rem;color:var(--text-secondary)">No transactions found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="soa-footer">
                <p>This statement is generated on {{ now()->format('F d, Y \a\t g:i A') }}. For questions regarding this statement, please contact the Billing Department.</p>
            </div>

        </div>

@endsection
