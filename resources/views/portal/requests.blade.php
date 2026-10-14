@extends('layouts.portal')

@section('title', 'My Requests')

@section('content')
    <div class="portal-card">
        <h2>My Requests</h2>
        <p class="portal-muted">Ask for a copy of your records, or request a correction. The hospital reviews every request — records are never edited directly from here.</p>
        <form method="POST" action="{{ route('portal.requests.store') }}" class="portal-form">
            @csrf
            <label for="type">Request type</label>
            <select id="type" name="type" required>
                <option value="Access">Access — view or receive my records</option>
                <option value="Correction">Correction — something looks wrong</option>
                <option value="Copy">Copy — a copy of my records</option>
            </select>
            <label for="details">Details</label>
            <textarea id="details" name="details" rows="4" maxlength="2000" required placeholder="Describe what you need"></textarea>
            <button type="submit" class="portal-btn">Submit request</button>
        </form>
    </div>

    <div class="portal-card">
        <h4>Submitted requests</h4>
        <table class="portal-table">
            <thead><tr><th>#</th><th>Type</th><th>Received</th><th>Status</th><th>Resolution</th></tr></thead>
            <tbody>
                @forelse ($requests as $req)
                    <tr>
                        <td>{{ $req->id }}</td>
                        <td>{{ $req->type }}</td>
                        <td>{{ $req->received_on?->format('M d, Y') ?? '—' }}</td>
                        <td><span class="portal-pill {{ $req->status === 'Rejected' ? 'bad' : ($req->status === 'Submitted' ? 'warn' : '') }}">{{ $req->status }}</span></td>
                        <td>{{ $req->resolution ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="portal-muted">No requests yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('portal.partials.pagination', ['paginator' => $requests])
    </div>
@endsection
