@extends('layouts.portal')

@section('title', 'Verify your email')

@section('content')
    <div class="portal-auth-wrap">
        <div class="portal-card">
            <h2>Verify your email</h2>
            <p class="portal-muted">We sent a verification link to your address. Password recovery only works on a verified address.</p>
            <form method="POST" action="{{ route('portal.verification.send') }}">
                @csrf
                <button type="submit" class="portal-btn secondary">Resend verification link</button>
            </form>
        </div>
    </div>
@endsection
