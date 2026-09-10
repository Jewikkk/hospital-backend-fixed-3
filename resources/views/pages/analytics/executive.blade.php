@extends('layouts.app')

@section('title', 'Executive Dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/executive-dashboard.css') }}">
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
            <span class="ed-date-range"><i class="fa-regular fa-calendar"></i> May 01, 2026 &ndash; May 31, 2026</span>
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

        <div class="ed-kpi-card">
            <div class="ed-kpi-icon pink"><i class="fa-regular fa-face-smile"></i></div>
            <p class="ed-kpi-label">Patient Satisfaction</p>
            <h3 class="ed-kpi-value">94.1%</h3>
            @php $d = $deltas['satisfaction'] ?? 0; @endphp
            <div class="ed-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="ed-kpi-spark"><canvas id="sparkSatisfaction"></canvas></div>
        </div>

    </div>

    <div class="ed-predictive-banner">

        <div class="ed-predictive-header">
            <h4><i class="fa-solid fa-wand-magic-sparkles"></i> Predictive Patient Readmission Intelligence</h4>
            <span class="ed-model-updated">Model Last Updated: May 31, 2026 02:15 PM <i class="fa-regular fa-circle-question"></i></span>
        </div>
        <p class="ed-predictive-sub">AI-powered prediction of patients at risk of unplanned readmission within 30 days.</p>

        <div class="ed-predictive-grid">

            <div class="ed-predictive-col">
                <p class="ed-predictive-col-label">Risk Distribution</p>
                <p class="ed-predictive-col-sub">Out of {{ number_format($stats['total_patients']) }} Discharged Patients</p>

                <div class="ed-risk-donut-wrap">
                    <canvas id="riskDistributionDonut"></canvas>
                    <div class="ed-risk-donut-center">
                        <strong>{{ number_format($stats['total_patients']) }}</strong>
                        <p>Total Discharged<br>Patients</p>
                    </div>
                </div>

                <ul class="ed-risk-legend">
                    <li><span class="lbl"><span class="dot" style="background:var(--danger-red);"></span>High Risk (20%+)</span><strong>1,598 (12.8%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>Moderate Risk (10-20%)</span><strong>3,025 (24.2%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Low Risk (0-10%)</span><strong>7,859 (63.0%)</strong></li>
                </ul>
            </div>

            <div class="ed-predictive-col">
                <p class="ed-predictive-col-label">&nbsp;</p>
                <div class="ed-patients-box">
                    <span class="ed-patients-icon"><i class="fa-solid fa-user-injured"></i></span>
                    <strong>1,598</strong>
                    <p>Patients</p>
                    <p class="ed-patients-sub">Expected readmission<br>within 30 days</p>
                </div>

                <p class="ed-predictive-col-label" style="margin-top:16px;">Model Performance</p>
                <div class="ed-model-perf-row">
                    <div><p>Accuracy</p><strong>91.4%</strong></div>
                    <div><p>AUC-ROC</p><strong>0.93</strong></div>
                </div>
                <span class="ed-model-trend"><i class="fa-solid fa-arrow-up"></i> 15.8% vs Apr 01 - Apr 30</span>
                <p class="ed-model-quality">Excellent predictive performance</p>
            </div>

            <div class="ed-predictive-col wide">
                <p class="ed-predictive-col-label">Top 5 High-Risk Diagnoses</p>

                <ul class="ed-risk-factor-list">
                    <li><span class="name">Heart Failure</span><div class="track"><span class="fill" style="width:100%;background:var(--danger-red);"></span></div><span class="pct">32.1%</span></li>
                    <li><span class="name">Pneumonia</span><div class="track"><span class="fill" style="width:67%;background:var(--warning-dark);"></span></div><span class="pct">21.4%</span></li>
                    <li><span class="name">COPD</span><div class="track"><span class="fill" style="width:43%;background:var(--warning-dark);"></span></div><span class="pct">13.7%</span></li>
                    <li><span class="name">Sepsis</span><div class="track"><span class="fill" style="width:31%;background:var(--purple);"></span></div><span class="pct">9.8%</span></li>
                    <li><span class="name">Stroke</span><div class="track"><span class="fill" style="width:26%;background:var(--purple);"></span></div><span class="pct">8.3%</span></li>
                </ul>
            </div>

            <div class="ed-predictive-col">
                <p class="ed-predictive-col-label">Top Risk Factors <span class="sub">(Feature Importance)</span></p>

                <ul class="ed-factor-list">
                    <li><span class="name">Prior Hospitalizations</span><span class="pct">18.7%</span></li>
                    <li><span class="name">Age &gt; 65</span><span class="pct">16.2%</span></li>
                    <li><span class="name">Length of Stay</span><span class="pct">13.9%</span></li>
                    <li><span class="name">Chronic Conditions</span><span class="pct">12.6%</span></li>
                    <li><span class="name">Number of Medications</span><span class="pct">10.8%</span></li>
                    <li><span class="name">Emergency Admission</span><span class="pct">9.3%</span></li>
                    <li><span class="name">Lab Abnormalities</span><span class="pct">8.5%</span></li>
                    <li><span class="name">Previous Readmission</span><span class="pct">6.7%</span></li>
                    <li><span class="name">Comorbidity Score</span><span class="pct">3.3%</span></li>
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
                        <div><p>Total Expenses</p><strong>&#8369;17,680,450</strong><span class="delta orange">&#8593; 8.9% vs Apr 01 - Apr 30</span></div>
                        <div><p>Net Income</p><strong class="green">&#8369;6,570,330</strong><span class="delta up">&#8593; 18.7% vs Apr 01 - Apr 30</span></div>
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
                            <strong>86%</strong>
                            <span class="delta up">&#8593; 3.2% vs Apr 01-30</span>
                        </div>

                        <div class="ed-capacity-item">
                            <div class="ed-mini-donut-wrap"><canvas id="icuOccupancyMiniDonut"></canvas></div>
                            <p>ICU Occupancy Rate</p>
                            <strong>72%</strong>
                            <span class="delta up">&#8593; 2.6% vs Apr 01-30</span>
                        </div>

                        <div class="ed-capacity-item">
                            <div class="ed-mini-donut-wrap"><canvas id="erUtilizationMiniDonut"></canvas></div>
                            <p>ER Utilization Rate</p>
                            <strong>68%</strong>
                            <span class="delta up">&#8593; 4.7% vs Apr 01-30</span>
                        </div>

                        <div class="ed-capacity-item">
                            <div class="ed-mini-donut-wrap"><canvas id="orUtilizationMiniDonut"></canvas></div>
                            <p>OR Utilization Rate</p>
                            <strong>64%</strong>
                            <span class="delta up">&#8593; 1.9% vs Apr 01-30</span>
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
                                    <td><span class="ed-risk-pill high">--</span></td>
                                    <td>High</td>
                                    <td>{{ $admission->discharge_date ? $admission->discharge_date->format('M d, Y') : '--' }}</td>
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
                            <p class="ed-gender-legend"><span style="color:#2563EB;">&#9679; 58.4% Male</span> &nbsp; <span style="color:#E0538A;">&#9679; 41.6% Female</span></p>
                        </div>

                        <div>
                            <p class="ed-pop-label">Top 5 Diagnoses</p>
                            <ol class="ed-top-diag-list">
                                <li>Hypertension <span>842</span></li>
                                <li>Diabetes Mellitus <span>689</span></li>
                                <li>Pneumonia <span>612</span></li>
                                <li>Acute Respiratory Infection <span>456</span></li>
                                <li>Heart Failure <span>389</span></li>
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

                <ul class="ed-insights-list">
                    <li>
                        <span class="dot red"></span>
                        <div>
                            <strong>Readmission rate increased by 5.0%</strong>
                            <p>The 30-day readmission rate is {{ $stats['readmission_rate'] }}%, higher than the previous month (8.2%).</p>
                        </div>
                    </li>
                    <li>
                        <span class="dot orange"></span>
                        <div>
                            <strong>Cardiology has the highest readmission rate</strong>
                            <p>Cardiology department readmission rate is 14.2%.</p>
                        </div>
                    </li>
                    <li>
                        <span class="dot green"></span>
                        <div>
                            <strong>Average length of stay improved</strong>
                            <p>Decreased by 0.9 days compared to the previous month.</p>
                        </div>
                    </li>
                    <li>
                        <span class="dot blue"></span>
                        <div>
                            <strong>Revenue exceeded target</strong>
                            <p>Total revenue is {{ $stats['revenue_growth'] }}% higher than last month.</p>
                        </div>
                    </li>
                    <li>
                        <span class="dot purple"></span>
                        <div>
                            <strong>Insurance approval rate improved</strong>
                            <p>Approval rate increased by 4.1% from last month.</p>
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
            expenses: @json($chartExpenses ?? [])
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/executive-dashboard.js') }}"></script>
@endpush