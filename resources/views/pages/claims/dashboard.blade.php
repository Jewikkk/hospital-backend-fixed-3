@extends('layouts.app')

@section('title', 'Claims Dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/claims-dashboard.css') }}">
@endpush

@section('content')

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @php
        $statusClass = static function ($status) {
            return match ($status) {
                'For Review' => 'review',
                'Approved' => 'approved',
                'Rejected' => 'rejected',
                default => 'pending',
            };
        };
        $inlinePct = static function ($n, $total) {
            return $total > 0 ? round($n / $total * 100, 1) : 0;
        };
    @endphp

    <div class="cd-header-row">
        <div>
            <div class="cd-title-row">
                <h1 class="cd-title">Claims Dashboard</h1>
                <span class="cd-action-badge"><i class="fa-solid fa-satellite-dish"></i> Real-time Data</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Insurance Claims</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Claims Dashboard</span>
            </p>
        </div>

        <div class="cd-header-actions">
            <span class="cd-date-range"><i class="fa-regular fa-calendar"></i> Jul 01, 2026 &ndash; Jul 11, 2026</span>
            <button class="btn-cd-outline"><i class="fa-regular fa-calendar-check"></i> Schedule Report</button>
            <button class="btn-cd-primary">
                <i class="fa-solid fa-download"></i>
                Export Report
                <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
            </button>
        </div>
    </div>

    <p class="cd-subtitle">Monitor insurance claims performance, approvals, and reimbursements in real-time.</p>

    <div class="cd-main-grid">

        <div class="cd-main-col">

            <div class="cd-kpi-strip">

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon green"><i class="fa-regular fa-file-lines"></i></div>
                    <p class="cd-kpi-label">Total Claims</p>
                    <h3 class="cd-kpi-value">{{ number_format($stats['total']) }}</h3>
                    <div class="cd-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 18.5% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkTotalClaims"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon blue"><i class="fa-regular fa-clock"></i></div>
                    <p class="cd-kpi-label">Pending Claims</p>
                    <h3 class="cd-kpi-value">{{ number_format($stats['pending']) }}</h3>
                    <div class="cd-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 12.6% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkPendingClaims"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon teal"><i class="fa-regular fa-circle-check"></i></div>
                    <p class="cd-kpi-label">Approved Claims</p>
                    <h3 class="cd-kpi-value">{{ number_format($stats['approved']) }}</h3>
                    <div class="cd-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 22.9% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkApprovedClaims"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon pink"><i class="fa-regular fa-circle-xmark"></i></div>
                    <p class="cd-kpi-label">Rejected Claims</p>
                    <h3 class="cd-kpi-value">{{ number_format($stats['rejected']) }}</h3>
                    <div class="cd-kpi-trend danger"><i class="fa-solid fa-arrow-down"></i> 5.3% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkRejectedClaims"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon violet"><i class="fa-solid fa-circle-check"></i></div>
                    <p class="cd-kpi-label">Approval Rate</p>
                    <h3 class="cd-kpi-value">{{ $stats['approval_rate'] }}%</h3>
                    <div class="cd-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 8.7% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkApprovalRate"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon orange"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                    <p class="cd-kpi-label">Total Claim Value</p>
                    <h3 class="cd-kpi-value">&#8369;{{ number_format($stats['total_value'], 2) }}</h3>
                    <div class="cd-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 16.7% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkTotalValue"></canvas></div>
                </div>

            </div>

            <div class="cd-charts-row">

                <div class="cd-chart-card wide">
                    <div class="cd-chart-header">
                        <h4>Claims Status Trend</h4>
                        <select class="cd-period-select">
                            <option>This Month</option>
                            <option>Last Month</option>
                        </select>
                    </div>
                    <div class="cd-trend-chart-wrap">
                        <canvas id="claimsStatusTrendChart"></canvas>
                    </div>
                    <div class="cd-chart-legend">
                        <span><span class="dot" style="background:#2563EB;"></span> Total Claims</span>
                        <span><span class="dot" style="background:var(--primary);"></span> Approved</span>
                        <span><span class="dot" style="background:var(--danger-red);"></span> Rejected</span>
                        <span><span class="dot" style="background:var(--warning-dark);"></span> Pending</span>
                    </div>
                </div>

                <div class="cd-chart-card">
                    <div class="cd-chart-header">
                        <h4>HMO Provider Distribution</h4>
                    </div>
                    <div class="cd-donut-wrap">
                        <canvas id="hmoProviderDonut"></canvas>
                        <div class="cd-donut-center">
                            <strong>{{ number_format($stats['total']) }}</strong>
                            <p>Total Claims</p>
                        </div>
                    </div>
                    <ul class="cd-mini-legend">
                        <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>PhilHealth</span><span class="amt"><span class="pct">45.8%</span><strong>(123)</strong></span></li>
                        <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Maxicare</span><span class="amt"><span class="pct">20.6%</span><strong>(55)</strong></span></li>
                        <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>Intellicare</span><span class="amt"><span class="pct">15.3%</span><strong>(41)</strong></span></li>
                        <li><span class="lbl"><span class="dot" style="background:var(--purple);"></span>Medicare</span><span class="amt"><span class="pct">8.2%</span><strong>(22)</strong></span></li>
                        <li><span class="lbl"><span class="dot" style="background:var(--teal);"></span>Cardiology Care</span><span class="amt"><span class="pct">5.6%</span><strong>(15)</strong></span></li>
                        <li><span class="lbl"><span class="dot" style="background:var(--border-muted);"></span>Others</span><span class="amt"><span class="pct">4.5%</span><strong>(12)</strong></span></li>
                    </ul>
                </div>

                <div class="cd-chart-card">
                    <div class="cd-chart-header">
                        <h4>Claims Approval Rate</h4>
                    </div>
                    <div class="cd-gauge-wrap">
                        <canvas id="approvalRateGauge"></canvas>
                        <div class="cd-gauge-center">
                            <strong>{{ $stats['approval_rate'] }}%</strong>
                            <p>Approval Rate</p>
                            <span class="cd-gauge-trend"><i class="fa-solid fa-arrow-up"></i> 8.7% from last month</span>
                        </div>
                    </div>
                    <div class="cd-gauge-stats">
                        <div>
                            <p>Approved Amount</p>
                            <strong class="green">&#8369;{{ number_format($stats['approved'], 2) !== '0.00' ? number_format(round($stats['total_value'] * ($stats['approval_rate'] / 100), 2), 2) : '0.00' }}</strong>
                        </div>
                        <div>
                            <p>Rejected Amount</p>
                            <strong class="red">&#8369;{{ number_format(round($stats['total_value'] * (1 - $stats['approval_rate'] / 100), 2), 2) }}</strong>
                        </div>
                    </div>
                </div>

            </div>

            <div class="cd-table-card">
                <div class="cd-table-header">
                    <h4>Recent Claims</h4>
                    <a href="{{ route('claims.pending') }}" class="cd-link-more">View All Claims <i class="fa-solid fa-arrow-right"></i></a>
                </div>

                <div class="table-responsive">
                    <table class="cd-table">
                        <thead>
                            <tr>
                                <th>Claim No.</th>
                                <th>Patient Name</th>
                                <th>Provider</th>
                                <th>Admission No.</th>
                                <th>Date Filed</th>
                                <th>Amount Claimed</th>
                                <th>Status</th>
                                <th>Next Action</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>

                            @forelse ($claims as $claim)
                                <tr>
                                    <td><a href="{{ route('claims.show', $claim) }}" class="cd-claim-link">{{ $claim->claim_no }}</a></td>
                                    <td>{{ $claim->patient->full_name }}</td>
                                    <td>{{ $claim->insurance_provider }}</td>
                                    <td>{{ $claim->admission->admission_no ?? '-' }}</td>
                                    <td>{{ $claim->date_filed->format('M d, Y') }}</td>
                                    <td>&#8369;{{ number_format($claim->amount_claimed, 2) }}</td>
                                    <td><span class="cd-status-pill {{ $statusClass($claim->status) }}">{{ $claim->status }}</span></td>
                                    <td>{{ $claim->next_action }}</td>
                                    <td>
                                        <div class="cd-row-actions">
                                            <button title="View" data-url="{{ route('claims.show', $claim) }}"><i class="fa-regular fa-eye"></i></button>
                                            @include('pages.claims.partials.claim-actions', ['claim' => $claim])
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center">No claims found.</td>
                                </tr>
                            @endforelse

                        </tbody>
                    </table>
                </div>

                <div class="cd-table-footer">
                    <span class="showing">Showing 1 to {{ $claims->count() }} of {{ number_format($stats['total']) }} results</span>
                    <div class="cd-pagination">
                        <button><i class="fa-solid fa-chevron-left"></i></button>
                        <button class="active">1</button>
                        <button>2</button>
                        <button>3</button>
                        <button>4</button>
                        <button>5</button>
                        <span class="ellipsis">&hellip;</span>
                        <button>54</button>
                        <button><i class="fa-solid fa-chevron-right"></i></button>
                    </div>
                </div>
            </div>

            <div class="cd-bottom-row">

                <div class="cd-bottom-card">
                    <div class="cd-bottom-card-header">
                        <h4>Claims by Department</h4>
                        <select class="cd-period-select">
                            <option>This Month</option>
                        </select>
                    </div>
                    <ul class="cd-bar-list">
                        <li class="cd-bar-row"><span class="cd-bar-label">Internal Medicine</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:100%;"></span></div><span class="cd-bar-amount">86 <span class="pct">(32.1%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Surgery</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:74%;"></span></div><span class="cd-bar-amount">64 <span class="pct">(23.9%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">OB-GYN</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:46%;"></span></div><span class="cd-bar-amount">40 <span class="pct">(14.9%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Pediatrics</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:36%;"></span></div><span class="cd-bar-amount">31 <span class="pct">(11.6%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Cardiology</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:28%;"></span></div><span class="cd-bar-amount">24 <span class="pct">(9.0%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Others</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:27%;"></span></div><span class="cd-bar-amount">23 <span class="pct">(8.6%)</span></span></li>
                    </ul>
                    <a href="{{ route('claims.pending') }}" class="cd-view-report-link">View Department Report <i class="fa-solid fa-arrow-right"></i></a>
                </div>

                <div class="cd-bottom-card">
                    <div class="cd-bottom-card-header">
                        <h4>Top Rejection Reasons</h4>
                        <select class="cd-period-select">
                            <option>This Month</option>
                        </select>
                    </div>
                    <ul class="cd-bar-list">
                        <li class="cd-bar-row"><span class="cd-bar-label">Incomplete Docs</span><div class="cd-bar-track"><span class="cd-bar-fill danger" style="width:100%;"></span></div><span class="cd-bar-amount">12 <span class="pct">(30.0%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Not Covered Benefit</span><div class="cd-bar-track"><span class="cd-bar-fill danger" style="width:75%;"></span></div><span class="cd-bar-amount">9 <span class="pct">(22.5%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Exceeds Benefit Limit</span><div class="cd-bar-track"><span class="cd-bar-fill danger" style="width:58%;"></span></div><span class="cd-bar-amount">7 <span class="pct">(17.5%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Wrong Patient Info</span><div class="cd-bar-track"><span class="cd-bar-fill danger" style="width:42%;"></span></div><span class="cd-bar-amount">5 <span class="pct">(12.5%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Late Filing</span><div class="cd-bar-track"><span class="cd-bar-fill danger" style="width:33%;"></span></div><span class="cd-bar-amount">4 <span class="pct">(10.0%)</span></span></li>
                    </ul>
                    <a href="{{ route('claims.rejected') }}" class="cd-view-report-link">View Rejection Report <i class="fa-solid fa-arrow-right"></i></a>
                </div>

                <div class="cd-bottom-card">
                    <div class="cd-bottom-card-header">
                        <h4>Aging of Pending Claims</h4>
                        <select class="cd-period-select">
                            <option>This Month</option>
                        </select>
                    </div>
                    <ul class="cd-bar-list">
                        <li class="cd-bar-row"><span class="cd-bar-label">0 - 7 Days</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:100%;"></span></div><span class="cd-bar-amount">28 <span class="pct">(45.2%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">8 - 15 Days</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:53%;"></span></div><span class="cd-bar-amount">15 <span class="pct">(24.2%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">16 - 30 Days</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:32%;"></span></div><span class="cd-bar-amount">9 <span class="pct">(14.5%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">31 - 60 Days</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:21%;"></span></div><span class="cd-bar-amount">6 <span class="pct">(9.7%)</span></span></li>
                        <li class="cd-bar-row"><span class="cd-bar-label">Over 60 Days</span><div class="cd-bar-track"><span class="cd-bar-fill danger" style="width:14%;"></span></div><span class="cd-bar-amount">4 <span class="pct">(6.4%)</span></span></li>
                    </ul>
                    <p class="cd-avg-days">Average Days Pending: <strong>12.4 days</strong></p>
                </div>

            </div>

        </div>

        <div class="cd-sidebar">

            <div class="cd-side-card">
                <h4>Claims Processing Pipeline</h4>

                <ul class="cd-pipeline-list">

                    <li class="cd-pipeline-item">
                        <span class="cd-pipeline-icon blue"><i class="fa-regular fa-file-lines"></i></span>
                        <div class="cd-pipeline-text">
                            <h6>Claims Filed</h6>
                            <p>{{ number_format($stats['total']) }} &bull; 100% of claims</p>
                        </div>
                    </li>

                    <li class="cd-pipeline-item">
                        <span class="cd-pipeline-icon orange"><i class="fa-regular fa-eye"></i></span>
                        <div class="cd-pipeline-text">
                            <h6>For Review</h6>
                            <p>{{ number_format($stats['pending']) }} &bull; {{ $inlinePct($stats['pending'], $stats['total']) }}% of claims</p>
                        </div>
                    </li>

                    <li class="cd-pipeline-item">
                        <span class="cd-pipeline-icon purple"><i class="fa-solid fa-shield-halved"></i></span>
                        <div class="cd-pipeline-text">
                            <h6>For Approval</h6>
                            <p>48 &bull; 17.9% of claims</p>
                        </div>
                    </li>

                    <li class="cd-pipeline-item">
                        <span class="cd-pipeline-icon green"><i class="fa-solid fa-check"></i></span>
                        <div class="cd-pipeline-text">
                            <h6>Approved</h6>
                            <p>{{ number_format($stats['approved']) }} &bull; {{ $inlinePct($stats['approved'], $stats['total']) }}% of claims</p>
                        </div>
                    </li>

                    <li class="cd-pipeline-item">
                        <span class="cd-pipeline-icon red"><i class="fa-solid fa-xmark"></i></span>
                        <div class="cd-pipeline-text">
                            <h6>Rejected</h6>
                            <p>{{ number_format($stats['rejected']) }} &bull; {{ $inlinePct($stats['rejected'], $stats['total']) }}% of claims</p>
                        </div>
                    </li>

                </ul>
            </div>

            <div class="cd-side-card">
                <div class="cd-side-card-header-row">
                    <h4 style="margin-bottom:0;">Recent Activities</h4>
                    <a href="{{ route('admin.activity-logs') }}" class="cd-link-more small">View All</a>
                </div>

                <ul class="cd-activity-list">

                    <li class="cd-activity-item">
                        <span class="cd-activity-dot blue"></span>
                        <div>
                            <p>New claim CLM-2026-0258 filed by Maria Santos</p>
                            <span>Today, 10:20 AM</span>
                        </div>
                    </li>

                    <li class="cd-activity-item">
                        <span class="cd-activity-dot purple"></span>
                        <div>
                            <p>Documents uploaded for CLM-2026-0257</p>
                            <span>Today, 09:45 AM</span>
                        </div>
                    </li>

                    <li class="cd-activity-item">
                        <span class="cd-activity-dot green"></span>
                        <div>
                            <p>Claim CLM-2026-0256 approved for reimbursement</p>
                            <span>Yesterday, 03:20 PM</span>
                        </div>
                    </li>

                    <li class="cd-activity-item">
                        <span class="cd-activity-dot orange"></span>
                        <div>
                            <p>Claim CLM-2026-0255 moved to review</p>
                            <span>Yesterday, 11:10 AM</span>
                        </div>
                    </li>

                    <li class="cd-activity-item">
                        <span class="cd-activity-dot red"></span>
                        <div>
                            <p>Claim CLM-2026-0254 rejected</p>
                            <span>Jul 09, 04:00 PM</span>
                        </div>
                    </li>

                </ul>
            </div>

            <div class="cd-insights-card">
                <div class="cd-insights-header">
                    <span class="cd-insights-icon"><i class="fa-solid fa-wand-magic-sparkles"></i></span>
                    <h4>AI-Powered Claims Insights</h4>
                </div>

                <ul class="cd-insights-list">
                    <li><span class="dot green"></span> Approval rate increased by 8.7% compared to last month.</li>
                    <li><span class="dot orange"></span> Intellicare has the highest rejection rate at 18.6%.</li>
                    <li><span class="dot blue"></span> Average processing time improved by 1.8 days.</li>
                    <li><span class="dot purple"></span> &#8369;2,120,450.00 in claims are likely for approval this week.</li>
                </ul>

                <a href="{{ route('analytics.reports') }}" class="cd-view-insights-link">View Full Insights <i class="fa-solid fa-arrow-right"></i></a>
            </div>

        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>window.claimsChartData = {!! json_encode($chartData) !!};</script>
    <script src="{{ asset('assets/js/claims-dashboard.js') }}"></script>
    @include('pages.claims.partials.reject-claim-modal')
    <script>
        document.querySelectorAll("[data-reject-url]").forEach(function (btn) {
            btn.addEventListener("click", function () {
                document.getElementById("rejectClaimForm").action = btn.getAttribute("data-reject-url");
                document.getElementById("rejectClaimNo").textContent = btn.getAttribute("data-claim-no");
            });
        });
        document.querySelectorAll("form[data-confirm]").forEach(function (form) {
            form.addEventListener("submit", function (e) {
                if (!window.confirm(form.getAttribute("data-confirm"))) e.preventDefault();
            });
        });
    </script>
@endpush