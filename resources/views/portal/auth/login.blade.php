<x-guest-layout>
    <div class="auth-error-box{{ $errors->any() ? ' show' : '' }}" id="authError"@if(!$errors->any()) aria-hidden="true"@endif>
        @if ($errors->any())
            {{ $errors->first() }}
        @endif
    </div>

    <x-auth-session-status class="auth-error-box" :status="session('status')" />

    <div style="text-align:center;margin-bottom:18px;">
        <span style="display:inline-block;padding:6px 14px;border-radius:30px;font-size:12.5px;font-weight:600;background:#e2f4ed;color:#088153;">MyHealth Patient Portal</span>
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
                    <input type="password" class="auth-input" id="loginPassword" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                </div>
            </div>
        </div>

        <div class="auth-forgot-row" style="justify-content:flex-end;">
            <a href="{{ route('portal.password.request') }}" class="auth-link">Forgot password?</a>
        </div>

        <button type="submit" class="btn-auth">Sign In</button>

    </form>

    <p class="auth-footnote">
        No portal account? <a href="{{ route('portal.register') }}">Request access</a>
    </p>
    <p class="auth-footnote">
        Hospital staff sign in on the <a href="{{ route('login') }}">staff sign-in page</a> instead.
    </p>
</x-guest-layout>
