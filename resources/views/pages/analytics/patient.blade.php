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
            <span class="pa-date-range"><i class="fa-regular fa-calendar"></i> {{ $rangeLabel ?? '' }}</span>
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
            <div class="pa-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> {{ $stats['growth'] }}% <span>vs previous period</span></div>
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
                <div class="pa-donut-center"><strong>{{ number_format(array_sum($ageBuckets)) }}</strong><p>Total Patients</p></div>
            </div>
            @php
                $ageDots = ['var(--primary)', '#7C5CFC', '#D97706', '#2563EB', '#0FA98A', '#94A3B8'];
                $ageTotal = max(1, array_sum($ageBuckets));
                $ageLabels = ['0 - 17 years', '18 - 30 years', '31 - 45 years', '46 - 60 years', '61 - 75 years', '76 years and above'];
            @endphp
            <ul class="pa-mini-legend">
                @foreach ($ageBuckets as $bucket => $count)
                    <li><span class="lbl"><span class="dot" style="background:{{ $ageDots[$loop->index % 6] }};"></span>{{ $ageLabels[$loop->index] ?? $bucket }}</span><strong>{{ number_format($count) }} ({{ round($count / $ageTotal * 100, 1) }}%)</strong></li>
                @endforeach
            </ul>
        </div>

        <div class="pa-chart-card">
            <div class="pa-chart-header">
                <h4>Patients by Gender</h4>
            </div>
            <div class="pa-donut-wrap">
                <canvas id="genderDonut"></canvas>
            </div>
            @php
                $genderTotal = max(1, $genderCounts->sum());
            @endphp
            <ul class="pa-mini-legend">
                <li><span class="lbl"><i class="fa-solid fa-mars" style="color:#2563EB;width:9px;"></i>Male</span><strong>{{ number_format($genderCounts['Male'] ?? 0) }} ({{ round(($genderCounts['Male'] ?? 0) / $genderTotal * 100, 1) }}%)</strong></li>
                <li><span class="lbl"><i class="fa-solid fa-venus" style="color:#E0538A;width:9px;"></i>Female</span><strong>{{ number_format($genderCounts['Female'] ?? 0) }} ({{ round(($genderCounts['Female'] ?? 0) / $genderTotal * 100, 1) }}%)</strong></li>
                @if (($genderCounts['Other'] ?? 0) > 0)
                    <li><span class="lbl"><i class="fa-solid fa-user" style="color:#94A3B8;width:9px;"></i>Other</span><strong>{{ number_format($genderCounts['Other']) }} ({{ round($genderCounts['Other'] / $genderTotal * 100, 1) }}%)</strong></li>
                @endif
            </ul>
        </div>

        <div class="pa-chart-card">
            <div class="pa-chart-header">
                <h4>Patient Overview</h4>
            </div>
            <ul class="pa-overview-list">
                <li><i class="fa-regular fa-clock"></i><span>Average Age</span><strong>{{ $overview['avg_age'] }} years</strong></li>
                <li><i class="fa-solid fa-chart-simple"></i><span>Median Age</span><strong>{{ $overview['median_age'] }} years</strong></li>
                <li><i class="fa-solid fa-venus-mars"></i><span>Male to Female Ratio</span><strong>{{ $overview['mf_ratio'] }}</strong></li>
                <li><i class="fa-solid fa-hospital-user"></i><span>Average Visits per Patient</span><strong>{{ $overview['avg_visits'] }}</strong></li>
                <li><i class="fa-solid fa-user-check"></i><span>New Patient Conversion Rate</span><strong>{{ $overview['conversion'] }}%</strong></li>
                <li><i class="fa-solid fa-notes-medical"></i><span>Chronic Condition Patients <span class="proto-badge">Sample</span></span><strong>—</strong></li>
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
                        @forelse ($topDiagnoses as $diag)
                            <tr><td>{{ $loop->iteration }}</td><td>{{ $diag['name'] }}</td><td>{{ number_format($diag['count']) }}</td><td>{{ $diag['pct'] }}%</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-center">No diagnosis data yet.</td></tr>
                        @endforelse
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
                        @forelse ($deptBreakdown as $dept)
                            <tr><td>{{ $dept['name'] }}</td><td>{{ number_format($dept['count']) }}</td><td>{{ $dept['pct'] }}%</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center">No department data yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <a href="{{ route('analytics.reports') }}" class="pa-view-report-link">View All Departments <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Patient Origin <span class="sub">(Top Locations)</span> <span class="proto-badge">Sample</span></h4></div>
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
            @php $insMax = max(1, $insuranceMix->max('pct') ?? 0); @endphp
            <ul class="pa-bar-list">
                @forelse ($insuranceMix as $ins)
                    <li class="pa-bar-row"><span class="pa-bar-label">{{ $ins['name'] }}</span><div class="pa-bar-track"><span class="pa-bar-fill" style="width:{{ round($ins['pct'] / $insMax * 100) }}%;"></span></div><span class="pa-bar-amount">{{ number_format($ins['count']) }} <span class="pct">({{ $ins['pct'] }}%)</span></span></li>
                @empty
                    <li class="pa-bar-row"><span class="pa-bar-label">No claims filed yet</span></li>
                @endforelse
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
            @php
                $visitSum = array_sum(array_column($visitBuckets, 'count'));
                $visitTotal = max(1, $visitSum);
                $visitDots = ['var(--primary)', '#0FA98A', '#D97706', '#DC2626'];
            @endphp
            <div class="pa-donut-wrap">
                <canvas id="visitFrequencyDonut"></canvas>
                <div class="pa-donut-center"><strong>{{ number_format($visitSum) }}</strong><p>Total Patients</p></div>
            </div>
            <ul class="pa-mini-legend">
                @foreach ($visitBuckets as $bucket)
                    <li><span class="lbl"><span class="dot" style="background:{{ $visitDots[$loop->index % 4] }};"></span>{{ $bucket['label'] }}</span><strong>{{ number_format($bucket['count']) }} ({{ round($bucket['count'] / $visitTotal * 100, 1) }}%)</strong></li>
                @endforeach
            </ul>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Patient Retention Cohort <span class="sub">(by Month of First Visit)</span></h4></div>
            <div class="table-responsive">
                <table class="pa-cohort-table">
                    <thead><tr><th>Cohort</th><th>M1</th><th>M2</th><th>M3</th><th>M4</th><th>M5</th><th>M6</th></tr></thead>
                    <tbody>
                        @forelse ($cohortTable as $cohort)
                            <tr>
                                <td>{{ $cohort['label'] }}</td>
                                @foreach ($cohort['cells'] as $cell)
                                    @if ($cell === null)
                                        <td>&ndash;</td>
                                    @else
                                        <td class="{{ $cell >= 80 ? 'c5' : ($cell >= 60 ? 'c4' : ($cell >= 40 ? 'c3' : ($cell >= 20 ? 'c2' : 'c1'))) }}">{{ $cell }}%</td>
                                    @endif
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center">No admission cohorts yet.</td></tr>
                        @endforelse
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
            @php
                $nvrTotal = max(1, $stats['total_patients']);
                $nvrNew = $stats['new_patients'];
                $nvrReturning = $stats['returning_patients'];
                $nvrExisting = max(0, $stats['total_patients'] - $nvrNew - $nvrReturning);
            @endphp
            <div class="pa-donut-wrap">
                <canvas id="newVsReturningDonut"></canvas>
                <div class="pa-donut-center"><strong>{{ number_format($stats['total_patients']) }}</strong><p>Total Patients</p></div>
            </div>
            <ul class="pa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>New Patients</span><strong>{{ number_format($nvrNew) }} ({{ round($nvrNew / $nvrTotal * 100, 1) }}%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>Returning Patients</span><strong>{{ number_format($nvrReturning) }} ({{ round($nvrReturning / $nvrTotal * 100, 1) }}%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>Existing Patients</span><strong>{{ number_format($nvrExisting) }} ({{ round($nvrExisting / $nvrTotal * 100, 1) }}%)</strong></li>
            </ul>
        </div>

        <div class="pa-bottom-card">
            <div class="pa-bottom-card-header"><h4>Quick Filters</h4></div>

            <form method="GET" action="{{ route('analytics.patient') }}">
                <input type="hidden" name="period" value="{{ $period ?? 'this_month' }}">
                <div class="pa-quick-filter-field">
                    <label>Department</label>
                    <select class="pa-select" name="department">
                        <option value="">All Departments</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept }}" {{ ($filters['department'] ?? '') === $dept ? 'selected' : '' }}>{{ $dept }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="pa-quick-filter-field">
                    <label>Age Group</label>
                    <select class="pa-select" name="age_group">
                        <option value="">All Age Groups</option>
                        @foreach (['0-17', '18-30', '31-45', '46-60', '61-75', '76+'] as $bracket)
                            <option value="{{ $bracket }}" {{ ($filters['age_group'] ?? '') === $bracket ? 'selected' : '' }}>{{ $bracket }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="pa-quick-filter-field">
                    <label>Gender</label>
                    <select class="pa-select" name="gender">
                        <option value="">All Genders</option>
                        @foreach (['Male', 'Female', 'Other'] as $gender)
                            <option value="{{ $gender }}" {{ ($filters['gender'] ?? '') === $gender ? 'selected' : '' }}>{{ $gender }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="pa-quick-filter-field">
                    <label>Insurance</label>
                    <select class="pa-select" name="insurance">
                        <option value="">All Insurance Types</option>
                        @foreach ($providers as $provider)
                            <option value="{{ $provider }}" {{ ($filters['insurance'] ?? '') === $provider ? 'selected' : '' }}>{{ $provider }}</option>
                        @endforeach
                    </select>
                </div>

                <button class="btn-pa-apply" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Apply Filters</button>
            </form>
        </div>

    </div>

@endsection

@push('scripts')
    <script>
        window.paChartData = {
            labels: @json($chartLabels ?? []),
            newPatients: @json($chartNew ?? []),
            returningPatients: @json($chartReturning ?? []),
            activePatients: @json($chartActive ?? []),
            sparks: @json($sparks ?? []),
            donuts: {
                ageGroup: @json(array_values($ageBuckets ?? [])),
                gender: @json([$genderCounts['Male'] ?? 0, $genderCounts['Female'] ?? 0]),
                visitFrequency: @json(array_column($visitBuckets ?? [], 'count')),
                newVsReturning: @json($newVsReturning ?? [0, 0, 1])
            }
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/patient-analytics.js') }}"></script>
@endpush