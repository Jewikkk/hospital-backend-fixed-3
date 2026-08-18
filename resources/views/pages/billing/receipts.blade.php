@extends('layouts.app')

@section('title', 'Receipts')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/receipts.css') }}">
@endpush

@section('content')

    @php
        $summaryReceipt = $receipts->first();
        $methodBadge = static function ($method) {
            $m = Str::lower($method);
            if (Str::contains($m, 'gcash')) { return ['gcash', 'fa-wallet']; }
            if (Str::contains($m, 'maya')) { return ['maya', 'fa-mobile-screen']; }
            if (Str::contains($m, 'philhealth')) { return ['philhealth', 'fa-hand-holding-medical']; }
            if (Str::contains($m, 'card')) { return ['card', 'fa-credit-card']; }
            if (Str::contains($m, 'bank') || Str::contains($m, 'bdo')) { return ['bdo', 'fa-building-columns']; }
            return ['cash', 'fa-money-bill'];
        };
        $statusClass = static function ($status) {
            return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
        };
    @endphp

    <div class="rc-header-row">
        <div>
            <div class="rc-title-row">
                <h1 class="rc-title">Receipts</h1>
                <span class="rc-secure-badge"><i class="fa-solid fa-shield-halved"></i> Secure Transaction</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Receipts</span>
            </p>
        </div>

        <div class="rc-header-actions">
            <button class="btn-rc-outline"><i class="fa-solid fa-print"></i> Print Receipt</button>
            <button class="btn-rc-primary"><i class="fa-solid fa-plus"></i> Record Payment</button>
        </div>
    </div>

    <p class="rc-subtitle">View, manage, and print official receipts for all payment transactions.</p>

    <div class="rc-kpi-strip">

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon green"><i class="fa-solid fa-print"></i></div>
                <p class="rc-kpi-label">Receipts Issued <br>(Today)</p>
            </div>
            <h3 class="rc-kpi-value">{{ number_format($stats['issued']) }}</h3>
            <div class="rc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 18.3% <span>from yesterday</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkIssued"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon blue"><i class="fa-solid fa-file-invoice"></i></div>
                <p class="rc-kpi-label">Total Amount <br>(Today)</p>
            </div>
            <h3 class="rc-kpi-value">&#8369;{{ number_format($stats['total_amount'], 2) }}</h3>
            <div class="rc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 22.6% <span>from yesterday</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkTotalAmount"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon orange"><i class="fa-regular fa-file-lines"></i></div>
                <p class="rc-kpi-label">This Month <br>(Receipts)</p>
            </div>
            <h3 class="rc-kpi-value">{{ number_format($stats['month_receipts']) }}</h3>
            <div class="rc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 12.7% <span>from last month</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkMonthReceipts"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon purple"><i class="fa-solid fa-sack-dollar"></i></div>
                <p class="rc-kpi-label">This Month <br>(Amount)</p>
            </div>
            <h3 class="rc-kpi-value">&#8369;{{ number_format($stats['month_amount'], 2) }}</h3>
            <div class="rc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 15.9% <span>from last month</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkMonthAmount"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon cyan"><i class="fa-regular fa-clock"></i></div>
                <p class="rc-kpi-label">Refunds <br>(This Month)</p>
            </div>
            <h3 class="rc-kpi-value">&#8369;{{ number_format($stats['refunds'], 2) }}</h3>
            <div class="rc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 8.4% <span>from last month</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkRefunds"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon gold"><i class="fa-solid fa-calculator"></i></div>
                <p class="rc-kpi-label">Average Receipt <br>Amount</p>
            </div>
            <h3 class="rc-kpi-value">&#8369;{{ number_format($stats['average'], 2) }}</h3>
            <div class="rc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 7.6% <span>from last month</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkAverage"></canvas></div>
        </div>

    </div>

    <div class="rc-filters">

        <div class="rc-filters-grid">

            <div class="rc-field">
                <label>Search Receipt / Patient</label>
                <div class="rc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search name, receipt no., invoice no...">
                </div>
            </div>

            <div class="rc-field">
                <label>Date Range</label>
                <button class="rc-date-btn">
                    <span>07/01/2026 &ndash; 07/11/2026</span>
                    <i class="fa-regular fa-calendar"></i>
                </button>
            </div>

            <div class="rc-field">
                <label>Receipt Type</label>
                <select class="rc-select">
                    <option>All Receipt Types</option>
                    <option>Official Receipt</option>
                    <option>Provisional Receipt</option>
                    <option>Refund Receipt</option>
                </select>
            </div>

            <div class="rc-field">
                <label>Payment Method</label>
                <select class="rc-select">
                    <option>All Methods</option>
                    <option>Cash</option>
                    <option>GCash / eWallet</option>
                    <option>Bank Transfer</option>
                    <option>Credit Card</option>
                    <option>HMO / Insurance</option>
                </select>
            </div>

            <div class="rc-field">
                <label>Status</label>
                <select class="rc-select">
                    <option>All Statuses</option>
                    <option>Completed</option>
                    <option>Pending</option>
                    <option>Refunded</option>
                </select>
            </div>

        </div>

        <div class="rc-filters-grid row-2">

            <div class="rc-field">
                <label>Department</label>
                <select class="rc-select">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>Surgery</option>
                    <option>Cardiology</option>
                    <option>OB-GYN</option>
                    <option>Pediatrics</option>
                </select>
            </div>

            <div class="rc-field">
                <label>Payer Type</label>
                <select class="rc-select">
                    <option>All Payers</option>
                    <option>Patient</option>
                    <option>HMO</option>
                    <option>Insurance</option>
                </select>
            </div>

            <div class="rc-field">
                <label>Amount Range</label>
                <div class="rc-amount-range">
                    <input type="text" placeholder="Min Amount">
                    <span>&ndash;</span>
                    <input type="text" placeholder="Max Amount">
                </div>
            </div>

            <div class="rc-field"></div>

            <div class="rc-field rc-filters-actions">
                <button class="btn-rc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-rc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</button>
                <button class="btn-rc-outline"><i class="fa-solid fa-file-export"></i> Export</button>
            </div>

        </div>

    </div>

    <div class="rc-main-grid">

        <div class="rc-table-card">

            <div class="rc-table-header">
                <h4>Receipt List</h4>
            </div>

            <div class="table-responsive">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Receipt No.</th>
                            <th>Invoice No.</th>
                            <th>Patient Name</th>
                            <th>Payment Date</th>
                            <th>Payment Method</th>
                            <th>Payer</th>
                            <th>Amount Paid</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>

                        @forelse ($receipts as $receipt)
                            <tr data-receipt="{{ $receipt->receipt_no }}">
                                <td>
                                    <div class="rc-receipt-cell">
                                        <span class="rc-receipt-icon"><i class="fa-regular fa-file-lines"></i></span>
                                        <a href="#" class="rc-receipt-link">{{ $receipt->receipt_no }}</a>
                                    </div>
                                </td>
                                <td>{{ $receipt->invoice->invoice_no ?? '-' }}</td>
                                <td>{{ $receipt->patient->full_name }}</td>
                                <td>{{ $receipt->payment_date->format('M d, Y') }}<br><small style="color:var(--text-light);">{{ $receipt->payment_date->format('h:i A') }}</small></td>
                                <td><span class="rc-method-chip {{ $methodBadge($receipt->payment_method)[0] }}"><span class="dot"><i class="fa-solid {{ $methodBadge($receipt->payment_method)[1] }}"></i></span> {{ $receipt->payment_method }}</span></td>
                                <td>{{ $receipt->payer }}</td>
                                <td>&#8369;{{ number_format($receipt->amount_paid, 2) }}</td>
                                <td><span class="rc-status-pill {{ $statusClass($receipt->status) }}">{{ $receipt->status }}</span></td>
                                <td>
                                    <div class="rc-row-actions">
                                        <button title="View"><i class="fa-regular fa-eye"></i></button>
                                        <button title="Print"><i class="fa-solid fa-print"></i></button>
                                        <button title="More"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center">No receipts found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="rc-table-footer">
                <span class="showing">Showing 1 to {{ $receipts->count() }} of {{ number_format($stats['month_receipts']) }} results</span>
                <div class="rc-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button>
                    <button>2</button>
                    <button>3</button>
                    <button>4</button>
                    <button>5</button>
                    <span class="ellipsis">&hellip;</span>
                    <button>16</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

        </div>

        <div class="rc-details-panel">

            <div class="rc-details-header">
                <h4><i class="fa-regular fa-file-lines"></i> Receipt Details</h4>
                <div class="rc-details-header-actions">
                    <button class="btn-rc-icon" title="Expand"><i class="fa-solid fa-expand"></i></button>
                    <button class="btn-rc-icon" title="Close"><i class="fa-solid fa-xmark"></i></button>
                </div>
            </div>

            <div class="rc-hospital-block">
                <div class="rc-hospital-logo">CITY<br>CARE</div>
                <div>
                    <p class="rc-hospital-name">CITY CARE HOSPITAL</p>
                    <p class="rc-hospital-meta">
                        123 Healthcare Ave., Medical City, PH 1000<br>
                        Tel. No.: (02) 8123-4567 | TIN: 000-123-456-000
                    </p>
                </div>
            </div>

            <p class="rc-official-title">Official Receipt</p>

            @if ($summaryReceipt)
                <div class="rc-detail-section">
                    <div class="rc-receipt-title-row">
                        <span class="rc-receipt-no">{{ $summaryReceipt->receipt_no }}</span>
                        <span class="rc-status-pill {{ $statusClass($summaryReceipt->status) }}">{{ $summaryReceipt->status }}</span>
                    </div>
                    <div class="rc-detail-row"><span>Date Issued</span><span class="value">{{ $summaryReceipt->payment_date->format('M d, Y h:i A') }}</span></div>
                    <div class="rc-detail-row"><span>OR Type</span><span class="value">Official Receipt</span></div>
                </div>

                <div class="rc-detail-section">
                    <h6>Received From</h6>
                    <p class="rc-received-from-name">{{ $summaryReceipt->patient->full_name }} ({{ $summaryReceipt->payer }})</p>
                    <p style="font-size:12px;color:var(--text-secondary);">Patient ID: {{ $summaryReceipt->patient->patient_no ?? '-' }} &nbsp;&nbsp; Admission No.: {{ $summaryReceipt->invoice->admission->admission_no ?? '-' }}</p>
                </div>

                <div class="rc-detail-section">
                    <h6>Payment Details</h6>
                    <div class="rc-detail-row"><span>Invoice No.</span><span class="value">{{ $summaryReceipt->invoice->invoice_no ?? '-' }}</span></div>
                    <div class="rc-detail-row"><span>Payment Method</span><span class="value">{{ $summaryReceipt->payment_method }}</span></div>
                    <div class="rc-detail-row"><span>Payer Type</span><span class="value">{{ $summaryReceipt->payer }}</span></div>
                </div>

                <div class="rc-detail-section">
                    <h6>Amount Details</h6>
                    <div class="rc-detail-row"><span>Amount Paid</span><span class="value green">&#8369;{{ number_format($summaryReceipt->amount_paid, 2) }}</span></div>
                </div>
            @else
                <div class="rc-detail-section">
                    <h6>Received From</h6>
                    <p class="rc-received-from-name">No receipt selected</p>
                </div>
            @endif

            <div class="rc-details-btn-row">
                <button class="btn-rc-detail"><i class="fa-solid fa-print"></i> Print Receipt</button>
                <button class="btn-rc-download"><i class="fa-solid fa-download"></i> Download PDF</button>
            </div>

        </div>

    </div>

    <div class="rc-analytics-row">

        <div class="rc-analytics-card">
            <div class="rc-analytics-header">
                <h4>Receipts Trend <span class="sub">(This Month)</span></h4>
                <select class="rc-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                    <option>This Quarter</option>
                </select>
            </div>

            <div class="rc-trend-chart-wrap">
                <canvas id="receiptsTrendChart"></canvas>
            </div>

            <div class="rc-trend-stats">
                <div class="rc-trend-stat">
                    <span class="icon green"><i class="fa-solid fa-arrow-trend-up"></i></span>
                    <div>
                        <p>Total Receipts</p>
                        <strong>&#8369;{{ number_format($stats['month_amount'], 2) }}</strong>
                    </div>
                </div>
                <div class="rc-trend-stat">
                    <span class="icon red"><i class="fa-solid fa-rotate-left"></i></span>
                    <div>
                        <p>Total Refunds</p>
                        <strong class="red">&#8369;{{ number_format($stats['refunds'], 2) }}</strong>
                    </div>
                </div>
                <div class="rc-trend-stat">
                    <span class="icon blue"><i class="fa-solid fa-sack-dollar"></i></span>
                    <div>
                        <p>Net Collections</p>
                        <strong>&#8369;{{ number_format(max($stats['month_amount'] - $stats['refunds'], 0), 2) }}</strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="rc-analytics-card">
            <div class="rc-analytics-header">
                <h4>Receipt by Payment Method <span class="sub">(This Month)</span></h4>
                <select class="rc-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                </select>
            </div>

            @php
                $byMethod = $receipts->groupBy('payment_method')
                    ->map(fn ($g) => ['name' => $g->first()->payment_method, 'amount' => $g->sum('amount_paid')])
                    ->sortByDesc('amount')
                    ->values();
                $methodTotal = $byMethod->sum('amount');
            @endphp

            <div class="rc-donut-wrap">
                <canvas id="paymentMethodDonut"></canvas>
            </div>

            <ul class="rc-donut-legend">
                @forelse ($byMethod as $pm)
                    <li>
                        <span class="lbl"><span class="swatch" style="background:var(--primary);"></span> {{ $pm['name'] }}</span>
                        <span><span class="pct">{{ $methodTotal > 0 ? round(($pm['amount'] / $methodTotal) * 100) : 0 }}%</span><strong>&#8369;{{ number_format($pm['amount'], 2) }}</strong></span>
                    </li>
                @empty
                    <li>
                        <span class="lbl"><span class="swatch" style="background:var(--primary);"></span> No receipts</span>
                        <span><span class="pct">0%</span><strong>&#8369;0.00</strong></span>
                    </li>
                @endforelse
            </ul>
        </div>

        <div class="rc-analytics-card">
            <div class="rc-analytics-header">
                <h4>Top Departments by Collections <span class="sub">(This Month)</span></h4>
            </div>

            @php
                $deptTotals = $receipts->loadMissing('invoice')->groupBy(fn ($p) => $p->invoice->department ?? 'Unassigned')
                    ->map(fn ($g) => ['name' => $g->first()->invoice->department ?? 'Unassigned', 'amount' => $g->sum('amount_paid')])
                    ->sortByDesc('amount')
                    ->take(5);
                $deptMax = $deptTotals->max('amount') ?: 1;
            @endphp

            <ul class="rc-dept-list">

                @forelse ($deptTotals as $dept)
                    <li class="rc-dept-row">
                        <div class="top"><span>{{ $dept['name'] }}</span><span>&#8369;{{ number_format($dept['amount'], 2) }}</span></div>
                        <div class="rc-dept-bar"><span style="width:{{ $deptMax > 0 ? ($dept['amount'] / $deptMax) * 100 : 0 }}%;"></span></div>
                    </li>
                @empty
                    <li class="rc-dept-row">
                        <div class="top"><span>No departments</span><span>&#8369;0.00</span></div>
                        <div class="rc-dept-bar"><span style="width:0%;"></span></div>
                    </li>
                @endforelse

            </ul>
        </div>

    </div>

    <div class="rc-activity-card">
        <div class="rc-analytics-header">
            <h4>Recent Receipt Activities</h4>
            <a href="#" class="rc-link-more">View All Activities</a>
        </div>

        <div class="rc-activity-strip">

            @forelse ($receipts->take(6) as $activity)
                <div class="rc-activity-item">
                    <div class="rc-activity-icon green"><i class="fa-solid fa-print"></i></div>
                    <div class="rc-activity-text">
                        <h6>Receipt Generated</h6>
                        <p>{{ $activity->receipt_no }}</p>
                        <span>{{ $activity->payment_date->format('h:i A') }}</span>
                    </div>
                </div>

                <i class="fa-solid fa-chevron-right rc-activity-arrow"></i>
            @empty
                <div class="rc-activity-item">
                    <div class="rc-activity-icon green"><i class="fa-solid fa-print"></i></div>
                    <div class="rc-activity-text">
                        <h6>No Receipt Activities</h6>
                        <p>-</p>
                        <span>-</span>
                    </div>
                </div>
            @endforelse

        </div>
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/receipts.js') }}"></script>
@endpush