@php
    $statusClass = static function ($status) {
        return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
    };

    // Self-contained method chip mapping — this partial also renders
    // standalone for AJAX table refreshes.
    $payMethodBadge = static function ($method) {
        $m = Str::lower($method);
        if (Str::contains($m, 'void')) { return ['void', 'fa-ban']; }
        if (Str::contains($m, 'gcash')) { return ['gcash', 'fa-wallet']; }
        if (Str::contains($m, 'maya')) { return ['maya', 'fa-mobile-screen']; }
        if (Str::contains($m, 'philhealth')) { return ['philhealth', 'fa-hand-holding-medical']; }
        if (Str::contains($m, 'card')) { return ['card', 'fa-credit-card']; }
        if (Str::contains($m, 'bank') || Str::contains($m, 'bdo')) { return ['bdo', 'fa-building-columns']; }
        return ['cash', 'fa-money-bill'];
    };

    // Reversal rows stay visible but labeled: void reversals point at a
    // soft-deleted invoice (shown with a Voided qualifier), refund
    // reversals keep their invoice link with a Refund qualifier.
    $payInvoiceLabel = static function ($payment) {
        $no = $payment->invoice->invoice_no ?? null;
        if ($no && $payment->invoice && $payment->invoice->trashed()) {
            return $no . ' (Voided)';
        }
        return $no ?? '-';
    };

    $payReversalLabel = static function ($payment) {
        if ($payment->status !== 'Refunded') {
            return '';
        }
        return $payment->payment_method === 'Void' ? ' — Void' : ' — Refund';
    };

    $currentPage = $payments->currentPage();
    $lastPage = $payments->lastPage();
    $pageNumbers = [];
    if ($lastPage <= 7) {
        $pageNumbers = range(1, $lastPage);
    } else {
        $pageNumbers = [1];
        $start = max(2, $currentPage - 2);
        $end = min($lastPage - 1, $currentPage + 2);
        if ($start > 2) {
            $pageNumbers[] = '...';
        }
        for ($i = $start; $i <= $end; $i++) {
            $pageNumbers[] = $i;
        }
        if ($end < $lastPage - 1) {
            $pageNumbers[] = '...';
        }
        $pageNumbers[] = $lastPage;
    }
@endphp

<div class="table-responsive">
    <table class="pay-table">
        <thead>
            <tr>
                <th>Receipt No.</th>
                <th>Invoice No.</th>
                <th>Patient Name</th>
                <th>Payment Date</th>
                <th>Payment Method</th>
                <th>Payer</th>
                <th>Amount Paid</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($payments as $payment)
                <tr data-receipt="{{ $payment->receipt_no }}">
                    <td><a href="{{ route('billing.receipts.show', $payment) }}" class="pay-receipt-link">{{ $payment->receipt_no }}</a></td>
                    <td>{{ $payInvoiceLabel($payment) }}</td>
                    <td>{{ $payment->patient->full_name }}</td>
                    <td>{{ $payment->payment_date->format('M d, Y') }}<br><small style="color:var(--text-light);">{{ $payment->payment_date->format('h:i A') }}</small></td>
                    <td><span class="pay-method-chip {{ $payMethodBadge($payment->payment_method)[0] }}"><span class="dot"><i class="fa-solid {{ $payMethodBadge($payment->payment_method)[1] }}"></i></span> {{ $payment->payment_method }}</span></td>
                    <td>{{ $payment->payer }}</td>
                    <td>&#8369;{{ number_format($payment->amount_paid, 2) }}</td>
                    <td><span class="pay-status-pill {{ $statusClass($payment->status) }}">{{ $payment->status }}{{ $payReversalLabel($payment) }}</span></td>
                    <td>
                        <div class="pay-row-actions">
                            <a href="{{ route('billing.receipts.show', $payment) }}" title="View"><i class="fa-regular fa-eye"></i></a>
                            <button title="Print"><i class="fa-solid fa-print"></i></button>
                            @if ($payment->status === 'Pending')
                                @canEdit('billing')
                                    <form action="{{ route('billing.payments.complete', $payment) }}" method="POST" style="display:inline;">
                                        @csrf
                                        <button type="submit" title="Mark completed" data-no-global-action onclick="return confirm('Mark payment {{ $payment->receipt_no }} as completed and apply it to the invoice?');"><i class="fa-solid fa-check"></i></button>
                                    </form>
                                @endcanEdit
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center">No payments found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="pay-table-footer">
    <span class="showing">Showing {{ $payments->firstItem() ?? 0 }} to {{ $payments->lastItem() ?? 0 }} of {{ number_format($payments->total()) }} results</span>
    <div class="pay-pagination">
        <button type="button" class="{{ $payments->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $payments->onFirstPage() ? 'disabled' : '' }}>
            <i class="fa-solid fa-chevron-left"></i>
        </button>

        @foreach ($pageNumbers as $pageNumber)
            @if ($pageNumber === '...')
                <button type="button">&hellip;</button>
            @else
                <button type="button" class="{{ $pageNumber === $currentPage ? 'active' : '' }}" data-page="{{ $pageNumber }}">
                    {{ $pageNumber }}
                </button>
            @endif
        @endforeach

        <button type="button" class="{{ $payments->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $payments->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>
</div>
