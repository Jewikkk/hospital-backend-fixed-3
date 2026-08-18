@extends('layouts.app')

@section('title', 'Billing')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/billing.css') }}">
@endpush

@section('content')

    @php
        $summaryInvoice = $invoices->first();
    @endphp

    <div class="bill-header-row">
        <div>
            <div class="bill-title-row">
                <h1 class="bill-title">Billing</h1>
                <span class="bill-secure-badge"><i class="fa-solid fa-shield-halved"></i> Secure Transaction</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Billing &amp; Discharge</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Billing</span>
            </p>
        </div>
    </div>

    <p class="bill-subtitle">Create, manage, and track patient invoices with secure billing workflow.</p>

    <div class="bill-kpi-strip">

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon green"><i class="fa-solid fa-sack-dollar"></i></div>
            <p class="bill-kpi-label">Total Revenue <span class="sub">(Today)</span></p>
            <h3 class="bill-kpi-value">&#8369;{{ number_format($stats['total_revenue_today'], 2) }}</h3>
            <div class="bill-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 14.6% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="totalRevenueTodaySpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
            <p class="bill-kpi-label">Outstanding Balance</p>
            <h3 class="bill-kpi-value">&#8369;{{ number_format($stats['outstanding_balance'], 2) }}</h3>
            <div class="bill-kpi-trend orange"><i class="fa-solid fa-arrow-up"></i> 8.3% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="outstandingBalanceSpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon lavender"><i class="fa-solid fa-briefcase"></i></div>
            <p class="bill-kpi-label">Invoices Generated</p>
            <h3 class="bill-kpi-value">{{ number_format($stats['invoices_generated']) }}</h3>
            <div class="bill-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 12.1% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="invoicesGeneratedSpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon purple"><i class="fa-solid fa-file-circle-check"></i></div>
            <p class="bill-kpi-label">Paid Invoices</p>
            <h3 class="bill-kpi-value">{{ number_format($stats['paid_invoices_today']) }}</h3>
            <div class="bill-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 10.4% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="paidInvoicesTodaySpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <p class="bill-kpi-label">Overdue Invoices</p>
            <h3 class="bill-kpi-value danger">{{ number_format($stats['overdue_invoices']) }}</h3>
            <div class="bill-kpi-trend danger"><i class="fa-solid fa-arrow-up"></i> 7.7% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="overdueInvoicesTodaySpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon teal"><i class="fa-regular fa-clock"></i></div>
            <p class="bill-kpi-label">Avg. Collection Time</p>
            <h3 class="bill-kpi-value">{{ $stats['avg_collection_time'] }} days</h3>
            <div class="bill-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 0.3 days from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="avgCollectionTimeSpark"></canvas></div>
        </div>

    </div>

    <div class="bill-filters">

        <div class="bill-filters-grid">

            <div class="bill-field">
                <label>Search Patient / Invoice</label>
                <div class="bill-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search name or invoice no...">
                </div>
            </div>

            <div class="bill-field">
                <label>Status</label>
                <select class="bill-select">
                    <option>All Status</option>
                    <option>Paid</option>
                    <option>Partially Paid</option>
                    <option>Unpaid</option>
                    <option>Overdue</option>
                </select>
            </div>

            <div class="bill-field">
                <label>Invoice Date</label>
                <button class="bill-date-btn">
                    <span>07/01/2026 &ndash; 07/11/2026</span>
                    <i class="fa-regular fa-calendar"></i>
                </button>
            </div>

            <div class="bill-field">
                <label>Department</label>
                <select class="bill-select">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>Cardiology</option>
                    <option>Surgery</option>
                    <option>Ob-Gyn</option>
                    <option>Pediatrics</option>
                    <option>Orthopedics</option>
                    <option>ENT</option>
                </select>
            </div>

            <div class="bill-field">
                <label>Billing Type</label>
                <select class="bill-select">
                    <option>All Types</option>
                    <option>Final Bill</option>
                    <option>Interim Bill</option>
                    <option>Professional Fee</option>
                </select>
            </div>

            <div class="bill-field">
                <label>Payment Status</label>
                <select class="bill-select">
                    <option>All Payment Status</option>
                    <option>Paid</option>
                    <option>Partially Paid</option>
                    <option>Unpaid</option>
                    <option>Overdue</option>
                </select>
            </div>

            <div class="bill-field">
                <label>Attending Physician</label>
                <select class="bill-select">
                    <option>All Physicians</option>
                    <option>Dr. Maria Santos</option>
                    <option>Dr. Jose Ramirez</option>
                    <option>Dr. Ana Villanueva</option>
                </select>
            </div>

            <div class="bill-field">
                <label>Payer Type</label>
                <select class="bill-select">
                    <option>All Payers</option>
                    <option>Self-Pay / Cash</option>
                    <option>HMO / Insurance</option>
                    <option>PhilHealth</option>
                </select>
            </div>

            <div class="bill-field">
                <label>Invoice Amount</label>
                <div class="bill-amount-range">
                    <input type="text" placeholder="Min">
                    <span>&ndash;</span>
                    <input type="text" placeholder="Max">
                </div>
            </div>

            <div class="bill-field bill-filters-actions">
                <button class="btn-bill-primary">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    Search
                </button>
                <button class="btn-bill-outline">
                    <i class="fa-solid fa-rotate-left"></i>
                    Reset
                </button>
            </div>

        </div>

    </div>

    <div class="bill-main-grid">

        <div class="bill-table-card">

            <div class="bill-table-header">
                <h4><i class="fa-regular fa-file-lines"></i> Invoices</h4>
                <div class="bill-header-btn-group">
                    <button class="btn-bill-outline">
                        <i class="fa-solid fa-arrow-down-to-line"></i>
                        Export
                    </button>
                    @canEdit('billing')
                    <button class="btn-bill-primary" data-bs-toggle="modal" data-bs-target="#createInvoiceModal">
                        <i class="fa-solid fa-plus"></i>
                        Create Invoice
                    </button>
                    @else
                    <button class="btn-bill-primary" disabled title="Read-only access — your role can view billing but not create invoices">
                        <i class="fa-solid fa-plus"></i>
                        Create Invoice
                    </button>
                    @endcanEdit
                </div>
            </div>

            <div class="table-responsive">
                <table class="bill-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox"></th>
                            <th>Invoice No.</th>
                            <th>Patient Name</th>
                            <th>Admission No.</th>
                            <th>Department</th>
                            <th>Invoice Date</th>
                            <th>Total Amount</th>
                            <th>Paid Amount</th>
                            <th>Balance</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>

                        @forelse ($invoices as $invoice)
                            <tr data-invoice="{{ $invoice->invoice_no }}">
                                <td><input type="checkbox"></td>
                                <td><a href="#" class="bill-invoice-link">{{ $invoice->invoice_no }}</a></td>
                                <td>{{ $invoice->patient->full_name }}</td>
                                <td>{{ $invoice->admission->admission_no ?? '-' }}</td>
                                <td>{{ $invoice->department }}</td>
                                <td>{{ $invoice->invoice_date->format('M d, Y') }} <span class="bill-cell-sub">{{ $invoice->invoice_date->format('h:i A') }}</span></td>
                                <td>&#8369;{{ number_format($invoice->total_amount, 2) }}</td>
                                <td>&#8369;{{ number_format($invoice->paid_amount, 2) }}</td>
                                <td>&#8369;{{ number_format($invoice->balance, 2) }}</td>
                                <td><span class="bill-status-pill {{ Str::lower(str_replace(' ', '-', $invoice->status)) }}">{{ $invoice->status }}</span></td>
                                <td>
                                    <div class="bill-row-actions">
                                        <button title="View"><i class="fa-regular fa-eye"></i></button>
                                        <button title="Print"><i class="fa-solid fa-print"></i></button>
                                        <button title="More"><i class="fa-solid fa-ellipsis"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center">No invoices found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="bill-table-footer">
                <span class="showing">Showing 1 to {{ $invoices->count() }} of {{ number_format($stats['invoices_generated']) }} results</span>
                <div class="bill-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button>
                    <button>2</button>
                    <button>3</button>
                    <button>4</button>
                    <button>5</button>
                    <span class="ellipsis">&hellip;</span>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

        </div>

        <div class="bill-summary-panel">

            <div class="bill-summary-header">
                <h4><i class="fa-regular fa-file-lines"></i> Invoice Summary</h4>
                <div class="bill-icon-group">
                    <button class="btn-bill-icon" title="Expand"><i class="fa-solid fa-expand"></i></button>
                    <button class="btn-bill-icon" title="Close"><i class="fa-solid fa-xmark"></i></button>
                </div>
            </div>

            @if ($summaryInvoice)
                <div class="bill-summary-top">
                    <div>
                        <p class="bill-fact-label">Invoice No.</p>
                        <p class="bill-fact-value">{{ $summaryInvoice->invoice_no }}</p>
                    </div>
                    <span class="bill-status-pill {{ Str::lower(str_replace(' ', '-', $summaryInvoice->status)) }}">{{ $summaryInvoice->status }}</span>
                </div>

                <p class="bill-section-label">Patient Information</p>

                <div class="bill-patient-block">
                    <img class="bill-patient-photo" src="https://i.pravatar.cc/80?img=12" alt="{{ $summaryInvoice->patient->full_name }}">
                    <div>
                        <div class="bill-patient-name-row">
                            {{ $summaryInvoice->patient->full_name }}
                            <span class="bill-tag blue">{{ $summaryInvoice->patient->gender ?? 'Male' }}</span>
                        </div>
                        <p class="bill-patient-info-line">ID: {{ $summaryInvoice->patient->patient_no ?? '-' }} &nbsp;&bull;&nbsp; Age: {{ $summaryInvoice->patient->age ?? '-' }} years</p>
                        <p class="bill-patient-info-line">Admission: {{ $summaryInvoice->admission->admission_no ?? '-' }}</p>
                        <p class="bill-patient-info-line">Department: {{ $summaryInvoice->department }}</p>
                    </div>
                </div>

                <div class="bill-summary-mini-grid">
                    <div>
                        <p class="bill-fact-label">Invoice Date</p>
                        <p class="bill-fact-value">{{ $summaryInvoice->invoice_date->format('M d, Y h:i A') }}</p>
                    </div>
                    <div>
                        <p class="bill-fact-label">Billing Type</p>
                        <p class="bill-fact-value">Final Bill</p>
                    </div>
                </div>

                <div class="bill-summary-amount-grid">
                    <div>
                        <p class="bill-fact-label">Total Amount</p>
                        <p class="bill-amount-value">&#8369;{{ number_format($summaryInvoice->total_amount, 2) }}</p>
                    </div>
                    <div>
                        <p class="bill-fact-label">Paid Amount</p>
                        <p class="bill-amount-value">&#8369;{{ number_format($summaryInvoice->paid_amount, 2) }}</p>
                    </div>
                    <div>
                        <p class="bill-fact-label">Balance Amount</p>
                        <p class="bill-amount-value danger">&#8369;{{ number_format($summaryInvoice->balance, 2) }}</p>
                    </div>
                </div>
            @else
                <p class="bill-section-label">No invoice selected</p>
            @endif

            <button class="btn-bill-receive" data-bs-toggle="modal" data-bs-target="#receivePaymentModal">
                <i class="fa-regular fa-credit-card"></i>
                Receive Payment
            </button>

            <div class="bill-summary-btn-row">
                <button class="btn-bill-outline full-width">
                    <i class="fa-solid fa-arrow-down-to-line"></i>
                    Download Invoice
                </button>
                <button class="btn-bill-outline full-width">
                    <i class="fa-solid fa-print"></i>
                    Print Invoice
                </button>
            </div>

            <button class="btn-bill-outline full-width" style="margin-bottom:8px;">
                <i class="fa-regular fa-clock"></i>
                View Payment History
            </button>

            <button class="btn-bill-outline full-width danger">
                <i class="fa-solid fa-ban"></i>
                Void Invoice
            </button>

            <p class="bill-section-label bill-quick-links-label">Quick Links</p>

            <ul class="bill-quick-links">
                <li><a href="#"><i class="fa-solid fa-book"></i> Patient Ledger</a></li>
                <li><a href="#"><i class="fa-regular fa-file-lines"></i> Statement of Account</a></li>
                <li><a href="{{ route('billing.discharge-clearance') }}"><i class="fa-solid fa-right-from-bracket"></i> Discharge Clearance</a></li>
            </ul>

        </div>

    </div>

    <div class="bill-analytics-row">

        <div class="bill-analytics-card">
            <div class="bill-analytics-header">
                <h4>Revenue Overview <span class="sub">(This Month)</span></h4>
                <select class="bill-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                    <option>This Year</option>
                </select>
            </div>

            <div class="bill-revenue-body">

                <div class="bill-revenue-chart-wrap">
                    <canvas id="revenueOverviewChart"></canvas>
                </div>

                <div class="bill-revenue-side-stats">
                    <div>
                        <p class="bill-fact-label">Total Revenue</p>
                        <p class="bill-revenue-stat-value">&#8369;{{ number_format($stats['total_revenue_today'], 2) }}</p>
                    </div>
                    <div>
                        <p class="bill-fact-label">Total Collections</p>
                        <p class="bill-revenue-stat-value">&#8369;{{ number_format($invoices->sum('paid_amount'), 2) }}</p>
                    </div>
                    <div>
                        <p class="bill-fact-label">Collection Rate</p>
                        <p class="bill-revenue-stat-value green">{{ $invoices->sum('total_amount') > 0 ? number_format(($invoices->sum('paid_amount') / $invoices->sum('total_amount')) * 100, 1) : 0 }}%</p>
                        <div class="bill-rate-bar-track"><div class="bill-rate-bar-fill" style="width:{{ $invoices->sum('total_amount') > 0 ? ($invoices->sum('paid_amount') / $invoices->sum('total_amount')) * 100 : 0 }}%;"></div></div>
                    </div>
                </div>

            </div>
        </div>

        <div class="bill-analytics-card">
            <div class="bill-analytics-header">
                <h4>Top Revenue by Department</h4>
                <select class="bill-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                    <option>This Year</option>
                </select>
            </div>

            @php
                $byDept = $invoices->groupBy('department')->map(fn ($g) => [
                    'name' => $g->first()->department,
                    'billed' => $g->sum('total_amount'),
                    'count' => $g->count(),
                ])->sortByDesc('billed')->take(6)->values();
            @endphp

            <div class="bill-donut-with-legend">

                <div class="bill-donut-wrap">
                    <canvas id="revenueByDeptDonutChart"></canvas>
                </div>

                <ul class="bill-donut-legend">
                    @foreach ($byDept as $dept)
                        <li>
                            <span class="dot" style="background:var(--primary);"></span>
                            <span class="name">{{ $dept['name'] }}</span>
                            <span class="pct">{{ $byDept->sum('billed') > 0 ? round(($dept['billed'] / $byDept->sum('billed')) * 100) : 0 }}%</span>
                            <span class="amount">&#8369;{{ number_format($dept['billed'], 2) }}</span>
                        </li>
                    @endforeach
                </ul>

            </div>
        </div>

    </div>

    <div class="bill-activity-card">
        <div class="bill-analytics-header">
            <h4>Recent Billing Activities</h4>
            <a href="#" class="bill-link-more">View All Activities</a>
        </div>

        <div class="bill-activity-flow">

            @forelse ($invoices->take(5) as $activity)
                <div class="bill-activity-item">
                    <span class="bill-activity-icon blue"><i class="fa-regular fa-file-lines"></i></span>
                    <div class="bill-activity-text">
                        <h6>Invoice Created</h6>
                        <p>{{ $activity->invoice_no }}</p>
                        <span class="bill-activity-time">{{ $activity->invoice_date->format('g:i A') }}</span>
                    </div>
                </div>

                <i class="fa-solid fa-arrow-right bill-activity-arrow"></i>
            @empty
                <div class="bill-activity-item">
                    <span class="bill-activity-icon blue"><i class="fa-regular fa-file-lines"></i></span>
                    <div class="bill-activity-text">
                        <h6>No Activities</h6>
                        <p>No recent billing activities.</p>
                        <span class="bill-activity-time">-</span>
                    </div>
                </div>
            @endforelse

        </div>
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/billing.js') }}"></script>
@endpush
