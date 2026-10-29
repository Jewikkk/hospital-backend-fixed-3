<x-guest-layout>
    <div class="auth-field auth-note">
        <p>Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn't receive the email, we will gladly send you another.</p>
        <p><strong>This link expires in {{ $verificationExpiryMinutes ?? 2 }} minutes.</strong> Request a new one if it has expired.</p>
    </div>

    <div class="auth-field">
        <div class="auth-error-box">
            @if (session('status') == 'verification-link-sent')
                A new verification link has been sent to the email address you provided during registration.
            @endif
            @if ($errors->has('email'))
                <div style="margin-top:8px;padding:10px;background:#f8d7da;border:1px solid #f5c6cb;border-radius:6px;color:#721c24;font-size:13px;">
                    <i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first('email') }}
                </div>
            @endif
            @if ($errors->any() && !$errors->has('email'))
                <div style="margin-top:8px;color:#721c24;">{{ $errors->first() }}</div>
            @endif
        </div>
    </div>

    <div class="auth-forgot-row">
        <form method="POST" action="{{ route('verification.send') }}" novalidate>
            @csrf
            <button type="submit" class="btn-auth">Resend Verification Email</button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn-auth btn-auth-ghost">Log Out</button>
        </form>
    </div>
</x-guest-layout>