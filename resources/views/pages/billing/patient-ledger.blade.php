@extends('layouts.app')

@section('title', 'Patient Ledger — ' . $patient->full_name)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claim-detail.css') }}">
    <style>
        .ledger-balance-positive { color: var(--text-success, #16a34a); }
        .ledger-balance-negative { color: var(--text-danger, #dc2626); }
        .ledger-summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; margin-bottom: 1.5rem; }
        .ledger-summary-card { background: var(--bg-card, #fff); border: 1px solid var(--border-color, #e5e7eb); border-radius: 10px; padding: 1rem 1.25rem; }
        .ledger-summary-card label { font-size: 12px; color: var(--text-secondary, #6b7280); display: block; margin-bottom: 4px; }
        .ledger-summary-card .value { font-size: 20px; font-weight: 700; }
        .ledger-summary-card .value.green { color: var(--text-success, #16a34a); }
        .ledger-summary-card .value.orange { color: var(--text-warning, #f59e0b); }
        .ledger-summary-card .value.red { color: var(--text-danger, #dc2626); }

        .ledger-window { display: flex; align-items: flex-end; gap: .75rem; flex-wrap: wrap; margin-bottom: 1rem; }
        .ledger-window .field label { font-size: 11px; color: var(--text-secondary, #6b7280); display: block; margin-bottom: 3px; text-transform: uppercase; letter-spacing: .04em; }
        .ledger-window .field input { padding: 7px 10px; border: 1px solid var(--border-color, #e5e7eb); border-radius: 8px; font-size: 13px; background: #fff; }
        .ledger-window .field input:focus { outline: 2px solid var(--primary-light, #e2f4ed); border-color: var(--primary, #15803d); }
        .ledger-window-actions { display: flex; gap: .5rem; align-items: center; }
        .ledger-window .btn { padding: 7px 14px; border-radius: 8px; font-size: 13px; border: 1px solid var(--border-color, #e5e7eb); background: #fff; cursor: pointer; }
        .ledger-window .btn-primary { background: var(--primary, #15803d); border-color: var(--primary, #15803d); color: #fff; }
        .ledger-window-note { font-size: 11px; color: var(--text-secondary, #6b7280); margin: 0 0 1.25rem; }
        .ledger-window-note strong { color: var(--text-dark, #111827); }

        .stay-group { border: 1px solid var(--border-color, #e5e7eb); border-radius: 12px; margin-bottom: 1rem; overflow: hidden; background: var(--bg-card, #fff); }
        .stay-group-head { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: .75rem 1rem; background: var(--bg-table-header, #f9fafb); border-bottom: 1px solid var(--border-color, #e5e7eb); flex-wrap: wrap; }
        .stay-group-title { font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: .5rem; }
        .stay-group-meta { font-size: 11px; color: var(--text-secondary, #6b7280); margin-top: 2px; }
        .stay-group-figures { display: flex; gap: 1.25rem; font-size: 12px; }
        .stay-group-figures span { color: var(--text-secondary, #6b7280); }
        .stay-group-figures strong { display: block; font-size: 14px; color: var(--text-dark, #111827); font-variant-numeric: tabular-nums; }

        .ledger-table { width: 100%; border-collapse: collapse; }
        .ledger-table th { background: transparent; padding: 8px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: .03em; color: var(--text-secondary, #6b7280); border-bottom: 1px solid #f3f4f6; text-align: left; }
        .ledger-table td { padding: 10px 12px; border-bottom: 1px solid #f9fafb; font-size: 13px; }
        .ledger-table tr:last-child td { border-bottom: none; }
        .ledger-table .debit { color: var(--text-danger, #dc2626); }
        .ledger-table .credit { color: var(--text-success, #16a34a); }
        .ledger-table .type-badge { display: inline-block; padding: 2px 8px; border-radius: 6px; font-size: 11px; font-weight: 600; }
        .ledger-table .type-badge.invoice { background: #ede9fe; color: #7c3aed; }
        .ledger-table .type-badge.payment { background: #d1fae5; color: #059669; }
        .ledger-table .type-badge.reversal { background: #fee2e2; color: #b91c1c; }
        .ledger-table .type-badge.insurance-credit { background: #e0f2fe; color: #0369a1; }
        .ledger-empty { text-align: center; padding: 2.5rem 1rem; color: var(--text-secondary, #6b7280); font-size: 13px; }
        @media print {
            .cd-header-actions, .btn-cdoc-outline, .ledger-window { display: none !important; }
            .stay-group { break-inside: avoid; border-color: #ddd; }
        }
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

    {{-- The ledger is the working view: money grouped by the hospital stay it
         belongs to, so a charge can be traced to an admission without leaving
         the page. The patient-facing statement is a separate document. --}}
    <p class="no-print" style="font-size:12px;color:var(--text-secondary);margin:-.5rem 0 1rem">
        Working account, grouped by hospital stay. For the formal statement to
        hand a patient, use the <a href="{{ route('billing.statement-of-account', $patient) }}">Statement of Account</a>.
    </p>

    <div class="cd-main-col printable" id="ledger-printable">

        <div class="cd-card no-print" style="margin-bottom:1.25rem">
            <div class="cd-card-header"><h4>Date Range</h4></div>
            <div class="cd-card-body">
                <form method="GET" action="{{ route('billing.patient-ledger', $patient) }}" class="ledger-window">
                    <div class="field">
                        <label for="ledgerFrom">From</label>
                        <input type="date" id="ledgerFrom" name="date_from" value="{{ request('date_from') }}">
                    </div>
                    <div class="field">
                        <label for="ledgerTo">To</label>
                        <input type="date" id="ledgerTo" name="date_to" value="{{ request('date_to') }}">
                    </div>
                    <div class="ledger-window-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Apply</button>
                        @if (request('date_from') || request('date_to'))
                            <a href="{{ route('billing.patient-ledger', $patient) }}" class="btn">Clear</a>
                        @endif
                    </div>
                </form>
                <p class="ledger-window-note">
                    Showing <strong>{{ $windowLabel }}</strong>
                    @if ($openingBalance != 0.0)
                        &mdash; brought forward from earlier activity of
                        <strong>&#8369;{{ number_format(abs($openingBalance), 2) }} {{ $openingBalance > 0 ? 'owed' : 'in credit' }}</strong>.
                    @endif
                    @if ($windowExcludedCount > 0)
                        <br>{{ $windowExcludedCount }} transaction(s) outside this range are hidden.
                    @endif
                </p>
            </div>
        </div>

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

        @forelse ($stays as $stay)
            <div class="stay-group">
                <div class="stay-group-head">
                    <div>
                        <div class="stay-group-title">
                            <i class="fa-solid {{ $stay['unallocated'] ? 'fa-circle-question' : 'fa-hospital' }}"></i>
                            {{ $stay['label'] }}
                        </div>
                        <div class="stay-group-meta">
                            @if ($stay['department'])
                                {{ $stay['department'] }}
                                @if ($stay['admitted_at']) &bull; admitted {{ $stay['admitted_at']->format('M d, Y') }}@endif
                                @if ($stay['discharged_at']) &bull; discharged {{ $stay['discharged_at']->format('M d, Y') }}@endif
                            @else
                                Not tied to a hospital stay, so it does not appear in any stay's subtotal
                            @endif
                        </div>
                    </div>
                    <div class="stay-group-figures">
                        <div><span>Charges</span><strong>&#8369;{{ number_format($stay['charges'], 2) }}</strong></div>
                        <div><span>Credits</span><strong>&#8369;{{ number_format($stay['credits'], 2) }}</strong></div>
                        <div><span>Net for stay</span><strong>&#8369;{{ number_format($stay['balance'], 2) }}</strong></div>
                    </div>
                </div>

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
                        @foreach ($stay['transactions'] as $tx)
                            <tr>
                                <td>{{ $tx['date'] instanceof \Carbon\Carbon ? $tx['date']->format('M d, Y') : $tx['date'] }}</td>
                                <td><span class="type-badge {{ Str::lower(str_replace(' ', '-', $tx['type'])) }}">{{ $tx['type'] }}</span></td>
                                <td>{{ $tx['reference'] }}</td>
                                <td>{{ $tx['description'] }}</td>
                                <td class="debit" style="text-align:right">{{ $tx['debit'] > 0 ? '&#8369;' . number_format($tx['debit'], 2) : '-' }}</td>
                                <td class="credit" style="text-align:right">{{ $tx['credit'] > 0 ? '&#8369;' . number_format($tx['credit'], 2) : '-' }}</td>
                                <td style="text-align:right;font-weight:600" class="{{ $tx['balance'] >= 0 ? 'ledger-balance-positive' : 'ledger-balance-negative' }}">&#8369;{{ number_format($tx['balance'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <div class="stay-group">
                <p class="ledger-empty">
                    @if ($windowExcludedCount > 0)
                        No transactions fall inside the selected date range. {{ $windowExcludedCount }} transaction(s) are hidden by the filter.
                    @else
                        No transactions found for this patient.
                    @endif
                </p>
            </div>
        @endforelse

    </div>

@endsection