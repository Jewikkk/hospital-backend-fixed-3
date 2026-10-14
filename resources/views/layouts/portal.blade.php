<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>MyHealth Portal | @yield('title', 'Patient Portal')</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/portal.css') }}">
    @stack('styles')
</head>
<body class="portal-body">
    <header class="portal-header">
        <div class="portal-brand">
            <span class="portal-logo"><i class="fa-solid fa-heart-pulse"></i></span>
            <div>
                <strong>MyHealth Portal</strong>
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
    </footer>
</body>
</html>
