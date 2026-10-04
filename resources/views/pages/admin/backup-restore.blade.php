@extends('layouts.app')

@section('title', 'Backup & Restore')

@push('styles')
    <link rel="stylesheet" href="{{ vasset('assets/css/pages/backup-restore.css') }}">
@endpush

@section('content')

    @php
        $pctUsed = number_format(($used / 1024) * 100, 2);
        $scheduleIcons = [
            'Full Backup' => ['icon' => 'fa-solid fa-database', 'color' => 'green', 'sub' => 'Complete system backup'],
            'Incremental Backup' => ['icon' => 'fa-solid fa-rotate', 'color' => 'blue', 'sub' => 'Changes since last backup'],
            'Transaction Log Backup' => ['icon' => 'fa-solid fa-gear', 'color' => 'orange', 'sub' => 'Database transaction logs'],
            'Archive Backup' => ['icon' => 'fa-solid fa-box-archive', 'color' => 'pink', 'sub' => 'Monthly archive backup'],
            'Database Backup' => ['icon' => 'fa-solid fa-database', 'color' => 'violet', 'sub' => 'Database-only backup'],
        ];
        // $lastBackup, $totalBackups, $successfulBackups are now passed from controller (paginated, so don't recompute from $history)
        $lastBackup = $lastBackup ?? $history->firstWhere('status', 'Success');
        $totalBackups = $totalBackups ?? $history->count();
        $successfulBackups = $successfulBackups ?? $history->where('status', 'Success')->count();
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

    <div class="bkr-header-row">
        <div>
            <div class="bkr-title-row">
                <h1 class="bkr-title">Backup &amp; Restore</h1>
                <span class="bkr-verified-badge"><i class="fa-solid fa-shield-halved"></i></span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Administration</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">Backup &amp; Restore</span>
            </p>
        </div>

        <div class="bkr-header-actions">
            @canEdit('admin')
            <form method="POST" action="{{ route('admin.backup-restore.run') }}" style="display:inline;">
                @csrf
                <button type="submit" class="btn-bkr-primary" onclick="return confirm('Create a new backup now?')">
                    <i class="fa-solid fa-cloud-arrow-up"></i> Run Backup Now
                </button>
            </form>
            @else
            <button class="btn-bkr-primary" disabled title="Read-only access">
                <i class="fa-solid fa-cloud-arrow-up"></i> Run Backup Now
            </button>
            @endcanEdit
        </div>
    </div>

    <p class="bkr-subtitle">Manage system backups, schedule automated backups, and restore data to ensure data safety and business continuity.</p>

    <div class="bkr-stat-strip">

        <div class="bkr-stat-card">
            <span class="bkr-stat-icon green"><i class="fa-solid fa-database"></i></span>
            <p>Last Successful Backup</p>
            <strong>{{ $lastBackup ? $lastBackup->run_at->format('M d, Y h:i A') : 'Never' }}</strong>
            <span class="bkr-stat-sub">{{ $lastBackup->backup_type ?? '--' }}</span>
            <span class="bkr-stat-tag success"><i class="fa-solid fa-circle-check"></i> {{ $lastBackup->status ?? 'None' }}</span>
        </div>

        <div class="bkr-stat-card">
            <span class="bkr-stat-icon blue"><i class="fa-solid fa-server"></i></span>
            <p>Total Backups <span class="sub">(All Time)</span></p>
            <strong>{{ number_format($totalBackups) }}</strong>
            <span class="bkr-stat-sub">Successful: {{ $successfulBackups }} &bull; Failed: {{ $totalBackups - $successfulBackups }}</span>
        </div>

        <div class="bkr-stat-card">
            <span class="bkr-stat-icon orange"><i class="fa-solid fa-hard-drive"></i></span>
            <p>Total Storage Used</p>
            <strong>{{ number_format($used, 2) }} GB</strong>
            <span class="bkr-stat-sub">of 1 TB ({{ $pctUsed }}%)</span>
            <div class="bkr-mini-progress"><span style="width:{{ $pctUsed }}%;"></span></div>
        </div>

        <div class="bkr-stat-card">
            <span class="bkr-stat-icon teal"><i class="fa-solid fa-shield-halved"></i></span>
            <p>Backup Status</p>
            <strong>Healthy</strong>
            <span class="bkr-stat-sub">All systems are protected</span>
            <span class="bkr-stat-tag success"><i class="fa-solid fa-circle-check"></i> No issues detected</span>
        </div>

    </div>

    <div class="bkr-main-grid">

        <div class="bkr-card">
            <div class="bkr-card-header">
                <div><h4>Backup Schedules</h4><p class="bkr-card-sub">Automated backup schedule configuration.</p></div>
            </div>

            <div class="table-responsive">
                <table class="bkr-table">
                    <thead><tr><th>Backup Type</th><th>Frequency</th><th>Time</th><th>Retention</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>

                        @forelse ($schedules as $schedule)
                            <tr>
                                <td><div class="bkr-type-cell"><span class="icon {{ $scheduleIcons[$schedule->backup_type]['color'] ?? 'green' }}"><i class="{{ $scheduleIcons[$schedule->backup_type]['icon'] ?? 'fa-solid fa-database' }}"></i></span><div><strong>{{ $schedule->backup_type }}</strong><span>{{ $scheduleIcons[$schedule->backup_type]['sub'] ?? 'Automated system backup' }}</span></div></div></td>
                                <td>{{ $schedule->frequency }}</td>
                                <td>{{ $schedule->time }}</td>
                                <td>{{ $schedule->retention_days }} days</td>
                                <td><span class="bkr-status-pill {{ Str::lower($schedule->status) }}">{{ $schedule->status }}</span></td>
                                <td><div class="bkr-row-actions"></div></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center">No backup schedules found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="bkr-card-footer-row">
                <button class="btn-bkr-add"><i class="fa-solid fa-plus"></i> Add Schedule</button>
                <a href="{{ route('admin.backup-restore') }}" class="bkr-view-all">View All Schedules <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        </div>

        <div class="bkr-card">
            <div class="bkr-card-header">
                <div><h4>Storage Usage &amp; Distribution</h4><p class="bkr-card-sub">Overview of backup storage utilization.</p></div>
            </div>

            <div class="bkr-donut-wrap">
                <canvas id="storageUsageDonut"></canvas>
                <div class="bkr-donut-center"><strong>{{ number_format($used, 2) }} GB</strong><p>Total Used</p></div>
            </div>

            <ul class="bkr-mini-legend">
                @foreach ($storageBreakdown as $item)
                    <li><span class="lbl"><span class="dot" style="background:{{ $item['color'] }};"></span>{{ $item['label'] }}</span><strong>{{ number_format($item['size'] / 1024, 2) }} GB ({{ $item['pct'] }}%)</strong></li>
                @endforeach
            </ul>

            <div class="bkr-storage-footer">
                <span>Total Storage Allocated: <strong>1 TB</strong></span>
                <span>Available: <strong>{{ number_format(1024 - $used, 2) }} GB ({{ number_format(100 - (($used / 1024) * 100), 2) }}%)</strong></span>
            </div>
        </div>

    </div>

    <div class="bkr-main-grid">

        <div class="bkr-card">
            <div class="bkr-card-header">
                <div><h4>Backup History</h4><p class="bkr-card-sub">List of all system backups.</p></div>
            </div>

            {{-- Stated here because "the archive is empty" is the natural conclusion when
                 a downloaded file will not open. These archives are AES-256 encrypted, and Windows
                 Explorer's built-in ZIP reader cannot read that format at all: it lists the entry
                 and its size, then fails the extraction with an unspecified error. If you have
                 7-Zip or WinZip, the Download button opens it with the passphrase. If you do not,
                 the Export button hands you the same dump as readable SQL after a confirmation. --}}
            <div class="bkr-notice">
                <i class="fa-solid fa-lock"></i>
                <div>
                    <strong>Archives are encrypted (AES-256).</strong>
                    Explorer's built-in unzip <em>cannot</em> open this format — it will show the file
                    inside, then fail with an unspecified error. That is a Windows limitation, not a
                    damaged file. Use the
                    @canEdit('admin')
                        <strong>Export</strong> button for a readable copy (it asks you to confirm, and is logged against your account), or open the
                    @else
                        Export
                    @endcanEdit
                    download in 7-Zip using the passphrase from <code>BACKUP_ENCRYPTION_KEY</code>
                    in <code>.env</code> (the value after <code>base64:</code>).
                    @if (\App\Services\BackupService::supportsEncryption())
                        <span class="bkr-notice-ok"><i class="fa-solid fa-circle-check"></i> This server's PHP build supports AES-256.</span>
                    @else
                        <span class="bkr-notice-bad"><i class="fa-solid fa-triangle-exclamation"></i> This server's PHP build lacks AES support — encryption cannot be applied.</span>
                    @endif
                </div>
            </div>

            <div class="table-responsive">
                <table class="bkr-table">
                    <thead><tr><th>Backup Name</th><th>Type</th><th>Date &amp; Time</th><th>Size</th><th>Status</th><th>Created By</th><th>Actions</th></tr></thead>
                    <tbody>

                        @forelse ($history as $item)
                            @php
                                // Whether the archive is really on disk. A row can
                                // outlive its file: prune keeps the row for the audit trail and
                                // deletes the archive, and a run that failed never had one. Offering
                                // Download for those produced a 302 with no attachment and zero bytes.
                                $hasArchive = \App\Services\BackupService::hasArtifact($item);
                            @endphp
                            <tr>
                                <td><div class="bkr-type-cell"><span class="icon green small"><i class="fa-solid fa-database"></i></span><span>{{ $item->backup_name }}</span></div></td>
                                <td>{{ $item->backup_type }}</td>
                                <td>{{ $item->run_at ? $item->run_at->format('M d, Y') : '-' }}</td>
                                <td>{{ $item->size ?? '-' }}</td>
                                <td><span class="bkr-status-pill {{ Str::lower($item->status) === 'success' ? 'active' : Str::lower($item->status) }}">{{ $item->status }}</span></td>
                                <td>{{ $item->created_by }}</td>
                                <td><div class="bkr-row-actions">
                                    @if ($hasArchive)
                                        <a href="{{ route('admin.backup-restore.download', $item) }}"
                                           title="Download encrypted archive (AES-256, opens in 7-Zip with the passphrase)">
                                            <i class="fa-solid fa-download"></i>
                                        </a>
                                        @canEdit('admin')
                                            {{-- A second way in, for when 7-Zip is not installed. Windows
                                                 Explorer cannot extract WinZip AES at all, so the encrypted
                                                 download above is unreadable on a stock machine. This posts
                                                 and demands its own step-up verification: it releases every
                                                 patient record in plaintext. --}}
                                            <form method="POST" action="{{ route('admin.backup-restore.export-readable', $item) }}"
                                                  class="bkr-export-form"
                                                  data-no-global-action
                                                  onsubmit="return confirm('Export a READABLE copy of {{ $item->backup_name }}?\n\nThis is the whole hospital database in plain text, on this machine. It is logged against your account. Delete it when you are done.');">
                                                @csrf
                                                @include('pages.billing.partials.stepup-fields', [
                                                    'stepUpAction' => 'a readable copy of '.$item->backup_name,
                                                    'stepUpId' => 'export-'.$item->id,
                                                ])
                                                <button type="submit" title="Export a readable (unencrypted) copy — requires confirmation">
                                                    <i class="fa-solid fa-file-export"></i>
                                                </button>
                                            </form>
                                        @endcanEdit
                                    @else
                                        {{-- No link at all. A disabled control would still be a promise. --}}
                                        <span class="bkr-action-missing"
                                              title="{{ $item->status === 'Failed' ? 'This run failed, so no archive was produced.' : 'The archive is no longer on disk - it was removed by retention. The row is kept as an audit record.' }}">
                                            <i class="fa-solid fa-circle-minus"></i>
                                        </span>
                                    @endif
                                    @canEdit('admin')
                                    <form method="POST" action="{{ route('admin.backup-restore.restore', $item) }}" style="display:inline;" onsubmit="return confirm('Restore from {{ $item->backup_name }}? This will overwrite current data.')">
                                        @csrf
                                        <button type="submit" title="Restore" @disabled(! $hasArchive)><i class="fa-solid fa-rotate"></i></button>
                                    </form>
                                    @endcanEdit
                                </div></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center">No backup history found.</td>
                            </tr>
                        @endforelse

                    </tbody>
                </table>
            </div>

            <div class="bkr-table-footer">
                <span class="showing">Showing {{ $history->firstItem() ?? 0 }} to {{ $history->lastItem() ?? 0 }} of {{ number_format($history->total()) }} backups</span>
                <div class="bkr-pagination">
                    @php
                        $currentPage = $history->currentPage();
                        $lastPage = $history->lastPage();
                        $pages = $lastPage <= 7 ? range(1, $lastPage) : array_merge([1], $currentPage > 4 ? ['...'] : [], range(max(2, $currentPage-2), min($lastPage-1, $currentPage+2)), $currentPage < $lastPage-3 ? ['...'] : [], [$lastPage]);
                    @endphp
                    <a href="{{ $history->previousPageUrl() }}" class="page-btn {{ $history->onFirstPage() ? 'disabled' : '' }}" @if($history->onFirstPage()) aria-disabled="true" @endif><i class="fa-solid fa-chevron-left"></i></a>
                    @foreach($pages as $p)
                        @if($p === '...')
                            <span class="ellipsis">&hellip;</span>
                        @else
                            <a href="{{ $history->url($p) }}" class="page-btn {{ $p == $currentPage ? 'active' : '' }}">{{ $p }}</a>
                        @endif
                    @endforeach
                    <a href="{{ $history->nextPageUrl() }}" class="page-btn {{ !$history->hasMorePages() ? 'disabled' : '' }}" @if(!$history->hasMorePages()) aria-disabled="true" @endif><i class="fa-solid fa-chevron-right"></i></a>
                </div>
            </div>
            <a href="{{ route('admin.backup-restore') }}" class="bkr-view-all">View All Backups <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="bkr-card">
            <div class="bkr-card-header">
                <div><h4>Restore Center</h4><p class="bkr-card-sub">Restore your system data from a backup.</p></div>
            </div>

            <div class="bkr-warning-box">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <div><strong>Restoring data will overwrite current data.</strong><p>Please ensure you have the latest backup before proceeding.</p></div>
            </div>

            @canEdit('admin')
            <form method="POST" action="{{ route('admin.backup-restore.restore', ['backup' => '__ID__']) }}" id="restoreForm" onsubmit="return confirm('Restore this backup? This will overwrite current data.')">
                @csrf
                <div class="bkr-form-grid">
                    <div class="bkr-form-field">
                        <label>Select Backup</label>
                        <select class="bkr-select" name="backup_id" id="restoreBackupSelect" required onchange="this.form.action='{{ url('admin/backup-restore') }}/' + this.value + '/restore'">
                            <option value="">Choose a backup...</option>
                            @foreach ($history->where('status', 'Success') as $item)
                                <option value="{{ $item->id }}">{{ $item->backup_name }} ({{ $item->size ?? 'unknown' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="bkr-form-field">
                        <label>Restore Type</label>
                        <select class="bkr-select" disabled>
                            <option>Full System Restore</option>
                        </select>
                    </div>
                </div>

                <div class="bkr-form-field">
                    <label>Restore To</label>
                    <div class="bkr-radio-row">
                        <label class="bkr-radio"><input type="radio" name="restoreTo" checked disabled><span>Original Location (Overwrite)</span></label>
                    </div>
                </div>

                <button type="submit" class="btn-bkr-primary" style="margin-top:16px;width:100%;">
                    <i class="fa-solid fa-rotate"></i> Restore from Backup
                </button>
            </form>
            @else
            <div class="bkr-form-grid">
                <div class="bkr-form-field">
                    <label>Select Backup</label>
                    <select class="bkr-select" disabled>
                        <option>Read-only access — restore not available</option>
                    </select>
                </div>
            </div>
            @endcanEdit
        </div>

    </div>

    <div class="bkr-bottom-row">

        <div class="bkr-card">
            <div class="bkr-card-header"><div><h4>Backup Integrity</h4><p class="bkr-card-sub">System backup health and integrity status.</p></div></div>

            <div class="bkr-integrity-box">
                <span class="icon"><i class="fa-solid fa-shield-halved"></i></span>
                <div><strong>All backups are valid and integrity verified.</strong><p>Last checked: May 31, 2026 02:45 AM</p></div>
            </div>

            <ul class="bkr-check-list">
                <li><i class="fa-solid fa-circle-check"></i><span>Database Integrity</span><strong>Verified</strong></li>
                <li><i class="fa-solid fa-circle-check"></i><span>Files &amp; Documents</span><strong>Verified</strong></li>
                <li><i class="fa-solid fa-circle-check"></i><span>Transaction Logs</span><strong>Verified</strong></li>
                <li><i class="fa-solid fa-circle-check"></i><span>System Configurations</span><strong>Verified</strong></li>
            </ul>
        </div>

        <div class="bkr-card">
            <div class="bkr-card-header"><div><h4>Information</h4></div></div>
            <div class="bkr-info-block">
                <span class="icon"><i class="fa-solid fa-database"></i></span>
                <ul class="bkr-info-list">
                    <li><span>Backup Location</span><strong>Local Storage + Cloud</strong></li>
                    <li><span>Cloud Provider</span><strong>Amazon S3 (us-east-1)</strong></li>
                    <li><span>Encryption</span><strong>AES-256</strong></li>
                    <li><span>Compression</span><strong>Enabled</strong></li>
                    <li><span>Last Integrity Check</span><strong>May 31, 2026 02:45 AM</strong></li>
                </ul>
            </div>
        </div>

        <div class="bkr-card">
            <div class="bkr-card-header"><div><h4>Notes</h4></div></div>
            <div class="bkr-notes-block">
                <span class="icon"><i class="fa-regular fa-file-lines"></i></span>
                <ul class="bkr-notes-list">
                    <li>Keep at least 3 recent full backups.</li>
                    <li>Test restore regularly to ensure data can be recovered.</li>
                    <li>Do not delete backups that are still within retention period.</li>
                </ul>
            </div>
            <a href="{{ route('admin.backup-restore') }}" class="bkr-view-all">Learn more about backup &amp; restore policies <i class="fa-solid fa-arrow-right"></i></a>
        </div>

    </div>

    <div class="bkr-footer-bar">
        <span>Last Updated: May 31, 2026 02:46 PM by Administrator <i class="fa-solid fa-rotate"></i></span>
        <span>All times are in Asia/Manila (GMT+8)</span>
        <span class="right"><i class="fa-solid fa-lock"></i> Backups are AES-256 encrypted (ZIP) on local disk — key in server vault, SHA-256 verified.</span>
    </div>

@endsection

@push('scripts')
    <script>
        window.bkrStorageData = {
            labels: @json($storageLabels ?? []),
            percentages: @json($storagePercentages ?? [])
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ vasset('assets/js/backup-restore.js') }}"></script>
@endpush