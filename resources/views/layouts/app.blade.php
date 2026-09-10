<!DOCTYPE html>
@php
    // Appearance settings (cached per request inside the service).
    $ssTheme = \App\Services\AppearanceSettings::theme();
    $ssBodyClasses = trim(\App\Services\AppearanceSettings::bodyClasses() . (\App\Services\AppearanceSettings::sidebarCollapsedByDefault() ? ' sidebar-collapsed' : ''));
    try {
        $ssShortName = \Illuminate\Support\Facades\DB::table('settings')->where('setting_key', 'system_short_name')->value('setting_value') ?: 'HIMS';
    } catch (\Throwable $e) {
        $ssShortName = 'HIMS';
    }
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if($ssTheme === 'Dark') data-theme="dark"@endif>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $ssShortName }} | @yield('title', 'Dashboard')</title>
    {!! \App\Services\AppearanceSettings::cssVariables() !!}
    @php
        // Hospital letterhead config for print — system_logo + full TIN/DOH (used by print.js)
        $printSettings = \Illuminate\Support\Facades\DB::table('settings')->pluck('setting_value', 'setting_key');
        $printLogoPath = $printSettings['system_logo'] ?? null;
        $printLogoUrl = $printLogoPath ? \Illuminate\Support\Facades\Storage::url($printLogoPath) : asset('assets/img/hims-logo.png');
        // Fallback to ui-avatars if logo file missing — JS will hide on error
        $printConfig = [
            'hospital_name' => $printSettings['hospital_name'] ?? 'CITY CARE HOSPITAL',
            'hospital_address' => $printSettings['hospital_address'] ?? '123 Healthcare Ave., Medical City, PH 1000',
            'hospital_phone' => $printSettings['hospital_phone'] ?? '(02) 8123-4567',
            'hospital_email' => $printSettings['hospital_email'] ?? 'info@citycare.ph',
            'hospital_tin' => $printSettings['hospital_tin'] ?? '000-123-456-000',
            'hospital_philhealth_no' => $printSettings['hospital_philhealth_no'] ?? '',
            'hospital_doh_license_no' => $printSettings['hospital_doh_license_no'] ?? '',
            'logoUrl' => $printLogoUrl,
            'app_version' => config('app.version', 'v2.3.1'),
            'printedBy' => auth()->check() ? auth()->user()->name : '',
            'printedByRole' => auth()->check() ? (auth()->user()->role ?? '') : '',
        ];
    @endphp
    <script>
        window.HIMS_PRINT_CONFIG = @json($printConfig);
    </script>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <!-- Main CSS -->
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/print.css') }}">

    @stack('styles')
</head>

<body class="{{ $ssBodyClasses }}">

    <script>
        window.HIMS_SIDEBAR_DEFAULT = @js(\App\Services\AppearanceSettings::sidebarCollapsedByDefault() ? 'collapsed' : 'expanded');
    </script>

    <div class="app-wrapper">

        <aside class="sidebar{{ \App\Services\AppearanceSettings::sidebarCollapsedByDefault() ? ' collapsed' : '' }}">
            @include('partials.sidebar')
        </aside>

        <main class="main-content">

            <header class="top-navbar">
                @include('partials.navbar')
            </header>

            <section class="page-content">
                @yield('content', $slot ?? '')
            </section>

        </main>

    </div>

    <!-- Bootstrap -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js"></script>

    @stack('scripts')

    <!-- Print helper (scoped preview-card) -->
    <script src="{{ asset('assets/js/print.js') }}"></script>
    <!-- Main JS -->
    <script src="{{ asset('assets/js/app.js') }}"></script>

</body>

</html>