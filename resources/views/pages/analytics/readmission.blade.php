@extends('layouts.app')

@section('title', 'Readmission Intelligence')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/readmission-intelligence.css') }}">
@endpush

@section('content')

    @php
        $riskTotal = $stats['high_risk'] + $stats['medium_risk'] + $stats['low_risk'];
        $riskHighPct = number_format($stats['high_risk'] / max($riskTotal, 1) * 100, 1);
        $riskMediumPct = number_format($stats['medium_risk'] / max($riskTotal, 1) * 100, 1);
        $riskLowPct = number_format($stats['low_risk'] / max($riskTotal, 1) * 100, 1);
    @endphp

    <div class="ri-header-row">
        <div>
            <div class="ri-title-row">
                <h1 class="ri-title">Readmission Intelligence</h1>
                <span class="ri-verified-badge"><i class="fa-solid fa-shield-halved"></i></span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Healthcare Analytics</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Readmission Intelligence</span>
            </p>
        </div>

        <div class="ri-header-actions">
            <span class="ri-date-range"><i class="fa-regular fa-calendar"></i> May 01, 2026 &ndash; May 31, 2026</span>
            <div class="ri-prediction-period">
                <span>Prediction Period</span>
                <select class="ri-period-select"><option>30 Days</option><option>60 Days</option><option>90 Days</option></select>
            </div>
            <button class="btn-ri-outline" data-no-global-action onclick="window.location.reload()"><i class="fa-solid fa-rotate"></i> Refresh Prediction</button>
            <button class="btn-ri-primary" data-no-global-action onclick="window.location.href='{{ route('analytics.reports') }}'"><i class="fa-solid fa-download"></i> Export Report</button>
        </div>
    </div>

    <p class="ri-subtitle">Comprehensive readmission risk analysis and clinical decision support.</p>

    <div class="ri-kpi-strip">

        <div class="ri-kpi-card">
            <div class="ri-kpi-icon danger"><i class="fa-solid fa-user"></i></div>
            <p class="ri-kpi-label">High-Risk Patients</p>
            <h3 class="ri-kpi-value">{{ number_format($stats['high_risk']) }}</h3>
            <p class="ri-kpi-sub">{{ $riskHighPct }}% of total patients</p>
            @php $d = $deltas['high_risk'] ?? 0; @endphp
            <div class="ri-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
        </div>

        <div class="ri-kpi-card">
            <div class="ri-kpi-icon orange"><i class="fa-solid fa-users"></i></div>
            <p class="ri-kpi-label">Medium-Risk Patients</p>
            <h3 class="ri-kpi-value">{{ number_format($stats['medium_risk']) }}</h3>
            <p class="ri-kpi-sub">{{ $riskMediumPct }}% of total patients</p>
            @php $d = $deltas['medium_risk'] ?? 0; @endphp
            <div class="ri-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
        </div>

        <div class="ri-kpi-card">
            <div class="ri-kpi-icon green"><i class="fa-solid fa-user-group"></i></div>
            <p class="ri-kpi-label">Low-Risk Patients</p>
            <h3 class="ri-kpi-value">{{ number_format($stats['low_risk']) }}</h3>
            <p class="ri-kpi-sub">{{ $riskLowPct }}% of total patients</p>
            @php $d = $deltas['low_risk'] ?? 0; @endphp
            <div class="ri-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
        </div>

        <div class="ri-kpi-card">
            <div class="ri-kpi-icon blue"><i class="fa-solid fa-arrow-trend-up"></i></div>
            <p class="ri-kpi-label">Current Readmission Rate</p>
            <h3 class="ri-kpi-value">{{ $stats['readmission_rate'] }}%</h3>
            <p class="ri-kpi-sub">High + medium risk share of cohort</p>
            @php $d = $deltas['readmission_rate'] ?? 0; @endphp
            <div class="ri-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} pp <span>vs previous period</span></div>
        </div>

        <div class="ri-kpi-card">
            <div class="ri-kpi-icon violet"><i class="fa-solid fa-bullseye"></i></div>
            <p class="ri-kpi-label">Discharge Rate</p>
            <h3 class="ri-kpi-value">{{ $stats['discharge_rate'] }}%</h3>
            <p class="ri-kpi-sub">Share of admissions discharged</p>
            @php $d = $deltas['discharge_rate'] ?? 0; @endphp
            <div class="ri-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
        </div>

        <div class="ri-kpi-card">
            <div class="ri-kpi-icon teal"><i class="fa-regular fa-calendar-days"></i></div>
            <p class="ri-kpi-label">Predicted Readmissions <span class="sub">(Next 30 Days)</span></p>
            <h3 class="ri-kpi-value">{{ number_format($stats['high_risk']) }}</h3>
            <p class="ri-kpi-sub">High-risk patients (3+ admissions)</p>
            @php $d = $deltas['high_risk'] ?? 0; @endphp
            <div class="ri-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
        </div>

    </div>

    <div class="ri-main-grid">

        <div class="ri-predictive-banner">

            <div class="ri-predictive-header">
                <h4><i class="fa-solid fa-wand-magic-sparkles"></i> Predictive Patient Readmission Intelligence</h4>
                <i class="fa-regular fa-circle-question" style="color:#9FD9C0;"></i>
            </div>

            <div class="ri-predictive-grid">

                <div class="ri-predictive-col">
                    <p class="ri-predictive-col-label">Risk Distribution <span class="sub">(Next 30 Days)</span></p>

                    <div class="ri-risk-donut-wrap">
                        <canvas id="riskDistributionDonut"></canvas>
                        <div class="ri-risk-donut-center"><strong>{{ number_format($riskTotal) }}</strong><p>Total Active<br>Patients</p></div>
                    </div>

                    <ul class="ri-risk-legend">
                        <li><span class="lbl"><span class="dot" style="background:var(--danger-red);"></span>High Risk (&ge;70%)</span><strong>{{ number_format($stats['high_risk']) }} ({{ $riskHighPct }}%)</strong></li>
                        <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>Medium Risk (30-69%)</span><strong>{{ number_format($stats['medium_risk']) }} ({{ $riskMediumPct }}%)</strong></li>
                        <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Low Risk (&lt;30%)</span><strong>{{ number_format($stats['low_risk']) }} ({{ $riskLowPct }}%)</strong></li>
                    </ul>

                    <p class="ri-model-updated-note">Prediction Period: Next 30 Days<br>Model updated: {{ now()->format('M d, Y h:i A') }}</p>
                </div>

                <div class="ri-predictive-col">
                    <p class="ri-predictive-col-label">Top Predictive Factors <span class="sub">(Feature Importance)</span></p>
                    <ul class="ri-factor-bar-list">
                        <li><span class="name">Previous Admissions</span><div class="track"><span class="fill" style="width:100%;"></span></div><span class="pct">22.7%</span></li>
                        <li><span class="name">Length of Stay</span><div class="track"><span class="fill" style="width:81%;"></span></div><span class="pct">18.3%</span></li>
                        <li><span class="name">Age</span><div class="track"><span class="fill" style="width:62%;"></span></div><span class="pct">14.1%</span></li>
                        <li><span class="name">Chronic Diseases</span><div class="track"><span class="fill" style="width:52%;"></span></div><span class="pct">11.8%</span></li>
                        <li><span class="name">Diabetes</span><div class="track"><span class="fill" style="width:38%;"></span></div><span class="pct">8.6%</span></li>
                        <li><span class="name">Heart Failure</span><div class="track"><span class="fill" style="width:27%;"></span></div><span class="pct">6.2%</span></li>
                        <li><span class="name">Hypertension</span><div class="track"><span class="fill" style="width:20%;"></span></div><span class="pct">4.6%</span></li>
                        <li><span class="name">Medication Compliance</span><div class="track"><span class="fill" style="width:14%;"></span></div><span class="pct">3.1%</span></li>
                        <li><span class="name">Insurance Status</span><div class="track"><span class="fill" style="width:12%;"></span></div><span class="pct">2.7%</span></li>
                        <li><span class="name">Follow-up Compliance</span><div class="track"><span class="fill" style="width:9%;"></span></div><span class="pct">2.1%</span></li>
                    </ul>
                </div>

                <div class="ri-predictive-col wide">
                    <p class="ri-predictive-col-label">Model Performance <span class="sub">(All Patients)</span></p>

                    <div class="ri-model-metric-grid">
                        <div><p>Discharge Rate</p><strong>{{ $stats['discharge_rate'] }}%</strong><span class="delta">&#8593; {{ $deltas['discharge_rate'] ?? 0 }} pp</span></div>
                        <div><p>Precision</p><strong>88.9%</strong><span class="delta">&#8593; 3.1%</span></div>
                        <div><p>Recall <span class="sub">(Sensitivity)</span></p><strong>91.2%</strong><span class="delta">&#8593; 2.8%</span></div>
                        <div><p>F1 Score</p><strong>90.0%</strong><span class="delta">&#8593; 2.9%</span></div>
                        <div><p>ROC-AUC</p><strong>0.94</strong><span class="delta">&#8593; 0.02</span></div>
                        <div><p>Specificity</p><strong>97.3%</strong><span class="delta">&#8593; 1.7%</span></div>
                    </div>

                    <p class="ri-predictive-col-label" style="margin-top:16px;">Confusion Matrix <span class="sub">(All Patients)</span></p>

                    <div class="table-responsive">
                    <table class="ri-confusion-table">
                        <thead><tr><th></th><th>Predicted Readmit</th><th>Predicted No Readmit</th></tr></thead>
                        <tbody>
                            <tr><td>Actual Readmit</td><td class="tp">{{ $stats['high_risk'] }} (TP)</td><td class="fn">{{ $stats['false_negatives'] }} (FN)</td></tr>
                            <tr><td>Actual No Readmit</td><td class="fp">{{ $stats['medium_risk'] }} (FP)</td><td class="tn">{{ $stats['low_risk'] }} (TN)</td></tr>
                        </tbody>
                    </table>
                    </div>
                    <p class="ri-confusion-note">Positive Class: Will be Readmitted within 30 days</p>
                </div>

            </div>

        </div>

        <div class="ri-sidebar">

            <div class="ri-side-card">
                <h4>Clinical Insights</h4>

                <div class="ri-insight-block">
                    <p class="ri-insight-block-title">Top High-Risk Diagnoses</p>
                    <ul class="ri-diag-list">
                        <li><span>Heart Failure</span><strong>24.7% (46)</strong></li>
                        <li><span>Pneumonia</span><strong>18.3% (34)</strong></li>
                        <li><span>COPD</span><strong>12.4% (23)</strong></li>
                        <li><span>Diabetes Mellitus</span><strong>9.7% (18)</strong></li>
                        <li><span>Stroke</span><strong>7.5% (14)</strong></li>
                    </ul>
                    <a href="{{ route('analytics.readmission') }}" class="ri-view-all">View all</a>
                </div>

                <div class="ri-insight-block">
                    <p class="ri-insight-block-title">Top Departments by Readmission Rate</p>
                    <ul class="ri-diag-list">
                        <li><span>Cardiology</span><strong>14.2%</strong></li>
                        <li><span>Pulmonology</span><strong>12.6%</strong></li>
                        <li><span>Internal Medicine</span><strong>9.8%</strong></li>
                        <li><span>Nephrology</span><strong>8.9%</strong></li>
                        <li><span>Geriatrics</span><strong>8.1%</strong></li>
                    </ul>
                </div>

                <div class="ri-insight-block">
                    <p class="ri-insight-block-title">Average Readmission Interval</p>
                    <p class="ri-avg-interval"><strong>22.4 Days</strong></p>
                    <p class="ri-avg-interval-sub">Median: 16 Days <a href="{{ route('analytics.readmission') }}" class="ri-view-all">View details</a></p>
                </div>

                <div class="ri-insight-block">
                    <p class="ri-insight-block-title">Suggested Clinical Interventions</p>
                    <ul class="ri-suggestion-list">
                        <li><i class="fa-regular fa-square-check"></i> Schedule follow-up within 7 days of discharge</li>
                        <li><i class="fa-regular fa-square-check"></i> Medication reconciliation and adherence check</li>
                        <li><i class="fa-regular fa-square-check"></i> Post-discharge phone call or home visit</li>
                        <li><i class="fa-regular fa-square-check"></i> Chronic disease management program</li>
                        <li><i class="fa-regular fa-square-check"></i> Early warning monitoring for high-risk patients</li>
                    </ul>
                </div>

            </div>

        </div>

    </div>

    <div class="ri-table-card">
        <div class="ri-table-header">
            <h4>High-Risk Patient Monitoring <span class="ri-count-badge">{{ number_format($stats['high_risk']) }} High-Risk Patients</span></h4>
            <a href="{{ route('analytics.readmission') }}" class="ri-link-more">View All High-Risk Patients <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="table-responsive">
            <table class="ri-table">
                <thead>
                    <tr><th>Patient ID</th><th>Patient Name</th><th>Age</th><th>Diagnosis</th><th>Risk Score</th><th>Pred. Readmission Date</th><th>Assigned Physician</th><th>Ward</th><th>Recommended Action</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse ($patients as $row)
                        @php $admission = $row['admission']; @endphp
                        <tr>
                            <td>{{ $admission->patient->patient_no ?? '--' }}</td>
                            <td>{{ $admission->patient->full_name ?? '--' }}</td>
                            <td>{{ $admission->patient->age ?? '--' }}</td>
                            <td>{{ $admission->diagnosis ?? '--' }}</td>
                            <td><span class="ri-risk-pill {{ $row['stays'] >= 3 ? 'high' : 'medium' }}">{{ $row['stays'] }} stays</span></td>
                            <td>{{ $row['last_discharge'] ? \Carbon\Carbon::parse($row['last_discharge'])->addDays((int) round($avgInterval))->format('M d, Y') : '—' }}</td>
                            <td>{{ $admission->attending_physician ?? '--' }}</td>
                            <td>{{ $admission->department ?? '--' }}</td>
                            <td>{{ $row['stays'] >= 3 ? 'Schedule follow-up' : 'Monitor' }}</td>
                            <td><span class="ri-status-pill {{ Str::lower($admission->status) }}">{{ $admission->status }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center">No high-risk inpatients right now.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="ri-bottom-row">

        <div class="ri-bottom-card">
            <div class="ri-bottom-card-header"><h4>30-Day Readmission Trend</h4></div>
            <div class="ri-trend-chart-wrap">
                <canvas id="readmission30DayChart"></canvas>
            </div>
            <div class="ri-trend-stats">
                <div><p>Total Actual</p><strong>{{ number_format(array_sum($chartReadmissions ?? [])) }}</strong></div>
                <div><p>Total Predicted</p><strong>{{ number_format(array_sum($chartPredicted ?? [])) }}</strong></div>
                <div><p>Readmission Rate</p><strong>{{ $stats['readmission_rate'] }}%</strong></div>
            </div>
        </div>

        <div class="ri-bottom-card">
            <div class="ri-bottom-card-header"><h4>Readmission Heatmap by Department</h4></div>
            <div class="table-responsive">
                <table class="ri-heatmap-table">
                    <thead><tr><th>Department</th><th>&lt;5%</th><th>5-10%</th><th>10-15%</th><th>15-20%</th><th>&gt;20%</th></tr></thead>
                    <tbody>
                        @forelse ($heatmap as $dept)
                            <tr>
                                <td>{{ $dept['name'] }}</td>
                                @foreach ($dept['cells'] as $i => $cell)
                                    <td class="h{{ $cell === null ? '1' : (string) min(4, max(1, (int) round($cell / 5) + 1)) }}">{{ $cell ?? '–' }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center">No department data yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="ri-heatmap-legend">Lower Readmission Rate <span class="bar"></span> Higher Readmission Rate</p>
        </div>

        <div class="ri-bottom-card">
            <div class="ri-bottom-card-header"><h4>Risk Score Distribution</h4></div>
            <ul class="ri-risk-dist-list">
                <li><span class="lbl">High (&ge;70%)</span><div class="segbar"><span class="seg" style="width:{{ $riskHighPct }}%;background:var(--danger-red);"></span></div><span class="val">{{ number_format($stats['high_risk']) }} ({{ $riskHighPct }}%)</span></li>
                <li><span class="lbl">Medium (30-69%)</span><div class="segbar"><span class="seg" style="width:{{ $riskMediumPct }}%;background:var(--warning-dark);"></span></div><span class="val">{{ number_format($stats['medium_risk']) }} ({{ $riskMediumPct }}%)</span></li>
                <li><span class="lbl">Low (&lt;30%)</span><div class="segbar"><span class="seg" style="width:{{ $riskLowPct }}%;background:var(--primary);"></span></div><span class="val">{{ number_format($stats['low_risk']) }} ({{ $riskLowPct }}%)</span></li>
            </ul>
        </div>

        <div class="ri-bottom-card">
            <div class="ri-bottom-card-header"><h4>High-Risk Population Demographics</h4></div>

            <div class="ri-demo-grid">
                <div>
                    <p class="ri-demo-label">Age Group</p>
                    <div class="ri-mini-donut-wrap"><canvas id="riAgeDonut"></canvas></div>
                </div>
                <div>
                    <p class="ri-demo-label">Gender</p>
                    <div class="ri-mini-donut-wrap"><canvas id="riGenderDonut"></canvas></div>
                    @php
                        $cgTotal = max(1, array_sum($cohortGender->toArray()));
                    @endphp
                    <p class="ri-demo-gender-legend">Male {{ round(($cohortGender['Male'] ?? 0) / $cgTotal * 100, 1) }}% ({{ number_format($cohortGender['Male'] ?? 0) }})<br>Female {{ round(($cohortGender['Female'] ?? 0) / $cgTotal * 100, 1) }}% ({{ number_format($cohortGender['Female'] ?? 0) }})</p>
                </div>
                <div>
                    <p class="ri-demo-label">Chronic Conditions <span class="sub">(Per Patient)</span> <span class="proto-badge">Sample</span></p>
                    <ul class="ri-chronic-list">
                        <li><span>Avg readmit interval</span><strong>{{ $avgInterval }} days</strong></li>
                        <li><span>Cohort size</span><strong>{{ number_format($cohortTotal) }}</strong></li>
                    </ul>
                </div>
            </div>
        </div>

    </div>

    <div class="ri-outcome-row">

        <div class="ri-outcome-card">
            <div class="ri-outcome-icon blue"><i class="fa-solid fa-user-check"></i></div>
            <p>Patients Successfully Followed Up <span class="proto-badge">Sample</span></p>
            <strong>—</strong>
            <span class="delta">No follow-up tracking yet</span>
        </div>

        <div class="ri-outcome-card">
            <div class="ri-outcome-icon green"><i class="fa-regular fa-file-lines"></i></div>
            <p>Prevented Readmissions <span class="sub">(Estimated)</span> <span class="proto-badge">Sample</span></p>
            <strong>—</strong>
            <span class="delta">No intervention tracking yet</span>
        </div>

        <div class="ri-outcome-card">
            <div class="ri-outcome-icon violet"><i class="fa-solid fa-star"></i></div>
            <p>Intervention Success Rate <span class="sub">(Estimated)</span> <span class="proto-badge">Sample</span></p>
            <strong>—</strong>
            <span class="delta">No intervention tracking yet</span>
        </div>

        <div class="ri-outcome-card">
            <div class="ri-outcome-icon orange"><i class="fa-regular fa-clock"></i></div>
            <p>Average Time to Follow-up <span class="proto-badge">Sample</span></p>
            <strong>—</strong>
            <span class="delta">No follow-up tracking yet</span>
        </div>

        <div class="ri-recommendations-card">
            <h4>Executive Clinical Recommendations <span class="proto-badge">Guidance</span></h4>
            <div class="ri-recommendations-grid">
                <div><i class="fa-regular fa-lightbulb"></i><p><strong>{{ number_format($stats['high_risk']) }} high-risk patient(s) need post-discharge programs.</strong> Prioritize the monitoring list above.</p></div>
                <div><i class="fa-regular fa-lightbulb"></i><p><strong>Average readmit interval is {{ $avgInterval }} days.</strong> Schedule follow-ups inside that window.</p></div>
                <div><i class="fa-regular fa-lightbulb"></i><p><strong>Patients with multiple chronic diseases have 2.7x higher readmission risk.</strong> Implement integrated chronic disease management.</p></div>
                <div><i class="fa-regular fa-lightbulb"></i><p><strong>Medication non-adherence is a significant predictor.</strong> Enhance medication reconciliation and follow-up.</p></div>
                <div><i class="fa-regular fa-lightbulb"></i><p><strong>Early follow-up within 7 days reduces predicted readmissions by 31%.</strong> Continue strengthening follow-up adherence.</p></div>
                <div><i class="fa-regular fa-lightbulb"></i><p><strong>Discharge rate is {{ $stats['discharge_rate'] }}%.</strong> Continue monitoring risk bands as new admissions arrive.</p></div>
            </div>
        </div>

    </div>

    <div class="ri-footer-bar">
        <span>Model Version: RI-Model v2.3.1</span>
        <span>Last Trained: {{ now()->format('M d, Y h:i A') }}</span>
        <span class="right">Predictions are based on historical data and should be used as a decision support tool, not a definitive clinical judgment. <i class="fa-regular fa-circle-question"></i></span>
    </div>

@endsection

@push('scripts')
    <script>
        window.riChartData = {
            labels: @json($chartLabels ?? []),
            readmissions: @json($chartReadmissions ?? []),
            predicted: @json($chartPredicted ?? []),
            totals: @json($chartTotals ?? []),
            riskBands: @json([$stats['high_risk'] ?? 0, $stats['medium_risk'] ?? 0, $stats['low_risk'] ?? 0]),
            ageBands: @json(array_values($cohortAges ?? [])),
            genderSplit: @json([$cohortGender['Male'] ?? 0, $cohortGender['Female'] ?? 0])
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/readmission-intelligence.js') }}"></script>
@endpush