@extends('layouts.app')

@section('title', 'Running Bill — ' . ($admission->admission_no ?? ''))

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claim-detail.css') }}">
    <style>
        @media print {
            .no-print { display: none !important; }
            .cd-detail-grid { display: block; }
            .cd-sidebar { display: none !important; }
        }
        .rb-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .rb-table th, .rb-table td { padding: 6px 8px; border-bottom: 1px solid var(--border-lighter, #eef2f7); text-align: left; }
        .rb-table td.num, .rb-table th.num { text-align: right; white-space: nowrap; }
        .rb-total-row td { font-weight: 700; border-top: 2px solid var(--border, #e5e7eb); }
        .rb-net-row td { font-weight: 800; font-size: 15px; border-top: 2px solid var(--border, #e5e7eb); }
        .rb-group-head td { font-weight: 700; background: var(--surface, #f8fafc); }
    </style>
@endpush

@section('content')

    <div class="cd-header-row no-print">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Running Bill Slip</h1>
                <span class="cd-status-pill draft">ESTIMATE — not receivable</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $admission->admission_no }}</span>
            </p>
        </div>
        <div class="cd-header-actions">
            <button class="btn-cdoc-outline" data-print-target="#running-bill-printable" data-print-title="RUNNING BILL"><i class="fa-solid fa-print"></i> Print Slip</button>
            <a href="{{ url()->previous() }}" class="btn-cdoc-outline"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </div>
    </div>

    <div class="cd-detail-grid">

        <div class="cd-main-col">

            <div class="cd-card printable" id="running-bill-printable">
                <div class="cd-card-header">
                    <h4>Running Bill — {{ $admission->admission_no }}</h4>
                    <span>As of {{ $running['as_of']->format('M d, Y g:i A') }}</span>
                </div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Patient</label><strong>{{ $patient->full_name ?? '-' }}</strong></div>
                        <div><label>Patient No.</label><strong>{{ $patient->patient_no ?? '-' }}</strong></div>
                        <div><label>Admission</label><strong>{{ $admission->admission_no }} · {{ $admission->department ?? '' }}</strong></div>
                        <div><label>Stay</label><strong>{{ $admission->admission_date?->format('M d, Y') ?? '—' }} → {{ $admission->discharge_date?->format('M d, Y') ?? 'still admitted' }} ({{ $running['billable_days'] }} {{ \Illuminate\Support\Str::plural('day', $running['billable_days']) }})</strong></div>
                        <div><label>Room / Bed</label><strong>{{ $admission->room ?? '—' }}{{ $admission->bed ? ' / '.$admission->bed : '' }}</strong></div>
                        <div><label>Attending Physician</label><strong>{{ $admission->attending_physician ?? '—' }}</strong></div>
                    </div>

                    <table class="rb-table" style="margin-top:14px;">
                        <thead><tr><th>Charge</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($running['groups']['room']['lines'] as $line)
                                <tr><td>{{ $line['description'] }}</td><td class="num">&#8369;{{ number_format((float) $line['amount'], 2) }}</td></tr>
                            @endforeach
                            @foreach ($running['groups']['professional']['lines'] as $line)
                                <tr><td>{{ $line['description'] }}</td><td class="num">&#8369;{{ number_format((float) $line['amount'], 2) }}</td></tr>
                            @endforeach
                            @if (count($running['groups']['lab']['lines']) > 0)
                                <tr class="rb-group-head"><td colspan="2">Laboratory ({{ count($running['groups']['lab']['lines']) }})</td></tr>
                                @foreach ($running['groups']['lab']['lines'] as $line)
                                    <tr><td>{{ $line['description'] }}</td><td class="num">&#8369;{{ number_format((float) $line['amount'], 2) }}</td></tr>
                                @endforeach
                            @endif
                            @if (count($running['groups']['pharmacy']['lines']) > 0)
                                <tr class="rb-group-head"><td colspan="2">Pharmacy ({{ count($running['groups']['pharmacy']['lines']) }})</td></tr>
                                @foreach ($running['groups']['pharmacy']['lines'] as $line)
                                    <tr><td>{{ $line['description'] }}</td><td class="num">&#8369;{{ number_format((float) $line['amount'], 2) }}</td></tr>
                                @endforeach
                            @endif
                            @if (count($running['manual_lines']) > 0)
                                <tr class="rb-group-head"><td colspan="2">Manual adjustments (on draft {{ $running['draft']?->invoice_no }}, not from the chart)</td></tr>
                                @foreach ($running['manual_lines'] as $line)
                                    <tr><td>{{ $line['description'] }}</td><td class="num">&#8369;{{ number_format((float) $line['amount'], 2) }}</td></tr>
                                @endforeach
                            @endif
                            <tr class="rb-total-row"><td>Unbilled through today (incl. VAT {{ number_format($running['live_tax_rate'], 2) }}%)</td><td class="num">&#8369;{{ number_format($running['live_total'] + $running['manual_total'], 2) }}</td></tr>
                            <tr><td>Finalized for this stay ({{ $running['finalized_count'] }})</td><td class="num">&#8369;{{ number_format($running['finalized_total'], 2) }}</td></tr>
                            <tr><td>Less: payments applied</td><td class="num">— &#8369;{{ number_format($running['payments_applied'], 2) }}</td></tr>
                            <tr><td>Less: insurance approved</td><td class="num">— &#8369;{{ number_format($running['insurance_counting'], 2) }}</td></tr>
                            <tr class="rb-net-row"><td>Net due if discharged today</td><td class="num">&#8369;{{ number_format($running['net_due'], 2) }}</td></tr>
                        </tbody>
                    </table>

                    @if ($running['finalized_count'] > 0)
                        <p style="margin:12px 0 0;font-size:12px;color:var(--text-secondary);">
                            Finalized: {{ $running['finalized_invoices']->map(fn ($i) => $i->invoice_no.' ('.$i->status.')')->implode(', ') }}
                        </p>
                    @endif
                    @if ($running['draft'])
                        <p style="margin:8px 0 0;font-size:12px;color:var(--text-secondary);">
                            Draft {{ $running['draft']->invoice_no }} (&#8369;{{ number_format((float) $running['draft']->total_amount, 2) }}) on file{{ $running['draft_stale'] ? ' — behind the chart, regenerate before finalizing' : '' }}.
                            A draft is not receivable until finalized.
                        </p>
                    @endif
                    @if ($running['has_unpriced'])
                        <p style="margin:8px 0 0;font-size:12px;color:var(--text-secondary);">
                            {{ count($running['unpriced']) }} recorded {{ \Illuminate\Support\Str::plural('charge', count($running['unpriced'])) }} {{ \Illuminate\Support\Str::plural('has', count($running['unpriced'])) }} no price and {{ \Illuminate\Support\Str::plural('is', count($running['unpriced'])) }} excluded above — nothing billed at zero.
                        </p>
                    @endif
                    <p style="margin:8px 0 0;font-size:12px;color:var(--text-secondary);">
                        Estimate only. Room accrues daily while admitted, and the discharge gate settles on
                        &#8369;{{ number_format($running['net_due_for_discharge'], 2) }} under the current insurance setting.
                        Prepared by {{ auth()->user()->name ?? auth()->user()->email }} · {{ $running['as_of']->format('M d, Y g:i A') }}
                    </p>

                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:32px;margin-top:28px;font-size:12px;color:var(--text-secondary);">
                        <div>Prepared by:<div style="margin-top:36px;border-top:1px solid var(--border,#cbd5e1);padding-top:4px;">Signature / Date</div></div>
                        <div>Received by:<div style="margin-top:36px;border-top:1px solid var(--border,#cbd5e1);padding-top:4px;">Signature / Date</div></div>
                    </div>
                </div>
            </div>

        </div>

        <div class="cd-sidebar no-print">
            <div class="cd-side-card">
                <h4>Quick Actions</h4>
                <button class="btn-cdoc-outline full-width" data-print-target="#running-bill-printable" data-print-title="RUNNING BILL"><i class="fa-solid fa-print"></i> Print Slip</button>
                <a href="{{ route('billing.billing') }}" class="btn-cdoc-outline full-width" style="margin-top:8px;"><i class="fa-solid fa-arrow-left"></i> Back to Billing</a>
            </div>
        </div>

    </div>

@endsection
