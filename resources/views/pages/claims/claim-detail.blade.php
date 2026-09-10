@extends('layouts.app')

@section('title', 'Claim ' . $claim->claim_no)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/claim-detail.css') }}">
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
                        <div><label>Insurance Provider</label><strong>{{ $claim->insurance_provider }}</strong></div>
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
                    @if ($claim->rejection_reason)
                        <div class="cd-rejection-reason">
                            <label>Rejection Reason</label>
                            <p>{{ $claim->rejection_reason }}</p>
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
            </div>
        </div>

    </div>

@endsection
