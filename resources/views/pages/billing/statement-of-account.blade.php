@extends('layouts.app')

@section('title', 'Statement of Account — ' . $patient->full_name)

@push('styles')
    <style>
        .soa-container { max-width: 900px; margin: 0 auto; }
        .soa-header { text-align: center; margin-bottom: 2rem; border-bottom: 3px solid var(--primary-color, #2563eb); padding-bottom: 1.5rem; }
        .soa-header h1 { font-size: 22px; margin-bottom: 4px; }
        .soa-header .soa-subtitle { font-size: 13px; color: var(--text-secondary, #6b7280); }
        .soa-info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 1.5rem; }
        .soa-info-block label { font-size: 12px; color: var(--text-secondary, #6b7280); display: block; margin-bottom: 2px; }
        .soa-info-block .val { font-size: 14px; font-weight: 600; }
        .soa-table { width: 100%; border-collapse: collapse; margin-bottom: 1.5rem; }
        .soa-table th { background: #f9fafb; padding: 10px 12px; font-size: 12px; text-transform: uppercase; color: #6b7280; border-bottom: 2px solid #e5e7eb; text-align: left; }
        .soa-table td { padding: 10px 12px; border-bottom: 1px solid #f3f4f6; font-size: 13px; }
        .soa-table tr:last-child td { border-bottom: none; }
        .soa-table .type-badge { display: inline-block; padding: 2px 8px; border-radius: 6px; font-size: 11px; font-weight: 600; }
        .soa-table .type-badge.invoice { background: #ede9fe; color: #7c3aed; }
        .soa-table .type-badge.payment { background: #d1fae5; color: #059669; }
        .soa-totals { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem; }
        .soa-totals-card { border: 1px solid #e5e7eb; border-radius: 10px; padding: 1rem 1.25rem; text-align: center; }
        .soa-totals-card label { font-size: 12px; color: #6b7280; display: block; margin-bottom: 4px; }
        .soa-totals-card .value { font-size: 20px; font-weight: 700; }
        .soa-totals-card .value.green { color: #16a34a; }
        .soa-totals-card .value.red { color: #dc2626; }
        .soa-outstanding { background: #fefce8; border: 1px solid #fde68a; border-radius: 10px; padding: 1rem 1.25rem; text-align: center; margin-bottom: 1.5rem; }
        .soa-outstanding label { font-size: 12px; color: #92400e; display: block; margin-bottom: 4px; }
        .soa-outstanding .value { font-size: 24px; font-weight: 700; color: #b45309; }
        .soa-footer { text-align: center; font-size: 12px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 1rem; margin-top: 2rem; }
        @media print { .soa-no-print { display: none !important; } .soa-container { max-width: 100%; padding: 0; } body { background: #fff !important; } }
    </style>
@endpush

@section('content')

    <div class="soa-container soa-no-print" style="margin-bottom:1.5rem;">
        <div class="cd-header-row">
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
                <button onclick="window.print()" class="btn-cdoc-outline"><i class="fa-solid fa-print"></i> Print Statement</button>
                <a href="{{ route('billing.patient-ledger', $patient) }}" class="btn-cdoc-outline"><i class="fa-solid fa-book"></i> Patient Ledger</a>
                <a href="{{ route('billing.billing') }}" class="btn-cdoc-outline"><i class="fa-solid fa-arrow-left"></i> Back to Billing</a>
            </div>
        </div>
    </div>

    <div class="soa-container">

        <div class="soa-header">
            <h1>Statement of Account</h1>
            <p class="soa-subtitle">Hospital Backend — Patient Financial Statement</p>
        </div>

        <div class="soa-info-grid">
            <div class="soa-info-block">
                <label>Patient Name</label>
                <div class="val">{{ $patient->full_name }}</div>
            </div>
            <div class="soa-info-block">
                <label>Patient No.</label>
                <div class="val">{{ $patient->patient_no ?? '-' }}</div>
            </div>
            <div class="soa-info-block">
                <label>Gender</label>
                <div class="val">{{ $patient->gender ?? '-' }}</div>
            </div>
            <div class="soa-info-block">
                <label>Age</label>
                <div class="val">{{ $patient->age ?? '-' }} years</div>
            </div>
        </div>

        <table class="soa-table">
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
                        <td style="text-align:right">{{ $tx['debit'] > 0 ? '₱' . number_format($tx['debit'], 2) : '-' }}</td>
                        <td style="text-align:right;color:#16a34a">{{ $tx['credit'] > 0 ? '₱' . number_format($tx['credit'], 2) : '-' }}</td>
                        <td style="text-align:right;font-weight:600">₱{{ number_format($tx['balance'], 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align:center;padding:2rem;color:#6b7280">No transactions found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="soa-totals">
            <div class="soa-totals-card">
                <label>Total Charges</label>
                <div class="value red">₱{{ number_format($totalCharges, 2) }}</div>
            </div>
            <div class="soa-totals-card">
                <label>Total Payments</label>
                <div class="value green">₱{{ number_format($totalPayments, 2) }}</div>
            </div>
        </div>

        <div class="soa-outstanding">
            <label>Outstanding Balance</label>
            <div class="value">₱{{ number_format($outstandingBalance, 2) }}</div>
        </div>

        <div class="soa-footer">
            <p>This statement is generated on {{ now()->format('F d, Y \a\t g:i A') }}. For questions regarding this statement, please contact the Billing Department.</p>
        </div>

    </div>

@endsection
