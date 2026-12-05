<!DOCTYPE html>
<html lang="en">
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
    <title>Patients Portal | @yield('title', 'Patient Portal')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;450;500;550;600;650;700;750;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="{{ vasset('assets/css/variables.css') }}">
    <link rel="stylesheet" href="{{ vasset('assets/css/typography.css') }}">
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/portal.css') }}">
    <!-- Skeleton loading (shared by every page) -->
    <link rel="stylesheet" href="{{ vasset('assets/css/components/skeleton.css') }}">
    @stack('styles')
    <!-- UI concept template polish (loaded last so it wins) -->
    <link rel="stylesheet" href="{{ vasset('assets/css/ui-template.css') }}">
</head>
<body class="portal-body">
    <header class="portal-header">
        <div class="portal-brand">
            <span class="portal-logo"><i class="fa-solid fa-heart-pulse"></i></span>
            <div>
                <strong>Patients Portal</strong>
                <small>Your health information, in one secure place.</small>
            </div>
        </div>
        @auth('patient')
            <nav class="portal-nav">
                <a href="{{ route('portal.dashboard') }}" class="{{ request()->routeIs('portal.dashboard') ? 'active' : '' }}">Home</a>
                <a href="{{ route('portal.records') }}" class="{{ request()->routeIs('portal.records*') ? 'active' : '' }}">My Records</a>
                <a href="{{ route('portal.labs') }}" class="{{ request()->routeIs('portal.labs*') ? 'active' : '' }}">Lab Results</a>
                <a href="{{ route('portal.prescriptions') }}" class="{{ request()->routeIs('portal.prescriptions*') ? 'active' : '' }}">Prescriptions</a>
                <a href="{{ route('portal.billing') }}" class="{{ request()->routeIs('portal.billing*') ? 'active' : '' }}">Billing</a>
                <a href="{{ route('portal.notifications') }}" class="{{ request()->routeIs('portal.notifications') ? 'active' : '' }}">Notices</a>
                <a href="{{ route('portal.requests') }}" class="{{ request()->routeIs('portal.requests*') ? 'active' : '' }}">Requests</a>
                <a href="{{ route('portal.security') }}" class="{{ request()->routeIs('portal.security') ? 'active' : '' }}">Security</a>
                <form action="{{ route('portal.logout') }}" method="POST" style="display:inline;">
                    @csrf
                    <button type="submit" class="portal-link-btn">Sign out</button>
                </form>
            </nav>
        @endauth
    </header>

    <main class="portal-main">
        @include('partials.page-skeleton')
        @if (session('status'))
            <div class="portal-alert success" role="alert">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="portal-alert danger" role="alert">
                <ul style="margin:0;padding-left:18px;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="portal-footer">
        <p>Your records are protected under the Data Privacy Act of 2012 (RA 10173). Ask the hospital Data Protection Officer about your rights.</p>
        <p>Hospital staff? <a href="{{ route('login') }}">Sign in to the Staff Portal</a>.</p>
    </footer>

    <!-- Skeleton loading controller -->
    <script src="{{ vasset('assets/js/page-loader.js') }}"></script>
    <!-- Back/forward-cache guard: restored pages reload, so logged-out
         Back navigation re-requests instead of re-rendering cached PHI -->
    <script src="{{ vasset('assets/js/session-guard.js') }}"></script>
</body>
</html>
