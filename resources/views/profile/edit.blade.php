@extends('layouts.app')

@section('title', 'My Account')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/system-settings.css') }}">
    <style>
        .acct-grid{display:grid;grid-template-columns:260px 1fr;gap:16px;align-items:start;}
        @media(max-width:900px){.acct-grid{grid-template-columns:1fr;}}
        .acct-card{background:var(--bg-card,#fff);border:1px solid var(--border-card,#e5e7eb);border-radius:12px;padding:18px;margin-bottom:16px;box-shadow:var(--shadow-sm,0 1px 2px rgba(0,0,0,.05));}
        .acct-card h2{font-size:16px;font-weight:700;color:var(--text-dark,#1E293B);margin:0 0 4px;}
        .acct-muted{font-size:13px;color:var(--text-secondary,#64748B);line-height:1.55;}
        .acct-detail-row{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px dashed var(--border-light,#EDF2F7);font-size:13px;color:var(--text-primary,#334155);}
        .acct-detail-row:last-child{border-bottom:none;}
        .acct-badge{display:inline-block;font-size:11px;font-weight:600;padding:2px 8px;border-radius:999px;background:#dcfce7;color:#15803d;}
        .acct-badge.warn{background:#fef3c7;color:#92400e;}
        /* System-matched form controls (same tokens as System Settings .ss-input) */
        .acct-form .ss-field{margin-top:12px;max-width:460px;}
        .acct-form .ss-field-label{display:block;font-size:13px;font-weight:600;color:var(--text-primary,#334155);margin:0 0 6px;}
        .acct-form .ss-input,.acct-form select.ss-input{width:100%;border:1px solid var(--border-input,#D8E3EA);background:var(--bg-soft,#F8FAFC);border-radius:10px;padding:11px 14px;font-size:14px;color:var(--text-primary,#334155);}
        .acct-form .ss-input:focus{outline:none;border-color:var(--primary,#0AA66A);box-shadow:0 0 0 3px var(--primary-light,#EAF8F3);}
        .acct-form .ss-input-icon{display:flex;align-items:center;gap:10px;background:var(--bg-soft,#F8FAFC);border:1px solid var(--border-input,#D8E3EA);border-radius:10px;padding:11px 14px;}
        .acct-form .ss-input-icon:focus-within{border-color:var(--primary,#0AA66A);box-shadow:0 0 0 3px var(--primary-light,#EAF8F3);}
        .acct-form .ss-input-icon>i{color:var(--text-light,#94A3B8);font-size:14px;}
        .acct-form .ss-input-icon input{border:none;background:none;width:100%;font-size:14px;color:var(--text-primary,#334155);}
        .acct-form .ss-input-icon input:focus{outline:none;}
        .acct-form .pw-toggle{background:none;border:none;cursor:pointer;color:var(--text-light,#94A3B8);padding:2px 4px;font-size:14px;}
        .acct-form .pw-toggle:hover{color:var(--primary,#0AA66A);}
        .acct-form .ss-error-list{margin:6px 0 0;padding-left:18px;font-size:12.5px;color:var(--danger,#DC2626);}
        .acct-actions{margin-top:14px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;}
        .acct-saved{font-size:13px;color:var(--success,#16A34A);font-weight:600;}
        /* MFA method picker */
        .mfa-picker{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:12px 0 4px;}
        @media(max-width:640px){.mfa-picker{grid-template-columns:1fr;}}
        .mfa-pick{border:1.5px solid var(--border-card,#e5e7eb);background:var(--bg-card,#fff);border-radius:12px;padding:14px;cursor:pointer;text-align:left;width:100%;transition:.15s;}
        .mfa-pick:hover{border-color:var(--primary,#0AA66A);}
        .mfa-pick.active{border-color:var(--primary,#0AA66A);box-shadow:0 0 0 3px var(--primary-light,#EAF8F3);}
        .mfa-pick strong{display:block;font-size:14px;color:var(--text-dark,#1E293B);margin-bottom:2px;}
        .mfa-pick small{font-size:12.5px;color:var(--text-secondary,#64748B);line-height:1.5;}
        .mfa-pick .mfa-pick-head{display:flex;align-items:center;gap:8px;margin-bottom:6px;color:var(--primary,#0AA66A);}
    </style>
@endpush

@section('content')
    @php($tab = $tab ?? 'profile')

    <div class="ss-header-row">
        <div>
            <div class="ss-title-row">
                <h1 class="ss-title">My Account</h1>
                <span class="ss-verified-badge"><i class="fa-solid fa-circle-user"></i></span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">My Account</span>
            </p>
        </div>
    </div>

    <p class="ss-subtitle">View your profile details, manage security (password + MFA), and personalize appearance. Available to every role.</p>

    @if (session('status') === 'profile-updated')
        <div class="alert alert-success ss-alert ss-alert-success"><i class="fa-solid fa-circle-check"></i> Profile saved.</div>
    @endif
    @if (session('status') === 'password-updated')
        <div class="alert alert-success ss-alert ss-alert-success"><i class="fa-solid fa-circle-check"></i> Password updated.</div>
    @endif
    @if (session('status') === 'appearance-updated')
        <div class="alert alert-success ss-alert ss-alert-success"><i class="fa-solid fa-circle-check"></i> Appearance preferences saved. They apply to your account only.</div>
    @endif
    @if (session('mfa_status'))
        <div class="alert alert-success ss-alert ss-alert-success" role="status"><i class="fa-solid fa-shield-halved"></i> {{ session('mfa_status') }}</div>
    @endif
    @if ($errors->mfa->any())
        <div class="alert alert-danger ss-alert ss-alert-danger" role="alert">
            <i class="fa-solid fa-circle-exclamation"></i> Please fix the MFA errors below.
            <ul class="ss-error-list">
                @foreach ($errors->mfa->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($errors->updatePassword->any())
        <div class="alert alert-danger ss-alert ss-alert-danger" role="alert">
            <i class="fa-solid fa-circle-exclamation"></i> Password could not be updated.
            <ul class="ss-error-list">
                @foreach ($errors->updatePassword->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($errors->any() && !$errors->mfa->any() && !$errors->updatePassword->any())
        <div class="alert alert-danger ss-alert ss-alert-danger">
            <i class="fa-solid fa-circle-exclamation"></i> Please fix the errors below.
            <ul class="ss-error-list">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (! empty($freshRecoveryCodes ?? []))
        <div class="acct-card" style="border-color:#f59e0b;">
            <h2>Save your recovery codes now</h2>
            <p class="acct-muted">Shown once. Each code works a single time if you lose access to your authenticator or email.</p>
            <ul class="mt-3 font-mono text-sm space-y-1">
                @foreach ($freshRecoveryCodes as $code)
                    <li><code>{{ $code }}</code></li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="acct-grid">
        <nav class="ss-nav" aria-label="My Account sections">
            <a class="ss-nav-item{{ $tab === 'profile' ? ' active' : '' }}" href="{{ route('profile.edit', ['tab' => 'profile']) }}">
                <span class="icon"><i class="fa-solid fa-id-card"></i></span>
                <span class="text"><strong>Profile details</strong><small>Name, email, role, department</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </a>
            <a class="ss-nav-item{{ $tab === 'security' ? ' active' : '' }}" href="{{ route('profile.edit', ['tab' => 'security']) }}">
                <span class="icon"><i class="fa-solid fa-shield-halved"></i></span>
                <span class="text"><strong>Security (MFA)</strong><small>Password, authenticator, recovery</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </a>
            <a class="ss-nav-item{{ $tab === 'appearance' ? ' active' : '' }}" href="{{ route('profile.edit', ['tab' => 'appearance']) }}">
                <span class="icon"><i class="fa-solid fa-palette"></i></span>
                <span class="text"><strong>Appearance</strong><small>Theme, accent, density — yours only</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </a>
        </nav>

        <div>
            @if ($tab === 'profile')
                @include('profile.partials.account-details')
                <div class="acct-card">
                    @include('profile.partials.update-profile-information-form')
                </div>
            @elseif ($tab === 'security')
                <div class="acct-card">
                    @include('profile.partials.update-password-form')
                </div>
                @include('profile.partials.mfa-form')
            @else
                @include('profile.partials.appearance-form')
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    document.querySelectorAll('.pw-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-target'));
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });
})();
</script>
@endpush
