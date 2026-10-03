{{--
    The invoice summary panel. Rendered on its own whenever the selected row
    changes, so the highlighted row, the Download button and the Void action
    can never describe different invoices.

    The panel owns its own idempotency key and step-up fields. They are inside
    this partial on purpose: re-rendering the panel for a different invoice
    must mint a fresh key, otherwise the second void attempt would be silently
    replayed as a duplicate of the first.

    Expects: $invoice (Invoice|null).
--}}
<div class="bill-summary-panel printable" id="bill-summary-printable">

    <div class="bill-summary-header">
        <h4><i class="fa-regular fa-file-lines"></i> Invoice Summary</h4>
    </div>

    @if ($invoice)
        <div class="bill-summary-top">
            <div>
                <p class="bill-fact-label">Invoice No.</p>
                <p class="bill-fact-value">{{ $invoice->invoice_no }}</p>
            </div>
            <span class="bill-status-pill {{ Str::lower(str_replace(' ', '-', $invoice->status)) }}">{{ $invoice->status }}</span>
        </div>

        <p class="bill-section-label">Patient Information</p>

        <div class="bill-patient-block">
            @include('partials.avatar', ['name' => $invoice->patient->full_name, 'size' => 48])
            <div>
                <div class="bill-patient-name-row">
                    {{ $invoice->patient->full_name }}
                    <span class="bill-tag blue">{{ $invoice->patient->gender ?? 'Male' }}</span>
                </div>
                <p class="bill-patient-info-line">ID: {{ $invoice->patient->patient_no ?? '-' }} &nbsp;&bull;&nbsp; Age: {{ $invoice->patient->age ?? '-' }} years</p>
                <p class="bill-patient-info-line">Admission: {{ $invoice->admission->admission_no ?? '-' }}</p>
                <p class="bill-patient-info-line">Department: {{ $invoice->department }}</p>
            </div>
        </div>

        <div class="bill-summary-mini-grid">
            <div>
                <p class="bill-fact-label">Invoice Date</p>
                <p class="bill-fact-value">{{ $invoice->invoice_date->format('M d, Y h:i A') }}</p>
            </div>
            <div>
                <p class="bill-fact-label">Billing Type</p>
                <p class="bill-fact-value">{{ $invoice->isDraft() ? 'Draft - not yet receivable' : 'Final Bill' }}</p>
            </div>
        </div>

        <div class="bill-summary-amount-grid">
            <div>
                <p class="bill-fact-label">Total Amount</p>
                <p class="bill-amount-value">&#8369;{{ number_format($invoice->total_amount, 2) }}</p>
            </div>
            <div>
                <p class="bill-fact-label">Paid Amount</p>
                <p class="bill-amount-value">&#8369;{{ number_format($invoice->paid_amount, 2) }}</p>
            </div>
            <div>
                <p class="bill-fact-label">Balance Amount</p>
                <p class="bill-amount-value danger">&#8369;{{ number_format($invoice->balance, 2) }}</p>
            </div>
        </div>
    @else
        <p class="bill-section-label">No invoice selected</p>
    @endif

    @canEdit('billing')
        <button class="btn-bill-receive" data-bs-toggle="modal" data-bs-target="#receivePaymentModal">
            <i class="fa-regular fa-credit-card"></i>
            Receive Payment
        </button>
    @endcanEdit

    <div class="bill-summary-btn-row">
        @if($invoice)
            <button class="btn-bill-outline full-width" data-export-url="{{ route('billing.invoices.export') }}?search={{ $invoice->invoice_no }}" data-no-global-action>
                <i class="fa-solid fa-arrow-down-to-line"></i>
                Download Invoice
            </button>
        @else
            <button class="btn-bill-outline full-width" disabled title="No invoice selected">
                <i class="fa-solid fa-arrow-down-to-line"></i>
                Download Invoice
            </button>
        @endif
        <button class="btn-bill-outline full-width" data-print-target="#bill-summary-printable" data-print-title="BILLING INVOICE SUMMARY">
            <i class="fa-solid fa-print"></i>
            Print Invoice
        </button>
    </div>

    @canEdit('billing')
        @if($invoice && !$invoice->trashed() && $invoice->status !== 'Paid' && !$invoice->isDraft())
            <form action="{{ route('billing.invoices.void', $invoice) }}" method="POST" class="bill-void-form">
                @include('partials.idem-key')
                @csrf
                @include('pages.billing.partials.stepup-fields', ['stepUpAction' => 'voiding '.$invoice->invoice_no, 'stepUpId' => 'void'])
                <button type="submit" class="btn-bill-outline full-width danger" data-no-global-action onclick="return confirm('Void invoice {{ $invoice->invoice_no }}? It moves to Billing > Archive and can be restored the same way.');">
                    <i class="fa-solid fa-ban"></i>
                    Void Invoice
                </button>
            </form>
        @endif
    @endcanEdit

    <p class="bill-section-label bill-quick-links-label">Quick Links</p>

    {{-- Server-rendered per patient, not patched by script: the panel is
         replaced wholesale on every row click, so a link whose href was set
         once on page load would keep pointing at the previously selected
         patient. --}}
    <ul class="bill-quick-links">
        @if ($invoice)
            <li><a href="{{ route('billing.patient-ledger', $invoice->patient_id) }}"><i class="fa-solid fa-book"></i> Patient Ledger</a></li>
            <li><a href="{{ route('billing.statement-of-account', $invoice->patient_id) }}"><i class="fa-regular fa-file-lines"></i> Statement of Account</a></li>
        @else
            <li><span class="bill-quick-link-disabled"><i class="fa-solid fa-book"></i> Patient Ledger</span></li>
            <li><span class="bill-quick-link-disabled"><i class="fa-regular fa-file-lines"></i> Statement of Account</span></li>
        @endif
        <li><a href="{{ route('billing.discharge-clearance') }}"><i class="fa-solid fa-right-from-bracket"></i> Discharge Clearance</a></li>
    </ul>

</div>