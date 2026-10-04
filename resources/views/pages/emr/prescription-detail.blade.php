@extends('layouts.app')

@section('title', 'Prescription ' . $prescription->rx_no)

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claim-detail.css') }}">
@endpush

@section('content')

    <div class="cd-header-row">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Prescription Detail</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">{{ $prescription->rx_no }}</span>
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
                    <h4>Prescription Information</h4>
                    <span class="cd-status-pill {{ Str::lower($prescription->status) }}">{{ $prescription->status }}</span>
                </div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>RX Number</label><strong>{{ $prescription->rx_no }}</strong></div>
                        <div><label>Date Prescribed</label><strong>{{ $prescription->date_prescribed ? $prescription->date_prescribed->format('M d, Y') : '-' }}</strong></div>
                        <div><label>Prescribed By</label><strong>{{ $prescription->prescribed_by }}</strong></div>
                        <div><label>Priority</label><strong>{{ $prescription->priority }}</strong></div>
                        <div><label>Status</label><strong>{{ $prescription->status }}</strong></div>
                    </div>
                </div>
            </div>

            <div class="cd-card">
                <div class="cd-card-header"><h4>Patient Information</h4></div>
                <div class="cd-card-body">
                    <div class="cd-info-grid">
                        <div><label>Patient Name</label><strong>{{ $prescription->patient->full_name ?? '-' }}</strong></div>
                        <div><label>Patient No.</label><strong>{{ $prescription->patient->patient_no ?? '-' }}</strong></div>
                    </div>
                </div>
            </div>

            @if ($prescription->items->count())
                <div class="cd-card">
                    <div class="cd-card-header"><h4>Medications ({{ $prescription->items->count() }})</h4></div>
                    <div class="cd-card-body">
                        <table class="cd-table">
                            <thead><tr><th>Medication</th><th>Dosage</th><th>Route</th><th>Frequency</th><th>Duration</th></tr></thead>
                            <tbody>
                                @foreach ($prescription->items as $item)
                                    <tr>
                                        <td><strong>{{ $item->medication }}</strong></td>
                                        <td>{{ $item->dosage }}</td>
                                        <td>{{ $item->route }}</td>
                                        <td>{{ $item->frequency }}</td>
                                        <td>{{ $item->duration }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                <div class="cd-card">
                    <div class="cd-card-header"><h4>Medications</h4></div>
                    <div class="cd-card-body">
                        <p class="text-muted">No medications recorded for this prescription.</p>
                    </div>
                </div>
            @endif

        </div>

        <div class="cd-sidebar">
            <div class="cd-side-card">
                <h4>Quick Actions</h4>
                <a href="{{ route('emr.prescriptions') }}" class="btn-cdoc-outline full-width"><i class="fa-solid fa-arrow-left"></i> Back to Prescriptions</a>
                @canEdit('emr')
                    @if (!in_array($prescription->status, ['Dispensed', 'Cancelled'], true))
                        @if ($prescription->status === 'Pending')
                            <form action="{{ route('emr.prescriptions.status.update', $prescription) }}" method="POST" style="margin-top:8px;">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="Pending Review">
                                <button type="submit" class="btn-cdoc-outline full-width" data-no-global-action onclick="return confirm('Submit prescription {{ $prescription->rx_no }} for pharmacy review?');"><i class="fa-solid fa-clipboard-check"></i> Submit for Review</button>
                            </form>
                        @endif
                        <form action="{{ route('emr.prescriptions.status.update', $prescription) }}" method="POST" style="margin-top:8px;">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="Dispensed">
                            <button type="submit" class="btn-cdoc-outline full-width" data-no-global-action onclick="return confirm('Dispense prescription {{ $prescription->rx_no }}?');"><i class="fa-solid fa-pills"></i> Dispense</button>
                        </form>
                        <form action="{{ route('emr.prescriptions.status.update', $prescription) }}" method="POST" style="margin-top:8px;">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="Cancelled">
                            <button type="submit" class="btn-cdoc-outline full-width" data-no-global-action onclick="return confirm('Cancel prescription {{ $prescription->rx_no }}?');"><i class="fa-solid fa-ban"></i> Cancel</button>
                        </form>
                    @endif
                @endcanEdit
            </div>
        </div>

    </div>

@endsection
