<x-guest-layout>
    <div class="auth-error-box">
        @if ($errors->any())
            {{ $errors->first() }}
        @endif
    </div>

    <form method="POST" action="{{ route('register') }}" novalidate>
        @csrf

        <div class="auth-field">
            <label for="name">Full Name</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-user"></i>
                    <input type="text" class="auth-input" id="name" name="name" placeholder="Juan Dela Cruz" autocomplete="name" value="{{ old('name') }}" required autofocus>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="email">Email Address</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" class="auth-input" id="email" name="email" placeholder="admin@hospital.com" autocomplete="username" value="{{ old('email') }}" required>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="password">Password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input with-toggle" id="password" name="password" placeholder="Create a password" autocomplete="new-password" required>
                    <button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" aria-pressed="false" hidden><i class="fa-regular fa-eye"></i></button>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="password_confirmation">Confirm Password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input with-toggle" id="password_confirmation" name="password_confirmation" placeholder="Repeat your password" autocomplete="new-password" required>
                    <button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" aria-pressed="false" hidden><i class="fa-regular fa-eye"></i></button>
                </div>
            </div>
        </div>

        <button type="submit" class="btn-auth">Create Account</button>

    </form>

    <p class="auth-footnote">
        <a href="{{ route('login') }}"><i class="fa-solid fa-arrow-left"></i> Already registered? Sign in</a>
    </p>
</x-guest-layout>