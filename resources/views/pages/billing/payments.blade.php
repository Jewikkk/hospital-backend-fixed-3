@extends('layouts.app')

@section('title', 'Payments')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/payments.css') }}">
@endpush

@section('content')

    @php
        $summaryPayment = $payments->first();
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
        $refundTotal = $payments->where('status', 'Refunded')->sum('amount_paid');
    @endphp

    <div class="pay-header-row">
        <div>
            <div class="pay-title-row">
                <h1 class="pay-title">Payments</h1>
                <span class="pay-secure-badge"><i class="fa-solid fa-shield-halved"></i> Secure Transaction</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Payments</span>
            </p>
        </div>

        <button class="btn-record-payment" data-bs-toggle="modal" data-bs-target="#recordPaymentModal">
            <i class="fa-solid fa-plus"></i>
            Record Payment
            <span class="divider"></span>
            <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
        </button>
    </div>

    <p class="pay-subtitle">Record, manage and track payments made against patient invoices.</p>

    <div class="pay-kpi-strip">

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon green"><i class="fa-solid fa-money-bill-wave"></i></div>
            <p class="pay-kpi-label">Total Collections (Today)</p>
            <h3 class="pay-kpi-value">&#8369;{{ number_format($stats['collections'], 2) }}</h3>
            <div class="pay-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 21.4% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkCollections"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon blue"><i class="fa-solid fa-circle-check"></i></div>
            <p class="pay-kpi-label">Successful Payments</p>
            <h3 class="pay-kpi-value">{{ number_format($stats['success']) }}</h3>
            <div class="pay-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 15.7% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkSuccess"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
            <p class="pay-kpi-label">Pending Payments</p>
            <h3 class="pay-kpi-value">{{ number_format($stats['pending']) }}</h3>
            <div class="pay-kpi-trend up" style="color:var(--warning);"><i class="fa-solid fa-arrow-up"></i> 8.2% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkPending"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon red"><i class="fa-solid fa-rotate-left"></i></div>
            <p class="pay-kpi-label">Refunds (Today)</p>
            <h3 class="pay-kpi-value">&#8369;{{ number_format($stats['refunds'], 2) }}</h3>
            <div class="pay-kpi-trend down"><i class="fa-solid fa-arrow-up"></i> 9.8% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkRefunds"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon purple"><i class="fa-solid fa-calculator"></i></div>
            <p class="pay-kpi-label">Average Payment</p>
            <h3 class="pay-kpi-value">&#8369;{{ number_format($stats['average'], 2) }}</h3>
            <div class="pay-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 7.6% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkAverage"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon cyan"><i class="fa-regular fa-clock"></i></div>
            <p class="pay-kpi-label">Avg. Processing Time</p>
            <h3 class="pay-kpi-value">{{ $stats['processing'] }} mins</h3>
            <div class="pay-kpi-trend" style="color:var(--primary);"><i class="fa-solid fa-arrow-down"></i> 1.2 mins <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkProcessing"></canvas></div>
        </div>

    </div>

    <div class="pay-filters">

        <div class="pay-filters-grid">

            <div class="pay-field">
                <label>Search Patient / Invoice / Receipt</label>
                <div class="pay-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" class="pay-input" placeholder="Search by name, invoice no., receipt no...">
                </div>
            </div>

            <div class="pay-field">
                <label>Payment Date</label>
                <input type="text" class="pay-input" value="07/01/2026 - 07/11/2026">
            </div>

            <div class="pay-field">
                <label>Payment Method</label>
                <select class="pay-select">
                    <option>All Methods</option>
                    <option>Cash</option>
                    <option>GCash / eWallet</option>
                    <option>Bank Transfer</option>
                    <option>Credit Card</option>
                    <option>HMO / Insurance</option>
                </select>
            </div>

            <div class="pay-field">
                <label>Payment Status</label>
                <select class="pay-select">
                    <option>All Statuses</option>
                    <option>Completed</option>
                    <option>Pending</option>
                    <option>Refunded</option>
                </select>
            </div>

            <div class="pay-field">
                <label>Payer Type</label>
                <select class="pay-select">
                    <option>All Payers</option>
                    <option>Patient</option>
                    <option>HMO</option>
                    <option>Insurance</option>
                </select>
            </div>

        </div>

        <div class="pay-filters-grid row-2">

            <div class="pay-field">
                <label>Department</label>
                <select class="pay-select">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>Surgery</option>
                    <option>Cardiology</option>
                    <option>OB-GYN</option>
                    <option>Pediatrics</option>
                </select>
            </div>

            <div class="pay-field" style="grid-column:span 1;">
                <label>Amount Range</label>
                <div class="pay-amount-range">
                    <input type="text" class="pay-input" placeholder="Min Amount">
                    <span>-</span>
                    <input type="text" class="pay-input" placeholder="Max Amount">
                </div>
            </div>

            <div class="pay-field pay-filters-actions" style="align-items:end;display:flex;">
                <button class="btn-pay-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-pay-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</button>
                <button class="btn-pay-outline"><i class="fa-solid fa-file-export"></i> Export</button>
            </div>

        </div>

    </div>

    <div class="pay-main-grid">

        <div class="pay-table-card">

            <div class="pay-table-header">
                <h4>Payment Transactions</h4>
            </div>

            <div class="table-responsive">
                <table class="pay-table">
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

                        @forelse ($payments as $payment)
                            <tr data-receipt="{{ $payment->receipt_no }}">
                                <td><a href="#" class="pay-receipt-link">{{ $payment->receipt_no }}</a></td>
                                <td>{{ $payment->invoice->invoice_no ?? '-' }}</td>
                                <td>{{ $payment->patient->full_name }}</td>
                                <td>{{ $payment->payment_date->format('M d, Y') }}<br><small style="color:var(--text-light);">{{ $payment->payment_date->format('h:i A') }}</small></td>
                                <td><span class="pay-method-chip {{ $methodBadge($payment->payment_method)[0] }}"><span class="dot"><i class="fa-solid {{ $methodBadge($payment->payment_method)[1] }}"></i></span> {{ $payment->payment_method }}</span></td>
                                <td>{{ $payment->payer }}</td>
                                <td>&#8369;{{ number_format($payment->amount_paid, 2) }}</td>
                                <td><span class="pay-status-pill {{ $statusClass($payment->status) }}">{{ $payment->status }}</span></td>
                                <td>
                                    <div class="pay-row-actions">
                                        <button title="View"><i class="fa-regular fa-eye"></i></button>
                                        <button title="Print"><i class="fa-solid fa-print"></i></button>
                                        <button title="More"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center">No payments found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="pay-table-footer">
                <span class="showing">Showing 1 to {{ $payments->count() }} of {{ number_format($stats['success']) }} results</span>
                <div class="pay-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button>
                    <button>2</button>
                    <button>3</button>
                    <button>4</button>
                    <button>5</button>
                    <button>&hellip;</button>
                    <button>12</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

        </div>

        <div class="pay-details-panel">

            <div class="pay-details-header">
                <h4>Payment Details</h4>
                <div class="pay-details-header-actions">
                    <button title="Expand"><i class="fa-solid fa-expand"></i></button>
                    <button title="Close"><i class="fa-solid fa-xmark"></i></button>
                </div>
            </div>

            @if ($summaryPayment)
                <div class="pay-detail-section">
                    <div class="pay-receipt-title-row">
                        <span class="pay-receipt-no">{{ $summaryPayment->receipt_no }}</span>
                        <span class="pay-status-pill {{ $statusClass($summaryPayment->status) }}">{{ $summaryPayment->status }}</span>
                    </div>
                    <div class="pay-linked-invoice-row">
                        <span style="font-size:12px;color:var(--text-secondary);">Linked Invoice: <strong style="color:var(--text-dark);">{{ $summaryPayment->invoice->invoice_no ?? '-' }}</strong></span>
                        <a href="{{ route('billing.billing') }}">View Invoice</a>
                    </div>
                </div>

                <div class="pay-detail-section">
                    <h6>Patient Information</h6>
                    <div class="pay-patient-block">
                        <img src="https://randomuser.me/api/portraits/men/32.jpg" alt="{{ $summaryPayment->patient->full_name }}">
                        <div>
                            <div class="pay-patient-name-row">
                                <h6>{{ $summaryPayment->patient->full_name }}</h6>
                                <span class="pay-gender-badge">{{ $summaryPayment->patient->gender ?? 'Male' }}</span>
                            </div>
                            <p class="pay-patient-meta">
                                ID: {{ $summaryPayment->patient->patient_no ?? '-' }} &nbsp;&bull;&nbsp; Age: {{ $summaryPayment->patient->age ?? '-' }} years
                            </p>
                        </div>
                    </div>
                </div>

                <div class="pay-detail-section">
                    <h6>Payment Information</h6>
                    <div class="pay-detail-row"><span>Payment Date</span><span class="value">{{ $summaryPayment->payment_date->format('M d, Y') }}</span></div>
                    <div class="pay-detail-row"><span>Payment Method</span><span class="value"><span class="pay-method-chip {{ $methodBadge($summaryPayment->payment_method)[0] }}"><span class="dot"><i class="fa-solid {{ $methodBadge($summaryPayment->payment_method)[1] }}"></i></span> {{ $summaryPayment->payment_method }}</span></span></div>
                    <div class="pay-detail-row"><span>Payer Type</span><span class="value">{{ $summaryPayment->payer }}</span></div>
                    <div class="pay-detail-row"><span>Amount Paid</span><span class="value green">&#8369;{{ number_format($summaryPayment->amount_paid, 2) }}</span></div>
                </div>
            @else
                <div class="pay-detail-section">
                    <p>No payment selected.</p>
                </div>
            @endif

            <div class="pay-details-btn-row">
                <button class="btn-pay-detail"><i class="fa-solid fa-print"></i> Print Receipt</button>
                <button class="btn-pay-detail"><i class="fa-solid fa-download"></i> Download Receipt</button>
            </div>

            <button class="btn-pay-danger"><i class="fa-solid fa-rotate-left"></i> Refund / Void Payment</button>

        </div>

    </div>

    <div class="pay-analytics-row">

        <div class="pay-analytics-card">
            <div class="pay-analytics-header">
                <h4>Collections Overview <span style="color:var(--text-light);font-weight:500;font-size:13px;">(This Month)</span></h4>
                <select class="pay-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                    <option>This Quarter</option>
                </select>
            </div>

            <div class="pay-collections-chart-wrap">
                <canvas id="collectionsOverviewChart"></canvas>
            </div>

            <div class="pay-collections-stats">
                <div class="pay-collections-stat">
                    <span class="icon green"><i class="fa-solid fa-arrow-trend-up"></i></span>
                    <div>
                        <p>Total Collections</p>
                        <strong>&#8369;{{ number_format($stats['collections'], 2) }}</strong>
                    </div>
                </div>
                <div class="pay-collections-stat">
                    <span class="icon red"><i class="fa-solid fa-rotate-left"></i></span>
                    <div>
                        <p>Total Refunds</p>
                        <strong class="red">&#8369;{{ number_format($stats['refunds'], 2) }}</strong>
                    </div>
                </div>
                <div class="pay-collections-stat">
                    <span class="icon blue"><i class="fa-solid fa-sack-dollar"></i></span>
                    <div>
                        <p>Net Collections</p>
                        <strong>&#8369;{{ number_format(max($stats['collections'] - $stats['refunds'], 0), 2) }}</strong>
                    </div>
                </div>
            </div>

            <div class="pay-collection-rate">
                <div style="display:flex;justify-content:space-between;font-size:12px;color:var(--text-secondary);">
                    <span>Collection Rate</span>
                    <strong style="color:var(--text-dark);">76.2%</strong>
                </div>
                <div class="pay-collection-rate-bar"><span style="width:76.2%;"></span></div>
            </div>
        </div>

        <div class="pay-analytics-card">
            <div class="pay-analytics-header">
                <h4>Payment Method Distribution <span style="color:var(--text-light);font-weight:500;font-size:13px;">(This Month)</span></h4>
            </div>

            @php
                $byMethod = $payments->groupBy('payment_method')
                    ->map(fn ($g) => ['name' => $g->first()->payment_method, 'amount' => $g->sum('amount_paid')])
                    ->sortByDesc('amount')
                    ->values();
                $methodTotal = $byMethod->sum('amount');
            @endphp

            <div class="pay-donut-wrap">
                <canvas id="paymentMethodDonut"></canvas>
            </div>

            <ul class="pay-donut-legend">
                @forelse ($byMethod as $pm)
                    <li>
                        <span class="lbl"><span class="swatch" style="background:var(--primary);"></span> {{ $pm['name'] }}</span>
                        <span><span class="pct">{{ $methodTotal > 0 ? round(($pm['amount'] / $methodTotal) * 100) : 0 }}%</span><strong>&#8369;{{ number_format($pm['amount'], 2) }}</strong></span>
                    </li>
                @empty
                    <li>
                        <span class="lbl"><span class="swatch" style="background:var(--primary);"></span> No payments</span>
                        <span><span class="pct">0%</span><strong>&#8369;0.00</strong></span>
                    </li>
                @endforelse
            </ul>
        </div>

        <div class="pay-analytics-card">
            <div class="pay-analytics-header">
                <h4>Top Paying Departments <span style="color:var(--text-light);font-weight:500;font-size:13px;">(This Month)</span></h4>
                <select class="pay-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                </select>
            </div>

            @php
                $deptTotals = $payments->loadMissing('invoice')->groupBy(fn ($p) => $p->invoice->department ?? 'Unassigned')
                    ->map(fn ($g) => ['name' => $g->first()->invoice->department ?? 'Unassigned', 'amount' => $g->sum('amount_paid')])
                    ->sortByDesc('amount')
                    ->take(5);
                $deptMax = $deptTotals->max('amount') ?: 1;
                $deptColors = ['var(--primary)'];
            @endphp

            <ul class="pay-dept-list">

                @forelse ($deptTotals as $dept)
                    <li class="pay-dept-row">
                        <div class="top"><span>{{ $dept['name'] }}</span><span>&#8369;{{ number_format($dept['amount'], 2) }}</span></div>
                        <div class="pay-dept-bar"><span style="width:{{ $deptMax > 0 ? ($dept['amount'] / $deptMax) * 100 : 0 }}%;"></span></div>
                    </li>
                @empty
                    <li class="pay-dept-row">
                        <div class="top"><span>No departments</span><span>&#8369;0.00</span></div>
                        <div class="pay-dept-bar"><span style="width:0%;"></span></div>
                    </li>
                @endforelse

            </ul>
        </div>

    </div>

    <div class="pay-activity-card">
        <div class="pay-analytics-header">
            <h4>Recent Payment Activities</h4>
            <a href="#" class="pay-view-all-link">View All Activities</a>
        </div>

        <div class="pay-activity-strip">

            @forelse ($payments->take(6) as $activity)
                <div class="pay-activity-item">
                    <div class="pay-activity-icon blue"><i class="fa-solid fa-money-bill-transfer"></i></div>
                    <div class="pay-activity-text">
                        <h6>Payment Received</h6>
                        <p>{{ $activity->patient->full_name }}</p>
                        <span>{{ $activity->payment_date->format('h:i A') }}</span>
                    </div>
                </div>

                <i class="fa-solid fa-chevron-right pay-activity-arrow"></i>
            @empty
                <div class="pay-activity-item">
                    <div class="pay-activity-icon blue"><i class="fa-solid fa-money-bill-transfer"></i></div>
                    <div class="pay-activity-text">
                        <h6>No Payment Activities</h6>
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
    <script src="{{ asset('assets/js/payments.js') }}"></script>
@endpush