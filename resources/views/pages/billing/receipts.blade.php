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

    <div class="rc-header-row no-print">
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
            <button class="btn-rc-outline" data-print-target="#rc-details-printable" data-print-title="OFFICIAL RECEIPT"><i class="fa-solid fa-print"></i> Print Receipt</button>
            @canEdit('billing')
            <button class="btn-rc-primary" data-bs-toggle="modal" data-bs-target="#recordPaymentModalReceipts"><i class="fa-solid fa-plus"></i> Record Payment</button>
            @else
            <button class="btn-rc-primary" disabled title="Read-only access — your role can view receipts but not record payments"><i class="fa-solid fa-plus"></i> Record Payment</button>
            @endcanEdit
        </div>
    </div>

    <p class="rc-subtitle">View, manage, and print official receipts for all payment transactions.</p>

    @if (session('status'))
        <div class="alert alert-success" role="alert" style="margin:12px 0;">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin:12px 0;">
            <ul style="margin:0;padding-left:18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="rc-kpi-strip no-print">

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon green"><i class="fa-solid fa-print"></i></div>
                <p class="rc-kpi-label">Receipts Issued <br>(Today)</p>
            </div>
            <h3 class="rc-kpi-value">{{ number_format($stats['issued']) }}</h3>
            @php $d = $deltas['issued_today'] ?? 0; @endphp
            <div class="rc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from yesterday</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkIssued"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon blue"><i class="fa-solid fa-file-invoice"></i></div>
                <p class="rc-kpi-label">Total Amount <br>(Today)</p>
            </div>
            <h3 class="rc-kpi-value">&#8369;{{ number_format($stats['total_amount'], 2) }}</h3>
            @php $d = $deltas['total_amount_today'] ?? 0; @endphp
            <div class="rc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from yesterday</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkTotalAmount"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon orange"><i class="fa-regular fa-file-lines"></i></div>
                <p class="rc-kpi-label">This Month <br>(Receipts)</p>
            </div>
            <h3 class="rc-kpi-value">{{ number_format($stats['month_receipts']) }}</h3>
            @php $d = $deltas['issued'] ?? 0; @endphp
            <div class="rc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkMonthReceipts"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon purple"><i class="fa-solid fa-sack-dollar"></i></div>
                <p class="rc-kpi-label">This Month <br>(Amount)</p>
            </div>
            <h3 class="rc-kpi-value">&#8369;{{ number_format($stats['month_amount'], 2) }}</h3>
            @php $d = $deltas['total_amount'] ?? 0; @endphp
            <div class="rc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkMonthAmount"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon cyan"><i class="fa-regular fa-clock"></i></div>
                <p class="rc-kpi-label">Refunds <br>(This Month)</p>
            </div>
            <h3 class="rc-kpi-value">&#8369;{{ number_format($stats['refunds'], 2) }}</h3>
            @php $d = $deltas['month_amount'] ?? 0; @endphp
            <div class="rc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkRefunds"></canvas></div>
        </div>

        <div class="rc-kpi-card">
            <div class="rc-kpi-top">
                <div class="rc-kpi-icon gold"><i class="fa-solid fa-calculator"></i></div>
                <p class="rc-kpi-label">Average Receipt <br>Amount</p>
            </div>
            <h3 class="rc-kpi-value">&#8369;{{ number_format($stats['average'], 2) }}</h3>
            @php $d = $deltas['refunds'] ?? 0; @endphp
            <div class="rc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="rc-kpi-spark"><canvas id="sparkAverage"></canvas></div>
        </div>

    </div>

    <form class="rc-filters no-print" method="GET" action="{{ route('billing.receipts') }}" id="receiptsFilters">

        <div class="rc-filters-grid">

            <div class="rc-field">
                <label>Search Receipt / Patient</label>
                <div class="rc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" placeholder="Search name, receipt no., invoice no..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="rc-field">
                <label>Date Range</label>
                <div class="rc-amount-range">
                    <input type="date" name="date_from" value="{{ request('date_from') }}" title="From date">
                    <span>&ndash;</span>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" title="To date">
                </div>
            </div>

            <div class="rc-field">
                <label>Payment Method</label>
                <select class="rc-select" name="method">
                    <option value="">All Methods</option>
                    @foreach ($methods as $methodOption)
                        <option value="{{ $methodOption }}" {{ request('method') === $methodOption ? 'selected' : '' }}>{{ $methodOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="rc-field">
                <label>Status</label>
                <select class="rc-select" name="status">
                    <option value="">All Statuses</option>
                    @foreach (['Completed', 'Pending', 'Refunded'] as $statusOption)
                        <option value="{{ $statusOption }}" {{ request('status') === $statusOption ? 'selected' : '' }}>{{ $statusOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="rc-field">
                <label>Payer Type</label>
                <select class="rc-select" name="payer">
                    <option value="">All Payers</option>
                    @foreach ($payers as $payerOption)
                        <option value="{{ $payerOption }}" {{ request('payer') === $payerOption ? 'selected' : '' }}>{{ $payerOption }}</option>
                    @endforeach
                </select>
            </div>

        </div>

        <div class="rc-filters-grid row-2">

            <div class="rc-field">
                <label>Department</label>
                <select class="rc-select" name="department">
                    <option value="">All Departments</option>
                    @foreach ($departments as $departmentOption)
                        <option value="{{ $departmentOption }}" {{ request('department') === $departmentOption ? 'selected' : '' }}>{{ $departmentOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="rc-field">
                <label>Amount Range</label>
                <div class="rc-amount-range">
                    <input type="number" step="0.01" min="0" name="min_amount" placeholder="Min Amount" value="{{ request('min_amount') }}">
                    <span>&ndash;</span>
                    <input type="number" step="0.01" min="0" name="max_amount" placeholder="Max Amount" value="{{ request('max_amount') }}">
                </div>
            </div>

            <div class="rc-field"></div>

            <div class="rc-field"></div>

            <div class="rc-field rc-filters-actions">
                <button type="submit" class="btn-rc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <a href="{{ route('billing.receipts') }}" class="btn-rc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</a>
                <button type="button" class="btn-rc-outline" data-export-url="{{ route('billing.receipts.export') }}"><i class="fa-solid fa-file-export"></i> Export</button>
            </div>

        </div>

    </form>

    <div class="rc-main-grid">

        <div class="rc-table-card">

            <div class="rc-table-header">
                <h4>Receipt List</h4>
            </div>

            <div id="receiptsTableWrap">
                @include('pages.billing.partials.receipt-table')
            </div>

        </div>

        <div class="rc-details-panel printable" id="rc-details-printable">

            <div class="rc-details-header">
                <h4><i class="fa-regular fa-file-lines"></i> Receipt Details</h4>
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
                <button class="btn-rc-detail" data-print-target="#rc-details-printable" data-print-title="OFFICIAL RECEIPT"><i class="fa-solid fa-print"></i> Print Receipt</button>
                @if($summaryReceipt)
                    <button class="btn-rc-download" data-export-url="{{ route('billing.receipts.export') }}?search={{ $summaryReceipt->receipt_no }}" data-no-global-action><i class="fa-solid fa-download"></i> Download PDF</button>
                @else
                    <button class="btn-rc-download" disabled title="No receipt selected"><i class="fa-solid fa-download"></i> Download PDF</button>
                @endif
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
                $methodTotal = collect($methodBreakdown)->sum('value');
            @endphp

            <div class="rc-donut-wrap">
                <canvas id="paymentMethodDonut"></canvas>
            </div>

            <ul class="rc-donut-legend">
                @forelse ($methodBreakdown as $pm)
                    <li>
                        <span class="lbl"><span class="swatch" style="background:{{ $pm['color'] }};"></span> {{ $pm['name'] }}</span>
                        <span><span class="pct">{{ $methodTotal > 0 ? round(($pm['value'] / $methodTotal) * 100) : 0 }}%</span><strong>&#8369;{{ number_format($pm['value'], 2) }}</strong></span>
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
                $deptMax = $deptBreakdown->max('amount') ?: 1;
            @endphp

            <ul class="rc-dept-list">

                @forelse ($deptBreakdown as $dept)
                    <li class="rc-dept-row">
                        <div class="top"><span>{{ $dept->department }}</span><span>&#8369;{{ number_format($dept->amount, 2) }}</span></div>
                        <div class="rc-dept-bar"><span style="width:{{ $deptMax > 0 ? ($dept->amount / $deptMax) * 100 : 0 }}%;"></span></div>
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
            <a href="{{ route('admin.activity-logs') }}" class="rc-link-more">View All Activities</a>
        </div>

        <div class="rc-activity-strip">

            @forelse ($recentReceipts as $activity)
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

    <!-- Record Payment Modal (Receipts page) -->
    <div class="modal fade" id="recordPaymentModalReceipts" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('billing.payments.store') }}" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Record Payment</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Patient <span class="text-danger">*</span></label>
                                <select name="patient_id" class="form-select" required>
                                    <option value="" disabled {{ old('patient_id') ? '' : 'selected' }}>Select patient</option>
                                    @foreach ($patients as $patientOption)
                                        <option value="{{ $patientOption->id }}" @selected(old('patient_id') == $patientOption->id)>{{ $patientOption->patient_no }} — {{ $patientOption->first_name }} {{ $patientOption->last_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Invoice (optional)</label>
                                <select name="invoice_id" class="form-select">
                                    <option value="">No invoice linked</option>
                                    @foreach ($unpaidInvoices as $invOption)
                                        <option value="{{ $invOption->id }}" @selected(old('invoice_id') == $invOption->id)>{{ $invOption->invoice_no }} — ₱{{ number_format($invOption->total_amount - $invOption->paid_amount, 2) }} outstanding</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Payment Date <span class="text-danger">*</span></label>
                                <input type="date" name="payment_date" class="form-control" value="{{ old('payment_date', now()->format('Y-m-d')) }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Payment Method <span class="text-danger">*</span></label>
                                <select name="payment_method" class="form-select" required>
                                    @foreach (['Cash', 'GCash', 'Maya', 'Credit Card', 'BDO Bank', 'Bank Transfer', 'PhilHealth'] as $pm)
                                        <option value="{{ $pm }}" @selected(old('payment_method') == $pm)>{{ $pm }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Payer</label>
                                <select name="payer" class="form-select">
                                    @foreach (['Patient', 'HMO – Maxicare', 'Insurance – PhilHealth', 'Insurance'] as $payerOpt)
                                        <option value="{{ $payerOpt }}" @selected(old('payer') == $payerOpt)>{{ $payerOpt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Amount Paid <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0.01" name="amount_paid" class="form-control" value="{{ old('amount_paid') }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    @foreach (['Completed', 'Pending', 'Refunded'] as $st)
                                        <option value="{{ $st }}" @selected(old('status', 'Completed') === $st)>{{ $st }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Record Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
    <script>window.receiptsChartData = @json(array_merge($receiptsCharts, ['methodDonut' => $methodBreakdown]));</script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/receipts.js') }}"></script>
    @if ($errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var m = document.getElementById('recordPaymentModalReceipts');
            if (m && window.bootstrap) new bootstrap.Modal(m).show();
        });
    </script>
    @endif
@endpush