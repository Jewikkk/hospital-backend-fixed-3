@extends('layouts.portal')

@section('title', 'Visit ' . $admission->admission_no)

@section('content')
    <div class="portal-card">
        <h2>Visit {{ $admission->admission_no }}</h2>
        <dl class="portal-kv">
            <dt>Admission date</dt><dd>{{ $admission->admission_date?->format('M d, Y h:i A') ?? '—' }}</dd>
            <dt>Discharge date</dt><dd>{{ $admission->discharge_date?->format('M d, Y h:i A') ?? 'Still admitted' }}</dd>
            <dt>Department</dt><dd>{{ $admission->department ?? '—' }}</dd>
            <dt>Diagnosis</dt><dd>{{ $admission->diagnosis ?? '—' }}</dd>
            <dt>Room / Bed</dt><dd>{{ $admission->room ?? '—' }}{{ $admission->bed ? ' / '.$admission->bed : '' }}</dd>
            <dt>Attending physician</dt><dd>{{ $admission->attending_physician ?? '—' }}</dd>
            <dt>Status</dt><dd>{{ $admission->status ?? '—' }}</dd>
        </dl>
        <p class="portal-muted" style="margin-top:12px;">If anything looks wrong, request a correction below rather than editing — clinical records can only be changed by hospital staff.</p>
        <p><a class="portal-btn secondary" href="{{ route('portal.requests') }}">Request a correction</a></p>
    </div>
@endsection
