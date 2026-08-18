@extends('layouts.app')

@section('title', 'Backup & Restore')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/backup-restore.css') }}">
@endpush

@section('content')

    @php
        $pctUsed = number_format(($used / 1024) * 100, 2);
        $scheduleIcons = [
            'Full Backup' => ['icon' => 'fa-solid fa-database', 'color' => 'green', 'sub' => 'Complete system backup'],
            'Incremental Backup' => ['icon' => 'fa-solid fa-rotate', 'color' => 'blue', 'sub' => 'Changes since last backup'],
            'Transaction Log Backup' => ['icon' => 'fa-solid fa-gear', 'color' => 'orange', 'sub' => 'Database transaction logs'],
            'Archive Backup' => ['icon' => 'fa-solid fa-box-archive', 'color' => 'pink', 'sub' => 'Monthly archive backup'],
        ];
    @endphp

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
            <button class="btn-bkr-outline"><i class="fa-solid fa-gear"></i> Backup Settings</button>
            <button class="btn-bkr-outline"><i class="fa-solid fa-flask"></i> Test Backup</button>
            <button class="btn-bkr-primary"><i class="fa-solid fa-plus"></i> Create Backup Now</button>
        </div>
    </div>

    <p class="bkr-subtitle">Manage system backups, schedule automated backups, and restore data to ensure data safety and business continuity.</p>

    <div class="bkr-stat-strip">

        <div class="bkr-stat-card">
            <span class="bkr-stat-icon green"><i class="fa-solid fa-database"></i></span>
            <p>Last Successful Backup</p>
            <strong>May 31, 2026 02:30 AM</strong>
            <span class="bkr-stat-sub">Full Backup</span>
            <span class="bkr-stat-tag success"><i class="fa-solid fa-circle-check"></i> Success</span>
        </div>

        <div class="bkr-stat-card">
            <span class="bkr-stat-icon blue"><i class="fa-regular fa-clock"></i></span>
            <p>Next Scheduled Backup</p>
            <strong>Jun 01, 2026 02:30 AM</strong>
            <span class="bkr-stat-sub">Full Backup</span>
            <span class="bkr-stat-tag pending"><i class="fa-regular fa-clock"></i> In 21h 45m</span>
        </div>

        <div class="bkr-stat-card">
            <span class="bkr-stat-icon violet"><i class="fa-solid fa-server"></i></span>
            <p>Total Backups <span class="sub">(All Time)</span></p>
            <strong>128</strong>
            <span class="bkr-stat-sub">Full: 96 &bull; Incremental: 32</span>
            <a href="#" class="bkr-stat-link">View all backups <i class="fa-solid fa-arrow-right"></i></a>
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
                                <td><div class="bkr-row-actions"><button><i class="fa-regular fa-pen-to-square"></i></button><button><i class="fa-solid fa-ellipsis-vertical"></i></button></div></td>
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
                <a href="#" class="bkr-view-all">View All Schedules <i class="fa-solid fa-arrow-right"></i></a>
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
                <li><span class="lbl"><span class="dot" style="background:var(--primary);"></span>Database Backups</span><strong>142.38 GB (55.6%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#2563EB;"></span>Files &amp; Documents</span><strong>58.72 GB (22.9%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#7C5CFC;"></span>Transaction Logs</span><strong>32.18 GB (12.6%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#D97706;"></span>System Configurations</span><strong>12.45 GB (4.9%)</strong></li>
                <li><span class="lbl"><span class="dot" style="background:#94A3B8;"></span>Others</span><strong>10.75 GB (4.0%)</strong></li>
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

            <div class="table-responsive">
                <table class="bkr-table">
                    <thead><tr><th>Backup Name</th><th>Type</th><th>Date &amp; Time</th><th>Size</th><th>Status</th><th>Created By</th><th>Actions</th></tr></thead>
                    <tbody>

                        @forelse ($history as $item)
                            <tr>
                                <td><div class="bkr-type-cell"><span class="icon green small"><i class="fa-solid fa-database"></i></span><span>{{ $item->backup_name }}</span></div></td>
                                <td>{{ $item->backup_type }}</td>
                                <td>{{ $item->run_at ? $item->run_at->format('M d, Y') : '-' }}</td>
                                <td>{{ $item->size }}</td>
                                <td><span class="bkr-status-pill {{ Str::lower($item->status) === 'success' ? 'active' : Str::lower($item->status) }}">{{ $item->status }}</span></td>
                                <td>{{ $item->created_by }}</td>
                                <td><div class="bkr-row-actions"><button><i class="fa-solid fa-download"></i></button><button><i class="fa-solid fa-circle-info"></i></button><button><i class="fa-regular fa-trash-can"></i></button></div></td>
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
                <span class="showing">Showing 1 to {{ $history->count() }} of {{ $history->count() }} backups</span>
                <div class="bkr-pagination">
                    <button><i class="fa-solid fa-chevron-left"></i></button>
                    <button class="active">1</button><button>2</button><button>3</button><button>4</button><button>5</button>
                    <span class="ellipsis">&hellip;</span><button>26</button>
                    <button><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>
            <a href="#" class="bkr-view-all">View All Backups <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="bkr-card">
            <div class="bkr-card-header">
                <div><h4>Restore Center</h4><p class="bkr-card-sub">Restore your system data from a backup.</p></div>
            </div>

            <div class="bkr-warning-box">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <div><strong>Restoring data will overwrite current data.</strong><p>Please ensure you have the latest backup before proceeding.</p></div>
            </div>

            <div class="bkr-form-grid">
                <div class="bkr-form-field">
                    <label>Select Backup</label>
                    <select class="bkr-select"><option>Full Backup - May 31, 2026 02:30 AM (85.42 GB)</option></select>
                </div>
                <div class="bkr-form-field">
                    <label>Restore Type</label>
                    <select class="bkr-select"><option>Full System Restore</option><option>Selective Restore</option></select>
                </div>
            </div>

            <div class="bkr-form-field">
                <label>Restore To</label>
                <div class="bkr-radio-row">
                    <label class="bkr-radio"><input type="radio" name="restoreTo" checked><span>Original Location (Overwrite)</span></label>
                    <label class="bkr-radio"><input type="radio" name="restoreTo"><span>New Location</span></label>
                </div>
            </div>

            <button class="btn-bkr-start-restore"><i class="fa-solid fa-rotate-left"></i> Start Restore</button>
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
            <a href="#" class="bkr-view-all">Learn more about backup &amp; restore policies <i class="fa-solid fa-arrow-right"></i></a>
        </div>

    </div>

    <div class="bkr-footer-bar">
        <span>Last Updated: May 31, 2026 02:46 PM by Administrator <i class="fa-solid fa-rotate"></i></span>
        <span>All times are in Asia/Manila (GMT+8)</span>
        <span class="right"><i class="fa-solid fa-lock"></i> Backups are encrypted and secured per hospital policy.</span>
    </div>

@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('assets/js/backup-restore.js') }}"></script>
@endpush