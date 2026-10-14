@extends('layouts.portal')

@section('title', 'Verification in progress')

@section('content')
    <div class="portal-card">
        <h2>Verification in progress</h2>
        @if (! $account->hasVerifiedEmail())
            <p>First, verify your email address — check your inbox for the verification link.</p>
            <form method="POST" action="{{ route('portal.verification.send') }}">
                @csrf
                <button type="submit" class="portal-btn secondary">Resend verification link</button>
            </form>
        @else
            <p>Your email is verified. The hospital is now verifying your identity and linking your records. You will see your health information here once that is done.</p>
        @endif
        <p class="portal-muted">Signed in as {{ $account->email }} ({{ $account->status }}).</p>
    </div>
@endsection
