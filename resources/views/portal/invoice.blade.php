@extends('layouts.portal')

@section('title', $invoice->invoice_no)

@section('content')
    <div class="portal-card">
        <h2>{{ $invoice->invoice_no }}</h2>
        <dl class="portal-kv">
            <dt>Date</dt><dd>{{ $invoice->invoice_date?->format('M d, Y') ?? '—' }}</dd>
            <dt>Department</dt><dd>{{ $invoice->department }}</dd>
            <dt>Status</dt><dd>{{ $invoice->status }}</dd>
            <dt>Total</dt><dd>₱{{ number_format((float) $invoice->total_amount, 2) }}</dd>
            <dt>Paid</dt><dd>₱{{ number_format((float) $invoice->paid_amount, 2) }}</dd>
            <dt>Balance</dt><dd>₱{{ number_format($invoice->balance, 2) }}</dd>
        </dl>
    </div>

    <div class="portal-card">
        <h4>Line items ({{ $invoice->items->count() }})</h4>
        <table class="portal-table">
            <thead><tr><th>Description</th><th style="text-align:right;">Amount</th></tr></thead>
            <tbody>
                @foreach ($invoice->items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td style="text-align:right;">₱{{ number_format((float) $item->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
