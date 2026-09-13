@php
    $statusClass = static function ($status) {
        return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
    };

    // Self-contained method chip mapping — this partial also renders
    // standalone for AJAX table refreshes.
    $rcMethodBadge = static function ($method) {
        $m = Str::lower($method);
        if (Str::contains($m, 'void')) { return ['void', 'fa-ban']; }
        if (Str::contains($m, 'gcash')) { return ['gcash', 'fa-wallet']; }
        if (Str::contains($m, 'maya')) { return ['maya', 'fa-mobile-screen']; }
        if (Str::contains($m, 'philhealth')) { return ['philhealth', 'fa-hand-holding-medical']; }
        if (Str::contains($m, 'card')) { return ['card', 'fa-credit-card']; }
        if (Str::contains($m, 'bank') || Str::contains($m, 'bdo')) { return ['bdo', 'fa-building-columns']; }
        return ['cash', 'fa-money-bill'];
    };

    // Reversal rows stay visible but labeled (see payment-table note).
    $rcInvoiceLabel = static function ($receipt) {
        $no = $receipt->invoice->invoice_no ?? null;
        if ($no && $receipt->invoice && $receipt->invoice->trashed()) {
            return $no . ' (Voided)';
        }
        return $no ?? '-';
    };

    $rcReversalLabel = static function ($receipt) {
        if ($receipt->status !== 'Refunded') {
            return '';
        }
        return $receipt->payment_method === 'Void' ? ' — Void' : ' — Refund';
    };

    $currentPage = $receipts->currentPage();
    $lastPage = $receipts->lastPage();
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
    <table class="rc-table">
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

            @forelse ($receipts as $receipt)
                <tr data-receipt="{{ $receipt->receipt_no }}">
                    <td>
                        <div class="rc-receipt-cell">
                            <span class="rc-receipt-icon"><i class="fa-regular fa-file-lines"></i></span>
                            <a href="{{ route('billing.receipts.show', $receipt) }}" class="rc-receipt-link">{{ $receipt->receipt_no }}</a>
                        </div>
                    </td>
                    <td>{{ $rcInvoiceLabel($receipt) }}</td>
                    <td>{{ $receipt->patient->full_name }}</td>
                    <td>{{ $receipt->payment_date->format('M d, Y') }}<br><small style="color:var(--text-light);">{{ $receipt->payment_date->format('h:i A') }}</small></td>
                    <td><span class="rc-method-chip {{ $rcMethodBadge($receipt->payment_method)[0] }}"><span class="dot"><i class="fa-solid {{ $rcMethodBadge($receipt->payment_method)[1] }}"></i></span> {{ $receipt->payment_method }}</span></td>
                    <td>{{ $receipt->payer }}</td>
                    <td>&#8369;{{ number_format($receipt->amount_paid, 2) }}</td>
                    <td><span class="rc-status-pill {{ $statusClass($receipt->status) }}">{{ $receipt->status }}{{ $rcReversalLabel($receipt) }}</span></td>
                    <td>
                        <div class="rc-row-actions">
                            <a href="{{ route('billing.receipts.show', $receipt) }}" title="View"><i class="fa-regular fa-eye"></i></a>
                            <button title="Print"><i class="fa-solid fa-print"></i></button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center">No receipts found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="rc-table-footer">
    <span class="showing">Showing {{ $receipts->firstItem() ?? 0 }} to {{ $receipts->lastItem() ?? 0 }} of {{ number_format($receipts->total()) }} results</span>
    <div class="rc-pagination">
        <button type="button" class="{{ $receipts->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $receipts->onFirstPage() ? 'disabled' : '' }}>
            <i class="fa-solid fa-chevron-left"></i>
        </button>

        @foreach ($pageNumbers as $pageNumber)
            @if ($pageNumber === '...')
                <span class="ellipsis">&hellip;</span>
            @else
                <button type="button" class="{{ $pageNumber === $currentPage ? 'active' : '' }}" data-page="{{ $pageNumber }}">
                    {{ $pageNumber }}
                </button>
            @endif
        @endforeach

        <button type="button" class="{{ $receipts->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $receipts->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>
</div>
