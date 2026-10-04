@extends('layouts.app')

@section('title', 'Claims Dashboard')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/claims-dashboard.css') }}">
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
            <span class="cd-date-range"><i class="fa-regular fa-calendar"></i> {{ now()->startOfMonth()->format('M d, Y') }} &ndash; {{ now()->format('M d, Y') }}</span>
            <a href="{{ route('analytics.reports') }}" class="btn-cd-outline" style="text-decoration:none;"><i class="fa-regular fa-calendar-check"></i> Schedule Report</a>
            <a href="{{ route('claims.export') }}" class="btn-cd-primary" style="text-decoration:none;">
                <i class="fa-solid fa-download"></i>
                Export Report
            </a>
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
                    @php $d = $deltas['total'] ?? 0; @endphp
                    <div class="cd-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkTotalClaims"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon blue"><i class="fa-regular fa-clock"></i></div>
                    <p class="cd-kpi-label">Pending Claims</p>
                    <h3 class="cd-kpi-value">{{ number_format($stats['pending']) }}</h3>
                    @php $d = $deltas['total'] ?? 0; @endphp
                    <div class="cd-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkPendingClaims"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon teal"><i class="fa-regular fa-circle-check"></i></div>
                    <p class="cd-kpi-label">Approved Claims</p>
                    <h3 class="cd-kpi-value">{{ number_format($stats['approved']) }}</h3>
                    @php $d = $deltas['approved'] ?? 0; @endphp
                    <div class="cd-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkApprovedClaims"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon pink"><i class="fa-regular fa-circle-xmark"></i></div>
                    <p class="cd-kpi-label">Rejected Claims</p>
                    <h3 class="cd-kpi-value">{{ number_format($stats['rejected']) }}</h3>
                    @php $d = $deltas['rejected'] ?? 0; @endphp
                    <div class="cd-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkRejectedClaims"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon violet"><i class="fa-solid fa-circle-check"></i></div>
                    <p class="cd-kpi-label">Approval Rate</p>
                    <h3 class="cd-kpi-value">{{ $stats['approval_rate'] }}%</h3>
                    @php $d = $deltas['approval_rate'] ?? 0; @endphp
                    <div class="cd-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
                    <div class="cd-kpi-spark"><canvas id="sparkApprovalRate"></canvas></div>
                </div>

                <div class="cd-kpi-card">
                    <div class="cd-kpi-icon orange"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                    <p class="cd-kpi-label">Total Claim Value</p>
                    <h3 class="cd-kpi-value">&#8369;{{ number_format($stats['total_value'], 2) }}</h3>
                    @php $d = $deltas['total_value'] ?? 0; @endphp
                    <div class="cd-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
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
                        @php
                        $palette = ['#2563EB', 'var(--primary)', 'var(--warning-dark)', 'var(--purple)', 'var(--teal)', 'var(--border-muted)'];
                        @endphp
                        @foreach(($chartData['hmo']['labels'] ?? []) as $i => $label)
                        <li><span class="lbl"><span class="dot" style="background:{{ $palette[$i] ?? '#94A3B8' }};"></span>{{ $label }}</span><span class="amt"><span class="pct">{{ $chartData['hmo']['data'][$i] ?? 0 }}%</span></span></li>
                        @endforeach
                    </ul>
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
                            @php $d = $deltas['approval_rate'] ?? 0; @endphp
                            <span class="cd-gauge-trend"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% from last month</span>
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
                                            <a href="{{ route('claims.show', $claim) }}" title="View" style="text-decoration:none;"><i class="fa-regular fa-eye"></i></a>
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
                    <span class="showing">Showing {{ $claims->firstItem() ?? 0 }} to {{ $claims->lastItem() ?? 0 }} of {{ number_format($claims->total()) }} results</span>
                    <div class="cd-pagination">
                        @php
                            $currentPage = $claims->currentPage();
                            $lastPage = $claims->lastPage();
                            $pages = $lastPage <= 7 ? range(1, $lastPage) : array_merge([1], $currentPage > 4 ? ['...'] : [], range(max(2, $currentPage-2), min($lastPage-1, $currentPage+2)), $currentPage < $lastPage-3 ? ['...'] : [], [$lastPage]);
                        @endphp
                        <a href="{{ $claims->previousPageUrl() }}" class="page-btn {{ $claims->onFirstPage() ? 'disabled' : '' }}" @if($claims->onFirstPage()) aria-disabled="true" @endif><i class="fa-solid fa-chevron-left"></i></a>
                        @foreach($pages as $p)
                            @if($p === '...')
                                <span class="ellipsis">&hellip;</span>
                            @else
                                <a href="{{ $claims->url($p) }}" class="page-btn {{ $p == $currentPage ? 'active' : '' }}">{{ $p }}</a>
                            @endif
                        @endforeach
                        <a href="{{ $claims->nextPageUrl() }}" class="page-btn {{ !$claims->hasMorePages() ? 'disabled' : '' }}" @if(!$claims->hasMorePages()) aria-disabled="true" @endif><i class="fa-solid fa-chevron-right"></i></a>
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
                        @forelse($departmentBreakdown ?? [] as $dept)
                            <li class="cd-bar-row"><span class="cd-bar-label">{{ $dept['label'] }}</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:{{ $deptMax > 0 ? ($dept['count'] / $deptMax) * 100 : 0 }}%;"></span></div><span class="cd-bar-amount">{{ $dept['count'] }} <span class="pct">({{ $dept['pct'] }}%)</span></span></li>
                        @empty
                            <li class="cd-bar-row"><span class="cd-bar-label">No departments</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:0%;"></span></div><span class="cd-bar-amount">0 <span class="pct">(0%)</span></span></li>
                        @endforelse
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
                        @forelse($rejectionReasons ?? [] as $rej)
                            <li class="cd-bar-row"><span class="cd-bar-label">{{ $rej['label'] }}</span><div class="cd-bar-track"><span class="cd-bar-fill danger" style="width:{{ $rejectionMax > 0 ? ($rej['count'] / $rejectionMax) * 100 : 0 }}%;"></span></div><span class="cd-bar-amount">{{ $rej['count'] }} <span class="pct">({{ $rej['pct'] }}%)</span></span></li>
                        @empty
                            <li class="cd-bar-row"><span class="cd-bar-label">No rejections</span><div class="cd-bar-track"><span class="cd-bar-fill danger" style="width:0%;"></span></div><span class="cd-bar-amount">0 <span class="pct">(0%)</span></span></li>
                        @endforelse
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
                        @forelse($agingData ?? [] as $aging)
                            <li class="cd-bar-row"><span class="cd-bar-label">{{ $aging['label'] }}</span><div class="cd-bar-track"><span class="cd-bar-fill {{ $aging['label'] === 'Over 60 Days' ? 'danger' : '' }}" style="width:{{ $agingMax > 0 ? ($aging['count'] / $agingMax) * 100 : 0 }}%;"></span></div><span class="cd-bar-amount">{{ $aging['count'] }} <span class="pct">({{ $aging['pct'] }}%)</span></span></li>
                        @empty
                            <li class="cd-bar-row"><span class="cd-bar-label">No pending</span><div class="cd-bar-track"><span class="cd-bar-fill" style="width:0%;"></span></div><span class="cd-bar-amount">0 <span class="pct">(0%)</span></span></li>
                        @endforelse
                    </ul>
                    <p class="cd-avg-days">Average Days Pending: <strong>{{ $avgDaysPending ?? 0 }} days</strong></p>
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
                            <p>{{ number_format($forApprovalCount ?? 0) }} &bull; {{ $inlinePct($forApprovalCount ?? 0, $stats['total']) }}% of claims</p>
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
                    @forelse($recentActivity ?? [] as $activity)
                    <li class="cd-activity-item">
                        <span class="cd-activity-dot blue"></span>
                        <div>
                            <p>{{ $activity['action'] }}</p>
                            <span>{{ $activity['time'] }}</span>
                        </div>
                    </li>
                    @empty
                    <li class="cd-activity-item">
                        <span class="cd-activity-dot blue"></span>
                        <div>
                            <p>No recent activity</p>
                        </div>
                    </li>
                    @endforelse
                </ul>
            </div>

            <div class="cd-insights-card">
                <div class="cd-insights-header">
                    <span class="cd-insights-icon"><i class="fa-solid fa-wand-magic-sparkles"></i></span>
                    <h4>AI-Powered Claims Insights</h4>
                </div>

                <ul class="cd-insights-list">
                    @forelse($insights ?? [] as $insight)
                    <li><span class="dot green"></span> {{ $insight }}</li>
                    @empty
                    <li><span class="dot green"></span> No insights available yet.</li>
                    @endforelse
                </ul>

                <a href="{{ route('analytics.reports') }}" class="cd-view-insights-link">View Full Insights <i class="fa-solid fa-arrow-right"></i></a>
            </div>

        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>window.claimsChartData = {!! json_encode($chartData) !!};</script>
    <script src="{{ vasset('assets/js/claims-dashboard.js') }}"></script>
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