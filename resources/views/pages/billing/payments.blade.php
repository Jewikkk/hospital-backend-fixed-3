@extends('layouts.app')

@section('title', 'Payments')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/payments.css') }}">
@endpush

@section('content')

    @php
        $methodBadge = static fn ($method) => \App\Models\Payment::methodChip($method);
        $statusClass = static function ($status) {
            return collect(explode(' ', $status))->map(fn ($word) => Str::lower($word))->implode('');
        };
    @endphp

    <div class="pay-header-row no-print">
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

        @canEdit('billing')
            <button class="btn-record-payment" data-bs-toggle="modal" data-bs-target="#recordPaymentModal">
                <i class="fa-solid fa-plus"></i>
                Record Payment
                <span class="divider"></span>
                <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
            </button>
        @endcanEdit
    </div>

    <p class="pay-subtitle">Record, manage and track payments made against patient invoices.</p>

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

    @canEdit('billing')
    <!-- Record Payment trigger already in header; no extra banner needed -->
    @else
    <div class="alert alert-warning" role="alert" style="margin:12px 0;"><i class="fa-solid fa-lock"></i> You have read-only access to billing. Payment recording is disabled for your role.</div>
    @endcanEdit

    <div class="pay-kpi-strip no-print">

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon green"><i class="fa-solid fa-money-bill-wave"></i></div>
            <p class="pay-kpi-label">Total Collections (Today)</p>
            <h3 class="pay-kpi-value">&#8369;{{ number_format($stats['collections'], 2) }}</h3>
            @php $d = $deltas['total_received'] ?? 0; @endphp
            <div class="pay-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkCollections"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon blue"><i class="fa-solid fa-circle-check"></i></div>
            <p class="pay-kpi-label">Successful Payments</p>
            <h3 class="pay-kpi-value">{{ number_format($stats['success']) }}</h3>
            @php $d = $deltas['check_payments'] ?? 0; @endphp
            <div class="pay-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkSuccess"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
            <p class="pay-kpi-label">Pending Payments</p>
            <h3 class="pay-kpi-value">{{ number_format($stats['pending']) }}</h3>
            @php $d = $deltas['credit_card'] ?? 0; @endphp
            <div class="pay-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}" style="color:var(--warning);"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkPending"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon red"><i class="fa-solid fa-rotate-left"></i></div>
            <p class="pay-kpi-label">Refunds (Today)</p>
            <h3 class="pay-kpi-value">&#8369;{{ number_format($stats['refunds'], 2) }}</h3>
            @php $d = $deltas['online_payments'] ?? 0; @endphp
            <div class="pay-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from yesterday</span></div>
            <div class="pay-kpi-spark"><canvas id="sparkRefunds"></canvas></div>
        </div>

        <div class="pay-kpi-card">
            <div class="pay-kpi-icon purple"><i class="fa-solid fa-calculator"></i></div>
            <p class="pay-kpi-label">Average Payment</p>
            <h3 class="pay-kpi-value">&#8369;{{ number_format($stats['average'], 2) }}</h3>
            @php $d = $deltas['refunds'] ?? 0; @endphp
            <div class="pay-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from yesterday</span></div>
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

    <form class="pay-filters no-print" method="GET" action="{{ route('billing.payments') }}" id="paymentsFilters">

        <div class="pay-filters-grid">

            <div class="pay-field">
                <label>Search Patient / Invoice / Receipt</label>
                <div class="pay-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" class="pay-input" name="search" placeholder="Search by name, invoice no., receipt no..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="pay-field">
                <label>Payment Date</label>
                <div class="pay-amount-range">
                    <input type="date" class="pay-input" name="date_from" value="{{ request('date_from') }}" title="From date">
                    <span>-</span>
                    <input type="date" class="pay-input" name="date_to" value="{{ request('date_to') }}" title="To date">
                </div>
            </div>

            <div class="pay-field">
                <label>Payment Method</label>
                <select class="pay-select" name="method">
                    <option value="">All Methods</option>
                    @foreach ($methods as $methodOption)
                        <option value="{{ $methodOption }}" {{ request('method') === $methodOption ? 'selected' : '' }}>{{ $methodOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="pay-field">
                <label>Payment Status</label>
                <select class="pay-select" name="status">
                    <option value="">All Statuses</option>
                    @foreach (['Completed', 'Pending', 'Refunded'] as $statusOption)
                        <option value="{{ $statusOption }}" {{ request('status') === $statusOption ? 'selected' : '' }}>{{ $statusOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="pay-field">
                <label>Payer Type</label>
                <select class="pay-select" name="payer">
                    <option value="">All Payers</option>
                    @foreach ($payers as $payerOption)
                        <option value="{{ $payerOption }}" {{ request('payer') === $payerOption ? 'selected' : '' }}>{{ $payerOption }}</option>
                    @endforeach
                </select>
            </div>

        </div>

        <div class="pay-filters-grid row-2">

            <div class="pay-field">
                <label>Department</label>
                <select class="pay-select" name="department">
                    <option value="">All Departments</option>
                    @foreach ($departments as $departmentOption)
                        <option value="{{ $departmentOption }}" {{ request('department') === $departmentOption ? 'selected' : '' }}>{{ $departmentOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="pay-field" style="grid-column:span 1;">
                <label>Amount Range</label>
                <div class="pay-amount-range">
                    <input type="number" step="0.01" min="0" class="pay-input" name="min_amount" placeholder="Min Amount" value="{{ request('min_amount') }}">
                    <span>-</span>
                    <input type="number" step="0.01" min="0" class="pay-input" name="max_amount" placeholder="Max Amount" value="{{ request('max_amount') }}">
                </div>
            </div>

            <div class="pay-field pay-filters-actions" style="align-items:end;display:flex;">
                <button type="submit" class="btn-pay-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <a href="{{ route('billing.payments') }}" class="btn-pay-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</a>
                <button type="button" class="btn-pay-outline" data-export-url="{{ route('billing.payments.export') }}"><i class="fa-solid fa-file-export"></i> Export</button>
            </div>

        </div>

    </form>

    <div class="pay-main-grid">

        <div class="pay-table-card">

            <div class="pay-table-header">
                <h4>Payment Transactions</h4>
            </div>

            <div id="paymentsTableWrap">
                @include('pages.billing.partials.payment-table', ['selectedPaymentId' => $selectedPaymentId])
            </div>

        </div>

        @include('pages.billing.partials.payment-summary-panel', ['payment' => $selectedPayment])

    </div>

    <div class="pay-analytics-row">

        <div class="pay-analytics-card">
            <div class="pay-analytics-header">
                <h4>Collections Overview</h4>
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
                        <p>Net Collections (Completed)</p>
                        <strong>&#8369;{{ number_format($stats['net_collected'], 2) }}</strong>
                    </div>
                </div>
            </div>

            <div class="pay-collection-rate">
                <div style="display:flex;justify-content:space-between;font-size:12px;color:var(--text-secondary);">
                    <span>Collection Rate (of billed)</span>
                    <strong style="color:var(--text-dark);">{{ $stats['collection_rate'] }}%</strong>
                </div>
                <div class="pay-collection-rate-bar"><span style="width:{{ $stats['collection_rate'] }}%;"></span></div>
            </div>
        </div>

        <div class="pay-analytics-card">
            <div class="pay-analytics-header">
                <h4>Payment Method Distribution <span style="color:var(--text-light);font-weight:500;font-size:13px;">(This Month)</span></h4>
            </div>

            @php
                $methodTotal = collect($methodBreakdown)->sum('value');
            @endphp

            <div class="pay-donut-wrap">
                <canvas id="paymentMethodDonut"></canvas>
            </div>

            <ul class="pay-donut-legend">
                @forelse ($methodBreakdown as $pm)
                    <li>
                        <span class="lbl"><span class="swatch" style="background:{{ $pm['color'] }};"></span> {{ $pm['name'] }}</span>
                        <span><span class="pct">{{ $methodTotal > 0 ? round(($pm['value'] / $methodTotal) * 100) : 0 }}%</span><strong>&#8369;{{ number_format($pm['value'], 2) }}</strong></span>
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
                <h4>Top Paying Departments</h4>
            </div>

            @php
                $deptMax = $deptBreakdown->max('amount') ?: 1;
            @endphp

            <ul class="pay-dept-list">

                @forelse ($deptBreakdown as $dept)
                    <li class="pay-dept-row">
                        <div class="top"><span>{{ $dept->department }}</span><span>&#8369;{{ number_format($dept->amount, 2) }}</span></div>
                        <div class="pay-dept-bar"><span style="width:{{ $deptMax > 0 ? ($dept->amount / $deptMax) * 100 : 0 }}%;"></span></div>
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
            <a href="{{ route('admin.activity-logs') }}" class="pay-view-all-link">View All Activities</a>
        </div>

        <div class="pay-activity-strip no-print">

            @forelse ($recentPayments as $activity)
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

    @canEdit('billing')
        <!-- Record Payment Modal -->
        <div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('billing.payments.store') }}" method="POST">
                        @include('partials.idem-key')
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
                                        <option value="{{ $invOption->id }}" @selected(old('invoice_id') == $invOption->id)>{{ $invOption->invoice_no }} — ₱{{ number_format($invOption->balance, 2) }} outstanding</option>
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
                                    @foreach (\App\Services\BillingSettings::paymentMethods() as $pm)
                                        <option value="{{ $pm }}" @selected(old('payment_method', 'Cash') == $pm)>{{ $pm }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Payer</label>
                                <input type="text" name="payer" class="form-control" list="payer-options" value="{{ old('payer', 'Patient') }}" placeholder="Who paid">
                                <datalist id="payer-options">
                                    @foreach (\App\Services\BillingSettings::genericPayers() as $payerOpt)
                                        <option value="{{ $payerOpt }}"></option>
                                    @endforeach
                                    {{-- Insurers already recorded, so a claim's provider is one click away. --}}
                                    @foreach ($payers ?? [] as $knownPayer)
                                        @continue(! $knownPayer || in_array($knownPayer, \App\Services\BillingSettings::genericPayers(), true))
                                        <option value="{{ $knownPayer }}"></option>
                                    @endforeach
                                </datalist>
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
    @endcanEdit
    </div>

@endsection

@push('scripts')
    <script>window.paymentsChartData = @json(array_merge($paymentsCharts, ['methodDonut' => $methodBreakdown]));</script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ vasset('assets/js/payments.js') }}"></script>
    @if ($errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var m = document.getElementById('recordPaymentModal');
            if (m && window.bootstrap) new bootstrap.Modal(m).show();
        });
    </script>
    @endif
@endpush
