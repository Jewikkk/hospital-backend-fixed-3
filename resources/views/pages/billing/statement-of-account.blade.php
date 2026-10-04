@extends('layouts.app')

@section('title', 'Statement of Account — ' . $patient->full_name)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claim-detail.css') }}">
    <style>
        .soa-info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 1.5rem; }
        .soa-info-block label { font-size: 12px; color: var(--text-secondary, #6b7280); display: block; margin-bottom: 2px; }
        .soa-info-block .val { font-size: 14px; font-weight: 600; }
        .soa-totals { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem; }
        .soa-totals-card { border: 1px solid var(--border-color, #e5e7eb); border-radius: 10px; padding: 1rem 1.25rem; text-align: center; }
        .soa-totals-card label { font-size: 12px; color: var(--text-secondary, #6b7280); display: block; margin-bottom: 4px; }
        .soa-totals-card .value { font-size: 20px; font-weight: 700; }
        .soa-totals-card .value.green { color: var(--text-success, #16a34a); }
        .soa-totals-card .value.red { color: var(--text-danger, #dc2626); }
        .soa-outstanding { background: var(--bg-warning, #fefce8); border: 1px solid var(--border-warning, #fde68a); border-radius: 10px; padding: 1rem 1.25rem; text-align: center; margin-bottom: 1.5rem; }
        .soa-outstanding label { font-size: 12px; color: var(--text-warning-dark, #92400e); display: block; margin-bottom: 4px; }
        .soa-outstanding .value { font-size: 24px; font-weight: 700; color: var(--text-warning, #b45309); }
        .soa-outstanding .reconcile { font-size: 11px; margin-top: .4rem; }

        .soa-aging { display: grid; grid-template-columns: repeat(5, 1fr); gap: .75rem; margin-bottom: 1.5rem; }
        .soa-aging-cell { border: 1px solid var(--border-color, #e5e7eb); border-radius: 10px; padding: .75rem .5rem; text-align: center; }
        .soa-aging-cell .bucket { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--text-secondary, #6b7280); display: block; }
        .soa-aging-cell .amount { font-size: 16px; font-weight: 700; display: block; margin-top: 2px; }
        .soa-aging-cell.zero .amount { color: var(--text-secondary, #9ca3af); font-weight: 600; }
        .soa-aging-cell.oldest { border-color: var(--border-danger, #fecaca); background: var(--bg-danger-subtle, #fef2f2); }

        .soa-table { width: 100%; border-collapse: collapse; }
        .soa-table th { background: var(--bg-table-header, #f9fafb); padding: 10px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: .03em; color: var(--text-secondary, #6b7280); border-bottom: 1px solid var(--border-color, #e5e7eb); text-align: left; }
        .soa-table td { padding: 10px 12px; border-bottom: 1px solid #f3f4f6; font-size: 13px; }
        .soa-table tr.settled td { color: var(--text-secondary, #6b7280); }
        .soa-table .num { text-align: right; font-variant-numeric: tabular-nums; }
        .soa-table .due { color: var(--text-danger, #dc2626); font-weight: 600; }
        .soa-table .settled-mark { color: var(--text-success, #16a34a); font-weight: 600; }

        .soa-terms { margin-top: 1.5rem; font-size: 12px; color: var(--text-secondary, #6b7280); border-top: 1px solid var(--border-color, #e5e7eb); padding-top: 1rem; }
        .soa-terms ul { margin: .5rem 0 0; padding-left: 18px; }
        .soa-signature { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-top: 2rem; }
        .soa-signature .line { border-top: 1px solid var(--border-color, #e5e7eb); padding-top: .4rem; font-size: 11px; color: var(--text-secondary, #9ca3af); }
        .soa-footer { text-align: center; font-size: 11px; color: var(--text-secondary, #9ca3af); margin-top: 1.5rem; }
        @media print {
            .cd-header-actions, .btn-cdoc-outline { display: none !important; }
            .soa-table th { background: transparent !important; }
        }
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

    {{-- A statement is a document for the patient, not a second working ledger:
         it states a position as at a date, ages what is still owed, and carries
         terms. The per-admission working view lives on the Patient Ledger. --}}
    <p class="no-print" style="font-size:12px;color:var(--text-secondary);margin:-.5rem 0 1rem">
        Formal statement &mdash; {{ $periodLabel }}, as at
        <strong>{{ $asOf->format('F d, Y') }}</strong>. For the day-to-day view grouped by hospital stay,
        use the <a href="{{ route('billing.patient-ledger', $patient) }}">Patient Ledger</a>.
    </p>

    <div class="cd-main-col printable" id="soa-printable">

        {{-- Inside the printable document on purpose: a statement handed to a
             patient has to state its own period and as-at date, not leave that
             to the page it was printed from. --}}
        <div style="margin-bottom:1rem">
            <strong style="font-size:15px">{{ $periodLabel }}</strong>
            <span style="font-size:13px;color:var(--text-secondary)">
                &mdash; as at {{ $asOf->format('F d, Y') }}
            </span>
        </div>

        <div class="cd-card">
            <div class="cd-card-header"><h4>Patient Information</h4></div>
            <div class="cd-card-body">
                <div class="soa-info-grid">
                    <div class="soa-info-block"><label>Patient Name</label><span class="val">{{ $patient->full_name }}</span></div>
                    <div class="soa-info-block"><label>Patient No.</label><span class="val">{{ $patient->patient_no ?? '-' }}</span></div>
                    <div class="soa-info-block"><label>Gender / Age</label><span class="val">{{ $patient->gender ?? '-' }} &bull; {{ $patient->age ?? '-' }} years</span></div>
                    <div class="soa-info-block"><label>Statement Date</label><span class="val">{{ $asOf->format('F d, Y') }}</span></div>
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
            <p class="reconcile" style="margin:.35rem 0 0;font-size:11px;color:var(--text-secondary)">
                Charges less payments less insurance approved &mdash; the same figure the discharge clearance screen uses.
                @if ($unappliedCash > 0)
                    A further &#8369;{{ number_format($unappliedCash, 2) }} was received in advance and is not yet applied to a bill.
                @endif
            </p>
            {{-- The aged table below works invoice by invoice and cannot know
                 about insurance credits or unapplied advance, so any difference
                 between the two is printed instead of quietly absorbed. --}}
            @if (abs($agingUnreconciled) >= 0.01)
                <p class="reconcile" style="margin:.35rem 0 0;font-size:11px;color:var(--text-secondary)">
                    The aging table below totals &#8369;{{ number_format($agingTotal, 2) }} because it ages each
                    invoice on its own. The &#8369;{{ number_format(abs($agingUnreconciled), 2) }}
                    {{ $agingUnreconciled > 0 ? 'more' : 'less' }} shown above is insurance credit and advance
                    cash, which reduce the account but belong to no single invoice.
                </p>
            @endif
        </div>

        <div class="cd-card" style="margin-bottom:1.5rem">
            <div class="cd-card-header"><h4>Age of Outstanding Balance</h4></div>
            <div class="cd-card-body">
                <div class="soa-aging">
                    @php
                        $agingLabels = [
                            'current' => 'Not yet due',
                            'd1_30' => '1&ndash;30 days',
                            'd31_60' => '31&ndash;60 days',
                            'd61_90' => '61&ndash;90 days',
                            'd90_plus' => '90+ days',
                        ];
                    @endphp
                    @foreach ($agingLabels as $key => $label)
                        <div class="soa-aging-cell {{ $aging[$key] <= 0 ? 'zero' : '' }} {{ $key === 'd90_plus' ? 'oldest' : '' }}">
                            <span class="bucket">{!! $label !!}</span>
                            <span class="amount">&#8369;{{ number_format($aging[$key], 2) }}</span>
                        </div>
                    @endforeach
                </div>
                <p style="margin:0;font-size:11px;color:var(--text-secondary)">
                    Ageing is measured from each invoice's date, because that is when the amount became owed.
                    A draft bill awaiting review is not an amount owed and is excluded here.
                </p>
            </div>
        </div>

        <div class="cd-card">
            <div class="cd-card-header">
                <h4>Account Activity</h4>
                <span style="font-size:12px;color:var(--text-secondary)">{{ $statementLines->count() }} invoice(s)</span>
            </div>
            <div class="cd-card-body" style="padding:0;">
                <table class="soa-table">
                    <thead>
                        <tr>
                            <th>Invoice No.</th>
                            <th>Date</th>
                            <th>Department</th>
                            <th class="num">Billed</th>
                            <th class="num">Paid</th>
                            <th class="num">Outstanding</th>
                            <th class="num">Age</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($statementLines as $line)
                            <tr class="{{ $line['balance'] <= 0 ? 'settled' : '' }}">
                                <td>{{ $line['invoice_no'] }}</td>
                                <td>{{ $line['date'] ? $line['date']->format('M d, Y') : '-' }}</td>
                                <td>{{ $line['department'] }}</td>
                                <td class="num">&#8369;{{ number_format($line['total'], 2) }}</td>
                                <td class="num">&#8369;{{ number_format($line['paid'], 2) }}</td>
                                <td class="num">
                                    @if ($line['balance'] > 0)
                                        <span class="due">&#8369;{{ number_format($line['balance'], 2) }}</span>
                                    @else
                                        <span class="settled-mark">Settled</span>
                                    @endif
                                </td>
                                <td class="num">{{ $line['balance'] > 0 ? $line['days_outstanding'].'d' : '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align:center;padding:2rem;color:var(--text-secondary)">
                                    No invoices have been raised for this patient.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($statementLines->isNotEmpty())
                        <tfoot>
                            <tr style="background:var(--bg-table-header,#f9fafb);font-weight:700">
                                <td colspan="3" style="padding:10px 12px">Total outstanding per invoice</td>
                                <td class="num" style="padding:10px 12px">&#8369;{{ number_format($agingTotal, 2) }}</td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        <div class="soa-terms">
            <strong>Terms and conditions</strong>
            <ul>
                <li>Payments may be made at the Cashier's Office. Please present this statement for reference and quote the invoice number.</li>
                <li>An approved insurance claim reduces the balance when it is approved. Where the insurer has not yet remitted, the credit is already reflected above.</li>
                <li>Amounts older than 90 days may be referred to the Hospital Finance Office for collection.</li>
                <li>Questions about this statement should be directed to the Billing Department, quoting Patient No. {{ $patient->patient_no ?? '-' }}.</li>
            </ul>
        </div>

        <div class="soa-signature">
            <div class="line">Prepared by (Billing Officer)</div>
            <div class="line">Received and understood (Patient / Representative)</div>
        </div>

        <div class="soa-footer">
            <p>This statement is generated on {{ now()->format('F d, Y \a\t g:i A') }}. For questions regarding this statement, please contact the Billing Department.</p>
        </div>

    </div>

@endsection