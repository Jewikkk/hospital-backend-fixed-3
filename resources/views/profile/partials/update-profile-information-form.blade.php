{{-- Profile Information — system style (ss-input-icon), matches My Account cards. --}}
<section>
    <header>
        <h2>{{ __('Profile Information') }}</h2>
        <p class="acct-muted">{{ __("Update your account's profile information and email address.") }}</p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="acct-form" novalidate>
        @csrf
        @method('patch')

        <div class="ss-field">
            <label class="ss-field-label" for="name">{{ __('Name') }}</label>
            <div class="ss-input-icon">
                <i class="fa-solid fa-user"></i>
                <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" placeholder="Full name" required autofocus autocomplete="name">
            </div>
            @if ($errors->has('name'))
                <ul class="ss-error-list">
                    @foreach ($errors->get('name') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="ss-field">
            <label class="ss-field-label" for="email">{{ __('Email') }}</label>
            <div class="ss-input-icon">
                <i class="fa-solid fa-envelope"></i>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" placeholder="name@example.com" required autocomplete="username">
            </div>
            @if ($errors->has('email'))
                <ul class="ss-error-list">
                    @foreach ($errors->get('email') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div class="alert alert-warning ss-alert" style="margin-top:10px;font-size:13px;">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    {{ __('Your email address is unverified.') }}
                    <button form="send-verification" class="auth-link" style="background:none;border:none;padding:0;cursor:pointer;text-decoration:underline;">{{ __('Click here to re-send the verification email.') }}</button>
                    @if (session('status') === 'verification-link-sent')
                        <span style="display:block;margin-top:4px;font-weight:600;">{{ __('A new verification link has been sent to your email address.') }}</span>
                    @endif
                </div>
            @endif
        </div>

        <div class="acct-actions">
            <button type="submit" class="btn-ss-primary"><i class="fa-solid fa-check"></i> {{ __('Save') }}</button>
            @if (session('status') === 'profile-updated')
                <span class="acct-saved"><i class="fa-solid fa-circle-check"></i> {{ __('Saved.') }}</span>
            @endif
        </div>
    </form>
</section>
