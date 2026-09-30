{{-- Laboratory preview card.

     Rendered server-side and swapped in whole, the same contract
     prescriptions uses (partials/prescription-results.blade.php). The card
     previously patched 11 identity fields from data-* attributes and never
     re-rendered the results table, so clicking a row showed the new
     patient's name above the previous patient's results — and hardcoded the
     admission number to "-", erasing what the server had rendered.

     Expects: $previewLabRequest (with patient + results loaded, or null),
              $previewAdmission (or null). --}}

<div class="analytics-card h-100 lab-preview-card printable" id="lab-preview-card">

    <div class="analytics-header">
        <h4>Laboratory Result Preview</h4>
        <a href="{{ $previewLabRequest ? route('emr.laboratory-results.show', $previewLabRequest) : '#' }}" class="card-link-more small-link">View Full</a>
    </div>

    @if($previewLabRequest)
        @php
            $previewPatient = $previewLabRequest->patient;
            $abnormalCount = $previewLabRequest->results
                ->filter(fn($r) => in_array(Str::lower((string) $r->interpretation), ['high', 'low', 'abnormal']))->count();
            $criticalCount = $previewLabRequest->results
                ->filter(fn($r) => Str::lower((string) $r->interpretation) === 'critical')->count();
        @endphp

        <div class="lab-preview-patient">
            <img src="https://ui-avatars.com/api/?name={{ urlencode($previewPatient->full_name ?? 'Patient') }}&background=0AA66A&color=fff" alt="">
            <div>
                <h5>{{ $previewPatient->full_name ?? '—' }}</h5>
                <p>ID: {{ $previewPatient->patient_no ?? '—' }} <span class="badge-gender {{ Str::lower($previewPatient->gender ?? '') }}">{{ $previewPatient->gender ?? '—' }}</span> {{ $previewPatient->age ?? '—' }} years</p>
                <p>Blood Type: {{ $previewPatient->blood_type ?? '—' }} &nbsp; Admission No.: {{ $previewAdmission->admission_no ?? '—' }}</p>
                <p>Attending Physician: {{ $previewAdmission->attending_physician ?? $previewLabRequest->requested_by ?? '—' }}</p>
            </div>
        </div>

        <div class="lab-preview-test-header">
            <div>
                <h6>{{ $previewLabRequest->test_type }} <small style="font-weight:400;color:var(--text-light);">({{ $previewLabRequest->request_no }})</small></h6>
            </div>
            <span class="badge-status {{ Str::lower($previewLabRequest->status) }}">{{ $previewLabRequest->status }}</span>
        </div>

        <div class="lab-preview-meta">
            {{-- This is date_requested. Nothing records when a specimen was
                 collected, so the old "Specimen Date" label claimed a fact the
                 app has no column for. --}}
            <span>Requested: {{ $previewLabRequest->date_requested ? $previewLabRequest->date_requested->format('M d, Y h:i A') : '—' }}</span>
        </div>

        <div class="table-responsive lab-result-table-wrap">
            <table class="table lab-result-table">
                <thead>
                    <tr>
                        <th>Test Parameter</th>
                        <th>Result</th>
                        <th>Reference Range</th>
                        <th>Interpretation</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($previewLabRequest->results as $result)
                        <tr>
                            <td>{{ $result->parameter }}</td>
                            <td>{{ $result->result }}</td>
                            <td>{{ $result->reference_range }}</td>
                            <td class="{{ Str::lower($result->interpretation) }}">{{ $result->interpretation }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center">No results yet ({{ $previewLabRequest->status }})</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- The three Normal/Abnormal/Critical buttons were type="button" with
             no form, no route and no persistence, and the global action
             suppressor stopped the handler, so a click did nothing.

             The Doctor's Notes box and the sign-off block are gone: there is no
             notes column, and released_by / verified_by do not exist in the
             schema. The old block labelled the ordering doctor as "Medical
             Technologist" and the admission's attending physician as
             "Pathologist", and printed "Patient is in good condition" that no
             clinician had written. What remains reads from the recorded
             results rather than being composed at render time. --}}
        <p class="lab-section-label">Overall Summary</p>
        <div class="lab-notes-box">
            @if($previewLabRequest->results->isEmpty())
                No results recorded yet ({{ $previewLabRequest->status }}).
            @elseif($criticalCount > 0)
                {{ $criticalCount }} result{{ $criticalCount === 1 ? '' : 's' }} flagged Critical. Requires immediate clinical correlation.
            @elseif($abnormalCount > 0)
                {{ $abnormalCount }} of {{ $previewLabRequest->results->count() }} results fall outside their reference range. Correlate clinically and consider follow-up.
            @else
                All {{ $previewLabRequest->results->count() }} results are within their reference ranges.
            @endif
            <small style="display:block;margin-top:8px;color:var(--text-light);">Requested by {{ $previewLabRequest->requested_by ?? '—' }} • {{ $previewLabRequest->department ?? '—' }} • Priority: {{ $previewLabRequest->priority }}</small>
        </div>

        <div class="lab-preview-actions no-print">
            <a href="{{ route('emr.laboratory-results.show', $previewLabRequest) }}" class="btn-lab-secondary"><i class="fa-solid fa-eye"></i> View Detail</a>
            <button class="btn-lab-secondary" data-print-target="#lab-preview-card" data-print-title="LABORATORY RESULT REPORT"><i class="fa-solid fa-print"></i> Print Report</button>
        </div>
    @else
        <div style="padding:32px;text-align:center;color:var(--text-light);">
            <i class="fa-solid fa-flask" style="font-size:28px;margin-bottom:12px;display:block;"></i>
            <p>No laboratory request to preview. Create a request or adjust filters.</p>
            @canEdit('emr')
                <button class="btn-primary-pill mt-3" data-bs-toggle="modal" data-bs-target="#addLabRequestModal"><i class="fa-solid fa-plus"></i> New Lab Request</button>
            @endcanEdit
        </div>
    @endif

</div>