@extends('layouts.app')

@section('title', 'Financial Analytics')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/financial-analytics.css') }}">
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
            <span class="fa-date-range"><i class="fa-regular fa-calendar"></i> May 01, 2026 &ndash; May 31, 2026</span>
            <span class="fa-compare-range"><i class="fa-solid fa-arrows-left-right"></i> Compare to: Apr 01 - Apr 30, 2026</span>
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
            <div class="fa-kpi-icon blue"><i class="fa-solid fa-file-invoice"></i></div>
            <p class="fa-kpi-label">Total Expenses</p>
            <h3 class="fa-kpi-value">&#8369;{{ number_format($stats['expenses'], 2) }}</h3>
            @php $d = $deltas['expenses'] ?? 0; @endphp
            <div class="fa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="fa-kpi-spark"><canvas id="sparkExpenses"></canvas></div>
        </div>

        <div class="fa-kpi-card">
            <div class="fa-kpi-icon violet"><i class="fa-solid fa-scale-balanced"></i></div>
            <p class="fa-kpi-label">Net Income</p>
            <h3 class="fa-kpi-value">&#8369;{{ number_format($stats['net_income'], 2) }}</h3>
            @php $d = $deltas['net_income'] ?? 0; @endphp
            <div class="fa-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>vs previous period</span></div>
            <div class="fa-kpi-spark"><canvas id="sparkNetIncome"></canvas></div>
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
                <span><span class="dot" style="background:#0FA98A;"></span> Expenses</span>
                <span><span class="dot" style="background:#0B3D2E;"></span> Net Income</span>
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
            <ul class="fa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Inpatient Services</span><strong>&#8369;11.25M (46.4%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>Outpatient Services</span><strong>&#8369;6.13M (25.3%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#7C5CFC;"></span>Laboratory Services</span><strong>&#8369;2.75M (11.3%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#D97706;"></span>Pharmacy</span><strong>&#8369;1.82M (7.5%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>Radiology</span><strong>&#8369;1.32M (5.4%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>Others</span><strong>&#8369;997K (4.1%)</strong></li>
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
            <div class="fa-bottom-card-header"><h4>Expense Breakdown</h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="fa-donut-wrap">
                <canvas id="expenseBreakdownDonut"></canvas>
                <div class="fa-donut-center"><strong>&#8369;{{ number_format($stats['expenses'], 2) }}M</strong><p>Total Expenses</p></div>
            </div>
            <ul class="fa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Salaries &amp; Benefits</span><strong>&#8369;7.85M (44.4%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>Medical Supplies</span><strong>&#8369;3.93M (22.2%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#D97706;"></span>Utilities</span><strong>&#8369;1.87M (10.6%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#7C5CFC;"></span>Maintenance</span><strong>&#8369;1.46M (8.2%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>Depreciation</span><strong>&#8369;980K (5.5%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>Others</span><strong>&#8369;1.60M (9.1%)</strong></li>
            </ul>
        </div>

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Payor Mix <span class="sub">(Revenue)</span></h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="fa-donut-wrap">
                <canvas id="payorMixDonut"></canvas>
                <div class="fa-donut-center"><strong>&#8369;{{ number_format($stats['revenue'], 2) }}M</strong><p>Total Revenue</p></div>
            </div>
            <ul class="fa-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>PhilHealth</span><strong>&#8369;6.84M (28.2%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#0FA98A;"></span>Private Insurance</span><strong>&#8369;8.13M (33.5%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#D97706;"></span>HMO</span><strong>&#8369;4.56M (18.8%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>Self-Pay (Out-of-Pocket)</span><strong>&#8369;4.12M (17.0%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>Corporate Accounts</span><strong>&#8369;599K (2.5%)</strong></li>
            </ul>
        </div>

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Top 10 Revenue by Department</h4></div>
            <div class="table-responsive">
                <table class="fa-mini-table">
                    <thead><tr><th>#</th><th>Department</th><th>Revenue</th><th>%</th></tr></thead>
                    <tbody>
                        <tr><td>1</td><td>Internal Medicine</td><td>&#8369;6.25M</td><td>25.8%</td></tr>
                        <tr><td>2</td><td>Surgery</td><td>&#8369;4.56M</td><td>18.8%</td></tr>
                        <tr><td>3</td><td>OB-GYN</td><td>&#8369;3.30M</td><td>13.6%</td></tr>
                        <tr><td>4</td><td>Pediatrics</td><td>&#8369;2.75M</td><td>11.3%</td></tr>
                        <tr><td>5</td><td>Cardiology</td><td>&#8369;2.65M</td><td>10.9%</td></tr>
                        <tr><td>6</td><td>Orthopedics</td><td>&#8369;1.82M</td><td>7.5%</td></tr>
                        <tr><td>7</td><td>ER / Emergency</td><td>&#8369;1.26M</td><td>5.2%</td></tr>
                        <tr><td>8</td><td>Neurology</td><td>&#8369;835K</td><td>3.4%</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Aging of Accounts Receivable</h4></div>
            <p class="fa-ar-total"><span>Total AR Outstanding</span><strong>&#8369;{{ number_format($stats['ar_outstanding'], 2) }}</strong></p>
            <ul class="fa-bar-list">
                <li class="fa-bar-row"><span class="fa-bar-label">0 - 30 Days</span><div class="fa-bar-track"><span class="fa-bar-fill" style="width:100%;"></span></div><span class="fa-bar-amount">&#8369;1.26M <span class="pct">(38.7%)</span></span></li>
                <li class="fa-bar-row"><span class="fa-bar-label">31 - 60 Days</span><div class="fa-bar-track"><span class="fa-bar-fill" style="width:67%;"></span></div><span class="fa-bar-amount">&#8369;845K <span class="pct">(26.0%)</span></span></li>
                <li class="fa-bar-row"><span class="fa-bar-label">61 - 90 Days</span><div class="fa-bar-track"><span class="fa-bar-fill orange" style="width:49%;"></span></div><span class="fa-bar-amount">&#8369;612K <span class="pct">(18.9%)</span></span></li>
                <li class="fa-bar-row"><span class="fa-bar-label">91 - 120 Days</span><div class="fa-bar-track"><span class="fa-bar-fill orange" style="width:26%;"></span></div><span class="fa-bar-amount">&#8369;322K <span class="pct">(9.9%)</span></span></li>
                <li class="fa-bar-row"><span class="fa-bar-label">120+ Days</span><div class="fa-bar-track"><span class="fa-bar-fill danger" style="width:17%;"></span></div><span class="fa-bar-amount">&#8369;209K <span class="pct">(6.4%)</span></span></li>
            </ul>
            <p class="fa-ar-flag">Over 90 Days: &#8369;531,340.00 (16.4%)</p>
        </div>

    </div>

    <div class="fa-bottom-row">

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Cash Flow Summary</h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <div class="fa-trend-chart-wrap short">
                <canvas id="cashFlowChart"></canvas>
            </div>
            <ul class="fa-cashflow-list">
                <li><span>Cash Inflows</span><strong class="green">&#8369;26,780,910</strong></li>
                <li><span>Cash Outflows</span><strong class="red">&#8369;18,235,640</strong></li>
                <li><span>Net Cash Flow</span><strong class="green">&#8369;8,545,270</strong></li>
            </ul>
        </div>

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Budget vs Actual <span class="sub">(This Month)</span></h4></div>
            <div class="table-responsive">
                <table class="fa-mini-table">
                    <thead><tr><th>Category</th><th>Budget</th><th>Actual</th><th>Variance</th></tr></thead>
                    <tbody>
                        <tr><td>Total Revenue</td><td>&#8369;22.00M</td><td>&#8369;{{ number_format($stats['revenue'], 2) }}M</td><td class="green">+10.23%</td></tr>
                        <tr><td>Total Expenses</td><td>&#8369;18.00M</td><td>&#8369;{{ number_format($stats['expenses'], 2) }}M</td><td class="red">-1.78%</td></tr>
                        <tr><td>Net Income</td><td>&#8369;4.00M</td><td>&#8369;{{ number_format($stats['net_income'], 2) }}M</td><td class="green">+64.26%</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Financial Ratio Analysis</h4><select class="fa-period-select" onchange="window.location.href='{{ route('analytics.financial') }}?period='+this.value">
    @foreach(['this_month'=>'This Month','last_7_days'=>'Last 7 Days','last_30_days'=>'Last 30 Days','this_quarter'=>'This Quarter','this_year'=>'This Year','all_time'=>'All Time'] as $key => $label)
        <option value="{{ $key }}" {{ ($period ?? 'this_month') === $key ? 'selected' : '' }}>{{ $label }}</option>
    @endforeach
</select></div>
            <ul class="fa-ratio-list">
                <li><i class="fa-solid fa-percent"></i><span>Gross Profit Margin</span><strong>42.1%</strong><span class="delta up">&#8593; 2.6 pp</span></li>
                <li><i class="fa-solid fa-chart-line"></i><span>Net Profit Margin</span><strong>27.1%</strong><span class="delta up">&#8593; 2.9 pp</span></li>
                <li><i class="fa-solid fa-gears"></i><span>Operating Margin</span><strong>26.0%</strong><span class="delta up">&#8593; 2.4 pp</span></li>
                <li><i class="fa-solid fa-scale-balanced"></i><span>Current Ratio</span><strong>1.87</strong><span class="delta up">&#8593; 0.12</span></li>
                <li><i class="fa-solid fa-hand-holding-dollar"></i><span>Debt to Equity Ratio</span><strong>0.48</strong><span class="delta up">&#8595; 0.03</span></li>
            </ul>
        </div>

        <div class="fa-bottom-card">
            <div class="fa-bottom-card-header"><h4>Financial Alerts</h4></div>
            <ul class="fa-alert-list">
                <li class="fa-alert-item success"><i class="fa-solid fa-circle-check"></i><p>Collection rate is above target ({{ $stats['collection_rate'] }}%).</p><small>2h ago</small></li>
                <li class="fa-alert-item warning"><i class="fa-solid fa-triangle-exclamation"></i><p>AR over 90 days is 16.4% of total AR.</p><small>3h ago</small></li>
                <li class="fa-alert-item success"><i class="fa-solid fa-circle-check"></i><p>Surgery department revenue increased by 15.3%.</p><small>5h ago</small></li>
                <li class="fa-alert-item success"><i class="fa-solid fa-circle-check"></i><p>Expenses are under budget by 1.78%.</p><small>6h ago</small></li>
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
            expenses: @json($chartExpenses ?? [])
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/financial-analytics.js') }}"></script>
@endpush