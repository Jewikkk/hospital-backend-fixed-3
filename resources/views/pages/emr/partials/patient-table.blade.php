{{-- Patient table rows + pagination. Included by patient-registry.blade.php and
     re-rendered standalone via AJAX for live search / instant pagination. --}}

@php
    $currentPage = $patients->currentPage();
    $lastPage = $patients->lastPage();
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
    <table class="table align-middle patient-table">
        <thead>
            <tr>
                <th>Patient ID</th>
                <th>Patient Name</th>
                <th>Age</th>
                <th>Gender</th>
                <th>Contact Number</th>
                <th>Status</th>
                <th>Source</th>
                <th>Last Visit</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($patients as $patient)
                <tr class="patient-row" data-patient-id="{{ $patient->id }}" data-full-name="{{ $patient->full_name }}" data-patient-no="{{ $patient->patient_no }}" data-status="{{ $patient->status }}" data-age="{{ $patient->age }}" data-gender="{{ $patient->gender }}" data-contact="@canEdit('emr'){{ $patient->contact_number }}@else{{ \App\Services\PiiMasker::maskPhone($patient->contact_number) }}@endcanEdit" data-email="@canEdit('emr'){{ $patient->email }}@else{{ \App\Services\PiiMasker::maskEmail($patient->email) }}@endcanEdit" data-address="@canEdit('emr'){{ $patient->full_address }}@else — @endcanEdit" data-blood-type="{{ $patient->blood_type ?? '-' }}" data-emergency="@canEdit('emr'){{ $patient->emergency_contact }}@else{{ $patient->emergency_contact ? \App\Services\PiiMasker::maskPhone($patient->emergency_contact) : '-' }}@endcanEdit" data-last-visit="{{ $patient->last_visit_at ? $patient->last_visit_at->format('M d, Y') : '-' }}" data-primary-care="{{ $patient->primary_care_program ?? '-' }}" data-insurance="{{ $patient->insuranceProvider?->name ?? 'Self-pay' }}" data-initials="{{ collect(explode(' ', $patient->full_name))->take(2)->map(fn($w)=>strtoupper(mb_substr($w,0,1)))->implode('') }}">
                    <td>{{ $patient->patient_no }}</td>
                    <td>{{ $patient->full_name }}</td>
                    <td>{{ $patient->age }}</td>
                    <td>{{ $patient->gender }}</td>
                    {{-- Read-only EMR roles see masked contact (data minimization). --}}
                    <td>@canEdit('emr'){{ $patient->contact_number }}@else{{ \App\Services\PiiMasker::maskPhone($patient->contact_number) }}@endcanEdit</td>
                    <td><span class="status {{ Str::lower($patient->status) }}">{{ $patient->status }}</span></td>
                    <td>
                        @if (($emrsEncounterCounts ?? collect())->get($patient->id))
                            <span class="status emrs" title="Encounters received from PatientCare / EMRS">
                                <i class="fa-solid fa-link"></i> EMRS ({{ $emrsEncounterCounts->get($patient->id) }})
                            </span>
                        @else
                            <span class="text-muted">Local</span>
                        @endif
                    </td>
                    <td>{{ $patient->last_visit_at ? $patient->last_visit_at->format('M d, Y') : '-' }}</td>
                    <td class="row-actions-cell">
                        <div class="row-actions">
                        <button type="button" title="View Records" onclick="try{localStorage.setItem('emr_last_patient_id','{{ $patient->id }}');sessionStorage.setItem('emr_last_patient_id','{{ $patient->id }}');}catch(e){} window.location.href='{{ route('emr.patient-records', ['patient' => $patient->id]) }}'"><i class="fa-regular fa-eye"></i></button>
                        @canEdit('emr')
                            <button type="button" title="Edit" data-bs-toggle="modal" data-bs-target="#editPatientModal-{{ $patient->id }}"><i class="fa-regular fa-pen-to-square"></i></button>
                        @endcanEdit
                        <div class="dropdown">
                            <button type="button" class="row-more-btn" data-bs-toggle="dropdown" aria-expanded="false" title="More actions"><i class="fa-solid fa-ellipsis"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><button type="button" class="dropdown-item" onclick="try{localStorage.setItem('emr_last_patient_id','{{ $patient->id }}');sessionStorage.setItem('emr_last_patient_id','{{ $patient->id }}');}catch(e){} window.location.href='{{ route('emr.patient-records', ['patient' => $patient->id]) }}'"><i class="fa-regular fa-eye"></i> View Patient Records</button></li>
                                <li><a class="dropdown-item" href="{{ route('emr.patients.summary', ['patient' => $patient->id]) }}"><i class="fa-solid fa-layer-group"></i> Centralized Patient Summary</a></li>
                                @canEdit('emr')
                                    <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#editPatientModal-{{ $patient->id }}"><i class="fa-regular fa-pen-to-square"></i> Edit Patient</button></li>
                                    <li><button type="button" class="dropdown-item admit-patient-btn" data-patient-id="{{ $patient->id }}" data-patient-name="{{ $patient->full_name }}" data-patient-no="{{ $patient->patient_no }}"><i class="fa-solid fa-bed-pulse"></i> Admit Patient</button></li>
                                @endcanEdit
                                <li><button type="button" class="dropdown-item" data-no-global-action onclick="try{localStorage.setItem('emr_last_patient_id','{{ $patient->id }}');sessionStorage.setItem('emr_last_patient_id','{{ $patient->id }}');}catch(e){} window.location.href='{{ route('emr.medical-history', ['patient' => $patient->id]) }}'"><i class="fa-solid fa-notes-medical"></i> Medical History</button></li>
                                @canEdit('emr')
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <button type="button" class="dropdown-item archive-patient-btn"
                                                data-no-global-action
                                                data-archive-url="{{ route('emr.patients.archive', $patient) }}"
                                                data-patient-name="{{ $patient->full_name }}"
                                                data-patient-no="{{ $patient->patient_no }}"><i class="fa-solid fa-box-archive"></i> Archive Patient</button>
                                    </li>
                                @endcanEdit
                            </ul>
                        </div>
                        </div>
                    </td>
                </tr>

                <!-- Edit Patient Modal (one per row, pre-filled) -->
                @canEdit('emr')
                    <div class="modal fade" id="editPatientModal-{{ $patient->id }}" tabindex="-1" aria-hidden="true">
                    {{-- Includes the shared field block; scrolling is left to Bootstrap's .modal. --}}
                    <div class="modal-dialog patient-form-dialog">
                        <div class="modal-content">
                            <form action="{{ route('emr.patients.update', $patient) }}" method="POST">
                                @csrf
                                @method('PUT')
                                <div class="modal-header">
                                    <h5 class="modal-title">Edit Patient — {{ $patient->full_name }}</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    @include('pages.emr.partials.patient-form-fields', ['patient' => $patient])
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">Save Changes</button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endcanEdit
                </div>
            @empty
                <tr>
                    <td colspan="9" class="text-center">No patients found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>

<div class="table-pagination">
    <p>Showing {{ $patients->firstItem() ?? 0 }} to {{ $patients->lastItem() ?? 0 }} of {{ number_format($patients->total()) }} entries</p>
    <div class="pagination-controls">
        <button type="button" class="page-btn {{ $patients->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}"
            {{ $patients->onFirstPage() ? 'disabled' : '' }}>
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

        <button type="button" class="page-btn {{ $patients->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}"
            {{ $patients->hasMorePages() ? '' : 'disabled' }}>
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>
</div>