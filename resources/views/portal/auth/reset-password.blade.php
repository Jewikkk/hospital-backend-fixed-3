<x-guest-layout>
    <div class="auth-error-box{{ $errors->any() ? ' show' : '' }}" id="authError"@if(!$errors->any()) aria-hidden="true"@endif>
        @if ($errors->any())
            {{ $errors->first() }}
        @endif
    </div>

    <div style="text-align:center;margin-bottom:18px;">
        <span style="display:inline-block;padding:6px 14px;border-radius:30px;font-size:12.5px;font-weight:600;background:#e2f4ed;color:#088153;">MyHealth Patient Portal</span>
    </div>

    <form method="POST" action="{{ route('portal.password.store') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="auth-field">
            <label for="resetEmail">Email Address</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" class="auth-input" id="resetEmail" name="email" placeholder="you@example.com" autocomplete="email" value="{{ old('email', request('email')) }}" required autofocus>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="resetPassword">New password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input" id="resetPassword" name="password" placeholder="Create a new password" autocomplete="new-password" required>
                </div>
            </div>
        </div>

        <div class="auth-field">
            <label for="resetPasswordConfirm">Confirm new password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input" id="resetPasswordConfirm" name="password_confirmation" placeholder="Repeat your new password" autocomplete="new-password" required>
                </div>
            </div>
        </div>

        <button type="submit" class="btn-auth">Set password</button>

    </form>
</x-guest-layout>
