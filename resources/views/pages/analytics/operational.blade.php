@extends('layouts.app')

@section('title', 'Operational Analytics')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/operational-analytics.css') }}">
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
            <span class="oa-date-range"><i class="fa-regular fa-calendar"></i> {{ $rangeLabel ?? '' }}</span>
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
            <p class="oa-kpi-label">Emergency Admissions Share</p>
            <h3 class="oa-kpi-value">{{ $stats['er_utilization'] }}%</h3>
            @php $d = $deltas['er_utilization'] ?? 0; @endphp
            <div class="oa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} pp <span>vs previous period</span></div>
            <div class="oa-kpi-spark"><canvas id="sparkErUtil"></canvas></div>
        </div>

        <div class="oa-kpi-card">
            <div class="oa-kpi-icon teal"><i class="fa-solid fa-scissors"></i></div>
            <p class="oa-kpi-label">Surgery Admissions Share</p>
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
                @forelse ($deptStats as $dept)
                    <li class="oa-bar-row"><span class="oa-bar-label">{{ $dept['name'] }}</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:{{ $deptAlosMax > 0 ? round($dept['alos'] / $deptAlosMax * 100) : 0 }}%;"></span></div><span class="oa-bar-amount">{{ $dept['alos'] }} days</span></li>
                @empty
                    <li class="oa-bar-row"><span class="oa-bar-label">No completed stays yet</span></li>
                @endforelse
            </ul>
        </div>

        {{-- "Bed Occupancy Rate by Unit" removed. All six rows were literal markup
             (Medical Ward 124/150, ICU 24/30, NICU 16/20, ...) against a
             hospital with no ward, bed or census table. bedCapacity() is one
             hospital-wide setting, so a per-unit rate has no denominator. The
             hospital-wide Bed Occupancy Rate in the Capacity Overview below it
             is live and stays. --}}

        <div class="oa-chart-card">
            <div class="oa-chart-header"><h4>Capacity Overview</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>

            <ul class="oa-capacity-list">
                <li>
                    <div class="oa-mini-donut-wrap"><canvas id="capBedOccDonut"></canvas></div>
                    @php $d = $deltas['bed_occupancy'] ?? 0; @endphp
                    <div><p>Bed Occupancy Rate</p><strong>{{ $stats['bed_occupancy'] }}%</strong><span class="delta {{ $d >= 0 ? 'up' : 'down' }}">{{ $d >= 0 ? '&#8593;' : '&#8595;' }} {{ abs($d) }} pp vs previous period</span></div>
                </li>
                {{-- ICU Occupancy removed: no census source, as above. --}}
                <li>
                    <div class="oa-mini-donut-wrap"><canvas id="capErUtilDonut"></canvas></div>
                    @php $d = $deltas['er_utilization'] ?? 0; @endphp
                    <div><p>Emergency Admissions Share</p><strong>{{ $stats['er_utilization'] }}%</strong><span class="delta {{ $d >= 0 ? 'up' : 'down' }}">{{ $d >= 0 ? '&#8593;' : '&#8595;' }} {{ abs($d) }} pp vs previous period</span></div>
                </li>
                <li>
                    <div class="oa-mini-donut-wrap"><canvas id="capOrUtilDonut"></canvas></div>
                    @php $d = $deltas['surgery_utilization'] ?? 0; @endphp
                    <div><p>Surgery Admissions Share</p><strong>{{ $stats['surgery_utilization'] }}%</strong><span class="delta {{ $d >= 0 ? 'up' : 'down' }}">{{ $d >= 0 ? '&#8593;' : '&#8595;' }} {{ abs($d) }} pp vs previous period</span></div>
                </li>
            </ul>
        </div>

    </div>

    <div class="oa-bottom-row">

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Surgery Admissions</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="oa-donut-wrap">
                <canvas id="orUtilizationDonut"></canvas>
                <div class="oa-donut-center"><strong>{{ $stats['surgery_utilization'] }}%</strong><p>of admissions</p></div>
            </div>
            @php
                $surgeryRow = collect($deptStats)->firstWhere('name', 'Surgery') ?? ['admissions' => 0];
            @endphp
            <ul class="oa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Surgery Admissions</span><strong>{{ number_format($surgeryRow['admissions']) }}</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>Share of Admissions</span><strong>{{ $stats['surgery_utilization'] }}%</strong></li>
                {{-- OR Hours removed: the app has no theatre, no case durations and no
             scheduling, so there is nothing to count hours from. --}}
            </ul>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Admissions by Type</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="table-responsive">
                <table class="oa-mini-table">
                    <thead><tr><th>Admission Type</th><th>Count</th><th>%</th></tr></thead>
                    <tbody>
                        @php
                            $typeTotal = max(1, array_sum(array_column($typeBreakdown ?? [], 'count')));
                        @endphp
                        @forelse ($typeBreakdown ?? [] as $type)
                            <tr><td>{{ $type['name'] }}</td><td>{{ number_format($type['count']) }}</td><td>{{ round($type['count'] / $typeTotal * 100, 1) }}%</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center">No admissions yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <a href="{{ route('analytics.reports') }}" class="oa-view-report-link">View All Procedures <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Emergency Admissions Overview</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>

            {{-- The Sample badge came off here because both figures were
                 already live: emergency admissions counted from the period, and
                 their share of all admissions. The card was honest; its title
                 claimed an ER department the app has no concept of. --}}
            <div class="oa-stat-grid-2x2">
                <div><p>Emergency Admissions</p><strong>{{ number_format($flowEmergency) }}</strong><span class="delta">Live this period</span></div>
                <div><p>Emergency Admissions Share</p><strong>{{ $stats['er_utilization'] }}%</strong><span class="delta">Live this period</span></div>
            </div>
            <a href="{{ route('analytics.operational') }}" class="oa-view-report-link">View Admissions Analytics <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Discharge Process Overview</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>

            <ul class="oa-icon-stat-list">
                @foreach ($dischargeProcess as $row)
                    <li><span class="icon"><i class="fa-regular fa-clock"></i></span><div><p>{{ $row['label'] }}</p><strong>{{ $row['value'] }}</strong></div></li>
                @endforeach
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
                        @forelse ($scoreStats as $dept)
                            <tr><td>{{ $dept['name'] }}</td><td><div class="oa-rate-cell"><div class="oa-rate-track"><span class="oa-rate-fill" style="width:{{ $dept['score'] }}%;"></span></div><span>{{ $dept['score'] }}</span></div></td><td>{{ $dept['driver'] }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center">No department data yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <a href="{{ route('analytics.reports') }}" class="oa-view-report-link">View All Departments <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Alerts &amp; Notifications</h4></div>

            <ul class="oa-alert-list">
                @foreach ($opAlerts as $alert)
                    <li class="oa-alert-item {{ $alert['level'] }}"><i class="fa-solid fa-{{ $alert['icon'] }}"></i><div><p>{{ $alert['title'] }}</p><span>{{ $alert['sub'] }}</span></div><small>Live</small></li>
                @endforeach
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
                <div class="oa-flow-box"><strong>{{ number_format($flowInHouse) }}</strong><p>In-House</p></div>
            </div>
            <div class="oa-flow-diagram sub">
                <div class="oa-flow-box small"><strong>{{ number_format($flowEmergency) }}</strong><p>From ER</p></div>
                <div class="oa-flow-box small"><strong>{{ number_format($flowElective) }}</strong><p>Elective</p></div>
                <div class="oa-flow-box small"><strong>{{ $stats['avg_length_of_stay'] }}</strong><p>Average LOS<br>Days</p></div>
            </div>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Patient Turnover Rate by Department</h4><select class="oa-period-select" onchange="window.location.href='{{ route('analytics.operational') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            @php $turnoverMax = max(1, collect($turnoverStats)->max('turnover') ?? 0); @endphp
            <ul class="oa-bar-list">
                @forelse ($turnoverStats as $dept)
                    <li class="oa-bar-row"><span class="oa-bar-label">{{ $dept['name'] }}</span><div class="oa-bar-track"><span class="oa-bar-fill" style="width:{{ round($dept['turnover'] / $turnoverMax * 100) }}%;"></span></div><span class="oa-bar-amount">{{ $dept['turnover'] }}%</span></li>
                @empty
                    <li class="oa-bar-row"><span class="oa-bar-label">No turnover data yet</span></li>
                @endforelse
            </ul>
            <a href="{{ route('analytics.reports') }}" class="oa-view-report-link">View Turnover Analytics <i class="fa-solid fa-arrow-right"></i></a>
        </div>

    </div>

    <div class="oa-bottom-row">

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Patients Per Doctor</h4></div>
            <div class="table-responsive">
                <table class="oa-mini-table">
                    <thead><tr><th>Attending Physician</th><th>Patients</th><th>Admissions</th></tr></thead>
                    <tbody>
                        @forelse ($doctorWorkload ?? [] as $row)
                            <tr><td>{{ $row['doctor'] }}</td><td>{{ number_format($row['patients']) }}</td><td>{{ number_format($row['admissions']) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center">No attending physicians recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="oa-bottom-card">
            <div class="oa-bottom-card-header"><h4>Common Diagnoses</h4></div>
            <div class="table-responsive">
                <table class="oa-mini-table">
                    <thead><tr><th>Diagnosis</th><th>Count</th><th>%</th></tr></thead>
                    <tbody>
                        @forelse ($commonDiagnoses ?? [] as $row)
                            <tr><td>{{ $row['name'] }}</td><td>{{ number_format($row['count']) }}</td><td>{{ $row['pct'] }}%</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center">No diagnoses recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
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
            discharges: @json($chartDischarges ?? []),
            sparks: @json($sparks ?? []),
            donuts: {
                bedOccupancy: @json([$stats['bed_occupancy'] ?? 0, max(0, 100 - ($stats['bed_occupancy'] ?? 0))]),
                // No icuOccupancy key: the ICU capacity item was removed
                // because no census source exists for it.
                erUtilization: @json([$stats['er_utilization'] ?? 0, max(0, 100 - ($stats['er_utilization'] ?? 0))]),
                orUtilization: @json([$stats['surgery_utilization'] ?? 0, max(0, 100 - ($stats['surgery_utilization'] ?? 0))])
            }
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ vasset('assets/js/operational-analytics.js') }}"></script>
@endpush