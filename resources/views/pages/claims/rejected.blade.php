@extends('layouts.app')

@section('title', 'Rejected Claims')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/rejected-claims.css') }}">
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
        $appealClass = static function ($status) {
            return match ($status) {
                'Eligible' => 'eligible',
                default => 'not-eligible',
            };
        };
        $reasonClass = static function ($reason) {
            return match ($reason) {
                'Missing Documents' => 'missing-docs',
                'Coding Error' => 'coding-error',
                'Invalid Coverage' => 'invalid-coverage',
                'Duplicate Claim' => 'duplicate',
                'Expired Policy' => 'expired-policy',
                default => 'missing-docs',
            };
        };
    @endphp

    <div class="rjc-header-row">
        <div>
            <div class="rjc-title-row">
                <h1 class="rjc-title">Rejected Claims</h1>
                <span class="rjc-action-badge"><i class="fa-solid fa-circle-exclamation"></i> Needs Attention</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Insurance Claims</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Rejected Claims</span>
            </p>
        </div>

        <div class="rjc-header-actions">
            <button class="btn-rjc-outline"><i class="fa-regular fa-calendar-check"></i> Schedule Report</button>
            <button class="btn-rjc-primary">
                <i class="fa-solid fa-download"></i>
                Export Report
                <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
            </button>
        </div>
    </div>

    <p class="rjc-subtitle">Claims that were denied, returned, or rejected by insurance providers requiring correction or appeal.</p>

    <div class="rjc-kpi-strip">

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon pink"><i class="fa-regular fa-file-lines"></i></div>
            <p class="rjc-kpi-label">Total Rejected Claims</p>
            <h3 class="rjc-kpi-value">{{ number_format($stats['total_rejected']) }}</h3>
            @php $d = $deltas['total_rejected'] ?? 0; @endphp
            <div class="rjc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkTotalRejected"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon orange"><i class="fa-regular fa-file-lines"></i></div>
            <p class="rjc-kpi-label">Rejected Amount</p>
            <h3 class="rjc-kpi-value">&#8369;{{ number_format($stats['rejected_amount'], 2) }}</h3>
            @php $d = $deltas['rejected_amount'] ?? 0; @endphp
            <div class="rjc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkRejectedAmount"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon teal"><i class="fa-solid fa-scale-balanced"></i></div>
            <p class="rjc-kpi-label">Appeal Eligible</p>
            <h3 class="rjc-kpi-value">{{ number_format($stats['appeal_eligible']) }}</h3>
            @php $d = $deltas['appeal_eligible'] ?? 0; @endphp
            <div class="rjc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkAppealEligible"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon violet"><i class="fa-solid fa-rotate-left"></i></div>
            <p class="rjc-kpi-label">Returned for Correction</p>
            <h3 class="rjc-kpi-value">{{ number_format($stats['returned']) }}</h3>
            @php $d = $deltas['returned'] ?? 0; @endphp
            <div class="rjc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkReturned"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon blue"><i class="fa-regular fa-clock"></i></div>
            <p class="rjc-kpi-label">Average Processing Time</p>
            <h3 class="rjc-kpi-value">{{ $stats['processing_time'] }} days</h3>
            @php $d = $deltas['processing_time'] ?? 0; @endphp
            <div class="rjc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkProcessingTime"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon orange"><i class="fa-solid fa-arrow-trend-up"></i></div>
            <p class="rjc-kpi-label">Rejection Rate</p>
            <h3 class="rjc-kpi-value">{{ $stats['rejection_rate'] }}%</h3>
            @php $d = $deltas['rejection_rate'] ?? 0; @endphp
            <div class="rjc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkRejectionRate"></canvas></div>
        </div>

    </div>

    <form class="rjc-filters" method="GET" action="{{ route('claims.rejected') }}" id="rejectedClaimsFilters">

        <div class="rjc-filters-grid">

            <div class="rjc-field">
                <label>Search Claim</label>
                <div class="rjc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" placeholder="Search claim no., patient name..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="rjc-field">
                <label>Insurance Provider</label>
                <select class="rjc-select" name="provider">
                    <option value="">All Providers</option>
                    @foreach ($providers as $providerOption)
                        @if ($providerOption)
                            <option value="{{ $providerOption }}" {{ request('provider') === $providerOption ? 'selected' : '' }}>{{ $providerOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="rjc-field">
                <label>Department</label>
                <select class="rjc-select" name="department">
                    <option value="">All Departments</option>
                    @foreach ($departments as $departmentOption)
                        @if ($departmentOption)
                            <option value="{{ $departmentOption }}" {{ request('department') === $departmentOption ? 'selected' : '' }}>{{ $departmentOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="rjc-field">
                <label>Claim Type</label>
                <select class="rjc-select" name="claim_type">
                    <option value="">All Claim Types</option>
                    @foreach ($claimTypes as $typeOption)
                        @if ($typeOption)
                            <option value="{{ $typeOption }}" {{ request('claim_type') === $typeOption ? 'selected' : '' }}>{{ $typeOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="rjc-field">
                <label>Rejection Reason</label>
                <select class="rjc-select" name="rejection_reason">
                    <option value="">All Reasons</option>
                    @foreach ($rejectionReasons as $reasonOption)
                        @if ($reasonOption)
                            <option value="{{ $reasonOption }}" {{ request('rejection_reason') === $reasonOption ? 'selected' : '' }}>{{ $reasonOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

        </div>

        <div class="rjc-filters-grid row-2">

            <div class="rjc-field">
                <label>Date Range</label>
                <div class="rjc-amount-range">
                    <input type="date" name="date_from" value="{{ request('date_from') }}" title="From date">
                    <span>&ndash;</span>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" title="To date">
                </div>
            </div>

            <div class="rjc-field">
                <label>Reviewer</label>
                <select class="rjc-select" name="reviewer">
                    <option value="">All Reviewers</option>
                    @foreach ($reviewers as $reviewerOption)
                        @if ($reviewerOption)
                            <option value="{{ $reviewerOption }}" {{ request('reviewer') === $reviewerOption ? 'selected' : '' }}>{{ $reviewerOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="rjc-field">
                <label>Appeal Status</label>
                <select class="rjc-select" name="appeal_status">
                    <option value="">All Appeal Statuses</option>
                    @foreach ($appealStatuses as $appealOption)
                        @if ($appealOption)
                            <option value="{{ $appealOption }}" {{ request('appeal_status') === $appealOption ? 'selected' : '' }}>{{ $appealOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="rjc-field">
                <label>Amount Range</label>
                <div class="rjc-amount-range">
                    <input type="number" step="0.01" min="0" name="min_amount" placeholder="Min Amount" value="{{ request('min_amount') }}">
                    <span>&ndash;</span>
                    <input type="number" step="0.01" min="0" name="max_amount" placeholder="Max Amount" value="{{ request('max_amount') }}">
                </div>
            </div>

            <div class="rjc-field rjc-filters-actions">
                <button type="submit" class="btn-rjc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <a href="{{ route('claims.rejected') }}" class="btn-rjc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</a>
            </div>

        </div>

    </form>

    <div class="rjc-main-grid">

        <div class="rjc-table-card">

            <div class="rjc-table-header">
                <h4>Rejected Claims List</h4>
            </div>

            <div id="rejectedClaimsTableWrap">
                @include('pages.claims.partials.rejected-claims-table')
            </div>

        </div>

        <div class="rjc-details-panel">

            <div class="rjc-details-header">
                <h4><i class="fa-regular fa-circle-xmark"></i> Rejected Claim Details</h4>
            </div>

            <div class="rjc-detail-section">
                <div class="rjc-claim-title-row">
                    <span class="rjc-claim-no">{{ $claims->first()?->claim_no ?? 'CLM-2026-0246' }}</span>
                    <span class="rjc-status-pill rejected">Rejected</span>
                </div>
            </div>

            <div class="rjc-detail-section">
                <h6>Reason for Rejection</h6>
                <span class="rjc-reason-pill {{ $reasonClass($claims->first()?->rejection_reason ?? 'Missing Documents') }}">{{ $claims->first()?->rejection_reason ?? 'Missing Documents' }}</span>
            </div>

            <div class="rjc-detail-section">
                <h6>Missing / Required Documents</h6>

                <ul class="rjc-doc-list">
                    <li><span>Statement of Account</span><span class="rjc-doc-tag missing">Missing</span></li>
                    <li><span>Discharge Summary</span><span class="rjc-doc-tag missing">Missing</span></li>
                    <li><span>PhilHealth MDR</span><span class="rjc-doc-tag missing">Missing</span></li>
                    <li><span>Medical Abstract</span><span class="rjc-doc-tag missing">Missing</span></li>
                    <li><span>Physician Signature</span><span class="rjc-doc-tag missing">Missing</span></li>
                </ul>
            </div>

            <div class="rjc-detail-section">
                <h6>Rejection Notes</h6>
                <div class="rjc-notes-box">
                    Claim rejected due to incomplete supporting documents. Please submit the missing documents to proceed with appeal.
                </div>
            </div>

            <div class="rjc-detail-section">
                @if($claims->first())
                    <a href="{{ route('claims.show', $claims->first()) }}" class="btn-rjc-outline full-width" style="justify-content:center;text-decoration:none;"><i class="fa-regular fa-eye"></i> View Full Claim</a>
                @else
                    <button class="btn-rjc-outline full-width" disabled><i class="fa-regular fa-eye"></i> View Full Claim</button>
                @endif
            </div>

        </div>

    </div>

    <div class="rjc-analytics-row">

        <div class="rjc-analytics-card">
            <div class="rjc-analytics-header">
                <h4>Rejection Trend</h4>
                <select class="rjc-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                </select>
            </div>

            <div class="rjc-line-chart-wrap">
                <canvas id="rejectionTrendChart"></canvas>
            </div>

            <div class="rjc-total-line">
                <span>Total Rejected Amount:</span>
                <strong>&#8369;{{ number_format($stats['rejected_amount'], 2) }}</strong>
            </div>
        </div>

        <div class="rjc-analytics-card">
            <div class="rjc-analytics-header">
                <h4>Top Rejection Reasons</h4>
                <select class="rjc-period-select">
                    <option>This Month</option>
                </select>
            </div>

            <ul class="rjc-bar-list">
                <li class="rjc-bar-row"><span class="rjc-bar-label">Missing Documents</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:100%;"></span></div><span class="rjc-bar-amount">12 <span class="pct">(40.0%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Coding Error</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:58%;"></span></div><span class="rjc-bar-amount">7 <span class="pct">(23.3%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Invalid Coverage</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:42%;"></span></div><span class="rjc-bar-amount">5 <span class="pct">(16.7%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Duplicate Claim</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:25%;"></span></div><span class="rjc-bar-amount">3 <span class="pct">(10.0%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Expired Policy</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:17%;"></span></div><span class="rjc-bar-amount">2 <span class="pct">(6.7%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Others</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:8%;"></span></div><span class="rjc-bar-amount">1 <span class="pct">(3.3%)</span></span></li>
            </ul>

            <div class="rjc-total-line">
                <span>Total Rejected Claims:</span>
                <strong>{{ number_format($stats['total_rejected']) }}</strong>
            </div>
        </div>

        <div class="rjc-analytics-card">
            <div class="rjc-analytics-header">
                <h4>Insurance Providers with Most Rejections</h4>
            </div>

            <div class="rjc-donut-wrap">
                <canvas id="providersMostRejectionsDonut"></canvas>
                <div class="rjc-donut-center">
                    <strong>{{ number_format($stats['total_rejected']) }}</strong>
                    <p>Total Rejected</p>
                </div>
            </div>

            <ul class="rjc-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--danger-red);"></span>Maxicare</span><span class="amt"><strong>10 (33.3%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>PhilHealth</span><span class="amt"><strong>8 (26.7%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--purple);"></span>Intellicare</span><span class="amt"><strong>6 (20.0%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>MediCard</span><span class="amt"><strong>3 (10.0%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--border-muted);"></span>Others</span><span class="amt"><strong>3 (10.0%)</strong></span></li>
            </ul>
        </div>

        <div class="rjc-analytics-card">
            <div class="rjc-analytics-header">
                <h4>Department Rejection Rate</h4>
                <select class="rjc-period-select">
                    <option>This Month</option>
                </select>
            </div>

            <div class="rjc-bar-chart-wrap">
                <canvas id="departmentRejectionBarChart"></canvas>
            </div>

            <div class="rjc-total-line">
                <span>Average Rejection Rate:</span>
                <strong>{{ $stats['rejection_rate'] }}%</strong>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>window.rejectedClaimsChartData = {!! json_encode($chartData) !!};</script>
    <script src="{{ asset('assets/js/rejected-claims.js') }}"></script>
    <script>
        document.querySelectorAll("form[data-confirm]").forEach(function (form) {
            form.addEventListener("submit", function (e) {
                if (!window.confirm(form.getAttribute("data-confirm"))) e.preventDefault();
            });
        });
    </script>
@endpush