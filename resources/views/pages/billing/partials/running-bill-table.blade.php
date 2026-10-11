{{-- Live per-stay estimates for still-admitted patients. Read-only: pricing
     the chart through today. A draft is not receivable until finalized. --}}
<div class="bill-table-card no-print" style="margin-top:16px;">
    <div class="bill-table-header">
        <h4><i class="fa-solid fa-bed-pulse"></i> Running Bills — Still Admitted
            <span class="sub" style="font-weight:500;color:var(--text-light);">as of {{ ($runningAsOf ?? now())->format('M d, Y g:i A') }}</span>
        </h4>
        <span class="bill-secure-badge" title="Live estimate priced through today. Not a receivable until a draft is finalized.">ESTIMATE</span>
    </div>

    @if (empty($runningBills))
        <p style="padding:4px 16px 16px;color:var(--text-secondary);font-size:13px;margin:0;">No admitted stays right now.</p>
    @else
        <div class="table-responsive">
            <table class="bill-table">
                <thead>
                    <tr>
                        <th>Patient</th>
                        <th>Admission</th>
                        <th>Days</th>
                        <th>Finalized</th>
                        <th>Unbilled (live)</th>
                        <th>Paid</th>
                        <th>Insurance</th>
                        <th>Net due today</th>
                        <th>Draft</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($runningBills as $admissionId => $running)
                        @php
                            $adm = $running['admission'];
                            $pat = $running['patient'];
                            $draft = $running['draft'];
                        @endphp
                        <tr>
                            <td>{{ $pat->full_name ?? ($pat->first_name ?? 'Patient') }}<br><span class="bill-cell-sub">{{ $pat->patient_no ?? '' }}</span></td>
                            <td>{{ $adm->admission_no }}<br><span class="bill-cell-sub">{{ $adm->department ?? '' }}</span></td>
                            <td>{{ $running['billable_days'] }}</td>
                            <td>&#8369;{{ number_format($running['finalized_total'], 2) }}</td>
                            <td>&#8369;{{ number_format($running['live_total'] + $running['manual_total'], 2) }}</td>
                            <td>&#8369;{{ number_format($running['payments_applied'], 2) }}</td>
                            <td>&#8369;{{ number_format($running['insurance_counting'], 2) }}</td>
                            <td><strong>&#8369;{{ number_format($running['net_due'], 2) }}</strong></td>
                            <td>
                                @if ($draft)
                                    <span class="bill-status-pill draft">{{ $draft->invoice_no }}{{ $running['draft_stale'] ? ' · stale' : '' }}</span>
                                @else
                                    <span class="bill-cell-sub">—</span>
                                @endif
                            </td>
                            <td>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <a href="{{ route('billing.running-bill.slip', $admissionId) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" data-no-global-action title="Print running bill slip"><i class="fa-solid fa-print"></i></a>
                                    @canEdit('billing')
                                        @if ($draft)
                                            <a href="{{ route('billing.invoices.show', $draft) }}" class="btn btn-sm btn-outline-primary" title="Open draft {{ $draft->invoice_no }}"><i class="fa-solid fa-file-pen"></i></a>
                                        @else
                                            <form action="{{ route('billing.invoices.generate') }}" method="POST" style="display:inline;">
                                                @include('partials.idem-key')
                                                @csrf
                                                <input type="hidden" name="patient_id" value="{{ $adm->patient_id }}">
                                                <input type="hidden" name="admission_id" value="{{ $adm->id }}">
                                                <button type="submit" class="btn btn-sm btn-outline-primary" data-no-global-action title="Generate draft from the chart"><i class="fa-solid fa-wand-magic-sparkles"></i></button>
                                            </form>
                                        @endif
                                    @endcanEdit
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p style="padding:8px 16px 14px;color:var(--text-secondary);font-size:12px;margin:0;">
            Room accrues daily while admitted · Showing {{ count($runningBills) }} most recent active {{ \Illuminate\Support\Str::plural('stay', count($runningBills)) }} ·
            Estimate only — drafts are excluded from balances until finalized.
        </p>
    @endif
</div>
