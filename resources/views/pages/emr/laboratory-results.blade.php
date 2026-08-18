@extends('layouts.app')

@section('title', 'Laboratory Results')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/laboratory-results.css') }}">
@endpush

@section('content')

    @php
        $labStatus = static function ($status) {
            return match (Str::lower($status)) {
                'processing' => 'processing',
                'pending' => 'pending',
                'released', 'completed' => 'released',
                'cancelled' => 'cancelled',
                default => Str::slug($status),
            };
        };
    @endphp

    <div class="dashboard-header">
        <h1 class="dashboard-title lab-title">Laboratory Results</h1>
        <p class="dashboard-subtitle">Manage patient laboratory requests and diagnostic results.</p>
        <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Electronic Medical Records</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Laboratory Results</span>
            </p>
    </div>

    <div class="row g-4 mb-4">

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-flask-vial"></i></div>
                <p class="stat-label">Total Tests Today</p>
                </div>
                <h2 class="stat-value">328</h2>
                <p class="stat-delta up"><i class="fa-solid fa-arrow-up"></i> 12% from yesterday</p>
                <div class="mini-sparkline"><canvas id="totalTestsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
                <p class="stat-label">Pending Tests</p>
                </div>
                <h2 class="stat-value">42</h2>
                <p class="stat-delta up orange-text"><i class="fa-solid fa-arrow-up"></i> 5% from yesterday</p>
                <div class="mini-sparkline"><canvas id="pendingTestsSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon lavender"><i class="fa-solid fa-microscope"></i></div>
                <p class="stat-label">Processing</p>
                </div>
                <h2 class="stat-value">18</h2>
                <p class="stat-delta down"><i class="fa-solid fa-arrow-down"></i> 3% from yesterday</p>
                <div class="mini-sparkline"><canvas id="processingSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div>
                <p class="stat-label">Released Today</p>
                </div>
                <h2 class="stat-value">268</h2>
                <p class="stat-delta up"><i class="fa-solid fa-arrow-up"></i> 15% from yesterday</p>
                <div class="mini-sparkline"><canvas id="releasedSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <p class="stat-label">Critical Results</p>
                </div>
                <h2 class="stat-value text-danger">8</h2>
                <p class="stat-delta up danger-text"><i class="fa-solid fa-arrow-up"></i> 33% from yesterday</p>
                <div class="mini-sparkline"><canvas id="criticalSparkline"></canvas></div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-4 col-md-6">
            <div class="stat-card lab-kpi-card">
                <div class="stat-card-header">
                    <div class="stat-icon purple"><i class="fa-regular fa-clock"></i></div>
                <p class="stat-label">Avg Turnaround Time</p>
                </div>
                <h2 class="stat-value">2.4 hrs</h2>
                <p class="stat-delta down"><i class="fa-solid fa-arrow-down"></i> 0.6 hrs from yesterday</p>
                <div class="mini-sparkline"><canvas id="turnaroundSparkline"></canvas></div>
            </div>
        </div>

    </div>

    <div class="lab-filter-card mb-4">

        <div class="row g-3">

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Search Patient</label>
                <div class="lab-search-input">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search name or ID...">
                </div>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Patient ID</label>
                <input type="text" class="lab-filter-field" placeholder="Enter patient ID">
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Test Category</label>
                <select class="lab-filter-field">
                    <option>All Categories</option>
                    <option>Complete Blood Count</option>
                    <option>Blood Chemistry</option>
                    <option>Urinalysis</option>
                    <option>Lipid Profile</option>
                    <option>Microbiology</option>
                </select>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Department</label>
                <select class="lab-filter-field">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>General Medicine</option>
                    <option>Cardiology</option>
                    <option>Microbiology</option>
                </select>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6">
                <label class="lab-filter-label">Request Date</label>
                <div class="lab-search-input">
                    <input type="text" value="07/11/2026 - 07/11/2026">
                    <i class="fa-regular fa-calendar"></i>
                </div>
            </div>

            <div class="col-xl-2 col-lg-4 col-md-6 lab-filter-actions">
                <button class="btn-lab-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-lab-reset"><i class="fa-solid fa-rotate-left"></i> Reset</button>
            </div>

        </div>

        <div class="row g-3 mt-1">

            <div class="col-xl-4 col-lg-6 col-md-6">
                <label class="lab-filter-label">Status</label>
                <select class="lab-filter-field">
                    <option>All Status</option>
                    <option>Pending</option>
                    <option>Processing</option>
                    <option>Released</option>
                </select>
            </div>

            <div class="col-xl-4 col-lg-6 col-md-6">
                <label class="lab-filter-label">Priority</label>
                <select class="lab-filter-field">
                    <option>All Priorities</option>
                    <option>Routine</option>
                    <option>Urgent</option>
                    <option>High</option>
                </select>
            </div>

            <div class="col-xl-4 col-lg-6 col-md-6">
                <label class="lab-filter-label">Doctor</label>
                <select class="lab-filter-field">
                    <option>All Doctors</option>
                    <option>Dr. Santos</option>
                    <option>Dr. Garcia</option>
                    <option>Dr. Reyes</option>
                </select>
            </div>

        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-xl-8">

            <div class="row g-4 h-100">

                <div class="col-lg-6">
                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Daily Laboratory Tests</h4>
                            <select class="analytics-filter">
                                <option>This Week</option>
                                <option>Last Week</option>
                                <option>This Month</option>
                            </select>
                        </div>
                        <div class="chart-wrapper-small">
                            <canvas id="dailyLabTestsChart"></canvas>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Test Category Distribution</h4>
                            <select class="analytics-filter">
                                <option>This Month</option>
                                <option>Last Month</option>
                            </select>
                        </div>

                        <div class="lab-donut-wrapper">
                            <div class="donut-wrapper lab-donut">
                                <canvas id="testCategoryDonutChart"></canvas>
                                <div class="donut-center">
                                    <h2>1,090</h2>
                                    <p>Total Tests</p>
                                </div>
                            </div>

                            <ul class="lab-category-legend">
                                <li><span class="dot" style="background:var(--primary)"></span> Complete Blood Count <b>38%</b> <small>(412)</small></li>
                                <li><span class="dot" style="background:var(--info)"></span> Blood Chemistry <b>24%</b> <small>(265)</small></li>
                                <li><span class="dot" style="background:var(--warning)"></span> Urinalysis <b>16%</b> <small>(174)</small></li>
                                <li><span class="dot" style="background:var(--success-mint-light)"></span> Lipid Profile <b>10%</b> <small>(109)</small></li>
                                <li><span class="dot" style="background:var(--purple-alt)"></span> Microbiology <b>7%</b> <small>(76)</small></li>
                                <li><span class="dot" style="background:var(--text-light)"></span> Others <b>5%</b> <small>(54)</small></li>
                            </ul>
                        </div>

                    </div>
                </div>

                <div class="col-12">

                    <div class="analytics-card h-100">
                        <div class="analytics-header">
                            <h4>Laboratory Requests</h4>
                        </div>

                        <div class="table-responsive lab-table-wrap">
                            <table class="table lab-table align-middle">
                                <thead>
                                    <tr>
                                        <th>Request ID</th>
                                        <th>Patient Name</th>
                                        <th>Test Type</th>
                                        <th>Department</th>
                                        <th>Requested By</th>
                                        <th>Priority</th>
                                        <th>Status</th>
                                        <th>Date Requested</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($requests as $request)
                                        <tr>
                                            <td><a href="#" class="lab-req-link">{{ $request->request_no }}</a></td>
                                            <td>{{ $request->patient->full_name }}</td>
                                            <td>{{ $request->test_type }}</td>
                                            <td>{{ $request->department }}</td>
                                            <td>{{ $request->requested_by }}</td>
                                            <td><span class="badge-priority {{ Str::lower($request->priority) }}">{{ $request->priority }}</span></td>
                                            <td><span class="badge-status {{ $labStatus($request->status) }}">{{ $request->status }}</span></td>
                                            <td>{{ $request->date_requested ? $request->date_requested->format('M d, Y h:i A') : '-' }}</td>
                                            <td><button class="lab-action-btn"><i class="fa-regular fa-eye"></i></button></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9" class="text-center">No laboratory requests found.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="lab-table-footer">
                            <span>Showing 1 to {{ $requests->count() }} of {{ $requests->count() }} results</span>
                            <nav class="lab-pagination">
                                <button class="page-btn"><i class="fa-solid fa-chevron-left"></i></button>
                                <button class="page-btn active">1</button>
                                <button class="page-btn">2</button>
                                <button class="page-btn">3</button>
                                <button class="page-btn">4</button>
                                <button class="page-btn">5</button>
                                <span class="page-dots">...</span>
                                <button class="page-btn"><i class="fa-solid fa-chevron-right"></i></button>
                            </nav>
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-xl-4">

            <div class="analytics-card h-100 lab-preview-card">

                <div class="analytics-header">
                    <h4>Laboratory Result Preview</h4>
                </div>

                <div class="lab-preview-patient">
                    <img src="https://ui-avatars.com/api/?name=Juan+Dela+Cruz&background=0AA66A&color=fff" alt="Patient">
                    <div>
                        <h5>Juan Dela Cruz</h5>
                        <p>ID: P-2026-00158 <span class="badge-gender male">Male</span> 32 years</p>
                        <p>Blood Type: O+ &nbsp; Admission No.: A-2026-00078</p>
                        <p>Attending Physician: Dr. Maria Santos</p>
                    </div>
                </div>

                <div class="lab-preview-test-header">
                    <div>
                        <h6>Complete Blood Count (CBC)</h6>
                    </div>
                    <span class="badge-status released">Released</span>
                </div>

                <div class="lab-preview-meta">
                    <span>Specimen Date: Jul 11, 2026 07:30 AM</span>
                    <span>Released: Jul 11, 2026 10:15 AM</span>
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
                            <tr><td>Hemoglobin</td><td>13.8 g/dL</td><td>13.0 - 17.0</td><td class="normal">Normal</td></tr>
                            <tr><td>WBC</td><td>6.5 x10&sup3;/&micro;L</td><td>4.5 - 10.0</td><td class="normal">Normal</td></tr>
                            <tr><td>Platelets</td><td>250 x10&sup3;/&micro;L</td><td>150 - 450</td><td class="normal">Normal</td></tr>
                            <tr><td>RBC</td><td>4.9 x10&#8310;/&micro;L</td><td>4.5 - 5.9</td><td class="normal">Normal</td></tr>
                            <tr><td>Hematocrit</td><td>41%</td><td>40 - 50</td><td class="normal">Normal</td></tr>
                            <tr><td>MCV</td><td>88 fL</td><td>80 - 96</td><td class="normal">Normal</td></tr>
                            <tr><td>MCH</td><td>29 pg</td><td>27 - 33</td><td class="normal">Normal</td></tr>
                            <tr><td>MCHC</td><td>34 g/dL</td><td>32 - 36</td><td class="normal">Normal</td></tr>
                        </tbody>
                    </table>
                </div>

                <p class="lab-section-label">Result Interpretation</p>

                <div class="lab-interpretation-btns">
                    <button class="interp-btn normal active">Normal</button>
                    <button class="interp-btn abnormal">Abnormal</button>
                    <button class="interp-btn critical">Critical</button>
                </div>

                <p class="lab-section-label">Doctor's Notes</p>
                <div class="lab-notes-box">
                    Patient is in good condition. No further action required.
                </div>

                <div class="lab-signoff">
                    <div>
                        <p class="lab-signoff-label">Released By:</p>
                        <div class="lab-signoff-person">
                            <img src="https://ui-avatars.com/api/?name=Maria+Santos&background=ECFDF5&color=0AA66A" alt="">
                            <div>
                                <h6>Maria Santos, RMT</h6>
                                <small>Medical Technologist</small>
                            </div>
                        </div>
                    </div>
                    <div>
                        <p class="lab-signoff-label">Verified By:</p>
                        <div class="lab-signoff-person">
                            <img src="https://ui-avatars.com/api/?name=Maria+Santos&background=ECFDF5&color=0AA66A" alt="">
                            <div>
                                <h6>Dr. Maria Santos</h6>
                                <small>Pathologist</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="lab-preview-actions">
                    <button class="btn-lab-secondary"><i class="fa-solid fa-download"></i> Download PDF</button>
                    <button class="btn-lab-secondary"><i class="fa-solid fa-print"></i> Print Report</button>
                    <button class="btn-lab-primary"><i class="fa-solid fa-paper-plane"></i> Send to EMR</button>
                </div>

            </div>

        </div>

    </div>

    <div class="analytics-card mb-4">
        <div class="analytics-header">
            <h4>Recent Laboratory Activities</h4>
            <a href="#" class="card-link-more small-link">View All Activities</a>
        </div>

        <div class="lab-activity-strip">

            <div class="lab-activity-item">
                <div class="activity-icon green-soft"><i class="fa-solid fa-flask"></i></div>
                <div class="activity-text">
                    <h6>CBC Result Released</h6>
                    <p>Juan Dela Cruz</p>
                    <span class="activity-time">10 mins ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon purple-soft"><i class="fa-solid fa-file-medical"></i></div>
                <div class="activity-text">
                    <h6>Blood Chemistry Uploaded</h6>
                    <p>Pedro Gomez</p>
                    <span class="activity-time">18 mins ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon blue-soft"><i class="fa-solid fa-vial-circle-check"></i></div>
                <div class="activity-text">
                    <h6>Urinalysis Verified</h6>
                    <p>Maria Reyes</p>
                    <span class="activity-time">35 mins ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon red-soft"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <div class="activity-text">
                    <h6>Critical Result Sent</h6>
                    <p>Lito Ramirez</p>
                    <span class="activity-time">52 mins ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon orange-soft"><i class="fa-solid fa-droplet"></i></div>
                <div class="activity-text">
                    <h6>Lipid Profile Completed</h6>
                    <p>Ana Lopez</p>
                    <span class="activity-time">1 hour ago</span>
                </div>
            </div>

            <div class="lab-activity-item">
                <div class="activity-icon green-soft"><i class="fa-solid fa-bacterium"></i></div>
                <div class="activity-text">
                    <h6>Microbiology Result Released</h6>
                    <p>Ramon Cruz</p>
                    <span class="activity-time">1 hour ago</span>
                </div>
            </div>

        </div>
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/laboratory-results.js') }}"></script>
@endpush