@extends('layouts.portal')

@section('title', 'My Requests')

@section('content')
    <div class="portal-card">
        <h2>My Requests</h2>
        <p class="portal-muted">Ask for a copy of your records, or request a correction. The hospital reviews every request — records are never edited directly from here. Each request carries a hospital target date: an internal working target, not a legal deadline.</p>
        <form method="POST" action="{{ route('portal.requests.store') }}" class="portal-form">
            @csrf
            <label for="type">Request type</label>
            <select id="type" name="type" required>
                <option value="Access">Access — view or receive my records</option>
                <option value="Correction">Correction — something looks wrong</option>
                <option value="Copy">Copy — a copy of my records</option>
            </select>
            <label for="related">Related record (optional)</label>
            <select id="related" name="related">
                <option value="general">General — no specific record</option>
                @if ($relatedOptions['visits']->isNotEmpty())
                    <optgroup label="My visits">
                        @foreach ($relatedOptions['visits'] as $visit)
                            <option value="admission:{{ $visit->id }}">{{ $visit->admission_no }} · {{ $visit->admission_date?->format('M d, Y') ?? '' }}</option>
                        @endforeach
                    </optgroup>
                @endif
                @if ($relatedOptions['labs']->isNotEmpty())
                    <optgroup label="My lab results">
                        @foreach ($relatedOptions['labs'] as $lab)
                            <option value="lab:{{ $lab->id }}">{{ $lab->test_type }} · {{ $lab->date_requested?->format('M d, Y') ?? '' }}</option>
                        @endforeach
                    </optgroup>
                @endif
                @if ($relatedOptions['prescriptions']->isNotEmpty())
                    <optgroup label="My prescriptions">
                        @foreach ($relatedOptions['prescriptions'] as $rx)
                            <option value="prescription:{{ $rx->id }}">Prescription · {{ $rx->date_prescribed?->format('M d, Y') ?? '' }}</option>
                        @endforeach
                    </optgroup>
                @endif
                @if ($relatedOptions['invoices']->isNotEmpty())
                    <optgroup label="My invoices">
                        @foreach ($relatedOptions['invoices'] as $invoice)
                            <option value="invoice:{{ $invoice->id }}">{{ $invoice->invoice_no }} · {{ $invoice->invoice_date?->format('M d, Y') ?? '' }}</option>
                        @endforeach
                    </optgroup>
                @endif
            </select>
            <label for="details">Details</label>
            <textarea id="details" name="details" rows="4" maxlength="2000" required placeholder="Describe what you need"></textarea>
            <button type="submit" class="portal-btn">Submit request</button>
        </form>
    </div>

    <div class="portal-card">
        <h4>Submitted requests</h4>
        <p class="portal-muted">Submitted — received, waiting for review. In Review — a privacy officer is looking into it. Select a row for the full timeline.</p>
        <table class="portal-table">
            <thead><tr><th>#</th><th>Type</th><th>About</th><th>Received</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($requests as $req)
                    <tr>
                        <td><a href="{{ route('portal.requests.show', $req) }}">#{{ $req->id }}</a></td>
                        <td>{{ $req->type }}</td>
                        <td>{{ $req->related_label ?? 'General' }}</td>
                        <td>{{ $req->received_on?->format('M d, Y') ?? '—' }}</td>
                        <td><span class="portal-pill {{ $req->status === 'Rejected' ? 'bad' : ($req->status === 'Submitted' ? 'warn' : ($req->status === 'Withdrawn' ? 'neutral' : '')) }}">{{ $req->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="portal-muted">No requests yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('portal.partials.pagination', ['paginator' => $requests])
    </div>
@endsection
