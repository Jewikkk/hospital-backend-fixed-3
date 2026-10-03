@php
    $dcStatusClass = static function ($status) {
        return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
    };

    $currentPage = $clearances->currentPage();
    $lastPage = $clearances->lastPage();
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
    <table class="dc-table">
        <thead>
            <tr>
                <th>Patient</th>
                <th>Admission No.</th>
                <th>Room / Bed</th>
                <th>Attending Physician</th>
                <th>Discharge Date</th>
                <th>Clearance Progress</th>
                <th>Status</th>
                <th>Last Updated</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($clearances as $clearance)
                <tr data-clearance-id="{{ $clearance->id }}" data-patient="{{ $clearance->patient->patient_no ?? '' }}" class="{{ (int) ($selectedClearanceId ?? 0) === (int) $clearance->id ? 'selected' : '' }}">
                    <td>
                        <div class="dc-patient-cell">
                            <img src="https://i.pravatar.cc/48?u={{ $clearance->patient_id }}" alt="{{ $clearance->patient->full_name }}">
                            <div>
                                <div class="name">{{ $clearance->patient->full_name }}</div>
                                <div class="id">ID: {{ $clearance->patient->patient_no ?? '-' }}</div>
                            </div>
                        </div>
                    </td>
                    <td>{{ $clearance->admission->admission_no ?? '-' }}</td>
                    <td>{{ $clearance->room ?: '—' }}{{ $clearance->bed ? ' / '.$clearance->bed : '' }}</td>
                    <td>{{ $clearance->attending_physician ?: '—' }}</td>
                    <td>{{ $clearance->discharge_date?->format('M d, Y') ?? '—' }}</td>
                    <td class="dc-progress-cell">
                        <div class="pct">{{ $clearance->progress }}%</div>
                        <div class="dc-progress-track"><span class="dc-progress-fill" style="width:{{ $clearance->progress }}%;"></span></div>
                    </td>
                    <td><span class="dc-status-pill {{ $dcStatusClass($clearance->status) }}">{{ $clearance->status }}</span>@if (($balanceSettled[$clearance->patient_id]['settled'] ?? false) && $clearance->status !== 'Ready for Discharge')<br><span class="dc-check-status cleared" title="Nothing outstanding on this patient's account, insurance included. Clearance itself stays manual."><i class="fa-solid fa-circle-check"></i> Balance settled — ready to clear</span>@elseif (($balanceSettled[$clearance->patient_id]['draft'] ?? null) && $clearance->status !== 'Ready for Discharge')<br><span class="dc-check-status pending" title="A draft bill is waiting on review. A draft is not receivable and does not block discharge."><i class="fa-solid fa-file-pen"></i> Draft bill awaiting review</span>@endif</td>
                    <td>{{ $clearance->last_updated?->format('M d, Y') ?? '-' }}<br><span class="dc-cell-sub">{{ $clearance->last_updated?->format('h:i A') ?? '' }}</span></td>
                    <td>
                        <div class="dc-row-actions">
                            @canEdit('billing')
                                @if ($clearance->status !== 'Ready for Discharge')
                                    <form action="{{ route('billing.discharge-clearance.finalize', $clearance) }}" method="POST" style="display:inline;">
                        @include('partials.idem-key')
                                        @csrf
                                        <button type="submit" title="Finalize Discharge" class="btn btn-sm btn-outline-success" data-no-global-action onclick="return confirm(@js('Finalize discharge for '.$clearance->patient->full_name.'?'))"><i class="fa-solid fa-circle-check"></i></button>
                                    </form>
                                @endif
                            @endcanEdit
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center">No discharge clearances found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="dc-table-footer">
    <span class="showing">Showing {{ $clearances->firstItem() ?? 0 }} to {{ $clearances->lastItem() ?? 0 }} of {{ number_format($clearances->total()) }} results</span>
    <div class="dc-pagination">
        <button type="button" class="{{ $clearances->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $clearances->onFirstPage() ? 'disabled' : '' }}>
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

        <button type="button" class="{{ $clearances->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $clearances->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>
</div>
