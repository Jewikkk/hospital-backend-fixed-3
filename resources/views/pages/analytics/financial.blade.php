@extends('layouts.app')

@section('title', 'Financial Analytics')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/financial-analytics.css') }}">
@endpush

@section('content')

    <div class="fa-header-row">
        <div>
            <div class="fa-title-row">
                <h1 class="fa-title">Financial Analytics</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Healthcare Analytics</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Financial Analytics</span>
            </p>
        </div>

        <div class="fa-header-actions">
            <span class="fa-date-range"><i class="fa-regular fa-calendar"></i> {{ $stats['range_label'] ?? '' }}</span>
            <button class="btn-fa-outline" data-no-global-action><i class="fa-solid fa-filter"></i> Filter</button>
            <button class="btn-fa-primary" data-no-global-action onclick="window.location.href='{{ route('analytics.reports') }}'"><i class="fa-solid fa-download"></i> Export Report</button>
        </div>
    </div>

    <p class="fa-subtitle">Comprehensive overview of hospital financial performance and indicators.</p>

    <div class="fa-kpi-strip">

        <div class="fa-kpi-card">
            <div class="fa-kpi-icon green"><i class="fa-solid fa-sack-dollar"></i></div>
            <p class="fa-kpi-label">Total Revenue</p>
            <h3 class="fa-kpi-value">&#8369;{{ number_format($stats['revenue'], 2) }}</h3>
            @php $d = $deltas['revenue'] ?? 0; @endphp
            <div class="fa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="fa-kpi-spark"><canvas id="sparkRevenue"></canvas></div>
        </div>

        <div class="fa-kpi-card">
            <div class="fa-kpi-icon teal"><i class="fa-regular fa-circle-check"></i></div>
            <p class="fa-kpi-label">Collection Rate</p>
            <h3 class="fa-kpi-value">{{ $stats['collection_rate'] }}%</h3>
            @php $d = $deltas['collection_rate'] ?? 0; @endphp
            <div class="fa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }} pp <span>vs previous period</span></div>
            <div class="fa-kpi-spark"><canvas id="sparkCollectionRate"></canvas></div>
        </div>

        <div class="fa-kpi-card">
            <div class="fa-kpi-icon pink"><i class="fa-regular fa-file-lines"></i></div>
            <p class="fa-kpi-label">AR Outstanding</p>
            <h3 class="fa-kpi-value">&#8369;{{ number_format($stats['ar_outstanding'], 2) }}</h3>
            @php $d = $deltas['ar_outstanding'] ?? 0; @endphp
            <div class="fa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="fa-kpi-spark"><canvas id="sparkAROutstanding"></canvas></div>
        </div>

        <div class="fa-kpi-card">
            <div class="fa-kpi-icon orange"><i class="fa-solid fa-user-injured"></i></div>
            <p class="fa-kpi-label">Avg. Revenue per Patient</p>
            <h3 class="fa-kpi-value">&#8369;{{ number_format($stats['avg_revenue'], 2) }}</h3>
            @php $d = $deltas['avg_revenue'] ?? 0; @endphp
            <div class="fa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="fa-kpi-spark"><canvas id="sparkAvgRevenue"></canvas></div>
        </div>

    </div>

    <div class="fa-charts-row">

        <div class="fa-chart-card wide">
            <div class="fa-chart-header"><h4>Revenue Overview</h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="fa-trend-chart-wrap">
                <canvas id="revenueOverviewChart"></canvas>
            </div>
            <div class="fa-chart-legend">
                <span><span class="dot" style="background:var(--primary);"></span> Revenue</span>
            </div>
        </div>

        <div class="fa-chart-card">
            <div class="fa-chart-header"><h4>Revenue by Category</h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="fa-donut-wrap">
                <canvas id="revenueByCategoryDonut"></canvas>
                <div class="fa-donut-center"><strong>&#8369;{{ number_format($stats['revenue'], 2) }}M</strong><p>Total Revenue</p></div>
            </div>
            @php $revDots = ['var(--primary)', '#0FA98A', '#7C5CFC', '#D97706', '#2563EB', '#94A3B8']; @endphp
            <ul class="fa-mini-legend">
                @forelse ($revenueByDept->take(6) as $row)
                    <li><span class="lbl"><span class="dot" style="background:{{ $revDots[$loop->index % 6] }};"></span>{{ $row['name'] }}</span><strong>&#8369;{{ $fmtCompact($row['total']) }} ({{ $row['pct'] }}%)</strong></li>
                @empty
                    <li><span class="lbl">No invoiced revenue yet</span></li>
                @endforelse
            </ul>
        </div>

        <div class="fa-chart-card">
            <div class="fa-chart-header"><h4>Revenue Trend <span class="sub">(Last 12 Months)</span></h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="fa-trend-chart-wrap">
                <canvas id="revenueTrend12Chart"></canvas>
            </div>
        </div>

    </div>

    <div class="fa-bottom-row">

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Payor Mix <span class="sub">(Revenue)</span></h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="fa-donut-wrap">
                <canvas id="payorMixDonut"></canvas>
                <div class="fa-donut-center"><strong>&#8369;{{ $fmtCompact($stats['revenue']) }}</strong><p>Total Revenue</p></div>
            </div>
            <ul class="fa-mini-legend">
                @forelse ($payorMix->take(5) as $row)
                    <li><span class="lbl"><span class="dot" style="background:{{ $revDots[$loop->index % 6] }};"></span>{{ $row['name'] }}</span><strong>&#8369;{{ $fmtCompact($row['total']) }} ({{ $row['pct'] }}%)</strong></li>
                @empty
                    <li><span class="lbl">No claims filed yet</span></li>
                @endforelse
            </ul>
        </div>

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Top 10 Revenue by Department</h4></div>
            <div class="table-responsive">
                <table class="fa-mini-table">
                    <thead><tr><th>#</th><th>Department</th><th>Revenue</th><th>%</th></tr></thead>
                    <tbody>
                        @forelse ($revenueByDept->take(10) as $row)
                            <tr><td>{{ $loop->iteration }}</td><td>{{ $row['name'] }}</td><td>&#8369;{{ number_format($row['total'], 2) }}</td><td>{{ $row['pct'] }}%</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-center">No invoiced revenue yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Aging of Accounts Receivable</h4></div>
            <p class="fa-ar-total"><span>Total AR Outstanding</span><strong>&#8369;{{ number_format($stats['ar_outstanding'], 2) }}</strong></p>
            <ul class="fa-bar-list">
                @foreach ($arBuckets as $bucket)
                    <li class="fa-bar-row"><span class="fa-bar-label">{{ $bucket['label'] }}</span><div class="fa-bar-track"><span class="fa-bar-fill {{ $bucket['class'] }}" style="width:{{ $bucket['width'] }}%;"></span></div><span class="fa-bar-amount">&#8369;{{ number_format($bucket['total'], 2) }} <span class="pct">({{ $bucket['pct'] }}%)</span></span></li>
                @endforeach
            </ul>
            <p class="fa-ar-flag">Over 90 Days: &#8369;{{ number_format($arOver90, 2) }} ({{ $arOver90Pct }}%)</p>
        </div>

    </div>

    <div class="fa-bottom-row">

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Collections Received</h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            {{-- Replaces the Cash Flow card, whose "Cash Outflows" bar was
                 literally the expense total and whose "Net Cash Flow" was
                 therefore identical to its inflows. Expenses were never
                 recorded anywhere, so the card showed cash in against a hard
                 zero. Both collections lenses are measurable, so they are what
                 this card now reports. --}}
            <ul class="fa-cashflow-list">
                <li><span>Collected (invoice lens)</span><strong class="green">&#8369;{{ number_format($cashFlow['in'], 2) }}</strong></li>
                <li><span>Collected (payment lens)</span><strong class="green">&#8369;{{ number_format($cashFlow['payments'], 2) }}</strong></li>
            </ul>
        </div>
        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Financial Alerts</h4></div>
            @php
                $topRevDept = $revenueByDept->first();
            @endphp
            <ul class="fa-alert-list">
                <li class="fa-alert-item {{ $stats['collection_rate'] >= 80 ? 'success' : 'warning' }}"><i class="fa-solid fa-circle-check"></i><p>Collection rate is {{ $stats['collection_rate'] }}%{{ $stats['collection_rate'] >= 80 ? ' (above 80% target).' : ' (below 80% target).' }}</p><small>Live</small></li>
                <li class="fa-alert-item {{ $arOver90Pct > 20 ? 'warning' : 'success' }}"><i class="fa-solid fa-triangle-exclamation"></i><p>AR over 90 days is {{ $arOver90Pct }}% of total AR.</p><small>Live</small></li>
                @if ($topRevDept)
                    <li class="fa-alert-item success"><i class="fa-solid fa-circle-check"></i><p>{{ $topRevDept['name'] }} leads revenue at &#8369;{{ number_format($topRevDept['total'], 2) }}.</p><small>Live</small></li>
                @endif
            </ul>
        </div>

    </div>

    <div class="fa-footer-bar">
        <span><i class="fa-solid fa-clock"></i> Data Last Updated: {{ now()->format('M d, Y h:i A') }} <i class="fa-solid fa-rotate"></i></span>
        <span><span class="fa-live-dot"></span> Auto-refresh is on</span>
        <span class="right">All amounts are in Philippine Peso (&#8369;) &nbsp;&bull;&nbsp; All data is based on the selected date range.</span>
    </div>

@endsection

@push('scripts')
    <script>
        window.faChartData = {
            labels: @json($chartLabels ?? []),
            revenue: @json($chartRevenue ?? []),
            sparks: @json($sparks ?? []),
            donuts: {
                revenueByCategory: @json($revenueByDept->take(6)->pluck('total')->values()),
                payorMix: @json($payorMix->take(5)->pluck('total')->values())
            }
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ vasset('assets/js/financial-analytics.js') }}"></script>
@endpush
