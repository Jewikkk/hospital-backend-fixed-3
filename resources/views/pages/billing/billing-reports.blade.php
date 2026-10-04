@extends('layouts.app')

@section('title', 'Billing Reports')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/billing-reports.css') }}">
@endpush

@section('content')

    @php
        // Dept breakdown + grand totals come from the controller (single
        // source, invoice lens: billed / invoice-paid). Kept here only for
        // the top-patients listing.
        $topPatients = $invoices->sortByDesc(fn ($i) => $i->balance)->take(5);
    @endphp

    <div class="br-header-row">
        <div>
            <div class="br-title-row">
                <h1 class="br-title">Billing Reports</h1>
                <span class="br-live-badge"><i class="fa-solid fa-satellite-dish"></i> Real-time Data</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Billing Reports</span>
            </p>
        </div>

        <div class="br-header-actions">
            <button class="btn-br-outline" data-no-global-action onclick="window.location.href='{{ route('analytics.reports') }}'"><i class="fa-regular fa-calendar-check"></i> Schedule Report</button>
            <button class="btn-br-primary" data-export-url="{{ route('billing.invoices.export') }}">
                <i class="fa-solid fa-download"></i>
                Export Report
                <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
            </button>
        </div>
    </div>

    <p class="br-subtitle">View comprehensive billing, collections, and revenue reports.</p>

    <div class="br-kpi-strip">

        <div class="br-kpi-card">
            <div class="br-kpi-top">
                <div class="br-kpi-icon green"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                {{-- grandBilled follows the report filter, so the caption has
                     to follow it too rather than claiming "This Month". --}}
                <p class="br-kpi-label">Total Billed @if ($reportFiltered)<br>(filtered)@endif</p>
            </div>
            <h3 class="br-kpi-value">&#8369;{{ number_format($grandBilled, 2) }}</h3>
            @if ($reportFiltered)
                <div class="br-kpi-trend flat"><span>{{ $reportScopeNote }}</span></div>
            @else
                @php $d = $deltas['total_billed'] ?? 0; @endphp
                <div class="br-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            @endif
            <div class="br-kpi-spark"><canvas id="sparkBilled"></canvas></div>
        </div>

        <div class="br-kpi-card">
            <div class="br-kpi-top">
                <div class="br-kpi-icon blue"><i class="fa-solid fa-sack-dollar"></i></div>
                <p class="br-kpi-label">Total Collected (invoice) @if ($reportFiltered)<br>(filtered)@endif</p>
            </div>
            <h3 class="br-kpi-value">&#8369;{{ number_format($grandCollected, 2) }}</h3>
            @if ($reportFiltered)
                <div class="br-kpi-trend flat"><span>{{ $reportScopeNote }}</span></div>
            @else
                @php $d = $deltas['total_collected'] ?? 0; @endphp
                <div class="br-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            @endif
            <div class="br-kpi-spark"><canvas id="sparkCollections"></canvas></div>
        </div>

        <div class="br-kpi-card">
            <div class="br-kpi-top">
                <div class="br-kpi-icon orange"><i class="fa-regular fa-file-lines"></i></div>
                <p class="br-kpi-label">Outstanding Balance</p>
            </div>
            <h3 class="br-kpi-value">&#8369;{{ number_format($grandOutstanding, 2) }}</h3>
            @php $d = $deltas['total_outstanding'] ?? 0; @endphp
            <div class="br-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="br-kpi-spark"><canvas id="sparkOutstanding"></canvas></div>
        </div>

        <div class="br-kpi-card">
            <div class="br-kpi-top">
                <div class="br-kpi-icon purple"><i class="fa-regular fa-file-lines"></i></div>
                <p class="br-kpi-label">Reversals (refunds + voids) <br>(This Month)</p>
            </div>
            <h3 class="br-kpi-value">&#8369;{{ number_format($grandReversals, 2) }}</h3>
            @php $d = $deltas['invoices_generated'] ?? 0; @endphp
            <div class="br-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="br-kpi-spark"><canvas id="sparkRefunds"></canvas></div>
        </div>

        <div class="br-kpi-card">
            <div class="br-kpi-top">
                <div class="br-kpi-icon teal"><i class="fa-solid fa-arrow-trend-up"></i></div>
                <p class="br-kpi-label">Collection Rate</p>
            </div>
            <h3 class="br-kpi-value">{{ $grandBilled > 0 ? number_format(($grandCollected / $grandBilled) * 100, 1) : 0 }}%</h3>
            @php $d = $deltas['overdue_invoices'] ?? 0; @endphp
            <div class="br-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="br-kpi-spark"><canvas id="sparkRate"></canvas></div>
        </div>

        <div class="br-kpi-card">
            <div class="br-kpi-top">
                <div class="br-kpi-icon cyan"><i class="fa-regular fa-file-lines"></i></div>
                <p class="br-kpi-label">Average Bill Amount</p>
            </div>
            <h3 class="br-kpi-value">&#8369;{{ number_format($grandCount > 0 ? $grandBilled / $grandCount : 0, 2) }}</h3>
            @php $d = $deltas['paid_invoices'] ?? 0; @endphp
            <div class="br-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="br-kpi-spark"><canvas id="sparkAvgBill"></canvas></div>
        </div>

    </div>

    {{--
      The filter bar this replaced had no name attributes, sat outside a
      <form>, and billingReports() read no request parameters at all — so
      choosing a department and pressing Apply changed nothing. Rather than
      dress it up, it is a real GET form whose fields the controller honours.
    --}}
    <form class="br-filters" method="GET" action="{{ route('billing.billing-reports') }}">
        <div class="br-filters-grid">

            <div class="br-field">
                <label for="brFrom">Date Range</label>
                <input type="date" id="brFrom" name="date_from" class="br-select" value="{{ request('date_from') }}">
            </div>

            <div class="br-field">
                <label for="brTo">To</label>
                <input type="date" id="brTo" name="date_to" class="br-select" value="{{ request('date_to') }}">
            </div>

            <div class="br-field">
                <label for="brDept">Department</label>
                <select id="brDept" name="department" class="br-select">
                    <option value="">All Departments</option>
                    @foreach ($reportDepartments as $dept)
                        <option value="{{ $dept }}" @selected(request('department') === $dept)>{{ $dept }}</option>
                    @endforeach
                </select>
            </div>

            <div class="br-field">
                <label for="brPayer">Payer</label>
                <select id="brPayer" name="payer" class="br-select">
                    <option value="">All Payers</option>
                    @foreach ($reportPayers as $rp)
                        <option value="{{ $rp }}" @selected(request('payer') === $rp)>{{ $rp }}</option>
                    @endforeach
                </select>
            </div>

            <div class="br-field">
                <label for="brMethod">Payment Method</label>
                <select id="brMethod" name="payment_method" class="br-select">
                    <option value="">All Methods</option>
                    @foreach ($reportMethods as $rm)
                        <option value="{{ $rm }}" @selected(request('payment_method') === $rm)>{{ $rm }}</option>
                    @endforeach
                </select>
            </div>

            <div class="br-field">
                <label for="brReport">Report Type</label>
                <select id="brReport" name="report_type" class="br-select">
                    <option value="">All Reports</option>
                    <option value="collections" @selected(request('report_type') === 'collections')>Collections</option>
                    <option value="outstanding" @selected(request('report_type') === 'outstanding')>Outstanding</option>
                    <option value="refunds" @selected(request('report_type') === 'refunds')>Refunds</option>
                </select>
            </div>

            <div class="br-field">
                <button type="submit" class="btn-br-apply" data-no-global-action><i class="fa-solid fa-magnifying-glass"></i> Apply Filters</button>
            </div>

            <div class="br-field">
                <a href="{{ route('billing.billing-reports') }}" class="btn-br-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</a>
            </div>

        </div>
    </form>

    @if (array_filter(request()->only(['date_from', 'date_to', 'department', 'payer', 'payment_method', 'report_type'])))
        <p class="br-filter-note">
            <i class="fa-solid fa-filter"></i>
            Filtered — showing {{ $reportScopeNote }}
        </p>
    @endif

    <div class="br-main-grid">

        <div class="br-reports-col">

            <div class="br-charts-row">

                <div class="br-chart-card">
                    <div class="br-chart-header">
                        <h4>Billing vs Collections Trend</h4>
                        <div class="br-chart-legend">
                            <span><span class="dot" style="background:var(--primary);"></span> Billed</span>
                            <span><span class="dot" style="background:var(--info);"></span> Collection</span>
                        </div>
                    </div>
                    <div class="br-trend-chart-wrap">
                        <canvas id="billingTrendChart"></canvas>
                    </div>
                </div>

                <div class="br-chart-card">
                    <div class="br-chart-header">
                        <h4>Revenue by Department</h4>
                    </div>
                    <div class="br-donut-wrap">
                        <canvas id="revenueByDeptDonut"></canvas>
                        <div class="br-donut-center">
                            <p>Total</p>
                            <strong>&#8369;{{ number_format($grandBilled / 1000000, 2) }}M</strong>
                        </div>
                    </div>
                    <ul class="br-mini-legend">
                        @forelse ($byDept->take(7) as $index => $dept)
                            <li>
                                <span class="lbl"><span class="dot" style="background:{{ $reportsCharts['deptDonut']['colors'][$index] ?? 'var(--text-light)' }};"></span><span class="name">{{ $dept['name'] }}</span></span>
                                <span class="amt"><span class="pct">{{ $grandBilled > 0 ? round(($dept['billed'] / $grandBilled) * 100) : 0 }}%</span><strong>&#8369;{{ number_format($dept['billed']) }}</strong></span>
                            </li>
                        @empty
                            <li>
                                <span class="lbl"><span class="dot" style="background:var(--primary);"></span><span class="name">No departments</span></span>
                                <span class="amt"><span class="pct">0%</span><strong>&#8369;0</strong></span>
                            </li>
                        @endforelse
                    </ul>
                </div>

                <div class="br-chart-card">
                    <div class="br-chart-header">
                        <h4>Top Payer Type</h4>
                    </div>
                    <div class="br-donut-wrap">
                        <canvas id="topPayerDonut"></canvas>
                        <div class="br-donut-center">
                            <p>Total</p>
                            <strong>&#8369;{{ number_format($grandBilled / 1000000, 2) }}M</strong>
                        </div>
                    </div>
                    <ul class="br-mini-legend">
                        @forelse ($payerMix as $payer)
                            <li>
                                <span class="lbl"><span class="dot" style="background:{{ $payer['color'] }};"></span><span class="name">{{ $payer['name'] }}</span></span>
                                <span class="amt"><span class="pct">{{ collect($payerMix)->sum('value') > 0 ? round(($payer['value'] / collect($payerMix)->sum('value')) * 100) : 0 }}%</span><strong>&#8369;{{ number_format($payer['value']) }}</strong></span>
                            </li>
                        @empty
                            <li>
                                <span class="lbl"><span class="dot" style="background:var(--primary);"></span><span class="name">No payments</span></span>
                                <span class="amt"><span class="pct">0%</span><strong>&#8369;0</strong></span>
                            </li>
                        @endforelse
                    </ul>
                </div>

                <div class="br-chart-card">
                    <div class="br-chart-header">
                        <h4>Payment Method Distribution</h4>
                    </div>
                    <div class="br-donut-wrap">
                        <canvas id="paymentMethodDonut"></canvas>
                    </div>
                    <ul class="br-mini-legend">
                        @forelse ($methodMix as $method)
                            <li>
                                <span class="lbl"><span class="dot" style="background:{{ $method['color'] }};"></span><span class="name">{{ $method['name'] }}</span></span>
                                <span class="amt"><span class="pct">{{ collect($methodMix)->sum('value') > 0 ? round(($method['value'] / collect($methodMix)->sum('value')) * 100) : 0 }}%</span></span>
                            </li>
                        @empty
                            <li>
                                <span class="lbl"><span class="dot" style="background:var(--primary);"></span><span class="name">No payments</span></span>
                                <span class="amt"><span class="pct">0%</span></span>
                            </li>
                        @endforelse
                    </ul>
                </div>

            </div>

            <div class="br-table-card">

                <div class="br-table-header">
                    <h4>Department Revenue Summary</h4>
                </div>

                <div class="table-responsive">
                    <table class="br-table">
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th>Total Billed (&#8369;)</th>
                                <th>Total Collections (&#8369;)</th>
                                <th>Outstanding Balance (&#8369;)</th>
                                <th>Collection Rate (%)</th>
                                <th>Average Bill (&#8369;)</th>
                                <th>Transactions</th>
                            </tr>
                        </thead>
                        <tbody>

                            @forelse ($byDept as $dept)
                                <tr>
                                    <td><div class="br-dept-cell"><span class="br-dept-dot" style="background:var(--danger-red);"></span> {{ $dept['name'] }}</div></td>
                                    <td>&#8369;{{ number_format($dept['billed'], 2) }}</td>
                                    <td>&#8369;{{ number_format($dept['collected'], 2) }}</td>
                                    <td>&#8369;{{ number_format($dept['outstanding'], 2) }}</td>
                                    <td><div class="br-rate-cell"><span class="pct">{{ $dept['billed'] > 0 ? number_format(($dept['collected'] / $dept['billed']) * 100, 1) : 0 }}%</span><div class="br-rate-track"><span class="br-rate-fill" style="width:{{ $dept['billed'] > 0 ? ($dept['collected'] / $dept['billed']) * 100 : 0 }}%;"></span></div></div></td>
                                    <td>&#8369;{{ number_format($dept['count'] > 0 ? $dept['billed'] / $dept['count'] : 0, 2) }}</td>
                                    <td>{{ $dept['count'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center">No invoices found.</td>
                                </tr>
                            @endforelse

                        </tbody>
                        <tfoot>
                            <tr>
                                <td>TOTAL</td>
                                <td>&#8369;{{ number_format($grandBilled, 2) }}</td>
                                <td>&#8369;{{ number_format($grandCollected, 2) }}</td>
                                <td>&#8369;{{ number_format($grandOutstanding, 2) }}</td>
                                <td><div class="br-rate-cell"><span class="pct">{{ $grandBilled > 0 ? number_format(($grandCollected / $grandBilled) * 100, 1) : 0 }}%</span><div class="br-rate-track"><span class="br-rate-fill" style="width:{{ $grandBilled > 0 ? ($grandCollected / $grandBilled) * 100 : 0 }}%;"></span></div></div></td>
                                <td>&#8369;{{ number_format($grandCount > 0 ? $grandBilled / $grandCount : 0, 2) }}</td>
                                <td>{{ number_format($grandCount) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <p class="br-table-footer-note">Showing 1 to {{ $byDept->count() }} of {{ $byDept->count() }} departments</p>

            </div>

            <div class="br-bottom-row">

                <div class="br-bottom-card">
                    <h4>Aging of Receivables</h4>

                    <ul class="br-aging-list">

                        @php
                            $agingBuckets = collect(['0-30 Days', '31-60 Days', '61-90 Days', '91-120 Days', '120+ Days']);
                            $agingCounts = $agingBuckets->map(function ($label) use ($invoices) {
                                $range = ['0-30 Days' => [0, 30], '31-60 Days' => [31, 60], '61-90 Days' => [61, 90], '91-120 Days' => [91, 120], '120+ Days' => [121, PHP_INT_MAX]][$label];
                                $sum = 0;
                                foreach ($invoices as $inv) {
                                    $days = $inv->invoice_date ? max(now()->diffInDays($inv->invoice_date), 0) : 0;
                                    if ($days >= $range[0] && $days <= $range[1]) { $sum += $inv->balance; }
                                }
                                return ['name' => $label, 'amount' => $sum];
                            });
                            $agingTotal = $agingCounts->sum('amount');
                        @endphp

                        @foreach ($agingCounts as $aging)
                            <li class="br-aging-row">
                                <div class="top"><span>{{ $aging['name'] }}</span><span><span class="amt">&#8369;{{ number_format($aging['amount'], 2) }}</span><span class="pct">({{ $agingTotal > 0 ? number_format(($aging['amount'] / $agingTotal) * 100, 1) : 0 }}%)</span></span></div>
                                <div class="br-aging-bar"><span style="width:{{ $agingTotal > 0 ? ($aging['amount'] / $agingTotal) * 100 : 0 }}%;"></span></div>
                            </li>
                        @endforeach

                    </ul>

                    <div class="br-aging-total">
                        <span>Total Outstanding:</span>
                        <strong>&#8369;{{ number_format($grandOutstanding, 2) }}</strong>
                    </div>
                </div>

                <div class="br-bottom-card">
                    <h4>Billing Status Summary</h4>

                    <div class="br-status-donut-wrap">
                        <canvas id="billingStatusDonut"></canvas>
                    </div>

                    <ul class="br-status-legend">
                        @forelse ($statusMix as $status)
                            <li>
                                <span class="lbl"><span class="swatch" style="background:{{ $status['color'] }};"></span> {{ $status['name'] }}</span>
                                <span><span class="count">{{ $status['value'] }}</span><strong>({{ $grandCount > 0 ? number_format(($status['value'] / $grandCount) * 100, 1) : 0 }}%)</strong></span>
                            </li>
                        @empty
                            <li>
                                <span class="lbl"><span class="swatch" style="background:var(--primary);"></span> No invoices</span>
                                <span><span class="count">0</span><strong>(0%)</strong></span>
                            </li>
                        @endforelse
                    </ul>
                </div>

                <div class="br-bottom-card">
                    <h4>Top 5 Patients by Outstanding Balance</h4>

                    <div class="table-responsive">
                        <table class="br-patients-table">
                            <thead>
                                <tr>
                                    <th>Patient Name</th>
                                    <th>Department</th>
                                    <th>Outstanding Balance (&#8369;)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($topPatients->take(5) as $patient)
                                    <tr>
                                        <td>{{ $patient->patient->full_name }}</td>
                                        <td>{{ $patient->department }}</td>
                                        <td>&#8369;{{ number_format($patient->balance, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="text-center">No outstanding balances.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <a href="{{ route('billing.billing-reports') }}" class="br-view-full-link">View Full Report</a>
                </div>

            </div>

        </div>

        <div class="br-sidebar">

            <div class="br-side-card">
                <h4>Quick Reports</h4>

                <ul class="br-quick-list">

                    <li class="br-quick-item">
                        <span class="br-quick-icon green"><i class="fa-regular fa-calendar"></i></span>
                        <div class="br-quick-text">
                            <h6>Daily Collection Report</h6>
                            <p>View daily collection summary</p>
                        </div>
                    </li>

                    <li class="br-quick-item">
                        <span class="br-quick-icon blue"><i class="fa-regular fa-file-lines"></i></span>
                        <div class="br-quick-text">
                            <h6>Monthly Billing Summary</h6>
                            <p>Comprehensive monthly billing report</p>
                        </div>
                    </li>

                    <li class="br-quick-item">
                        <span class="br-quick-icon orange"><i class="fa-solid fa-scale-balanced"></i></span>
                        <div class="br-quick-text">
                            <h6>Outstanding Accounts Report</h6>
                            <p>List of all outstanding balances</p>
                        </div>
                    </li>

                    <li class="br-quick-item">
                        <span class="br-quick-icon purple"><i class="fa-solid fa-shield-halved"></i></span>
                        <div class="br-quick-text">
                            <h6>Insurance Claims Summary</h6>
                            <p>HMO &amp; Insurance collections report</p>
                        </div>
                    </li>

                    <li class="br-quick-item">
                        <span class="br-quick-icon blue"><i class="fa-solid fa-chart-line"></i></span>
                        <div class="br-quick-text">
                            <h6>Department Performance Report</h6>
                            <p>Revenue and collection performance</p>
                        </div>
                    </li>

                    <li class="br-quick-item">
                        <span class="br-quick-icon teal"><i class="fa-solid fa-credit-card"></i></span>
                        <div class="br-quick-text">
                            <h6>Payment Method Summary</h6>
                            <p>Collections by payment method</p>
                        </div>
                    </li>

                </ul>

                <div class="view-all-row">
                    <a href="{{ route('billing.billing-reports') }}">View All Reports <i class="fa-solid fa-arrow-right"></i></a>
                </div>
            </div>

            <div class="br-side-card">
                <h4>Key Insights @if ($reportFiltered)<span style="color:var(--text-light);font-weight:500;font-size:12.5px;">(filtered)</span>@endif</h4>

                @php
                    $collectionDelta = $deltas['total_collected'] ?? 0;
                    $topDept = $byDept->first();
                @endphp

                <ul class="br-insights-list">

                    <li class="br-insight-item">
                        <span class="br-insight-icon green"><i class="fa-solid fa-check"></i></span>
            <p>
                @if ($reportFiltered)
                    Restricted to {{ $reportScopeNote }}.
                @elseif ($collectionDelta > 0)
                    Collections are up {{ number_format($collectionDelta, 1) }}% on last month.
                @elseif ($collectionDelta < 0)
                    Collections are down {{ number_format(abs($collectionDelta), 1) }}% on last month.
                @else
                    Collections are level with last month.
                @endif
            </p>
                    </li>

                    <li class="br-insight-item">
                        <span class="br-insight-icon orange"><i class="fa-solid fa-arrow-trend-up"></i></span>
                        @if ($topDept)
                            {{-- Names the leader rather than asserting a department that may not exist. --}}
                            <p>{{ $topDept['name'] }} has the highest billed total at &#8369;{{ number_format($topDept['billed'], 2) }}.</p>
                        @else
                            <p>No invoices in this range to rank by department.</p>
                        @endif
                    </li>

                    <li class="br-insight-item">
                        <span class="br-insight-icon blue"><i class="fa-solid fa-arrow-trend-down"></i></span>
                        @if ($grandOutstanding > 0)
                            <p>Outstanding balance totaled &#8369;{{ number_format($grandOutstanding, 2) }}.</p>
                        @elseif ($grandBilled > 0)
                            <p>Everything billed in this range is settled.</p>
                        @else
                            <p>Nothing billed in this range.</p>
                        @endif
                    </li>

                </ul>
            </div>

            <div class="br-schedule-card">

                <div class="br-schedule-top">
                    <span class="br-schedule-icon"><i class="fa-regular fa-clock"></i></span>
                    <div>
                        <h6>Report Schedule</h6>
                        {{-- The count was hardcoded; it belongs to the schedules page. --}}
                        <p>Scheduled reports are managed in Analytics &rarr; Reports.</p>
                    </div>
                </div>

                <a href="{{ route('analytics.reports') }}" class="btn-br-manage"><i class="fa-solid fa-gear"></i> Manage Schedules</a>

            </div>

        </div>

    </div>

@endsection

@push('scripts')
    <script>window.billingReportsChartData = @json($reportsCharts);</script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ vasset('assets/js/billing-reports.js') }}"></script>
@endpush