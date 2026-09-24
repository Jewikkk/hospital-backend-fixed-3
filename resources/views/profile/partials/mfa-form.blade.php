{{-- Multi-Factor Authentication, in My Account > Security tab.
     Uses the `mfa` error bag and `mfa_status` flash key. Mandatory flow:
     Admin registers user -> first login -> setup here -> challenge -> dashboard.
     Users pick ONE method: authenticator app (TOTP) or Gmail OTP codes. --}}
@if ($enabled)
    <div class="acct-card">
        <h2>Multi-Factor Authentication</h2>
        <p class="acct-muted">
            Enabled (<strong>{{ $user->mfa_method === 'email' ? 'Gmail OTP codes' : 'authenticator app' }}</strong>)
            &middot; Recovery codes remaining: <strong>{{ $remainingCodes }}</strong>
        </p>

        <form method="POST" action="{{ route('mfa.recovery-codes.regenerate') }}" class="acct-form" style="margin-top:8px;">
            @csrf
            <div class="ss-field">
                <label class="ss-field-label" for="regenPassword">Current password (to issue new recovery codes)</label>
                <div class="ss-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" id="regenPassword" name="password" autocomplete="current-password" placeholder="Enter current password" required>
                </div>
            </div>
            <div class="acct-actions">
                <button type="submit" class="btn-ss-primary"><i class="fa-solid fa-rotate"></i> Generate new recovery codes</button>
            </div>
        </form>

        <form method="POST" action="{{ route('mfa.disable') }}" class="acct-form" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border-light,#EDF2F7);" onsubmit="return confirm('Disable MFA? You will be asked to enroll again before using the system.');">
            @csrf
            <div class="ss-field">
                <label class="ss-field-label" for="disablePassword">Current password (to disable MFA)</label>
                <div class="ss-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" id="disablePassword" name="password" autocomplete="current-password" placeholder="Enter current password" required>
                </div>
            </div>
            <div class="acct-actions">
                <button type="submit" class="btn-ss-outline" style="color:var(--danger,#DC2626);border-color:var(--danger,#DC2626);"><i class="fa-solid fa-ban"></i> Disable MFA</button>
            </div>
            <p class="acct-muted">MFA is mandatory — disabling returns you to setup before you can use modules.</p>
        </form>
    </div>
@else
    @if ($adminTotpOnly)
        <div class="acct-card">
            <h2>Multi-Factor Authentication</h2>
            <div class="alert alert-info" style="margin-top:8px;font-size:13px;">
                Only the authenticator app is enabled by System Settings &gt; User &amp; Security. Contact a System Administrator to allow Gmail OTP codes.
            </div>
        </div>
    @else
        @if (in_array('totp', $allowedMethods, true) && in_array('email', $allowedMethods, true))
            <div class="acct-card">
                <h2>Choose your MFA method</h2>
                <p class="acct-muted">Pick one — authenticator app (works offline, recommended) or OTP codes sent to your Gmail. You can switch later with your password.</p>
                <div class="mfa-picker" role="tablist" aria-label="MFA method">
                    <button type="button" class="mfa-pick active" data-mfa-pick="totp" role="tab" aria-selected="true">
                        <span class="mfa-pick-head"><i class="fa-solid fa-mobile-screen"></i><strong>MFA Option 1 — Authenticator app</strong></span>
                        <small>Google / Microsoft Authenticator · 6-digit offline codes · recommended</small>
                    </button>
                    <button type="button" class="mfa-pick" data-mfa-pick="email" role="tab" aria-selected="false">
                        <span class="mfa-pick-head"><i class="fa-solid fa-envelope"></i><strong>MFA Option 2 — Gmail OTP codes</strong></span>
                        <small>6-digit code emailed to {{ $user->email }} on each login · expires in {{ \App\Services\MfaService::emailCodeTtlMinutes() }} min</small>
                    </button>
                </div>
            </div>
        @endif
    @endif

    @if (in_array('totp', $allowedMethods, true))
        <div class="acct-card" data-mfa-panel="totp">
            <h2>{{ $adminTotpOnly ? 'Set up MFA — Authenticator app' : 'MFA Option 1 — Authenticator app (recommended)' }}</h2>
            <p class="acct-muted">Works offline with Google Authenticator, Microsoft Authenticator, or any TOTP app. Setup expires in 15 minutes.</p>

            @if ($pendingSecret)
                @php($otpauth = \App\Services\TotpService::otpauthUrl($user->email, $pendingSecret))
                <ol class="acct-muted" style="list-style:decimal;padding-left:18px;display:grid;gap:4px;margin-top:8px;">
                    <li>Open your authenticator app and add a new account.</li>
                    <li>Scan the QR code, or enter this key manually: <code style="font-weight:700;">{{ $pendingSecret }}</code></li>
                    <li>Enter the 6-digit code below to confirm.</li>
                </ol>
                <div id="mfaQr" class="my-4 p-3 inline-block bg-white border rounded" data-otpauth="{{ $otpauth }}" style="margin:12px 0;padding:12px;display:inline-block;background:#fff;border:1px solid var(--border-card,#e5e7eb);border-radius:8px;"></div>
                <script defer src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
                <script>
                    (function () {
                        function render() {
                            var el = document.getElementById('mfaQr');
                            if (!el) return;
                            if (window.QRCode) {
                                el.innerHTML = '';
                                new QRCode(el, { text: el.dataset.otpauth, width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M });
                            } else if (!el.dataset.done) {
                                el.innerHTML = '<span class="acct-muted">QR unavailable (offline/CDN blocked) — enter the key manually.</span>';
                            }
                        }
                        if (document.readyState === 'complete') render();
                        else window.addEventListener('load', render);
                        setTimeout(render, 1500);
                    })();
                </script>
                <form method="POST" action="{{ route('mfa.setup.totp.confirm') }}" class="acct-form">
                    @csrf
                    <div class="ss-field">
                        <label class="ss-field-label" for="totpCode">6-digit code from your app</label>
                        <div class="ss-input-icon">
                            <i class="fa-solid fa-shield-halved"></i>
                            <input type="text" id="totpCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" placeholder="123456" required>
                        </div>
                    </div>
                    <div class="acct-actions">
                        <button type="submit" class="btn-ss-primary"><i class="fa-solid fa-check"></i> Confirm and enable</button>
                    </div>
                </form>
            @else
                <form method="POST" action="{{ route('mfa.setup.totp') }}" class="acct-form">
                    @csrf
                    <div class="acct-actions">
                        <button type="submit" class="btn-ss-primary"><i class="fa-solid fa-mobile-screen"></i> Set up authenticator app</button>
                    </div>
                </form>
            @endif
        </div>
    @endif

    @if (in_array('email', $allowedMethods, true))
        <div class="acct-card" data-mfa-panel="email">
            <h2>MFA Option {{ in_array('totp', $allowedMethods, true) ? '2' : '1' }} — Gmail OTP codes</h2>
            <p class="acct-muted">A 6-digit OTP code is emailed to <strong>{{ $user->email }}</strong> on each login (expires in {{ \App\Services\MfaService::emailCodeTtlMinutes() }} minutes). Use this if you prefer no authenticator app.</p>

            @php($setupJustSent = is_string(session('mfa_status')) && str_contains(strtolower(session('mfa_status')), 'verification code was sent'))
            <form method="POST" action="{{ route('mfa.setup.email.send') }}" class="acct-form" id="mfaSetupSendForm" data-just-sent="{{ $setupJustSent ? '1' : '0' }}">
                @csrf
                <div class="acct-actions">
                    <button type="submit" class="btn-ss-primary" id="mfaSetupSendBtn"><i class="fa-solid fa-paper-plane"></i> <span>Send verification code</span></button>
                    <span id="mfaSetupSendTimer" class="acct-muted" style="display:none;align-self:center;"></span>
                </div>
            </form>
            <script>
            (function () {
                var COOLDOWN = 60;
                var KEY = 'hims-mfa-setup-send-at';
                var form = document.getElementById('mfaSetupSendForm');
                var btn = document.getElementById('mfaSetupSendBtn');
                var timer = document.getElementById('mfaSetupSendTimer');
                if (!form || !btn || !timer) return;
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
                        btn.style.opacity = '.65';
                        timer.style.display = 'inline';
                        timer.textContent = 'You can request a new code in ' + left + 's';
                    } else {
                        btn.disabled = false;
                        btn.style.opacity = '';
                        timer.style.display = 'none';
                        timer.textContent = '';
                        if (interval) { clearInterval(interval); interval = null; }
                    }
                }
                form.addEventListener('submit', function () {
                    try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {}
                    tick();
                    if (!interval) interval = setInterval(tick, 1000);
                });
                tick();
                if (remaining() > 0 && !interval) interval = setInterval(tick, 1000);
            })();
            </script>

            <form method="POST" action="{{ route('mfa.setup.email.confirm') }}" class="acct-form" style="margin-top:8px;">
                @csrf
                <div class="ss-field">
                    <label class="ss-field-label" for="emailCode">6-digit code from your Gmail</label>
                    <div class="ss-input-icon">
                        <i class="fa-solid fa-envelope"></i>
                        <input type="text" id="emailCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" placeholder="123456" required>
                    </div>
                </div>
                <div class="acct-actions">
                    <button type="submit" class="btn-ss-primary"><i class="fa-solid fa-check"></i> Confirm and enable</button>
                </div>
            </form>
        </div>
    @endif

    @if (! $adminTotpOnly && in_array('totp', $allowedMethods, true) && in_array('email', $allowedMethods, true))
        <script>
            (function () {
                function pick(method) {
                    document.querySelectorAll('[data-mfa-pick]').forEach(function (btn) {
                        var on = btn.getAttribute('data-mfa-pick') === method;
                        btn.classList.toggle('active', on);
                        btn.setAttribute('aria-selected', on ? 'true' : 'false');
                    });
                    document.querySelectorAll('[data-mfa-panel]').forEach(function (panel) {
                        panel.style.display = panel.getAttribute('data-mfa-panel') === method ? '' : 'none';
                    });
                    try { localStorage.setItem('hims-mfa-pick', method); } catch (e) {}
                }
                document.querySelectorAll('[data-mfa-pick]').forEach(function (btn) {
                    btn.addEventListener('click', function () { pick(btn.getAttribute('data-mfa-pick')); });
                });
                var initial = 'totp';
                try { initial = localStorage.getItem('hims-mfa-pick') || 'totp'; } catch (e) {}
                @if (! empty($pendingSecret))
                    initial = 'totp';
                @endif
                if (initial !== 'totp' && initial !== 'email') initial = 'totp';
                pick(initial);
            })();
        </script>
    @endif
@endif
