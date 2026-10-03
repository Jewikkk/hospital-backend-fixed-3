{{--
    The official-receipt panel. Rendered on its own whenever the selected row
    changes, so the highlighted row, the receipt number and the Download
    button can never describe different receipts.

    Receipts has no mutation form, so there is no idempotency key or step-up
    here - printing and downloading a receipt do not move money.

    Expects: $receipt (Payment|null).
--}}
@php
    // Defined here rather than in the page: the AJAX path renders this partial
    // on its own, where the page's closure does not exist.
    $statusClass = static function ($status) {
        return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
    };
@endphp

<div class="rc-details-panel printable" id="rc-details-printable">

    <div class="rc-details-header">
        <h4><i class="fa-regular fa-file-lines"></i> Receipt Details</h4>
    </div>

    <div class="rc-hospital-block">
        <div class="rc-hospital-logo">CITY<br>CARE</div>
        <div>
            <p class="rc-hospital-name">CITY CARE HOSPITAL</p>
            <p class="rc-hospital-meta">
                123 Healthcare Ave., Medical City, PH 1000<br>
                Tel. No.: (02) 8123-4567 | TIN: 000-123-456-000
            </p>
        </div>
    </div>

    <p class="rc-official-title">Official Receipt</p>

    @if ($receipt)
        @php
            $isReversal = $receipt->status === 'Refunded';
            $reversalLabel = $isReversal ? ($receipt->payment_method === 'Void' ? ' — Void' : ' — Refund') : '';
            $invoiceLabel = $receipt->invoice->invoice_no ?? '-';
            if ($receipt->invoice && $receipt->invoice->trashed()) {
                $invoiceLabel .= ' (Voided)';
            }
        @endphp
        <div class="rc-detail-section">
            <div class="rc-receipt-title-row">
                <span class="rc-receipt-no">{{ $receipt->receipt_no }}</span>
                <span class="rc-status-pill {{ $statusClass($receipt->status) }}">{{ $receipt->status }}{{ $reversalLabel }}</span>
            </div>
            <div class="rc-detail-row"><span>Date Issued</span><span class="value">{{ $receipt->payment_date->format('M d, Y h:i A') }}</span></div>
            <div class="rc-detail-row"><span>OR Type</span><span class="value">Official Receipt</span></div>
        </div>

        <div class="rc-detail-section">
            <h6>Received From</h6>
            <p class="rc-received-from-name">{{ $receipt->patient->full_name }} ({{ $receipt->payer }})</p>
            <p style="font-size:12px;color:var(--text-secondary);">Patient ID: {{ $receipt->patient->patient_no ?? '-' }} &nbsp;&nbsp; Admission No.: {{ $receipt->invoice?->admission?->admission_no ?? '-' }}</p>
        </div>

        <div class="rc-detail-section">
            <h6>Payment Details</h6>
            <div class="rc-detail-row"><span>Invoice No.</span><span class="value">{{ $invoiceLabel }}</span></div>
            <div class="rc-detail-row"><span>Payment Method</span><span class="value">{{ $receipt->payment_method }}</span></div>
            <div class="rc-detail-row"><span>Payer Type</span><span class="value">{{ $receipt->payer }}</span></div>
        </div>

        <div class="rc-detail-section">
            <h6>Amount Details</h6>
            <div class="rc-detail-row"><span>Amount Paid</span><span class="value green">&#8369;{{ number_format($receipt->amount_paid, 2) }}</span></div>
        </div>
    @else
        <div class="rc-detail-section">
            <h6>Received From</h6>
            <p class="rc-received-from-name">No receipt selected</p>
        </div>
    @endif

    <div class="rc-details-btn-row">
        <button class="btn-rc-detail" data-print-target="#rc-details-printable" data-print-title="OFFICIAL RECEIPT"><i class="fa-solid fa-print"></i> Print Receipt</button>
        @if($receipt)
            <button class="btn-rc-download" data-export-url="{{ route('billing.receipts.export') }}?search={{ $receipt->receipt_no }}" data-no-global-action><i class="fa-solid fa-download"></i> Download PDF</button>
        @else
            <button class="btn-rc-download" disabled title="No receipt selected"><i class="fa-solid fa-download"></i> Download PDF</button>
        @endif
    </div>

</div>