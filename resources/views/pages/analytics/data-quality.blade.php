@extends('layouts.app')

@section('title', 'Data Quality')

@section('content')
    <div class="container-fluid py-4">
        <h1 class="h3 mb-3">Data Quality &amp; Preprocessing</h1>
        <p class="text-muted">Deterministic checks for duplicate, incomplete and invalid patient records. Fix the source data; no silent cleaning is applied.</p>

        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <div class="text-muted small">Patients scanned</div>
                    <div class="h4 mb-0">{{ number_format($report['summary']['patients'] ?? 0) }}</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <div class="text-muted small">Duplicate patients</div>
                    <div class="h4 mb-0">{{ number_format($report['summary']['duplicate_patients'] ?? 0) }}</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <div class="text-muted small">Incomplete records</div>
                    <div class="h4 mb-0">{{ number_format($report['summary']['missing_fields'] ?? 0) }}</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card"><div class="card-body">
                    <div class="text-muted small">Invalid formats</div>
                    <div class="h4 mb-0">{{ number_format($report['summary']['invalid_formats'] ?? 0) }}</div>
                </div></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Issues ({{ number_format($report['total_issues'] ?? 0) }})</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr><th>Patient</th><th>Type</th><th>Message</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($report['issues'] ?? [] as $issue)
                            <tr>
                                <td>{{ $issue['patient_no'] ?? $issue['patient_id'] }} — {{ $issue['patient_name'] ?? '' }}</td>
                                <td>{{ $issue['type'] }}</td>
                                <td>{{ $issue['message'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center">No data quality issues found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection