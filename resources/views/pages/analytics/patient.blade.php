@extends('layouts.app')

@section('title', 'Patient Analytics')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/patient-analytics.css') }}">
@endpush

@section('content')

    <div class="pa-header-row">
        <div>
            <div class="pa-title-row">
                <h1 class="pa-title">Patient Analytics</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Healthcare Analytics</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Patient Analytics</span>
            </p>
        </div>

        <div class="pa-header-actions">
            <span class="pa-date-range"><i class="fa-regular fa-calendar"></i> May 01, 2026 &ndash; May 31, 2026</span>
            <span class="pa-compare-range"><i class="fa-solid fa-arrows-left-right"></i> Compare to: Apr 01 - Apr 30, 2026</span>
            <button class="btn-pa-outline" data-no-global-action><i class="fa-solid fa-filter"></i> Filter</button>
            <button class="btn-pa-primary" data-no-global-action onclick="window.location.href='{{ route('analytics.reports') }}'"><i class="fa-solid fa-download"></i> Export Report</button>
        </div>
    </div>

    <p class="pa-subtitle">Comprehensive insights into patient population, demographics, and utilization.</p>

    <div class="pa-kpi-strip">

        <div class="pa-kpi-card">
            <div class="pa-kpi-icon green"><i class="fa-solid fa-users"></i></div>
            <p class="pa-kpi-label">Total Registered Patients</p>
            <h3 class="pa-kpi-value">{{ number_format($stats['total_patients']) }}</h3>
            <div class="pa-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> {{ $stats['growth'] }}% <span>vs Apr 01 - Apr 30</span></div>
            <div class="pa-kpi-spark"><canvas id="sparkTotalPatients"></canvas></div>
        </div>

        <div class="pa-kpi-card">
            <div class="pa-kpi-icon blue"><i class="fa-solid fa-user-plus"></i></div>
            <p class="pa-kpi-label">New Patients</p>
            <h3 class="pa-kpi-value">{{ number_format($stats['new_patients']) }}</h3>
            @php $d = $deltas['total_patients'] ?? 0; @endphp
            <div class="pa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="pa-kpi-spark"><canvas id="sparkNewPatients"></canvas></div>
        </div>

        <div class="pa-kpi-card">
            <div class="pa-kpi-icon violet"><i class="fa-solid fa-heart-pulse"></i></div>
            <p class="pa-kpi-label">Active Patients</p>
            <h3 class="pa-kpi-value">{{ number_format($stats['active_patients']) }}</h3>
            @php $d = $deltas['active_patients'] ?? 0; @endphp
            <div class="pa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="pa-kpi-spark"><canvas id="sparkActivePatients"></canvas></div>
        </div>

        <div class="pa-kpi-card">
            <div class="pa-kpi-icon orange"><i class="fa-solid fa-rotate"></i></div>
            <p class="pa-kpi-label">Returning Patients</p>
            <h3 class="pa-kpi-value">{{ number_format($stats['returning_patients']) }}</h3>
            @php $d = $deltas['returning_patients'] ?? 0; @endphp
            <div class="pa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="pa-kpi-spark"><canvas id="sparkReturningPatients"></canvas></div>
        </div>

        <div class="pa-kpi-card">
            <div class="pa-kpi-icon teal"><i class="fa-solid fa-fingerprint"></i></div>
            <p class="pa-kpi-label">Unique Patients</p>
            <h3 class="pa-kpi-value">{{ number_format($stats['unique_patients']) }}</h3>
            @php $d = $deltas['unique_patients'] ?? 0; @endphp
            <div class="pa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="pa-kpi-spark"><canvas id="sparkUniquePatients"></canvas></div>
        </div>

        <div class="pa-kpi-card">
            <div class="pa-kpi-icon pink"><i class="fa-solid fa-chart-column"></i></div>
            <p class="pa-kpi-label">Patient Growth (MoM)</p>
            <h3 class="pa-kpi-value">{{ $stats['growth'] }}%</h3>
            @php $d = $deltas['growth_change'] ?? 0; @endphp
            <div class="pa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} pp <span>vs previous period</span></div>
            <div class="pa-kpi-spark"><canvas id="sparkGrowth"></canvas></div>
        </div>

    </div>

    <div class="pa-charts-row">

        <div class="pa-chart-card wide">
            <div class="pa-chart-header">
                <h4>Patient Trend</h4>
                <select class="pa-period-select" onchange="window.location.href='{{ route('analytics.patient') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select>
            </div>
            <div class="pa-trend-chart-wrap">
                <canvas id="patientTrendChart"></canvas>
            </div>
            <div class="pa-chart-legend">
                <span><span class="dot" style="background:var(--primary);"></span> New Patients</span>
                <span><span class="dot" style="background:#0FA98A;"></span> Returning Patients</span>
                <span><span class="dot" style="background:#2563EB;"></span> Active Patients</span>
            </div>
        </div>

        <div class="pa-chart-card">
            <div class="pa-chart-header">
                <h4>Patients by Age Group</h4>
                <select class="pa-period-select" onchange="window.location.href='{{ route('analytics.patient') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select>
            </div>
            <div class="pa-donut-wrap">
                <canvas id="ageGroupDonut"></canvas>
                <div class="pa-donut-center"><strong>12,482</strong><p>Total Patients</p></div>
            </div>
            <ul class="pa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>0 - 17 years</span><strong>1,584 (12.7%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#7C5CFC;"></span>18 - 30 years</span><strong>2,415 (19.3%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#D97706;"></span>31 - 45 years</span><strong>3,214 (25.7%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>46 - 60 years</span><strong>3,026 (24.2%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>61 - 75 years</span><strong>1,632 (13.1%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>76 years and above</span><strong>611 (4.9%)</strong></li>
            </ul>
        </div>

        <div class="pa-chart-card">
            <div class="pa-chart-header">
                <h4>Patients by Gender</h4>
            </div>
            <div class="pa-donut-wrap">
                <canvas id="genderDonut"></canvas>
            </div>
            <ul class="pa-mini-legend">
                <li><span class="lbl"><i class="fa-solid fa-mars" style="color:#2563EB;width:9px;"></i>Male</span><strong>6,821 (54.7%)</strong></li>
                <li><span class="lbl"><i class="fa-solid fa-venus" style="color:#E0538A;width:9px;"></i>Female</span><strong>5,661 (45.3%)</strong></li>
            </ul>
        </div>

        <div class="pa-chart-card">
            <div class="pa-chart-header">
                <h4>Patient Overview</h4>
            </div>
            <ul class="pa-overview-list">
                <li><i class="fa-regular fa-clock"></i><span>Average Age</span><strong>43.6 years</strong></li>
                <li><i class="fa-solid fa-chart-simple"></i><span>Median Age</span><strong>41 years</strong></li>
                <li><i class="fa-solid fa-venus-mars"></i><span>Male to Female Ratio</span><strong>1.20 : 1</strong></li>
                <li><i class="fa-solid fa-hospital-user"></i><span>Average Visits per Patient</span><strong>2.7</strong></li>
                <li><i class="fa-solid fa-user-check"></i><span>New Patient Conversion Rate</span><strong>18.6%</strong></li>
                <li><i class="fa-solid fa-notes-medical"></i><span>Chronic Condition Patients</span><strong>4,256 (34.1%)</strong></li>
            </ul>
        </div>

    </div>

    <div class="pa-bottom-row">

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Top 8 Diagnoses <span class="sub">(by Patient Count)</span></h4></div>
            <div class="table-responsive">
                <table class="pa-mini-table">
                    <thead><tr><th>#</th><th>Diagnosis</th><th>Patients</th><th>%</th></tr></thead>
                    <tbody>
                        <tr><td>1</td><td>Hypertension</td><td>842</td><td>6.7%</td></tr>
                        <tr><td>2</td><td>Diabetes Mellitus</td><td>689</td><td>5.5%</td></tr>
                        <tr><td>3</td><td>Acute Respiratory Infection</td><td>456</td><td>3.7%</td></tr>
                        <tr><td>4</td><td>Pneumonia</td><td>412</td><td>3.3%</td></tr>
                        <tr><td>5</td><td>Urinary Tract Infection</td><td>389</td><td>3.1%</td></tr>
                        <tr><td>6</td><td>Heart Failure</td><td>377</td><td>3.0%</td></tr>
                        <tr><td>7</td><td>Gastroenteritis</td><td>352</td><td>2.8%</td></tr>
                        <tr><td>8</td><td>Asthma</td><td>298</td><td>2.4%</td></tr>
                    </tbody>
                </table>
            </div>
            <a href="{{ route('analytics.reports') }}" class="pa-view-report-link">View All Diagnoses <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Patients by Department <span class="sub">(Utilization)</span></h4></div>
            <div class="table-responsive">
                <table class="pa-mini-table">
                    <thead><tr><th>Department</th><th>Patients</th><th>%</th></tr></thead>
                    <tbody>
                        <tr><td>Internal Medicine</td><td>2,856</td><td>22.9%</td></tr>
                        <tr><td>Pediatrics</td><td>1,942</td><td>15.6%</td></tr>
                        <tr><td>OB-GYN</td><td>1,821</td><td>14.6%</td></tr>
                        <tr><td>Surgery</td><td>1,584</td><td>12.7%</td></tr>
                        <tr><td>Cardiology</td><td>1,256</td><td>10.1%</td></tr>
                        <tr><td>Orthopedics</td><td>986</td><td>7.9%</td></tr>
                        <tr><td>Dermatology</td><td>642</td><td>5.2%</td></tr>
                        <tr><td>Neurology</td><td>512</td><td>4.1%</td></tr>
                    </tbody>
                </table>
            </div>
            <a href="{{ route('analytics.reports') }}" class="pa-view-report-link">View All Departments <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Patient Origin <span class="sub">(Top Locations)</span></h4></div>
            <div class="table-responsive">
                <table class="pa-mini-table">
                    <thead><tr><th>Location</th><th>Patients</th><th>%</th></tr></thead>
                    <tbody>
                        <tr><td>City Proper</td><td>4,856</td><td>38.9%</td></tr>
                        <tr><td>North District</td><td>2,145</td><td>17.2%</td></tr>
                        <tr><td>South District</td><td>1,986</td><td>15.9%</td></tr>
                        <tr><td>East District</td><td>1,482</td><td>11.9%</td></tr>
                        <tr><td>West District</td><td>1,026</td><td>8.2%</td></tr>
                        <tr><td>Rural Areas</td><td>987</td><td>7.9%</td></tr>
                    </tbody>
                </table>
            </div>
            <a href="{{ route('analytics.reports') }}" class="pa-view-report-link">View All Locations <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Insurance Coverage</h4></div>
            <ul class="pa-bar-list">
                <li class="pa-bar-row"><span class="pa-bar-label">PhilHealth</span><div class="pa-bar-track"><span class="pa-bar-fill" style="width:100%;"></span></div><span class="pa-bar-amount">6,842 <span class="pct">(54.8%)</span></span></li>
                <li class="pa-bar-row"><span class="pa-bar-label">Private Insurance</span><div class="pa-bar-track"><span class="pa-bar-fill" style="width:48%;"></span></div><span class="pa-bar-amount">3,256 <span class="pct">(26.1%)</span></span></li>
                <li class="pa-bar-row"><span class="pa-bar-label">HMO</span><div class="pa-bar-track"><span class="pa-bar-fill" style="width:23%;"></span></div><span class="pa-bar-amount">1,584 <span class="pct">(12.7%)</span></span></li>
                <li class="pa-bar-row"><span class="pa-bar-label">Out-of-Pocket</span><div class="pa-bar-track"><span class="pa-bar-fill" style="width:12%;"></span></div><span class="pa-bar-amount">786 <span class="pct">(6.3%)</span></span></li>
                <li class="pa-bar-row"><span class="pa-bar-label">Others</span><div class="pa-bar-track"><span class="pa-bar-fill" style="width:1%;"></span></div><span class="pa-bar-amount">14 <span class="pct">(0.1%)</span></span></li>
            </ul>
            <a href="{{ route('analytics.reports') }}" class="pa-view-report-link">View Insurance Analytics <i class="fa-solid fa-arrow-right"></i></a>
        </div>

    </div>

    <div class="pa-bottom-row">

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Patient Visit Frequency</h4><select class="pa-period-select" onchange="window.location.href='{{ route('analytics.patient') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="pa-donut-wrap">
                <canvas id="visitFrequencyDonut"></canvas>
                <div class="pa-donut-center"><strong>12,482</strong><p>Total Patients</p></div>
            </div>
            <ul class="pa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>1 Visit</span><strong>5,124 (41.1%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>2 - 3 Visits</span><strong>4,256 (34.1%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#D97706;"></span>4 - 6 Visits</span><strong>2,145 (17.2%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#DC2626;"></span>7 or more Visits</span><strong>957 (7.6%)</strong></li>
            </ul>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Patient Retention Cohort <span class="sub">(by Month of First Visit)</span></h4></div>
            <div class="table-responsive">
                <table class="pa-cohort-table">
                    <thead><tr><th>Cohort</th><th>M1</th><th>M2</th><th>M3</th><th>M4</th><th>M5</th><th>M6</th></tr></thead>
                    <tbody>
                        <tr><td>Dec 2025</td><td class="c5">100%</td><td class="c3">63%</td><td class="c2">47%</td><td class="c1">38%</td><td class="c1">31%</td><td class="c1">26%</td></tr>
                        <tr><td>Jan 2026</td><td class="c5">100%</td><td class="c3">64%</td><td class="c2">48%</td><td class="c1">37%</td><td class="c1">30%</td><td>&ndash;</td></tr>
                        <tr><td>Feb 2026</td><td class="c5">100%</td><td class="c3">65%</td><td class="c2">49%</td><td class="c1">36%</td><td>&ndash;</td><td>&ndash;</td></tr>
                        <tr><td>Mar 2026</td><td class="c5">100%</td><td class="c3">67%</td><td class="c2">51%</td><td>&ndash;</td><td>&ndash;</td><td>&ndash;</td></tr>
                        <tr><td>Apr 2026</td><td class="c5">100%</td><td>&ndash;</td><td>&ndash;</td><td>&ndash;</td><td>&ndash;</td><td>&ndash;</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="pa-cohort-note">Darker green indicates higher patient retention.</p>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>New vs Returning Patients</h4><select class="pa-period-select" onchange="window.location.href='{{ route('analytics.patient') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="pa-donut-wrap">
                <canvas id="newVsReturningDonut"></canvas>
                <div class="pa-donut-center"><strong>12,482</strong><p>Total Patients</p></div>
            </div>
            <ul class="pa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>New Patients</span><strong>1,256 (10.1%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>Returning Patients</span><strong>2,586 (20.7%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>Existing Patients</span><strong>8,640 (69.2%)</strong></li>
            </ul>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Quick Filters</h4></div>

            <div class="pa-quick-filter-field">
                <label>Department</label>
                <select class="pa-select"><option>All Departments</option></select>
            </div>

            <div class="pa-quick-filter-field">
                <label>Age Group</label>
                <select class="pa-select"><option>All Age Groups</option></select>
            </div>

            <div class="pa-quick-filter-field">
                <label>Gender</label>
                <select class="pa-select"><option>All Genders</option></select>
            </div>

            <div class="pa-quick-filter-field">
                <label>Insurance</label>
                <select class="pa-select"><option>All Insurance Types</option></select>
            </div>

            <button class="btn-pa-apply"><i class="fa-solid fa-magnifying-glass"></i> Apply Filters</button>
        </div>

    </div>

@endsection

@push('scripts')
    <script>
        window.paChartData = {
            labels: @json($chartLabels ?? []),
            newPatients: @json($chartNew ?? []),
            returningPatients: @json($chartReturning ?? [])
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/patient-analytics.js') }}"></script>
@endpush