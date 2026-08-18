@extends('layouts.app')

@section('title', 'Approved Claims')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/approved-claims.css') }}">
@endpush

@section('content')

    @php
        $paymentClass = static function ($status) {
            return match ($status) {
                'Paid' => 'paid',
                'Partially Paid' => 'partial',
                'For Payment' => 'for-payment',
                default => 'for-payment',
            };
        };
    @endphp

    <div class="apc-header-row">
        <div>
            <div class="apc-title-row">
                <h1 class="apc-title">Approved Claims</h1>
                <span class="apc-action-badge"><i class="fa-solid fa-satellite-dish"></i> Real-time Data</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Insurance Claims</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Approved Claims</span>
            </p>
        </div>

        <div class="apc-header-actions">
            <button class="btn-apc-outline"><i class="fa-regular fa-calendar-check"></i> Schedule Report</button>
            <button class="btn-apc-primary">
                <i class="fa-solid fa-download"></i>
                Export Report
                <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
            </button>
        </div>
    </div>

    <p class="apc-subtitle">Claims that have been reviewed and approved for payment.</p>

    <div class="apc-kpi-strip">

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon violet"><i class="fa-regular fa-file-lines"></i></div>
            <p class="apc-kpi-label">Total Approved Claims</p>
            <h3 class="apc-kpi-value">{{ number_format($stats['total_approved']) }}</h3>
            <div class="apc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 18.7% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkTotalApproved"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon blue"><i class="fa-regular fa-file-lines"></i></div>
            <p class="apc-kpi-label">Total Amount Approved</p>
            <h3 class="apc-kpi-value">&#8369;{{ number_format($stats['amount_approved'], 2) }}</h3>
            <div class="apc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 16.9% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkAmountApproved"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon orange"><i class="fa-solid fa-calculator"></i></div>
            <p class="apc-kpi-label">Average Claim Amount</p>
            <h3 class="apc-kpi-value">&#8369;{{ number_format($stats['avg_claim'], 2) }}</h3>
            <div class="apc-kpi-trend orange"><i class="fa-solid fa-arrow-up"></i> 4.3% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkAvgClaim"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon purple"><i class="fa-regular fa-circle-check"></i></div>
            <p class="apc-kpi-label">Approval Rate</p>
            <h3 class="apc-kpi-value">{{ $stats['approval_rate'] }}%</h3>
            <div class="apc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 8.7% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkApprovalRate"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon teal"><i class="fa-solid fa-sack-dollar"></i></div>
            <p class="apc-kpi-label">Paid Amount (Settled)</p>
            <h3 class="apc-kpi-value">&#8369;{{ number_format($stats['paid_amount'], 2) }}</h3>
            <div class="apc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 19.5% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkPaidAmount"></canvas></div>
        </div>

        <div class="apc-kpi-card">
            <div class="apc-kpi-icon orange"><i class="fa-regular fa-file-lines"></i></div>
            <p class="apc-kpi-label">Outstanding (For Payment)</p>
            <h3 class="apc-kpi-value">&#8369;{{ number_format($stats['outstanding'], 2) }}</h3>
            <div class="apc-kpi-trend danger"><i class="fa-solid fa-arrow-down"></i> 3.2% <span>from last month</span></div>
            <div class="apc-kpi-spark"><canvas id="sparkOutstanding"></canvas></div>
        </div>

    </div>

    <div class="apc-filters">

        <div class="apc-filters-grid">

            <div class="apc-field">
                <label>Search Claim</label>
                <div class="apc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search claim no., patient, policy no...">
                </div>
            </div>

            <div class="apc-field">
                <label>Insurance Provider</label>
                <select class="apc-select">
                    <option>All Providers</option>
                    <option>Maxicare</option>
                    <option>PhilHealth</option>
                    <option>MediCard</option>
                    <option>Intellicare</option>
                </select>
            </div>

            <div class="apc-field">
                <label>Department</label>
                <select class="apc-select">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>Surgery</option>
                    <option>Cardiology</option>
                    <option>OB-GYN</option>
                </select>
            </div>

            <div class="apc-field">
                <label>Claim Type</label>
                <select class="apc-select">
                    <option>All Claim Types</option>
                    <option>Inpatient</option>
                    <option>Outpatient</option>
                    <option>Surgery</option>
                </select>
            </div>

            <div class="apc-field">
                <label>Payment Status</label>
                <select class="apc-select">
                    <option>All Payment Status</option>
                    <option>Paid</option>
                    <option>Partially Paid</option>
                    <option>For Payment</option>
                </select>
            </div>

        </div>

        <div class="apc-filters-grid row-2">

            <div class="apc-field">
                <label>Approval Date</label>
                <button class="apc-date-btn">
                    <span>07/01/2026 &ndash; 07/11/2026</span>
                    <i class="fa-regular fa-calendar"></i>
                </button>
            </div>

            <div class="apc-field">
                <label>Date Paid</label>
                <select class="apc-select">
                    <option>All Dates</option>
                    <option>Today</option>
                    <option>This Week</option>
                    <option>This Month</option>
                </select>
            </div>

            <div class="apc-field">
                <label>Amount Range</label>
                <div class="apc-amount-range">
                    <input type="text" placeholder="Min Amount">
                    <span>&ndash;</span>
                    <input type="text" placeholder="Max Amount">
                </div>
            </div>

            <div class="apc-field"></div>

            <div class="apc-field apc-filters-actions">
                <button class="btn-apc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-apc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</button>
            </div>

        </div>

    </div>

    <div class="apc-main-grid">

        <div class="apc-table-card">

            <div class="apc-table-header">
                <h4>Approved Claims List</h4>
            </div>

            <div class="table-responsive">
                <table class="apc-table">
                    <thead>
                        <tr>
                            <th>Claim No.</th>
                            <th>Patient Name</th>
                            <th>Insurance Provider</th>
                            <th>Admission No.</th>
                            <th>Date Approved</th>
                            <th>Amount Claimed</th>
                            <th>Amount Approved</th>
                            <th>Payment Status</th>
                            <th>Date Paid</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>

                        @forelse ($claims as $claim)
                            <tr data-claim="{{ $claim->claim_no }}">
                                <td><a href="#" class="apc-claim-link">{{ $claim->claim_no }}</a></td>
                                <td>{{ $claim->patient->full_name }}</td>
                                <td>{{ $claim->insurance_provider }}</td>
                                <td>{{ $claim->admission->admission_no ?? '-' }}</td>
                                <td>{{ $claim->date_approved ? $claim->date_approved->format('M d, Y') : '-' }}</td>
                                <td>&#8369;{{ number_format($claim->amount_claimed, 2) }}</td>
                                <td>&#8369;{{ number_format($claim->amount_approved, 2) }}</td>
                                <td><span class="apc-status-pill {{ $paymentClass($claim->payment_status) }}">{{ $claim->payment_status }}</span></td>
                                <td>{{ $claim->date_paid ? $claim->date_paid->format('M d, Y') : '-' }}</td>
                                <td>
                                    <div class="apc-row-actions">
                                        <button title="View"><i class="fa-regular fa-eye"></i></button>
                                        <button title="Summary"><i class="fa-regular fa-file-lines"></i></button>
                                        <button title="More"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center">No approved claims found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="apc-table-footer">
                <span class="showing">Showing 1 to {{ $claims->count() }} of {{ number_format($stats['total_approved']) }} results</span>
                <div class="apc-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button>
                    <button>2</button>
                    <button>3</button>
                    <button>4</button>
                    <button>5</button>
                    <span class="ellipsis">&hellip;</span>
                    <button>15</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

        </div>

        <div class="apc-details-panel">

            <div class="apc-details-header">
                <h4><i class="fa-regular fa-circle-check"></i> Claim Details</h4>
                <div class="apc-details-header-actions">
                    <button class="btn-apc-icon" title="Expand"><i class="fa-solid fa-expand"></i></button>
                    <button class="btn-apc-icon" title="Close"><i class="fa-solid fa-xmark"></i></button>
                </div>
            </div>

            <div class="apc-detail-section">
                <div class="apc-claim-title-row">
                    <span class="apc-claim-no">{{ $claims->first()?->claim_no ?? 'CLM-2026-0218' }}</span>
                    <span class="apc-status-pill {{ $paymentClass($claims->first()?->payment_status ?? 'Paid') }}">{{ $claims->first()?->payment_status ?? 'Paid' }}</span>
                </div>
            </div>

            <div class="apc-detail-section">
                <h6>Documents</h6>

                <ul class="apc-doc-list">
                    <li><span>Statement of Account</span><span class="apc-doc-tag submitted">Submitted</span></li>
                    <li><span>Discharge Summary</span><span class="apc-doc-tag submitted">Submitted</span></li>
                    <li><span>Operative Report</span><span class="apc-doc-tag submitted">Submitted</span></li>
                    <li><span>PhilHealth MDR</span><span class="apc-doc-tag submitted">Submitted</span></li>
                    <li><span>Medical Abstract</span><span class="apc-doc-tag submitted">Submitted</span></li>
                </ul>

                <a href="#" class="apc-view-requirements">View All Documents &rarr;</a>
            </div>

            <div class="apc-detail-section">
                <h6>Actions</h6>

                <button class="btn-apc-primary full-width" style="justify-content:center;margin-bottom:10px;"><i class="fa-regular fa-eye"></i> View Claim Details</button>
                <button class="btn-apc-outline full-width" style="margin-bottom:10px;"><i class="fa-regular fa-file-lines"></i> Generate Claim Summary</button>
                <button class="btn-apc-outline full-width"><i class="fa-solid fa-download"></i> Download Approval Letter</button>
            </div>

        </div>

    </div>

    <div class="apc-analytics-row">

        <div class="apc-analytics-card">
            <div class="apc-analytics-header">
                <h4>Approved Claims Trend</h4>
                <select class="apc-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                </select>
            </div>

            <div class="apc-combo-chart-wrap">
                <canvas id="approvedTrendChart"></canvas>
            </div>

            <div class="apc-chart-legend">
                <span><span class="dot" style="background:var(--primary);"></span> Approved Amount</span>
                <span><span class="dot" style="background:#2563EB;"></span> Approved Claims</span>
            </div>
        </div>

        <div class="apc-analytics-card">
            <div class="apc-analytics-header">
                <h4>Top Insurance Providers</h4>
            </div>

            <div class="apc-donut-wrap">
                <canvas id="topProvidersDonut"></canvas>
                <div class="apc-donut-center">
                    <strong>&#8369;6.95M</strong>
                    <p>Total Approved</p>
                </div>
            </div>

            <ul class="apc-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>PhilHealth</span><span class="amt"><span class="pct">45.2%</span><strong>(&#8369;3.14M)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Maxicare</span><span class="amt"><span class="pct">20.6%</span><strong>(&#8369;1.43M)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>Intellicare</span><span class="amt"><span class="pct">15.3%</span><strong>(&#8369;1.06M)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--purple);"></span>MediCard</span><span class="amt"><span class="pct">9.1%</span><strong>(&#8369;632K)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--border-muted);"></span>Others</span><span class="amt"><span class="pct">9.8%</span><strong>(&#8369;681K)</strong></span></li>
            </ul>
        </div>

        <div class="apc-analytics-card">
            <div class="apc-analytics-header">
                <h4>Top Departments</h4>
            </div>

            <ul class="apc-bar-list">
                <li class="apc-bar-row"><span class="apc-bar-label">Internal Medicine</span><div class="apc-bar-track"><span class="apc-bar-fill" style="width:100%;"></span></div><span class="apc-bar-amount">&#8369;2.15M <span class="pct">(30.9%)</span></span></li>
                <li class="apc-bar-row"><span class="apc-bar-label">Surgery</span><div class="apc-bar-track"><span class="apc-bar-fill" style="width:78%;"></span></div><span class="apc-bar-amount">&#8369;1.68M <span class="pct">(24.2%)</span></span></li>
                <li class="apc-bar-row"><span class="apc-bar-label">OB-GYN</span><div class="apc-bar-track"><span class="apc-bar-fill" style="width:52%;"></span></div><span class="apc-bar-amount">&#8369;1.11M <span class="pct">(15.9%)</span></span></li>
                <li class="apc-bar-row"><span class="apc-bar-label">Cardiology</span><div class="apc-bar-track"><span class="apc-bar-fill" style="width:40%;"></span></div><span class="apc-bar-amount">&#8369;856K <span class="pct">(12.3%)</span></span></li>
                <li class="apc-bar-row"><span class="apc-bar-label">Pediatrics</span><div class="apc-bar-track"><span class="apc-bar-fill" style="width:29%;"></span></div><span class="apc-bar-amount">&#8369;618K <span class="pct">(8.9%)</span></span></li>
                <li class="apc-bar-row"><span class="apc-bar-label">Others</span><div class="apc-bar-track"><span class="apc-bar-fill" style="width:25%;"></span></div><span class="apc-bar-amount">&#8369;525K <span class="pct">(7.7%)</span></span></li>
            </ul>

            <div class="apc-total-line">
                <span>Total Approved Amount:</span>
                <strong>&#8369;{{ number_format($stats['amount_approved'], 2) }}</strong>
            </div>
        </div>

        <div class="apc-analytics-card">
            <div class="apc-analytics-header">
                <h4>Payment Status</h4>
            </div>

            <div class="apc-donut-wrap">
                <canvas id="paymentStatusDonut"></canvas>
                <div class="apc-donut-center">
                    <strong>{{ number_format($stats['total_approved']) }}</strong>
                    <p>Total Claims</p>
                </div>
            </div>

            <ul class="apc-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Paid</span><span class="amt"><strong>128 (86.5%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>Partially Paid</span><span class="amt"><strong>8 (5.4%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>For Payment</span><span class="amt"><strong>12 (8.1%)</strong></span></li>
            </ul>

            <div class="apc-total-line">
                <span>Total Approved Amount:</span>
                <strong>&#8369;{{ number_format($stats['amount_approved'], 2) }}</strong>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/approved-claims.js') }}"></script>
@endpush