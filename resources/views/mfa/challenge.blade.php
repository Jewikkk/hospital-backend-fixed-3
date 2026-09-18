<x-guest-layout>
    @if ($errors->any())
        <div class="auth-error-box show" role="alert">
            <ul style="margin:0;padding-left:18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('status'))
        <div class="auth-success-box show" role="status">
            {{ session('status') }}
        </div>
    @endif

    <div class="auth-field">
        <p style="font-size:13px;color:var(--text-secondary);margin:0 0 4px;">
            Two-step verification for <strong>{{ $email }}</strong>
        </p>
        @if ($method === 'email')
            <p style="font-size:13px;color:var(--text-secondary);margin:0;">
                Enter the 6-digit code sent to {{ $maskedEmail }}.
            </p>
        @else
            <p style="font-size:13px;color:var(--text-secondary);margin:0;">
                Open your authenticator app and enter the 6-digit code.
            </p>
        @endif
    </div>

    <form method="POST" action="{{ route('mfa.challenge.verify') }}" novalidate>
        @csrf

        <div class="auth-field">
            <label for="mfaCode">Verification code</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-shield-halved"></i>
                    <input type="text" class="auth-input" id="mfaCode" name="code" placeholder="6-digit code" inputmode="numeric" autocomplete="one-time-code" maxlength="16" required autofocus>
                </div>
            </div>
            <small class="auth-hint">Lost access? Enter one of your recovery codes (XXXX-XXXX-XXXX) instead.</small>
        </div>

        <button type="submit" class="btn-auth">Verify</button>
    </form>

    @if ($method === 'email')
        <form method="POST" action="{{ route('mfa.challenge.send-code') }}" class="mt-3">
            @csrf
            <button type="submit" class="auth-link" style="background:none;border:none;padding:0;cursor:pointer;">Resend code</button>
        </form>
    @endif

    <p class="auth-footnote">
        <a href="{{ route('login') }}"><i class="fa-solid fa-arrow-left"></i> Back to Sign In</a>
    </p>
</x-guest-layout>
