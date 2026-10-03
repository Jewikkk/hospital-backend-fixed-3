{{-- Step-up verification fields for void / restore / refund.

     One partial so the four privileged billing actions cannot drift apart on
     wording or on which credential they ask for. Replaces a shared supervisor
     PIN, which anyone who knew it could use and which recorded nobody.

     Expects: $stepUpAction (label) — optional, defaults to "this action". --}}
@php
    $stepUp = app(\App\Services\StepUp::class);
    $usesMfa = \App\Services\MfaService::hasEnabledMfa(auth()->user());
    $method = auth()->user()->mfa_method ?? \App\Services\MfaService::METHOD_TOTP;
@endphp

<div class="stepup-fields">
    @if ($usesMfa)
        <input type="text" name="code" class="form-control form-control-sm"
               placeholder="{{ $method === \App\Services\MfaService::METHOD_EMAIL ? 'Email verification code' : 'Authenticator code' }}"
               autocomplete="one-time-code" inputmode="numeric" maxlength="16" required>
        <span class="stepup-note">
            Or a recovery code (XXXX-XXXX-XXXX). Verifying is recorded in the audit log
            against your name.
        </span>
    @else
        <input type="password" name="password" class="form-control form-control-sm"
               placeholder="Your password" autocomplete="current-password" required>
        <span class="stepup-note">
            You have no authenticator enrolled, so your password is used instead.
            Enrol in Profile &rarr; Security to use a code.
        </span>
    @endif
    <input type="text" name="reason" class="form-control form-control-sm"
           placeholder="Reason (recorded in the audit log)" required maxlength="500">
</div>