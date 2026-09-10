@extends('layouts.app')

@section('title', 'Operational Analytics')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/operational-analytics.css') }}">
@endpush

@section('content')

    <div class="oa-header-row">
        <div>
            <div class="oa-title-row">
                <h1 class="oa-title">Operational Analytics</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Healthcare Analytics</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Operational Analytics</span>
            </p>
        </div>

        <div class="oa-header-actions">
            <span class="oa-date-range"><i class="fa-regular fa-calendar"></i> May 01, 2026 &ndash; May 31, 2026</span>
            <span class="oa-compare-range"><i class="fa-solid fa-arrows-left-right"></i> Compare to: Apr 01 - Apr 30, 2026</span>
            <button class="btn-oa-outline" data-no-global-action><i class="fa-solid fa-filter"></i> Filter</button>
            <button class="btn-oa-primary" data-no-global-action onclick="window.location.href='{{ route('analytics.reports') }}'"><i class="fa-solid fa-download"></i> Export Report</button>
        </div>
    </div>

    <p class="oa-subtitle">Monitor and analyze hospital operations, capacity, and efficiency metrics.</p>

    <div class="oa-kpi-strip seven">

        <div class="oa-kpi-card">
            <div class="oa-kpi-icon green"><i class="fa-solid fa-user-plus"></i></div>
            <p class="oa-kpi-label">Total Admissions</p>
            <h3 class="oa-kpi-value">{{ number_format($stats['admissions']) }}</h3>
            @php $d = $deltas['admissions'] ?? 0; @endphp
            <div class="oa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="oa-kpi-spark"><canvas id="sparkAdmissions"></canvas></div>
        </div>

        <div class="oa-kpi-card">
            <div class="oa-kpi-icon blue"><i class="fa-regular fa-file-lines"></i></div>
            <p class="oa-kpi-label">Total Discharges</p>
            <h3 class="oa-kpi-value">{{ number_format($stats['discharges']) }}</h3>
            @php $d = $deltas['discharges'] ?? 0; @endphp
            <div class="oa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="oa-kpi-spark"><canvas id="sparkDischarges"></canvas></div>
        </div>

        <div class="oa-kpi-card">
            <div class="oa-kpi-icon violet"><i class="fa-solid fa-bed"></i></div>
            <p class="oa-kpi-label">Average Length of Stay</p>
            <h3 class="oa-kpi-value">{{ $stats['avg_length_of_stay'] }} days</h3>
            @php $d = $deltas['avg_length_of_stay'] ?? 0; @endphp
            <div class="oa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} days <span>vs previous period</span></div>
            <div class="oa-kpi-spark"><canvas id="sparkALOS"></canvas></div>
        </div>

        <div class="oa-kpi-card">
            <div class="oa-kpi-icon orange"><i class="fa-solid fa-bed-pulse"></i></div>
            <p class="oa-kpi-label">Bed Occupancy Rate</p>
            <h3 class="oa-kpi-value">{{ $stats['bed_occupancy'] }}%</h3>
            @php $d = $deltas['bed_occupancy'] ?? 0; @endphp
            <div class="oa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} pp <span>vs previous period</span></div>
            <div class="oa-kpi-spark"><canvas id="sparkBedOcc"></canvas></div>
        </div>

        <div class="oa-kpi-card">
            <div class="oa-kpi-icon pink"><i class="fa-solid fa-truck-medical"></i></div>
            <p class="oa-kpi-label">ER Utilization Rate</p>
            <h3 class="oa-kpi-value">{{ $stats['er_utilization'] }}%</h3>
            @php $d = $deltas['er_utilization'] ?? 0; @endphp
            <div class="oa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} pp <span>vs previous period</span></div>
            <div class="oa-kpi-spark"><canvas id="sparkErUtil"></canvas></div>
        </div>

        <div class="oa-kpi-card">
            <div class="oa-kpi-icon teal"><i class="fa-solid fa-scissors"></i></div>
            <p class="oa-kpi-label">Surgery Utilization</p>
            <h3 class="oa-kpi-value">{{ $stats['surgery_utilization'] }}%</h3>
            @php $d = $deltas['surgery_utilization'] ?? 0; @endphp
            <div class="oa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} pp <span>vs previous period</span></div>
            <div class="oa-kpi-spark"><canvas id="sparkSurgeryUtil"></canvas></div>
        </div>

        <div class="oa-kpi-card">
            <div class="oa-kpi-icon cyan"><i class="fa-solid fa-rotate"></i></div>
            <p class="oa-kpi-label">Patient Turnover Rate</p>
            <h3 class="oa-kpi-value">{{ $stats['turnover'] }}%</h3>
            @php $d = $deltas['turnover'] ?? 0; @endphp
            <div class="oa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} pp <span>vs previous period</span></div>
            <div class="oa-kpi-spark"><canvas id="sparkTurnover"></canvas></div>
        </div>

    </div>

    <div class="oa-charts-row">

        <div class="oa-chart-card wide">
            <div class="oa-chart-header">
                <h4>Admissions vs Discharges Trend</h4>
                <select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select>
            </div>
            <div class="oa-trend-chart-wrap">
                <canvas id="admissionsDischargesChart"></canvas>
            </div>
            <div class="oa-chart-legend">
                <span><span class="dot" style="background:var(--primary);"></span> Admissions</span>
                <span><span class="dot" style="background:#0B3D2E;"></span> Discharges</span>
            </div>
        </div>

        <div class="oa-chart-card">
            <div class="oa-chart-header"><h4>Average Length of Stay by Department</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <ul class="oa-bar-list">
                <li class="oa-bar-row"><span class="oa-bar-label">Intensive Care Unit</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:100%;"></span></div><span class="oa-bar-amount">6.8 days</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">Cardiology</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:82%;"></span></div><span class="oa-bar-amount">5.6 days</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">Surgery</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:72%;"></span></div><span class="oa-bar-amount">4.9 days</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">Internal Medicine</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:63%;"></span></div><span class="oa-bar-amount">4.3 days</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">Pediatrics</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:47%;"></span></div><span class="oa-bar-amount">3.2 days</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">OB-GYN</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:41%;"></span></div><span class="oa-bar-amount">2.8 days</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">Orthopedics</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:38%;"></span></div><span class="oa-bar-amount">2.6 days</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">ER / Emergency</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:22%;"></span></div><span class="oa-bar-amount">1.5 days</span></li>
            </ul>
        </div>

        <div class="oa-chart-card">
            <div class="oa-chart-header"><h4>Bed Occupancy Rate by Unit</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="table-responsive">
                <table class="oa-mini-table">
                    <thead><tr><th>Unit</th><th>Occ.</th><th>Cap.</th><th>Rate</th></tr></thead>
                    <tbody>
                        <tr><td>Medical Ward</td><td>124</td><td>150</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:82.7%;"></span></div><span>82.7%</span></div></td></tr>
                        <tr><td>Surgical Ward</td><td>98</td><td>120</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:81.7%;"></span></div><span>81.7%</span></div></td></tr>
                        <tr><td>ICU</td><td>24</td><td>30</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:80.0%;"></span></div><span>80.0%</span></div></td></tr>
                        <tr><td>Pediatrics</td><td>36</td><td>50</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:72.0%;"></span></div><span>72.0%</span></div></td></tr>
                        <tr><td>Maternity</td><td>28</td><td>40</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:70.0%;"></span></div><span>70.0%</span></div></td></tr>
                        <tr><td>NICU</td><td>16</td><td>20</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:80.0%;"></span></div><span>80.0%</span></div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="oa-chart-card">
            <div class="oa-chart-header"><h4>Capacity Overview</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>

            <ul class="oa-capacity-list">
                <li>
                    <div class="oa-mini-donut-wrap"><canvas id="capBedOccDonut"></canvas></div>
                    <div><p>Bed Occupancy Rate</p><strong>{{ $stats['bed_occupancy'] }}%</strong><span class="delta up">&#8593; 3.2 pp vs Apr 01-30</span></div>
                </li>
                <li>
                    <div class="oa-mini-donut-wrap"><canvas id="capIcuOccDonut"></canvas></div>
                    <div><p>ICU Occupancy Rate</p><strong>80%</strong><span class="delta up">&#8593; 4.1 pp vs Apr 01-30</span></div>
                </li>
                <li>
                    <div class="oa-mini-donut-wrap"><canvas id="capErUtilDonut"></canvas></div>
                    <div><p>ER Utilization Rate</p><strong>{{ $stats['er_utilization'] }}%</strong><span class="delta up">&#8593; 4.7 pp vs Apr 01-30</span></div>
                </li>
                <li>
                    <div class="oa-mini-donut-wrap"><canvas id="capOrUtilDonut"></canvas></div>
                    <div><p>OR Utilization Rate</p><strong>{{ $stats['surgery_utilization'] }}%</strong><span class="delta up">&#8593; 2.6 pp vs Apr 01-30</span></div>
                </li>
            </ul>
        </div>

    </div>

    <div class="oa-bottom-row">

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Operating Room Utilization</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="oa-donut-wrap">
                <canvas id="orUtilizationDonut"></canvas>
                <div class="oa-donut-center"><strong>{{ $stats['surgery_utilization'] }}%</strong><p>Utilization</p></div>
            </div>
            <ul class="oa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Total OR Hours</span><strong>480 hrs</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>Utilized Hours</span><strong>346 hrs</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>Available Hours</span><strong>134 hrs</strong></li>
                <li><span class="lbl"><span class="dot" style="background:var(--danger-red);"></span>Cancelled Hours</span><strong>28 hrs (5.8%)</strong></li>
            </ul>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Procedure Counts by Type</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="table-responsive">
                <table class="oa-mini-table">
                    <thead><tr><th>Procedure Type</th><th>Count</th><th>%</th></tr></thead>
                    <tbody>
                        <tr><td>Surgical Procedures</td><td>256</td><td>35.4%</td></tr>
                        <tr><td>Diagnostic Procedures</td><td>218</td><td>30.1%</td></tr>
                        <tr><td>Therapeutic Procedures</td><td>168</td><td>23.2%</td></tr>
                        <tr><td>Minor Procedures</td><td>82</td><td>11.3%</td></tr>
                    </tbody>
                </table>
            </div>
            <a href="{{ route('analytics.reports') }}" class="oa-view-report-link">View All Procedures <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>ER Performance Overview</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>

            <div class="oa-stat-grid-2x2">
                <div><p>Average Waiting Time</p><strong>1h 24m</strong><span class="delta up">&#8595; 12m vs Apr 01-30</span></div>
                <div><p>Patients Seen</p><strong>2,184</strong><span class="delta up">&#8593; 8.2% vs Apr 01-30</span></div>
                <div><p>Patients Admitted</p><strong>584</strong><span class="delta up">&#8593; 9.7% vs Apr 01-30</span></div>
                <div><p>Left Without Being Seen</p><strong>126</strong><span class="delta up">&#8595; 5.6% vs Apr 01-30</span></div>
            </div>
            <a href="{{ route('analytics.operational') }}" class="oa-view-report-link">View ER Analytics <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Discharge Process Overview</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>

            <ul class="oa-icon-stat-list">
                <li><span class="icon"><i class="fa-regular fa-clock"></i></span><div><p>Average Discharge Time</p><strong>2h 15m</strong></div><span class="delta up">&#8595; 18m</span></li>
                <li><span class="icon"><i class="fa-solid fa-circle-check"></i></span><div><p>Discharge Before 12 PM</p><strong>62%</strong></div><span class="delta up">&#8593; 5.4 pp</span></li>
                <li><span class="icon"><i class="fa-regular fa-hourglass-half"></i></span><div><p>Pending Discharges</p><strong>48</strong></div><span class="delta up">&#8595; 12</span></li>
            </ul>
            <a href="{{ route('billing.discharge-clearance') }}" class="oa-view-report-link">View Discharge Analytics <i class="fa-solid fa-arrow-right"></i></a>
        </div>

    </div>

    <div class="oa-bottom-row">

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Department Operational Score</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="table-responsive">
                <table class="oa-mini-table">
                    <thead><tr><th>Department</th><th>Score</th><th>Key Driver</th></tr></thead>
                    <tbody>
                        <tr><td>Cardiology</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:92%;"></span></div><span>92</span></div></td><td>Low readmission, optimal LOS</td></tr>
                        <tr><td>Surgery</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:88%;"></span></div><span>88</span></div></td><td>High OR utilization</td></tr>
                        <tr><td>Internal Medicine</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:85%;"></span></div><span>85</span></div></td><td>Improved discharge process</td></tr>
                        <tr><td>Pediatrics</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:81%;"></span></div><span>81</span></div></td><td>Bed utilization</td></tr>
                        <tr><td>OB-GYN</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:78%;"></span></div><span>78</span></div></td><td>Patient turnover rate</td></tr>
                        <tr><td>ER / Emergency</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill orange" style="width:74%;"></span></div><span>74</span></div></td><td>High waiting time</td></tr>
                    </tbody>
                </table>
            </div>
            <a href="{{ route('analytics.reports') }}" class="oa-view-report-link">View All Departments <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Alerts &amp; Notifications</h4></div>

            <ul class="oa-alert-list">
                <li class="oa-alert-item danger"><i class="fa-solid fa-triangle-exclamation"></i><div><p>ICU occupancy is above 80% (80.0%).</p><span>Consider capacity management.</span></div><small>10 min ago</small></li>
                <li class="oa-alert-item warning"><i class="fa-solid fa-triangle-exclamation"></i><div><p>ER waiting time is above target (1h 24m).</p><span>Target: 60 minutes.</span></div><small>15 min ago</small></li>
                <li class="oa-alert-item info"><i class="fa-solid fa-circle-info"></i><div><p>4 discharges are pending more than 24 hours.</p><span>Follow up for discharge clearance.</span></div><small>1 hour ago</small></li>
                <li class="oa-alert-item success"><i class="fa-solid fa-circle-check"></i><div><p>All operating rooms are scheduled at &gt;70% utilization.</p><span>Great job maintaining efficiency.</span></div><small>2 hours ago</small></li>
            </ul>
            <a href="{{ route('admin.activity-logs') }}" class="oa-view-report-link">View All Alerts <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Patient Flow Summary</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>

            <div class="oa-flow-diagram">
                <div class="oa-flow-box"><strong>{{ number_format($stats['admissions']) }}</strong><p>Admissions</p></div>
                <i class="fa-solid fa-arrow-right"></i>
                <div class="oa-flow-box"><strong>{{ number_format($stats['discharges']) }}</strong><p>Discharges</p></div>
                <i class="fa-solid fa-arrow-right"></i>
                <div class="oa-flow-box"><strong>46</strong><p>In-House</p></div>
            </div>
            <div class="oa-flow-diagram sub">
                <div class="oa-flow-box small"><strong>584</strong><p>From ER<br>46.5%</p></div>
                <div class="oa-flow-box small"><strong>672</strong><p>From OPD<br>53.5%</p></div>
                <div class="oa-flow-box small"><strong>{{ $stats['avg_length_of_stay'] }}</strong><p>Average LOS<br>Days</p></div>
            </div>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Patient Turnover Rate by Department</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <ul class="oa-bar-list">
                <li class="oa-bar-row"><span class="oa-bar-label">Pediatrics</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:100%;"></span></div><span class="oa-bar-amount">24.6%</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">OB-GYN</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:90%;"></span></div><span class="oa-bar-amount">22.1%</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">Surgery</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:77%;"></span></div><span class="oa-bar-amount">18.9%</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">Internal Medicine</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:68%;"></span></div><span class="oa-bar-amount">16.8%</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">Cardiology</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:64%;"></span></div><span class="oa-bar-amount">15.7%</span></li>
                <li class="oa-bar-row"><span class="oa-bar-label">ER / Emergency</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:50%;"></span></div><span class="oa-bar-amount">12.4%</span></li>
            </ul>
            <a href="{{ route('analytics.reports') }}" class="oa-view-report-link">View Turnover Analytics <i class="fa-solid fa-arrow-right"></i></a>
        </div>

    </div>

    <div class="oa-footer-bar">
        <span><i class="fa-solid fa-clock"></i> Data Last Updated: {{ now()->format('M j, Y h:i A') }} <i class="fa-solid fa-rotate"></i></span>
        <span><span class="oa-live-dot"></span> Auto-refresh is on</span>
        <span class="right">All data is based on the selected date range and may vary from real-time operational data.</span>
    </div>

@endsection

@push('scripts')
    <script>
        window.oaChartData = {
            labels: @json($chartLabels ?? []),
            admissions: @json($chartAdmissions ?? []),
            discharges: @json($chartDischarges ?? [])
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/operational-analytics.js') }}"></script>
@endpush