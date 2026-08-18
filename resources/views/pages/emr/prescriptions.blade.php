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

    <div class="dashboard-header">
        <h1 class="dashboard-title lab-title">Prescriptions</h1>
        <p class="dashboard-subtitle">Create, manage, and track patient prescriptions and medication orders.</p>
        <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Prescriptions</span>
            </p>
    </div>

    <div class="row g-4 mb-4">

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-clipboard-list"></i></div>
                <p class="stat-label">Prescriptions Today</p>
                </div>
                <h2 class="stat-value">126</h2>
                <p class="stat-delta up"><i class="fa-solid fa-arrow-up"></i> 15% from yesterday</p>
                <div class="mini-sparkline"><canvas id="rxTodaySparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
                <p class="stat-label">Pending Review</p>
                </div>
                <h2 class="stat-value">18</h2>
                <p class="stat-delta up orange-text"><i class="fa-solid fa-arrow-up"></i> 6% from yesterday</p>
                <div class="mini-sparkline"><canvas id="pendingReviewSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon blue"><i class="fa-solid fa-circle-check"></i></div>
                <p class="stat-label">Dispensed Today</p>
                </div>
                <h2 class="stat-value">98</h2>
                <p class="stat-delta up"><i class="fa-solid fa-arrow-up"></i> 12% from yesterday</p>
                <div class="mini-sparkline"><canvas id="dispensedSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-pills"></i></div>
                <p class="stat-label">Active Medications</p>
                </div>
                <h2 class="stat-value">342</h2>
                <p class="stat-delta up"><i class="fa-solid fa-arrow-up"></i> 8% from last week</p>
                <div class="mini-sparkline"><canvas id="activeMedsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <p class="stat-label">Allergy Alerts</p>
                </div>
                <h2 class="stat-value text-danger">7</h2>
                <p class="stat-delta up danger-text"><i class="fa-solid fa-arrow-up"></i> 40% from last week</p>
                <div class="mini-sparkline"><canvas id="allergyAlertsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon teal"><i class="fa-regular fa-clock"></i></div>
                <p class="stat-label">Avg. Turnaround Time</p>
                </div>
                <h2 class="stat-value">32 mins</h2>
                <p class="stat-delta down"><i class="fa-solid fa-arrow-down"></i> 10 mins from yesterday</p>
                <div class="mini-sparkline"><canvas id="rxTurnaroundSparkline"></canvas></div>
            </div>
        </div>

    </div>

    <div class="lab-filter-card mb-4">

        <div class="row g-3">

            <div class="col-xl-3 col-lg-4 col-md-6">
                <label class="lab-filter-label">Search Patient</label>
                <div class="lab-search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search name or ID...">
                </div>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Status</label>
                <select class="lab-filter-field">
                    <option>All Status</option>
                    <option>Pending</option>
                    <option>Pending Review</option>
                    <option>Dispensed</option>
                    <option>Cancelled</option>
                </select>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Prescription Date</label>
                <div class="lab-search-input">
                    <input type="text" placeholder="Select date range">
                    <i class="fa-regular fa-calendar"></i>
                </div>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Prescribed By</label>
                <select class="lab-filter-field">
                    <option>All Doctors</option>
                    <option>Dr. Maria Santos</option>
                    <option>Dr. Pedro Reyes</option>
                    <option>Dr. Ana Lopez</option>
                    <option>Dr. James Lee</option>
                </select>
            </div>

            <div class="col-xl-3 col-lg-4 col-md-6">
                <label class="lab-filter-label">Department</label>
                <select class="lab-filter-field">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>Cardiology</option>
                    <option>Surgery</option>
                    <option>OB-GYN</option>
                    <option>Pediatrics</option>
                </select>
            </div>

        </div>

        <div class="row g-3 mt-1">

            <div class="col-xl-3 col-lg-4 col-md-6">
                <label class="lab-filter-label">Medication Type</label>
                <select class="lab-filter-field">
                    <option>All Types</option>
                    <option>Antibiotic</option>
                    <option>Analgesic</option>
                    <option>Antihistamine</option>
                    <option>Maintenance</option>
                </select>
            </div>

            <div class="col-xl-3 col-lg-4 col-md-6">
                <label class="lab-filter-label">Route</label>
                <select class="lab-filter-field">
                    <option>All Routes</option>
                    <option>Oral</option>
                    <option>IV</option>
                    <option>IM</option>
                    <option>Topical</option>
                </select>
            </div>

            <div class="col-xl-3 col-lg-4 col-md-6">
                <label class="lab-filter-label">Priority</label>
                <select class="lab-filter-field">
                    <option>All Priorities</option>
                    <option>Routine</option>
                    <option>High</option>
                </select>
            </div>

            <div class="col-xl-3 col-lg-12 lab-filter-actions">
                <button class="btn-lab-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-lab-reset"><i class="fa-solid fa-rotate-left"></i> Reset</button>
            </div>

        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-8">

            <div class="analytics-card h-100">
                <div class="analytics-header">
                    <h4><i class="fa-regular fa-clipboard rx-header-icon"></i> Prescription List</h4>
                    <div class="rx-header-actions">
                        <select class="analytics-filter">
                            <option>This Week</option>
                            <option>Last Week</option>
                            <option>This Month</option>
                        </select>
                        <button class="btn-lab-primary btn-new-rx"><i class="fa-solid fa-plus"></i> New Prescription</button>
                    </div>
                </div>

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
                                <tr class="rx-row {{ $loop->first ? 'active' : '' }}">
                                    <td><a href="#" class="lab-req-link">{{ $prescription->rx_no }}</a></td>
                                    <td>{{ $prescription->patient->full_name }}</td>
                                    <td>{{ $prescription->patient->age }} / {{ $prescription->patient->gender }}</td>
                                    <td>{{ $prescription->prescribed_by }}</td>
                                    <td>{{ $prescription->date_prescribed ? $prescription->date_prescribed->format('M d, Y') : '-' }}</td>
                                    <td><span class="badge-status {{ $rxStatusClass($prescription->status) }}">{{ $prescription->status }}</span></td>
                                    <td><span class="badge-priority {{ Str::lower($prescription->priority) }}">{{ $prescription->priority }}</span></td>
                                    <td>
                                        <button class="lab-action-btn"><i class="fa-regular fa-eye"></i></button>
                                        <button class="lab-action-btn"><i class="fa-solid fa-ellipsis-vertical"></i></button>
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
                    <span>Showing 1 to {{ $prescriptions->count() }} of {{ $prescriptions->count() }} results</span>
                    <nav class="lab-pagination">
                        <button class="page-btn"><i class="fa-solid fa-chevron-left"></i></button>
                        <button class="page-btn active">1</button>
                        <button class="page-btn">2</button>
                        <button class="page-btn">3</button>
                        <button class="page-btn">4</button>
                        <button class="page-btn"><i class="fa-solid fa-chevron-right"></i></button>
                    </nav>
                </div>

            </div>

        </div>

        <div class="col-xl-4">

            <div class="analytics-card h-100 lab-preview-card">

                <div class="analytics-header">
                    <h4><i class="fa-regular fa-clipboard rx-header-icon"></i> Prescription Details</h4>
                    <div class="rx-panel-actions">
                        <button class="rx-icon-btn"><i class="fa-solid fa-expand"></i></button>
                        <button class="rx-icon-btn"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                </div>

                <div class="lab-preview-patient">
                    <img src="https://ui-avatars.com/api/?name=Juan+Dela+Cruz&background=0AA66A&color=fff" alt="Patient">
                    <div>
                        <h5>Juan Dela Cruz <span class="badge-gender male">Male</span></h5>
                        <p>ID: P-2026-00158 &nbsp; Age: 32 years</p>
                        <p>Admission No.: A-2026-00078</p>
                        <p>Attending Physician: Dr. Maria Santos</p>
                    </div>
                </div>

                @if ($prescriptions->isNotEmpty())
                    <div class="lab-preview-test-header">
                        <div>
                            <h6>{{ $prescriptions->first()->rx_no }}</h6>
                        </div>
                        <span class="badge-status {{ $rxStatusClass($prescriptions->first()->status) }}">{{ $prescriptions->first()->status }}</span>
                    </div>

                    <div class="lab-preview-meta rx-meta-grid">
                        <span>Date: {{ $prescriptions->first()->date_prescribed ? $prescriptions->first()->date_prescribed->format('M d, Y') : '-' }}</span>
                        <span>Prescribed By: {{ $prescriptions->first()->prescribed_by }}</span>
                        <span>Pharmacy: Main Pharmacy</span>
                    </div>
                @endif

                <p class="lab-section-label">Medications</p>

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
                            <tr><td>Paracetamol 500mg</td><td>1 tablet</td><td>Oral</td><td>Every 8 hours</td><td>5 days</td></tr>
                            <tr><td>Amoxicillin 500mg</td><td>1 capsule</td><td>Oral</td><td>Every 12 hours</td><td>7 days</td></tr>
                            <tr><td>Ibuprofen 400mg</td><td>1 tablet</td><td>Oral</td><td>Every 8 hours</td><td>5 days</td></tr>
                            <tr><td>Loratadine 10mg</td><td>1 tablet</td><td>Oral</td><td>Once daily</td><td>5 days</td></tr>
                        </tbody>
                    </table>
                </div>

                <p class="lab-section-label">Instructions to Patient</p>
                <div class="lab-notes-box">
                    Take after meals. Complete the full course of antibiotics. Return for follow-up after 5 days.
                </div>

                <p class="lab-section-label">Notes</p>
                <div class="lab-notes-box">
                    Patient advised rest and increase fluid intake.
                </div>

                <div class="lab-preview-actions">
                    <button class="btn-lab-secondary"><i class="fa-solid fa-print"></i> Print</button>
                    <button class="btn-lab-secondary"><i class="fa-solid fa-download"></i> Download PDF</button>
                    <button class="btn-lab-primary"><i class="fa-solid fa-paper-plane"></i> Send to Pharmacy</button>
                </div>

            </div>

        </div>

    </div>

    <div class="analytics-card mb-4">
        <div class="analytics-header">
            <h4>Recent Prescription Activities</h4>
            <a href="#" class="card-link-more small-link">View All Activities</a>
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

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/prescriptions.js') }}"></script>
@endpush