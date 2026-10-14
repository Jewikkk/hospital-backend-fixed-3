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

    <p class="auth-footnote" style="margin-bottom:16px;">
        Enter your portal email and we will send a reset link to your verified address.
    </p>

    <form method="POST" action="{{ route('portal.password.email') }}" novalidate>
        @csrf

        <div class="auth-field">
            <label for="forgotEmail">Email Address</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" class="auth-input" id="forgotEmail" name="email" placeholder="you@example.com" autocomplete="email" value="{{ old('email') }}" required autofocus>
                </div>
            </div>
        </div>

        <button type="submit" class="btn-auth">Send reset link</button>

    </form>

    <p class="auth-footnote">
        <a href="{{ route('portal.login') }}">Back to sign in</a>
    </p>
</x-guest-layout>
