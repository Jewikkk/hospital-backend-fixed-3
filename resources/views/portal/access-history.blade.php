@extends('layouts.portal')

@section('title', 'Access History')

@section('content')
    <div class="portal-card">
        <h2>Access History</h2>
        <p class="portal-muted">A record of actions involving your patient file, from the hospital audit trail.</p>
        <table class="portal-table">
            <thead><tr><th>When</th><th>Action</th><th>By</th></tr></thead>
            <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td>{{ $event->logged_at?->format('M d, Y h:i A') ?? '—' }}</td>
                        <td>{{ $event->action }}</td>
                        <td>{{ $event->user ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="portal-muted">No recorded activity.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('portal.partials.pagination', ['paginator' => $events])
    </div>
@endsection
