@extends('layouts.app')

@section('title', 'Approved Claims')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/approved-claims.css') }}">
@endpush

@section('content')

    @php
        $paymentClass = static function ($status) {
            return match ($status) {
                'Paid' => 'paid',
                'Partially Paid' => 'partial',
                'For Payment' => 'for-payment',
                default => 'for-payment',
            };
        };
    @endphp

    <div class="apc-header-row">
        <div>
            <div class="apc-title-row">
                <h1 class="apc-title">Approved Claims</h1>
                <span class="apc-action-badge"><i class="fa-solid fa-satellite-dish"></i> Real-time Data</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Insurance Claims</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Approved Claims</span>
            </p>
        </div>

        <div class="apc-header-actions">
            <button class="btn-apc-outline"><i class="fa-regular fa-calendar-check"></i> Schedule Report</button>
            <button class="btn-apc-primary">
                <i class="fa-solid fa-download"></i>
                Export Report
                <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
            </button>
        </div>
    </div>

    <p class="apc-subtitle">Claims that have been reviewed and approved for payment.</p>

    <div class="apc-kpi-strip">

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon violet"><i class="fa-regular fa-file-lines"></i></div>
            <p class="apc-kpi-label">Total Approved Claims</p>
            <h3 class="apc-kpi-value">{{ number_format($stats['total_approved']) }}</h3>
            @php $d = $deltas['total_approved'] ?? 0; @endphp
            <div class="apc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkTotalApproved"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon blue"><i class="fa-regular fa-file-lines"></i></div>
            <p class="apc-kpi-label">Total Amount Approved</p>
            <h3 class="apc-kpi-value">&#8369;{{ number_format($stats['amount_approved'], 2) }}</h3>
            @php $d = $deltas['amount_approved'] ?? 0; @endphp
            <div class="apc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkAmountApproved"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon orange"><i class="fa-solid fa-calculator"></i></div>
            <p class="apc-kpi-label">Average Claim Amount</p>
            <h3 class="apc-kpi-value">&#8369;{{ number_format($stats['avg_claim'], 2) }}</h3>
            @php $d = $deltas['avg_claim'] ?? 0; @endphp
            <div class="apc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkAvgClaim"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon purple"><i class="fa-regular fa-circle-check"></i></div>
            <p class="apc-kpi-label">Approval Rate</p>
            <h3 class="apc-kpi-value">{{ $stats['approval_rate'] }}%</h3>
            @php $d = $deltas['approval_rate'] ?? 0; @endphp
            <div class="apc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkApprovalRate"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon teal"><i class="fa-solid fa-sack-dollar"></i></div>
            <p class="apc-kpi-label">Paid Amount (Settled)</p>
            <h3 class="apc-kpi-value">&#8369;{{ number_format($stats['paid_amount'], 2) }}</h3>
            @php $d = $deltas['paid_amount'] ?? 0; @endphp
            <div class="apc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkPaidAmount"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon orange"><i class="fa-regular fa-file-lines"></i></div>
            <p class="apc-kpi-label">Outstanding (For Payment)</p>
            <h3 class="apc-kpi-value">&#8369;{{ number_format($stats['outstanding'], 2) }}</h3>
            @php $d = $deltas['outstanding'] ?? 0; @endphp
            <div class="apc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkOutstanding"></canvas></div>
        </div>

    </div>

    <form class="apc-filters" method="GET" action="{{ route('claims.approved') }}" id="approvedClaimsFilters">

        <div class="apc-filters-grid">

            <div class="apc-field">
                <label>Search Claim</label>
                <div class="apc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" placeholder="Search claim no., patient, policy no..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="apc-field">
                <label>Insurance Provider</label>
                <select class="apc-select" name="provider">
                    <option value="">All Providers</option>
                    @foreach ($providers as $providerOption)
                        @if ($providerOption)
                            <option value="{{ $providerOption }}" {{ request('provider') === $providerOption ? 'selected' : '' }}>{{ $providerOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="apc-field">
                <label>Department</label>
                <select class="apc-select" name="department">
                    <option value="">All Departments</option>
                    @foreach ($departments as $departmentOption)
                        @if ($departmentOption)
                            <option value="{{ $departmentOption }}" {{ request('department') === $departmentOption ? 'selected' : '' }}>{{ $departmentOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="apc-field">
                <label>Claim Type</label>
                <select class="apc-select" name="claim_type">
                    <option value="">All Claim Types</option>
                    @foreach ($claimTypes as $typeOption)
                        @if ($typeOption)
                            <option value="{{ $typeOption }}" {{ request('claim_type') === $typeOption ? 'selected' : '' }}>{{ $typeOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="apc-field">
                <label>Payment Status</label>
                <select class="apc-select" name="payment_status">
                    <option value="">All Payment Status</option>
                    @foreach ($paymentStatuses as $paymentOption)
                        @if ($paymentOption)
                            <option value="{{ $paymentOption }}" {{ request('payment_status') === $paymentOption ? 'selected' : '' }}>{{ $paymentOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

        </div>

        <div class="apc-filters-grid row-2">

            <div class="apc-field">
                <label>Approval Date</label>
                <div class="apc-amount-range">
                    <input type="date" name="date_from" value="{{ request('date_from') }}" title="From date">
                    <span>&ndash;</span>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" title="To date">
                </div>
            </div>

            <div class="apc-field">
                <label>Amount Range</label>
                <div class="apc-amount-range">
                    <input type="number" step="0.01" min="0" name="min_amount" placeholder="Min Amount" value="{{ request('min_amount') }}">
                    <span>&ndash;</span>
                    <input type="number" step="0.01" min="0" name="max_amount" placeholder="Max Amount" value="{{ request('max_amount') }}">
                </div>
            </div>

            <div class="apc-field"></div>

            <div class="apc-field"></div>

            <div class="apc-field apc-filters-actions">
                <button type="submit" class="btn-apc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <a href="{{ route('claims.approved') }}" class="btn-apc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</a>
            </div>

        </div>

    </form>

    <div class="apc-main-grid">

        <div class="apc-table-card">

            <div class="apc-table-header">
                <h4>Approved Claims List</h4>
            </div>

            <div id="approvedClaimsTableWrap">
                @include('pages.claims.partials.approved-claims-table')
            </div>

        </div>

        <div class="apc-details-panel">

            <div class="apc-details-header">
                <h4><i class="fa-regular fa-circle-check"></i> Claim Details</h4>
            </div>

            <div class="apc-detail-section">
                <div class="apc-claim-title-row">
                    <span class="apc-claim-no">{{ $claims->first()?->claim_no ?? 'CLM-2026-0218' }}</span>
                    <span class="apc-status-pill {{ $paymentClass($claims->first()?->payment_status ?? 'Paid') }}">{{ $claims->first()?->payment_status ?? 'Paid' }}</span>
                </div>
            </div>

            <div class="apc-detail-section">
                <h6>Documents</h6>

                <ul class="apc-doc-list">
                    @if ($approvedDocs['total'] === 0)
                        <li><span>No claims in this list yet.</span></li>
                    @else
                        <li><span>Claims in this list</span><span class="apc-doc-tag submitted">{{ number_format($approvedDocs['total']) }}</span></li>
                        <li><span>Documents verified</span><span class="apc-doc-tag submitted">{{ number_format($approvedDocs['verified_documents']) }}</span></li>
                        <li><span>Claims still waiting on a document</span><span class="apc-doc-tag missing">{{ number_format($approvedDocs['with_unverified']) }}</span></li>
                    @endif
                </ul>

                <a href="{{ route('claims.documents') }}" class="apc-view-requirements">View All Documents &rarr;</a>
            </div>

            <div class="apc-detail-section">
                <h6>Actions</h6>

                @if($claims->first())
                    <a href="{{ route('claims.show', $claims->first()) }}" class="btn-apc-primary full-width" style="justify-content:center;margin-bottom:10px;text-decoration:none;"><i class="fa-regular fa-eye"></i> View Claim Details</a>
                @else
                    <button class="btn-apc-primary full-width" style="justify-content:center;margin-bottom:10px;" disabled><i class="fa-regular fa-eye"></i> View Claim Details</button>
                @endif
            </div>

        </div>

    </div>

    <div class="apc-analytics-row">

        <div class="apc-analytics-card">
            <div class="apc-analytics-header">
                <h4>Approved Claims Trend</h4>
                <select class="apc-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                </select>
            </div>

            <div class="apc-combo-chart-wrap">
                <canvas id="approvedTrendChart"></canvas>
            </div>

            <div class="apc-chart-legend">
                <span><span class="dot" style="background:var(--primary);"></span> Approved Amount</span>
                <span><span class="dot" style="background:#2563EB;"></span> Approved Claims</span>
            </div>
        </div>

        <div class="apc-analytics-card">
            <div class="apc-analytics-header">
                <h4>Top Insurance Providers</h4>
            </div>

            <div class="apc-donut-wrap">
                <canvas id="topProvidersDonut"></canvas>
                <div class="apc-donut-center">
                    <strong>&#8369;{{ number_format($stats['amount_approved'], 0) }}</strong>
                    <p>Total Approved</p>
                </div>
            </div>

            <ul class="apc-mini-legend">
                @forelse ($approvedByProvider as $row)
                    <li><span class="lbl">{{ $row['label'] }}</span><span class="amt"><span class="pct">{{ $row['pct'] }}%</span><strong>(&#8369;{{ number_format($row['total'], 0) }})</strong></span></li>
                @empty
                    <li><span class="lbl">No providers to show</span></li>
                @endforelse
            </ul>
        </div>

        <div class="apc-analytics-card">
            <div class="apc-analytics-header">
                <h4>Approved Amount by Claim Type</h4>
            </div>

            <ul class="apc-bar-list">
                @forelse ($approvedByType as $row)
                    <li class="apc-bar-row">
                        <span class="apc-bar-label">{{ $row['label'] }}</span>
                        <div class="apc-bar-track"><span class="apc-bar-fill" style="width:{{ $row['width'] }}%;"></span></div>
                        <span class="apc-bar-amount">&#8369;{{ number_format($row['total'], 2) }} <span class="pct">({{ $row['pct'] }}%)</span></span>
                    </li>
                @empty
                    <li class="apc-bar-row"><span class="apc-bar-label">No approved claims yet.</span></li>
                @endforelse
            </ul>

            <div class="apc-total-line">
                <span>Total Approved Amount:</span>
                <strong>&#8369;{{ number_format($stats['amount_approved'], 2) }}</strong>
            </div>
        </div>

        <div class="apc-analytics-card">
            <div class="apc-analytics-header">
                <h4>Payment Status</h4>
            </div>

            <div class="apc-donut-wrap">
                <canvas id="paymentStatusDonut"></canvas>
                <div class="apc-donut-center">
                    <strong>{{ number_format($stats['total_approved']) }}</strong>
                    <p>Total Claims</p>
                </div>
            </div>

            <ul class="apc-mini-legend">
                @forelse ($approvedByPaymentStatus as $row)
                    <li><span class="lbl">{{ $row['label'] ?: 'Unrecorded' }}</span><span class="amt"><strong>{{ number_format($row['count']) }} ({{ $row['pct'] }}%)</strong></span></li>
                @empty
                    <li><span class="lbl">No payment statuses recorded</span></li>
                @endforelse
            </ul>

            <div class="apc-total-line">
                <span>Total Approved Amount:</span>
                <strong>&#8369;{{ number_format($stats['amount_approved'], 2) }}</strong>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>window.approvedClaimsChartData = {!! json_encode($chartData) !!};</script>
    <script src="{{ vasset('assets/js/approved-claims.js') }}"></script>
@endpush