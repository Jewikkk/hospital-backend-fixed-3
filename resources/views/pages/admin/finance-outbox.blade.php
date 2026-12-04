@extends('layouts.app')

@section('title', 'FIN-CORE GL Outbox')

@push('styles')
<style>
    .fo-wrap { padding: 24px 28px 40px; max-width: 1400px; }
    .fo-title { margin: 0; font-size: 24px; font-weight: 700; }
    .fo-sub { margin: 6px 0 18px; color: #64748b; font-size: 13px; }
    .fo-stats { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; }
    .fo-stat { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 16px; min-width: 120px; }
    .fo-stat b { display: block; font-size: 22px; }
    .fo-stat span { color: #64748b; font-size: 12px; }
    .fo-filters { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px; }
    .fo-filters input, .fo-filters select { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; }
    .fo-btn { padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
    .fo-btn-primary { background: #0f766e; color: #fff; border-color: #0f766e; }
    .fo-table { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; }
    .fo-table th, .fo-table td { padding: 10px 12px; border-bottom: 1px solid #eef2f7; text-align: left; font-size: 13px; vertical-align: top; }
    .fo-table th { background: #f8fafc; color: #475569; font-weight: 600; }
    .fo-badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; }
    .fo-PENDING { background: #fef3c7; color: #92400e; }
    .fo-POSTED { background: #dcfce7; color: #166534; }
    .fo-REJECTED { background: #fee2e2; color: #991b1b; }
    .fo-FAILED { background: #f3e8ff; color: #6b21a8; }
    .fo-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
    .fo-error { color: #b91c1c; max-width: 320px; word-break: break-word; }
    .fo-empty { padding: 28px; text-align: center; color: #64748b; }
</style>
@endpush

@section('content')
<div class="fo-wrap">
    <h1 class="fo-title">FIN-CORE GL Outbox</h1>
    <p class="fo-sub">Journal entries written by billing events and waiting for, or acknowledged by, FIN-CORE. Re-queue is audited and only available to administrators.</p>

    <div class="fo-stats">
        @foreach (['PENDING', 'POSTED', 'REJECTED', 'FAILED'] as $status)
            <div class="fo-stat"><b>{{ $counts[$status] ?? 0 }}</b><span>{{ $status }}</span></div>
        @endforeach
    </div>

    <form class="fo-filters" method="GET" action="{{ route('admin.finance-outbox') }}">
        <input type="text" name="search" placeholder="Event key, invoice, receipt or claim" value="{{ $filters['search'] ?? '' }}">
        <select name="status">
            <option value="">All statuses</option>
            @foreach (['PENDING', 'POSTED', 'REJECTED', 'FAILED'] as $status)
                <option value="{{ $status }}" {{ ($filters['status'] ?? '') === $status ? 'selected' : '' }}>{{ $status }}</option>
            @endforeach
        </select>
        <button class="fo-btn" type="submit">Filter</button>
        <a class="fo-btn" href="{{ route('admin.finance-outbox') }}">Clear</a>
    </form>

    <table class="fo-table">
        <thead>
            <tr>
                <th>ID</th><th>Event</th><th>Document</th><th>Amount</th>
                <th>Status</th><th>Attempts</th><th>Last error</th><th></th>
            </tr>
        </thead>
        <tbody>
        @forelse ($rows as $row)
            <tr>
                <td class="fo-mono">#{{ $row->id }}</td>
                <td class="fo-mono">{{ $row->event_key }}<br><small>{{ $row->event_type }}</small></td>
                <td class="fo-mono">{{ $row->document_no }}@if ($row->claim_no)<br><small>{{ $row->claim_no }}</small>@endif</td>
                <td>{{ $row->amount }}</td>
                <td><span class="fo-badge fo-{{ $row->status }}">{{ $row->status }}</span></td>
                <td>{{ $row->attempts }}</td>
                <td class="fo-error">{{ $row->last_error ?? '—' }}</td>
                <td>
                    @if ($row->status !== 'POSTED')
                        <form method="POST" action="{{ route('admin.finance-outbox.retry', $row) }}">
                            @csrf
                            <button class="fo-btn fo-btn-primary" type="submit">Re-queue</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="fo-empty">No entries match this filter.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div style="margin-top:16px;">{{ $rows->links() }}</div>
</div>
@endsection
