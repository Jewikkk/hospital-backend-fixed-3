@extends('layouts.portal')

@section('title', 'Patients Portal')

@section('content')
    <div class="portal-card">
        <h2>Patients Portal</h2>
        <p class="portal-muted">Your health information, in one secure place.</p>
        <p><strong>{{ $patient->full_name }}</strong> · {{ $patient->patient_no }} &nbsp;<span class="portal-pill">Verified</span></p>
    </div>

    <div class="portal-grid">
        <a class="portal-tile" href="{{ route('portal.records') }}">
            <i class="fa-solid fa-file-lines"></i>
            <h5>Medical Records</h5>
            <p>Visits, diagnoses and clinical summaries</p>
            <p class="count">{{ $visits }}</p>
        </a>
        <a class="portal-tile" href="{{ route('portal.labs') }}">
            <i class="fa-solid fa-flask"></i>
            <h5>Lab Results</h5>
            <p>Released laboratory reports</p>
            <p class="count">{{ $labCount }}</p>
        </a>
        <a class="portal-tile" href="{{ route('portal.prescriptions') }}">
            <i class="fa-solid fa-pills"></i>
            <h5>Prescriptions</h5>
            <p>Medication instructions and history</p>
            <p class="count">{{ $rxCount }}</p>
        </a>
        <a class="portal-tile" href="{{ route('portal.billing') }}">
            <i class="fa-solid fa-receipt"></i>
            <h5>Billing &amp; Payments</h5>
            <p>Statements, receipts and balances</p>
            <p class="count">₱{{ number_format($outstanding, 2) }}</p>
        </a>
    </div>

    <div class="portal-card" style="margin-top:16px;">
        <h4><i class="fa-solid fa-shield-halved"></i> Privacy &amp; Security</h4>
        <p class="portal-muted">Manage account security, review access history, and submit requests concerning your personal information.</p>
        <p>
            <a class="portal-btn secondary" href="{{ route('portal.notifications') }}">Notices ({{ $unreadNotifications }})</a>
            <a class="portal-btn secondary" href="{{ route('portal.requests') }}">My requests ({{ $openRequests }} open)</a>
            <a class="portal-btn secondary" href="{{ route('portal.access-history') }}">Access history</a>
            <a class="portal-btn secondary" href="{{ route('portal.security') }}">Security</a>
        </p>
    </div>
@endsection
