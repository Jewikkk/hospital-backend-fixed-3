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
                @php
                    $lp = $labRequest->patient;
                    $lpInit = $lp ? collect(explode(' ', $lp->full_name))->take(2)->map(fn($w)=>strtoupper(mb_substr($w,0,1)))->implode('') : 'P';
                @endphp
                <tr class="lab-row" data-request-id="{{ $labRequest->id }}" data-request-no="{{ $labRequest->request_no }}" data-patient-id="{{ $lp->id ?? '' }}" data-patient-name="{{ $lp->full_name ?? '' }}" data-patient-no="{{ $lp->patient_no ?? '' }}" data-gender="{{ $lp->gender ?? '' }}" data-age="{{ $lp->age ?? '' }}" data-blood-type="{{ $lp->blood_type ?? '' }}" data-test-type="{{ $labRequest->test_type }}" data-department="{{ $labRequest->department }}" data-requested-by="{{ $labRequest->requested_by }}" data-priority="{{ $labRequest->priority }}" data-status="{{ $labRequest->status }}" data-date="{{ $labRequest->date_requested ? $labRequest->date_requested->format('M d, Y h:i A') : '-' }}">
                    <td><a href="{{ route('emr.laboratory-results.show', $labRequest) }}" class="lab-req-link" onclick="try{localStorage.setItem('emr_last_patient_id','{{ $lp->id ?? '' }}');}catch(e){}">{{ $labRequest->request_no }}</a></td>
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
