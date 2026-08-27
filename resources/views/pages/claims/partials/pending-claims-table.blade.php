@php
    $statusClass = static function ($status) {
        return match ($status) {
            'For Review' => 'review',
            'Awaiting Requirements' => 'awaiting',
            'Pending Authorization' => 'authorization',
            'Document Verification' => 'verification',
            default => 'review',
        };
    };
    $pendingDaysClass = static function ($days) {
        if ($days >= 8) return 'high';
        if ($days >= 4) return 'mid';
        return '';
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
    <table class="pc-table">
        <thead>
            <tr>
                <th>Claim No.</th>
                <th>Patient Name</th>
                <th>Insurance Provider</th>
                <th>Admission No.</th>
                <th>Date Filed</th>
                <th>Claim Type</th>
                <th>Amount Claimed</th>
                <th>Status</th>
                <th>Days Pending</th>
                <th>Next Action</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($claims as $claim)
                <tr data-claim="{{ $claim->claim_no }}">
                    <td><a href="{{ route('claims.show', $claim) }}" class="pc-claim-link">{{ $claim->claim_no }}</a></td>
                    <td>{{ $claim->patient->full_name }}</td>
                    <td>{{ $claim->insurance_provider }}</td>
                    <td>{{ $claim->admission->admission_no ?? '-' }}</td>
                    <td>{{ $claim->date_filed?->format('M d, Y') ?? '-' }}</td>
                    <td>{{ $claim->claim_type }}</td>
                    <td>&#8369;{{ number_format($claim->amount_claimed, 2) }}</td>
                    <td><span class="pc-status-pill {{ $statusClass($claim->status) }}">{{ $claim->status }}</span></td>
                    <td><span class="pc-days-pending {{ $pendingDaysClass($claim->days_pending) }}">{{ $claim->days_pending }} days</span></td>
                    <td>{{ $claim->next_action }}</td>
                    <td>
                        <div class="pc-row-actions">
                            <a href="{{ route('claims.show', $claim) }}" title="View"><i class="fa-regular fa-eye"></i></a>
                            @include('pages.claims.partials.claim-actions', ['claim' => $claim])
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="text-center">No pending claims found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="pc-table-footer">
    <span class="showing">Showing {{ $claims->firstItem() ?? 0 }} to {{ $claims->lastItem() ?? 0 }} of {{ number_format($claims->total()) }} results</span>
    <div class="pc-pagination">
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
