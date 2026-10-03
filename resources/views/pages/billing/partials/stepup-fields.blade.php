{{-- Step-up verification fields for void / restore / refund.

     One partial so the four privileged billing actions cannot drift apart on
     wording or on which credential they ask for. Replaces a shared supervisor
     PIN, which anyone who knew it could use and which recorded nobody.

     Expects (all optional):
       $stepUpAction  string  what is being authorized, e.g. "refund RCPT-…"
       $stepUpId      string  id prefix; MUST be unique per page, because the
                                Archive includes this partial once per invoice.

     Labelled fields rather than placeholder-only inputs: a placeholder
     disappears the moment the box has a value, and these two boxes are the
     record of why money moved. --}}
@php
    $stepUpAction = $stepUpAction ?? 'this action';
    $stepUpId = $stepUpId ?? 'stepup';
    $stepUp = app(\App\Services\StepUp::class);
    $usesMfa = \App\Services\MfaService::hasEnabledMfa(auth()->user());
    $method = auth()->user()->mfa_method ?? \App\Services\MfaService::METHOD_TOTP;
@endphp

<div class="stepup-fields">
    <p class="stepup-heading">Confirm {{ $stepUpAction }}</p>

    @if ($usesMfa)
        <div class="stepup-field">
            <label for="{{ $stepUpId }}-code">
                {{ $method === \App\Services\MfaService::METHOD_EMAIL ? 'Email verification code' : 'Authenticator code' }}
            </label>
            <input type="text" name="code" id="{{ $stepUpId }}-code"
                   placeholder="{{ $method === \App\Services\MfaService::METHOD_EMAIL ? 'Code sent to your email' : '6-digit code' }}"
                   autocomplete="one-time-code" inputmode="numeric" maxlength="16" required>
            <span class="stepup-note">
                A recovery code (XXXX-XXXX-XXXX) works here too. Whatever you use is
                recorded in the audit log against your name.
            </span>
        </div>
    @else
        <div class="stepup-field">
            <label for="{{ $stepUpId }}-password">Your password</label>
            <input type="password" name="password" id="{{ $stepUpId }}-password"
                   autocomplete="current-password" required>
            <span class="stepup-note">
                This proves it is you, on your own account. You have no
                authenticator enrolled, so your password is used instead &mdash;
                enrol in Profile &rarr; Security to use a code.
            </span>
        </div>
    @endif

    <div class="stepup-field">
        <label for="{{ $stepUpId }}-reason">Reason</label>
        <input type="text" name="reason" id="{{ $stepUpId }}-reason"
               placeholder="Why is this being done?" maxlength="500" required>
        <span class="stepup-note">Recorded in the audit log against your name.</span>
    </div>
</div>