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

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf

        <div class="auth-field">
            <label for="forgotEmail">Email Address</label>
            <div class="auth-input-wrap">
                <div class="auth-input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" class="auth-input" id="forgotEmail" name="email" placeholder="admin@hospital.com" autocomplete="email" value="{{ old('email') }}" required autofocus>
                </div>
            </div>
        </div>

        <button type="submit" class="btn-auth">Send Reset Link</button>

    </form>

    <p class="auth-footnote">
        <a href="{{ route('login') }}"><i class="fa-solid fa-arrow-left"></i> Back to Sign In</a>
    </p>
</x-guest-layout>