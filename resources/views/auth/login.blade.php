<x-guest-layout>
    <div class="auth-error-box{{ $errors->any() ? ' show' : '' }}" id="authError"@if(!$errors->any()) aria-hidden="true"@endif>
        @if ($errors->any())
            {{ $errors->first() }}
        @endif
    </div>

    <x-auth-session-status class="auth-error-box" :status="session('status')" />

    <div class="auth-pill-row">
        <span class="auth-pill">Staff Portal</span>
        <p class="auth-pill-caption">Clinical, billing &amp; administrative staff</p>
    </div>

    <form method="POST" action="{{ route('login') }}" novalidate>
        @csrf

        <div class="auth-field">
            <label for="loginEmail">Email Address</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" class="auth-input" id="loginEmail" name="email" placeholder="admin@hospital.com" autocomplete="username" value="{{ old('email') }}" required autofocus>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="loginPassword">Password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input with-toggle" id="loginPassword" name="password" placeholder="Enter your password" autocomplete="current-password" data-caps-target="loginCapsHint" required>
                    <button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" aria-pressed="false" hidden><i class="fa-regular fa-eye"></i></button>
                </div>
            </div>
            <p class="pw-caps-hint" id="loginCapsHint" hidden><i class="fa-solid fa-triangle-exclamation"></i> Caps Lock is on</p>
        </div>

        <div class="auth-forgot-row" style="justify-content:flex-end;">
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="auth-link">Forgot password?</a>
            @endif
        </div>

        <button type="submit" class="btn-auth">Sign In</button>

        <p class="auth-notice"><i class="fa-solid fa-shield-halved"></i><span>Authorized personnel only &mdash; access is monitored and recorded. Multi-factor authentication may be required after sign-in.</span></p>

    </form>

    <p class="auth-footnote">
        Need an account? <a href="mailto:admin@hospital.com">Contact your administrator</a>
    </p>
    <p class="auth-footnote">
        A patient? <a href="{{ route('portal.login') }}">Sign in to the Patients Portal</a>
    </p>
</x-guest-layout>