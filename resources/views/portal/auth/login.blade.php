<x-guest-layout>
    <div class="auth-error-box{{ $errors->any() ? ' show' : '' }}" id="authError"@if(!$errors->any()) aria-hidden="true"@endif>
        @if ($errors->any())
            {{ $errors->first() }}
        @endif
    </div>

    <x-auth-session-status class="auth-error-box" :status="session('status')" />

    <div class="auth-pill-row">
        <span class="auth-pill">Patients Portal</span>
    </div>

    <form method="POST" action="{{ route('portal.login') }}" novalidate>
        @csrf

        <div class="auth-field">
            <label for="loginEmail">Email Address</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" class="auth-input" id="loginEmail" name="email" placeholder="you@example.com" autocomplete="username" value="{{ old('email') }}" required autofocus>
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
            <a href="{{ route('portal.password.request') }}" class="auth-link">Forgot password?</a>
        </div>

        <button type="submit" class="btn-auth">Sign In</button>

        <p class="auth-notice"><i class="fa-solid fa-lock"></i><span>Sign in only with your own account. Never share your password with anyone &mdash; hospital staff will never ask for it.</span></p>

    </form>

    <p class="auth-footnote">
        No portal account? <a href="{{ route('portal.register') }}">Request access</a>
    </p>
    <p class="auth-footnote">
        Hospital staff? <a href="{{ route('login') }}">Sign in to the Staff Portal</a> instead.
    </p>
</x-guest-layout>
