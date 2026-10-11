@extends('layouts.app')

@section('title', 'Invoice ' . $invoice->invoice_no)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claim-detail.css') }}">
@endpush

@section('content')

    <div class="cd-header-row">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Invoice Detail</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $invoice->invoice_no }}</span>
            </p>
        </div>
        <div class="cd-header-actions">
            @if ($invoice->isDraft())
                <a href="#" data-bs-toggle="modal" data-bs-target="#finalizeInvoiceModal" class="btn-cdoc-outline" style="background:var(--primary);color:#fff;border-color:var(--primary);"><i class="fa-solid fa-circle-check"></i> Finalize Bill</a>
                @canEdit('billing')
                    <form action="{{ route('billing.invoices.regenerate', $invoice) }}" method="POST" style="display:inline;">
                        @csrf
                        @include('partials.idem-key')
                        <button type="submit" class="btn-cdoc-outline" data-no-global-action
                                onclick="return confirm('Rebuild this draft from the patient\'s chart? Any manual adjustments to its lines will be discarded.')">
                            <i class="fa-solid fa-rotate"></i> Regenerate
                        </button>
                    </form>
                    <button class="btn-cdoc-outline" data-bs-toggle="modal" data-bs-target="#discardDraftModal"><i class="fa-solid fa-box-archive"></i> Discard Draft</button>
                @endcanEdit
            @endif
            @canEdit('billing')
                @if ($invoice->isDraft())
                    <button class="btn-cdoc-outline" data-bs-toggle="modal" data-bs-target="#editInvoiceModal" style="background:var(--primary);color:#fff;border-color:var(--primary);"><i class="fa-solid fa-pen"></i> Adjust Lines</button>
                @endif
            @endcanEdit
            <a href="{{ url()->previous() }}" class="btn-cdoc-outline"><i class="fa-solid fa-arrow-left"></i> Back to List</a>
        </div>
    </div>

    @if ($invoice->isDraft())
        <div class="alert alert-warning" role="alert" style="margin:12px 0;">
            <i class="fa-solid fa-file-pen"></i>
            <strong>This is a draft.</strong> It has not been reviewed or approved, so it is
            excluded from receivables, from every KPI, and from the patient's balance — and
            it does not block a discharge. Adjust the lines, then finalize it to post it as a
            receivable.
        </div>
    @endif

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:12px 0;">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin:12px 0;">
            <ul style="margin:0;padding-left:18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="cd-detail-grid">

        <div class="cd-main-col">

            <div class="cd-card">
                <div class="cd-card-header">
                    <h4>Invoice Information</h4>
                    <span class="cd-status-pill {{ Str::lower($invoice->status) }}">{{ $invoice->status }}</span>
                </div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Invoice Number</label><strong>{{ $invoice->invoice_no }}</strong></div>
                        <div><label>Invoice Date</label><strong>{{ \App\Services\LocaleSettings::formatDate($invoice->invoice_date) }}</strong></div>
                        <div><label>Department</label><strong>{{ $invoice->department }}</strong></div>
                        <div><label>Status</label><strong>{{ $invoice->status }}</strong></div>
                        <div><label>Payment Due</label><strong>{{ \App\Services\LocaleSettings::formatDate($invoice->due_date ?? \App\Services\BillingSettings::dueDateFor($invoice->invoice_date ?? now())) }}</strong></div>
                        <div><label>Payment Terms</label><strong>{{ \App\Services\BillingSettings::paymentTerms() }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Patient Information</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Patient Name</label><strong>{{ $invoice->patient->full_name ?? '-' }}</strong></div>
                        <div><label>Patient No.</label><strong>{{ $invoice->patient->patient_no ?? '-' }}</strong></div>
                        <div><label>Admission</label><strong>{{ $invoice->admission ? $invoice->admission->id : '-' }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Financial Summary</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Subtotal</label><strong>{{ \App\Services\LocaleSettings::money($invoice->items->sum('amount')) }}</strong></div>
                        @php
                            // Stored VAT (written on create/update). Older rows backfilled
                            // by migration treat the total as VAT-inclusive; if tax is
                            // still null, derive the same VAT-inclusive share for display.
                            $vatRate = $invoice->tax_rate ?? \App\Services\BillingSettings::taxRate();
                            $vatAmount = $invoice->tax_amount ?? ($vatRate > 0 ? round((float) $invoice->total_amount * $vatRate / (100 + $vatRate), 2) : 0.0);
                        @endphp
                        <div><label>VAT ({{ $vatRate }}%)</label><strong>{{ \App\Services\LocaleSettings::money($vatAmount) }}</strong></div>
                        <div><label>Total Amount</label><strong>{{ \App\Services\LocaleSettings::money($invoice->total_amount) }}</strong></div>
                        <div><label>Paid Amount</label><strong class="text-success">{{ \App\Services\LocaleSettings::money($invoice->paid_amount) }}</strong></div>
                        <div><label>Balance</label><strong class="text-danger">{{ \App\Services\LocaleSettings::money($invoice->balance) }}</strong></div>
                    </div>
                </div>
            </div>

            @if ($invoice->items->count())
                <div class="cd-card">
                    <div class="cd-card-header"><h4>Line Items ({{ $invoice->items->count() }})</h4></div>
                    <div class="cd-card-body">
                        <table class="cd-table">
                            <thead><tr><th>Description</th><th class="text-end">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($invoice->items as $item)
                                    <tr>
                                        <td>{{ $item->description }}</td>
                                        <td class="text-end">{{ \App\Services\LocaleSettings::money($item->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr><td><strong>Total</strong></td><td class="text-end"><strong>{{ \App\Services\LocaleSettings::money($invoice->total_amount) }}</strong></td></tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            @endif

        </div>

        <div class="cd-sidebar">
            <div class="cd-side-card">
                <h4>Quick Actions</h4>
                <a href="{{ route('billing.billing') }}" class="btn-cdoc-outline full-width"><i class="fa-solid fa-arrow-left"></i> Back to Invoices</a>
                @if ($invoice->isDraft())
                    <a href="#" data-bs-toggle="modal" data-bs-target="#finalizeInvoiceModal" class="btn-cdoc-outline full-width" style="margin-top:8px;"><i class="fa-solid fa-circle-check"></i> Finalize Bill</a>
                    @canEdit('billing')
                        <button class="btn-cdoc-outline full-width" data-bs-toggle="modal" data-bs-target="#editInvoiceModal" style="margin-top:8px;"><i class="fa-solid fa-pen"></i> Adjust Lines</button>
                    @endcanEdit
                @else
                    {{-- Editing a finalized invoice would change what the patient
                         was told they owe and what a claim was filed against.
                         Correct it by voiding (step-up authorized) and reissuing. --}}
                    <p style="margin:10px 0 0;font-size:12px;color:var(--text-light);line-height:1.5;">
                        <i class="fa-solid fa-lock"></i>
                        Finalized {{ $invoice->finalized_at ? \App\Services\LocaleSettings::formatDate($invoice->finalized_at) : '' }}.
                        Lines are locked; void and reissue to correct this bill.
                    </p>
                @endif
            </div>
        </div>

    </div>

    @if ($invoice->isDraft())
    <!-- Adjust Lines Modal. Drafts only - see updateInvoice(). -->
    <!-- Edit Invoice Modal -->
    <div class="modal fade" id="editInvoiceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('billing.invoices.update', $invoice) }}" method="POST" id="editInvoiceForm">
                        @include('partials.idem-key')
                    @csrf
                    @method('PUT')
                    <div class="modal-header">
                        <h5 class="modal-title">Adjust draft {{ $invoice->invoice_no }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Patient <span class="text-danger">*</span></label>
                                <select name="patient_id" class="form-select" required>
                                    @foreach ($patients as $patientOption)
                                        <option value="{{ $patientOption->id }}" @selected(old('patient_id', $invoice->patient_id) == $patientOption->id)>{{ $patientOption->patient_no }} — {{ $patientOption->first_name }} {{ $patientOption->last_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Admission (optional)</label>
                                <select name="admission_id" class="form-select">
                                    <option value="">No admission linked</option>
                                    @foreach ($admissions as $admOption)
                                        <option value="{{ $admOption->id }}" @selected(old('admission_id', $invoice->admission_id) == $admOption->id)>{{ $admOption->admission_no }} — {{ $admOption->department }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Department <span class="text-danger">*</span></label>
                                <select name="department" class="form-select" required>
                                    @foreach ($departments as $deptOption)
                                        <option value="{{ $deptOption }}" @selected(old('department', $invoice->department) == $deptOption)>{{ $deptOption }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Invoice Date <span class="text-danger">*</span></label>
                                <input type="date" name="invoice_date" class="form-control" value="{{ old('invoice_date', $invoice->invoice_date->format('Y-m-d')) }}" required>
                            </div>
                            {{-- No status control: this form only ever adjusts a
                                 draft, and a draft becomes a receivable when it
                                 is finalized, not when it is edited. --}}
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
                                <input type="text" class="form-control" value="Draft" disabled>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Line Items <span class="text-danger">*</span></label>
                                <div id="editInvoiceItemsContainer">
                                    {{-- Provenance is echoed back on every row so adjusting a generated line
                                     by hand keeps its link to the EMR record behind it. Without
                                     this, saving would rewrite every line as "manual" and the bill
                                     would lose the ability to explain itself. --}}
                                    @php $editItems = old('items', $invoice->items->map(fn($i)=>['description'=>$i->description,'amount'=>$i->amount,'source_type'=>$i->source_type,'source_id'=>$i->source_id,'catalog_item_id'=>$i->catalog_item_id,'quantity'=>$i->quantity,'unit_price'=>$i->unit_price])->toArray()); @endphp
                                    @foreach ($editItems as $idx => $item)
                                        <div class="row g-2 mb-2 edit-item-row">
                                            <div class="col-7">
                                                <select class="form-select" data-combo-select="edInvDesc{{ $idx }}" data-required="1" required>
                                                    <option value="">Select item...</option>
                                                    <option value="Room & Board">Room &amp; Board</option>
                                                    <option value="Laboratory Charges">Laboratory Charges</option>
                                                    <option value="Pharmacy / Medicines">Pharmacy / Medicines</option>
                                                    <option value="Professional Fee — Doctor">Professional Fee — Doctor</option>
                                                    <option value="Professional Fee — Surgeon">Professional Fee — Surgeon</option>
                                                    <option value="Anesthesia Fee">Anesthesia Fee</option>
                                                    <option value="Operating Room Fee">Operating Room Fee</option>
                                                    <option value="Emergency Room Fee">Emergency Room Fee</option>
                                                    <option value="Radiology / Imaging">Radiology / Imaging</option>
                                                    <option value="Dialysis">Dialysis</option>
                                                    <option value="Physical Therapy">Physical Therapy</option>
                                                    <option value="Medical Supplies">Medical Supplies</option>
                                                    <option value="PhilHealth Deduction">PhilHealth Deduction</option>
                                                    <option value="Senior Citizen Discount">Senior Citizen Discount</option>
                                                    <option value="Miscellaneous">Miscellaneous</option>
                                                    <option value="__other">Other (please specify)</option>
                                                </select>
                                                <input type="text" name="items[{{ $idx }}][description]" id="edInvDesc{{ $idx }}" class="form-control mt-2" placeholder="Specify item..." value="{{ $item['description'] ?? '' }}" style="display:none;">
                                            </div>
                                            <input type="hidden" name="items[{{ $idx }}][source_type]" value="{{ $item['source_type'] ?? 'manual' }}">
                                            <input type="hidden" name="items[{{ $idx }}][source_id]" value="{{ $item['source_id'] ?? '' }}">
                                            <input type="hidden" name="items[{{ $idx }}][catalog_item_id]" value="{{ $item['catalog_item_id'] ?? '' }}">
                                            <input type="hidden" name="items[{{ $idx }}][quantity]" value="{{ $item['quantity'] ?? '' }}">
                                            <input type="hidden" name="items[{{ $idx }}][unit_price]" value="{{ $item['unit_price'] ?? '' }}">
                                            <div class="col-4"><input type="number" step="0.01" min="0.01" name="items[{{ $idx }}][amount]" class="form-control" value="{{ $item['amount'] ?? '' }}" required></div>
                                            <div class="col-1 d-flex align-items-center"><button type="button" class="btn btn-outline-danger btn-sm remove-edit-item-btn" data-no-global-action><i class="fa-solid fa-xmark"></i></button></div>
                                        </div>
                                    @endforeach
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary mt-1" id="addEditInvoiceItemBtn" data-no-global-action><i class="fa-solid fa-plus"></i> Add Item</button>
                                <p style="font-size:11px;color:var(--text-secondary);margin-top:6px;">A draft is not receivable until finalized, so there is no paid amount to protect here.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

@canEdit('billing')
    @if ($invoice->isDraft())
        <!-- Finalize Modal. Posts the draft as a receivable. -->
        @php
            $stepUpView = app(\App\Services\StepUp::class)->challengeViewData(auth()->user());
            $codeState = app(\App\Services\StepUp::class)->ensureCodeExists(request(), auth()->user());
        @endphp
        <div class="modal fade" id="finalizeInvoiceModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form action="{{ route('billing.invoices.finalize', $invoice) }}" method="POST">
                        @csrf
                        @include('partials.idem-key')
                        <div class="modal-header">
                            <h5 class="modal-title">Finalize {{ $invoice->invoice_no }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning" style="margin-bottom:16px;">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                                This posts the bill as a receivable. It enters the
                                patient's balance, counts toward receivables and every KPI,
                                and its lines lock — correcting it afterwards means voiding
                                and reissuing.
                            </div>

                            <dl style="display:grid;grid-template-columns:auto 1fr;gap:6px 14px;margin:0 0 18px;font-size:13px;">
                                <dt style="color:var(--text-light);font-weight:600;">Patient</dt>
                                <dd style="margin:0;font-weight:600;">{{ $invoice->patient->full_name ?? '-' }}</dd>
                                <dt style="color:var(--text-light);font-weight:600;">Lines</dt>
                                <dd style="margin:0;">{{ $invoice->items->count() }}</dd>
                                <dt style="color:var(--text-light);font-weight:600;">Total</dt>
                                <dd style="margin:0;font-weight:700;">{{ \App\Services\LocaleSettings::money($invoice->total_amount) }}</dd>
                            </dl>

                            <div class="mb-3">
                                <label for="finalizeReason" class="form-label">Reason <span class="text-danger">*</span></label>
                                <textarea name="reason" id="finalizeReason" rows="2" maxlength="500" required class="form-control"
                                          placeholder="Reviewed against the EMR and approved for posting"></textarea>
                                <div class="form-text">Recorded in the audit log against your name.</div>
                            </div>

                            @if ($stepUpView['usesMfa'])
                                <div class="mb-3">
                                    <label for="finalizeCode" class="form-label">
                                        {{ $stepUpView['method'] === \App\Services\MfaService::METHOD_EMAIL ? 'Verification code' : 'Authenticator code' }}
                                        <span class="text-danger">*</span>
                                    </label>
                                    <input type="text" name="code" id="finalizeCode" maxlength="16" required
                                           autocomplete="one-time-code" inputmode="numeric" class="form-control"
                                           placeholder="{{ $stepUpView['method'] === \App\Services\MfaService::METHOD_EMAIL ? 'Code sent to '.$stepUpView['maskedEmail'] : '6-digit code' }}">
                                    <div class="form-text">
                                        {{ $codeState['autoSent'] ? 'A code has just been emailed to you.' : 'Or use a recovery code (XXXX-XXXX-XXXX).' }}
                                    </div>
                                    @if ($codeState['mailError'])
                                        <div class="form-text text-danger">{{ $codeState['mailError'] }}</div>
                                    @endif
                                </div>
                            @else
                                {{-- No enrolled second factor. The password re-entry is the
                                     fallback this app already uses for its force-delete
                                     actions, rather than a shared secret. --}}
                                <div class="mb-3">
                                    <label for="finalizePassword" class="form-label">Your password <span class="text-danger">*</span></label>
                                    <input type="password" name="password" id="finalizePassword" required autocomplete="current-password" class="form-control">
                                    <div class="form-text">
                                        You have no authenticator enrolled. Enrol in Profile → Security
                                        to use a code here instead.
                                    </div>
                                </div>
                            @endif
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn-outline-pill" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn-primary-pill" data-no-global-action>
                                <i class="fa-solid fa-circle-check"></i> Finalize and post
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endcanEdit

@canEdit('billing')
    @if ($invoice->isDraft())
        <!-- Discard Draft Modal. Superseded drafts only — the stay's sole
             current draft is rejected server-side by ArchiveEligibility. -->
        <div class="modal fade" id="discardDraftModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="{{ route('billing.invoices.discard', $invoice) }}" method="POST">
                        @csrf
                        @include('partials.idem-key')
                        <div class="modal-header">
                            <h5 class="modal-title">Discard draft {{ $invoice->invoice_no }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p style="font-size:13px;color:var(--text-secondary);">
                                Only superseded drafts can be discarded (stale against the chart,
                                covered by a finalized bill, or duplicated for the same stay).
                                The chart is untouched, so the bill can be regenerated.
                            </p>
                            <div class="mb-3">
                                <label class="form-label">Reason <span class="text-danger">*</span></label>
                                <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="e.g. Superseded draft"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" data-no-global-action>Discard draft</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endcanEdit

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    var container = document.getElementById('editInvoiceItemsContainer');
    var addBtn = document.getElementById('addEditInvoiceItemBtn');
    var EDIT_BILL_ITEMS = ['Room & Board','Laboratory Charges','Pharmacy / Medicines','Professional Fee \u2014 Doctor','Professional Fee \u2014 Surgeon','Anesthesia Fee','Operating Room Fee','Emergency Room Fee','Radiology / Imaging','Dialysis','Physical Therapy','Medical Supplies','PhilHealth Deduction','Senior Citizen Discount','Miscellaneous'];
    var editBillSeq = 100;
    function editBillDescCombo(uid, idx) {
        var opts = '<option value="">Select item...</option>' + EDIT_BILL_ITEMS.map(function (v) {
            return '<option value="' + v + '">' + v + '</option>';
        }).join('') + '<option value="__other">Other (please specify)</option>';
        return '<select class="form-select" data-combo-select="' + uid + '" data-required="1" required>' + opts + '</select>'
            + '<input type="text" name="items[' + idx + '][description]" id="' + uid + '" class="form-control mt-2" placeholder="Specify item..." style="display:none;">';
    }
    if (container && addBtn) {
        addBtn.addEventListener('click', function() {
            var idx = container.querySelectorAll('.edit-item-row').length;
            var row = document.createElement('div');
            row.className = 'row g-2 mb-2 edit-item-row';
            row.innerHTML = '<div class="col-7">' + editBillDescCombo('edInvDescNew' + (editBillSeq++), idx) + '</div>'
                + '<div class="col-4"><input type="number" step="0.01" min="0.01" name="items['+idx+'][amount]" class="form-control" placeholder="Amount" required></div>'
                + '<div class="col-1 d-flex align-items-center"><button type="button" class="btn btn-outline-danger btn-sm remove-edit-item-btn" data-no-global-action><i class="fa-solid fa-xmark"></i></button></div>';
            container.appendChild(row);
        });
        container.addEventListener('click', function(e) {
            var btn = e.target.closest('.remove-edit-item-btn');
            if (!btn) return;
            if (container.querySelectorAll('.edit-item-row').length <= 1) { alert('At least one line item is required.'); return; }
            btn.closest('.edit-item-row').remove();
            container.querySelectorAll('.edit-item-row').forEach(function(r, i) {
                r.querySelectorAll('input').forEach(function(inp) {
                    if (inp.name.includes('[description]')) inp.name = 'items['+i+'][description]';
                    if (inp.name.includes('[amount]')) inp.name = 'items['+i+'][amount]';
                });
            });
        });
    }
    @if ($errors->any())
        var m = document.getElementById('editInvoiceModal');
        if (m && window.bootstrap) new bootstrap.Modal(m).show();
    @endif
});
</script>
@endpush
