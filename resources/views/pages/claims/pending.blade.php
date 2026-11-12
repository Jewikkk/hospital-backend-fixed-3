@extends('layouts.app')

@section('title', 'Pending Claims')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/pending-claims.css') }}">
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

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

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
                <button class="btn-pc-primary" data-bs-toggle="modal" data-bs-target="#fileClaimModal">
                    <i class="fa-solid fa-plus"></i> File New Claim
                </button>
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
            @php $d = $deltas['total_pending'] ?? 0; @endphp
            <div class="pc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkTotalPending"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon blue"><i class="fa-regular fa-circle-check"></i></div>
            <p class="pc-kpi-label">For Review</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['for_review']) }}</h3>
            @php $d = $deltas['for_review'] ?? 0; @endphp
            <div class="pc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkForReview"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon orange"><i class="fa-solid fa-file-circle-question"></i></div>
            <p class="pc-kpi-label">Awaiting Requirements</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['awaiting']) }}</h3>
            @php $d = $deltas['awaiting'] ?? 0; @endphp
            <div class="pc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkAwaiting"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon purple"><i class="fa-solid fa-shield-halved"></i></div>
            <p class="pc-kpi-label">Pending Authorization</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['authorization']) }}</h3>
            @php $d = $deltas['authorization'] ?? 0; @endphp
            <div class="pc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkAuthorization"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon teal"><i class="fa-regular fa-file-lines"></i></div>
            <p class="pc-kpi-label">Document Verification</p>
            <h3 class="pc-kpi-value">{{ number_format($stats['verification']) }}</h3>
            @php $d = $deltas['verification'] ?? 0; @endphp
            <div class="pc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkVerification"></canvas></div>
        </div>

        <div class="pc-kpi-card">
            <div class="pc-kpi-icon teal"><i class="fa-solid fa-file-invoice-dollar"></i></div>
            <p class="pc-kpi-label">Total Amount (Pending)</p>
            <h3 class="pc-kpi-value">&#8369;{{ number_format($stats['amount_pending'], 2) }}</h3>
            @php $d = $deltas['amount_pending'] ?? 0; @endphp
            <div class="pc-kpi-trend {{ $d >= 0 ? 'up' : 'down' }}"><i class="fa-solid fa-arrow-{{ $d >= 0 ? 'up' : 'down' }}"></i> {{ abs($d) }}% <span>from last month</span></div>
            <div class="pc-kpi-spark"><canvas id="sparkAmountPending"></canvas></div>
        </div>

    </div>

    <form class="pc-filters" method="GET" action="{{ route('claims.pending') }}" id="pendingClaimsFilters">

        <div class="pc-filters-grid">

            <div class="pc-field">
                <label>Search Claim</label>
                <div class="pc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" placeholder="Search claim no., patient name, policy no..." value="{{ request('search') }}">
                </div>
            </div>

            <div class="pc-field">
                <label>Insurance Provider</label>
                <select class="pc-select" name="provider">
                    <option value="">All Providers</option>
                    @foreach ($providers as $providerOption)
                        @if ($providerOption)
                            <option value="{{ $providerOption }}" {{ request('provider') === $providerOption ? 'selected' : '' }}>{{ $providerOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="pc-field">
                <label>Department</label>
                <select class="pc-select" name="department">
                    <option value="">All Departments</option>
                    @foreach ($departments as $departmentOption)
                        @if ($departmentOption)
                            <option value="{{ $departmentOption }}" {{ request('department') === $departmentOption ? 'selected' : '' }}>{{ $departmentOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="pc-field">
                <label>Claim Type</label>
                <select class="pc-select" name="claim_type">
                    <option value="">All Claim Types</option>
                    @foreach ($claimTypes as $typeOption)
                        @if ($typeOption)
                            <option value="{{ $typeOption }}" {{ request('claim_type') === $typeOption ? 'selected' : '' }}>{{ $typeOption }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="pc-field">
                <label>Status</label>
                <select class="pc-select" name="status">
                    <option value="">All Pending Status</option>
                    @foreach (['Pending', 'For Review', 'Awaiting Requirements', 'Pending Authorization', 'Document Verification'] as $statusOption)
                        <option value="{{ $statusOption }}" {{ request('status') === $statusOption ? 'selected' : '' }}>{{ $statusOption }}</option>
                    @endforeach
                </select>
            </div>

        </div>

        <div class="pc-filters-grid row-2">

            <div class="pc-field">
                <label>Date Filed</label>
                <div class="pc-amount-range">
                    <input type="date" name="date_from" value="{{ request('date_from') }}" title="From date">
                    <span>&ndash;</span>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" title="To date">
                </div>
            </div>

            <div class="pc-field">
                <label>Amount Range</label>
                <div class="pc-amount-range">
                    <input type="number" step="0.01" min="0" name="min_amount" placeholder="Min Amount" value="{{ request('min_amount') }}">
                    <span>&ndash;</span>
                    <input type="number" step="0.01" min="0" name="max_amount" placeholder="Max Amount" value="{{ request('max_amount') }}">
                </div>
            </div>

            <div class="pc-field"></div>

            <div class="pc-field"></div>

            <div class="pc-field pc-filters-actions">
                <button type="submit" class="btn-pc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <a href="{{ route('claims.pending') }}" class="btn-pc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</a>
            </div>

        </div>

    </form>

    <div class="pc-main-grid">

        <div class="pc-table-card">

            <div class="pc-table-header">
                <h4>Pending Claims List</h4>
            </div>

            <div id="claimsTableWrap">
                @include('pages.claims.partials.pending-claims-table')
            </div>

        </div>

        <div class="pc-details-panel">

            <div class="pc-details-header">
                <h4><i class="fa-solid fa-circle-info"></i> Claim Details</h4>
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
                    @if ($pendingDocs['total'] === 0)
                        <li><span>No claims in this list yet.</span></li>
                    @else
                        <li><span>Claims in this list</span><span class="pc-doc-tag submitted">{{ number_format($pendingDocs['total']) }}</span></li>
                        <li><span>Documents verified</span><span class="pc-doc-tag submitted">{{ number_format($pendingDocs['verified_documents']) }}</span></li>
                        <li><span>Claims still waiting on a document</span><span class="pc-doc-tag missing">{{ number_format($pendingDocs['with_unverified']) }}</span></li>
                    @endif
                </ul>

                <a href="{{ route('claims.documents') }}" class="pc-view-requirements">View All Requirements &rarr;</a>
            </div>

            <div class="pc-detail-section">
                <h6>Next Action</h6>
                <div class="pc-next-action-box">
                    Please submit the required documents to proceed with claim processing.
                </div>

                @if($claims->first())
                    <a href="{{ route('claims.show', $claims->first()) }}" class="btn-pc-outline full-width" style="justify-content:center;text-decoration:none;"><i class="fa-regular fa-eye"></i> View Claim</a>
                @else
                    <button class="btn-pc-outline full-width" disabled><i class="fa-regular fa-eye"></i> View Claim</button>
                @endif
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

            {{-- agingBuckets() always returns the five bands, so emptiness is
                 judged on the counts, not on the array. --}}
            <ul class="pc-bar-list">
                @forelse (collect($agingBuckets)->sum('count') > 0 ? $agingBuckets : [] as $bucket)
                    <li class="pc-bar-row">
                        <span class="pc-bar-label">{{ $bucket['label'] }}</span>
                        <div class="pc-bar-track"><span class="pc-bar-fill{{ $bucket['danger'] ? ' danger' : '' }}" style="width:{{ $bucket['width'] }}%;"></span></div>
                        <span class="pc-bar-amount">{{ number_format($bucket['count']) }} <span class="pct">({{ $bucket['pct'] }}%)</span></span>
                    </li>
                @empty
                    <li class="pc-bar-row"><span class="pc-bar-label">No pending claims to age.</span></li>
                @endforelse
            </ul>

            <div class="pc-bar-footer">
                <span>Average Days Pending:</span>
                <strong>{{ $avgDaysPending === null ? '—' : number_format($avgDaysPending, 1).' days' }}</strong>
            </div>
        </div>

        <div class="pc-analytics-card">
            <div class="pc-analytics-header">
                <h4>Pending Amount by Insurance Provider</h4>
            </div>

            <ul class="pc-bar-list">
                @forelse ($pendingByProvider as $row)
                    <li class="pc-bar-row">
                        <span class="pc-bar-label">{{ $row['label'] }}</span>
                        <div class="pc-bar-track"><span class="pc-bar-fill" style="width:{{ $row['width'] }}%;"></span></div>
                        <span class="pc-bar-amount">&#8369;{{ number_format($row['total'], 2) }} <span class="pct">({{ $row['pct'] }}%)</span></span>
                    </li>
                @empty
                    <li class="pc-bar-row"><span class="pc-bar-label">No pending amount to break down.</span></li>
                @endforelse
            </ul>

            <div class="pc-bar-footer">
                <span>Total Pending Amount:</span>
                <strong>&#8369;{{ number_format($stats['amount_pending'], 2) }}</strong>
            </div>
        </div>

    </div>

    @canEdit('claims')
        <!-- File New Claim Modal -->
        <div class="modal fade" id="fileClaimModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="{{ route('claims.store') }}" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">File New Claim</h5>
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
                                        <option value="{{ $admOption->id }}" data-patient="{{ $admOption->patient_id }}" @selected(old('admission_id') == $admOption->id)>{{ $admOption->admission_no }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Insurance Provider</label>
                                <select name="insurance_provider_id" class="form-select" data-claim-provider>
                                    <option value="">Use patient's coverage / system default</option>
                                    @foreach (($insuranceProviders ?? []) as $providerOption)
                                        <option value="{{ $providerOption->id }}" @selected((string) old('insurance_provider_id') === (string) $providerOption->id)>
                                            {{ $providerOption->name }} ({{ $providerOption->type }})
                                        </option>
                                    @endforeach
                                </select>
                                {{-- Backwards-compatible free-text value for API/integration callers. --}}
                                <input type="hidden" name="insurance_provider" value="{{ old('insurance_provider') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Coverage Package</label>
                                <select name="insurance_package_id" class="form-select" data-claim-package>
                                    <option value="">No package / patient's current package</option>
                                    @foreach (($insurancePackages ?? []) as $packageOption)
                                        <option value="{{ $packageOption->id }}"
                                                data-provider="{{ $packageOption->insurance_provider_id }}"
                                                @selected((string) old('insurance_package_id') === (string) $packageOption->id)>
                                            {{ $packageOption->provider?->name ?? 'Provider' }} — {{ $packageOption->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Policy / Member Number</label>
                                <input type="text" name="policy_no" class="form-control" maxlength="100"
                                       value="{{ old('policy_no') }}" placeholder="Uses the patient's policy when blank">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Primary Care Program</label>
                                <input type="text" name="primary_care_program" class="form-control" maxlength="100"
                                       value="{{ old('primary_care_program') }}" placeholder="Uses the patient's programme when blank">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Claim Type <span class="text-danger">*</span></label>
                                <select name="claim_type" class="form-select" required>
                                    @foreach (['Inpatient', 'Outpatient', 'Emergency', 'Surgery'] as $typeOption)
                                        <option value="{{ $typeOption }}" @selected(old('claim_type', 'Inpatient') === $typeOption)>{{ $typeOption }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Date Filed <span class="text-danger">*</span></label>
                                <input type="date" name="date_filed" class="form-control" value="{{ old('date_filed', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Amount Claimed (PHP) <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0.01" name="amount_claimed" id="claimAmountClaimed"
                                       class="form-control" value="{{ old('amount_claimed') }}" required>
                                {{-- Pre-filled from the finalized bill for the selected
                                     admission. amount_claimed used to be typed by hand
                                     with nothing checking it, and an over-stated figure
                                     did not fail at filing - it failed later inside
                                     approve(), because the credit cannot exceed what was
                                     billed. The server refuses it now too; this just
                                     saves retyping it. --}}
                                <div class="form-text" id="claimAmountHint">
                                    Pick a patient and admission to see what they have been
                                    billed for that stay.
                                </div>
                            </div>
                            <div class="col-12">
                                <p style="font-size:12px;color:var(--text-secondary);margin:0;">A unique claim number will be assigned automatically and the claim enters the review queue as Pending.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>File Claim</button>
                    </div>
                </form>
            </div>
        </div>
        </div>
    @endcanEdit

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>window.pendingClaimsChartData = {!! json_encode($chartData) !!};</script>
    <script src="{{ vasset('assets/js/pending-claims.js') }}"></script>
    @include('pages.claims.partials.reject-claim-modal')
    <script>
        document.querySelectorAll("[data-reject-url]").forEach(function (btn) {
            btn.addEventListener("click", function () {
                document.getElementById("rejectClaimForm").action = btn.getAttribute("data-reject-url");
                document.getElementById("rejectClaimNo").textContent = btn.getAttribute("data-claim-no");
            });
        });
        document.querySelectorAll("form[data-confirm]").forEach(function (form) {
            form.addEventListener("submit", function (e) {
                if (!window.confirm(form.getAttribute("data-confirm"))) e.preventDefault();
            });
        });

        // Suggest the claim amount from what the patient has actually been
        // billed for the selected stay, instead of asking someone to invent it.
        // Server-side refusal in storeClaim() is the real guarantee; this only
        // saves the retyping.
        (function () {
            var amount = document.getElementById("claimAmountClaimed");
            var hint = document.getElementById("claimAmountHint");
            var patient = document.getElementById("fileClaimModal").querySelector("[name='patient_id']");
            var admission = document.getElementById("fileClaimModal").querySelector("[name='admission_id']");
            var claimType = document.getElementById("fileClaimModal").querySelector("[name='claim_type']");
            var money = function (n) { return "PHP " + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
            var touched = false;

            if (!amount || !hint || !patient || !admission) return;

            amount.addEventListener("input", function () { touched = true; });

            function refresh() {
                if (!patient.value) {
                    hint.textContent = "Pick a patient and admission to see what they have been billed for that stay.";
                    return;
                }

                var url = new URL("{{ route('claims.claimable') }}", window.location.origin);
                url.searchParams.set("patient_id", patient.value);
                if (admission.value) url.searchParams.set("admission_id", admission.value);
                if (claimType && claimType.value) url.searchParams.set("claim_type", claimType.value);

                hint.textContent = "Checking the bill…";

                fetch(url, { headers: { Accept: "application/json" }, credentials: "same-origin" })
                    .then(function (r) { return r.ok ? r.json() : Promise.reject(r); })
                    .then(function (data) {
                        if (!data.has_bill) {
                            hint.textContent = "No finalized bill for that stay, so there is nothing to claim yet. Finalize the bill first.";
                            amount.removeAttribute("max");
                            return;
                        }
                        if (data.outstanding <= 0.01) {
                            hint.textContent = "Billed " + money(data.billed) + ", fully paid — nothing left to claim.";
                            amount.removeAttribute("max");
                            return;
                        }

                        // Leave a typed amount alone. Only fill a blank, and only
                        // once, so the officer's own entry is never overwritten.
                        if (!touched && !amount.value) {
                            amount.value = data.suggested.toFixed(2);
                        }
                        amount.setAttribute("max", data.suggested.toFixed(2));

                        hint.textContent = "Outstanding on this stay: " + money(data.outstanding)
                            + (data.outstanding < data.billed
                                ? " of " + money(data.billed) + " billed."
                                : " billed.")
                            + (data.coverage && data.coverage.package_id
                                ? " Package covers " + money(data.coverage.covered) + " (" + data.coverage.reason + ")."
                                : "");
                    })
                    .catch(function () {
                        hint.textContent = "Could not read the billed amount. Enter it from the invoice.";
                    });
            }

            patient.addEventListener("change", function () { touched = false; refresh(); });
            admission.addEventListener("change", refresh);
            if (claimType) claimType.addEventListener("change", refresh);
        })();

        // Filter the package list to the chosen provider. The server checks the
        // pair again; this only stops the officer choosing an impossible pair by
        // accident.
        (function () {
            var modal = document.getElementById("fileClaimModal");
            if (!modal) return;
            var provider = modal.querySelector("[data-claim-provider]");
            var packageSelect = modal.querySelector("[data-claim-package]");
            if (!provider || !packageSelect) return;
            var all = Array.prototype.slice.call(packageSelect.options);

            function sync() {
                var chosen = provider.value;
                all.forEach(function (option) {
                    if (!option.value) return;
                    var owner = option.getAttribute("data-provider");
                    var allowed = !chosen || owner === chosen;
                    option.hidden = !allowed;
                    option.disabled = !allowed;
                });
                if (packageSelect.value) {
                    var selected = packageSelect.options[packageSelect.selectedIndex];
                    if (selected && selected.disabled) packageSelect.value = "";
                }
            }

            provider.addEventListener("change", sync);
            sync();
        })();
    </script>
@endpush