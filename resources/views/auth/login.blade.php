<x-guest-layout>
    <div class="auth-error-box{{ $errors->any() ? ' show' : '' }}" id="authError"@if(!$errors->any()) aria-hidden="true"@endif>
        @if ($errors->any())
            {{ $errors->first() }}
        @endif
    </div>

    <x-auth-session-status class="auth-error-box" :status="session('status')" />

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
                    <input type="password" class="auth-input" id="loginPassword" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                </div>
            </div>
        </div>

        <div class="auth-forgot-row">
            <label class="auth-checkbox">
                <input type="checkbox" name="remember" checked> Remember me
            </label>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="auth-link">Forgot password?</a>
            @endif
        </div>

        <button type="submit" class="btn-auth">Sign In</button>

    </form>

    <p class="auth-footnote">
        Need an account? <a href="mailto:admin@hospital.com">Contact your administrator</a>
    </p>
</x-guest-layout>