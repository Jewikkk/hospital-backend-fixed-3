@extends('layouts.portal')

@section('title', 'Billing & Payments')

@section('content')
    <div class="portal-card">
        <h2>Billing &amp; Payments</h2>
        <dl class="portal-kv">
            <dt>Total billed</dt><dd>₱{{ number_format($billed, 2) }}</dd>
            <dt>Paid</dt><dd>₱{{ number_format($paid, 2) }}</dd>
            <dt>Insurance covered</dt><dd>₱{{ number_format($insuranceCovered, 2) }}</dd>
            <dt><strong>Outstanding balance</strong></dt><dd><strong>₱{{ number_format($outstanding, 2) }}</strong></dd>
        </dl>
    </div>

    <div class="portal-card">
        <h4>My invoices</h4>
        <table class="portal-table">
            <thead><tr><th>Invoice No.</th><th>Date</th><th>Total</th><th>Paid</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    <tr>
                        <td><a href="{{ route('portal.billing.show', $invoice) }}">{{ $invoice->invoice_no }}</a></td>
                        <td>{{ $invoice->invoice_date?->format('M d, Y') ?? '—' }}</td>
                        <td>₱{{ number_format((float) $invoice->total_amount, 2) }}</td>
                        <td>₱{{ number_format((float) $invoice->paid_amount, 2) }}</td>
                        <td><span class="portal-pill {{ in_array($invoice->status, ['Unpaid', 'Overdue']) ? 'bad' : '' }}">{{ $invoice->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="portal-muted">No invoices on file.</td></tr>
                @endforelse
            </tbody>
        </table>
        @include('portal.partials.pagination', ['paginator' => $invoices])
    </div>

    <div class="portal-card">
        <h4>Recent payments</h4>
        <table class="portal-table">
            <thead><tr><th>Receipt No.</th><th>Date</th><th>Method</th><th>Amount</th></tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $payment->receipt_no }}</td>
                        <td>{{ $payment->payment_date?->format('M d, Y') ?? '—' }}</td>
                        <td>{{ $payment->payment_method }}</td>
                        <td>₱{{ number_format((float) $payment->amount_paid, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="portal-muted">No payments recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
