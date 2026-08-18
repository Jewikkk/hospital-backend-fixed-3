<x-guest-layout>
    <div class="auth-field auth-note">
        <p>This is a secure area of the application. Please confirm your password before continuing.</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" novalidate>
        @csrf

        <div class="auth-field">
            <label for="password">Password</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" class="auth-input" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required autofocus>
                </div>
            </div>
            <div class="auth-error-box">
                @if ($errors->any())
                    {{ $errors->first() }}
                @endif
            </div>
        </div>

        <button type="submit" class="btn-auth">Confirm</button>
    </form>
</x-guest-layout>