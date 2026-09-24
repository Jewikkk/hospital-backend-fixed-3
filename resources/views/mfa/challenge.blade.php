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
    @elseif (! empty($autoSent ?? false) && ($method ?? '') === 'email')
        <div class="auth-success-box show" role="status">
            A verification code was sent to your email.
        </div>
    @endif

    @if (! empty($mailError ?? null))
        <div class="auth-error-box show" role="alert">
            {{ $mailError }}
        </div>
    @endif

    <div class="auth-field">
        <p style="font-size:13px;color:var(--text-secondary);margin:0 0 4px;">
            Two-step verification for <strong>{{ $email }}</strong>
        </p>
        @if ($method === 'email')
            <p style="font-size:13px;color:var(--text-secondary);margin:0;">
                Enter the 6-digit code we just sent to {{ $maskedEmail }}. It arrives immediately — no need to press Resend unless it expires.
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
        @php($justSent = (is_string(session('status')) && str_contains(strtolower(session('status')), 'sent')) || ! empty($autoSent ?? false))
        <form method="POST" action="{{ route('mfa.challenge.send-code') }}" class="mt-3" id="mfaResendForm" data-just-sent="{{ $justSent ? '1' : '0' }}">
            @csrf
            <button type="submit" class="auth-link" id="mfaResendBtn" style="background:none;border:none;padding:0;cursor:pointer;">Resend code</button>
            <span id="mfaResendTimer" style="display:none;font-size:12px;color:var(--text-secondary);margin-left:8px;"></span>
        </form>
        <script>
        (function () {
            var COOLDOWN = 60;
            var KEY = 'hims-mfa-resend-at';
            var form = document.getElementById('mfaResendForm');
            var btn = document.getElementById('mfaResendBtn');
            var timer = document.getElementById('mfaResendTimer');
            if (!form || !btn || !timer) return;
            // Server just sent a code on login / auto-send: (re)start cooldown.
            if (form.getAttribute('data-just-sent') === '1') {
                try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {}
            }
            var interval = null;
            function remaining() {
                var last = 0;
                try { last = parseInt(localStorage.getItem(KEY) || '0', 10) || 0; } catch (e) {}
                return COOLDOWN - Math.floor((Date.now() - last) / 1000);
            }
            function tick() {
                var left = remaining();
                if (left > 0) {
                    btn.disabled = true;
                    btn.style.opacity = '.55';
                    btn.style.cursor = 'not-allowed';
                    timer.style.display = 'inline';
                    timer.textContent = 'Resend available in ' + left + 's (anti-spam cooldown)';
                } else {
                    btn.disabled = false;
                    btn.style.opacity = '';
                    btn.style.cursor = 'pointer';
                    timer.style.display = 'none';
                    timer.textContent = '';
                    if (interval) { clearInterval(interval); interval = null; }
                }
            }
            form.addEventListener('submit', function () {
                try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {}
                btn.disabled = true;
                tick();
                if (!interval) interval = setInterval(tick, 1000);
            });
            tick();
            if (remaining() > 0 && !interval) interval = setInterval(tick, 1000);
        })();
        </script>
    @endif

    <p class="auth-footnote">
        <a href="{{ route('login') }}"><i class="fa-solid fa-arrow-left"></i> Back to Sign In</a>
    </p>
</x-guest-layout>
