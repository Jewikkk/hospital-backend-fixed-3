@php
    $rxStatusClass = static function ($status) {
        return match ($status) {
            'Dispensed' => 'released',
            'Pending Review' => 'pending-review',
            'Pending' => 'pending',
            'Cancelled' => 'cancelled',
            default => Str::slug($status),
        };
    };

    $currentPage = $prescriptions->currentPage();
    $lastPage = $prescriptions->lastPage();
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

<div class="table-responsive lab-table-wrap">
    <table class="table lab-table align-middle">
        <thead>
            <tr>
                <th>RX ID</th>
                <th>Patient Name</th>
                <th>Age / Gender</th>
                <th>Prescribed By</th>
                <th>Date</th>
                <th>Status</th>
                <th>Priority</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($prescriptions as $prescription)
                @php
                    $pp = $prescription->patient;
                @endphp
                <tr class="rx-row {{ $loop->first ? 'active' : '' }}" data-prescription-id="{{ $prescription->id }}" data-rx-no="{{ $prescription->rx_no }}" data-patient-id="{{ $pp->id ?? '' }}" data-patient-name="{{ $pp->full_name ?? '' }}" data-patient-no="{{ $pp->patient_no ?? '' }}" data-gender="{{ $pp->gender ?? '' }}" data-age="{{ $pp->age ?? '' }}" data-prescribed-by="{{ $prescription->prescribed_by }}" data-date="{{ $prescription->date_prescribed ? $prescription->date_prescribed->format('M d, Y') : '-' }}" data-status="{{ $prescription->status }}" data-priority="{{ $prescription->priority }}" data-items-count="{{ $prescription->items->count() }}">
                    <td><a href="{{ route('emr.prescriptions.show', $prescription) }}" class="lab-req-link" onclick="try{localStorage.setItem('emr_last_patient_id','{{ $pp->id ?? '' }}');}catch(e){}">{{ $prescription->rx_no }}</a></td>
                    <td>{{ $prescription->patient->full_name }}</td>
                    <td>{{ $prescription->patient->age }} / {{ $prescription->patient->gender }}</td>
                    <td>{{ $prescription->prescribed_by }}</td>
                    <td>{{ $prescription->date_prescribed ? $prescription->date_prescribed->format('M d, Y') : '-' }}</td>
                    <td><span class="badge-status {{ $rxStatusClass($prescription->status) }}">{{ $prescription->status }}</span></td>
                    <td><span class="badge-priority {{ Str::lower($prescription->priority) }}">{{ $prescription->priority }}</span></td>
                    <td>
                        <a href="{{ route('emr.prescriptions.show', $prescription) }}" class="lab-action-btn"><i class="fa-regular fa-eye"></i></a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center">No prescriptions found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="lab-table-footer">
    <span>Showing {{ $prescriptions->firstItem() ?? 0 }} to {{ $prescriptions->lastItem() ?? 0 }} of {{ number_format($prescriptions->total()) }} results</span>
    <nav class="lab-pagination">
        <button type="button" class="page-btn {{ $prescriptions->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $prescriptions->onFirstPage() ? 'disabled' : '' }}>
            <i class="fa-solid fa-chevron-left"></i>
        </button>

        @foreach ($pageNumbers as $pageNumber)
            @if ($pageNumber === '...')
                <span class="page-ellipsis">&hellip;</span>
            @else
                <button type="button" class="page-btn {{ $pageNumber === $currentPage ? 'active' : '' }}" data-page="{{ $pageNumber }}">
                    {{ $pageNumber }}
                </button>
            @endif
        @endforeach

        <button type="button" class="page-btn {{ $prescriptions->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $prescriptions->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </nav>
</div>
