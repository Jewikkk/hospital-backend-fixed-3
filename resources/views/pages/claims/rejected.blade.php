@extends('layouts.app')

@section('title', 'Rejected Claims')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/rejected-claims.css') }}">
@endpush

@section('content')

    @php
        $appealClass = static function ($status) {
            return match ($status) {
                'Eligible' => 'eligible',
                default => 'not-eligible',
            };
        };
        $reasonClass = static function ($reason) {
            return match ($reason) {
                'Missing Documents' => 'missing-docs',
                'Coding Error' => 'coding-error',
                'Invalid Coverage' => 'invalid-coverage',
                'Duplicate Claim' => 'duplicate',
                'Expired Policy' => 'expired-policy',
                default => 'missing-docs',
            };
        };
    @endphp

    <div class="rjc-header-row">
        <div>
            <div class="rjc-title-row">
                <h1 class="rjc-title">Rejected Claims</h1>
                <span class="rjc-action-badge"><i class="fa-solid fa-circle-exclamation"></i> Needs Attention</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Insurance Claims</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Rejected Claims</span>
            </p>
        </div>

        <div class="rjc-header-actions">
            <button class="btn-rjc-outline"><i class="fa-regular fa-calendar-check"></i> Schedule Report</button>
            <button class="btn-rjc-outline"><i class="fa-regular fa-file-lines"></i> Generate Appeal Report</button>
            <button class="btn-rjc-primary">
                <i class="fa-solid fa-download"></i>
                Export Report
                <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
            </button>
        </div>
    </div>

    <p class="rjc-subtitle">Claims that were denied, returned, or rejected by insurance providers requiring correction or appeal.</p>

    <div class="rjc-kpi-strip">

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon pink"><i class="fa-regular fa-file-lines"></i></div>
            <p class="rjc-kpi-label">Total Rejected Claims</p>
            <h3 class="rjc-kpi-value">{{ number_format($stats['total_rejected']) }}</h3>
            <div class="rjc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 16.7% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkTotalRejected"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon orange"><i class="fa-regular fa-file-lines"></i></div>
            <p class="rjc-kpi-label">Rejected Amount</p>
            <h3 class="rjc-kpi-value">&#8369;{{ number_format($stats['rejected_amount'], 2) }}</h3>
            <div class="rjc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 11.4% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkRejectedAmount"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon teal"><i class="fa-solid fa-scale-balanced"></i></div>
            <p class="rjc-kpi-label">Appeal Eligible</p>
            <h3 class="rjc-kpi-value">{{ number_format($stats['appeal_eligible']) }}</h3>
            <div class="rjc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 20.0% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkAppealEligible"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon violet"><i class="fa-solid fa-rotate-left"></i></div>
            <p class="rjc-kpi-label">Returned for Correction</p>
            <h3 class="rjc-kpi-value">{{ number_format($stats['returned']) }}</h3>
            <div class="rjc-kpi-trend orange"><i class="fa-solid fa-arrow-up"></i> 7.7% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkReturned"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon blue"><i class="fa-regular fa-clock"></i></div>
            <p class="rjc-kpi-label">Average Processing Time</p>
            <h3 class="rjc-kpi-value">{{ $stats['processing_time'] }} days</h3>
            <div class="rjc-kpi-trend orange"><i class="fa-solid fa-arrow-up"></i> 1.2 days <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkProcessingTime"></canvas></div>
        </div>

        <div class="rjc-kpi-card">
            <div class="rjc-kpi-icon orange"><i class="fa-solid fa-arrow-trend-up"></i></div>
            <p class="rjc-kpi-label">Rejection Rate</p>
            <h3 class="rjc-kpi-value">{{ $stats['rejection_rate'] }}%</h3>
            <div class="rjc-kpi-trend orange"><i class="fa-solid fa-arrow-up"></i> 2.3% <span>from last month</span></div>
            <div class="rjc-kpi-spark"><canvas id="sparkRejectionRate"></canvas></div>
        </div>

    </div>

    <div class="rjc-filters">

        <div class="rjc-filters-grid">

            <div class="rjc-field">
                <label>Search Claim</label>
                <div class="rjc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search claim no., patient name...">
                </div>
            </div>

            <div class="rjc-field">
                <label>Insurance Provider</label>
                <select class="rjc-select">
                    <option>All Providers</option>
                    <option>Maxicare</option>
                    <option>PhilHealth</option>
                    <option>MediCard</option>
                    <option>Intellicare</option>
                </select>
            </div>

            <div class="rjc-field">
                <label>Department</label>
                <select class="rjc-select">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>Surgery</option>
                    <option>Cardiology</option>
                    <option>OB-GYN</option>
                </select>
            </div>

            <div class="rjc-field">
                <label>Claim Type</label>
                <select class="rjc-select">
                    <option>All Claim Types</option>
                    <option>Inpatient</option>
                    <option>Outpatient</option>
                    <option>Surgery</option>
                </select>
            </div>

            <div class="rjc-field">
                <label>Rejection Reason</label>
                <select class="rjc-select">
                    <option>All Reasons</option>
                    <option>Missing Documents</option>
                    <option>Coding Error</option>
                    <option>Invalid Coverage</option>
                    <option>Duplicate Claim</option>
                    <option>Expired Policy</option>
                </select>
            </div>

        </div>

        <div class="rjc-filters-grid row-2">

            <div class="rjc-field">
                <label>Date Range</label>
                <button class="rjc-date-btn">
                    <span>07/01/2026 &ndash; 07/11/2026</span>
                    <i class="fa-regular fa-calendar"></i>
                </button>
            </div>

            <div class="rjc-field">
                <label>Reviewer</label>
                <select class="rjc-select">
                    <option>All Reviewers</option>
                    <option>Dr. Allen Reyes</option>
                    <option>Jane Smith</option>
                </select>
            </div>

            <div class="rjc-field">
                <label>Status</label>
                <select class="rjc-select">
                    <option>All Appeal Statuses</option>
                    <option>Eligible</option>
                    <option>Not Eligible</option>
                </select>
            </div>

            <div class="rjc-field"></div>

            <div class="rjc-field rjc-filters-actions">
                <button class="btn-rjc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-rjc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</button>
            </div>

        </div>

    </div>

    <div class="rjc-main-grid">

        <div class="rjc-table-card">

            <div class="rjc-table-header">
                <h4>Rejected Claims List</h4>
            </div>

            <div class="table-responsive">
                <table class="rjc-table">
                    <thead>
                        <tr>
                            <th>Claim No.</th>
                            <th>Patient Name</th>
                            <th>Insurance Provider</th>
                            <th>Admission No.</th>
                            <th>Claim Amount</th>
                            <th>Rejected Amount</th>
                            <th>Reason</th>
                            <th>Rejected Date</th>
                            <th>Reviewer</th>
                            <th>Appeal Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>

                        @forelse ($claims as $claim)
                            <tr data-claim="{{ $claim->claim_no }}">
                                <td><a href="#" class="rjc-claim-link">{{ $claim->claim_no }}</a></td>
                                <td>{{ $claim->patient->full_name }}</td>
                                <td>{{ $claim->insurance_provider }}</td>
                                <td>{{ $claim->admission->admission_no ?? '-' }}</td>
                                <td>&#8369;{{ number_format($claim->amount_claimed, 2) }}</td>
                                <td>&#8369;{{ number_format($claim->amount_rejected, 2) }}</td>
                                <td><span class="rjc-reason-pill {{ $reasonClass($claim->rejection_reason) }}">{{ $claim->rejection_reason }}</span></td>
                                <td>{{ $claim->date_filed ? $claim->date_filed->format('M d, Y') : '-' }}</td>
                                <td>{{ $claim->reviewer }}</td>
                                <td><span class="rjc-appeal-pill {{ $appealClass($claim->appeal_status) }}">{{ $claim->appeal_status }}</span></td>
                                <td>
                                    <div class="rjc-row-actions">
                                        <button title="View"><i class="fa-regular fa-eye"></i></button>
                                        <button title="More"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center">No rejected claims found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="rjc-table-footer">
                <span class="showing">Showing 1 to {{ $claims->count() }} of {{ number_format($stats['total_rejected']) }} results</span>
                <div class="rjc-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button>
                    <button>2</button>
                    <button>3</button>
                    <button>4</button>
                    <span class="ellipsis">&hellip;</span>
                    <button>4</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

        </div>

        <div class="rjc-details-panel">

            <div class="rjc-details-header">
                <h4><i class="fa-regular fa-circle-xmark"></i> Rejected Claim Details</h4>
                <button class="btn-rjc-icon" title="Close"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <div class="rjc-detail-section">
                <div class="rjc-claim-title-row">
                    <span class="rjc-claim-no">{{ $claims->first()?->claim_no ?? 'CLM-2026-0246' }}</span>
                    <span class="rjc-status-pill rejected">Rejected</span>
                </div>
            </div>

            <div class="rjc-detail-section">
                <h6>Reason for Rejection</h6>
                <span class="rjc-reason-pill {{ $reasonClass($claims->first()?->rejection_reason ?? 'Missing Documents') }}">{{ $claims->first()?->rejection_reason ?? 'Missing Documents' }}</span>
            </div>

            <div class="rjc-detail-section">
                <h6>Missing / Required Documents</h6>

                <ul class="rjc-doc-list">
                    <li><span>Statement of Account</span><span class="rjc-doc-tag missing">Missing</span></li>
                    <li><span>Discharge Summary</span><span class="rjc-doc-tag missing">Missing</span></li>
                    <li><span>PhilHealth MDR</span><span class="rjc-doc-tag missing">Missing</span></li>
                    <li><span>Medical Abstract</span><span class="rjc-doc-tag missing">Missing</span></li>
                    <li><span>Physician Signature</span><span class="rjc-doc-tag missing">Missing</span></li>
                </ul>
            </div>

            <div class="rjc-detail-section">
                <h6>Rejection Notes</h6>
                <div class="rjc-notes-box">
                    Claim rejected due to incomplete supporting documents. Please submit the missing documents to proceed with appeal.
                </div>
            </div>

            <div class="rjc-detail-section">
                <button class="btn-rjc-submit-appeal"><i class="fa-solid fa-scale-balanced"></i> Submit Appeal</button>
                <button class="btn-rjc-outline full-width" style="margin-bottom:10px;"><i class="fa-solid fa-upload"></i> Upload Missing Documents</button>
                <button class="btn-rjc-outline full-width"><i class="fa-regular fa-eye"></i> View Full Claim</button>
            </div>

        </div>

    </div>

    <div class="rjc-analytics-row">

        <div class="rjc-analytics-card">
            <div class="rjc-analytics-header">
                <h4>Rejection Trend</h4>
                <select class="rjc-period-select">
                    <option>This Month</option>
                    <option>Last Month</option>
                </select>
            </div>

            <div class="rjc-line-chart-wrap">
                <canvas id="rejectionTrendChart"></canvas>
            </div>

            <div class="rjc-total-line">
                <span>Total Rejected Amount:</span>
                <strong>&#8369;{{ number_format($stats['rejected_amount'], 2) }}</strong>
            </div>
        </div>

        <div class="rjc-analytics-card">
            <div class="rjc-analytics-header">
                <h4>Top Rejection Reasons</h4>
                <select class="rjc-period-select">
                    <option>This Month</option>
                </select>
            </div>

            <ul class="rjc-bar-list">
                <li class="rjc-bar-row"><span class="rjc-bar-label">Missing Documents</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:100%;"></span></div><span class="rjc-bar-amount">12 <span class="pct">(40.0%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Coding Error</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:58%;"></span></div><span class="rjc-bar-amount">7 <span class="pct">(23.3%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Invalid Coverage</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:42%;"></span></div><span class="rjc-bar-amount">5 <span class="pct">(16.7%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Duplicate Claim</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:25%;"></span></div><span class="rjc-bar-amount">3 <span class="pct">(10.0%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Expired Policy</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:17%;"></span></div><span class="rjc-bar-amount">2 <span class="pct">(6.7%)</span></span></li>
                <li class="rjc-bar-row"><span class="rjc-bar-label">Others</span><div class="rjc-bar-track"><span class="rjc-bar-fill danger" style="width:8%;"></span></div><span class="rjc-bar-amount">1 <span class="pct">(3.3%)</span></span></li>
            </ul>

            <div class="rjc-total-line">
                <span>Total Rejected Claims:</span>
                <strong>{{ number_format($stats['total_rejected']) }}</strong>
            </div>
        </div>

        <div class="rjc-analytics-card">
            <div class="rjc-analytics-header">
                <h4>Insurance Providers with Most Rejections</h4>
            </div>

            <div class="rjc-donut-wrap">
                <canvas id="providersMostRejectionsDonut"></canvas>
                <div class="rjc-donut-center">
                    <strong>{{ number_format($stats['total_rejected']) }}</strong>
                    <p>Total Rejected</p>
                </div>
            </div>

            <ul class="rjc-mini-legend">
                <li><span class="lbl"><span class="dot" style="background:var(--danger-red);"></span>Maxicare</span><span class="amt"><strong>10 (33.3%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--warning-dark);"></span>PhilHealth</span><span class="amt"><strong>8 (26.7%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--purple);"></span>Intellicare</span><span class="amt"><strong>6 (20.0%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>MediCard</span><span class="amt"><strong>3 (10.0%)</strong></span></li>
                <li><span class="lbl"><span class="dot" style="background:var(--border-muted);"></span>Others</span><span class="amt"><strong>3 (10.0%)</strong></span></li>
            </ul>
        </div>

        <div class="rjc-analytics-card">
            <div class="rjc-analytics-header">
                <h4>Department Rejection Rate</h4>
                <select class="rjc-period-select">
                    <option>This Month</option>
                </select>
            </div>

            <div class="rjc-bar-chart-wrap">
                <canvas id="departmentRejectionBarChart"></canvas>
            </div>

            <div class="rjc-total-line">
                <span>Average Rejection Rate:</span>
                <strong>{{ $stats['rejection_rate'] }}%</strong>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/rejected-claims.js') }}"></script>
@endpush