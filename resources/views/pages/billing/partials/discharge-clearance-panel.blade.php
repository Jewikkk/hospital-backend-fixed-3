{{-- Clearance detail panel.

     Rendered for ONE explicitly selected clearance ($clearance), never for
     "the first row on the page". The Finalize action inside this panel used to
     post to $clearances->first() while the panel displayed a row the user had
     clicked, which made it possible to discharge the wrong patient: click a
     row, read its details, press Finalize. Row clicks now re-request this
     partial from the server, so panel and action always describe one record. --}}
<div class="dc-details-panel printable" id="dc-details-printable">

    <div class="dc-details-header">
        <h4><i class="fa-solid fa-circle-info"></i> Patient Clearance Details</h4>
    </div>

    @if (! $clearance)
        <div class="dc-detail-section">
            <p class="dc-checklist-detail">Select a clearance row to view its details.</p>
        </div>
    @else
@php
            $pendingItems = $clearance->checklistItems->reject(fn ($item) => $item->isCleared())->count();
            $isFinalized = $clearance->status === 'Ready for Discharge' && (int) $clearance->progress === 100;
            // Bill state for this patient, read through PatientBalance - the same
            // service the finalize gate uses, so the two cannot disagree.
            $bill = $balanceSettled[$clearance->patient_id] ?? ['draft' => null, 'receivables' => 0, 'outstanding' => 0.0, 'settled' => true];
            $draftInvoice = $bill['draft'];
        @endphp

        <div class="dc-detail-section">
<div class="dc-patient-block">
                @include('partials.avatar', ['name' => $clearance->patient->full_name ?? 'Patient', 'size' => 52])
                <div>
                    <div class="dc-patient-name-row">
                        <h6>{{ $clearance->patient->full_name ?? 'No patient selected' }}</h6>
                        @if ($clearance->status)
                            <span class="dc-tag blue">{{ $clearance->status }}</span>
                        @endif
                    </div>
                    <p class="dc-patient-meta">
                        Patient ID: {{ $clearance->patient->patient_no ?? '—' }} &nbsp;&bull;&nbsp; Age: {{ $clearance->patient->age ?? '—' }} years &nbsp;&bull;&nbsp; {{ $clearance->patient->gender ?? '—' }}<br>
                        Admission No.: {{ $clearance->admission->admission_no ?? '—' }} &nbsp;&nbsp; Room: {{ $clearance->room ?: '—' }}{{ $clearance->bed ? ' / '.$clearance->bed : '' }}<br>
                        Attending Physician: {{ $clearance->attending_physician ?: '—' }}<br>
                        Expected Discharge: {{ $clearance->discharge_date ? $clearance->discharge_date->format('M d, Y') : '—' }}
                    </p>
                </div>
            </div>
        </div>

        <div class="dc-detail-section">
            <h6>Clearance Progress</h6>
            <div class="dc-progress-big">
                <span class="num">{{ (int) $clearance->progress }}%</span>
                <span class="label">Completed</span>
            </div>
            <div class="dc-progress-track-lg"><span class="dc-progress-fill-lg" style="width:{{ (int) $clearance->progress }}%;"></span></div>
            {{-- Counted from the real tracked items, which are four
                 (Billing/Insurance/Pharmacy/Lab), not the eight the removed
                 static checklist claimed. --}}
            <p class="dc-progress-note">{{ $pendingItems }} of {{ max(count($clearance->checklistItems), 1) }} items pending</p>
        </div>

<div class="dc-detail-section">
            <h6>Patient's Bill</h6>

            @if ($draftInvoice)
                <p class="dc-checklist-detail">
                    <span class="dc-check-status pending"><i class="fa-solid fa-file-pen"></i>
                        Draft {{ $draftInvoice->invoice_no }} awaiting review</span>
                    — PHP {{ number_format((float) $draftInvoice->total_amount, 2) }} assembled from the chart.
                    A draft is not receivable and does not block this discharge, but it does
                    need reviewing and finalizing before the patient is asked to pay it.
                </p>
            @elseif ($bill['receivables'] > 0)
                <p class="dc-checklist-detail">
                    <span class="dc-check-status {{ $bill['settled'] ? 'cleared' : 'pending' }}">
                        <i class="fa-solid {{ $bill['settled'] ? 'circle-check' : 'triangle-exclamation' }}"></i>
                        {{ $bill['settled'] ? 'Balance settled' : 'PHP '.number_format($bill['outstanding'], 2).' outstanding' }}
                    </span>
                    — {{ $bill['receivables'] }} finalized {{ \Illuminate\Support\Str::plural('invoice', $bill['receivables']) }} on this account.
                </p>
            @else
                <p class="dc-checklist-detail">
                    <span class="dc-check-status pending"><i class="fa-solid fa-receipt"></i> No bill raised yet</span>
                    — nothing has been charged for this stay. Discharge is not blocked by
                    this, but the stay has to be billed.
                </p>
            @endif

            @php $running = ($clearance->admission_id ?? null) ? (($runningBills ?? [])[(int) $clearance->admission_id] ?? null) : null; @endphp
            @if ($running)
                <div class="dc-running-bill" style="margin-top:12px;border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:12px;background:var(--surface,#f8fafc);">
                    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px;flex-wrap:wrap;">
                        <strong><i class="fa-solid fa-receipt"></i> Running total — this stay</strong>
                        <span class="dc-check-status pending" title="Live estimate priced through today. Not a receivable until a draft is finalized.">ESTIMATE · as of {{ $running['as_of']->format('M d, Y g:i A') }}</span>
                    </div>
                    <table style="width:100%;margin-top:8px;font-size:13px;border-collapse:collapse;">
                        <tbody>
                            <tr><td>Room &amp; Board ({{ $running['billable_days'] }} {{ \Illuminate\Support\Str::plural('day', $running['billable_days']) }})</td><td style="text-align:right;">&#8369;{{ number_format($running['groups']['room']['subtotal'], 2) }}</td></tr>
                            <tr><td>Professional Fee</td><td style="text-align:right;">&#8369;{{ number_format($running['groups']['professional']['subtotal'], 2) }}</td></tr>
                            <tr><td>Laboratory ({{ count($running['groups']['lab']['lines']) }})</td><td style="text-align:right;">&#8369;{{ number_format($running['groups']['lab']['subtotal'], 2) }}</td></tr>
                            <tr><td>Pharmacy ({{ count($running['groups']['pharmacy']['lines']) }})</td><td style="text-align:right;">&#8369;{{ number_format($running['groups']['pharmacy']['subtotal'], 2) }}</td></tr>
                            @if ($running['manual_total'] > 0)
                                <tr><td>Manual adjustments (draft only)</td><td style="text-align:right;">&#8369;{{ number_format($running['manual_total'], 2) }}</td></tr>
                            @endif
                            <tr><td>Finalized for this stay ({{ $running['finalized_count'] }})</td><td style="text-align:right;">&#8369;{{ number_format($running['finalized_total'], 2) }}</td></tr>
                            <tr><td>Less: payments applied</td><td style="text-align:right;">— &#8369;{{ number_format($running['payments_applied'], 2) }}</td></tr>
                            <tr><td>Less: insurance approved</td><td style="text-align:right;">— &#8369;{{ number_format($running['insurance_counting'], 2) }}</td></tr>
                            <tr style="font-weight:700;border-top:1px solid var(--border,#e5e7eb);"><td>Net due if discharged today</td><td style="text-align:right;">&#8369;{{ number_format($running['net_due'], 2) }}</td></tr>
                        </tbody>
                    </table>
                    @if ($running['draft'] && $running['draft_stale'])
                        <p class="dc-checklist-detail" style="margin:8px 0 0;">Draft {{ $running['draft']->invoice_no }} is behind the chart — regenerate it before finalizing.</p>
                    @endif
                    @if ($running['has_unpriced'])
                        <p class="dc-checklist-detail" style="margin:8px 0 0;">{{ count($running['unpriced']) }} recorded {{ \Illuminate\Support\Str::plural('charge', count($running['unpriced'])) }} {{ \Illuminate\Support\Str::plural('has', count($running['unpriced'])) }} no price and {{ \Illuminate\Support\Str::plural('is', count($running['unpriced'])) }} excluded from the total above.</p>
                    @endif
                    <p class="dc-checklist-detail" style="margin:8px 0 0;">Estimate only — a draft is not receivable until finalized, and room accrues daily while admitted.</p>
                    <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;">
                        <a href="{{ route('billing.running-bill.slip', $clearance->admission_id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" data-no-global-action><i class="fa-solid fa-print"></i> Print running bill</a>
                    </div>
                </div>
            @elseif ($clearance->admission_id)
                <p class="dc-checklist-detail">No running total available for this stay yet.</p>
            @endif

            @canEdit('billing')
                @unless ($isFinalized)
                    <div class="dc-bill-actions">
                        {{-- Same endpoint as the Billing page's Generate Bill.
                             BillGenerator::ensureDraft() returns this stay's existing
                             draft, so pressing it twice - here or there - can only ever
                             produce one invoice. --}}
                        @if ($draftInvoice)
                            <a href="{{ route('billing.invoices.show', $draftInvoice) }}" class="btn btn-sm btn-outline-primary">
                                <i class="fa-solid fa-file-pen"></i> Open draft {{ $draftInvoice->invoice_no }}
                            </a>
                            <form action="{{ route('billing.invoices.regenerate', $draftInvoice) }}" method="POST" style="display:inline;">
                                @include('partials.idem-key')
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-warning" data-no-global-action
                                        onclick="return confirm('Rebuild this draft from the chart? Any manual adjustments to its lines will be discarded.')">
                                    <i class="fa-solid fa-rotate"></i> Regenerate
                                </button>
                            </form>
                        @else
                            <form action="{{ route('billing.invoices.generate') }}" method="POST" style="display:inline;">
                                @include('partials.idem-key')
                                @csrf
                                <input type="hidden" name="patient_id" value="{{ $clearance->patient_id }}">
                                <input type="hidden" name="admission_id" value="{{ $clearance->admission_id ?? '' }}">
                                <button type="submit" class="btn btn-sm btn-primary" data-no-global-action>
                                    <i class="fa-solid fa-wand-magic-sparkles"></i> Generate Bill
                                </button>
                            </form>
                        @endif
                    </div>
                @endunless
            @endcanEdit
        </div>

        <div class="dc-detail-section">
            <h6>Tracked Department Clearances <span class="dc-auto-badge" title="finalizeDischarge blocks while any item is Pending">enforced</span></h6>
            @if (($bill['settled'] ?? false) && ! $isFinalized)
                <p class="dc-checklist-detail"><span class="dc-check-status cleared"><i class="fa-solid fa-circle-check"></i> Balance settled — ready to clear. Nothing is outstanding on this account, insurance included; department clearance itself stays manual.</span></p>
            @endif

            @if ($clearance->checklistItems->isNotEmpty())
                <ul class="dc-checklist">
                    @foreach ($clearance->checklistItems as $tracked)
                        <li class="dc-checklist-item">
                            <span class="dc-checklist-icon {{ $tracked->isCleared() ? 'green' : 'orange' }}"><i class="fa-solid fa-clipboard-check"></i></span>
                            <div class="dc-checklist-body">
                                <div class="dc-checklist-top">
                                    <strong>{{ $tracked->type }}</strong>
                                    @if ($tracked->isCleared())
                                        <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                                    @else
                                        <span class="dc-check-status pending"><i class="fa-solid fa-triangle-exclamation"></i> Pending</span>
                                    @endif
                                </div>
                                <p class="dc-checklist-detail">
                                    @if ($tracked->isCleared())
                                        Cleared by {{ $tracked->cleared_by ?: 'staff' }}{{ $tracked->cleared_at ? ' &bull; '.$tracked->cleared_at->format('M d, Y h:i A') : '' }}
                                    @else
                                        Awaiting department clearance
                                    @endif
                                    @canEdit('billing')
                                        @unless ($isFinalized)
                                            @if ($tracked->isCleared())
                                                <form action="{{ route('billing.discharge-clearance.items.reopen', $tracked) }}" method="POST" style="display:inline;margin-left:8px;">
                        @include('partials.idem-key')
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-warning" data-no-global-action>Reopen</button>
                                                </form>
                                            @else
                                                <form action="{{ route('billing.discharge-clearance.items.clear', $tracked) }}" method="POST" style="display:inline;margin-left:8px;">
                        @include('partials.idem-key')
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-success" data-no-global-action>Mark Cleared</button>
                                                </form>
                                            @endif
                                        @endunless
                                    @endcanEdit
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="dc-checklist-detail">No tracked checklist items for this clearance.</p>
            @endif
        </div>

        <div class="dc-details-btn-row" style="margin-top:18px;">
            <button class="btn-dc-detail" data-print-target="#dc-details-printable" data-print-title="DISCHARGE CLEARANCE"><i class="fa-solid fa-print"></i> Print Clearance</button>
            @canEdit('billing')
                @if ($isFinalized)
                    {{-- Only notify once the discharge is actually complete;
                         previously this fired at "Waiting Billing". --}}
                    <form action="{{ route('billing.discharge-clearance.notify', $clearance) }}" method="POST" style="display:inline;">
                        @csrf
                        <button type="submit" class="btn-dc-detail" data-no-global-action><i class="fa-regular fa-comment-dots"></i> Notify Patient</button>
                    </form>
                @endif
            @endcanEdit
        </div>

        @canEdit('billing')
            @unless ($isFinalized)
                <form action="{{ route('billing.discharge-clearance.finalize', $clearance) }}" method="POST">
                        @include('partials.idem-key')
                    @csrf
                    <button type="submit" class="btn-dc-finalize" data-no-global-action onclick="return confirm(@js('Finalize discharge for '.($clearance->patient->full_name ?? 'this patient').'? This closes the admission and cannot be undone from this page.'))">
                        <i class="fa-solid fa-circle-check"></i> Finalize Discharge
                    </button>
                </form>
            @else
                <button class="btn-dc-finalize" disabled>Discharge already finalized</button>
            @endunless
        @endcanEdit
    @endif

</div>
