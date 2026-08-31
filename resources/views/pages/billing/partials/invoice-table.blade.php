@php
    $currentPage = $invoices->currentPage();
    $lastPage = $invoices->lastPage();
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
    <table class="bill-table">
        <thead>
            <tr>
                <th><input type="checkbox"></th>
                <th>Invoice No.</th>
                <th>Patient Name</th>
                <th>Admission No.</th>
                <th>Department</th>
                <th>Invoice Date</th>
                <th>Total Amount</th>
                <th>Paid Amount</th>
                <th>Balance</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($invoices as $invoice)
                <tr data-invoice="{{ $invoice->invoice_no }}">
                    <td><input type="checkbox"></td>
                    <td><a href="{{ route('billing.invoices.show', $invoice) }}" class="bill-invoice-link">{{ $invoice->invoice_no }}</a></td>
                    <td>{{ $invoice->patient->full_name }}</td>
                    <td>{{ $invoice->admission->admission_no ?? '-' }}</td>
                    <td>{{ $invoice->department }}</td>
                    <td>{{ $invoice->invoice_date->format('M d, Y') }} <span class="bill-cell-sub">{{ $invoice->invoice_date->format('h:i A') }}</span></td>
                    <td>&#8369;{{ number_format($invoice->total_amount, 2) }}</td>
                    <td>&#8369;{{ number_format($invoice->paid_amount, 2) }}</td>
                    <td>&#8369;{{ number_format($invoice->balance, 2) }}</td>
                    <td><span class="bill-status-pill {{ Str::lower(str_replace(' ', '-', $invoice->status)) }}">{{ $invoice->status }}</span></td>
                    <td>
                        <div class="bill-row-actions">
                            <a href="{{ route('billing.invoices.show', $invoice) }}" title="View" data-no-global-action><i class="fa-regular fa-eye"></i></a>
                            @canEdit('billing')
                                <a href="{{ route('billing.invoices.show', $invoice) }}" title="Edit" data-no-global-action><i class="fa-solid fa-pen"></i></a>
                            @endcanEdit
                            <button title="Print" data-no-global-action><i class="fa-solid fa-print"></i></button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="text-center">No invoices found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="bill-table-footer">
    <span class="showing">Showing {{ $invoices->firstItem() ?? 0 }} to {{ $invoices->lastItem() ?? 0 }} of {{ number_format($invoices->total()) }} results</span>
    <div class="bill-pagination">
        <button type="button" class="{{ $invoices->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $invoices->onFirstPage() ? 'disabled' : '' }}>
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

        <button type="button" class="{{ $invoices->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $invoices->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>
</div>
