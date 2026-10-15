<x-guest-layout>
    <div class="auth-error-box{{ $errors->any() ? ' show' : '' }}" id="authError"@if(!$errors->any()) aria-hidden="true"@endif>
        @if ($errors->any())
            {{ $errors->first() }}
        @endif
    </div>

    <x-auth-session-status class="auth-error-box" :status="session('status')" />

    <div style="text-align:center;margin-bottom:18px;">
        <span style="display:inline-block;padding:6px 14px;border-radius:30px;font-size:12.5px;font-weight:600;background:#e2f4ed;color:#088153;">Staff Portal</span>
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
                    <input type="password" class="auth-input" id="loginPassword" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                </div>
            </div>
        </div>

        <div class="auth-forgot-row" style="justify-content:flex-end;">
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="auth-link">Forgot password?</a>
            @endif
        </div>

        <button type="submit" class="btn-auth">Sign In</button>

    </form>

    <p class="auth-footnote">
        Need an account? <a href="mailto:admin@hospital.com">Contact your administrator</a>
    </p>
    <p class="auth-footnote">
        A patient? <a href="{{ route('portal.login') }}">Sign in to the Patients Portal</a>
    </p>
</x-guest-layout>