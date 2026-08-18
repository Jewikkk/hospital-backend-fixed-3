<x-guest-layout>
    <div class="auth-error-box">
        @if ($errors->any())
            {{ $errors->first() }}
        @endif
    </div>

    <form method="POST" action="{{ route('password.store') }}" novalidate>
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div class="auth-field">
            <label for="email">Email Address</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" class="auth-input" id="email" name="email" placeholder="admin@hospital.com" autocomplete="username" value="{{ old('email', $request->email) }}" required autofocus>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="password">New Password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input" id="password" name="password" placeholder="Enter your new password" autocomplete="new-password" required>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="password_confirmation">Confirm Password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input" id="password_confirmation" name="password_confirmation" placeholder="Repeat your new password" autocomplete="new-password" required>
                </div>
            </div>
        </div>

        <button type="submit" class="btn-auth">Reset Password</button>

    </form>
</x-guest-layout>