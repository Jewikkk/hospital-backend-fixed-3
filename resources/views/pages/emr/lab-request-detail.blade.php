@extends('layouts.app')

@section('title', 'Lab Request ' . $labRequest->request_no)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/claim-detail.css') }}">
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
                        <p class="text-muted">No results recorded for this request yet.</p>
                    </div>
                </div>
            @endif

            @canEdit('emr')
                @if (!in_array($labRequest->status, ['Released', 'Cancelled'], true))
                    <div class="cd-card">
                        <div class="cd-card-header"><h4>Record Result</h4></div>
                        <div class="cd-card-body">
                            <form action="{{ route('emr.laboratory-results.results.store', $labRequest) }}" method="POST">
                                @csrf
                                <div class="row g-3">
                                    <div class="col-md-6"><label class="form-label">Parameter <span class="text-danger">*</span></label><input type="text" name="parameter" class="form-control" value="{{ old('parameter') }}" placeholder="e.g. Hemoglobin" required></div>
                                    <div class="col-md-6"><label class="form-label">Result <span class="text-danger">*</span></label><input type="text" name="result" class="form-control" value="{{ old('result') }}" placeholder="e.g. 13.5 g/dL" required></div>
                                    <div class="col-md-6"><label class="form-label">Reference Range <span class="text-danger">*</span></label><input type="text" name="reference_range" class="form-control" value="{{ old('reference_range') }}" placeholder="e.g. 12.0 – 16.0 g/dL" required></div>
                                    <div class="col-md-6">
                                        {{-- Required: the column is NOT NULL, and a result
                                             without a reference range cannot be interpreted.
                                             The old "Not specified" default meant submitting
                                             the form with its own defaults hit a 500. --}}
                                        <label class="form-label">Interpretation <span class="text-danger">*</span></label>
                                        <select name="interpretation" class="form-select" required>
                                            @foreach (['Normal', 'Low', 'High', 'Critical', 'Abnormal'] as $interpOption)
                                                <option value="{{ $interpOption }}" @selected(old('interpretation') === $interpOption)>{{ $interpOption }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary mt-3" data-no-global-action><i class="fa-solid fa-plus"></i> Add Result</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endcanEdit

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
