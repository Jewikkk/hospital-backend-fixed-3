@extends('layouts.app')

@section('title', 'Claim ' . $claim->claim_no)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claim-detail.css') }}">
@endpush

@section('content')

    <div class="cd-header-row">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Claim Detail</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Insurance Claims</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $claim->claim_no }}</span>
            </p>
        </div>
        <div class="cd-header-actions">
            <a href="{{ url()->previous() }}" class="btn-cdoc-outline"><i class="fa-solid fa-arrow-left"></i> Back to List</a>
        </div>
    </div>

    <div class="cd-detail-grid">

        <div class="cd-main-col">

            <div class="cd-card">
                <div class="cd-card-header">
                    <h4>Claim Information</h4>
                    <span class="cd-status-pill {{ Str::lower($claim->status) }}">{{ $claim->status }}</span>
                </div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Claim Number</label><strong>{{ $claim->claim_no }}</strong></div>
                        <div><label>Claim Type</label><strong>{{ $claim->claim_type }}</strong></div>
                        <div><label>Date Filed</label><strong>{{ \App\Services\LocaleSettings::formatDate($claim->date_filed) }}</strong></div>
                        <div><label>Insurance Provider</label><strong>{{ $claim->insurance_label }}</strong></div>
                        <div><label>Coverage Package</label><strong>{{ $claim->insurancePackage?->name ?? '-' }}</strong></div>
                        <div><label>Policy / Member No.</label><strong>{{ $claim->policy_no ?? $claim->patient?->policy_no ?? '-' }}</strong></div>
                        <div><label>Primary Care Program</label><strong>{{ $claim->primary_care_program ?? $claim->patient?->primary_care_program ?? '-' }}</strong></div>
                        <div><label>Reviewer</label><strong>{{ $claim->reviewer ?? '-' }}</strong></div>
                        <div><label>Days Pending</label><strong>{{ $claim->days_pending ?? '-' }}</strong></div>
                        <div><label>Next Action</label><strong>{{ $claim->next_action ?? '-' }}</strong></div>
                        <div><label>Appeal Status</label><strong>{{ $claim->appeal_status ?? '-' }}</strong></div>
                        <div><label>Submission Deadline</label><strong>{{ \App\Services\LocaleSettings::formatDate($claim->submissionDeadline()) }}@if($claim->isSubmissionOverdue()) <span class="cd-verify-status" style="color:#b91c1c;">Overdue</span>@endif</strong></div>
                        <div><label>Appeal Deadline</label><strong>{{ \App\Services\LocaleSettings::formatDate($claim->appealDeadline()) }}</strong></div>
                    </div>
                    @if($claim->documents->count() && $claim->documents->contains(fn ($d) => strcasecmp((string) $d->status, 'Verified') !== 0))
                        <p style="margin-top:10px;font-size:12.5px;color:#92400e;background:#fef3c7;border:1px solid #fcd34d;border-radius:8px;padding:10px 12px;"><i class="fa-solid fa-triangle-exclamation"></i> {{ $claim->documents->filter(fn ($d) => strcasecmp((string) $d->status, 'Verified') !== 0)->count() }} document(s) still need verification — approval is blocked until all are verified.</p>
                    @endif
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Patient Information</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Patient Name</label><strong>{{ $claim->patient->full_name ?? '-' }}</strong></div>
                        <div><label>Patient No.</label><strong>{{ $claim->patient->patient_no ?? '-' }}</strong></div>
                        <div><label>Admission</label><strong>{{ $claim->admission ? $claim->admission->id : '-' }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Financial Summary</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Amount Claimed</label><strong>{{ \App\Services\LocaleSettings::money($claim->amount_claimed) }}</strong></div>
                        <div><label>Amount Approved</label><strong class="text-success">{{ \App\Services\LocaleSettings::money($claim->amount_approved) }}</strong></div>
                        <div><label>Amount Rejected</label><strong class="text-danger">{{ \App\Services\LocaleSettings::money($claim->amount_rejected) }}</strong></div>
                        <div><label>Payment Status</label><strong>{{ $claim->payment_status ?? '-' }}</strong></div>
                        <div><label>Date Approved</label><strong>{{ \App\Services\LocaleSettings::formatDate($claim->date_approved) }}</strong></div>
                        <div><label>Date Paid</label><strong>{{ \App\Services\LocaleSettings::formatDate($claim->date_paid) }}</strong></div>
                    </div>

                    @if (($coverage['package_id'] ?? null))
                        <div class="cd-rejection-reason">
                            <label>Package Coverage Quote</label>
                            <p>
                                {{ \App\Services\LocaleSettings::money($coverage['covered']) }} covered by
                                <strong>{{ $coverage['package'] }}</strong>;
                                patient share {{ \App\Services\LocaleSettings::money($coverage['patient_share']) }}.
                                {{ $coverage['reason'] }}
                                @if ($coverage['annual_limit'] !== null)
                                    Annual used {{ \App\Services\LocaleSettings::money($coverage['annual_used']) }}
                                    of {{ \App\Services\LocaleSettings::money($coverage['annual_limit']) }}.
                                @endif
                            </p>
                        </div>
                    @endif

                    @if ($insuranceCredit)
                        <div class="cd-rejection-reason">
                            <label>Insurance Credit</label>
                            <p>
                                {{ \App\Services\LocaleSettings::money($insuranceCredit->amount) }}
                                — {{ $insuranceCredit->status === \App\Models\InsuranceCredit::STATUS_SETTLED ? 'remitted by the insurer' : 'approved, awaiting the insurer\'s remittance' }}.
                                This amount is already deducted from the patient's outstanding balance.
                            </p>
                            @if ($insuranceCredit->payment)
                                <p class="text-light">Receipt {{ $insuranceCredit->payment->receipt_no }} &bull; paid {{ \App\Services\LocaleSettings::formatDate($insuranceCredit->settled_on) }}</p>
                            @endif
                        </div>
                    @elseif ($claim->status === 'Approved')
                        <div class="cd-rejection-reason">
                            <label>Insurance Credit</label>
                            <p class="text-light">No credit raised — the patient had no billed invoice when this claim was approved.</p>
                        </div>
                    @endif

                    @if ($insuranceCredit && $insuranceCredit->status === \App\Models\InsuranceCredit::STATUS_PENDING && auth()->user()?->canEditModule('billing'))
                        <div class="mt-3">
                            <button type="button" class="btn-lab-secondary" data-bs-toggle="modal" data-bs-target="#settleInsuranceModal">
                                Record Insurance Remittance
                            </button>
                        </div>
                    @endif

                    @if ($rejection_reason = $claim->rejection_reason)
                        <div class="cd-rejection-reason">
                            <label>Rejection Reason</label>
                            <p>{{ $rejection_reason }}</p>
                        </div>
                    @endif
                </div>
            </div>

            @if ($claim->documents->count())
                <div class="cd-card">
                    <div class="cd-card-header"><h4>Attached Documents ({{ $claim->documents->count() }})</h4></div>
                    <div class="cd-card-body">
                        <table class="cd-table">
                            <thead><tr><th>Document Name</th><th>Type</th><th>Uploaded By</th><th>Date</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($claim->documents as $doc)
                                    <tr>
                                        <td>{{ $doc->document_name }}</td>
                                        <td>{{ $doc->document_type }}</td>
                                        <td>{{ $doc->uploaded_by }}</td>
                                        <td>{{ $doc->date_uploaded->format('M d, Y') }}</td>
                                        <td><span class="cd-verify-status {{ Str::lower($doc->status) }}">{{ $doc->status }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

        </div>

        <div class="cd-sidebar">
            <div class="cd-side-card">
                <h4>Quick Actions</h4>
                <a href="{{ route('claims.pending') }}" class="btn-cdoc-outline full-width"><i class="fa-solid fa-arrow-left"></i> Back to Claims</a>
                @if ($claim->documents->count())
                    <a href="{{ route('claims.documents') }}" class="btn-cdoc-outline full-width"><i class="fa-solid fa-file-lines"></i> View Documents</a>
                @endif
                @canEdit('claims')
                    @if (in_array($claim->status, ['Approved', 'Rejected'], true))
                        <button class="btn-cdoc-outline full-width" data-bs-toggle="modal" data-bs-target="#archiveClaimModal" style="margin-top:8px;"><i class="fa-solid fa-box-archive"></i> Archive Claim</button>
                    @endif
                @endcanEdit
            </div>
        </div>

    </div>

    @canEdit('claims')
        @if (in_array($claim->status, ['Approved', 'Rejected'], true))
            <div class="modal fade" id="archiveClaimModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form action="{{ route('claims.archive', $claim) }}" method="POST">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title">Archive claim {{ $claim->claim_no }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p style="font-size:13px;color:var(--text-secondary);">
                                    Only duplicate or administratively-closed claims archive. Status history,
                                    documents, and rejection reasons are preserved. Archiving an approved
                                    claim voids its insurance credits (kept as Void history).
                                </p>
                                <div class="mb-3">
                                    <label class="form-label">Reason <span class="text-danger">*</span></label>
                                    <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="e.g. Duplicate claim entry"></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary" data-no-global-action>Archive claim</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcanEdit

    @if ($insuranceCredit && $insuranceCredit->status === \App\Models\InsuranceCredit::STATUS_PENDING && auth()->user()?->canEditModule('billing'))
        <div class="modal fade" id="settleInsuranceModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content" style="border-radius:16px;border:none;">
                    <form action="{{ route('billing.insurance.settle', $insuranceCredit) }}" method="POST">
                        @include('partials.idem-key')
                        @csrf
                        <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                            <h5 class="modal-title" style="font-weight:700;">Record Insurance Remittance</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p style="font-size:13px;color:var(--text-secondary);">
                                Insurer: <strong>{{ $claim->insurance_provider }}</strong> &nbsp;&bull;&nbsp;
                                Approved: <strong>{{ \App\Services\LocaleSettings::money($insuranceCredit->amount) }}</strong>
                            </p>
                            <div class="col-md-6 mb-3">
                                <label class="lab-filter-label">Amount Received <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0.01" max="{{ $insuranceCredit->amount }}" name="amount_received"
                                       value="{{ $insuranceCredit->amount }}" class="form-control" required>
                                <small class="text-light">May be less than the full credit for a partial remittance.</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="lab-filter-label">Date Received</label>
                                <input type="date" name="payment_date" value="{{ now()->toDateString() }}" class="form-control">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="lab-filter-label">Reference No.</label>
                                <input type="text" name="reference_no" maxlength="100" class="form-control" placeholder="e.g. PCSO claim number or bank reference">
                            </div>
                        </div>
                        <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                            <button type="button" class="btn-lab-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn-lab-primary" data-no-global-action>Record Remittance</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

@endsection
