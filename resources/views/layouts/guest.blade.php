<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if(\App\Services\AppearanceSettings::theme() === 'Dark') data-theme="dark"@endif>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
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
    <title>HIMS | Administration, Billing &amp; Healthcare Intelligence{{ isset($pageTitle) ? ' &mdash; '.$pageTitle : '' }}</title>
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
    <link rel="stylesheet" href="{{ vasset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ vasset('assets/css/auth.css') }}">
    <!-- Skeleton loading (shared by every page) -->
    <link rel="stylesheet" href="{{ vasset('assets/css/components/skeleton.css') }}">
    <!-- UI concept template polish (loaded last so it wins) -->
    <link rel="stylesheet" href="{{ vasset('assets/css/ui-template.css') }}">
</head>

<body class="auth-body">
    @php
        // Dynamic branding from the shared settings cache (safe fallbacks).
        $brandSettings = \App\Services\SettingsCache::all();
        $brandName = $brandSettings['hospital_name'] ?? $brandSettings['system_name'] ?? 'CITY CARE HOSPITAL';
        $brandShort = $brandSettings['system_short_name'] ?? 'HIMS';
        $brandTagline = 'Administration, Billing & Healthcare Intelligence';
        $brandLogoPath = $brandSettings['system_logo'] ?? null;
        $brandLogoUrl = $brandLogoPath ? \Illuminate\Support\Facades\Storage::url($brandLogoPath) : null;
    @endphp

    <div class="auth-shell">
        <div class="auth-topbar">
            <span class="auth-topbar-brand"><i class="fa-solid fa-hospital"></i>{{ $brandName }}</span>
            <span>{{ now()->format('l, F j, Y') }}</span>
        </div>

    <div class="auth-split">

        @include('partials.page-skeleton')

        <aside class="auth-hero">
            <div class="auth-hero-brand">
                @if($brandLogoUrl)
                    <img src="{{ $brandLogoUrl }}" alt="{{ $brandShort }} logo" class="auth-hero-logo" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                    <div class="logo-box" style="display:none;"><i class="fa-solid fa-hospital"></i></div>
                @else
                    <div class="logo-box"><i class="fa-solid fa-hospital"></i></div>
                @endif
                <h1>{{ $brandShort }}</h1>
                <p class="auth-hero-hospital">{{ $brandName }}</p>
                <p class="auth-hero-tagline">{{ $brandTagline }}</p>
                <div class="auth-hero-info">
                    @if(!empty($brandSettings['hospital_address']))
                        <p><i class="fa-solid fa-location-dot"></i><span>{{ $brandSettings['hospital_address'] }}</span></p>
                    @endif
                    @if(!empty($brandSettings['hospital_phone']))
                        <p><i class="fa-solid fa-phone"></i><span>{{ $brandSettings['hospital_phone'] }}</span></p>
                    @endif
                    @if(!empty($brandSettings['hospital_email']))
                        <p><i class="fa-regular fa-envelope"></i><span>{{ $brandSettings['hospital_email'] }}</span></p>
                    @endif
                    @if(!empty($brandSettings['hospital_doh_license_no']))
                        <p class="auth-hero-info-fine">DOH License No. {{ $brandSettings['hospital_doh_license_no'] }}</p>
                    @endif
                    @if(!empty($brandSettings['hospital_philhealth_no']))
                        <p class="auth-hero-info-fine">PhilHealth No. {{ $brandSettings['hospital_philhealth_no'] }}</p>
                    @endif
                </div>
            </div>
            <div class="auth-hero-foot">
                <span><i class="fa-solid fa-shield-halved"></i> Secure access</span>
                <span><i class="fa-solid fa-clock"></i> {{ now()->format('F j, Y') }}</span>
            </div>
        </aside>

        <div class="auth-card">

            <div class="auth-brand auth-brand-compact">
                <div class="logo-box"><i class="fa-solid fa-hospital"></i></div>
                <h1>{{ $brandShort }}</h1>
                <p>{{ $brandName }}</p>
            </div>

            {{ $slot }}

        </div>

    </div>

        <footer class="auth-footer">
            <p>&copy; {{ now()->year }} {{ $brandName }}. Protected under the Data Privacy Act of 2012 (RA 10173).</p>
            <p>{{ $brandShort }} {{ config('app.version', 'v2.3.1') }} &middot; Authorized personnel only &mdash; all access is logged.</p>
        </footer>
    </div>

    <!-- Bootstrap -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Skeleton loading controller -->
    <script src="{{ vasset('assets/js/page-loader.js') }}"></script>

    <!-- Main JS -->
    <script src="{{ vasset('assets/js/app.js') }}"></script>

    <!-- Password visibility toggle + Caps Lock hint (auth pages) -->
    <script src="{{ vasset('assets/js/password-toggle.js') }}"></script>

</body>

</html>
