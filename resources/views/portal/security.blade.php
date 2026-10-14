@extends('layouts.portal')

@section('title', 'Security')

@section('content')
    <div class="portal-card">
        <h2>Security</h2>
        <p class="portal-muted">Change the password you use to sign in to this portal.</p>
        <form method="POST" action="{{ route('portal.security.password') }}" class="portal-form">
            @csrf
            <label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
            <label for="password">New password</label>
            <input type="password" id="password" name="password" required autocomplete="new-password">
            <label for="password_confirmation">Confirm new password</label>
            <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
            <button type="submit" class="portal-btn">Update password</button>
        </form>
    </div>
@endsection
