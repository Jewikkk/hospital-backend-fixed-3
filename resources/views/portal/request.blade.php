@extends('layouts.portal')

@section('title', 'Request #' . $dsr->id)

@section('content')
    <div class="portal-card">
        <h2>Request #{{ $dsr->id }} — {{ $dsr->type }}</h2>
        <p class="portal-muted">{{ $dsr->related_label ?? 'General request' }} · Received {{ $dsr->received_on?->format('M d, Y') ?? '—' }}</p>

        @php
            $stage = match ($dsr->status) {
                'In Review' => 2,
                'Resolved', 'Rejected', 'Withdrawn' => 3,
                default => 1,
            };
        @endphp
        <ol class="portal-steps">
            <li class="{{ $stage >= 1 ? 'done' : '' }}">
                <strong>Submitted</strong><br>
                <small>{{ $dsr->created_at?->format('M d, Y h:i A') ?? '' }}</small>
            </li>
            <li class="{{ $stage >= 2 ? 'done' : '' }}">
                <strong>In Review</strong><br>
                <small>
                    @if ($stage >= 2)
                        A privacy officer is looking into it{{ $dsr->assigned_officer_name ? ' · '.$dsr->assigned_officer_name : '' }}
                    @else
                        Waiting for review
                    @endif
                </small>
            </li>
            <li class="{{ $stage >= 3 ? 'done' : '' }}">
                <strong>{{ $dsr->status === 'Withdrawn' ? 'Withdrawn' : ($dsr->status === 'Rejected' ? 'Decided' : 'Resolved') }}</strong><br>
                <small>
                    @if ($stage >= 3)
                        {{ $dsr->resolved_at?->format('M d, Y h:i A') ?? '' }}
                    @else
                        Hospital target: {{ $dsr->target_on?->format('M d, Y') ?? '—' }} (internal target, not a legal deadline)
                    @endif
                </small>
            </li>
        </ol>

        <dl class="portal-kv">
            <dt>Details</dt><dd>{{ $dsr->details }}</dd>
            <dt>Status</dt><dd><span class="portal-pill {{ $dsr->status === 'Rejected' ? 'bad' : ($dsr->status === 'Submitted' ? 'warn' : ($dsr->status === 'Withdrawn' ? 'neutral' : '')) }}">{{ $dsr->status }}</span></dd>
            @if ($dsr->resolution)
                <dt>Resolution</dt><dd>{{ $dsr->resolution }}</dd>
            @endif
        </dl>

        @if (in_array($dsr->status, ['Submitted', 'In Review'], true))
            <form method="POST" action="{{ route('portal.requests.withdraw', $dsr) }}" onsubmit="return confirm('Withdraw request #{{ $dsr->id }}? This cannot be undone.');">
                @csrf
                <button type="submit" class="portal-btn secondary">Withdraw request</button>
            </form>
        @endif
    </div>
@endsection
