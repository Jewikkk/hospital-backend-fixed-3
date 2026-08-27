{{-- Laboratory results table rows + pagination. Included by laboratory-results.blade.php and re-rendered standalone via AJAX for live search / instant pagination. --}}

@php
    $currentPage = $requests->currentPage();
    $lastPage = $requests->lastPage();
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

    $labStatus = static function ($status) {
        return match (Str::lower($status)) {
            'processing' => 'processing',
            'pending' => 'pending',
            'released', 'completed' => 'released',
            'cancelled' => 'cancelled',
            default => Str::slug($status),
        };
    };
@endphp

<div class="table-responsive lab-table-wrap">
    <table class="table lab-table align-middle">
        <thead>
            <tr>
                <th>Request ID</th>
                <th>Patient Name</th>
                <th>Test Type</th>
                <th>Department</th>
                <th>Requested By</th>
                <th>Priority</th>
                <th>Status</th>
                <th>Date Requested</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($requests as $labRequest)
                <tr>
                    <td><a href="{{ route('emr.laboratory-results.show', $labRequest) }}" class="lab-req-link">{{ $labRequest->request_no }}</a></td>
                    <td>{{ $labRequest->patient->full_name }}</td>
                    <td>{{ $labRequest->test_type }}</td>
                    <td>{{ $labRequest->department }}</td>
                    <td>{{ $labRequest->requested_by }}</td>
                    <td><span class="badge-priority {{ Str::lower($labRequest->priority) }}">{{ $labRequest->priority }}</span></td>
                    <td><span class="badge-status {{ $labStatus($labRequest->status) }}">{{ $labRequest->status }}</span></td>
                    <td>{{ $labRequest->date_requested ? $labRequest->date_requested->format('M d, Y h:i A') : '-' }}</td>
                    <td><a href="{{ route('emr.laboratory-results.show', $labRequest) }}" class="lab-action-btn"><i class="fa-regular fa-eye"></i></a></td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center">No laboratory requests found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="lab-table-footer">
    <span>Showing {{ $requests->firstItem() ?? 0 }} to {{ $requests->lastItem() ?? 0 }} of {{ number_format($requests->total()) }} results</span>
    <nav class="lab-pagination">
        <button type="button" class="page-btn {{ $requests->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $requests->onFirstPage() ? 'disabled' : '' }}>
            <i class="fa-solid fa-chevron-left"></i>
        </button>

        @foreach ($pageNumbers as $pageNumber)
            @if ($pageNumber === '...')
                <span class="page-dots">...</span>
            @else
                <button type="button" class="page-btn {{ $pageNumber === $currentPage ? 'active' : '' }}" data-page="{{ $pageNumber }}">
                    {{ $pageNumber }}
                </button>
            @endif
        @endforeach

        <button type="button" class="page-btn {{ $requests->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $requests->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </nav>
</div>
