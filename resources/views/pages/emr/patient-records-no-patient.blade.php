@extends('layouts.app')

@section('title', 'Patient Records')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/patient-records.css') }}">
@endpush

@section('content')

    <div class="page-header-row">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Patient Records</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Patient Records</span>
            </p>
        </div>

        <div class="page-header-actions">
            <button class="btn-outline-pill" data-no-global-action onclick="window.location.href='{{ route('emr.patient-registry') }}'">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Patient List
            </button>
        </div>
    </div>

    @include('pages.emr.partials.no-patient-selected')

@endsection

@push('scripts')
<script>
    // Fallback: if backend session had no patient but localStorage does, redirect to last viewed
    try {
        var lastId = localStorage.getItem('emr_last_patient_id') || sessionStorage.getItem('emr_last_patient_id');
        if (lastId && !new URLSearchParams(window.location.search).has('patient') && /^\d+$/.test(lastId)) {
            window.location.href = window.location.pathname + '?patient=' + encodeURIComponent(lastId);
        }
    } catch(e){}
</script>
@endpush