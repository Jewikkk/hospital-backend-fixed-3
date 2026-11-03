@extends('layouts.app')

@section('title', 'Dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/dashboard.css') }}">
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
            <p class="dash-subheading">Administration, Finance &amp; Healthcare Intelligence Dashboard
                <span class="dash-role-badge">{{ auth()->user()->role ?? '' }}</span>
            </p>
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
            <h3 class="dash-kpi-value">{{ \App\Services\PiiMasker::formatMoneyTotal($stats['daily_revenue'] ?? 0, $moneyLevel ?? 'none') }}</h3>
            @if(($moneyLevel ?? 'none') === 'none')
                <p class="dash-kpi-sub">Restricted for clinical roles</p>
            @else
            @php($t = $trend($deltas['daily_revenue'], 'from yesterday'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            @endif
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

    {{-- Row 2: module-gap KPIs (billing / discharge / labs / claims aging) --}}
    <div class="dash-kpi-strip dash-kpi-strip-secondary">

        @if(auth()->user()->canAccessModule('billing'))
        <div class="dash-kpi-card">
            <div class="dash-kpi-icon danger"><i class="fa-solid fa-file-circle-exclamation"></i></div>
            <p class="dash-kpi-label">Overdue Invoices</p>
            <h3 class="dash-kpi-value danger">{{ number_format($kpi2['overdue_count'] ?? 0) }}</h3>
            <p class="dash-kpi-sub">{{ \App\Services\PiiMasker::formatMoneyTotal($kpi2['overdue_amount'] ?? 0, $moneyLevel ?? 'none') }} overdue</p>
            @php($t = $trend($kpi2Deltas['overdue'] ?? 0, 'from last month'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="overdueSparkline"></canvas></div>
        </div>

        <div class="dash-kpi-card">
            <div class="dash-kpi-icon orange"><i class="fa-solid fa-bed-pulse"></i></div>
            <p class="dash-kpi-label">Discharge Queue</p>
            <h3 class="dash-kpi-value">{{ number_format($kpi2['discharge_queue'] ?? 0) }}</h3>
            <p class="dash-kpi-sub">{{ number_format($kpi2['discharge_ready'] ?? 0) }} ready for discharge</p>
            @php($t = $trend($kpi2Deltas['discharge_queue'] ?? 0, 'vs yesterday'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="dischargeQueueSparkline"></canvas></div>
        </div>
        @endif

        @if(auth()->user()->canAccessModule('emr'))
        <div class="dash-kpi-card">
            <div class="dash-kpi-icon teal"><i class="fa-solid fa-flask-vial"></i></div>
            <p class="dash-kpi-label">Labs Pending</p>
            <h3 class="dash-kpi-value">{{ number_format($kpi2['labs_pending'] ?? 0) }}</h3>
            <p class="dash-kpi-sub">{{ number_format($kpi2['labs_critical'] ?? 0) }} critical (High, unreleased)</p>
            @php($t = $trend($kpi2Deltas['labs_pending'] ?? 0, 'vs yesterday'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="labsPendingSparkline"></canvas></div>
        </div>
        @endif

        @if(auth()->user()->canAccessModule('claims'))
        <div class="dash-kpi-card">
            <div class="dash-kpi-icon purple"><i class="fa-solid fa-hourglass-half"></i></div>
            <p class="dash-kpi-label">Claims Aging 30d+</p>
            <h3 class="dash-kpi-value">{{ number_format($kpi2['claims_aging_30'] ?? 0) }}</h3>
            <p class="dash-kpi-sub">Avg {{ $kpi2['avg_days_pending'] ?? 0 }} days pending</p>
            @php($t = $trend($kpi2Deltas['claims_aging'] ?? 0, 'from last month'))
            <div class="dash-kpi-trend {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</div>
            <div class="dash-kpi-spark"><canvas id="claimsAgingSparkline"></canvas></div>
        </div>
        @endif

    </div>

    <div class="row g-4 mb-4 align-items-stretch">

        <div class="col-lg-4">
            <div class="dash-analytics-card h-100">
                <div class="dash-analytics-header">
                    <h4>Revenue Trend <span class="sub">(This Month)</span></h4>
                </div>
                @if(($moneyLevel ?? 'none') === 'full')
                <ul class="dash-chart-legend">
                    <li><span class="dot" style="background:var(--primary)"></span> Revenue</li>
                </ul>
                <div class="dash-chart-wrap">
                    <canvas id="revenueTrendChart"></canvas>
                </div>
                @else
                <p class="dash-action-empty">Revenue chart restricted — totals only for your role.</p>
                <div class="dash-chart-wrap" aria-hidden="true" style="display:none;"><canvas id="revenueTrendChart"></canvas></div>
                @endif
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
                    <?php
                        $rdHigh = $chartData['readmission_donut']['high'] ?? 0;
                        $rdMed  = $chartData['readmission_donut']['medium'] ?? 0;
                        $rdLow  = $chartData['readmission_donut']['low'] ?? 0;
                        $rdTotal = $rdHigh + $rdMed + $rdLow ?: 1;
                    ?>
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
                    @if(($moneyLevel ?? 'none') === 'none')
                        <h3 class="dash-overview-value">— Restricted</h3>
                    @else
                    <h3 class="dash-overview-value">{{ $overview['billing_collection_rate'] }}%</h3>
                    @endif
                    @php($t = $trend($overviewDeltas['collection_rate'], 'from last month'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

            <div class="dash-overview-item">
                <div class="dash-overview-icon red-soft"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                <div>
                    <p class="dash-overview-label">Outstanding Balance</p>
                    <h3 class="dash-overview-value">{{ \App\Services\PiiMasker::formatMoneyTotal($overview['outstanding_balance'] ?? 0, $moneyLevel ?? 'none') }}</h3>
                    @php($t = $trend($overviewDeltas['outstanding_balance'], 'from last month'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

            <div class="dash-overview-item">
                <div class="dash-overview-icon blue"><i class="fa-solid fa-bed"></i></div>
                <div>
                    <p class="dash-overview-label">Bed Occupancy</p>
                    <h3 class="dash-overview-value {{ ($overview['bed_occupancy_pct'] ?? 0) > 85 ? 'dash-occupancy-high' : ((($overview['bed_occupancy_pct'] ?? 0) > 70) ? 'dash-occupancy-warn' : 'dash-occupancy-ok') }}">{{ $overview['bed_occupancy_pct'] ?? 0 }}%</h3>
                    <p class="dash-overview-sub">{{ number_format($overview['beds_occupied'] ?? $overview['current_inpatients']) }} / {{ number_format($overview['bed_capacity'] ?? 350) }} beds</p>
                    @php($t = $trend($overviewDeltas['bed_occupancy'] ?? 0, 'vs yesterday', 'pts'))
                    <p class="dash-overview-delta {{ $t['dir'] }}"><i class="fa-solid fa-arrow-{{ $t['dir'] === 'up' ? 'up' : ($t['dir'] === 'down' ? 'down' : 'minus') }}"></i> {{ $t['label'] }}</p>
                </div>
            </div>

        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="dash-analytics-card h-100">
                <div class="dash-analytics-header"><h4>Patients Per Doctor</h4></div>
                <div class="table-responsive">
                    <table class="table table-sm">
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
        </div>
        <div class="col-lg-6">
            <div class="dash-analytics-card h-100">
                <div class="dash-analytics-header"><h4>Common Diagnoses</h4></div>
                <div class="table-responsive">
                    <table class="table table-sm">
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
    </div>

    {{-- Action Center: what needs attention today (top 5 each) --}}
    <div class="dash-analytics-card dash-action-card">
        <div class="dash-analytics-header">
            <h4>Action Center <span class="sub">(Needs Attention)</span></h4>
        </div>

        <div class="dash-action-grid">

            @if(auth()->user()->canAccessModule('billing'))
            <div class="dash-action-col">
                <div class="dash-action-col-header">
                    <h5><i class="fa-solid fa-file-circle-exclamation"></i> Overdue Invoices</h5>
                    <a href="{{ route('billing.billing', ['status' => 'Overdue']) }}" class="dash-link-more">View all <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                @forelse(($actionOverdue ?? []) as $inv)
                    <div class="dash-action-row">
                        <div>
                            <strong>{{ $inv->invoice_no }}</strong>
                            <p>{{ $inv->patient ? $inv->patient->first_name . ' ' . $inv->patient->last_name : '—' }} &bull; {{ $inv->invoice_date ? $inv->invoice_date->format('M d, Y') : '—' }}</p>
                        </div>
                        <span class="dash-action-amt danger">{{ \App\Services\PiiMasker::maskMoneyRow((float) $inv->total_amount - (float) $inv->paid_amount, $moneyLevel ?? 'none') }}</span>
                    </div>
                @empty
                    <p class="dash-action-empty">No overdue invoices. 🎉</p>
                @endforelse
            </div>

            <div class="dash-action-col">
                <div class="dash-action-col-header">
                    <h5><i class="fa-solid fa-bed-pulse"></i> Discharge Queue</h5>
                    <a href="{{ route('billing.discharge-clearance') }}" class="dash-link-more">View all <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                @forelse(($actionDischarge ?? []) as $cl)
                    <div class="dash-action-row">
                        <div>
                            <strong>{{ $cl->patient ? $cl->patient->first_name . ' ' . $cl->patient->last_name : '—' }}</strong>
                            <p><span class="dash-status-pill">{{ $cl->status }}</span> &bull; {{ $cl->last_updated ? $cl->last_updated->diffForHumans() : '—' }}</p>
                        </div>
                        <span class="dash-action-amt">{{ $cl->admission->admission_no ?? '' }}</span>
                    </div>
                @empty
                    <p class="dash-action-empty">Queue clear. 🎉</p>
                @endforelse
            </div>
            @endif

            @if(auth()->user()->canAccessModule('claims'))
            <div class="dash-action-col">
                <div class="dash-action-col-header">
                    <h5><i class="fa-solid fa-hourglass-half"></i> Aging Claims</h5>
                    <a href="{{ route('claims.pending') }}" class="dash-link-more">View all <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                @forelse(($actionAgingClaims ?? []) as $claim)
                    <div class="dash-action-row">
                        <div>
                            <strong>{{ $claim->claim_no }}</strong>
                            <p>{{ $claim->patient ? $claim->patient->first_name . ' ' . $claim->patient->last_name : '—' }} &bull; filed {{ $claim->date_filed ? $claim->date_filed->format('M d, Y') : '—' }}</p>
                        </div>
                        <span class="dash-action-amt">{{ \App\Services\PiiMasker::maskMoneyRow((float) $claim->amount_claimed, $moneyLevel ?? 'none') }}</span>
                    </div>
                @empty
                    <p class="dash-action-empty">No aging claims. 🎉</p>
                @endforelse
            </div>
            @endif

            @if(auth()->user()->canAccessModule('emr'))
            <div class="dash-action-col">
                <div class="dash-action-col-header">
                    <h5><i class="fa-solid fa-flask-vial"></i> Critical Labs &amp; High-Risk</h5>
                    <a href="{{ route('emr.laboratory-results') }}" class="dash-link-more">View labs <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                @forelse(($actionCriticalLabs ?? []) as $lab)
                    <div class="dash-action-row">
                        <div>
                            <strong>{{ $lab->request_no }} — {{ $lab->test_type }}</strong>
                            <p>{{ $lab->patient ? $lab->patient->first_name . ' ' . $lab->patient->last_name : '—' }} &bull; {{ $lab->priority }} &bull; {{ $lab->date_requested ? $lab->date_requested->format('M d, Y') : '—' }}</p>
                        </div>
                        <span class="dash-status-pill danger">{{ $lab->status }}</span>
                    </div>
                @empty
                    <p class="dash-action-empty">No critical labs. 🎉</p>
                @endforelse
                @if(auth()->user()->canAccessModule('analytics') || auth()->user()->canAccessModule('emr'))
                    <div class="dash-action-subheader"><span>High-risk inpatients (2+ admissions)</span><a href="{{ route('analytics.readmission') }}" class="dash-link-more small">View all</a></div>
                    @forelse(($actionHighRisk ?? []) as $adm)
                        <div class="dash-action-row">
                            <div>
                                <strong>{{ $adm->patient ? $adm->patient->first_name . ' ' . $adm->patient->last_name : '—' }}</strong>
                                <p>{{ $adm->department ?? '—' }} &bull; admitted {{ $adm->admission_date ? $adm->admission_date->format('M d, Y') : '—' }}</p>
                            </div>
                        </div>
                    @empty
                        <p class="dash-action-empty">No high-risk inpatients.</p>
                    @endforelse
                @endif
            </div>
            @endif

        </div>
    </div>

    @if(auth()->user()->canAccessModule('admin'))
    <div class="dash-analytics-card dash-sys-health-card">
        <div class="dash-analytics-header">
            <h4>System Health <span class="sub">(Admin only)</span></h4>
            <a href="{{ route('admin.activity-logs') }}" class="dash-link-more">View activity logs <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="dash-sys-health-grid">
            <div class="dash-sys-item">
                <div class="dash-overview-icon red-soft"><i class="fa-solid fa-lock"></i></div>
                <div><p class="dash-overview-label">Locked Accounts</p><h3 class="dash-overview-value">{{ $sysHealth['locked'] ?? 0 }}</h3></div>
            </div>
            <div class="dash-sys-item">
                <div class="dash-overview-icon orange"><i class="fa-solid fa-user-clock"></i></div>
                <div><p class="dash-overview-label">Pending Approvals</p><h3 class="dash-overview-value">{{ $sysHealth['pending_users'] ?? 0 }}</h3></div>
            </div>
            <div class="dash-sys-item">
                <div class="dash-overview-icon blue"><i class="fa-solid fa-list-check"></i></div>
                <div><p class="dash-overview-label">Activity Today</p><h3 class="dash-overview-value">{{ $sysHealth['activity_today'] ?? 0 }}</h3></div>
            </div>
            <div class="dash-sys-item">
                <div class="dash-overview-icon green-soft"><i class="fa-solid fa-database"></i></div>
                <div>
                    <p class="dash-overview-label">Last Backup</p>
                    @if(!empty($sysHealth['last_backup']))
                        <h3 class="dash-overview-value small">{{ $sysHealth['last_backup']->backup_name }}</h3>
                        <p class="dash-overview-sub">{{ $sysHealth['last_backup']->status }} &bull; {{ $sysHealth['last_backup']->run_at ? $sysHealth['last_backup']->run_at->diffForHumans() : '—' }}</p>
                    @else
                        <h3 class="dash-overview-value small">No backups yet</h3>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif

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
                @if(($moneyLevel ?? 'none') === 'full')
                <ul class="dash-chart-legend">
                    <li><span class="dot" style="background:var(--primary)"></span> Revenue</li>
                </ul>
                <div class="dash-chart-wrap">
                    <canvas id="financialOverviewChart"></canvas>
                </div>
                @else
                <p class="dash-action-empty">Financial chart restricted — totals only for your role.</p>
                <div class="dash-chart-wrap" aria-hidden="true" style="display:none;"><canvas id="financialOverviewChart"></canvas></div>
                @endif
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
                            <?php
                                $insightReadmission = $overviewDeltas['readmission_rate'] ?? 0;
                                $insightInsurance   = $overview['insurance_approval_rate'] ?? 0;
                                $insightAlos        = $overview['avg_length_of_stay'] ?? 0;
                                $insightRevenue     = $overview['billing_collection_rate'] ?? 0;
                                $insightHighRisk    = $deltas['readmission_risk'] ?? 0;
                            ?>
                            <li><i class="fa-solid fa-circle-check"></i> Readmission rate changed by {{ abs($insightReadmission) }}% {{ $insightReadmission >= 0 ? 'this' : 'last' }} month.</li>
                            <li><i class="fa-solid fa-circle-check"></i> Insurance approval rate is {{ $insightInsurance }}%.</li>
                            <li><i class="fa-solid fa-circle-check"></i> Average length of stay is {{ $insightAlos }} days.</li>
                            @if(($moneyLevel ?? 'none') !== 'none')
                            <li><i class="fa-solid fa-circle-check"></i> Billing collection rate is {{ $insightRevenue }}%.</li>
                            @endif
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
    <script src="{{ vasset('assets/js/dashboard.js') }}"></script>
@endpush