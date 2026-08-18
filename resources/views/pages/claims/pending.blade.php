@extends('layouts.app')

@section('title', 'Pending Claims')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/pending-claims.css') }}">
@endpush

@section('content')

    @php
        $statusClass = static function ($status) {
            return match ($status) {
                'For Review' => 'review',
                'Awaiting Requirements' => 'awaiting',
                'Pending Authorization' => 'authorization',
                'Document Verification' => 'verification',
                default => 'review',
            };
        };
        $pendingDaysClass = static function ($days) {
            if ($days >= 8) return 'high';
            if ($days >= 4) return 'mid';
            return '';
        };
        $pcPct = static function ($n) use ($stats) {
            return $stats['total_pending'] > 0 ? round($n / $stats['total_pending'] * 100, 1) : 0;
        };
    @endphp

    <div class="pc-header-row">
        <div>
            <div class="pc-title-row">
                <h1 class="pc-title">Pending Claims</h1>
                <span class="pc-action-badge"><i class="fa-solid fa-circle-exclamation"></i> Needs Action</span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Insurance Claims</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Pending Claims</span>
            </p>
        </div>

        <div class="pc-header-actions">
            @canEdit('claims')
            <button class="btn-pc-primary"><i class="fa-solid fa-plus"></i> New Claim</button>
            @else
            <button class="btn-pc-primary" disabled title="Read-only access — your role can view claims but not file new ones"><i class="fa-solid fa-plus"></i> New Claim</button>
            @endcanEdit
            <button class="btn-pc-outline">
                <i class="fa-solid fa-file-export"></i>
                Export
                <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
            </button>
        </div>
    </div>

    <p class="pc-subtitle">Claims that are awaiting review, additional requirements, or further processing.</p>

    <div class="pc-kpi-strip">

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon violet"><i class="fa-regular fa-file-lines"></i></div>
            <p class="pc-kpi-label">Total Pending Claims</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['total_pending']) }}</h3>
            <div class="pc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 12.5% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkTotalPending"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon blue"><i class="fa-regular fa-circle-check"></i></div>
            <p class="pc-kpi-label">For Review</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['for_review']) }}</h3>
            <div class="pc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 14.2% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkForReview"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon orange"><i class="fa-solid fa-file-circle-question"></i></div>
            <p class="pc-kpi-label">Awaiting Requirements</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['awaiting']) }}</h3>
            <div class="pc-kpi-trend orange"><i class="fa-solid fa-arrow-up"></i> 8.7% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkAwaiting"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon purple"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="pc-kpi-label">Pending Authorization</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['authorization']) }}</h3>
            <div class="pc-kpi-trend down"><i class="fa-solid fa-arrow-down"></i> 5.6% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkAuthorization"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon teal"><i class="fa-regular fa-file-lines"></i></div>
            <p class="pc-kpi-label">Document Verification</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['verification']) }}</h3>
            <div class="pc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 11.1% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkVerification"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon teal"><i class="fa-solid fa-file-invoice-dollar"></i></div>
            <p class="pc-kpi-label">Total Amount (Pending)</p>
            <h3 class="pc-kpi-value">&#8369;{{ number_format($stats['amount_pending'], 2) }}</h3>
            <div class="pc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 10.4% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkAmountPending"></canvas></div>
        </div>

    </div>

    <div class="pc-filters">

        <div class="pc-filters-grid">

            <div class="pc-field">
                <label>Search Claim</label>
                <div class="pc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search claim no., patient name, policy no...">
                </div>
            </div>

            <div class="pc-field">
                <label>Insurance Provider</label>
                <select class="pc-select">
                    <option>All Providers</option>
                    <option>Maxicare</option>
                    <option>PhilHealth</option>
                    <option>MediCard</option>
                    <option>Intellicare</option>
                </select>
            </div>

            <div class="pc-field">
                <label>Department</label>
                <select class="pc-select">
                    <option>All Departments</option>
                    <option>Internal Medicine</option>
                    <option>Surgery</option>
                    <option>Cardiology</option>
                    <option>OB-GYN</option>
                </select>
            </div>

            <div class="pc-field">
                <label>Claim Type</label>
                <select class="pc-select">
                    <option>All Claim Types</option>
                    <option>Inpatient</option>
                    <option>Outpatient</option>
                    <option>Surgery</option>
                </select>
            </div>

            <div class="pc-field">
                <label>Status</label>
                <select class="pc-select">
                    <option>All Pending Status</option>
                    <option>For Review</option>
                    <option>Awaiting Requirements</option>
                    <option>Pending Authorization</option>
                    <option>Document Verification</option>
                </select>
            </div>

        </div>

        <div class="pc-filters-grid row-2">

            <div class="pc-field">
                <label>Admission Date</label>
                <button class="pc-date-btn">
                    <span>07/01/2026 &ndash; 07/11/2026</span>
                    <i class="fa-regular fa-calendar"></i>
                </button>
            </div>

            <div class="pc-field">
                <label>Date Filed</label>
                <select class="pc-select">
                    <option>All Dates</option>
                    <option>Today</option>
                    <option>This Week</option>
                    <option>This Month</option>
                </select>
            </div>

            <div class="pc-field">
                <label>Amount Range</label>
                <div class="pc-amount-range">
                    <input type="text" placeholder="Min Amount">
                    <span>&ndash;</span>
                    <input type="text" placeholder="Max Amount">
                </div>
            </div>

            <div class="pc-field"></div>

            <div class="pc-field pc-filters-actions">
                <button class="btn-pc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-pc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</button>
            </div>

        </div>

    </div>

    <div class="pc-main-grid">

        <div class="pc-table-card">

            <div class="pc-table-header">
                <h4>Pending Claims List</h4>
            </div>

            <div class="table-responsive">
                <table class="pc-table">
                    <thead>
                        <tr>
                            <th>Claim No.</th>
                            <th>Patient Name</th>
                            <th>Insurance Provider</th>
                            <th>Admission No.</th>
                            <th>Date Filed</th>
                            <th>Claim Type</th>
                            <th>Amount Claimed</th>
                            <th>Status</th>
                            <th>Days Pending</th>
                            <th>Next Action</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>

                        @forelse ($claims as $claim)
                            <tr data-claim="{{ $claim->claim_no }}">
                                <td><a href="#" class="pc-claim-link">{{ $claim->claim_no }}</a></td>
                                <td>{{ $claim->patient->full_name }}</td>
                                <td>{{ $claim->insurance_provider }}</td>
                                <td>{{ $claim->admission->admission_no ?? '-' }}</td>
                                <td>{{ $claim->date_filed->format('M d, Y') }}</td>
                                <td>{{ $claim->claim_type }}</td>
                                <td>&#8369;{{ number_format($claim->amount_claimed, 2) }}</td>
                                <td><span class="pc-status-pill {{ $statusClass($claim->status) }}">{{ $claim->status }}</span></td>
                                <td><span class="pc-days-pending {{ $pendingDaysClass($claim->days_pending) }}">{{ $claim->days_pending }} days</span></td>
                                <td>{{ $claim->next_action }}</td>
                                <td>
                                    <div class="pc-row-actions">
                                        <button title="View"><i class="fa-regular fa-eye"></i></button>
                                        <button title="Edit"><i class="fa-regular fa-file-lines"></i></button>
                                        <button title="More"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center">No pending claims found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="pc-table-footer">
                <span class="showing">Showing 1 to {{ $claims->count() }} of {{ number_format($stats['total_pending']) }} results</span>
                <div class="pc-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button>
                    <button>2</button>
                    <button>3</button>
                    <button>4</button>
                    <button>5</button>
                    <span class="ellipsis">&hellip;</span>
                    <button>8</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

        </div>

        <div class="pc-details-panel">

            <div class="pc-details-header">
                <h4><i class="fa-solid fa-circle-info"></i> Claim Details</h4>
                <div class="pc-details-header-actions">
                    <button class="btn-pc-icon" title="Expand"><i class="fa-solid fa-expand"></i></button>
                    <button class="btn-pc-icon" title="Close"><i class="fa-solid fa-xmark"></i></button>
                </div>
            </div>

            <div class="pc-detail-section">
                <div class="pc-claim-title-row">
                    <span class="pc-claim-no">{{ $claims->first()?->claim_no ?? 'CLM-2026-0253' }}</span>
                    <span class="pc-status-pill awaiting">{{ $claims->first()?->status ?? 'Awaiting Requirements' }}</span>
                </div>
            </div>

            <div class="pc-detail-section">
                <h6>Missing / Required Documents</h6>

                <ul class="pc-doc-list">
                    <li><span>Statement of Account</span><span class="pc-doc-tag missing">Missing</span></li>
                    <li><span>Discharge Summary</span><span class="pc-doc-tag missing">Missing</span></li>
                    <li><span>Operative Report</span><span class="pc-doc-tag missing">Missing</span></li>
                    <li><span>PhilHealth MDR</span><span class="pc-doc-tag submitted">Submitted</span></li>
                    <li><span>Medical Abstract</span><span class="pc-doc-tag submitted">Submitted</span></li>
                </ul>

                <a href="#" class="pc-view-requirements">View All Requirements &rarr;</a>
            </div>

            <div class="pc-detail-section">
                <h6>Next Action</h6>
                <div class="pc-next-action-box">
                    Please submit the required documents to proceed with claim processing.
                </div>

                <button class="btn-pc-upload"><i class="fa-solid fa-upload"></i> Upload Documents</button>
                <button class="btn-pc-outline full-width"><i class="fa-regular fa-eye"></i> View Claim</button>
            </div>

        </div>

    </div>

    <div class="pc-analytics-row">

        <div class="pc-analytics-card">
            <div class="pc-analytics-header">
                <h4>Pending Claims by Status</h4>
            </div>

            <div class="pc-donut-wrap">
                <canvas id="claimsByStatusDonut"></canvas>
            </div>

            <ul class="pc-donut-legend">
                <li>
                    <span class="lbl"><span class="swatch" style="background:var(--info);"></span> For Review</span>
                    <span><span class="count">{{ number_format($stats['for_review']) }}</span><strong>({{ $pcPct($stats['for_review']) }}%)</strong></span>
                </li>
                <li>
                    <span class="lbl"><span class="swatch" style="background:var(--warning-dark);"></span> Awaiting Requirements</span>
                    <span><span class="count">{{ number_format($stats['awaiting']) }}</span><strong>({{ $pcPct($stats['awaiting']) }}%)</strong></span>
                </li>
                <li>
                    <span class="lbl"><span class="swatch" style="background:var(--purple);"></span> Pending Authorization</span>
                    <span><span class="count">{{ number_format($stats['authorization']) }}</span><strong>({{ $pcPct($stats['authorization']) }}%)</strong></span>
                </li>
                <li>
                    <span class="lbl"><span class="swatch" style="background:var(--teal);"></span> Document Verification</span>
                    <span><span class="count">{{ number_format($stats['verification']) }}</span><strong>({{ $pcPct($stats['verification']) }}%)</strong></span>
                </li>
                <li class="total">
                    <span class="lbl"><span class="swatch" style="background:var(--border-muted);"></span> Total</span>
                    <span><strong>{{ number_format($stats['total_pending']) }} (100%)</strong></span>
                </li>
            </ul>
        </div>

        <div class="pc-analytics-card">
            <div class="pc-analytics-header">
                <h4>Aging of Pending Claims</h4>
            </div>

            <ul class="pc-bar-list">

                <li class="pc-bar-row">
                    <span class="pc-bar-label">0 - 7 Days</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:100%;"></span></div>
                    <span class="pc-bar-amount">30 <span class="pct">(48.4%)</span></span>
                </li>

                <li class="pc-bar-row">
                    <span class="pc-bar-label">8 - 15 Days</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:53%;"></span></div>
                    <span class="pc-bar-amount">16 <span class="pct">(25.8%)</span></span>
                </li>

                <li class="pc-bar-row">
                    <span class="pc-bar-label">16 - 30 Days</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:33%;"></span></div>
                    <span class="pc-bar-amount">10 <span class="pct">(16.1%)</span></span>
                </li>

                <li class="pc-bar-row">
                    <span class="pc-bar-label">31 - 60 Days</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:13%;"></span></div>
                    <span class="pc-bar-amount">4 <span class="pct">(6.5%)</span></span>
                </li>

                <li class="pc-bar-row">
                    <span class="pc-bar-label">Over 60 Days</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill danger" style="width:7%;"></span></div>
                    <span class="pc-bar-amount">2 <span class="pct">(3.2%)</span></span>
                </li>

            </ul>

            <div class="pc-bar-footer">
                <span>Average Days Pending:</span>
                <strong>12.6 days</strong>
            </div>
        </div>

        <div class="pc-analytics-card">
            <div class="pc-analytics-header">
                <h4>Pending Amount by Insurance Provider</h4>
            </div>

            <ul class="pc-bar-list">

                <li class="pc-bar-row">
                    <span class="pc-bar-label">PhilHealth</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:100%;"></span></div>
                    <span class="pc-bar-amount">&#8369;342,330.00 <span class="pct">(30.4%)</span></span>
                </li>

                <li class="pc-bar-row">
                    <span class="pc-bar-label">Maxicare</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:69%;"></span></div>
                    <span class="pc-bar-amount">&#8369;236,450.00 <span class="pct">(21.0%)</span></span>
                </li>

                <li class="pc-bar-row">
                    <span class="pc-bar-label">Intellicare</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:53%;"></span></div>
                    <span class="pc-bar-amount">&#8369;181,270.00 <span class="pct">(16.1%)</span></span>
                </li>

                <li class="pc-bar-row">
                    <span class="pc-bar-label">MediCard</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:33%;"></span></div>
                    <span class="pc-bar-amount">&#8369;112,750.00 <span class="pct">(10.0%)</span></span>
                </li>

                <li class="pc-bar-row">
                    <span class="pc-bar-label">Others</span>
                    <div class="pc-bar-track"><span class="pc-bar-fill" style="width:74%;"></span></div>
                    <span class="pc-bar-amount">&#8369;252,820.00 <span class="pct">(22.4%)</span></span>
                </li>

            </ul>

            <div class="pc-bar-footer">
                <span>Total Pending Amount:</span>
                <strong>&#8369;{{ number_format($stats['amount_pending'], 2) }}</strong>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/pending-claims.js') }}"></script>
@endpush