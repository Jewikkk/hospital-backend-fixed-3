@extends('layouts.portal')

@section('title', 'Visit ' . $admission->admission_no)

@section('content')
    <div class="portal-card">
        <h2>Visit {{ $admission->admission_no }}</h2>
        <p class="portal-muted">{{ $admission->patient->full_name ?? '' }} · {{ $admission->patient->patient_no ?? '' }}</p>
        <dl class="portal-kv">
            <dt>Admission date</dt><dd>{{ $admission->admission_date?->format('M d, Y h:i A') ?? '—' }}</dd>
            <dt>Discharge date</dt><dd>{{ $admission->discharge_date?->format('M d, Y h:i A') ?? 'Still admitted' }}</dd>
            <dt>Department</dt><dd>{{ $admission->department ?? '—' }}</dd>
            <dt>Diagnosis</dt><dd>{{ $admission->diagnosis ?? '—' }}</dd>
            <dt>Room / Bed</dt><dd>{{ $admission->room ?? '—' }}{{ $admission->bed ? ' / '.$admission->bed : '' }}</dd>
            <dt>Attending physician</dt><dd>{{ $admission->attending_physician ?? '—' }}</dd>
            <dt>Status</dt><dd>{{ $admission->status ?? '—' }}</dd>
        </dl>
    </div>

    <div class="portal-card">
        <h4>Patient snapshot</h4>
        <dl class="portal-kv">
            <dt>Age / Gender</dt><dd>{{ $admission->patient->age ?? '—' }} years · {{ $admission->patient->gender ?? '—' }}</dd>
            <dt>Blood type</dt><dd>{{ $admission->patient->blood_type ?? '—' }}</dd>
            <dt>Height / Weight</dt><dd>{{ $admission->patient->height_cm !== null ? $admission->patient->height_cm.' cm' : '—' }} · {{ $admission->patient->weight_kg !== null ? $admission->patient->weight_kg.' kg' : '—' }}</dd>
            <dt>BMI</dt><dd>{{ $admission->patient->bmi !== null ? $admission->patient->bmi.($admission->patient->bmi_category ? ' ('.$admission->patient->bmi_category.')' : '') : 'Not recorded' }}</dd>
        </dl>
    </div>

    <div class="portal-card">
        <h4>Conditions ({{ $admission->patient->conditions->count() }})</h4>
        <table class="portal-table">
            <thead><tr><th>Condition</th><th>Diagnosed</th><th>Status</th><th>Severity</th></tr></thead>
            <tbody>
                @forelse ($admission->patient->conditions as $condition)
                    <tr>
                        <td>{{ $condition->condition }}</td>
                        <td>{{ $condition->diagnosis_date?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $condition->status ?? '—' }}</td>
                        <td>{{ $condition->severity ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="portal-muted">No conditions on file.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="portal-card">
        <h4>Allergies ({{ $admission->patient->allergies->count() }})</h4>
        <table class="portal-table">
            <thead><tr><th>Allergen</th><th>Reaction</th><th>Severity</th><th>Identified</th></tr></thead>
            <tbody>
                @forelse ($admission->patient->allergies as $allergy)
                    <tr>
                        <td>{{ $allergy->allergen }}</td>
                        <td>{{ $allergy->reaction ?? '—' }}</td>
                        <td><span class="portal-pill {{ str_contains(strtolower($allergy->severity ?? ''), 'severe') ? 'bad' : 'warn' }}">{{ $allergy->severity ?? '—' }}</span></td>
                        <td>{{ $allergy->date_identified?->format('M d, Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="portal-muted">No allergies on file.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="portal-card">
        <h4>Surgeries ({{ $admission->patient->surgeries->count() }})</h4>
        <table class="portal-table">
            <thead><tr><th>Procedure</th><th>Date</th><th>Surgeon</th><th>Facility</th></tr></thead>
            <tbody>
                @forelse ($admission->patient->surgeries as $surgery)
                    <tr>
                        <td>{{ $surgery->procedure }}</td>
                        <td>{{ $surgery->surgery_date?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $surgery->surgeon ?? '—' }}</td>
                        <td>{{ $surgery->facility ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="portal-muted">No surgeries on file.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="portal-card">
        <h4>Immunizations ({{ $admission->patient->immunizations->count() }})</h4>
        <table class="portal-table">
            <thead><tr><th>Vaccine</th><th>Administered</th><th>Next due</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($admission->patient->immunizations as $immunization)
                    <tr>
                        <td>{{ $immunization->vaccine }}</td>
                        <td>{{ $immunization->date_administered?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $immunization->next_due?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $immunization->status ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="portal-muted">No immunizations on file.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="portal-muted" style="margin-top:12px;">Lab reports, prescriptions and billing for this visit live under their own sections. If anything looks wrong, request a correction below rather than editing — clinical records can only be changed by hospital staff.</p>
        <p><a class="portal-btn secondary" href="{{ route('portal.requests') }}">Request a correction</a></p>
    </div>
@endsection
