<x-guest-layout>
    <div class="auth-field auth-note">
        <p>Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn't receive the email, we will gladly send you another.</p>
    </div>

    <div class="auth-field">
        <div class="auth-error-box">
            @if (session('status') == 'verification-link-sent')
                A new verification link has been sent to the email address you provided during registration.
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