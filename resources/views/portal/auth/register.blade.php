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

    <p class="auth-footnote" style="margin-bottom:16px;">
        This creates a pending request only. You will see nothing until you verify
        your email <strong>and</strong> the hospital verifies your identity and links
        your records.
    </p>

    <form method="POST" action="{{ route('portal.register') }}" novalidate>
        @csrf

        <div class="auth-field">
            <label for="regName">Full name</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-user"></i>
                    <input type="text" class="auth-input" id="regName" name="name" placeholder="Your full name" autocomplete="name" value="{{ old('name') }}" required autofocus>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="regEmail">Email Address</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" class="auth-input" id="regEmail" name="email" placeholder="you@example.com" autocomplete="email" value="{{ old('email') }}" required>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="regPassword">Password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input with-toggle" id="regPassword" name="password" placeholder="Create a password" autocomplete="new-password" required>
                    <button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" aria-pressed="false" hidden><i class="fa-regular fa-eye"></i></button>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="regPasswordConfirm">Confirm password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input with-toggle" id="regPasswordConfirm" name="password_confirmation" placeholder="Repeat your password" autocomplete="new-password" required>
                    <button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" aria-pressed="false" hidden><i class="fa-regular fa-eye"></i></button>
                </div>
            </div>
        </div>

        <button type="submit" class="btn-auth">Request access</button>

    </form>

    <p class="auth-footnote">
        Already have access? <a href="{{ route('portal.login') }}">Sign in</a>
    </p>
</x-guest-layout>
