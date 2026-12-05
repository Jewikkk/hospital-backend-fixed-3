<!DOCTYPE html>
@php
    // Appearance: per-user prefs override System Settings globals.
    $ssUser = auth()->check() ? auth()->user() : null;
    $ssTheme = $ssUser ? \App\Services\UserAppearanceSettings::themeFor($ssUser) : \App\Services\AppearanceSettings::theme();
    $ssCollapsed = $ssUser ? \App\Services\UserAppearanceSettings::sidebarCollapsedFor($ssUser) : \App\Services\AppearanceSettings::sidebarCollapsedByDefault();
    $ssBodyBase = $ssUser ? \App\Services\UserAppearanceSettings::bodyClassesFor($ssUser) : \App\Services\AppearanceSettings::bodyClasses();
    $ssBodyClasses = trim($ssBodyBase . ($ssCollapsed ? ' sidebar-collapsed' : ''));
    // Shared cache: every page used to issue its own settings query here.
    $ssShortName = \App\Services\SettingsCache::value('system_short_name', 'HIMS') ?: 'HIMS';
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if($ssTheme === 'Dark') data-theme="dark"@endif>

<head>
@if(config('app.build'))<!-- build: {{ config('app.build') }} -->@endif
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
    <title>{{ $ssShortName }} | @yield('title', 'Dashboard')</title>
    {!! $ssUser ? \App\Services\UserAppearanceSettings::cssVariablesFor($ssUser) : \App\Services\AppearanceSettings::cssVariables() !!}
    @php
        // Hospital letterhead config for print — system_logo + full TIN/DOH (used by print.js)
        $printSettings = \App\Services\SettingsCache::all();
        $printLogoPath = $printSettings['system_logo'] ?? null;
        // vasset() with no braces: this is a ternary inside a PHP block.
        $printLogoUrl = $printLogoPath ? \Illuminate\Support\Facades\Storage::url($printLogoPath) : vasset('assets/img/hims-logo.png');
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;450;500;550;600;650;700;750;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <!-- Tom Select (searchable capped dropdowns for all single-selects, see dropdown-enhance.js) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.6.2/dist/css/tom-select.bootstrap5.min.css">

    <!-- Main CSS -->
    <link rel="stylesheet" href="{{ vasset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ vasset('assets/css/print.css') }}">
    <!-- Skeleton loading (shared by every page) -->
    <link rel="stylesheet" href="{{ vasset('assets/css/components/skeleton.css') }}">

    @stack('styles')

    {{-- Global dropdown unify (native selects + Tom Select theme, centered
        lists). Linked AFTER page styles so the one current style wins over
        every per-page *-select / *-filter variant. --}}
    <link rel="stylesheet" href="{{ vasset('assets/css/components/dropdown-enhance.css') }}">

    {{-- UI concept template polish (loaded last so it wins) --}}
    <link rel="stylesheet" href="{{ vasset('assets/css/ui-template.css') }}">
</head>

<body class="{{ $ssBodyClasses }}">

    <script>
        window.HIMS_SIDEBAR_DEFAULT = @js($ssCollapsed ? 'collapsed' : 'expanded');
    </script>

    <div class="app-wrapper">

        <aside class="sidebar{{ $ssCollapsed ? ' collapsed' : '' }}">
            @include('partials.sidebar')
        </aside>

        <main class="main-content">

            <header class="top-navbar">
                @include('partials.navbar')
            </header>

            <section class="page-content">
                @include('partials.page-skeleton')
                @yield('content', $slot ?? '')
            </section>

        </main>

    </div>

    <!-- Bootstrap -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Skeleton loading controller (loaded before page scripts so the
         HIMSkeleton helper is available for AJAX table states) -->
    <script src="{{ vasset('assets/js/page-loader.js') }}"></script>

    @stack('scripts')

    <!-- Print helper (scoped preview-card) -->
    <script src="{{ vasset('assets/js/print.js') }}"></script>
    <!-- Main JS -->
    <script src="{{ vasset('assets/js/app.js') }}"></script>
    <!-- Back/forward-cache guard: restored pages reload, so logged-out
         Back navigation re-requests instead of re-rendering cached PHI -->
    <script src="{{ vasset('assets/js/session-guard.js') }}"></script>

    {{-- Tom Select + progressive enhancement (all single-select dropdowns, searchable, scroll-capped) --}}
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.6.2/dist/js/tom-select.complete.min.js"></script>
    <script src="{{ vasset('assets/js/dropdown-enhance.js') }}"></script>

    {{-- Global "dropdown + Other" combo behavior for modal forms (all modules).
        Pattern: a real <select data-combo-select="inputId"> (with the native
        arrow, like every other dropdown) ending in an "Other (please specify)"
        choice, paired with <input id="inputId" name="field"> that appears only
        when Other is picked. Typing stays possible via the Other box. --}}
    <script>
    (function () {
        function comboInput(sel) { return document.getElementById(sel.getAttribute('data-combo-select')); }
        function syncRequired(sel, input) {
            var req = sel.getAttribute('data-required') === '1';
            if (sel.value === '__other') {
                sel.removeAttribute('required');
                if (req) input.setAttribute('required', '');
                else input.removeAttribute('required');
            } else {
                input.removeAttribute('required');
                if (req) sel.setAttribute('required', '');
                else sel.removeAttribute('required');
            }
        }
        function paint(sel, keepValue) {
            var input = comboInput(sel);
            if (!input) return;
            if (sel.value === '__other') {
                input.style.display = '';
            } else {
                if (!keepValue) input.value = sel.value;
                input.style.display = 'none';
            }
            syncRequired(sel, input);
        }
        function initOne(sel) {
            var input = comboInput(sel);
            if (!input) return;
            var cur = (input.value || '').trim();
            var found = false;
            if (cur !== '') {
                for (var i = 0; i < sel.options.length; i++) {
                    if (sel.options[i].value !== '__other' && sel.options[i].value === cur) { sel.selectedIndex = i; found = true; break; }
                }
                if (!found) {
                    for (var j = 0; j < sel.options.length; j++) {
                        if (sel.options[j].value === '__other') { sel.selectedIndex = j; break; }
                    }
                }
            }
            paint(sel, true);
        }
        function initAll(root) {
            (root || document).querySelectorAll('[data-combo-select]').forEach(initOne);
        }
        window.initComboSelects = initAll;
        document.addEventListener('change', function (e) {
            var sel = e.target && e.target.closest ? e.target.closest('[data-combo-select]') : null;
            if (!sel) return;
            var input = comboInput(sel);
            if (!input) return;
            if (sel.value === '__other') {
                input.style.display = '';
                input.value = '';
                syncRequired(sel, input);
                input.focus();
            } else {
                paint(sel, false);
            }
        });
        document.addEventListener('DOMContentLoaded', function () { initAll(document); });
    })();
    </script>

</body>

</html>