@extends('layouts.portal')

@section('title', 'Notices')

@section('content')
    <div class="portal-card">
        <h2>Notices</h2>
        <p class="portal-muted">Official notices from the hospital addressed to you, including privacy notices approved for release.</p>
        @forelse ($notifications as $notification)
            <div class="portal-card" style="background:#f8fafc;">
                <h4>{{ $notification->title }}</h4>
                <p class="portal-muted">{{ $notification->approved_at?->format('M d, Y h:i A') ?? '' }}</p>
                <p>{{ $notification->body }}</p>
            </div>
        @empty
            <p class="portal-muted">No notices for you right now.</p>
        @endforelse
        @include('portal.partials.pagination', ['paginator' => $notifications])
    </div>
@endsection
