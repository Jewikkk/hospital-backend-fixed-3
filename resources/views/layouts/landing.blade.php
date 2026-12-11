<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if(\App\Services\AppearanceSettings::theme() === 'Dark') data-theme="dark"@endif>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="HIMS — Administration, Billing and Healthcare Intelligence: secure staff and patient portals for electronic medical records, administration, billing, insurance claims, and analytics.">
    {{-- Resume the page skeleton immediately if a navigation flagged it --}}
    <script>
        (function () {
            try {
                var flag = sessionStorage.getItem('hims_page_loading');
                if (flag && Date.now() - Number(flag) < 10000) {
                    document.documentElement.classList.add('hims-page-loading');
                }
            } catch (e) {}
        })();
    </script>
    <title>HIMS | Administration, Billing &amp; Healthcare Intelligence &mdash; @yield('title', 'Welcome')</title>
    {!! \App\Services\AppearanceSettings::cssVariables() !!}

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;450;500;550;600;650;700;750;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <!-- CSS -->
    <link rel="stylesheet" href="{{ vasset('assets/css/variables.css') }}">
    <link rel="stylesheet" href="{{ vasset('assets/css/typography.css') }}">
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/landing.css') }}">
    <!-- Skeleton loading (shared by every page) -->
    <link rel="stylesheet" href="{{ vasset('assets/css/components/skeleton.css') }}">
    <!-- UI concept template polish (loaded last so it wins) -->
    <link rel="stylesheet" href="{{ vasset('assets/css/ui-template.css') }}">
</head>

<body class="landing-body">
    @php
        // Dynamic branding from the shared settings cache (safe fallbacks),
        // same source as the guest/auth layout.
        $brandSettings = \App\Services\SettingsCache::all();
        $brandName = $brandSettings['hospital_name'] ?? $brandSettings['system_name'] ?? 'CITY CARE HOSPITAL';
        $brandShort = $brandSettings['system_short_name'] ?? 'HIMS';
        $brandLogoPath = $brandSettings['system_logo'] ?? null;
        $brandLogoUrl = $brandLogoPath ? \Illuminate\Support\Facades\Storage::url($brandLogoPath) : null;
    @endphp

    @include('partials.page-skeleton')

    <header class="landing-topbar">
        <div class="landing-wrap landing-topbar-inner">
            <a class="landing-brand" href="{{ url('/') }}" aria-label="{{ $brandName }} home">
                @if($brandLogoUrl)
                    <img src="{{ $brandLogoUrl }}" alt="{{ $brandShort }} logo" class="landing-brand-logo" onerror="this.style.display='none';">
                @else
                    <span class="landing-brand-mark"><i class="fa-solid fa-hospital"></i></span>
                @endif
                <span class="landing-brand-text">
                    <strong>{{ $brandShort }}</strong>
                    <small>Administration, Billing &amp; Healthcare Intelligence</small>
                </span>
            </a>
            <nav class="landing-nav" aria-label="Landing page navigation">
                <a href="#about">About</a>
                <a href="#departments">Departments</a>
                <a href="#news">News</a>
                @if(!empty($brandSettings['hospital_phone']))
                    <span class="landing-nav-phone"><i class="fa-solid fa-phone"></i> {{ $brandSettings['hospital_phone'] }}</span>
                @endif
            </nav>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="landing-footer">
        <div class="landing-wrap landing-footer-grid">
            <div>
                <p class="landing-footer-title">{{ $brandName }}</p>
                @if(!empty($brandSettings['hospital_address']))
                    <p><i class="fa-solid fa-location-dot"></i> {{ $brandSettings['hospital_address'] }}</p>
                @endif
                @if(!empty($brandSettings['hospital_phone']))
                    <p><i class="fa-solid fa-phone"></i> {{ $brandSettings['hospital_phone'] }}</p>
                @endif
                @if(!empty($brandSettings['hospital_email']))
                    <p><i class="fa-regular fa-envelope"></i> {{ $brandSettings['hospital_email'] }}</p>
                @endif
            </div>
            <div>
                <p class="landing-footer-title">Secure Access</p>
                <p><a href="{{ route('login') }}">Hospital Staff Login</a></p>
                <p><a href="{{ route('portal.login') }}">Patient Portal Login</a></p>
                <p><a href="#news">News &amp; Announcements</a></p>
            </div>
            <div>
                <p class="landing-footer-title">Privacy</p>
                <p>Your health information is protected under the Data Privacy Act of 2012 (RA 10173). Access to hospital systems is restricted to authorized users and is monitored and logged.</p>
            </div>
        </div>
        <div class="landing-wrap landing-footer-bar">
            <span>&copy; {{ now()->year }} {{ $brandName }}. All rights reserved.</span>
            <span>
                {{ $brandShort }} {{ config('app.version', 'v2.3.1') }}
                @if(!empty($brandSettings['hospital_doh_license_no'])) &middot; DOH License No. {{ $brandSettings['hospital_doh_license_no'] }} @endif
                @if(!empty($brandSettings['hospital_philhealth_no'])) &middot; PhilHealth No. {{ $brandSettings['hospital_philhealth_no'] }} @endif
            </span>
        </div>
    </footer>

    <!-- Skeleton loading controller -->
    <script src="{{ vasset('assets/js/page-loader.js') }}"></script>

    <!-- Back/forward-cache guard: restored pages reload, so logged-out
         Back navigation re-requests instead of re-rendering cached PHI -->
    <script src="{{ vasset('assets/js/session-guard.js') }}"></script>

</body>

</html>
