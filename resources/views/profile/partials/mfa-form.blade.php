{{-- Multi-Factor Authentication section, embedded in the user's Profile page.
     Uses the `mfa` error bag and `mfa_status` flash key so sibling profile
     forms (info / password / delete) never leak messages into this section. --}}
@if (session('mfa_status'))
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <div class="max-w-xl">
            <div class="p-4 bg-green-50 border border-green-200 text-green-800 rounded-lg" role="status">
                {{ session('mfa_status') }}
            </div>
        </div>
    </div>
@endif

@if ($errors->mfa->any())
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <div class="max-w-xl">
            <div class="p-4 bg-red-50 border border-red-200 text-red-800 rounded-lg" role="alert">
                <ul class="m-0 ps-4">
                    @foreach ($errors->mfa->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

@if (! empty($freshRecoveryCodes))
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <div class="max-w-xl">
            <div class="p-4 bg-amber-50 border border-amber-300 rounded-lg">
                <h3 class="font-semibold text-amber-900">Save your recovery codes now</h3>
                <p class="text-sm text-amber-800">Shown once. Each code works a single time if you lose access to your authenticator or email.</p>
                <ul class="mt-3 font-mono text-sm space-y-1">
                    @foreach ($freshRecoveryCodes as $code)
                        <li>{{ $code }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

@if ($enabled)
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <div class="max-w-xl">
            <h2 class="text-lg font-medium text-gray-900">Multi-Factor Authentication</h2>
            <p class="mt-1 text-sm text-gray-600">
                Enabled (<strong>{{ $user->mfa_method === 'email' ? 'email codes' : 'authenticator app' }}</strong>)
                &middot; Recovery codes remaining: <strong>{{ $remainingCodes }}</strong>
            </p>

            <form method="POST" action="{{ route('mfa.recovery-codes.regenerate') }}" class="mt-4">
                @csrf
                <label class="block text-sm font-medium" for="regenPassword">Current password (to issue new recovery codes)</label>
                <input type="password" id="regenPassword" name="password" class="mt-1 block w-full border-gray-300 rounded-md" autocomplete="current-password" required>
                <button type="submit" class="mt-3 inline-flex items-center px-4 py-2 bg-gray-800 text-white text-sm rounded-md">Generate new recovery codes</button>
            </form>

            <form method="POST" action="{{ route('mfa.disable') }}" class="mt-6 pt-6 border-t" onsubmit="return confirm('Disable MFA? You will be asked to enroll again.');">
                @csrf
                <label class="block text-sm font-medium" for="disablePassword">Current password (to disable MFA)</label>
                <input type="password" id="disablePassword" name="password" class="mt-1 block w-full border-gray-300 rounded-md" autocomplete="current-password" required>
                <button type="submit" class="mt-3 inline-flex items-center px-4 py-2 bg-red-600 text-white text-sm rounded-md">Disable MFA</button>
            </form>
        </div>
    </div>
@else
    @if ($adminTotpOnly)
        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
            <div class="max-w-xl">
                <h2 class="text-lg font-medium text-gray-900">Multi-Factor Authentication</h2>
                <div class="mt-3 p-4 bg-blue-50 border border-blue-200 text-blue-900 rounded-lg text-sm">
                    Administrator accounts must use an authenticator app (Google/Microsoft Authenticator). Email codes are not offered for your role.
                </div>
            </div>
        </div>
    @endif

    @if (in_array('totp', $allowedMethods, true))
        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
            <div class="max-w-xl">
                <h2 class="text-lg font-medium text-gray-900">{{ $adminTotpOnly ? 'Set up MFA — Authenticator app' : 'MFA Option 1 — Authenticator app (recommended)' }}</h2>
                <p class="mt-1 text-sm text-gray-600">Works offline with Google Authenticator, Microsoft Authenticator, or any TOTP app.</p>

                @if ($pendingSecret)
                    @php($otpauth = \App\Services\TotpService::otpauthUrl($user->email, $pendingSecret))
                    <ol class="mt-3 text-sm text-gray-700 list-decimal ps-5 space-y-1">
                        <li>Open your authenticator app and add a new account.</li>
                        <li>Scan the QR code, or enter this key manually: <code class="font-mono font-semibold">{{ $pendingSecret }}</code></li>
                        <li>Enter the 6-digit code below to confirm.</li>
                    </ol>
                    <div id="mfaQr" class="my-4 p-3 inline-block bg-white border rounded" data-otpauth="{{ $otpauth }}"></div>
                    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
                    <script>
                        (function () {
                            var el = document.getElementById('mfaQr');
                            if (el && window.QRCode) {
                                new QRCode(el, { text: el.dataset.otpauth, width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M });
                            } else if (el) {
                                el.innerHTML = '<span class="text-sm text-gray-600">QR unavailable — enter the key manually.</span>';
                            }
                        })();
                    </script>
                    <form method="POST" action="{{ route('mfa.setup.totp.confirm') }}" class="mt-4">
                        @csrf
                        <label class="block text-sm font-medium" for="totpCode">6-digit code from your app</label>
                        <input type="text" id="totpCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" class="mt-1 block w-48 border-gray-300 rounded-md" required>
                        <button type="submit" class="mt-3 inline-flex items-center px-4 py-2 bg-gray-800 text-white text-sm rounded-md">Confirm and enable</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('mfa.setup.totp') }}" class="mt-4">
                        @csrf
                        <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 text-white text-sm rounded-md">Set up authenticator app</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    @if (in_array('email', $allowedMethods, true))
        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
            <div class="max-w-xl">
                <h2 class="text-lg font-medium text-gray-900">MFA Option {{ in_array('totp', $allowedMethods, true) ? '2' : '1' }} — Email codes</h2>
                <p class="mt-1 text-sm text-gray-600">A 6-digit code is emailed to you on each login (expires in {{ \App\Services\MfaService::emailCodeTtlMinutes() }} minutes).</p>

                <form method="POST" action="{{ route('mfa.setup.email.send') }}" class="mt-4">
                    @csrf
                    <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 text-white text-sm rounded-md">Send verification code</button>
                </form>

                <form method="POST" action="{{ route('mfa.setup.email.confirm') }}" class="mt-4">
                    @csrf
                    <label class="block text-sm font-medium" for="emailCode">6-digit code from your email</label>
                    <input type="text" id="emailCode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" class="mt-1 block w-48 border-gray-300 rounded-md" required>
                    <button type="submit" class="mt-3 inline-flex items-center px-4 py-2 bg-gray-800 text-white text-sm rounded-md">Confirm and enable</button>
                </form>
            </div>
        </div>
    @endif
@endif
