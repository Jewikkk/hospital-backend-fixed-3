@extends('layouts.app')

@section('title', 'Prescriptions')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/prescriptions.css') }}">
@endpush

@section('content')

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
    @endphp

    <div class="page-header-row no-print">
        <div>
            <h1 class="page-title">Electronic Medical Records <span class="page-title-sep">/</span> Prescriptions</h1>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Prescriptions</span>
            </p>
        </div>

        <div class="page-header-actions">
            @canEdit('emr')
                <button class="btn-primary-pill" data-bs-toggle="modal" data-bs-target="#addPrescriptionModal">
                    <i class="fa-solid fa-plus"></i>
                    New Prescription
                </button>
            @endcanEdit
        </div>
    </div>

    <div class="row g-4 mb-4 no-print">

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-clipboard-list"></i></div>
                <p class="stat-label">Prescriptions Today</p>
                </div>
                <h2 class="stat-value">{{ $stats['total'] }}</h2>
                <p class="stat-delta"><i class="fa-solid fa-clipboard-list"></i> All prescriptions</p>
                <div class="mini-sparkline"><canvas id="rxTodaySparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
                <p class="stat-label">Pending Review</p>
                </div>
                <h2 class="stat-value">{{ $stats['pending_review'] }}</h2>
                <p class="stat-delta up orange-text"><i class="fa-solid fa-arrow-up"></i> Needs review</p>
                <div class="mini-sparkline"><canvas id="pendingReviewSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon blue"><i class="fa-solid fa-circle-check"></i></div>
                <p class="stat-label">Dispensed Today</p>
                </div>
                <h2 class="stat-value">{{ $stats['dispensed_today'] }}</h2>
                <p class="stat-delta"><i class="fa-solid fa-circle-check"></i> Dispensed today</p>
                <div class="mini-sparkline"><canvas id="dispensedSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-pills"></i></div>
                <p class="stat-label">Active Medications</p>
                </div>
                <h2 class="stat-value">{{ $stats['pending'] }}</h2>
                <p class="stat-delta"><i class="fa-solid fa-hourglass-half"></i> Pending prescriptions</p>
                <div class="mini-sparkline"><canvas id="activeMedsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <p class="stat-label">Allergy Alerts</p>
                </div>
                <h2 class="stat-value text-danger">{{ $stats['cancelled'] }}</h2>
                <p class="stat-delta danger-text"><i class="fa-solid fa-triangle-exclamation"></i> Cancelled</p>
                <div class="mini-sparkline"><canvas id="allergyAlertsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon teal"><i class="fa-regular fa-clock"></i></div>
                <p class="stat-label">Avg. Turnaround Time</p>
                </div>
                <h2 class="stat-value">{{ $avgTurnaroundMinutes }} mins</h2>
                <p class="stat-delta"><i class="fa-regular fa-clock"></i> Raised to dispensed (proxy)</p>
                <div class="mini-sparkline"><canvas id="rxTurnaroundSparkline"></canvas></div>
            </div>
        </div>

    </div>

    <form class="lab-filter-card mb-4 no-print" method="GET" action="{{ route('emr.prescriptions') }}" id="rxListFilters">

        <div class="row g-3">

            <div class="col-xl-3 col-lg-4 col-md-6">
                <label class="lab-filter-label">Search Patient</label>
                <div class="lab-search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" placeholder="Search name, ID, or RX number..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Status</label>
                <select class="lab-filter-field" name="status">
                    <option value="">All Status</option>
                    <option value="Pending" {{ request('status') === 'Pending' ? 'selected' : '' }}>Pending</option>
                    <option value="Pending Review" {{ request('status') === 'Pending Review' ? 'selected' : '' }}>Pending Review</option>
                    <option value="Dispensed" {{ request('status') === 'Dispensed' ? 'selected' : '' }}>Dispensed</option>
                    <option value="Cancelled" {{ request('status') === 'Cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Priority</label>
                <select class="lab-filter-field" name="priority">
                    <option value="">All Priorities</option>
                    <option value="Routine" {{ request('priority') === 'Routine' ? 'selected' : '' }}>Routine</option>
                    <option value="High" {{ request('priority') === 'High' ? 'selected' : '' }}>High</option>
                </select>
            </div>

            <div class="col-xl-5 col-lg-12 lab-filter-actions">
                <button type="submit" class="btn-lab-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <a href="{{ route('emr.prescriptions') }}" class="btn-lab-reset"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            </div>

        </div>

    </form>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-8 no-print">

            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4><i class="fa-regular fa-clipboard rx-header-icon"></i> Prescription List</h4>
                    <div class="rx-header-actions">
                        <select class="analytics-filter">
                            <option>This Week</option>
                            <option>Last Week</option>
                            <option>This Month</option>
                        </select>
                    </div>
                </div>

                <div class="table-responsive lab-table-wrap" id="rxTableWrap">
                    @include('pages.emr.partials.prescription-table')
                </div>

            </div>

        </div>

        <div class="col-xl-4">

            <div class="analytics-card h-100 lab-preview-card printable" id="rx-preview-card">

                <div class="analytics-header">
                    <h4><i class="fa-regular fa-clipboard rx-header-icon"></i> Prescription Details</h4>
                    <a href="{{ $previewPrescription ? route('emr.prescriptions.show', $previewPrescription) : '#' }}" class="card-link-more small-link" id="rx-preview-view-full" style="{{ $previewPrescription ? '' : 'display:none;' }}">View Full</a>
                </div>

                @if($previewPrescription)
                    @php
                        $previewPatient = $previewPrescription->patient;
                        $previewAdmission = $previewPatient ? \App\Models\Admission::where('patient_id', $previewPatient->id)->orderByDesc('admission_date')->first() : null;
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
                        <span>Date: <span id="rx-preview-date">{{ $previewPrescription->date_prescribed ? $previewPrescription->date_prescribed->format('M d, Y') : '-' }}</span></span>
                        <span>Prescribed By: <span id="rx-preview-prescribed-by">{{ $previewPrescription->prescribed_by ?? '—' }}</span></span>
                        <span>Pharmacy: Main Pharmacy</span>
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

                    <p class="lab-section-label">Instructions to Patient</p>
                    <div class="lab-notes-box">
                        @if($previewPrescription->status === 'Dispensed')
                            Take as prescribed. Complete the full course. Return for follow-up as advised by {{ $previewPrescription->prescribed_by ?? 'your physician' }}.
                        @elseif($previewPrescription->status === 'Pending Review')
                            Prescription is pending review by pharmacy. Please wait for confirmation before dispensing.
                        @elseif($previewPrescription->status === 'Cancelled')
                            This prescription has been cancelled. Consult your physician for alternative.
                        @else
                            Follow dosage and frequency as listed. Contact your physician if you experience side effects.
                        @endif
                        <small style="display:block;margin-top:8px;color:var(--text-light);">Priority: {{ $previewPrescription->priority }} • {{ $previewPrescription->items->count() }} item(s) • {{ $previewPrescription->date_prescribed->format('M d, Y') }}</small>
                    </div>

                    <p class="lab-section-label">Notes</p>
                    <div class="lab-notes-box">
                        @if($previewPrescription->status === 'Dispensed')
                            Dispensed at Main Pharmacy. Patient counselled on proper use.
                        @else
                            Status: {{ $previewPrescription->status }}. Awaiting next step (review/dispensing).
                        @endif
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

        </div>

    </div>

    <div class="analytics-card mb-4 no-print">
        <div class="analytics-header">
                    <h4>Recent Prescription Activities</h4>
                    @if (auth()->user()->canAccessModule('admin'))
                        <a href="{{ route('admin.activity-logs') }}" class="card-link-more small-link">View All Activities</a>
                    @endif
        </div>

        <div class="lab-activity-strip">

            <div class="lab-activity-item">
                <div class="activity-icon blue-soft"><i class="fa-solid fa-clipboard-check"></i></div>
                <div class="activity-text">
                    <h6>Prescription Dispensed</h6>
                    <p>Juan Dela Cruz</p>
                    <span class="activity-time">10 mins ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon blue-soft"><i class="fa-regular fa-clipboard"></i></div>
                <div class="activity-text">
                    <h6>Prescription Created</h6>
                    <p>Maria Reyes</p>
                    <span class="activity-time">25 mins ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon orange-soft"><i class="fa-solid fa-hourglass-half"></i></div>
                <div class="activity-text">
                    <h6>Pending Review</h6>
                    <p>Pedro Gomez</p>
                    <span class="activity-time">35 mins ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon red-soft"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <div class="activity-text">
                    <h6>Allergy Alert Triggered</h6>
                    <p>Liza Garcia</p>
                    <span class="activity-time">48 mins ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon purple-soft"><i class="fa-solid fa-pen-to-square"></i></div>
                <div class="activity-text">
                    <h6>Medication Updated</h6>
                    <p>Michael Tan</p>
                    <span class="activity-time">1 hour ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon green-soft"><i class="fa-solid fa-circle-check"></i></div>
                <div class="activity-text">
                    <h6>Prescription Completed</h6>
                    <p>Ana Lopez</p>
                    <span class="activity-time">2 hours ago</span>
                </div>
            </div>

        </div>
    </div>

    @canEdit('emr')
        <div class="modal fade" id="addPrescriptionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content" style="border-radius:16px;border:none;">
                <form action="{{ route('emr.prescriptions.store') }}" method="POST" id="prescriptionForm">
                    @csrf
                    <div class="modal-header" style="border-bottom:1px solid var(--border-lighter);">
                        <h5 class="modal-title" style="font-weight:700;">New Prescription</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="lab-filter-label">Patient <span class="text-danger">*</span></label>
                                <select name="patient_id" class="lab-filter-field" required>
                                    <option value="">Select patient...</option>
                                    @if(isset($patients))
                                        @foreach ($patients as $p)
                                            <option value="{{ $p->id }}">{{ $p->full_name }} ({{ $p->patient_no }})</option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="lab-filter-label">Prescribed By</label>
                                <input type="text" name="prescribed_by" class="lab-filter-field" placeholder="e.g. Dr. Santos">
                            </div>
                            <div class="col-md-4">
                                <label class="lab-filter-label">Date Prescribed <span class="text-danger">*</span></label>
                                <input type="date" name="date_prescribed" class="lab-filter-field" value="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="lab-filter-label">Priority</label>
                                <select name="priority" class="lab-filter-field">
                                    <option value="Routine">Routine</option>
                                    <option value="High">High</option>
                                </select>
                            </div>
                        </div>

                        <h6 class="mb-3">Medications</h6>
                        <div id="medicationRows">
                            <div class="row g-2 mb-2 medication-row">
                                <div class="col-md-3">
                                    <input type="text" name="items[0][medication]" class="lab-filter-field" placeholder="Medication" required>
                                </div>
                                <div class="col-md-2">
                                    <input type="text" name="items[0][dosage]" class="lab-filter-field" placeholder="Dosage" required>
                                </div>
                                <div class="col-md-2">
                                    <input type="text" name="items[0][route]" class="lab-filter-field" placeholder="Route">
                                </div>
                                <div class="col-md-2">
                                    <input type="text" name="items[0][frequency]" class="lab-filter-field" placeholder="Frequency">
                                </div>
                                <div class="col-md-2">
                                    <input type="text" name="items[0][duration]" class="lab-filter-field" placeholder="Duration">
                                </div>
                                <div class="col-md-1">
                                    <button type="button" class="btn-lab-reset remove-med-row" style="padding:6px 10px;font-size:12px;" title="Remove"><i class="fa-solid fa-xmark"></i></button>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn-lab-secondary mt-2" style="padding:6px 14px;font-size:12px;" id="addMedRow">
                            <i class="fa-solid fa-plus"></i> Add Medication
                        </button>
                    </div>
                    <div class="modal-footer" style="border-top:1px solid var(--border-lighter);">
                        <button type="button" class="btn-lab-secondary" style="padding:8px 16px;font-size:13px;" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-lab-primary" style="padding:8px 16px;font-size:13px;">Create Prescription</button>
                    </div>
                </form>
            </div>
        </div>
    @endcanEdit
    </div>

@endsection

@push('scripts')
    <script>window.rxChartData = @json($rxCharts);</script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/prescriptions.js') }}"></script>
    <script>
        (function () {
            var idx = 1;
            document.getElementById("addMedRow").addEventListener("click", function () {
                var container = document.getElementById("medicationRows");
                var row = document.createElement("div");
                row.className = "row g-2 mb-2 medication-row";
                row.innerHTML =
                    '<div class="col-md-3"><input type="text" name="items[' + idx + '][medication]" class="lab-filter-field" placeholder="Medication" required></div>' +
                    '<div class="col-md-2"><input type="text" name="items[' + idx + '][dosage]" class="lab-filter-field" placeholder="Dosage" required></div>' +
                    '<div class="col-md-2"><input type="text" name="items[' + idx + '][route]" class="lab-filter-field" placeholder="Route"></div>' +
                    '<div class="col-md-2"><input type="text" name="items[' + idx + '][frequency]" class="lab-filter-field" placeholder="Frequency"></div>' +
                    '<div class="col-md-2"><input type="text" name="items[' + idx + '][duration]" class="lab-filter-field" placeholder="Duration"></div>' +
                    '<div class="col-md-1"><button type="button" class="btn-lab-reset remove-med-row" style="padding:6px 10px;font-size:12px;" title="Remove"><i class="fa-solid fa-xmark"></i></button></div>';
                container.appendChild(row);
                idx++;
            });
            document.getElementById("medicationRows").addEventListener("click", function (e) {
                var btn = e.target.closest(".remove-med-row");
                if (btn) {
                    var rows = document.querySelectorAll(".medication-row");
                    if (rows.length > 1) {
                        btn.closest(".medication-row").remove();
                    }
                }
            });
        })();
    </script>
@endpush