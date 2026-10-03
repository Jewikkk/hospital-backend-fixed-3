{{--
    The payment summary panel. Rendered on its own whenever the selected row
    changes, so the highlighted row, the Download button and the Refund action
    can never describe different receipts.

    The panel owns its idempotency key and step-up fields so that re-rendering
    for another payment mints a fresh key; a stale one would make the second
    refund look like a duplicate of the first.

    Expects: $payment (Payment|null).
--}}
@php
    // Defined here rather than in the page: the AJAX path renders this partial
    // on its own, where the page's closures do not exist.
    $methodBadge = static fn ($method) => \App\Models\Payment::methodChip($method);
    $statusClass = static function ($status) {
        return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
    };
@endphp

<div class="pay-details-panel printable" id="pay-details-printable">

    <div class="pay-details-header">
        <h4>Payment Details</h4>
    </div>

    @if ($payment)
        @php
            $isReversal = $payment->status === 'Refunded';
            $reversalLabel = $isReversal ? ($payment->payment_method === 'Void' ? ' — Void' : ' — Refund') : '';
            $invoiceLabel = $payment->invoice->invoice_no ?? '-';
            if ($payment->invoice && $payment->invoice->trashed()) {
                $invoiceLabel .= ' (Voided)';
            }
        @endphp
        <div class="pay-detail-section">
            <div class="pay-receipt-title-row">
                <span class="pay-receipt-no">{{ $payment->receipt_no }}</span>
                <span class="pay-status-pill {{ $statusClass($payment->status) }}">{{ $payment->status }}{{ $reversalLabel }}</span>
            </div>
            <div class="pay-linked-invoice-row">
                <span style="font-size:12px;color:var(--text-secondary);">Linked Invoice: <strong style="color:var(--text-dark);">{{ $invoiceLabel }}</strong></span>
                <a href="{{ route('billing.billing') }}">View Invoice</a>
            </div>
        </div>

        <div class="pay-detail-section">
            <h6>Patient Information</h6>
            <div class="pay-patient-block">
                @include('partials.avatar', ['name' => $payment->patient->full_name, 'size' => 52])
                <div>
                    <div class="pay-patient-name-row">
                        <h6>{{ $payment->patient->full_name }}</h6>
                        <span class="pay-gender-badge">{{ $payment->patient->gender ?? 'Male' }}</span>
                    </div>
                    <p class="pay-patient-meta">
                        ID: {{ $payment->patient->patient_no ?? '-' }} &nbsp;&bull;&nbsp; Age: {{ $payment->patient->age ?? '-' }} years
                    </p>
                </div>
            </div>
        </div>

        <div class="pay-detail-section">
            <h6>Payment Information</h6>
            <div class="pay-detail-row"><span>Payment Date</span><span class="value">{{ $payment->payment_date->format('M d, Y') }}</span></div>
            <div class="pay-detail-row"><span>Payment Method</span><span class="value"><span class="pay-method-chip {{ $methodBadge($payment->payment_method)[0] }}"><span class="dot"><i class="fa-solid {{ $methodBadge($payment->payment_method)[1] }}"></i></span> {{ $payment->payment_method }}</span></span></div>
            <div class="pay-detail-row"><span>Payer Type</span><span class="value">{{ $payment->payer }}</span></div>
            <div class="pay-detail-row"><span>Amount Paid</span><span class="value green">&#8369;{{ number_format($payment->amount_paid, 2) }}</span></div>
        </div>
    @else
        <div class="pay-detail-section">
            <p>No payment selected.</p>
        </div>
    @endif

    <div class="pay-details-btn-row">
        <button class="btn-pay-detail" data-print-target="#pay-details-printable" data-print-title="PAYMENT RECEIPT"><i class="fa-solid fa-print"></i> Print Receipt</button>
        @if($payment)
            <button class="btn-pay-detail" data-export-url="{{ route('billing.receipts.export') }}?search={{ $payment->receipt_no }}" data-no-global-action><i class="fa-solid fa-download"></i> Download Receipt</button>
        @else
            <button class="btn-pay-detail" disabled title="No payment selected"><i class="fa-solid fa-download"></i> Download Receipt</button>
        @endif
    </div>

    @canEdit('billing')
        @if($payment && $payment->status === 'Completed')
            <form action="{{ route('billing.payments.refund', $payment) }}" method="POST" class="pay-refund-form">
                @include('partials.idem-key')
                @csrf
                @include('pages.billing.partials.stepup-fields', ['stepUpAction' => 'a refund of '.$payment->receipt_no, 'stepUpId' => 'refund'])
                <button type="submit" class="btn-pay-danger" data-no-global-action onclick="return confirm('Refund payment {{ $payment->receipt_no }}? This backs the amount out of the invoice.');"><i class="fa-solid fa-rotate-left"></i> Refund Payment</button>
            </form>
        @endif
    @endcanEdit

</div>