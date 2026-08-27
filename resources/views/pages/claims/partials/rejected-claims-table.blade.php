@php
    $reasonClass = static function ($reason) {
        return match ($reason) {
            'Missing Documents' => 'missing-docs',
            'Coding Error' => 'coding-error',
            'Invalid Coverage' => 'invalid-coverage',
            'Duplicate Claim' => 'duplicate',
            'Expired Policy' => 'expired',
            default => 'other',
        };
    };
    $appealClass = static function ($status) {
        return match ($status) {
            'Eligible' => 'eligible',
            'Returned' => 'returned',
            default => 'not-eligible',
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
    <table class="rjc-table">
        <thead>
            <tr>
                <th>Claim No.</th>
                <th>Patient Name</th>
                <th>Insurance Provider</th>
                <th>Admission No.</th>
                <th>Claim Amount</th>
                <th>Rejected Amount</th>
                <th>Reason</th>
                <th>Rejected Date</th>
                <th>Reviewer</th>
                <th>Appeal Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($claims as $claim)
                <tr data-claim="{{ $claim->claim_no }}">
                    <td><a href="{{ route('claims.show', $claim) }}" class="rjc-claim-link">{{ $claim->claim_no }}</a></td>
                    <td>{{ $claim->patient->full_name }}</td>
                    <td>{{ $claim->insurance_provider }}</td>
                    <td>{{ $claim->admission->admission_no ?? '-' }}</td>
                    <td>&#8369;{{ number_format($claim->amount_claimed, 2) }}</td>
                    <td>&#8369;{{ number_format($claim->amount_rejected, 2) }}</td>
                    <td><span class="rjc-reason-pill {{ $reasonClass($claim->rejection_reason) }}">{{ $claim->rejection_reason }}</span></td>
                    <td>{{ $claim->date_filed ? $claim->date_filed->format('M d, Y') : '-' }}</td>
                    <td>{{ $claim->reviewer }}</td>
                    <td><span class="rjc-appeal-pill {{ $appealClass($claim->appeal_status) }}">{{ $claim->appeal_status }}</span></td>
                    <td>
                        <div class="rjc-row-actions">
                            <a href="{{ route('claims.show', $claim) }}" title="View"><i class="fa-regular fa-eye"></i></a>
                            @include('pages.claims.partials.claim-actions', ['claim' => $claim])
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="text-center">No rejected claims found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="rjc-table-footer">
    <span class="showing">Showing {{ $claims->firstItem() ?? 0 }} to {{ $claims->lastItem() ?? 0 }} of {{ number_format($claims->total()) }} results</span>
    <div class="rjc-pagination">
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
