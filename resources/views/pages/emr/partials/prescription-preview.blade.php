{{-- Prescription preview card. Rendered server-side on first paint and on
     every AJAX filter/page/selection change so the card, its medications and
     its "View Full" link can never describe two different prescriptions. --}}
<div class="analytics-card h-100 lab-preview-card printable" id="rx-preview-card">

    <div class="analytics-header">
        <h4><i class="fa-regular fa-clipboard rx-header-icon"></i> Prescription Details</h4>
        <a href="{{ $previewPrescription ? route('emr.prescriptions.show', $previewPrescription) : '#' }}" class="card-link-more small-link" id="rx-preview-view-full" style="{{ $previewPrescription ? '' : 'display:none;' }}">View Full</a>
    </div>

    @if($previewPrescription)
        @php
            $previewPatient = $previewPrescription->patient;
            $rxStatusClass = static function ($status) {
                return match ($status) {
                    'Dispensed' => 'released',
                    'Pending Review' => 'pending-review',
                    'Pending' => 'pending',
                    'Cancelled' => 'cancelled',
                    default => Str::slug($status),
                };
            };
        @endphp
        <div class="lab-preview-patient" id="rx-preview-patient-block">
            <img id="rx-preview-avatar" src="https://ui-avatars.com/api/?name={{ urlencode($previewPatient->full_name ?? 'Patient') }}&background=0AA66A&color=fff" alt="Patient">
            <div>
                <h5 id="rx-preview-patient-name">{{ $previewPatient->full_name ?? '—' }} <span class="badge-gender {{ Str::lower($previewPatient->gender ?? '') }}" id="rx-preview-gender">{{ $previewPatient->gender ?? '—' }}</span></h5>
                <p>ID: <span id="rx-preview-patient-no">{{ $previewPatient->patient_no ?? '—' }}</span> &nbsp; Age: <span id="rx-preview-age">{{ $previewPatient->age ?? '—' }}</span> years</p>
                <p>Admission No.: <span id="rx-preview-admission-no">{{ $previewAdmission->admission_no ?? '—' }}</span></p>
                <p>Attending Physician: <span id="rx-preview-physician">{{ $previewAdmission->attending_physician ?? $previewPrescription->prescribed_by ?? '—' }}</span></p>
            </div>
        </div>

        <div class="lab-preview-test-header">
            <div>
                <h6><span id="rx-preview-rx-no">{{ $previewPrescription->rx_no }}</span> <small style="font-weight:400;color:var(--text-light);" id="rx-preview-priority">{{ $previewPrescription->priority }}</small></h6>
            </div>
            <span class="badge-status {{ $rxStatusClass($previewPrescription->status) }}" id="rx-preview-status">{{ $previewPrescription->status }}</span>
        </div>

        <div class="lab-preview-meta rx-meta-grid">
            <span>Date: <span id="rx-preview-date">{{ $previewPrescription->date_prescribed ? $previewPrescription->date_prescribed->format('M d, Y') : '—' }}</span></span>
            <span>Prescribed By: <span id="rx-preview-prescribed-by">{{ $previewPrescription->prescribed_by ?? '—' }}</span></span>
        </div>

        <p class="lab-section-label">Medications (<span id="rx-preview-items-count">{{ $previewPrescription->items->count() }}</span>)</p>

        <div class="table-responsive lab-result-table-wrap">
            <table class="table lab-result-table rx-med-table">
                <thead>
                    <tr>
                        <th>Medication</th>
                        <th>Dose</th>
                        <th>Route</th>
                        <th>Frequency</th>
                        <th>Duration</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($previewPrescription->items as $item)
                        <tr>
                            <td>{{ $item->medication }}</td>
                            <td>{{ $item->dosage }}</td>
                            <td>{{ $item->route ?? '—' }}</td>
                            <td>{{ $item->frequency ?? '—' }}</td>
                            <td>{{ $item->duration ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center">No medications ({{ $previewPrescription->status }})</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- There is no instructions/notes column on prescriptions and no
             pharmacy record. This block previously printed fixed clinical
             prose ("take as prescribed...", "dispensed at Main Pharmacy") for
             every patient. Report only what the record holds. --}}
        <p class="lab-section-label">Order Summary</p>
        <div class="lab-notes-box">
            Status: {{ $previewPrescription->status }}
            @if ($previewPrescription->prescribed_by)
                &nbsp;&bull;&nbsp; Prescribed by {{ $previewPrescription->prescribed_by }}
            @endif
            <small style="display:block;margin-top:8px;color:var(--text-light);">Priority: {{ $previewPrescription->priority }} • {{ $previewPrescription->items->count() }} item(s) • {{ $previewPrescription->date_prescribed?->format('M d, Y') ?? '—' }}</small>
        </div>

        <div class="lab-preview-actions no-print">
            <a href="{{ route('emr.prescriptions.show', $previewPrescription) }}" class="btn-lab-secondary"><i class="fa-regular fa-eye"></i> View Detail</a>
            <button class="btn-lab-secondary" data-print-target="#rx-preview-card" data-print-title="PRESCRIPTION ORDER"><i class="fa-solid fa-print"></i> Print</button>
        </div>
    @else
        <div style="padding:32px;text-align:center;color:var(--text-light);">
            <i class="fa-solid fa-prescription-bottle-medical" style="font-size:28px;margin-bottom:12px;display:block;"></i>
            <p>No prescription to preview. Create a prescription or adjust filters.</p>
            @canEdit('emr')
                <button class="btn-primary-pill mt-3" data-bs-toggle="modal" data-bs-target="#addPrescriptionModal"><i class="fa-solid fa-plus"></i> New Prescription</button>
            @endcanEdit
        </div>
    @endif

</div>
