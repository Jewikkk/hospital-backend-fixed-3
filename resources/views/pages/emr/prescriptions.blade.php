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
                <h2 class="stat-value">32 mins</h2>
                <p class="stat-delta down"><i class="fa-solid fa-arrow-down"></i> 10 mins from yesterday</p>
                <div class="mini-sparkline"><canvas id="rxTurnaroundSparkline"></canvas></div>
            </div>
        </div>

    </div>

    <form class="lab-filter-card mb-4" method="GET" action="{{ route('emr.prescriptions') }}" id="rxListFilters">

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
                    </div>
                </div>

                <div class="table-responsive lab-table-wrap" id="rxTableWrap">
                    @include('pages.emr.partials.prescription-table')
                </div>

            </div>

        </div>

        <div class="col-xl-4">

            <div class="analytics-card h-100 lab-preview-card">

                <div class="analytics-header">
                    <h4><i class="fa-regular fa-clipboard rx-header-icon"></i> Prescription Details</h4>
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