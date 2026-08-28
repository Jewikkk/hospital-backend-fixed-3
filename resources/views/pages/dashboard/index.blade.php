@extends('layouts.app')

@section('title', 'Dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/dashboard.css') }}">
@endpush

@section('content')

    @php
        $trend = static function ($value, $suffix, $unit = '%') {
            if ((float) $value == 0) {
                return ['dir' => 'neutral', 'label' => $unit === '%' ? '0% ' . $suffix : '0 ' . $unit . ' ' . $suffix];
            }
            $dir = $value > 0 ? 'up' : 'down';
            $sign = $value > 0 ? '+' : '';
            return ['dir' => $dir, 'label' => $sign . $value . ($unit === '%' ? '% ' : ' ' . $unit . ' ') . $suffix];
        };
    @endphp

    <div class="dash-header-row">
        <div>
            <h1 class="dash-title">Welcome back, {{ auth()->user()->name ?? 'Administrator' }}</h1>
            <p class="dash-subheading">Administration, Finance &amp; Healthcare Intelligence Dashboard</p>
            <p class="dash-subtitle">Real-time overview of hospital operations, financials, and predictive insights.</p>
            <p class="breadcrumb"><span class="current">Dashboard</span></p>
        </div>
        <div class="dash-datetime-badge">
            <i class="fa-regular fa-calendar"></i>
            <span id="dashboardDate">{{ now()->format('F j, Y') }}</span>
            <span class="dot-sep">|</span>
            <span id="dashboardDay">{{ now()->format('l') }}</span>
            <span class="dot-sep">|</span>
            <span id="dashboardTime">{{ now()->format('h:i A') }}</span>
        </div>
    </div>

    <div class="dash-kpi-strip">

        <div class="dash-kpi-card">
            <div class="dash-kpi-icon green"><i class="fa-solid fa-users"></i></div>
            <p class="dash-kpi-label">Total Registered Patients</p>
            <h3 class="dash-kpi-value">{{ number_format($stats['total_patients']) }}</h3>
            @php($t = $trend($deltas['total_patients'], 'from last month'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="totalPatientsSparkline"></canvas></div>
        </div>

        <div class="dash-kpi-card">
            <div class="dash-kpi-icon purple"><i class="fa-solid fa-bed-pulse"></i></div>
            <p class="dash-kpi-label">Today's Admissions</p>
            <h3 class="dash-kpi-value">{{ $stats['today_admissions'] }}</h3>
            @php($t = $trend($deltas['today_admissions'], 'from yesterday'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="todayAdmissionsSparkline"></canvas></div>
        </div>

        <div class="dash-kpi-card">
            <div class="dash-kpi-icon lavender"><i class="fa-solid fa-right-from-bracket"></i></div>
            <p class="dash-kpi-label">Today's Discharges</p>
            <h3 class="dash-kpi-value">{{ $stats['today_discharges'] }}</h3>
            @php($t = $trend($deltas['today_discharges'], 'from yesterday'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="todayDischargesSparkline"></canvas></div>
        </div>

        <div class="dash-kpi-card">
            <div class="dash-kpi-icon green"><i class="fa-solid fa-peso-sign"></i></div>
            <p class="dash-kpi-label">Daily Revenue</p>
            <h3 class="dash-kpi-value">&#8369;{{ number_format($stats['daily_revenue']) }}</h3>
            @php($t = $trend($deltas['daily_revenue'], 'from yesterday'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="dailyRevenueSparkline"></canvas></div>
        </div>

        <div class="dash-kpi-card">
            <div class="dash-kpi-icon orange"><i class="fa-solid fa-file-invoice"></i></div>
            <p class="dash-kpi-label">Pending Insurance Claims</p>
            <h3 class="dash-kpi-value">{{ $stats['pending_claims'] }}</h3>
            @php($t = $trend($deltas['pending_claims'], 'from last month'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="pendingClaimsSparkline"></canvas></div>
        </div>

        <div class="dash-kpi-card">
            <div class="dash-kpi-icon danger"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="dash-kpi-label">High Readmission Risk</p>
            <h3 class="dash-kpi-value danger">{{ $stats['high_readmission_risk'] }}</h3>
            @php($t = $trend($deltas['readmission_risk'], 'vs prior 6-month period'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="readmissionRiskSparkline"></canvas></div>
        </div>

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-lg-4">
            <div class="dash-analytics-card h-100">
                <div class="dash-analytics-header">
                    <h4>Revenue Trend <span class="sub">(This Month)</span></h4>
                </div>
                <ul class="dash-chart-legend">
                    <li><span class="dot" style="background:var(--primary)"></span> Revenue</li>
                    <li><span class="dot" style="background:var(--danger-red)"></span> Expenses</li>
                    <li><span class="dot" style="background:var(--info)"></span> Net Income</li>
                </ul>
                <div class="dash-chart-wrap">
                    <canvas id="revenueTrendChart"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="dash-analytics-card h-100">
                <div class="dash-analytics-header">
                    <h4>Patient Admissions Trend <span class="sub">(This Month)</span></h4>
                </div>
                <ul class="dash-chart-legend">
                    <li><span class="dot" style="background:var(--success-mint-alt)"></span> Outpatient</li>
                    <li><span class="dot" style="background:var(--info)"></span> Inpatient</li>
                </ul>
                <div class="dash-chart-wrap">
                    <canvas id="admissionsTrendChart"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="dash-analytics-card dash-readmission-card h-100">
                <div class="dash-analytics-header">
                    <h4>Predictive Patient Readmission Risk</h4>
                </div>

                <div class="dash-donut-wrap">
                    <canvas id="readmissionDonutChart"></canvas>
                    <div class="dash-donut-center">
                        <h2>{{ number_format($stats['total_predicted_patients']) }}</h2>
                        <p>Total Predicted Patients</p>
                    </div>
                </div>

                <ul class="dash-risk-legend">
                    @php
                        $rdHigh = $chartData['readmission_donut']['high'] ?? 0;
                        $rdMed  = $chartData['readmission_donut']['medium'] ?? 0;
                        $rdLow  = $chartData['readmission_donut']['low'] ?? 0;
                        $rdTotal = $rdHigh + $rdMed + $rdLow ?: 1;
                    @endphp
                    <li>
                        <span class="dot high"></span>
                        <span class="risk-name">High Risk</span>
                        <span class="risk-count">{{ number_format($rdHigh) }}</span>
                        <span class="risk-pct">({{ round($rdHigh / $rdTotal * 100, 1) }}%)</span>
                    </li>
                    <li>
                        <span class="dot medium"></span>
                        <span class="risk-name">Medium Risk</span>
                        <span class="risk-count">{{ number_format($rdMed) }}</span>
                        <span class="risk-pct">({{ round($rdMed / $rdTotal * 100, 1) }}%)</span>
                    </li>
                    <li>
                        <span class="dot low"></span>
                        <span class="risk-name">Low Risk</span>
                        <span class="risk-count">{{ number_format($rdLow) }}</span>
                        <span class="risk-pct">({{ round($rdLow / $rdTotal * 100, 1) }}%)</span>
                    </li>
                </ul>

                <div class="dash-model-performance">
                    <div class="dash-model-performance-header"><span>Model Performance</span></div>
                    <div class="dash-model-performance-body">
                        <div>
                            <p class="dash-model-accuracy-label">Prediction Accuracy</p>
                            <h3 class="dash-model-accuracy-value">{{ $chartData['sparks']['model_performance'][count($chartData['sparks']['model_performance']) - 1] ?? 0 }}%</h3>
                        </div>
                        <div class="dash-model-sparkline"><canvas id="modelPerformanceSparkline"></canvas></div>
                    </div>
                </div>

                <a class="btn-dash-readmission" href="{{ route('analytics.readmission') }}">
                    View Readmission Intelligence
                    <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>
        </div>

    </div>

    <div class="dash-analytics-card dash-hospital-overview-card">
        <div class="dash-analytics-header">
            <h4>Hospital Overview <span class="sub">(Key Performance Indicators)</span></h4>
        </div>

        <div class="dash-overview-strip">

            <div class="dash-overview-item">
                <div class="dash-overview-icon"><i class="fa-solid fa-bed"></i></div>
                <div>
                    <p class="dash-overview-label">Current Inpatients</p>
                    <h3 class="dash-overview-value">{{ $overview['current_inpatients'] }}</h3>
                    @php($t = $trend($overviewDeltas['current_inpatients'], 'from yesterday'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

            <div class="dash-overview-item">
                <div class="dash-overview-icon blue"><i class="fa-regular fa-calendar-days"></i></div>
                <div>
                    <p class="dash-overview-label">Average Length of Stay</p>
                    <h3 class="dash-overview-value">{{ $overview['avg_length_of_stay'] }} days</h3>
                    @php($t = $trend($overviewDeltas['avg_length_of_stay'], 'from last month', 'days'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

            <div class="dash-overview-item">
                <div class="dash-overview-icon purple"><i class="fa-solid fa-rotate"></i></div>
                <div>
                    <p class="dash-overview-label">Readmission Rate (30 Days)</p>
                    <h3 class="dash-overview-value">{{ $overview['readmission_rate_30'] }}%</h3>
                    @php($t = $trend($overviewDeltas['readmission_rate'], 'vs prior period'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

            <div class="dash-overview-item">
                <div class="dash-overview-icon orange"><i class="fa-solid fa-shield-halved"></i></div>
                <div>
                    <p class="dash-overview-label">Insurance Approval Rate</p>
                    <h3 class="dash-overview-value">{{ $overview['insurance_approval_rate'] }}%</h3>
                    @php($t = $trend($overviewDeltas['insurance_approval'], 'from last month'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

            <div class="dash-overview-item">
                <div class="dash-overview-icon green-soft"><i class="fa-solid fa-sack-dollar"></i></div>
                <div>
                    <p class="dash-overview-label">Billing Collection Rate</p>
                    <h3 class="dash-overview-value">{{ $overview['billing_collection_rate'] }}%</h3>
                    @php($t = $trend($overviewDeltas['collection_rate'], 'from last month'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

            <div class="dash-overview-item">
                <div class="dash-overview-icon red-soft"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                <div>
                    <p class="dash-overview-label">Outstanding Balance</p>
                    <h3 class="dash-overview-value">&#8369;{{ number_format($overview['outstanding_balance']) }}</h3>
                    @php($t = $trend($overviewDeltas['outstanding_balance'], 'from last month'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

        </div>
    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-lg-4">
            <div class="dash-analytics-card h-100">
                <div class="dash-analytics-header">
                    <h4>Operational Analytics <span class="sub">(Admissions Overview)</span></h4>
                    <select class="dash-period-select">
                        <option>This Month</option>
                        <option>Last Month</option>
                        <option>This Year</option>
                    </select>
                </div>
                <ul class="dash-chart-legend">
                    <li><span class="dot" style="background:var(--primary)"></span> Admissions</li>
                    <li><span class="dot" style="background:var(--info)"></span> Discharges</li>
                    <li><span class="dot" style="background:var(--danger-red)"></span> Readmissions</li>
                </ul>
                <div class="dash-chart-wrap">
                    <canvas id="operationalAnalyticsChart"></canvas>
                </div>
                <a href="{{ route('analytics.operational') }}" class="dash-link-more mt-3 d-inline-flex">View Operational Analytics <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="dash-analytics-card h-100">
                <div class="dash-analytics-header">
                    <h4>Financial Overview <span class="sub">(This Month)</span></h4>
                    <select class="dash-period-select">
                        <option>This Month</option>
                        <option>Last Month</option>
                        <option>This Year</option>
                    </select>
                </div>
                <ul class="dash-chart-legend">
                    <li><span class="dot" style="background:var(--primary)"></span> Revenue</li>
                    <li><span class="dot" style="background:var(--danger-red)"></span> Expenses</li>
                    <li><span class="dot" style="background:var(--info)"></span> Net Income</li>
                </ul>
                <div class="dash-chart-wrap">
                    <canvas id="financialOverviewChart"></canvas>
                </div>
                <a href="{{ route('analytics.financial') }}" class="dash-link-more mt-3 d-inline-flex">View Financial Analytics <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="dash-analytics-card h-100">
                <div class="dash-analytics-header">
                    <h4>Executive Insights</h4>
                </div>
                <div class="dash-insights-body">
                    <div class="dash-ai-avatar"><i class="fa-solid fa-robot"></i><span class="dash-ai-badge">AI</span></div>
                    <div>
                        <p class="dash-insights-lead">Key insights and trends based on hospital data.</p>
                        <ul class="dash-insights-list">
                            @php
                                $insightReadmission = $overviewDeltas['readmission_rate'] ?? 0;
                                $insightInsurance   = $overview['insurance_approval_rate'] ?? 0;
                                $insightAlos        = $overview['avg_length_of_stay'] ?? 0;
                                $insightRevenue     = $overview['billing_collection_rate'] ?? 0;
                                $insightHighRisk    = $deltas['readmission_risk'] ?? 0;
                            @endphp
                            <li><i class="fa-solid fa-circle-check"></i> Readmission rate changed by {{ abs($insightReadmission) }}% {{ $insightReadmission >= 0 ? 'this' : 'last' }} month.</li>
                            <li><i class="fa-solid fa-circle-check"></i> Insurance approval rate is {{ $insightInsurance }}%.</li>
                            <li><i class="fa-solid fa-circle-check"></i> Average length of stay is {{ $insightAlos }} days.</li>
                            <li><i class="fa-solid fa-circle-check"></i> Billing collection rate is {{ $insightRevenue }}%.</li>
                            <li><i class="fa-solid fa-circle-check"></i> High-risk patients changed by {{ abs($insightHighRisk) }}% from last month.</li>
                        </ul>
                    </div>
                </div>
                <a href="{{ route('analytics.executive') }}" class="dash-link-more">View Full Executive Report <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>window.dashboardChartData = {!! json_encode($chartData) !!};</script>
    <script src="{{ asset('assets/js/dashboard.js') }}"></script>
@endpush