@extends('layouts.app')

@section('title', 'Claim Documents')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/claim-documents.css') }}">
@endpush

@section('content')

    @php
        $statusClass = static function ($status) {
            return match ($status) {
                'Verified' => 'verified',
                'Pending' => 'pending',
                default => 'unverified',
            };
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

    <div class="cdoc-header-row">
        <div>
            <div class="cdoc-title-row">
                <h1 class="cdoc-title">Claim Documents</h1>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Insurance Claims</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Claim Documents</span>
            </p>
        </div>

        <div class="cdoc-header-actions">
            @canEdit('claims')
            <button type="button" class="btn-cdoc-primary" data-bs-toggle="modal" data-bs-target="#uploadDocumentModal">
                <i class="fa-solid fa-cloud-arrow-up"></i> Upload Document
            </button>
            @else
            <button type="button" class="btn-cdoc-primary" disabled title="Read-only access — your role can view claim documents but not upload them">
                <i class="fa-solid fa-cloud-arrow-up"></i> Upload Document
            </button>
            @endcanEdit
            <button class="btn-cdoc-outline"><i class="fa-solid fa-download"></i> Export Report</button>
        </div>
    </div>

    <p class="cdoc-subtitle">Centralized repository for all insurance claim related documents.</p>

    <div class="cdoc-kpi-strip">

        <div class="cdoc-kpi-card">
            <div class="cdoc-kpi-icon green"><i class="fa-regular fa-file-lines"></i></div>
            <p class="cdoc-kpi-label">Total Documents</p>
            <h3 class="cdoc-kpi-value">{{ number_format($stats['total_docs']) }}</h3>
            <div class="cdoc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 12.6% <span>from last month</span></div>
            <div class="cdoc-kpi-spark"><canvas id="sparkTotalDocs"></canvas></div>
        </div>

        <div class="cdoc-kpi-card">
            <div class="cdoc-kpi-icon blue"><i class="fa-solid fa-arrow-up-from-bracket"></i></div>
            <p class="cdoc-kpi-label">Uploaded This Month</p>
            <h3 class="cdoc-kpi-value">{{ number_format($stats['uploaded']) }}</h3>
            <div class="cdoc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 18.3% <span>from last month</span></div>
            <div class="cdoc-kpi-spark"><canvas id="sparkUploaded"></canvas></div>
        </div>

        <div class="cdoc-kpi-card">
            <div class="cdoc-kpi-icon violet"><i class="fa-solid fa-database"></i></div>
            <p class="cdoc-kpi-label">Total File Size</p>
            <h3 class="cdoc-kpi-value">{{ $stats['file_size'] }} GB</h3>
            <div class="cdoc-kpi-trend up"><i class="fa-solid fa-arrow-up"></i> 9.4% <span>from last month</span></div>
            <div class="cdoc-kpi-spark"><canvas id="sparkFileSize"></canvas></div>
        </div>

        <div class="cdoc-kpi-card">
            <div class="cdoc-kpi-icon orange"><i class="fa-regular fa-file-lines"></i></div>
            <p class="cdoc-kpi-label">Pending Verification</p>
            <h3 class="cdoc-kpi-value">{{ number_format($stats['pending_verify']) }}</h3>
            <div class="cdoc-kpi-trend orange"><i class="fa-solid fa-arrow-up"></i> 5.9% <span>from last month</span></div>
            <div class="cdoc-kpi-spark"><canvas id="sparkPendingVerify"></canvas></div>
        </div>

        <div class="cdoc-kpi-card">
            <div class="cdoc-kpi-icon pink"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <p class="cdoc-kpi-label">Documents Expiring Soon</p>
            <h3 class="cdoc-kpi-value">{{ number_format($stats['expiring_soon']) }}</h3>
            <div class="cdoc-kpi-trend danger"><i class="fa-solid fa-arrow-up"></i> 7.2% <span>from last month</span></div>
            <div class="cdoc-kpi-spark"><canvas id="sparkExpiringSoon"></canvas></div>
        </div>

    </div>

    <div class="cdoc-filters">

        <div class="cdoc-filters-grid">

            <div class="cdoc-field">
                <label>Search Document</label>
                <div class="cdoc-input-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Search by document name, claim no., patient name...">
                </div>
            </div>

            <div class="cdoc-field">
                <label>Document Type</label>
                <select class="cdoc-select">
                    <option>All Types</option>
                    <option>Claim Form</option>
                    <option>Medical Document</option>
                    <option>Required Document</option>
                    <option>Supporting Document</option>
                    <option>Billing Document</option>
                    <option>Insurance Document</option>
                </select>
            </div>

            <div class="cdoc-field">
                <label>Claim Status</label>
                <select class="cdoc-select">
                    <option>All Status</option>
                    <option>For Review</option>
                    <option>Approved</option>
                    <option>Rejected</option>
                </select>
            </div>

            <div class="cdoc-field">
                <label>Insurance Provider</label>
                <select class="cdoc-select">
                    <option>All Providers</option>
                    <option>PhilHealth</option>
                    <option>Maxicare</option>
                    <option>Intellicare</option>
                    <option>MediCard</option>
                </select>
            </div>

            <div class="cdoc-field">
                <label>Date Range</label>
                <button class="cdoc-date-btn" data-no-global-action>
                    <span>07/01/2026 &ndash; 07/11/2026</span>
                    <i class="fa-regular fa-calendar"></i>
                </button>
            </div>

        </div>

        <div class="cdoc-filters-grid row-2">

            <div class="cdoc-field">
                <label>Linked To</label>
                <select class="cdoc-select">
                    <option>All (Claim / Patient / Admission)</option>
                    <option>Claim</option>
                    <option>Patient</option>
                    <option>Admission</option>
                </select>
            </div>

            <div class="cdoc-field">
                <label>Uploaded By</label>
                <select class="cdoc-select">
                    <option>All Users</option>
                    <option>Maria Santos</option>
                    <option>Nurse Olivia</option>
                    <option>Billing Office</option>
                </select>
            </div>

            <div class="cdoc-field">
                <label>Verification Status</label>
                <select class="cdoc-select">
                    <option>All Status</option>
                    <option>Verified</option>
                    <option>Pending</option>
                    <option>Unverified</option>
                </select>
            </div>

            <div class="cdoc-field"></div>

            <div class="cdoc-field cdoc-filters-actions">
                <button class="btn-cdoc-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button class="btn-cdoc-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset</button>
            </div>

        </div>

    </div>

    <div class="cdoc-main-grid">

        <div class="cdoc-table-card">

            <div class="cdoc-table-header">
                <h4>Claim Documents List</h4>
            </div>

            <div class="table-responsive">
                <table class="cdoc-table">
                    <thead>
                        <tr>
                            <th>Preview</th>
                            <th>Document Name</th>
                            <th>Document Type</th>
                            <th>Linked To</th>
                            <th>Claim No.</th>
                            <th>Patient Name</th>
                            <th>Insurance Provider</th>
                            <th>Uploaded By</th>
                            <th>Date Uploaded</th>
                            <th>Status</th>
                            <th>Size</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>

                        @forelse ($documents as $document)
                            <tr>
                                <td><span class="cdoc-doc-thumb"><i class="fa-regular fa-file-pdf"></i></span></td>
                                <td><span class="cdoc-doc-name">{{ $document->document_name }}</span></td>
                                <td><span class="cdoc-type-tag">{{ $document->document_type }}</span></td>
                                <td>{{ $document->linked_to }}</td>
                                <td><a href="#" class="cdoc-claim-link">{{ $document->claim->claim_no ?? '-' }}</a></td>
                                <td>{{ $document->claim?->patient?->full_name ?? '-' }}</td>
                                <td>{{ $document->claim?->insurance_provider ?? '-' }}</td>
                                <td>{{ $document->uploaded_by }}</td>
                                <td>{{ $document->date_uploaded->format('M d, Y') }}</td>
                                <td><span class="cdoc-verify-status {{ $statusClass($document->status) }}">{{ $document->status }}</span></td>
                                <td>{{ $document->size }}</td>
                                <td>
                                    <div class="cdoc-row-actions">
                                        <button title="View"><i class="fa-regular fa-eye"></i></button>
                                        @if ($document->file_path)
                                            <a href="{{ route('claims.documents.download', $document) }}" title="Download"><i class="fa-solid fa-download"></i></a>
                                        @else
                                            <button title="No file attached" disabled><i class="fa-solid fa-download"></i></button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="text-center">No documents found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="cdoc-table-footer">
                <span class="showing">Showing 1 to {{ $documents->count() }} of {{ number_format($stats['total_docs']) }} results</span>
                <div class="cdoc-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button>
                    <button>2</button>
                    <button>3</button>
                    <button>4</button>
                    <button>5</button>
                    <span class="ellipsis">&hellip;</span>
                    <button>125</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

        </div>

        <div class="cdoc-sidebar">

            <div class="cdoc-side-card">
                <h4>Document Folders</h4>

                <ul class="cdoc-folder-list">
                    <li class="cdoc-folder-item active"><i class="fa-solid fa-folder"></i><span class="name">All Documents</span><span class="count">{{ number_format($stats['total_docs']) }}</span></li>
                    <li class="cdoc-folder-item"><i class="fa-solid fa-folder"></i><span class="name">Claim Forms</span><span class="count">245</span></li>
                    <li class="cdoc-folder-item"><i class="fa-solid fa-folder"></i><span class="name">Medical Documents</span><span class="count">358</span></li>
                    <li class="cdoc-folder-item"><i class="fa-solid fa-folder"></i><span class="name">Required Documents</span><span class="count">276</span></li>
                    <li class="cdoc-folder-item"><i class="fa-solid fa-folder"></i><span class="name">Supporting Documents</span><span class="count">164</span></li>
                    <li class="cdoc-folder-item"><i class="fa-solid fa-folder"></i><span class="name">Insurance Documents</span><span class="count">98</span></li>
                    <li class="cdoc-folder-item"><i class="fa-solid fa-folder"></i><span class="name">Billing Documents</span><span class="count">65</span></li>
                    <li class="cdoc-folder-item"><i class="fa-solid fa-folder"></i><span class="name">Authorization Documents</span><span class="count">42</span></li>
                </ul>
            </div>

            <div class="cdoc-side-card">
                <h4>Storage Overview</h4>

                <div class="cdoc-storage-donut-wrap">
                    <canvas id="storageDonut"></canvas>
                    <div class="cdoc-donut-center" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);">
                        <strong>{{ $stats['file_size'] }} GB</strong>
                        <p>of 100 GB Used</p>
                    </div>
                </div>

                <ul class="cdoc-storage-legend">
                    <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Claim Documents</span><strong>20.1 GB (43.9%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>Medical Documents</span><strong>12.4 GB (27.1%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:var(--pink);"></span>Supporting Documents</span><strong>7.6 GB (16.6%)</strong></li>
                    <li><span class="lbl"><span class="dot" style="background:var(--border-muted);"></span>Insurance Documents</span><strong>5.7 GB (12.4%)</strong></li>
                </ul>

                <div class="cdoc-storage-bar-track"><span class="cdoc-storage-bar-fill" style="width:45.8%;"></span></div>

                <div class="cdoc-storage-footer">
                    <span>54.2 GB Free</span>
                    <span>100 GB Total</span>
                </div>
            </div>

            <div class="cdoc-side-card">
                <h4>Recent Uploads</h4>

                <ul class="cdoc-upload-list">

                    @forelse ($documents->take(5) as $recentDoc)
                        <li class="cdoc-upload-item">
                            <span class="cdoc-upload-icon"><i class="fa-regular fa-file-pdf"></i></span>
                            <div class="cdoc-upload-text">
                                <h6>{{ $recentDoc->document_name }}</h6>
                                <p>{{ $recentDoc->date_uploaded->format('M d, Y') }} &bull; {{ $recentDoc->uploaded_by }} &bull; {{ $recentDoc->size }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="cdoc-upload-item">
                            <div class="cdoc-upload-text">
                                <h6>No recent uploads.</h6>
                            </div>
                        </li>
                    @endforelse

                </ul>

                <a href="#" class="cdoc-view-all-uploads">View All Uploads <i class="fa-solid fa-arrow-right"></i></a>
            </div>

        </div>

    </div>

@endsection

{{-- Upload Document modal --}}
<div class="modal fade" id="uploadDocumentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cdoc-modal-content">
            <form method="POST" action="{{ route('claims.documents.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="cdoc-modal-header">
                    <h5 class="cdoc-modal-title">Upload Claim Document</h5>
                    <button type="button" class="cdoc-modal-close" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div class="cdoc-modal-body">
                    <label class="cdoc-modal-label">Attach to Claim <span class="required">*</span></label>
                    <select name="claim_id" required class="cdoc-select cdoc-modal-field">
                        <option value="">Select claim...</option>
                        @foreach ($claims as $claimOption)
                            <option value="{{ $claimOption->id }}">{{ $claimOption->claim_no }}</option>
                        @endforeach
                    </select>

                    <label class="cdoc-modal-label">Document Type</label>
                    <select name="document_type" class="cdoc-select cdoc-modal-field">
                        @foreach ($documentTypes as $type)
                            <option value="{{ $type }}" {{ $type === 'Claim Form' ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                    </select>

                    <label class="cdoc-modal-label">Linked To</label>
                    <select name="linked_to" class="cdoc-select cdoc-modal-field">
                        @foreach (['Claim', 'Patient', 'Admission'] as $link)
                            <option value="{{ $link }}">{{ $link }}</option>
                        @endforeach
                    </select>

                    <label class="cdoc-modal-label">File <span class="required">*</span></label>
                    <div class="cdoc-modal-file-wrap">
                        <input type="file" name="document" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="cdoc-modal-file-input" id="claimDocFileInput">
                        <label for="claimDocFileInput" class="cdoc-modal-file-label">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            <span class="cdoc-modal-file-placeholder">Choose file or drag here</span>
                            <span class="cdoc-modal-file-name"></span>
                        </label>
                    </div>
                    <p class="cdoc-modal-hint">
                        Accepted: PDF, JPG, PNG, DOC, DOCX &bull; Max size 5 MB. New uploads start as <strong>Pending</strong> verification.
                    </p>
                </div>
                <div class="cdoc-modal-footer">
                    <button type="button" class="btn-cdoc-outline" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-cdoc-primary"><i class="fa-solid fa-cloud-arrow-up"></i> Upload Document</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>window.claimDocsChartData = {!! json_encode($chartData) !!};</script>
    <script src="{{ asset('assets/js/claim-documents.js') }}"></script>
    <script>
        document.querySelectorAll('#uploadDocumentModal input[type="file"]').forEach(function(input) {
            input.addEventListener('change', function() {
                var name = this.files[0] ? this.files[0].name : '';
                var label = this.closest('.cdoc-modal-file-wrap').querySelector('.cdoc-modal-file-name');
                var placeholder = this.closest('.cdoc-modal-file-wrap').querySelector('.cdoc-modal-file-placeholder');
                if (label) label.textContent = name;
                if (placeholder) placeholder.style.display = name ? 'none' : '';
            });
        });

        /* Prevent layout shift when Bootstrap modal opens.
           Bootstrap adds overflow:hidden to body which removes the
           scrollbar (~15px on Windows) and shifts all page content. */
        (function() {
            var scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
            var modal = document.getElementById('uploadDocumentModal');
            if (!modal) return;
            modal.addEventListener('show.bs.modal', function() {
                document.body.style.paddingRight = scrollbarWidth + 'px';
            });
            modal.addEventListener('hidden.bs.modal', function() {
                document.body.style.paddingRight = '';
            });
        })();
    </script>
@endpush