@extends('layouts.app')

@section('title', 'Billing')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/billing.css') }}">
@endpush

@section('content')

    @php
        $summaryInvoice = $invoices->first();
    @endphp

    <div class="bill-header-row no-print">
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

    <p class="bill-subtitle no-print">Create, manage, and track patient invoices with secure billing workflow.</p>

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

    @if (($stats['drafts_awaiting_review'] ?? 0) > 0)
        <div class="alert alert-warning no-print" role="alert" style="margin:12px 0;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
            <span>
                <i class="fa-solid fa-file-pen"></i>
                <strong>{{ number_format($stats['drafts_awaiting_review']) }} draft {{ \Illuminate\Support\Str::plural('bill', $stats['drafts_awaiting_review']) }} awaiting review.</strong>
                These are not receivables yet. They are excluded from every total on
                this page and do not affect a patient's balance until finalized.
            </span>
            <a href="{{ route('billing.billing', ['status' => 'Draft']) }}" class="btn-outline-pill">Review drafts</a>
        </div>
    @endif

    <div class="bill-kpi-strip no-print">

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon green"><i class="fa-solid fa-sack-dollar"></i></div>
            <p class="bill-kpi-label">Total Revenue <span class="sub">(Today)</span></p>
            <h3 class="bill-kpi-value">&#8369;{{ number_format($stats['total_revenue_today'], 2) }}</h3>
            @php $d = $stats['deltas']['revenue'] ?? 0; @endphp
            <div class="bill-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="totalRevenueTodaySpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
            <p class="bill-kpi-label">Outstanding Balance</p>
            <h3 class="bill-kpi-value">&#8369;{{ number_format($stats['outstanding_balance'], 2) }}</h3>
            @php $d = $stats['deltas']['outstanding'] ?? 0; @endphp
            <div class="bill-kpi-trend orange"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="outstandingBalanceSpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon lavender"><i class="fa-solid fa-briefcase"></i></div>
            <p class="bill-kpi-label">Invoices Generated</p>
            <h3 class="bill-kpi-value">{{ number_format($stats['invoices_generated']) }}</h3>
            @php $d = $stats['deltas']['generated'] ?? 0; @endphp
            <div class="bill-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="invoicesGeneratedSpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon purple"><i class="fa-solid fa-file-circle-check"></i></div>
            <p class="bill-kpi-label">Paid Invoices</p>
            <h3 class="bill-kpi-value">{{ number_format($stats['paid_invoices_today']) }}</h3>
            @php $d = $stats['deltas']['paid'] ?? 0; @endphp
            <div class="bill-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="paidInvoicesTodaySpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon danger"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <p class="bill-kpi-label">Overdue Invoices</p>
            <h3 class="bill-kpi-value danger">{{ number_format($stats['overdue_invoices']) }}</h3>
            @php $d = $stats['deltas']['overdue'] ?? 0; @endphp
            <div class="bill-kpi-trend danger"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="overdueInvoicesTodaySpark"></canvas></div>
        </div>

        <div class="bill-kpi-card">
            <div class="bill-kpi-icon teal"><i class="fa-regular fa-clock"></i></div>
            <p class="bill-kpi-label">Avg. Collection Time</p>
            <h3 class="bill-kpi-value">{{ $stats['avg_collection_time'] }} days</h3>
            @php $d = $stats['deltas']['collection_time'] ?? 0; @endphp
            <div class="bill-kpi-trend {{ $d <= 0 ? 'down' : 'up' }}"><i class="fa-solid fa-arrow-{{ $d <= 0 ? 'down' : 'up' }}"></i> {{ abs($d) }} days from yesterday</div>
            <div class="bill-kpi-spark"><canvas id="avgCollectionTimeSpark"></canvas></div>
        </div>

    </div>

    <form class="bill-filters no-print" method="GET" action="{{ route('billing.billing') }}" id="billingFilters">

        <div class="bill-filters-grid">

            <div class="bill-field">
                <label>Search Patient / Invoice</label>
                <div class="bill-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" placeholder="Search name or invoice no..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="bill-field">
                <label>Status</label>
                <select class="bill-select" name="status">
                    <option value="">All Status</option>
@foreach (\App\Models\Invoice::ALL_STATUSES as $statusOption)
                <option value="{{ $statusOption }}" {{ request('status') === $statusOption ? 'selected' : '' }}>{{ $statusOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="bill-field">
                <label>Invoice Date</label>
                <div class="bill-amount-range">
                    <input type="date" name="date_from" value="{{ request('date_from') }}" title="From date">
                    <span>&ndash;</span>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" title="To date">
                </div>
            </div>

            <div class="bill-field">
                <label>Department</label>
                <select class="bill-select" name="department">
                    <option value="">All Departments</option>
                    @foreach ($departments as $departmentOption)
                        <option value="{{ $departmentOption }}" {{ request('department') === $departmentOption ? 'selected' : '' }}>{{ $departmentOption }}</option>
                    @endforeach
                </select>
            </div>

            <div class="bill-field">
                <label>Invoice Amount</label>
                <div class="bill-amount-range">
                    <input type="number" step="0.01" min="0" name="min_amount" placeholder="Min" value="{{ request('min_amount') }}">
                    <span>&ndash;</span>
                    <input type="number" step="0.01" min="0" name="max_amount" placeholder="Max" value="{{ request('max_amount') }}">
                </div>
            </div>

            <div class="bill-field bill-filters-actions">
                <button type="submit" class="btn-bill-primary">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    Search
                </button>
                <a href="{{ route('billing.billing') }}" class="btn-bill-outline">
                    <i class="fa-solid fa-rotate-left"></i>
                    Reset
                </a>
            </div>

        </div>

    </form>

    <div class="bill-main-grid" id="bill-main-grid">

        <div class="bill-table-card">

            <div class="bill-table-header">
                <h4><i class="fa-regular fa-file-lines"></i> Invoices</h4>
                <div class="bill-header-btn-group">
                    <button class="btn-bill-outline" data-export-url="{{ route('billing.invoices.export') }}">
                        <i class="fa-solid fa-arrow-down-to-line"></i>
                        Export
                    </button>
                    @canEdit('billing')
                        <button class="btn-bill-outline" data-bs-toggle="modal" data-bs-target="#generateInvoiceModal" title="Build the bill from the patient's chart instead of typing it">
                            <i class="fa-solid fa-wand-magic-sparkles"></i>
                            Generate Bill
                        </button>
                        <button class="btn-bill-primary" data-bs-toggle="modal" data-bs-target="#createInvoiceModal">
                            <i class="fa-solid fa-plus"></i>
                            Create Invoice
                        </button>
                    @endcanEdit
                </div>
            </div>

            <div id="invoiceTableWrap">
                @include('pages.billing.partials.invoice-table')
            </div>

        </div>

        <div class="bill-summary-panel printable" id="bill-summary-printable">

            <div class="bill-summary-header">
                <h4><i class="fa-regular fa-file-lines"></i> Invoice Summary</h4>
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

            @canEdit('billing')
                <button class="btn-bill-receive" data-bs-toggle="modal" data-bs-target="#receivePaymentModal">
                    <i class="fa-regular fa-credit-card"></i>
                    Receive Payment
                </button>
            @endcanEdit

            <div class="bill-summary-btn-row">
                @if($summaryInvoice)
                    <button class="btn-bill-outline full-width" data-export-url="{{ route('billing.invoices.export') }}?search={{ $summaryInvoice->invoice_no }}" data-no-global-action>
                        <i class="fa-solid fa-arrow-down-to-line"></i>
                        Download Invoice
                    </button>
                @else
                    <button class="btn-bill-outline full-width" disabled title="No invoice selected">
                        <i class="fa-solid fa-arrow-down-to-line"></i>
                        Download Invoice
                    </button>
                @endif
                <button class="btn-bill-outline full-width" data-print-target="#bill-summary-printable" data-print-title="BILLING INVOICE SUMMARY">
                    <i class="fa-solid fa-print"></i>
                    Print Invoice
                </button>
            </div>

            @canEdit('billing')
                @if($summaryInvoice && !$summaryInvoice->trashed() && $summaryInvoice->status !== 'Paid')
                    <form action="{{ route('billing.invoices.void', $summaryInvoice) }}" method="POST" class="bill-void-form">
                        @include('partials.idem-key')
                        @csrf
                        <input type="password" name="supervisor_pin" class="form-control form-control-sm" placeholder="Supervisor PIN" autocomplete="off" required minlength="4" maxlength="72">
                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="Void reason" required maxlength="500">
                        <button type="submit" class="btn-bill-outline full-width danger" data-no-global-action onclick="return confirm('Void invoice {{ $summaryInvoice->invoice_no }}? It moves to Billing > Archive and can be restored with a supervisor PIN.');">
                            <i class="fa-solid fa-ban"></i>
                            Void Invoice
                        </button>
                    </form>
                @endif
            @endcanEdit

            <p class="bill-section-label bill-quick-links-label">Quick Links</p>

            <ul class="bill-quick-links">
                <li><a href="#" id="patient-ledger-link"><i class="fa-solid fa-book"></i> Patient Ledger</a></li>
                <li><a href="#" id="soa-link"><i class="fa-regular fa-file-lines"></i> Statement of Account</a></li>
                <li><a href="{{ route('billing.discharge-clearance') }}"><i class="fa-solid fa-right-from-bracket"></i> Discharge Clearance</a></li>
            </ul>

        </div>

    </div>

    <div class="bill-analytics-row no-print">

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
                        <p class="bill-fact-label">Total Collections (invoice)</p>
                        <p class="bill-revenue-stat-value">&#8369;{{ number_format($stats['total_collected'], 2) }}</p>
                    </div>
                    <div>
                        <p class="bill-fact-label">Collection Rate (of billed)</p>
                        <p class="bill-revenue-stat-value green">{{ number_format($stats['collection_rate_invoice'], 1) }}%</p>
                        <div class="bill-rate-bar-track"><div class="bill-rate-bar-fill" style="width:{{ $stats['collection_rate_invoice'] }}%;"></div></div>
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

            <div class="bill-donut-with-legend">

                <div class="bill-donut-wrap">
                    <canvas id="revenueByDeptDonutChart"></canvas>
                </div>

                <ul class="bill-donut-legend">
                    @php
                        $deptPalette = ['#0AA66A', '#2563EB', '#F59E0B', '#7C5CFC', '#E0538A', '#94A3B8'];
                    @endphp
                    @foreach ($revenueByDept as $index => $dept)
                        <li>
                            <span class="dot" style="background:{{ $deptPalette[$index] ?? 'var(--text-light)' }};"></span>
                            <span class="name">{{ $dept->department }}</span>
                            <span class="pct">{{ $revenueByDept->sum('billed') > 0 ? round(($dept->billed / $revenueByDept->sum('billed')) * 100) : 0 }}%</span>
                            <span class="amount">&#8369;{{ number_format($dept->billed, 2) }}</span>
                        </li>
                    @endforeach
                </ul>

            </div>
        </div>

    </div>

    <div class="bill-activity-card no-print">
        <div class="bill-analytics-header">
            <h4>Recent Billing Activities</h4>
            <a href="{{ route('admin.activity-logs') }}" class="bill-link-more">View All Activities</a>
        </div>

        <div class="bill-activity-flow">

            @forelse ($recentActivity as $activity)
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

    @canEdit('billing')
        <!-- Generate Bill Modal. The same endpoint serves Discharge Clearance;
             BillGenerator returns the stay's existing draft rather than making
             a second one, so this can be pressed twice safely. -->
        <div class="modal fade" id="generateInvoiceModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form action="{{ route('billing.invoices.generate') }}" method="POST" id="generateInvoiceForm">
                        @include('partials.idem-key')
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Generate bill from the chart</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p style="font-size:13px;color:var(--text-secondary);margin-bottom:16px;">
                                Builds the bill from what the record actually contains — room and board
                                by length of stay, the professional fee, released lab results and
                                dispensed medication. Prices come from the
                                <a href="{{ route('billing.service-catalog.index') }}" target="_blank" rel="noopener">price list</a>;
                                anything with no price is left off and reported to you, never billed at zero.
                            </p>
                            <p style="font-size:13px;color:var(--text-secondary);margin-bottom:16px;">
                                The result is a <strong>draft</strong>. It is not receivable until you
                                review it and finalize it.
                            </p>

                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">Patient <span class="text-danger">*</span></label>
                                    <select name="patient_id" id="generatePatientId" class="form-select" required>
                                        <option value="" selected disabled>Select patient</option>
                                        @foreach ($patients as $patientOption)
                                            <option value="{{ $patientOption->id }}"
                                                    data-department="{{ $patientOption->department ?? '' }}"
                                                    @selected(old('patient_id') == $patientOption->id)>{{ $patientOption->patient_no }} — {{ $patientOption->first_name }} {{ $patientOption->last_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Admission</label>
                                    <select name="admission_id" id="generateAdmissionId" class="form-select">
                                        <option value="">No admission (outpatient)</option>
                                        @foreach ($admissions as $admOption)
                                            <option value="{{ $admOption->id }}" data-patient-id="{{ $admOption->patient_id }}"
                                                    @selected(old('admission_id') == $admOption->id)>{{ $admOption->admission_no }} — {{ $admOption->patient->patient_no ?? '' }} ({{ $admOption->department }})</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">
                                        Room, board and the professional fee come from the stay, so pick
                                        the admission this bill is for. The same admission always
                                        returns the same draft.
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn-outline-pill" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn-primary-pill" data-no-global-action>
                                <i class="fa-solid fa-wand-magic-sparkles"></i> Generate draft
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Create Invoice Modal -->
        <div class="modal fade" id="createInvoiceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('billing.invoices.store') }}" method="POST" id="createInvoiceForm">
                        @include('partials.idem-key')
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Create Invoice</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Patient <span class="text-danger">*</span></label>
                                <select name="patient_id" class="form-select" required>
                                    <option value="" disabled {{ old('patient_id') ? '' : 'selected' }}>Select patient</option>
                                    @foreach ($patients as $patientOption)
                                        <option value="{{ $patientOption->id }}" @selected(old('patient_id') == $patientOption->id)>{{ $patientOption->patient_no }} — {{ $patientOption->first_name }} {{ $patientOption->last_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Admission (optional)</label>
                                <select name="admission_id" class="form-select">
                                    <option value="">No admission linked</option>
                                    @foreach ($admissions as $admOption)
                                        <option value="{{ $admOption->id }}" @selected(old('admission_id') == $admOption->id)>{{ $admOption->admission_no }} — {{ $admOption->patient->patient_no ?? '' }} ({{ $admOption->department }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Department <span class="text-danger">*</span></label>
                                <select name="department" class="form-select" required>
                                    <option value="" disabled {{ old('department') ? '' : 'selected' }}>Select department</option>
                                    @foreach ($departments as $deptOption)
                                        <option value="{{ $deptOption }}" @selected(old('department') == $deptOption)>{{ $deptOption }}</option>
                                    @endforeach
                                    @if (!$departments->contains('Internal Medicine'))
                                        <option value="Internal Medicine">Internal Medicine</option>
                                    @endif
                                    @if (!$departments->contains('Cardiology'))
                                        <option value="Cardiology">Cardiology</option>
                                    @endif
                                    @if (!$departments->contains('Surgery'))
                                        <option value="Surgery">Surgery</option>
                                    @endif
                                    @if (!$departments->contains('Laboratory'))
                                        <option value="Laboratory">Laboratory</option>
                                    @endif
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Invoice Date <span class="text-danger">*</span></label>
                                <input type="date" name="invoice_date" class="form-control" value="{{ old('invoice_date', now()->format('Y-m-d')) }}" required>
                            </div>
                            {{-- No status field. This form used to offer Paid,
                                 which let an operator mark a bill settled on the
                                 same screen that was inventing its line items,
                                 leaving a row that claimed a patient had paid
                                 with paid_amount at 0 and no payment behind it.
                                 New invoices are always Drafts and become
                                 receivables only when finalized. --}}
                            <div class="col-md-3">
                                <label class="form-label">Status</label>
                                <input type="text" class="form-control" value="Draft — created as a draft" disabled>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Line Items <span class="text-danger">*</span></label>
                                <div id="invoiceItemsContainer">
                                    @php $oldItems = old('items', [['description' => '', 'amount' => '']]); @endphp
                                    @foreach ($oldItems as $idx => $item)
                                        <div class="row g-2 mb-2 invoice-item-row">
                                            <div class="col-7">
                                                <select class="form-select" data-combo-select="invDesc{{ $idx }}" data-required="1" required>
                                                    <option value="">Select item...</option>
                                                    <option value="Room & Board">Room &amp; Board</option>
                                                    <option value="Laboratory Charges">Laboratory Charges</option>
                                                    <option value="Pharmacy / Medicines">Pharmacy / Medicines</option>
                                                    <option value="Professional Fee — Doctor">Professional Fee — Doctor</option>
                                                    <option value="Professional Fee — Surgeon">Professional Fee — Surgeon</option>
                                                    <option value="Anesthesia Fee">Anesthesia Fee</option>
                                                    <option value="Operating Room Fee">Operating Room Fee</option>
                                                    <option value="Emergency Room Fee">Emergency Room Fee</option>
                                                    <option value="Radiology / Imaging">Radiology / Imaging</option>
                                                    <option value="Dialysis">Dialysis</option>
                                                    <option value="Physical Therapy">Physical Therapy</option>
                                                    <option value="Medical Supplies">Medical Supplies</option>
                                                    <option value="PhilHealth Deduction">PhilHealth Deduction</option>
                                                    <option value="Senior Citizen Discount">Senior Citizen Discount</option>
                                                    <option value="Miscellaneous">Miscellaneous</option>
                                                    <option value="__other">Other (please specify)</option>
                                                </select>
                                                <input type="text" name="items[{{ $idx }}][description]" id="invDesc{{ $idx }}" class="form-control mt-2" placeholder="Specify item..." value="{{ $item['description'] ?? '' }}" style="display:none;">
                                            </div>
                                            <div class="col-4"><input type="number" step="0.01" min="0.01" name="items[{{ $idx }}][amount]" class="form-control" placeholder="Amount" value="{{ $item['amount'] ?? '' }}" required></div>
                                            <div class="col-1 d-flex align-items-center"><button type="button" class="btn btn-outline-danger btn-sm remove-item-btn" title="Remove" data-no-global-action><i class="fa-solid fa-xmark"></i></button></div>
                                        </div>
                                    @endforeach
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary mt-1" id="addInvoiceItemBtn" data-no-global-action><i class="fa-solid fa-plus"></i> Add Item</button>
                                <p style="font-size:11px;color:var(--text-secondary);margin-top:6px;">Total amount is auto-computed from line items.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Create Invoice</button>
                    </div>
                </form>
            </div>
        </div>
    @endcanEdit
    </div>

    @canEdit('billing')
        <!-- Receive Payment Modal (from Billing page) -->
        <div class="modal fade" id="receivePaymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('billing.payments.store') }}" method="POST">
                        @include('partials.idem-key')
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Receive Payment</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label">Patient <span class="text-danger">*</span></label>
                                <select name="patient_id" class="form-select" required>
                                    <option value="" disabled {{ old('patient_id') ? '' : 'selected' }}>Select patient</option>
                                    @foreach ($patients as $patientOption)
                                        <option value="{{ $patientOption->id }}" @selected(old('patient_id') == $patientOption->id)>{{ $patientOption->patient_no }} — {{ $patientOption->first_name }} {{ $patientOption->last_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Apply Payment To <span class="text-danger">*</span></label>
                                <select name="apply_to" class="form-select" required>
                                    @foreach ([
                                        'all_open' => 'All open invoices (oldest first)',
                                        'selected' => 'A specific invoice',
                                        'advance' => 'Advance payment — no invoice',
                                    ] as $applyValue => $applyLabel)
                                        <option value="{{ $applyValue }}" @selected(old('apply_to', 'all_open') === $applyValue)>{{ $applyLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-12" data-invoice-picker>
                                <label class="form-label">Invoice (only used when applying to a specific invoice)</label>
                                <select name="invoice_id" class="form-select" data-patient-invoices>
                                    <option value="">No invoice linked</option>
                                    @foreach ($unpaidInvoices as $invOption)
                                        <option value="{{ $invOption->id }}" data-patient-id="{{ $invOption->patient_id }}" data-balance="{{ number_format($invOption->balance, 2) }}" data-status="{{ $invOption->status }}" @selected(old('invoice_id') == $invOption->id)>
                                            {{ $invOption->invoice_no }} — {{ number_format($invOption->balance, 2) }} outstanding ({{ $invOption->status }})
                                        </option>
                                    @endforeach
                                </select>
                                <div class="form-text">Pick a patient above to narrow the list — it is filtered in the browser, not sent for every patient.</div>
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
                                <input type="text" name="payer" class="form-control" list="billing-payer-options" value="{{ old('payer', 'Patient') }}" placeholder="Who paid">
                                <datalist id="billing-payer-options">
                                    @foreach (\App\Services\BillingSettings::genericPayers() as $payerOpt)
                                        <option value="{{ $payerOpt }}"></option>
                                    @endforeach
                                </datalist>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Amount Paid <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0.01" name="amount_paid" class="form-control" placeholder="0.00" value="{{ old('amount_paid') }}" required>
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
    <script>window.billingChartData = @json($billingCharts);</script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/billing.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var patientId = @json($summaryInvoice->patient->id ?? null);
            var ledgerLink = document.getElementById('patient-ledger-link');
            var soaLink = document.getElementById('soa-link');
            if (patientId && ledgerLink) {
                ledgerLink.href = '{{ url("billing/patient-ledger") }}/' + patientId;
            }
            if (patientId && soaLink) {
                soaLink.href = '{{ url("billing/statement-of-account") }}/' + patientId;
            }

            // Invoice line-items: add / remove rows
            var container = document.getElementById('invoiceItemsContainer');
            var addBtn = document.getElementById('addInvoiceItemBtn');
            var BILL_ITEMS = ['Room & Board','Laboratory Charges','Pharmacy / Medicines','Professional Fee \u2014 Doctor','Professional Fee \u2014 Surgeon','Anesthesia Fee','Operating Room Fee','Emergency Room Fee','Radiology / Imaging','Dialysis','Physical Therapy','Medical Supplies','PhilHealth Deduction','Senior Citizen Discount','Miscellaneous'];
            var billSeq = 100;
            function billDescCombo(uid, idx) {
                var opts = '<option value="">Select item...</option>' + BILL_ITEMS.map(function (v) {
                    return '<option value="' + v + '">' + v + '</option>';
                }).join('') + '<option value="__other">Other (please specify)</option>';
                return '<select class="form-select" data-combo-select="' + uid + '" data-required="1" required>' + opts + '</select>'
                    + '<input type="text" name="items[' + idx + '][description]" id="' + uid + '" class="form-control mt-2" placeholder="Specify item..." style="display:none;">';
            }
            if (container && addBtn) {
                addBtn.addEventListener('click', function() {
                    var idx = container.querySelectorAll('.invoice-item-row').length;
                    var row = document.createElement('div');
                    row.className = 'row g-2 mb-2 invoice-item-row';
                    row.innerHTML = '<div class="col-7">' + billDescCombo('invDescNew' + (billSeq++), idx) + '</div>'
                        + '<div class="col-4"><input type="number" step="0.01" min="0.01" name="items['+idx+'][amount]" class="form-control" placeholder="Amount" required></div>'
                        + '<div class="col-1 d-flex align-items-center"><button type="button" class="btn btn-outline-danger btn-sm remove-item-btn" title="Remove" data-no-global-action><i class="fa-solid fa-xmark"></i></button></div>';
                    container.appendChild(row);
                });
                container.addEventListener('click', function(e) {
                    var btn = e.target.closest('.remove-item-btn');
                    if (!btn) return;
                    var rows = container.querySelectorAll('.invoice-item-row');
                    if (rows.length <= 1) { alert('At least one line item is required.'); return; }
                    btn.closest('.invoice-item-row').remove();
                    // reindex names
                    container.querySelectorAll('.invoice-item-row').forEach(function(r, i) {
                        r.querySelectorAll('input').forEach(function(inp) {
                            if (inp.name.includes('[description]')) inp.name = 'items['+i+'][description]';
                            if (inp.name.includes('[amount]')) inp.name = 'items['+i+'][amount]';
                        });
                    });
                });
            }

            // Payment modal: keep the invoice list to the chosen patient and
            // show the single-invoice picker only when it is being used.
            (function () {
                var patientSel = document.querySelector('#receivePaymentModal select[name="patient_id"]');
                var invoiceSel = document.querySelector('#receivePaymentModal select[data-patient-invoices]');
                var applySel = document.querySelector('#receivePaymentModal select[name="apply_to"]');
                var picker = document.querySelector('#receivePaymentModal [data-invoice-picker]');
                if (!patientSel || !invoiceSel) return;

                var allOptions = Array.prototype.slice.call(invoiceSel.options);

                function label(option) {
                    return '— PHP ' + option.dataset.balance + ' outstanding (' + option.dataset.status + ')';
                }

                function render() {
                    var pid = patientSel.value;
                    var chosen = invoiceSel.value;
                    var allowed = allOptions.filter(function (o) {
                        return !o.value || (pid && String(o.dataset.patientId) === String(pid));
                    });

                    // Only this patient's bills, plus the blank choice.
                    invoiceSel.innerHTML = '';
                    var blank = document.createElement('option');
                    blank.value = '';
                    blank.textContent = pid
                        ? (allowed.length > 1 ? 'No invoice linked' : 'This patient has no open invoice')
                        : 'Select a patient first';
                    blank.disabled = !pid;
                    invoiceSel.appendChild(blank);
                    allowed.forEach(function (o) {
                        if (!o.value) return;
                        var copy = document.createElement('option');
                        copy.value = o.value;
                        copy.textContent = o.textContent.split('—')[0].trim() + ' ' + label(o);
                        copy.dataset.patientId = o.dataset.patientId;
                        invoiceSel.appendChild(copy);
                    });

                    if (chosen && allowed.some(function (o) { return o.value === chosen; })) {
                        invoiceSel.value = chosen;
                    }

                    if (picker) picker.style.display = (applySel && applySel.value === 'selected') ? '' : 'none';
                }

                patientSel.addEventListener('change', render);
                if (applySel) applySel.addEventListener('change', render);
                render();
            })();

            // Export button: already handled by global handler via data-export-url, but ensure direct handling if global not yet loaded
            var exportBtn = document.querySelector('[data-export-url]');
            // let global handler manage; no extra code needed

            // If validation failed, reopen the relevant modal
            @if ($errors->any())
                @if ($errors->has('items') || $errors->has('department') || $errors->has('invoice_date'))
                    var m = document.getElementById('createInvoiceModal');
                    if (m && window.bootstrap) new bootstrap.Modal(m).show();
                @elseif ($errors->has('payment_method') || $errors->has('amount_paid'))
                    var m2 = document.getElementById('receivePaymentModal');
                    if (m2 && window.bootstrap) new bootstrap.Modal(m2).show();
                @endif
            @endif
        });
    </script>
@endpush
