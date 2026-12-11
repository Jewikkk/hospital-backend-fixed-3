@extends('layouts.landing')

@section('title', 'Welcome')

@section('content')
@php
    // Hospital facts come from System Settings so the landing page always
    // matches the letterhead used across the app (safe fallbacks included).
    $s = \App\Services\SettingsCache::all();
    $hospitalName = $s['hospital_name'] ?? $s['system_name'] ?? 'CITY CARE HOSPITAL';

    $departments = [
        ['fa-kit-medical', 'Emergency & Outpatient', 'Round-the-clock assessment and treatment for urgent conditions, injuries, and walk-in consultations.'],
        ['fa-stethoscope', 'Internal Medicine', 'Diagnosis and long-term management of adult conditions affecting the heart, lungs, kidneys, and other internal organs.'],
        ['fa-user-doctor', 'Surgery', 'Operating and recovery services for planned and emergency procedures, with coordinated pre- and post-operative care.'],
        ['fa-baby', 'Pediatrics', 'Gentle, development-focused care for infants, children, and adolescents — from routine check-ups to specialized treatment.'],
        ['fa-flask-vial', 'Laboratory', 'Accurate clinical testing and diagnostics that support timely, evidence-based treatment decisions.'],
        ['fa-pills', 'Pharmacy', 'Safe dispensing of prescribed medicines, with guidance on proper use and dosage.'],
        ['fa-x-ray', 'Radiology & Imaging', 'X-ray, ultrasound, and related imaging scans, interpreted by qualified specialists to aid diagnosis.'],
        ['fa-file-invoice-dollar', 'Billing & Insurance Claims', 'Clear billing statements and assistance with PhilHealth and HMO claims, charges, and payments.'],
    ];

    $news = [
        ['fa-syringe', 'Free Influenza Vaccination Drive', 'Free flu shots for senior citizens and persons with comorbidities at the Outpatient Department, Monday to Friday, 8:00 AM–4:00 PM. Walk-ins welcome.', 3],
        ['fa-mobile-screen-button', 'Patient Portal Enrollment Now Open', 'Register online to securely view your lab results, prescriptions, and billing statements, and to submit data requests from home.', 10],
        ['fa-clock', 'Extended Outpatient Consultation Hours', 'Evening clinics are now available on weekdays for outpatient consultations. Please check with the Admissions Office for schedules.', 17],
    ];
@endphp

{{-- ============================ HERO ============================ --}}
<section class="landing-hero">
    <img class="landing-hero-img" src="{{ vasset('assets/img/hero-team.jpg') }}" alt="Doctors and a nurse consulting a patient in a modern hospital clinic" fetchpriority="high">
    <div class="landing-hero-overlay" aria-hidden="true"></div>
    <div class="landing-wrap landing-hero-content landing-reveal">
        <p class="landing-eyebrow">Hospital Information Management System</p>
        <h1>{{ $hospitalName }}</h1>
        <p class="landing-hero-sub">Quality care, supported by secure digital systems for our patients and care teams.</p>
        <div class="landing-hero-actions">
            <a class="landing-btn landing-btn-primary" href="{{ route('login') }}"><i class="fa-solid fa-user-doctor"></i> Login as Hospital Staff</a>
            <a class="landing-btn landing-btn-glass" href="{{ route('portal.login') }}"><i class="fa-solid fa-bed-pulse"></i> Login as Patient</a>
        </div>
    </div>
</section>

{{-- ============================ ABOUT ============================ --}}
<section class="landing-section" id="about">
    <div class="landing-wrap landing-about">
        <div class="landing-about-media landing-reveal">
            <img src="{{ vasset('assets/img/care.jpg') }}" alt="A doctor speaking warmly with a senior patient in a hospital corridor" loading="lazy">
        </div>
        <div class="landing-reveal">
            <p class="landing-eyebrow landing-eyebrow-dark">About the Hospital</p>
            <h2>Your health, our priority</h2>
            <p>
                {{ $hospitalName }} provides compassionate, patient-centered care supported by modern
                clinical and administrative systems. From admission to discharge, our care teams work
                together so every patient receives timely, safe, and well-coordinated treatment.
            </p>
            <p>
                Patients can conveniently access their records, lab results, prescriptions, and billing
                information through the secure Patient Portal, while our staff use the Hospital
                Information Management System to deliver faster, safer care.
            </p>
            <ul class="landing-facts">
                @if(!empty($s['hospital_address']))
                    <li><i class="fa-solid fa-location-dot"></i><span>{{ $s['hospital_address'] }}</span></li>
                @endif
                @if(!empty($s['hospital_phone']))
                    <li><i class="fa-solid fa-phone"></i><span>{{ $s['hospital_phone'] }}</span></li>
                @endif
                @if(!empty($s['hospital_email']))
                    <li><i class="fa-regular fa-envelope"></i><span>{{ $s['hospital_email'] }}</span></li>
                @endif
            </ul>
        </div>
    </div>
</section>

{{-- ============================ DEPARTMENTS ============================ --}}
<section class="landing-section landing-section-alt" id="departments">
    <div class="landing-wrap">
        <div class="landing-section-head landing-reveal">
            <p class="landing-eyebrow landing-eyebrow-dark">Our Services</p>
            <h2>Departments</h2>
            <p class="landing-section-sub">Clinical and support services working together around every patient.</p>
        </div>
        <div class="landing-grid landing-grid-dept">
            @foreach($departments as $dept)
                <article class="landing-card">
                    <span class="landing-card-icon"><i class="fa-solid {{ $dept[0] }}"></i></span>
                    <h3>{{ $dept[1] }}</h3>
                    <p>{{ $dept[2] }}</p>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- ============================ NEWS ============================ --}}
<section class="landing-section" id="news">
    <div class="landing-wrap">
        <div class="landing-section-head landing-reveal">
            <p class="landing-eyebrow landing-eyebrow-dark">Stay Informed</p>
            <h2>News &amp; Announcements</h2>
            <p class="landing-section-sub">Updates from the hospital and guidance for patients and staff.</p>
        </div>
        <div class="landing-grid landing-grid-news">
            @foreach($news as $item)
                <article class="landing-card">
                    <div class="landing-news-meta">
                        <span class="landing-card-icon landing-card-icon-sm"><i class="fa-solid {{ $item[0] }}"></i></span>
                        <span class="landing-date-badge"><i class="fa-regular fa-calendar"></i> {{ now()->subDays($item[3])->format('M d, Y') }}</span>
                    </div>
                    <h3>{{ $item[1] }}</h3>
                    <p>{{ $item[2] }}</p>
                </article>
            @endforeach
        </div>
    </div>
</section>

{{-- ============================ CTA BAND ============================ --}}
<section class="landing-cta">
    <div class="landing-wrap landing-cta-inner landing-reveal">
        <div>
            <h2>Secure online access for patients and staff</h2>
            <p>View records and results, or sign in to your clinical workspace — protected by multi-factor authentication and full audit logging.</p>
        </div>
        <div class="landing-hero-actions">
            <a class="landing-btn landing-btn-light" href="{{ route('login') }}"><i class="fa-solid fa-user-doctor"></i> Login as Hospital Staff</a>
            <a class="landing-btn landing-btn-glass" href="{{ route('portal.login') }}"><i class="fa-solid fa-bed-pulse"></i> Login as Patient</a>
        </div>
    </div>
</section>
@endsection
