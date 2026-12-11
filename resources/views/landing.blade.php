@extends('layouts.landing')

@section('title', 'Welcome')

@section('content')
@php
    // Hospital facts come from System Settings so the landing page always
    // matches the letterhead used across the app (safe fallbacks included).
    $s = \App\Services\SettingsCache::all();
    $hospitalName = $s['hospital_name'] ?? $s['system_name'] ?? 'CITY CARE HOSPITAL';

    $departments = [
        ['fa-notes-medical', 'Electronic Medical Records', 'Patient registry and records, admission and medical histories, laboratory results, and prescriptions — the clinical core of the system.'],
        ['fa-user-shield', 'Administration & Security', 'User accounts and roles, privacy and data protection, activity monitoring, backups, and system configuration — access controlled and fully audit-logged.'],
        ['fa-file-invoice-dollar', 'Billing & Discharge', 'Invoices, payments, and receipts, discharge clearance checks, price lists, and patient billing statements.'],
        ['fa-file-contract', 'Insurance Claims', 'PhilHealth and HMO claim preparation, submission tracking, and document management from filing to settlement.'],
        ['fa-chart-line', 'Healthcare Intelligence', 'Executive, patient, financial, and operational analytics — plus readmission intelligence and scheduled reports that guide decisions.'],
    ];

    $news = [
        ['fa-mobile-screen-button', 'Patient Portal Enrollment Now Open', 'Register online to securely view your lab results, prescriptions, and billing statements, and to submit data requests from home.', 3],
        ['fa-receipt', 'Online Billing Statements and E-Receipts', 'Patients can now view their statement of account and download official receipts anytime through the Patient Portal — no need to visit the Billing Office.', 10],
        ['fa-gear', 'Scheduled System Maintenance', 'The Administration, Billing and Healthcare Intelligence system will undergo scheduled maintenance this month. Please save your work and sign out before the window begins.', 17],
    ];
@endphp

{{-- ============================ HERO ============================ --}}
<section class="landing-hero">
    <img class="landing-hero-img" src="{{ vasset('assets/img/hero-team.jpg') }}" alt="Doctors and a nurse consulting a patient in a modern hospital clinic" fetchpriority="high">
    <div class="landing-hero-overlay" aria-hidden="true"></div>
    <div class="landing-wrap landing-hero-content landing-reveal">
        <p class="landing-eyebrow">Administration, Billing &amp; Healthcare Intelligence</p>
        <h1>{{ $hospitalName }}</h1>
        <p class="landing-hero-sub">The secure subsystem behind our hospital operations — electronic medical records, administration, billing &amp; discharge, insurance claims, and healthcare analytics.</p>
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
            <p class="landing-eyebrow landing-eyebrow-dark">About This System</p>
            <h2>One secure platform for administration, billing, and intelligence</h2>
            <p>
                {{ $hospitalName }} runs on many connected systems. This platform is the
                <strong>Administration, Billing and Healthcare Intelligence</strong> component — responsible
                for electronic medical records, user administration and security, billing and discharge
                operations, insurance claims, and the analytics that guide hospital decisions.
            </p>
            <p>
                Staff use it daily to maintain patient records and histories, review laboratory results
                and prescriptions, manage accounts and access, issue invoices and receipts, clear
                patients for discharge, process PhilHealth and HMO claims, and generate financial and
                operational reports. Patients, meanwhile, access their records, lab results,
                prescriptions, and billing statements through the secure Patient Portal.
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
            <p class="landing-eyebrow landing-eyebrow-dark">System Modules</p>
            <h2>What This System Handles</h2>
            <p class="landing-section-sub">Five areas, one secure platform behind the hospital&rsquo;s records, administration, billing, and reporting.</p>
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
