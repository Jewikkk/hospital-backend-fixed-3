@extends('layouts.app')

@section('title', 'Billing')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/billing.css') }}">
@endpush

@section('content')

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
                        {{-- One entry point only. A bill is generated from the patient's
                             chart; anything that cannot be derived from it is added as a
                             manual line on the draft, from Invoice Detail > Adjust Lines.
                             The old "Create Invoice" modal was a second way to raise a
                             receivable with no chart basis and no per-stay duplicate
                             guard, which is the fabrication the derived workflow exists
                             to prevent. --}}
                        <button class="btn-bill-primary" data-bs-toggle="modal" data-bs-target="#generateInvoiceModal" title="Build the bill from the patient's chart">
                            <i class="fa-solid fa-wand-magic-sparkles"></i>
                            Generate Bill
                        </button>
                    @endcanEdit
                </div>
            </div>

            <div id="invoiceTableWrap">
                @include('pages.billing.partials.invoice-table', ['selectedInvoiceId' => $selectedInvoiceId])
            </div>

        </div>

        @include('pages.billing.partials.invoice-summary-panel', ['invoice' => $selectedInvoice])

    </div>

    @include('pages.billing.partials.running-bill-table', ['runningBills' => $runningBills ?? [], 'runningAsOf' => $runningAsOf ?? now()])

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
    <script src="{{ vasset('assets/js/billing.js') }}"></script>
    <script>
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

            // If validation failed, reopen the relevant modal.
            // Only the payment modal is reachable from this page now that invoice
            // creation goes through the chart-derived draft action, whose errors
            // surface on the draft itself.
            @if ($errors->any() && ($errors->has('payment_method') || $errors->has('amount_paid')))
                var m2 = document.getElementById('receivePaymentModal');
                if (m2 && window.bootstrap) new bootstrap.Modal(m2).show();
            @endif
        });
    </script>
@endpush
