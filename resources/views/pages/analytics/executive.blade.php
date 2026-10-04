@extends('layouts.app')

@section('title', 'Executive Dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/executive-dashboard.css') }}">
@endpush

@section('content')

    <div class="ed-header-row">
        <div>
            <div class="ed-title-row">
                <h1 class="ed-title">Executive Dashboard</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Healthcare Analytics</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Executive Dashboard</span>
            </p>
        </div>

        <div class="ed-header-actions">
            <span class="ed-date-range"><i class="fa-regular fa-calendar"></i> {{ $rangeLabel ?? '' }}</span>
            <button class="btn-ed-primary" data-no-global-action onclick="window.location.href='{{ route('analytics.reports') }}'"><i class="fa-solid fa-download"></i> Export Report</button>
        </div>
    </div>

    <p class="ed-subtitle">Strategic overview of hospital performance and predictive readmission intelligence.</p>

    <div class="ed-kpi-strip">

        <div class="ed-kpi-card">
            <div class="ed-kpi-icon green"><i class="fa-solid fa-arrow-rotate-left"></i></div>
            <p class="ed-kpi-label">Readmission Rate (30-Day)</p>
            <h3 class="ed-kpi-value">{{ $stats['readmission_rate'] }}%</h3>
            @php $d = $deltas['readmission_rate'] ?? 0; @endphp
            <div class="ed-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="ed-kpi-spark"><canvas id="sparkReadmissionRate"></canvas></div>
        </div>

        <div class="ed-kpi-card">
            <div class="ed-kpi-icon blue"><i class="fa-solid fa-bed"></i></div>
            <p class="ed-kpi-label">Average Length of Stay</p>
            <h3 class="ed-kpi-value">{{ $stats['avg_length_of_stay'] }} Days</h3>
            @php $d = $deltas['avg_length_of_stay'] ?? 0; @endphp
            <div class="ed-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} Days <span>vs previous period</span></div>
            <div class="ed-kpi-spark"><canvas id="sparkALOS"></canvas></div>
        </div>

        <div class="ed-kpi-card">
            <div class="ed-kpi-icon violet"><i class="fa-solid fa-bed-pulse"></i></div>
            <p class="ed-kpi-label">Bed Occupancy Rate</p>
            <h3 class="ed-kpi-value">{{ $stats['bed_occupancy'] }}%</h3>
            @php $d = $deltas['bed_occupancy'] ?? 0; @endphp
            <div class="ed-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="ed-kpi-spark"><canvas id="sparkBedOccupancy"></canvas></div>
        </div>

        <div class="ed-kpi-card">
            <div class="ed-kpi-icon orange"><i class="fa-solid fa-sack-dollar"></i></div>
            <p class="ed-kpi-label">Revenue Growth</p>
            <h3 class="ed-kpi-value">{{ $stats['revenue_growth'] }}%</h3>
            @php $d = $deltas['revenue_growth'] ?? 0; @endphp
            <div class="ed-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="ed-kpi-spark"><canvas id="sparkRevenueGrowth"></canvas></div>
        </div>

        <div class="ed-kpi-card">
            <div class="ed-kpi-icon teal"><i class="fa-regular fa-circle-check"></i></div>
            <p class="ed-kpi-label">Insurance Approval Rate</p>
            <h3 class="ed-kpi-value">{{ $stats['insurance_approval'] }}%</h3>
            @php $d = $deltas['insurance_approval'] ?? 0; @endphp
            <div class="ed-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="ed-kpi-spark"><canvas id="sparkApprovalRate"></canvas></div>
        </div>

        {{-- Patient Satisfaction was removed here. It rendered a hardcoded
             94.1% against `$deltas['satisfaction']`, which the controller sets
             to a literal 0, so the trend arrow showed a fabricated +/-0% against
             a fabricated value. There is no survey table and nothing in the app
             records a satisfaction score, so there is nothing to wire it to.
             Same reasoning as #58's expense widgets: remove rather than invent a
             source table to fill. --}}

    </div>

    <div class="ed-predictive-banner">

        <div class="ed-predictive-header">
            <h4><i class="fa-solid fa-wand-magic-sparkles"></i> Predictive Patient Readmission Intelligence</h4>
            <span class="ed-model-updated">Data Last Updated: {{ \Carbon\Carbon::parse($stats['model_updated'])->format('M d, Y h:i A') }} <i class="fa-regular fa-circle-question"></i></span>
        </div>
        <p class="ed-predictive-sub">AI-powered prediction of patients at risk of unplanned readmission within 30 days.</p>

        <div class="ed-predictive-grid">

            <div class="ed-predictive-col">
                <p class="ed-predictive-col-label">Risk Distribution</p>
                <p class="ed-predictive-col-sub">Out of {{ number_format($bandHigh + $bandMedium + $bandLow) }} Patients in Period</p>

                <div class="ed-risk-donut-wrap">
                    <canvas id="riskDistributionDonut"></canvas>
                    <div class="ed-risk-donut-center">
                        <strong>{{ number_format($bandHigh + $bandMedium + $bandLow) }}</strong>
                        <p>Total<br>Patients</p>
                    </div>
                </div>

                @php
                    $bandSum = max(1, $bandHigh + $bandMedium + $bandLow);
                @endphp
                <ul class="ed-risk-legend">
                    <li><span class="lbl"><span class="dot" style="background:var(--danger-red);"></span>High Risk (3+ stays)</span><strong>{{ number_format($bandHigh) }} ({{ round($bandHigh / $bandSum * 100, 1) }}%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>Moderate Risk (2 stays)</span><strong>{{ number_format($bandMedium) }} ({{ round($bandMedium / $bandSum * 100, 1) }}%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Low Risk (1 stay)</span><strong>{{ number_format($bandLow) }} ({{ round($bandLow / $bandSum * 100, 1) }}%)</strong></li>
                </ul>
            </div>

            <div class="ed-predictive-col">
                <p class="ed-predictive-col-label">&nbsp;</p>
                <div class="ed-patients-box">
                    <span class="ed-patients-icon"><i class="fa-solid fa-user-injured"></i></span>
                    <strong>{{ number_format($bandHigh) }}</strong>
                    <p>Patients</p>
                    <p class="ed-patients-sub">High readmission risk<br>in selected period</p>
                </div>

                {{-- Model Performance removed. It claimed 91.4% accuracy and
                     0.93 AUC-ROC for a scorer whose own caption three lines below
                     reads "rule-based risk bands - no trained model yet". There is
                     no trained model and no evaluation harness in the codebase, so
                     those figures measured nothing. The honest caption stays. --}}
                <p class="ed-model-quality">Rule-based risk bands — no trained model yet</p>
            </div>

            <div class="ed-predictive-col wide">
                <p class="ed-predictive-col-label">Top 5 High-Risk Diagnoses</p>

                @php $topDiagMax = max(1, $topDiagnoses->max('pct') ?? 0); @endphp
                <ul class="ed-risk-factor-list">
                    @forelse ($topDiagnoses as $diag)
                        <li><span class="name">{{ $diag['name'] }}</span><div class="track"><span class="fill" style="width:{{ round($diag['pct'] / $topDiagMax * 100) }}%;"></span></div><span class="pct">{{ $diag['pct'] }}%</span></li>
                    @empty
                        <li><span class="name">No diagnosis data yet</span></li>
                    @endforelse
                </ul>
            </div>

            <div class="ed-predictive-col">
                <p class="ed-predictive-col-label">Top Risk Factors <span class="sub">(Feature Importance)</span></p>

                <ul class="ed-factor-list">
                    @foreach ($riskFactors as $factor)
                        <li><span class="name">{{ $factor['name'] }}</span><span class="pct">{{ $factor['pct'] }}%</span></li>
                    @endforeach
                </ul>
            </div>

        </div>

        <a href="{{ route('analytics.readmission') }}" class="btn-ed-view-full">View Full Readmission Intelligence <i class="fa-solid fa-arrow-right"></i></a>

    </div>

    <div class="ed-main-grid">

        <div class="ed-main-col">

            <div class="ed-charts-row">

                <div class="ed-chart-card">
                    <div class="ed-chart-header">
                        <h4>Department Performance Overview</h4>
                    </div>

                    <div class="table-responsive">
                        <table class="ed-mini-table">
                            <thead>
                                <tr><th>Department</th><th>Admissions</th><th>Readmission Rate</th><th>ALOS (Days)</th><th>Occupancy</th><th>Trend</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($departments as $department)
                                    <tr>
                                        <td>{{ $department['name'] }}</td>
                                        <td>{{ number_format($department['admissions']) }}</td>
                                        <td>{{ $department['readmission'] }}%</td>
                                        <td>{{ $department['alos'] }}</td>
                                        <td>{{ $department['occupancy'] }}%</td>
                                        <td>
                                            @if ($department['readmission'] >= 14)
                                                <i class="fa-solid fa-arrow-trend-up" style="color:var(--danger-red);"></i>
                                            @elseif ($department['readmission'] >= 9)
                                                <i class="fa-solid fa-arrow-trend-up" style="color:var(--warning-dark);"></i>
                                            @else
                                                <i class="fa-solid fa-arrow-trend-down" style="color:var(--primary);"></i>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center">No department data available.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <a href="{{ route('analytics.operational') }}" class="ed-view-report-link">View Department Analytics <i class="fa-solid fa-arrow-right"></i></a>
                </div>

                <div class="ed-chart-card">
                    <div class="ed-chart-header">
                        <h4>Financial Performance Overview</h4>
                        <select class="ed-period-select" onchange="window.location.href='{{ route('analytics.executive') }}?period='+this.value">
                            @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
                                <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        {{-- Replaces the Total Expenses / Net Income mini stats.
                             Expenses are recorded nowhere, so both figures were a
                             hard zero with a trend arrow beside it, and Net
                             Income was therefore identical to Revenue. Period
                             revenue is the honest figure to lead with. --}}
                        @php $dr = $deltas['revenue_growth'] ?? 0; @endphp
                        <div><p>Period Revenue</p><strong>&#8369;{{ number_format($stats['period_revenue'], 2) }}</strong><span class="delta {{ $dr >= 0 ? 'up' : 'down' }}">{{ $dr >= 0 ? '&#8593;' : '&#8595;' }} {{ abs($dr) }}% vs previous period</span></div>
                    </div>

                    <div class="ed-trend-chart-wrap">
                        <canvas id="revenueExpensesTrendChart"></canvas>
                    </div>

                    <a href="{{ route('analytics.financial') }}" class="ed-view-report-link">View Financial Analytics <i class="fa-solid fa-arrow-right"></i></a>
                </div>

                <div class="ed-chart-card">
                    <div class="ed-chart-header">
                        <h4>Hospital Capacity Overview</h4>
                        <select class="ed-period-select" onchange="window.location.href='{{ route('analytics.executive') }}?period='+this.value">
                            @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
                                <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="ed-capacity-grid">

                        <div class="ed-capacity-item">
                            <div class="ed-mini-donut-wrap"><canvas id="bedOccupancyMiniDonut"></canvas></div>
                            <p>Bed Occupancy Rate</p>
                            <strong>{{ $stats['bed_occupancy'] }}%</strong>
                            @php $d = $deltas['bed_occupancy'] ?? 0; @endphp
                            <span class="delta {{ $d >= 0 ? 'up' : 'down' }}">{{ $d >= 0 ? '&#8593;' : '&#8595;' }} {{ abs($d) }} pp vs previous period</span>
                        </div>

                        {{-- ICU Occupancy removed. There is no ward, bed or census table, and
                             bedCapacity() is a single hospital-wide setting, so
                             an ICU occupancy rate has no denominator to divide
                             by. Nothing to wire it to. --}}

                        <div class="ed-capacity-item">
                            <div class="ed-mini-donut-wrap"><canvas id="erUtilizationMiniDonut"></canvas></div>
                            <p>Emergency Admissions Share</p>
                            <strong>{{ $capacityDonuts['er'][0] }}%</strong>
                            <span class="delta">Emergency admissions as a share of all admissions</span>
                        </div>

                        <div class="ed-capacity-item">
                            <div class="ed-mini-donut-wrap"><canvas id="orUtilizationMiniDonut"></canvas></div>
                            <p>Surgery Admissions Share</p>
                            <strong>{{ $capacityDonuts['surgery'][0] }}%</strong>
                            <span class="delta">Surgery admissions as a share of all admissions</span>
                        </div>

                    </div>

                    <a href="{{ route('analytics.operational') }}" class="ed-view-report-link">View Operational Analytics <i class="fa-solid fa-arrow-right"></i></a>
                </div>

            </div>

            <div class="ed-table-card">
                <div class="ed-table-header">
                    <h4>High Risk Patients <span class="sub">(Top {{ $highRiskPatients->count() }})</span></h4>
                    <a href="{{ route('analytics.readmission') }}" class="ed-link-more">View All High Risk Patients <i class="fa-solid fa-arrow-right"></i></a>
                </div>

                <div class="table-responsive">
                    <table class="ed-table">
                        <thead>
                            <tr><th>#</th><th>Patient Name</th><th>Age</th><th>Diagnosis</th><th>Risk Score</th><th>Predicted Readmission</th><th>Last Discharge</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($highRiskPatients as $admission)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $admission->patient->full_name ?? '--' }}</td>
                                    <td>{{ $admission->patient->age ?? '--' }}</td>
                                    <td>{{ $admission->diagnosis ?? '--' }}</td>
                                    <td><span class="ed-risk-pill high">{{ $admission->risk_score ?? '--' }} stays</span></td>
                                    <td>{{ ($admission->risk_score ?? 0) >= 3 ? 'High' : 'Watch' }}</td>
                                    <td>{{ $admission->last_discharge_at ? \Carbon\Carbon::parse($admission->last_discharge_at)->format('M d, Y') : '--' }}</td>
                                    <td>
                                        <button title="View" onclick="window.location.href='{{ $admission->patient ? route('emr.patient-records', ['patient' => $admission->patient->id]) : '#' }}'"><i class="fa-regular fa-eye"></i></button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center">No high risk patients found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="ed-bottom-row">

                <div class="ed-bottom-card wide">
                    <div class="ed-bottom-card-header">
                        <h4>Readmission Trend <span class="sub">(Last 12 Months)</span></h4>
                        <select class="ed-period-select" onchange="window.location.href='{{ route('analytics.executive') }}?period='+this.value">
                            @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
                                <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ed-trend-chart-wrap tall">
                        <canvas id="readmissionTrend12Chart"></canvas>
                    </div>
                    <a href="{{ route('analytics.readmission') }}" class="ed-view-report-link">View Readmission Intelligence <i class="fa-solid fa-arrow-right"></i></a>
                </div>

                <div class="ed-bottom-card">
                    <div class="ed-bottom-card-header">
                        <h4>Population Analytics</h4>
                        <select class="ed-period-select" onchange="window.location.href='{{ route('analytics.executive') }}?period='+this.value">
                            @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
                                <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="ed-population-grid">

                        <div>
                            <p class="ed-pop-label">Age Distribution</p>
                            <div class="ed-mini-donut-wrap"><canvas id="ageDistributionDonut"></canvas></div>
                        </div>

                        <div>
                            <p class="ed-pop-label">Gender Distribution</p>
                            <div class="ed-mini-donut-wrap"><canvas id="genderDistributionDonut"></canvas></div>
                            @php
                                $genderTotal = max(1, $genderSplit->sum());
                                $malePct = round(($genderSplit['Male'] ?? 0) / $genderTotal * 100, 1);
                                $femalePct = round(($genderSplit['Female'] ?? 0) / $genderTotal * 100, 1);
                            @endphp
                            <p class="ed-gender-legend"><span style="color:#2563EB;">&#9679; {{ $malePct }}% Male</span> &nbsp; <span style="color:#E0538A;">&#9679; {{ $femalePct }}% Female</span></p>
                        </div>

                        <div>
                            <p class="ed-pop-label">Top 5 Diagnoses</p>
                            <ol class="ed-top-diag-list">
                                @forelse ($topDiagnoses as $diag)
                                    <li>{{ $diag['name'] }} <span>{{ $diag['pct'] }}%</span></li>
                                @empty
                                    <li>No diagnosis data yet</li>
                                @endforelse
                            </ol>
                        </div>

                    </div>

                    <a href="{{ route('analytics.patient') }}" class="ed-view-report-link">View Patient Analytics <i class="fa-solid fa-arrow-right"></i></a>
                </div>

            </div>

        </div>

        <div class="ed-sidebar">

            <div class="ed-insights-card">
                <div class="ed-insights-header">
                    <span class="ed-insights-icon"><i class="fa-regular fa-lightbulb"></i></span>
                    <div>
                        <h4>Executive Insights</h4>
                        <p class="ed-insights-sub">Key takeaways from this period</p>
                    </div>
                </div>

                @php
                    $topDept = $departments->sortByDesc('readmission')->first();
                    $rrDelta = $deltas['readmission_rate'] ?? 0;
                    $alosDelta = $deltas['avg_length_of_stay'] ?? 0;
                    $revDelta = $stats['revenue_growth'] ?? 0;
                    $apprDelta = $deltas['insurance_approval'] ?? 0;
                @endphp
                <ul class="ed-insights-list">
                    <li>
                        <span class="dot red"></span>
                        <div>
                            <strong>Readmission rate {{ $rrDelta >= 0 ? 'increased' : 'decreased' }} by {{ abs($rrDelta) }} pp</strong>
                            <p>The readmission rate is {{ $stats['readmission_rate'] }}% for the selected period.</p>
                        </div>
                    </li>
                    <li>
                        <span class="dot orange"></span>
                        <div>
                            <strong>{{ $topDept['name'] ?? 'No department' }} has the highest readmission rate</strong>
                            <p>Department readmission rate is {{ $topDept['readmission'] ?? 0 }}%.</p>
                        </div>
                    </li>
                    <li>
                        <span class="dot green"></span>
                        <div>
                            <strong>Average length of stay {{ $alosDelta <= 0 ? 'improved' : 'rose' }}</strong>
                            <p>{{ $alosDelta <= 0 ? 'Decreased' : 'Increased' }} by {{ abs($alosDelta) }} days vs previous period (now {{ $stats['avg_length_of_stay'] }} days).</p>
                        </div>
                    </li>
                    <li>
                        <span class="dot blue"></span>
                        <div>
                            <strong>Revenue {{ $revDelta >= 0 ? 'grew' : 'declined' }} {{ abs($revDelta) }}%</strong>
                            <p>Period-over-period change in recorded revenue.</p>
                        </div>
                    </li>
                    <li>
                        <span class="dot purple"></span>
                        <div>
                            <strong>Insurance approval at {{ $stats['insurance_approval'] }}%</strong>
                            <p>{{ $apprDelta >= 0 ? 'Up' : 'Down' }} {{ abs($apprDelta) }} pp vs previous period.</p>
                        </div>
                    </li>
                </ul>

                <a href="{{ route('analytics.reports') }}" class="ed-view-insights-link">View All Insights <i class="fa-solid fa-arrow-right"></i></a>
            </div>

        </div>

    </div>

    <div class="ed-footer-bar">
        <span><i class="fa-solid fa-clock"></i> Data Last Updated: {{ now()->format('M d, Y h:i A') }} <i class="fa-solid fa-rotate"></i></span>
        <span><span class="ed-live-dot"></span> Auto-refresh is on</span>
        <span class="right">All data is based on the selected date range and may vary from real-time operational data.</span>
    </div>

@endsection

@push('scripts')
    <script>
        window.edChartData = {
            labels: @json($chartLabels ?? []),
            revenue: @json($chartRevenue ?? []),
                sparks: @json($sparks ?? []),
            donuts: {
                riskDistribution: @json([$bandHigh ?? 0, $bandMedium ?? 0, $bandLow ?? 0]),
                bedOccupancy: @json($capacityDonuts['bed'] ?? [0, 100]),
                // No icuOccupancy key: the ICU capacity item was removed
                // because there is no census source for it.
                erUtilization: @json($capacityDonuts['er'] ?? [0, 100]),
                orUtilization: @json($capacityDonuts['surgery'] ?? [0, 100]),
                ageDistribution: @json(array_values($ageGroups ?? [])),
                genderDistribution: @json([$genderSplit['Male'] ?? 0, $genderSplit['Female'] ?? 0])
            },
            readmissionLabels: @json($trendLabels ?? []),
            readmissionActual: @json($trendActual ?? []),
            readmissionPredicted: @json($trendPredicted ?? []),
            readmissionRate: @json($trendRate ?? [])
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ vasset('assets/js/executive-dashboard.js') }}"></script>
@endpush
