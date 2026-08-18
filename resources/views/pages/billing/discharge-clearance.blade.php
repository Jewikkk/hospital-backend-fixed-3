@extends('layouts.app')

@section('title', 'Discharge Clearance')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/discharge-clearance.css') }}">
@endpush

@section('content')

    @php
        $summaryClearance = $clearances->first();
        $initialsName = static function ($name) {
            return collect(explode(' ', $name))->take(2)->map(fn ($word) => strtoupper(mb_substr($word, 0, 1)))->implode('');
        };
        $statusClass = static function ($status) {
            return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
        };
    @endphp

    <div class="dc-header-row">
        <div>
            <div class="dc-title-row">
                <h1 class="dc-title">Discharge Clearance</h1>
                <span class="dc-auto-badge"><i class="fa-solid fa-wand-magic-sparkles"></i> Automated Workflow</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Discharge Clearance</span>
            </p>
        </div>

        @canEdit('billing')
        <button class="btn-dc-primary">
            <i class="fa-solid fa-file-export"></i>
            Finalize Discharge
            <i class="fa-solid fa-arrow-right" style="font-size:12px;"></i>
        </button>
        @else
        <button class="btn-dc-primary" disabled title="Read-only access — your role can view discharge clearance but not finalize it">
            <i class="fa-solid fa-file-export"></i>
            Finalize Discharge
        </button>
        @endcanEdit
    </div>

    <p class="dc-subtitle">Automatically verify all department clearances before patient discharge.</p>

    <div class="dc-kpi-strip">

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon purple"><i class="fa-solid fa-users"></i></div>
            <p class="dc-kpi-label">Patients Waiting for Clearance</p>
            <h3 class="dc-kpi-value">{{ $stats['waiting'] }}</h3>
            <div class="dc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 12.5% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkWaiting"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon green"><i class="fa-solid fa-circle-check"></i></div>
            <p class="dc-kpi-label">Ready for Discharge Today</p>
            <h3 class="dc-kpi-value">{{ $stats['ready'] }}</h3>
            <div class="dc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 28.6% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkReady"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon orange"><i class="fa-solid fa-file-invoice-dollar"></i></div>
            <p class="dc-kpi-label">Pending Billing Clearance</p>
            <h3 class="dc-kpi-value">{{ $stats['billing'] }}</h3>
            <div class="dc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 8.3% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkBilling"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon blue"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="dc-kpi-label">Insurance Review Pending</p>
            <h3 class="dc-kpi-value">{{ $stats['insurance'] }}</h3>
            <div class="dc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 3.2% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkInsurance"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon red"><i class="fa-solid fa-prescription-bottle-medical"></i></div>
            <p class="dc-kpi-label">Pending Pharmacy Clearance</p>
            <h3 class="dc-kpi-value">{{ $stats['pharmacy'] }}</h3>
            <div class="dc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 20% <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkPharmacy"></canvas></div>
        </div>

        <div class="dc-kpi-card">
            <div class="dc-kpi-icon cyan"><i class="fa-regular fa-clock"></i></div>
            <p class="dc-kpi-label">Average Clearance Time</p>
            <h3 class="dc-kpi-value">{{ $stats['avg_time'] }} hrs</h3>
            <div class="dc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 0.4 hrs <span style="color:var(--text-light);font-weight:500;">from yesterday</span></div>
            <div class="dc-kpi-spark"><canvas id="sparkAvgTime"></canvas></div>
        </div>

    </div>

    <div class="dc-filters">

        <div class="dc-filters-grid">

            <div class="dc-field">
                <label>Search Patient / Admission</label>
                <div class="dc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search name, patient ID, or admission no...">
                </div>
            </div>

            <div class="dc-field">
                <label>Department</label>
                <select class="dc-select">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>Cardiology</option>
                    <option>Surgery</option>
                    <option>Ob-Gyn</option>
                    <option>Orthopedics</option>
                </select>
            </div>

            <div class="dc-field">
                <label>Status</label>
                <select class="dc-select">
                    <option>All Status</option>
                    <option>Ready for Discharge</option>
                    <option>Waiting Billing</option>
                    <option>Pending Insurance</option>
                    <option>Pending Pharmacy</option>
                    <option>Pending Laboratory</option>
                </select>
            </div>

            <div class="dc-field">
                <label>Doctor</label>
                <select class="dc-select">
                    <option>All Physicians</option>
                    <option>Dr. Maria Santos</option>
                    <option>Dr. Allen Reyes</option>
                    <option>Dr. Kevin Lee</option>
                    <option>Dr. Carla Gomez</option>
                    <option>Dr. Jose Rivera</option>
                </select>
            </div>

            <div class="dc-field">
                <label>Date Range</label>
                <input type="text" class="dc-input" value="07/01/2026 - 07/11/2026">
            </div>

            <div class="dc-field">
                <label>Ward / Floor</label>
                <select class="dc-select">
                    <option>All Wards</option>
                    <option>Ward A</option>
                    <option>Ward B</option>
                    <option>Private Rooms</option>
                </select>
            </div>

        </div>

        <div class="dc-filters-actions">
            <button class="btn-dc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
            <button class="btn-dc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</button>
            <button class="btn-dc-outline"><i class="fa-solid fa-file-export"></i> Export</button>
        </div>

    </div>

    <div class="dc-main-grid">

        <div class="dc-table-card">

            <div class="dc-table-header">
                <h4>Patients for Discharge Clearance</h4>
            </div>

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
                            <tr data-patient="{{ $clearance->patient->patient_no ?? '' }}">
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
                                <td>{{ $clearance->room }} / {{ $clearance->bed }}</td>
                                <td>{{ $clearance->attending_physician }}</td>
                                <td>{{ $clearance->discharge_date->format('M d, Y') }}<br><span class="dc-cell-sub">10:00 AM</span></td>
                                <td class="dc-progress-cell">
                                    <div class="pct">{{ $clearance->progress }}%</div>
                                    <div class="dc-progress-track"><span class="dc-progress-fill" style="width:{{ $clearance->progress }}%;"></span></div>
                                </td>
                                <td><span class="dc-status-pill {{ $statusClass($clearance->status) }}">{{ $clearance->status }}</span></td>
                                <td>{{ $clearance->last_updated->format('M d, Y') }}<br><span class="dc-cell-sub">{{ $clearance->last_updated->format('h:i A') }}</span></td>
                                <td>
                                    <div class="dc-row-actions">
                                        <button title="View"><i class="fa-regular fa-eye"></i></button>
                                        <button title="More"><i class="fa-solid fa-ellipsis-vertical"></i></button>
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
                <span class="showing">Showing 1 to {{ $clearances->count() }} of {{ $stats['waiting'] + $stats['ready'] + $stats['billing'] + $stats['insurance'] + $stats['pharmacy'] }} results</span>
                <div class="dc-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button>
                    <button>2</button>
                    <button>3</button>
                    <button>4</button>
                    <button>5</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

        </div>

        <div class="dc-details-panel">

            <div class="dc-details-header">
                <h4><i class="fa-solid fa-circle-info"></i> Patient Clearance Details</h4>
                <button class="btn-dc-icon" title="Close"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <div class="dc-detail-section">
                <div class="dc-patient-block">
                    <img src="https://i.pravatar.cc/48?u={{ $summaryClearance ? $summaryClearance->patient_id : '0' }}" alt="{{ $summaryClearance->patient->full_name ?? 'Patient' }}">
                    <div>
                        <div class="dc-patient-name-row">
                            <h6>{{ $summaryClearance->patient->full_name ?? 'No patient selected' }}</h6>
                            <span class="dc-tag blue">Inpatient</span>
                        </div>
                        <p class="dc-patient-meta">
                            Patient ID: {{ $summaryClearance->patient->patient_no ?? '-' }} &nbsp;&bull;&nbsp; Age: {{ $summaryClearance->patient->age ?? '-' }} years &nbsp;&bull;&nbsp; {{ $summaryClearance->patient->gender ?? '-' }}<br>
                            Admission No.: {{ $summaryClearance->admission->admission_no ?? '-' }} &nbsp;&nbsp; Room: {{ $summaryClearance->room ?? '-' }} (Private)<br>
                            Attending Physician: {{ $summaryClearance->attending_physician ?? '-' }}<br>
                            Expected Discharge: {{ $summaryClearance->discharge_date ? $summaryClearance->discharge_date->format('M d, Y') : '-' }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="dc-detail-section">
                <h6>Clearance Progress</h6>
                <div class="dc-progress-big">
                    <span class="num">{{ $summaryClearance->progress ?? 0 }}%</span>
                    <span class="label">Completed</span>
                </div>
                <div class="dc-progress-track-lg"><span class="dc-progress-fill-lg" style="width:{{ $summaryClearance->progress ?? 0 }}%;"></span></div>
                <p class="dc-progress-note">{{ $summaryClearance ? round((100 - $summaryClearance->progress) / 12.5) : 0 }} of 8 items pending</p>
            </div>

            <div class="dc-detail-section">
                <h6>Clearance Checklist</h6>

                <ul class="dc-checklist">

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-user-doctor"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Doctor Approval</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Approved at 09:05 AM &bull; EMRS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon orange"><i class="fa-solid fa-file-invoice-dollar"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Billing</strong>
                                <span class="dc-check-status pending"><i class="fa-solid fa-triangle-exclamation"></i> Pending</span>
                            </div>
                            <p class="dc-checklist-detail">Outstanding balance: &bull; BDMS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-shield-halved"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Insurance Claims</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Maxicare Approved &bull; 100% coverage &bull; HICS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-prescription-bottle-medical"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Pharmacy</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">No pending medicines &bull; All returned &bull; PMS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-flask"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Laboratory</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">All tests completed &bull; No pending results &bull; LIS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-regular fa-folder"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Medical Records</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Discharge Summary Completed &bull; EMRS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-bed-pulse"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Bed Management</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Room release scheduled &bull; Bed available &bull; IBMS</p>
                        </div>
                    </li>

                    <li class="dc-checklist-item">
                        <span class="dc-checklist-icon green"><i class="fa-solid fa-coins"></i></span>
                        <div class="dc-checklist-body">
                            <div class="dc-checklist-top">
                                <strong>Finance</strong>
                                <span class="dc-check-status cleared"><i class="fa-solid fa-check"></i> Cleared</span>
                            </div>
                            <p class="dc-checklist-detail">Receipt generated &bull; Ledger updated &bull; TRANS CORE</p>
                        </div>
                    </li>

                </ul>
            </div>

            <div class="dc-detail-section">
                <h6 style="display:flex;justify-content:space-between;align-items:center;">
                    AI Discharge Recommendation
                    <span class="dc-ai-badge"><i class="fa-solid fa-sparkles"></i> Recommended</span>
                </h6>
                <div class="dc-ai-box">
                    Patient is suitable for discharge. All critical clearances have been completed.
                    <span class="risk">Readmission risk score: 18% (Low Risk)</span>
                </div>
                <button class="btn-dc-outline full-width">View Risk Details</button>
            </div>

            <div class="dc-details-btn-row" style="margin-top:18px;">
                <button class="btn-dc-detail"><i class="fa-solid fa-print"></i> Print Clearance</button>
                <button class="btn-dc-detail"><i class="fa-solid fa-download"></i> Download PDF</button>
                <button class="btn-dc-detail"><i class="fa-regular fa-comment-dots"></i> Notify Patient</button>
            </div>

            <button class="btn-dc-finalize"><i class="fa-solid fa-circle-check"></i> Finalize Discharge</button>

        </div>

    </div>

    <div class="dc-analytics-row">

        <div class="dc-analytics-card">
            <div class="dc-analytics-header">
                <h4>Clearance Status Overview</h4>
            </div>

            @php
                $statusTotals = $clearances->groupBy('status')->map(fn ($g) => $g->count());
            @endphp

            <div class="dc-donut-wrap">
                <canvas id="clearanceStatusDonut"></canvas>
            </div>

            <ul class="dc-donut-legend">
                @forelse ($statusTotals as $statusName => $count)
                    <li>
                        <span class="lbl"><span class="swatch" style="background:var(--primary);"></span> {{ $statusName }}</span>
                        <span><span class="count">{{ $count }} ({{ $clearances->count() > 0 ? round(($count / $clearances->count()) * 100, 1) : 0 }}%)</span></span>
                    </li>
                @empty
                    <li>
                        <span class="lbl"><span class="swatch" style="background:var(--primary);"></span> No clearances</span>
                        <span><span class="count">0 (0%)</span></span>
                    </li>
                @endforelse
            </ul>
        </div>

        <div class="dc-analytics-card">
            <div class="dc-analytics-header">
                <h4>Average Clearance Time <span class="sub">(This Month)</span></h4>
            </div>

            <div class="dc-line-chart-wrap">
                <canvas id="avgClearanceTimeChart"></canvas>
            </div>

            <div class="dc-line-stats">
                <div class="dc-line-stat">
                    <p>This Month</p>
                    <strong>{{ $stats['avg_time'] }} hrs</strong>
                </div>
                <div class="dc-line-stat">
                    <p>Last Month</p>
                    <strong>2.7 hrs</strong>
                    <span class="delta"><i class="fa-solid fa-arrow-down"></i> 14.8%</span>
                </div>
            </div>
        </div>

        <div class="dc-analytics-card">
            <div class="dc-analytics-header">
                <h4>Top Clearance Bottlenecks</h4>
            </div>

            <ul class="dc-bottleneck-list">

                <li class="dc-bottleneck-row">
                    <div class="top"><span>Billing</span><span>{{ $stats['billing'] }} ({{ number_format($clearances->count() > 0 ? ($stats['billing'] / $clearances->count()) * 100 : 0) }}%)</span></div>
                    <div class="dc-bottleneck-bar"><span style="width:100%;background:var(--danger-red);"></span></div>
                </li>

                <li class="dc-bottleneck-row">
                    <div class="top"><span>Insurance Claims</span><span>{{ $stats['insurance'] }} ({{ number_format($clearances->count() > 0 ? ($stats['insurance'] / $clearances->count()) * 100 : 0) }}%)</span></div>
                    <div class="dc-bottleneck-bar"><span style="width:69%;background:var(--warning);"></span></div>
                </li>

                <li class="dc-bottleneck-row">
                    <div class="top"><span>Pharmacy</span><span>{{ $stats['pharmacy'] }} ({{ number_format($clearances->count() > 0 ? ($stats['pharmacy'] / $clearances->count()) * 100 : 0) }}%)</span></div>
                    <div class="dc-bottleneck-bar"><span style="width:31%;background:var(--info);"></span></div>
                </li>

            </ul>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/discharge-clearance.js') }}"></script>
@endpush