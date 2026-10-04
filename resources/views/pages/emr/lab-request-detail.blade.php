@extends('layouts.app')

@section('title', 'Lab Request ' . $labRequest->request_no)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claim-detail.css') }}">
@endpush

@section('content')

    <div class="cd-header-row">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Laboratory Request Detail</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $labRequest->request_no }}</span>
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
                    <h4>Request Information</h4>
                    <span class="cd-status-pill {{ Str::lower($labRequest->status) }}">{{ $labRequest->status }}</span>
                </div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Request Number</label><strong>{{ $labRequest->request_no }}</strong></div>
                        <div><label>Test Type</label><strong>{{ $labRequest->test_type }}</strong></div>
                        <div><label>Department</label><strong>{{ $labRequest->department }}</strong></div>
                        <div><label>Requested By</label><strong>{{ $labRequest->requested_by }}</strong></div>
                        <div><label>Date Requested</label><strong>{{ $labRequest->date_requested ? $labRequest->date_requested->format('M d, Y h:i A') : '-' }}</strong></div>
                        <div><label>Priority</label><strong>{{ $labRequest->priority }}</strong></div>
                        <div><label>Status</label><strong>{{ $labRequest->status }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Patient Information</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Patient Name</label><strong>{{ $labRequest->patient->full_name ?? '-' }}</strong></div>
                        <div><label>Patient No.</label><strong>{{ $labRequest->patient->patient_no ?? '-' }}</strong></div>
                    </div>
                </div>
            </div>

            @if ($labRequest->results->count())
                <div class="cd-card">
                    <div class="cd-card-header"><h4>Lab Results ({{ $labRequest->results->count() }})</h4></div>
                    <div class="cd-card-body">
                        <table class="cd-table">
                            <thead><tr><th>Parameter</th><th>Result</th><th>Reference Range</th><th>Interpretation</th></tr></thead>
                            <tbody>
                                @foreach ($labRequest->results as $result)
                                    <tr>
                                        <td><strong>{{ $result->parameter }}</strong></td>
                                        <td>{{ $result->result }}</td>
                                        <td>{{ $result->reference_range }}</td>
                                        <td>
                                            {{-- Styled by clinical significance, using the interpretation
                                                 itself as the class. The old
                                                 mapping borrowed verification
                                                 vocabulary: Normal read as
                                                 "verified", High/Critical as
                                                 "unverified", and everything
                                                 else fell into the grey
                                                 "pending" class — so a
                                                 legitimate Low result looked
                                                 unverified. --}}
                                            <span class="cd-status-pill {{ Str::lower((string) $result->interpretation) }}">{{ $result->interpretation }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                <div class="cd-card">
                    <div class="cd-card-header"><h4>Lab Results</h4></div>
                    <div class="cd-card-body">
                        {{-- No form here on purpose. A result is reported by the
                             laboratory system, not typed in by whoever has this screen
                             open: reference ranges and interpretations belong to the
                             lab that ran the test, and a hand-entered one is a
                             clinical value with no provenance. Results arrive via
                             POST /api/emr/lab-requests/{id}/results and appear here. --}}
                        <p class="text-muted mb-1">No results reported for this request yet.</p>
                        <p class="text-muted" style="font-size:12px">
                            <i class="fa-solid fa-satellite-dish"></i>
                            Results are received from the laboratory system and appear here automatically.
                            Nothing on this screen can be edited &mdash; if a value looks wrong, ask the laboratory to
                            reissue it rather than amending it here.
                        </p>
                    </div>
                </div>
            @endif
        </div>

        <div class="cd-sidebar">
            <div class="cd-side-card">
                <h4>Quick Actions</h4>
                <a href="{{ route('emr.laboratory-results') }}" class="btn-cdoc-outline full-width"><i class="fa-solid fa-arrow-left"></i> Back to Lab Results</a>
                @canEdit('emr')
                    @if (!in_array($labRequest->status, ['Released', 'Cancelled'], true))
                        <form action="{{ route('emr.laboratory-results.status.update', $labRequest) }}" method="POST" style="margin-top:8px;">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="Released">
                            <button type="submit" class="btn-cdoc-outline full-width" data-no-global-action onclick="return confirm('Release request {{ $labRequest->request_no }} with its recorded results?');"><i class="fa-solid fa-circle-check"></i> Release Results</button>
                        </form>
                        <form action="{{ route('emr.laboratory-results.status.update', $labRequest) }}" method="POST" style="margin-top:8px;">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="Cancelled">
                            <button type="submit" class="btn-cdoc-outline full-width" data-no-global-action onclick="return confirm('Cancel request {{ $labRequest->request_no }}?');"><i class="fa-solid fa-ban"></i> Cancel Request</button>
                        </form>
                    @endif
                @endcanEdit
            </div>
        </div>

    </div>

@endsection
