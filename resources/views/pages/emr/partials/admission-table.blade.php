{{-- Admission history table rows + pagination. Included by admission-history.blade.php
     and re-rendered standalone via AJAX for live search / instant pagination. --}}

@php
    $currentPage = $admissions->currentPage();
    $lastPage = $admissions->lastPage();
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
    <table class="table align-middle admission-table">
        <thead>
            <tr>
                <th>Admission ID</th>
                <th>Patient Name</th>
                <th>Admission Date</th>
                <th>Discharge Date</th>
                <th>Admission Type</th>
                <th>Diagnosis</th>
                <th>Length of Stay</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($admissions as $admission)
                @php
                    $p = $admission->patient;
                    $init = $p ? collect(explode(' ', $p->full_name))->take(2)->map(fn($w)=>strtoupper(mb_substr($w,0,1)))->implode('') : '--';
                    $bill = $billStatusFor($admission);
                    $roomBed = ($admission->room ?: '—') . ' / ' . ($admission->bed ?: '—');
                    if (! $admission->room && ! $admission->bed) {
                        $roomBed = '--';
                    }
                @endphp
                <tr class="admission-row" data-admission-no="{{ $admission->admission_no }}" data-patient-id="{{ $admission->patient_id }}" data-patient-name="{{ $p->full_name ?? '' }}" data-patient-no="{{ $p->patient_no ?? '' }}" data-age="{{ $p->age ?? '' }}" data-gender="{{ $p->gender ?? '' }}" data-status="{{ $admission->status }}" data-admission-date="{{ $admission->admission_date ? $admission->admission_date->format('M d, Y') : '—' }}" data-discharge-date="{{ $admission->discharge_date ? $admission->discharge_date->format('M d, Y') : '—' }}" data-admission-type="{{ $admission->admission_type }}" data-diagnosis="{{ $admission->diagnosis }}" data-room="{{ $admission->room }}" data-bed="{{ $admission->bed }}" data-room-bed="{{ $roomBed }}" data-bill-status="{{ $bill['label'] }}" data-bill-class="{{ $bill['class'] }}" data-physician="{{ $admission->attending_physician }}" data-initials="{{ $init }}">
                    <td>{{ $admission->admission_no }}</td>
                    <td>{{ $admission->patient->full_name }}</td>
                    <td>{{ $admission->admission_date ? $admission->admission_date->format('M d, Y') : '-' }}</td>
                    <td>{{ $admission->discharge_date ? $admission->discharge_date->format('M d, Y') : '-' }}</td>
                    <td><span class="type-badge {{ Str::lower($admission->admission_type) }}">{{ $admission->admission_type }}</span></td>
                    <td>{{ $admission->diagnosis }}</td>
                    <td>
                        @if (($los = $admission->lengthOfStayDays()) !== null)
                            {{ $los }} days
                        @else
                            Ongoing
                        @endif
                    </td>
                    <td><span class="status {{ Str::lower($admission->status) }}">{{ $admission->status }}</span></td>
                    <td class="row-actions-cell">
                        <div class="row-actions">
                        <button type="button" title="View Patient Records" onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $admission->patient_id]) }}'"><i class="fa-regular fa-eye"></i></button>
                        <div class="dropdown">
                            <button type="button" class="row-more-btn" data-bs-toggle="dropdown" aria-expanded="false" title="More actions"><i class="fa-solid fa-ellipsis"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><button type="button" class="dropdown-item" onclick="window.location.href='{{ route('emr.patient-records', ['patient' => $admission->patient_id]) }}'"><i class="fa-regular fa-eye"></i> View Patient Records</button></li>
                                <li><button type="button" class="dropdown-item" data-no-global-action onclick="window.location.href='{{ route('emr.medical-history', ['patient' => $admission->patient_id]) }}'"><i class="fa-solid fa-notes-medical"></i> Medical History</button></li>
                            </ul>
                        </div>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center">No admission records found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="table-pagination">
    <p>Showing {{ $admissions->firstItem() ?? 0 }} to {{ $admissions->lastItem() ?? 0 }} of {{ number_format($admissions->total()) }} entries</p>
    <div class="pagination-controls">
        <button type="button" class="page-btn {{ $admissions->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $admissions->onFirstPage() ? 'disabled' : '' }}>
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

        <button type="button" class="page-btn {{ $admissions->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $admissions->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>
</div>