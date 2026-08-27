@php
    $paymentClass = static function ($status) {
        return match ($status) {
            'Paid' => 'paid',
            'Partially Paid' => 'partial',
            'For Payment' => 'for-payment',
            default => 'pending',
        };
    };

    $currentPage = $claims->currentPage();
    $lastPage = $claims->lastPage();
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
    <table class="apc-table">
        <thead>
            <tr>
                <th>Claim No.</th>
                <th>Patient Name</th>
                <th>Insurance Provider</th>
                <th>Admission No.</th>
                <th>Date Approved</th>
                <th>Amount Claimed</th>
                <th>Amount Approved</th>
                <th>Payment Status</th>
                <th>Date Paid</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($claims as $claim)
                <tr data-claim="{{ $claim->claim_no }}">
                    <td><a href="{{ route('claims.show', $claim) }}" class="apc-claim-link">{{ $claim->claim_no }}</a></td>
                    <td>{{ $claim->patient->full_name }}</td>
                    <td>{{ $claim->insurance_provider }}</td>
                    <td>{{ $claim->admission->admission_no ?? '-' }}</td>
                    <td>{{ $claim->date_approved ? $claim->date_approved->format('M d, Y') : '-' }}</td>
                    <td>&#8369;{{ number_format($claim->amount_claimed, 2) }}</td>
                    <td>&#8369;{{ number_format($claim->amount_approved, 2) }}</td>
                    <td><span class="apc-status-pill {{ $paymentClass($claim->payment_status) }}">{{ $claim->payment_status }}</span></td>
                    <td>{{ $claim->date_paid ? $claim->date_paid->format('M d, Y') : '-' }}</td>
                    <td>
                        <div class="apc-row-actions">
                            <a href="{{ route('claims.show', $claim) }}" title="View"><i class="fa-regular fa-eye"></i></a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center">No approved claims found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="apc-table-footer">
    <span class="showing">Showing {{ $claims->firstItem() ?? 0 }} to {{ $claims->lastItem() ?? 0 }} of {{ number_format($claims->total()) }} results</span>
    <div class="apc-pagination">
        <button type="button" class="{{ $claims->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $claims->onFirstPage() ? 'disabled' : '' }}>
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

        <button type="button" class="{{ $claims->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $claims->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>
</div>
