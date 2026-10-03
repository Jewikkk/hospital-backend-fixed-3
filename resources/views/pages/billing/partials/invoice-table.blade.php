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
                {{-- A draft is not money, so its total/paid/balance columns would
                     be misleading next to real receivables. Show the amount as
                     "not yet receivable" instead. --}}
                @php
                    // A row can be both the current selection and a draft, so the
                    // classes are combined rather than mutually exclusive.
                    $rowClasses = array_values(array_filter([
                        (int) ($selectedInvoiceId ?? 0) === (int) $invoice->id ? 'selected' : null,
                        $invoice->isDraft() ? 'bill-row-draft' : null,
                    ]));
                @endphp
                <tr data-invoice-id="{{ $invoice->id }}" data-invoice="{{ $invoice->invoice_no }}"@if ($rowClasses) class="{{ implode(' ', $rowClasses) }}"@endif>
                    <td><a href="{{ route('billing.invoices.show', $invoice) }}" class="bill-invoice-link">{{ $invoice->invoice_no }}</a></td>
                    <td>{{ $invoice->patient->full_name }}</td>
                    <td>{{ $invoice->admission->admission_no ?? '-' }}</td>
                    <td>{{ $invoice->department }}</td>
                    <td>{{ $invoice->invoice_date->format('M d, Y') }} <span class="bill-cell-sub">{{ $invoice->invoice_date->format('h:i A') }}</span></td>
                    @if ($invoice->isDraft())
                        <td colspan="4"><span class="bill-cell-sub">Not yet receivable &mdash; PHP {{ number_format($invoice->total_amount, 2) }} pending review</span></td>
                    @else
                        <td>&#8369;{{ number_format($invoice->total_amount, 2) }}</td>
                        <td>&#8369;{{ number_format($invoice->paid_amount, 2) }}</td>
                        <td>&#8369;{{ number_format($invoice->balance, 2) }}</td>
                        <td><span class="bill-status-pill {{ Str::lower(str_replace(' ', '-', $invoice->status)) }}">{{ $invoice->status }}</span></td>
                    @endif
                    <td>
                        <div class="bill-row-actions">
                            <a href="{{ route('billing.invoices.show', $invoice) }}" title="View" data-no-global-action><i class="fa-regular fa-eye"></i></a>
                            @if ($invoice->isDraft())
                                <a href="{{ route('billing.invoices.show', $invoice) }}" title="Review and finalize" data-no-global-action><i class="fa-solid fa-file-pen"></i></a>
                            @else
                                @canEdit('billing')
                                    <a href="{{ route('billing.invoices.show', $invoice) }}" title="View" data-no-global-action><i class="fa-solid fa-pen"></i></a>
                                @endcanEdit
                            @endif
                            <a href="{{ route('billing.invoices.show', $invoice) }}" title="Print from detail" data-no-global-action><i class="fa-solid fa-print"></i></a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center">No invoices found.</td>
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
