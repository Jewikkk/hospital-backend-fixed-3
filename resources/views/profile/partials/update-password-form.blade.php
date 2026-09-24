{{-- Update Password — system style (ss-input + icon + show/hide), matches My Account cards. --}}
<section>
    <header>
        <h2>{{ __('Update Password') }}</h2>
        <p class="acct-muted">{{ __('Ensure your account is using a long, random password to stay secure.') }}</p>
    </header>

    <form method="post" action="{{ route('password.update') }}" class="acct-form" novalidate>
        @csrf
        @method('put')

        <div class="ss-field">
            <label class="ss-field-label" for="update_password_current_password">{{ __('Current Password') }}</label>
            <div class="ss-input-icon">
                <i class="fa-solid fa-lock"></i>
                <input id="update_password_current_password" name="current_password" type="password" autocomplete="current-password" placeholder="Enter current password" required>
                <button type="button" class="pw-toggle" data-target="update_password_current_password" aria-label="Show password" title="Show password"><i class="fa-regular fa-eye"></i></button>
            </div>
            @if ($errors->updatePassword->has('current_password'))
                <ul class="ss-error-list">
                    @foreach ($errors->updatePassword->get('current_password') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="ss-field">
            <label class="ss-field-label" for="update_password_password">{{ __('New Password') }}</label>
            <div class="ss-input-icon">
                <i class="fa-solid fa-key"></i>
                <input id="update_password_password" name="password" type="password" autocomplete="new-password" placeholder="Enter new password" required>
                <button type="button" class="pw-toggle" data-target="update_password_password" aria-label="Show password" title="Show password"><i class="fa-regular fa-eye"></i></button>
            </div>
            @if ($errors->updatePassword->has('password'))
                <ul class="ss-error-list">
                    @foreach ($errors->updatePassword->get('password') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="ss-field">
            <label class="ss-field-label" for="update_password_password_confirmation">{{ __('Confirm Password') }}</label>
            <div class="ss-input-icon">
                <i class="fa-solid fa-key"></i>
                <input id="update_password_password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" placeholder="Confirm new password" required>
                <button type="button" class="pw-toggle" data-target="update_password_password_confirmation" aria-label="Show password" title="Show password"><i class="fa-regular fa-eye"></i></button>
            </div>
            @if ($errors->updatePassword->has('password_confirmation'))
                <ul class="ss-error-list">
                    @foreach ($errors->updatePassword->get('password_confirmation') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="acct-actions">
            <button type="submit" class="btn-ss-primary"><i class="fa-solid fa-check"></i> {{ __('Save') }}</button>
            @if (session('status') === 'password-updated')
                <span class="acct-saved"><i class="fa-solid fa-circle-check"></i> {{ __('Saved.') }}</span>
            @endif
        </div>
    </form>
</section>
