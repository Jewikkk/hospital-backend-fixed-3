@extends('layouts.app')

@section('title', 'Prescriptions')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/prescriptions.css') }}">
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
                <h2 class="stat-value">{{ $stats['today'] }}</h2>
                <p class="stat-delta"><i class="fa-solid fa-clipboard-list"></i> {{ number_format($stats['total']) }} all time</p>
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
                <p class="stat-label">Dispensed</p>
            </div>
            <h2 class="stat-value">{{ $stats['dispensed'] }}</h2>
            <p class="stat-delta"><i class="fa-solid fa-circle-check"></i> All time</p>
                <div class="mini-sparkline"><canvas id="dispensedSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-pills"></i></div>
                <p class="stat-label">Pending Prescriptions</p>
                </div>
                <h2 class="stat-value">{{ $stats['pending'] }}</h2>
                <p class="stat-delta"><i class="fa-solid fa-hourglass-half"></i> Awaiting dispensing</p>
                <div class="mini-sparkline"><canvas id="activeMedsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <p class="stat-label">Cancelled Prescriptions</p>
                </div>
                <h2 class="stat-value text-danger">{{ $stats['cancelled'] }}</h2>
                <p class="stat-delta danger-text"><i class="fa-solid fa-triangle-exclamation"></i> Cancelled orders</p>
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
                    <option value="Urgent" {{ request('priority') === 'Urgent' ? 'selected' : '' }}>Urgent</option>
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
                        <span class="text-muted" style="font-size:12px;">{{ $prescriptions->total() }} result(s)</span>
                    </div>
                </div>

                <div id="rxTableWrap">
                    @include('pages.emr.partials.prescription-table')
                </div>

            </div>

        </div>

        <div class="col-xl-4">

            <div id="rxPreviewSlot">
                @include('pages.emr.partials.prescription-preview', [
                    'previewPrescription' => $previewPrescription,
                    'previewAdmission' => $previewAdmission,
                ])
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

                @forelse ($recentRxActivity as $activity)
                    <div class="lab-activity-item">
                        <div class="activity-icon {{ $activity->status === 'Dispensed' ? 'green-soft' : ($activity->status === 'Cancelled' ? 'red-soft' : 'blue-soft') }}"><i class="fa-solid fa-prescription-bottle-medical"></i></div>
                        <div class="activity-text">
                            <h6>{{ $activity->rx_no }} — {{ $activity->status }}</h6>
                            <p>{{ $activity->patient->full_name ?? '—' }}</p>
                            <span class="activity-time">{{ $activity->updated_at ? $activity->updated_at->diffForHumans() : '' }}</span>
                        </div>
                    </div>
                @empty
                    <div class="lab-activity-item">
                        <div class="activity-text">
                            <h6>No prescription activity yet</h6>
                            <p>New prescriptions will appear here.</p>
                        </div>
                    </div>
                @endforelse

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
                                    <option value="Urgent">Urgent</option>
                                </select>
                            </div>
                        </div>

                        <h6 class="mb-3">Medications</h6>
                        <div id="medicationRows">
                            <div class="row g-2 mb-2 medication-row">
                                <div class="col-md-3">
                                    <select class="lab-filter-field" data-combo-select="rxMed0" data-required="1" required>
                                        <option value="">Medication...</option>
                                        <option value="Amoxicillin">Amoxicillin</option>
                                        <option value="Azithromycin">Azithromycin</option>
                                        <option value="Cefuroxime">Cefuroxime</option>
                                        <option value="Metformin">Metformin</option>
                                        <option value="Losartan">Losartan</option>
                                        <option value="Amlodipine">Amlodipine</option>
                                        <option value="Atorvastatin">Atorvastatin</option>
                                        <option value="Omeprazole">Omeprazole</option>
                                        <option value="Paracetamol">Paracetamol</option>
                                        <option value="Ibuprofen">Ibuprofen</option>
                                        <option value="Salbutamol">Salbutamol</option>
                                        <option value="Montelukast">Montelukast</option>
                                        <option value="Insulin Glargine">Insulin Glargine</option>
                                        <option value="Furosemide">Furosemide</option>
                                        <option value="Aspirin">Aspirin</option>
                                        <option value="__other">Other (please specify)</option>
                                    </select>
                                    <input type="text" name="items[0][medication]" id="rxMed0" class="lab-filter-field mt-2" placeholder="Specify medication..." style="display:none;">
                                </div>
                                <div class="col-md-2">
                                    <select class="lab-filter-field" data-combo-select="rxDos0" data-required="1" required>
                                        <option value="">Dosage...</option>
                                        <option value="5mg">5mg</option>
                                        <option value="10mg">10mg</option>
                                        <option value="20mg">20mg</option>
                                        <option value="25mg">25mg</option>
                                        <option value="50mg">50mg</option>
                                        <option value="100mg">100mg</option>
                                        <option value="250mg">250mg</option>
                                        <option value="500mg">500mg</option>
                                        <option value="1g">1g</option>
                                        <option value="5mL">5mL</option>
                                        <option value="10mL">10mL</option>
                                        <option value="1 tablet">1 tablet</option>
                                        <option value="2 tablets">2 tablets</option>
                                        <option value="1 capsule">1 capsule</option>
                                        <option value="1 puff">1 puff</option>
                                        <option value="1 vial">1 vial</option>
                                        <option value="__other">Other (please specify)</option>
                                    </select>
                                    <input type="text" name="items[0][dosage]" id="rxDos0" class="lab-filter-field mt-2" placeholder="Specify dosage..." style="display:none;">
                                </div>
                                <div class="col-md-2">
                                    <select class="lab-filter-field" data-combo-select="rxRoute0" data-required="0">
                                        <option value="">Route...</option>
                                        <option value="Oral">Oral</option>
                                        <option value="Intravenous (IV)">Intravenous (IV)</option>
                                        <option value="Intramuscular (IM)">Intramuscular (IM)</option>
                                        <option value="Subcutaneous">Subcutaneous</option>
                                        <option value="Topical">Topical</option>
                                        <option value="Sublingual">Sublingual</option>
                                        <option value="Inhalation">Inhalation</option>
                                        <option value="Rectal">Rectal</option>
                                        <option value="Eye Drops">Eye Drops</option>
                                        <option value="Ear Drops">Ear Drops</option>
                                        <option value="Nasal Spray">Nasal Spray</option>
                                        <option value="__other">Other (please specify)</option>
                                    </select>
                                    <input type="text" name="items[0][route]" id="rxRoute0" class="lab-filter-field mt-2" placeholder="Specify route..." style="display:none;">
                                </div>
                                <div class="col-md-2">
                                    <select class="lab-filter-field" data-combo-select="rxFreq0" data-required="0">
                                        <option value="">Frequency...</option>
                                        <option value="Once Daily (OD)">Once Daily (OD)</option>
                                        <option value="Twice Daily (BID)">Twice Daily (BID)</option>
                                        <option value="Three Times Daily (TID)">Three Times Daily (TID)</option>
                                        <option value="Every 6 Hours">Every 6 Hours</option>
                                        <option value="Every 8 Hours">Every 8 Hours</option>
                                        <option value="Every 12 Hours">Every 12 Hours</option>
                                        <option value="Once Weekly">Once Weekly</option>
                                        <option value="As Needed (PRN)">As Needed (PRN)</option>
                                        <option value="Before Meals">Before Meals</option>
                                        <option value="After Meals">After Meals</option>
                                        <option value="At Bedtime">At Bedtime</option>
                                        <option value="__other">Other (please specify)</option>
                                    </select>
                                    <input type="text" name="items[0][frequency]" id="rxFreq0" class="lab-filter-field mt-2" placeholder="Specify frequency..." style="display:none;">
                                </div>
                                <div class="col-md-2">
                                    <select class="lab-filter-field" data-combo-select="rxDur0" data-required="0">
                                        <option value="">Duration...</option>
                                        <option value="3 days">3 days</option>
                                        <option value="5 days">5 days</option>
                                        <option value="7 days">7 days</option>
                                        <option value="10 days">10 days</option>
                                        <option value="14 days">14 days</option>
                                        <option value="21 days">21 days</option>
                                        <option value="30 days">30 days</option>
                                        <option value="Until Finished">Until Finished</option>
                                        <option value="Maintenance / Continuing">Maintenance / Continuing</option>
                                        <option value="__other">Other (please specify)</option>
                                    </select>
                                    <input type="text" name="items[0][duration]" id="rxDur0" class="lab-filter-field mt-2" placeholder="Specify duration..." style="display:none;">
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
    <script src="{{ vasset('assets/js/prescriptions.js') }}"></script>
    <script>
        (function () {
            var idx = 1;
            var comboSeq = 100;
            var RX_MEDICATIONS = ['Amoxicillin','Azithromycin','Cefuroxime','Metformin','Losartan','Amlodipine','Atorvastatin','Omeprazole','Paracetamol','Ibuprofen','Salbutamol','Montelukast','Insulin Glargine','Furosemide','Aspirin'];
            var RX_DOSAGES = ['5mg','10mg','20mg','25mg','50mg','100mg','250mg','500mg','1g','5mL','10mL','1 tablet','2 tablets','1 capsule','1 puff','1 vial'];
            var RX_ROUTES = ['Oral','Intravenous (IV)','Intramuscular (IM)','Subcutaneous','Topical','Sublingual','Inhalation','Rectal','Eye Drops','Ear Drops','Nasal Spray'];
            var RX_FREQUENCIES = ['Once Daily (OD)','Twice Daily (BID)','Three Times Daily (TID)','Every 6 Hours','Every 8 Hours','Every 12 Hours','Once Weekly','As Needed (PRN)','Before Meals','After Meals','At Bedtime'];
            var RX_DURATIONS = ['3 days','5 days','7 days','10 days','14 days','21 days','30 days','Until Finished','Maintenance / Continuing'];
            function rxCombo(field, list, placeholder, uid, req) {
                var opts = '<option value="">' + placeholder + '...</option>' + list.map(function (v) {
                    return '<option value="' + v + '">' + v + '</option>';
                }).join('') + '<option value="__other">Other (please specify)</option>';
                return '<select class="lab-filter-field" data-combo-select="' + uid + '" data-required="' + (req ? '1' : '0') + '"' + (req ? ' required' : '') + '>' + opts + '</select>'
                    + '<input type="text" name="items[' + idx + '][' + field + ']" id="' + uid + '" class="lab-filter-field mt-2" placeholder="Specify ' + placeholder.toLowerCase() + '..." style="display:none;">';
            }
            document.getElementById("addMedRow").addEventListener("click", function () {
                var container = document.getElementById("medicationRows");
                var row = document.createElement("div");
                row.className = "row g-2 mb-2 medication-row";
                var u = 'rxN' + (comboSeq++);
                row.innerHTML =
                    '<div class="col-md-3">' + rxCombo('medication', RX_MEDICATIONS, 'Medication', u + 'Med', true) + '</div>' +
                    '<div class="col-md-2">' + rxCombo('dosage', RX_DOSAGES, 'Dosage', u + 'Dos', true) + '</div>' +
                    '<div class="col-md-2">' + rxCombo('route', RX_ROUTES, 'Route', u + 'Route', false) + '</div>' +
                    '<div class="col-md-2">' + rxCombo('frequency', RX_FREQUENCIES, 'Frequency', u + 'Freq', false) + '</div>' +
                    '<div class="col-md-2">' + rxCombo('duration', RX_DURATIONS, 'Duration', u + 'Dur', false) + '</div>' +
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