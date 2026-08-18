@extends('layouts.app')

@section('title', 'Medical History')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/medical-records.css') }}">
@endpush

@section('content')

    <div class="mh-page-header">
        <div>
            <h1 class="mh-title">
                Electronic Medical Records
                <span class="mh-title-sep">/</span>
                <span class="mh-title-sub">Medical History</span>
            </h1>
            <div class="mh-breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right"></i>
                <a href="{{ route('emr.patient-registry') }}">Electronic Medical Records</a>
                <i class="fa-solid fa-chevron-right"></i>
                <span class="current">Medical History</span>
            </div>
        </div>
    </div>

    @include('pages.emr.partials.no-patient-selected')

@endsection