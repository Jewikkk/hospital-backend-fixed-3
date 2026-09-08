@extends('layouts.app')

@section('title', 'System Settings')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/system-settings.css') }}">
@endpush

@section('content')

    <form id="ss-form" method="POST" action="{{ route('admin.system-settings.store') }}" enctype="multipart/form-data">
    @csrf

    <div class="ss-header-row">
        <div>
            <div class="ss-title-row">
                <h1 class="ss-title">System Settings</h1>
                <span class="ss-verified-badge"><i class="fa-solid fa-shield-halved"></i></span>
            </div>
            <p class="breadcrumb">
                <a href="{{ route('dashboard') }}">Dashboard</a>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span>Administration</span>
                <i class="fa-solid fa-chevron-right breadcrumb-sep"></i>
                <span class="current">System Settings</span>
            </p>
        </div>

        <div class="ss-header-actions">
            @canEdit('admin')
                <button type="button" class="btn-ss-outline" id="ss-reset-btn"><i class="fa-solid fa-arrows-rotate"></i> Reset to Default</button>
                <button type="submit" class="btn-ss-primary"><i class="fa-solid fa-check"></i> Save Changes</button>
            @endcanEdit
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" style="margin: 10px 0; padding: 12px 20px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 6px; color: #155724;">
            <i class="fa-solid fa-circle-check"></i> {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" style="margin: 10px 0; padding: 12px 20px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 6px; color: #721c24;">
            <i class="fa-solid fa-circle-exclamation"></i> Please fix the errors below.
        </div>
    @endif

    <p class="ss-subtitle">Configure and manage system preferences, security, notifications, and hospital information.</p>

    <div class="ss-main-grid">

        <nav class="ss-nav">
            <button class="ss-nav-item active" data-ss-tab="general" type="button">
                <span class="icon"><i class="fa-solid fa-sliders"></i></span>
                <span class="text"><strong>General Settings</strong><small>Basic system information and preferences</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="hospital" type="button">
                <span class="icon"><i class="fa-regular fa-hospital"></i></span>
                <span class="text"><strong>Hospital Information</strong><small>Hospital profile and contact details</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="security" type="button">
                <span class="icon"><i class="fa-solid fa-user-lock"></i></span>
                <span class="text"><strong>User &amp; Security</strong><small>Authentication, password policy, session</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="roles" type="button">
                <span class="icon"><i class="fa-solid fa-user-group"></i></span>
                <span class="text"><strong>Roles &amp; Permissions</strong><small>Access control and module permissions</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="notifications" type="button">
                <span class="icon"><i class="fa-regular fa-bell"></i></span>
                <span class="text"><strong>Notifications</strong><small>Email, SMS and system notifications</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="billing" type="button">
                <span class="icon"><i class="fa-regular fa-credit-card"></i></span>
                <span class="text"><strong>Billing Settings</strong><small>Billing preferences and invoice settings</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="insurance" type="button">
                <span class="icon"><i class="fa-solid fa-shield-halved"></i></span>
                <span class="text"><strong>Insurance / Claims Settings</strong><small>HMO and insurance claim preferences</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="documents" type="button">
                <span class="icon"><i class="fa-regular fa-file-lines"></i></span>
                <span class="text"><strong>Document Settings</strong><small>Document templates and file preferences</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="integrations" type="button">
                <span class="icon"><i class="fa-solid fa-plug"></i></span>
                <span class="text"><strong>Integrations</strong><small>Third-party services and API settings</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="maintenance" type="button">
                <span class="icon"><i class="fa-solid fa-gear"></i></span>
                <span class="text"><strong>System Maintenance</strong><small>System logs, cleanup and maintenance</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="appearance" type="button">
                <span class="icon"><i class="fa-solid fa-palette"></i></span>
                <span class="text"><strong>Appearance</strong><small>Theme, colors and interface preferences</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="localization" type="button">
                <span class="icon"><i class="fa-solid fa-globe"></i></span>
                <span class="text"><strong>Localization</strong><small>Language, date, time and currency</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
        </nav>

        <div class="ss-content-col">

            <div class="ss-status-strip">
                <div class="ss-status-card">
                    <span class="icon blue"><i class="fa-solid fa-desktop"></i></span>
                    <p>System Status</p><strong>{{ $statusInfo['system_status'] }}</strong>
                    <span class="ss-status-sub"><span class="dot"></span> {{ $statusInfo['system_status_sub'] }}</span>
                </div>
                <div class="ss-status-card">
                    <span class="icon violet"><i class="fa-solid fa-layer-group"></i></span>
                    <p>Current Version</p><strong>{{ $statusInfo['app_version'] }}</strong>
                    <span class="ss-status-sub">Last updated on {{ $statusInfo['app_updated'] }}</span>
                </div>
                <div class="ss-status-card">
                    <span class="icon green"><i class="fa-solid fa-database"></i></span>
                    <p>Database Status</p><strong>{{ $statusInfo['db_status'] }}</strong>
                    <span class="ss-status-sub">{{ $statusInfo['db_version'] }}</span>
                </div>
                <div class="ss-status-card">
                    <span class="icon cyan"><i class="fa-solid fa-cloud-arrow-up"></i></span>
                    <p>Backup Status</p><strong>{{ $statusInfo['backup_status'] }}</strong>
                    <span class="ss-status-sub">{{ $statusInfo['backup_sub'] }}</span>
                </div>
                <div class="ss-status-card">
                    <span class="icon navy"><i class="fa-solid fa-shield-halved"></i></span>
                    <p>License</p><strong>{{ $statusInfo['license'] }}</strong>
                    <span class="ss-status-sub">Valid until {{ $statusInfo['license_expiry'] }}</span>
                </div>
            </div>

            <div class="ss-panel active" id="ss-panel-general">

                <div class="ss-panel-grid">

                    <div class="ss-panel-card wide">
                        <h4>General Settings</h4>

                        <div class="ss-form-grid">
                            <div class="ss-form-field">
                                <label>System Name <span style="color:#dc2626;">*</span></label>
                                <input type="text" class="ss-input @error('system_name') is-invalid @enderror" name="system_name" value="{{ old('system_name', $settings['system_name'] ?? '') }}" placeholder="HIMS - Hospital Information Management System" required>
                                @error('system_name')<small style="color:#dc2626;">{{ $message }}</small>@enderror
                            </div>
                            <div class="ss-form-field">
                                <label>System Short Name <span style="color:#dc2626;">*</span></label>
                                <input type="text" class="ss-input @error('system_short_name') is-invalid @enderror" name="system_short_name" value="{{ old('system_short_name', $settings['system_short_name'] ?? '') }}" placeholder="HIMS" maxlength="50" required>
                                @error('system_short_name')<small style="color:#dc2626;">{{ $message }}</small>@enderror
                            </div>
                            <div class="ss-form-field">
                                <label>Default Dashboard</label>
                                <select class="ss-input" name="default_dashboard">
                                    <option value="Executive Dashboard" {{ old('default_dashboard', $settings['default_dashboard'] ?? '') === 'Executive Dashboard' ? 'selected' : '' }}>Executive Dashboard</option>
                                    <option value="EMR Dashboard" {{ old('default_dashboard', $settings['default_dashboard'] ?? '') === 'EMR Dashboard' ? 'selected' : '' }}>EMR Dashboard</option>
                                    <option value="Billing Dashboard" {{ old('default_dashboard', $settings['default_dashboard'] ?? '') === 'Billing Dashboard' ? 'selected' : '' }}>Billing Dashboard</option>
                                    <option value="Analytics Dashboard" {{ old('default_dashboard', $settings['default_dashboard'] ?? '') === 'Analytics Dashboard' ? 'selected' : '' }}>Analytics Dashboard</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Items Per Page</label>
                                <select class="ss-input" name="items_per_page">
                                    <option value="10" {{ old('items_per_page', $settings['items_per_page'] ?? '10') === '10' ? 'selected' : '' }}>10</option>
                                    <option value="25" {{ old('items_per_page', $settings['items_per_page'] ?? '10') === '25' ? 'selected' : '' }}>25</option>
                                    <option value="50" {{ old('items_per_page', $settings['items_per_page'] ?? '10') === '50' ? 'selected' : '' }}>50</option>
                                    <option value="100" {{ old('items_per_page', $settings['items_per_page'] ?? '10') === '100' ? 'selected' : '' }}>100</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Date Format</label>
                                <select class="ss-input" name="date_format">
                                    <option value="MMM DD, YYYY" {{ old('date_format', $settings['date_format'] ?? '') === 'MMM DD, YYYY' ? 'selected' : '' }}>May 31, 2026 (MMM DD, YYYY)</option>
                                    <option value="DD/MM/YYYY" {{ old('date_format', $settings['date_format'] ?? '') === 'DD/MM/YYYY' ? 'selected' : '' }}>31/05/2026 (DD/MM/YYYY)</option>
                                    <option value="MM/DD/YYYY" {{ old('date_format', $settings['date_format'] ?? '') === 'MM/DD/YYYY' ? 'selected' : '' }}>05/31/2026 (MM/DD/YYYY)</option>
                                    <option value="YYYY-MM-DD" {{ old('date_format', $settings['date_format'] ?? '') === 'YYYY-MM-DD' ? 'selected' : '' }}>2026-05-31 (YYYY-MM-DD)</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Time Format</label>
                                <select class="ss-input" name="time_format">
                                    <option value="12 Hour" {{ old('time_format', $settings['time_format'] ?? '') === '12 Hour' ? 'selected' : '' }}>12 Hour (hh:mm AM/PM)</option>
                                    <option value="24 Hour" {{ old('time_format', $settings['time_format'] ?? '') === '24 Hour' ? 'selected' : '' }}>24 Hour (HH:mm)</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Timezone</label>
                                <select class="ss-input" name="timezone">
                                    <option value="Asia/Manila" {{ old('timezone', $settings['timezone'] ?? '') === 'Asia/Manila' ? 'selected' : '' }}>(GMT+8) Asia/Manila</option>
                                    <option value="Asia/Singapore" {{ old('timezone', $settings['timezone'] ?? '') === 'Asia/Singapore' ? 'selected' : '' }}>(GMT+8) Asia/Singapore</option>
                                    <option value="Asia/Tokyo" {{ old('timezone', $settings['timezone'] ?? '') === 'Asia/Tokyo' ? 'selected' : '' }}>(GMT+9) Asia/Tokyo</option>
                                    <option value="UTC" {{ old('timezone', $settings['timezone'] ?? '') === 'UTC' ? 'selected' : '' }}>(GMT+0) UTC</option>
                                    <option value="America/New_York" {{ old('timezone', $settings['timezone'] ?? '') === 'America/New_York' ? 'selected' : '' }}>(GMT-5) America/New_York</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Currency</label>
                                <select class="ss-input" name="currency">
                                    <option value="PHP (₱)" {{ old('currency', $settings['currency'] ?? '') === 'PHP (₱)' ? 'selected' : '' }}>Philippine Peso (PHP) – ₱</option>
                                    <option value="USD ($)" {{ old('currency', $settings['currency'] ?? '') === 'USD ($)' ? 'selected' : '' }}>US Dollar (USD) – $</option>
                                    <option value="EUR (€)" {{ old('currency', $settings['currency'] ?? '') === 'EUR (€)' ? 'selected' : '' }}>Euro (EUR) – €</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Session Timeout</label>
                                <select class="ss-input" name="session_timeout">
                                    <option value="15" {{ old('session_timeout', $settings['session_timeout'] ?? '30') === '15' ? 'selected' : '' }}>15 Minutes</option>
                                    <option value="30" {{ old('session_timeout', $settings['session_timeout'] ?? '30') === '30' ? 'selected' : '' }}>30 Minutes</option>
                                    <option value="60" {{ old('session_timeout', $settings['session_timeout'] ?? '30') === '60' ? 'selected' : '' }}>60 Minutes</option>
                                    <option value="120" {{ old('session_timeout', $settings['session_timeout'] ?? '30') === '120' ? 'selected' : '' }}>120 Minutes</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Max Login Attempts</label>
                                <select class="ss-input" name="max_login_attempts">
                                    <option value="3" {{ old('max_login_attempts', $settings['max_login_attempts'] ?? '5') === '3' ? 'selected' : '' }}>3 Attempts</option>
                                    <option value="5" {{ old('max_login_attempts', $settings['max_login_attempts'] ?? '5') === '5' ? 'selected' : '' }}>5 Attempts</option>
                                    <option value="10" {{ old('max_login_attempts', $settings['max_login_attempts'] ?? '5') === '10' ? 'selected' : '' }}>10 Attempts</option>
                                </select>
                            </div>
                        </div>

                        <div class="ss-upload-grid">
                            <div class="ss-upload-field">
                                <label>System Logo</label>
                                <div class="ss-upload-row">
                                    <div class="ss-logo-preview">
                                        @if(!empty($settings['system_logo']))
                                            <img src="{{ asset('storage/'.$settings['system_logo']) }}" alt="Logo" style="max-height:40px;max-width:100px;object-fit:contain;">
                                        @else
                                            <i class="fa-solid fa-hospital"></i><span>{{ $settings['system_short_name'] ?? 'HIMS' }}</span>
                                        @endif
                                    </div>
                                    <label class="ss-upload-box" style="cursor:pointer;">
                                        <input type="file" name="system_logo" accept=".png,.jpg,.jpeg" style="display:none;" id="ss-logo-input">
                                        <i class="fa-solid fa-cloud-arrow-up"></i><p>Click to upload</p><span>or drag and drop<br>PNG, JPG (Max 2MB)</span>
                                        <small id="ss-logo-name" style="display:block;margin-top:6px;color:#0AA66A;"></small>
                                    </label>
                                </div>
                                @error('system_logo')<small style="color:#dc2626;">{{ $message }}</small>@enderror
                            </div>
                            <div class="ss-upload-field">
                                <label>Favicon</label>
                                <div class="ss-upload-row">
                                    <div class="ss-logo-preview small">
                                        @if(!empty($settings['favicon']))
                                            <img src="{{ asset('storage/'.$settings['favicon']) }}" alt="Favicon" style="max-height:32px;max-width:32px;object-fit:contain;">
                                        @else
                                            <i class="fa-solid fa-hospital"></i>
                                        @endif
                                    </div>
                                    <label class="ss-upload-box" style="cursor:pointer;">
                                        <input type="file" name="favicon" accept=".ico,.png" style="display:none;" id="ss-favicon-input">
                                        <i class="fa-solid fa-cloud-arrow-up"></i><p>Click to upload</p><span>or drag and drop<br>ICO, PNG (Max 1MB)</span>
                                        <small id="ss-favicon-name" style="display:block;margin-top:6px;color:#0AA66A;"></small>
                                    </label>
                                </div>
                                @error('favicon')<small style="color:#dc2626;">{{ $message }}</small>@enderror
                            </div>
                        </div>
                    </div>

                    <div class="ss-panel-card">
                        <h4>System Features</h4>
                        <p class="ss-panel-sub">Enable or disable system modules and features.</p>

                        <ul class="ss-feature-list">
                            <li><div><strong>Electronic Medical Records (EMR)</strong><span>Enable EMR modules</span></div><label class="ss-switch"><input type="checkbox" name="feature_emr" value="1" {{ ($settings['feature_emr'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Billing &amp; Discharge Management</strong><span>Enable billing and discharge modules</span></div><label class="ss-switch"><input type="checkbox" name="feature_billing" value="1" {{ ($settings['feature_billing'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Insurance Claims Management</strong><span>Enable insurance claims modules</span></div><label class="ss-switch"><input type="checkbox" name="feature_insurance_claims" value="1" {{ ($settings['feature_insurance_claims'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Healthcare Analytics &amp; Dashboard</strong><span>Enable analytics and dashboard</span></div><label class="ss-switch"><input type="checkbox" name="feature_analytics" value="1" {{ ($settings['feature_analytics'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Readmission Intelligence</strong><span>Enable predictive readmission risk</span></div><label class="ss-switch"><input type="checkbox" name="feature_readmission" value="1" {{ ($settings['feature_readmission'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Notifications (Email/SMS)</strong><span>Enable system notifications</span></div><label class="ss-switch"><input type="checkbox" name="feature_notifications" value="1" {{ ($settings['feature_notifications'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>API Access</strong><span>Enable API for third-party integrations</span></div><label class="ss-switch"><input type="checkbox" name="feature_api_access" value="1" {{ ($settings['feature_api_access'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Maintenance Mode</strong><span>Put system in maintenance mode</span></div><label class="ss-switch"><input type="checkbox" name="feature_maintenance_mode" value="1" {{ ($settings['feature_maintenance_mode'] ?? '0') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        </ul>

                        <a href="#" class="ss-manage-link" data-ss-goto="roles">Manage Feature Access <i class="fa-solid fa-arrow-right"></i></a>
                    </div>

                </div>

                <div class="ss-panel-row-3">

                    <div class="ss-panel-card">
                        <h4>Password Policy</h4>
                        <p class="ss-panel-sub">Configure password requirements for all users.</p>
                        <ul class="ss-kv-list">
                            <li><i class="fa-solid fa-ruler"></i><span>Minimum length</span><strong>{{ $settings['password_min_length'] ?? '8' }} characters</strong></li>
                            <li><i class="fa-solid fa-a"></i><span>Require uppercase letters</span><strong>{{ ($settings['password_require_uppercase'] ?? '1') == '1' ? 'Enabled' : 'Disabled' }}</strong></li>
                            <li><i class="fa-solid fa-a"></i><span>Require lowercase letters</span><strong>{{ ($settings['password_require_lowercase'] ?? '1') == '1' ? 'Enabled' : 'Disabled' }}</strong></li>
                            <li><i class="fa-solid fa-hashtag"></i><span>Require numbers</span><strong>{{ ($settings['password_require_numbers'] ?? '1') == '1' ? 'Enabled' : 'Disabled' }}</strong></li>
                            <li><i class="fa-solid fa-asterisk"></i><span>Require special characters</span><strong>{{ ($settings['password_require_special'] ?? '1') == '1' ? 'Enabled' : 'Disabled' }}</strong></li>
                            <li><i class="fa-regular fa-clock"></i><span>Password expiration</span><strong>{{ $settings['password_expiration_days'] ?? '90' }} days</strong></li>
                            <li><i class="fa-solid fa-rotate-left"></i><span>Prevent password reuse</span><strong>{{ $settings['password_prevent_reuse'] ?? '5' }} passwords</strong></li>
                        </ul>
                        <a href="#" class="ss-manage-link" data-ss-goto="security">Edit Password Policy <i class="fa-solid fa-arrow-right"></i></a>
                    </div>

                    <div class="ss-panel-card">
                        <h4>Security Settings</h4>
                        <p class="ss-panel-sub">Configure security and access control settings.</p>
                        <ul class="ss-kv-list">
                            <li><i class="fa-solid fa-fingerprint"></i><span>Two-Factor Authentication (MFA)</span><strong>Required for Admins</strong></li>
                            <li><i class="fa-solid fa-lock"></i><span>Account Lockout Duration</span><strong>{{ $settings['account_lockout_duration'] ?? '30' }} minutes</strong></li>
                            <li><i class="fa-regular fa-clock"></i><span>Idle Session Timeout</span><strong>{{ $settings['idle_session_timeout'] ?? '30' }} minutes</strong></li>
                            <li><i class="fa-solid fa-network-wired"></i><span>IP Restriction</span><strong>{{ $settings['ip_restriction'] ?? 'Disabled' }}</strong></li>
                            <li><i class="fa-solid fa-user-group"></i><span>Allow concurrent sessions</span><strong>{{ $settings['max_concurrent_sessions'] ?? '3' }} sessions</strong></li>
                            <li><i class="fa-regular fa-file-lines"></i><span>Audit Log Retention</span><strong>{{ $settings['audit_log_retention_days'] ?? '365' }} days</strong></li>
                        </ul>
                        <a href="#" class="ss-manage-link" data-ss-goto="security">Manage Security Settings <i class="fa-solid fa-arrow-right"></i></a>
                    </div>

                    <div class="ss-panel-card">
                        <h4>Email Settings</h4>
                        <p class="ss-panel-sub">Configure email server for system notifications. Values come from <code>.env</code> &mdash; edit <code>.env</code> then run <code>php artisan config:clear</code>.</p>
                        <ul class="ss-kv-list plain">
                            <li><span>Mail Driver</span><strong>{{ config('mail.default') }}</strong></li>
                            <li><span>SMTP Host</span><strong>{{ config('mail.mailers.smtp.host') }}</strong></li>
                            <li><span>SMTP Port</span><strong>{{ config('mail.mailers.smtp.port') }}</strong></li>
                            <li><span>Encryption</span><strong>{{ config('mail.mailers.smtp.encryption') ?? config('mail.mailers.smtp.scheme') ?? 'none' }}</strong></li>
                            <li><span>From Email</span><strong>{{ config('mail.from.address') }}</strong></li>
                            <li><span>From Name</span><strong>{{ config('mail.from.name') }}</strong></li>
                        </ul>
                        @if (config('mail.default') === 'log')
                            <div style="margin-top:12px;padding:10px 12px;background:#fff3cd;border:1px solid #ffc107;border-radius:6px;color:#664d03;font-size:13px;">
                                <i class="fa-solid fa-triangle-exclamation"></i> <strong>Mail is in LOG mode</strong> &mdash; emails are written to <code>storage/logs/laravel.log</code> and never reach Gmail. Set <code>MAIL_MAILER=smtp</code> with Gmail credentials to actually send.
                            </div>
                        @endif
                        @if (config('mail.default') === 'smtp' && empty(config('mail.mailers.smtp.username')))
                            <div style="margin-top:12px;padding:10px 12px;background:#f8d7da;border:1px solid #f5c6cb;border-radius:6px;color:#721c24;font-size:13px;">
                                <i class="fa-solid fa-circle-exclamation"></i> SMTP username/password is empty &mdash; verification emails will fail. Set <code>MAIL_USERNAME</code> (your Gmail) and <code>MAIL_PASSWORD</code> (16-char App Password).
                            </div>
                        @endif
                        <a href="#" class="ss-manage-link" data-ss-goto="notifications">Test Email Configuration <i class="fa-solid fa-arrow-right"></i></a>
                    </div>

                </div>

            </div>

            <div class="ss-panel" id="ss-panel-hospital">
                <div class="ss-panel-card">
                    <h4>Hospital Information</h4>
                    <p class="ss-panel-sub">Hospital profile, contact details, and accreditation shown on receipts, reports, and letterheads.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field wide"><label>Hospital Name</label><input type="text" class="ss-input" name="hospital_name" value="{{ $settings['hospital_name'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>Hospital Type</label><select class="ss-input" name="hospital_type"><option {{ ($settings['hospital_type'] ?? '') === 'Private Tertiary Hospital' ? 'selected' : '' }}>Private Tertiary Hospital</option></select></div>
                        <div class="ss-form-field"><label>Bed Capacity</label><input type="text" class="ss-input" name="hospital_bed_capacity" value="{{ $settings['hospital_bed_capacity'] ?? '' }}"></div>
                        <div class="ss-form-field wide"><label>Address</label><input type="text" class="ss-input" name="hospital_address" value="{{ $settings['hospital_address'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>Contact Number</label><input type="text" class="ss-input" name="hospital_phone" value="{{ $settings['hospital_phone'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>Email Address</label><input type="text" class="ss-input" name="hospital_email" value="{{ $settings['hospital_email'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>TIN</label><input type="text" class="ss-input" name="hospital_tin" value="{{ $settings['hospital_tin'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>PhilHealth Accreditation No.</label><input type="text" class="ss-input" name="hospital_philhealth_no" value="{{ $settings['hospital_philhealth_no'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>DOH License No.</label><input type="text" class="ss-input" name="hospital_doh_license_no" value="{{ $settings['hospital_doh_license_no'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>License Expiry</label><input type="text" class="ss-input" name="hospital_license_expiry" value="{{ $settings['hospital_license_expiry'] ?? '' }}"></div>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-security">
                <div class="ss-panel-grid">
                    <div class="ss-panel-card">
                        <h4>Authentication</h4>
                        <ul class="ss-feature-list">
                            <li><div><strong>Require MFA for Administrators</strong><span>Mandatory two-factor authentication</span></div><label class="ss-switch"><input type="checkbox" name="mfa_required_admins" value="1" {{ old('mfa_required_admins', $settings['mfa_required_admins'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Require MFA for Clinical Staff</strong><span>Applies to physicians and nurses</span></div><label class="ss-switch"><input type="checkbox" name="mfa_required_clinical" value="1" {{ old('mfa_required_clinical', $settings['mfa_required_clinical'] ?? '0') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Single Sign-On (SSO)</strong><span>Allow login via hospital SSO provider</span></div><label class="ss-switch"><input type="checkbox" name="sso_enabled" value="1" {{ old('sso_enabled', $settings['sso_enabled'] ?? '0') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Remember Device (30 days)</strong><span>Skip MFA on trusted devices</span></div><label class="ss-switch"><input type="checkbox" name="remember_device" value="1" {{ old('remember_device', $settings['remember_device'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        </ul>
                    </div>
                    <div class="ss-panel-card">
                        <h4>Invoice Void PIN</h4>
                        <p class="ss-panel-sub">Supervisor PIN required to void invoices. Stored as a hash — leave blank to keep the current PIN.</p>
                        <div class="ss-form-grid one-col">
                            <div class="ss-form-field">
                                <label>New supervisor PIN (min. 4 characters)</label>
                                <input type="password" class="ss-input" name="void_supervisor_pin" autocomplete="new-password" minlength="4" maxlength="72" placeholder="••••">
                            </div>
                        </div>
                    </div>
                    <div class="ss-panel-card">
                        <h4>Session &amp; Access</h4>
                        <div class="ss-form-grid one-col">
                            <div class="ss-form-field">
                                <label>Idle Session Timeout</label>
                                <select class="ss-input" name="idle_session_timeout">
                                    <option value="15" {{ old('idle_session_timeout', $settings['idle_session_timeout'] ?? '30') === '15' ? 'selected' : '' }}>15 Minutes</option>
                                    <option value="30" {{ old('idle_session_timeout', $settings['idle_session_timeout'] ?? '30') === '30' ? 'selected' : '' }}>30 Minutes</option>
                                    <option value="60" {{ old('idle_session_timeout', $settings['idle_session_timeout'] ?? '30') === '60' ? 'selected' : '' }}>60 Minutes</option>
                                    <option value="120" {{ old('idle_session_timeout', $settings['idle_session_timeout'] ?? '30') === '120' ? 'selected' : '' }}>120 Minutes</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Max Concurrent Sessions</label>
                                <select class="ss-input" name="max_concurrent_sessions">
                                    <option value="1" {{ old('max_concurrent_sessions', $settings['max_concurrent_sessions'] ?? '3') === '1' ? 'selected' : '' }}>1 session</option>
                                    <option value="3" {{ old('max_concurrent_sessions', $settings['max_concurrent_sessions'] ?? '3') === '3' ? 'selected' : '' }}>3 sessions</option>
                                    <option value="5" {{ old('max_concurrent_sessions', $settings['max_concurrent_sessions'] ?? '3') === '5' ? 'selected' : '' }}>5 sessions</option>
                                    <option value="10" {{ old('max_concurrent_sessions', $settings['max_concurrent_sessions'] ?? '3') === '10' ? 'selected' : '' }}>10 sessions</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>Account Lockout Duration</label>
                                <select class="ss-input" name="account_lockout_duration">
                                    <option value="15" {{ old('account_lockout_duration', $settings['account_lockout_duration'] ?? '30') === '15' ? 'selected' : '' }}>15 Minutes</option>
                                    <option value="30" {{ old('account_lockout_duration', $settings['account_lockout_duration'] ?? '30') === '30' ? 'selected' : '' }}>30 Minutes</option>
                                    <option value="60" {{ old('account_lockout_duration', $settings['account_lockout_duration'] ?? '30') === '60' ? 'selected' : '' }}>60 Minutes</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>IP Restriction</label>
                                <select class="ss-input" name="ip_restriction">
                                    <option value="Disabled" {{ old('ip_restriction', $settings['ip_restriction'] ?? 'Disabled') === 'Disabled' ? 'selected' : '' }}>Disabled</option>
                                    <option value="Enabled" {{ old('ip_restriction', $settings['ip_restriction'] ?? 'Disabled') === 'Enabled' ? 'selected' : '' }}>Enabled (whitelist)</option>
                                </select>
                            </div>
                            <div class="ss-form-field">
                                <label>IP Whitelist (comma-separated IPs/CIDR)</label>
                                <input class="ss-input" type="text" name="ip_whitelist" value="{{ old('ip_whitelist', $settings['ip_whitelist'] ?? '') }}" placeholder="e.g. 10.0.0.0/24, 203.0.113.5">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="ss-panel-card" style="margin-top:20px;">
                    <h4>Password Policy</h4>
                    <p class="ss-panel-sub">Configure password requirements for all users. Changes are enforced immediately on registration and password change.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field">
                            <label>Minimum length</label>
                            <select class="ss-input" name="password_min_length">
                                @for($i=6;$i<=14;$i++)
                                    <option value="{{ $i }}" {{ old('password_min_length', $settings['password_min_length'] ?? '8') == $i ? 'selected' : '' }}>{{ $i }} characters</option>
                                @endfor
                            </select>
                        </div>
                        <div class="ss-form-field">
                            <label>Password expiration</label>
                            <select class="ss-input" name="password_expiration_days">
                                <option value="30" {{ old('password_expiration_days', $settings['password_expiration_days'] ?? '90') == '30' ? 'selected' : '' }}>30 days</option>
                                <option value="60" {{ old('password_expiration_days', $settings['password_expiration_days'] ?? '90') == '60' ? 'selected' : '' }}>60 days</option>
                                <option value="90" {{ old('password_expiration_days', $settings['password_expiration_days'] ?? '90') == '90' ? 'selected' : '' }}>90 days</option>
                                <option value="180" {{ old('password_expiration_days', $settings['password_expiration_days'] ?? '90') == '180' ? 'selected' : '' }}>180 days</option>
                                <option value="0" {{ old('password_expiration_days', $settings['password_expiration_days'] ?? '90') == '0' ? 'selected' : '' }}>Never</option>
                            </select>
                        </div>
                        <div class="ss-form-field">
                            <label>Prevent password reuse</label>
                            <select class="ss-input" name="password_prevent_reuse">
                                <option value="0" {{ old('password_prevent_reuse', $settings['password_prevent_reuse'] ?? '5') == '0' ? 'selected' : '' }}>Disabled</option>
                                @for($i=1;$i<=10;$i++)
                                    <option value="{{ $i }}" {{ old('password_prevent_reuse', $settings['password_prevent_reuse'] ?? '5') == $i ? 'selected' : '' }}>{{ $i }} passwords</option>
                                @endfor
                            </select>
                        </div>
                        <div class="ss-form-field">
                            <label>Audit Log Retention</label>
                            <select class="ss-input" name="audit_log_retention_days">
                                <option value="30" {{ old('audit_log_retention_days', $settings['audit_log_retention_days'] ?? '365') == '30' ? 'selected' : '' }}>30 days</option>
                                <option value="90" {{ old('audit_log_retention_days', $settings['audit_log_retention_days'] ?? '365') == '90' ? 'selected' : '' }}>90 days</option>
                                <option value="180" {{ old('audit_log_retention_days', $settings['audit_log_retention_days'] ?? '365') == '180' ? 'selected' : '' }}>180 days</option>
                                <option value="365" {{ old('audit_log_retention_days', $settings['audit_log_retention_days'] ?? '365') == '365' ? 'selected' : '' }}>365 days</option>
                            </select>
                        </div>
                    </div>
                    <ul class="ss-feature-list" style="margin-top:16px;">
                        <li><div><strong>Require uppercase letters</strong><span>At least one A-Z</span></div><label class="ss-switch"><input type="checkbox" name="password_require_uppercase" value="1" {{ old('password_require_uppercase', $settings['password_require_uppercase'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        <li><div><strong>Require lowercase letters</strong><span>At least one a-z</span></div><label class="ss-switch"><input type="checkbox" name="password_require_lowercase" value="1" {{ old('password_require_lowercase', $settings['password_require_lowercase'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        <li><div><strong>Require numbers</strong><span>At least one 0-9</span></div><label class="ss-switch"><input type="checkbox" name="password_require_numbers" value="1" {{ old('password_require_numbers', $settings['password_require_numbers'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        <li><div><strong>Require special characters</strong><span>At least one !@#$%</span></div><label class="ss-switch"><input type="checkbox" name="password_require_special" value="1" {{ old('password_require_special', $settings['password_require_special'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                    </ul>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-roles">
                <div class="ss-panel-card">
                    <h4>Roles &amp; Permissions</h4>
                    <p class="ss-panel-sub">Fine-grained role and module access is managed on the Users &amp; Roles page.</p>
                    <div class="ss-redirect-box">
                        <i class="fa-solid fa-user-group"></i>
                        <div><strong>10 roles &bull; 87 custom permissions across all roles</strong><p>Open the full Role Permission Matrix to edit module-level access per role.</p></div>
                        <a href="{{ route('admin.users-roles') }}" class="btn-ss-primary">Open Users &amp; Roles <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-notifications">
                <div class="ss-panel-grid">
                    <div class="ss-panel-card">
                        <h4>Notification Channels</h4>
                        <ul class="ss-feature-list">
                            <li><div><strong>Email Notifications</strong><span>System, billing, and claims alerts</span></div><label class="ss-switch"><input type="checkbox" name="email_notifications" value="1" {{ ($settings['email_notifications'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>SMS Notifications</strong><span>Critical alerts and OTP codes</span></div><label class="ss-switch"><input type="checkbox" name="sms_notifications" value="1" {{ ($settings['sms_notifications'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>In-App Notifications</strong><span>Bell icon notification center</span></div><label class="ss-switch"><input type="checkbox" name="in_app_notifications" value="1" {{ ($settings['in_app_notifications'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Daily Digest Email</strong><span>Summary of key activities each morning</span></div><label class="ss-switch"><input type="checkbox" name="daily_digest" value="1" {{ ($settings['daily_digest'] ?? '0') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        </ul>
                    </div>
                    <div class="ss-panel-card">
                        <h4>Alert Triggers</h4>
                        <ul class="ss-feature-list">
                            <li><div><strong>Critical security events</strong><span>Locked accounts, permission changes</span></div><label class="ss-switch"><input type="checkbox" name="notify_security_events" value="1" {{ ($settings['notify_security_events'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>High-risk readmission alerts</strong><span>Patients flagged &ge;70% risk score</span></div><label class="ss-switch"><input type="checkbox" name="notify_readmission_alerts" value="1" {{ ($settings['notify_readmission_alerts'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Backup failures</strong><span>Notify administrators immediately</span></div><label class="ss-switch"><input type="checkbox" name="notify_backup_failures" value="1" {{ ($settings['notify_backup_failures'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                            <li><div><strong>Low storage warnings</strong><span>Alert when storage exceeds 80%</span></div><label class="ss-switch"><input type="checkbox" name="notify_low_storage" value="1" {{ ($settings['notify_low_storage'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-billing">
                <div class="ss-panel-card">
                    <h4>Billing Settings</h4>
                    <p class="ss-panel-sub">Billing preferences and invoice settings.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field"><label>Invoice Number Prefix</label><input type="text" class="ss-input" name="invoice_prefix" value="{{ $settings['invoice_prefix'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>Receipt Number Prefix</label><input type="text" class="ss-input" name="receipt_prefix" value="{{ $settings['receipt_prefix'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>Default Tax Rate (VAT)</label><input type="text" class="ss-input" name="default_tax_rate" value="{{ $settings['default_tax_rate'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>Rounding Method</label><select class="ss-input" name="rounding_method"><option {{ ($settings['rounding_method'] ?? '') === 'Round to nearest ₱0.01' ? 'selected' : '' }}>Round to nearest &#8369;0.01</option></select></div>
                        <div class="ss-form-field"><label>Default Payment Terms</label><select class="ss-input" name="default_payment_terms"><option {{ ($settings['default_payment_terms'] ?? '') === 'Due upon discharge' ? 'selected' : '' }}>Due upon discharge</option></select></div>
                        <div class="ss-form-field"><label>Late Payment Grace Period</label><select class="ss-input" name="late_payment_grace_period"><option {{ ($settings['late_payment_grace_period'] ?? '') === '7' ? 'selected' : '' }}>7 Days</option></select></div>
                    </div>
                    <ul class="ss-feature-list">
                        <li><div><strong>Auto-generate receipt on full payment</strong><span>Skip manual receipt creation step</span></div><label class="ss-switch"><input type="checkbox" name="auto_generate_receipt" value="1" {{ ($settings['auto_generate_receipt'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        <li><div><strong>Send invoice copy to patient email</strong><span>Automatically email invoices when generated</span></div><label class="ss-switch"><input type="checkbox" name="send_invoice_email" value="1" {{ ($settings['send_invoice_email'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                    </ul>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-insurance">
                <div class="ss-panel-card">
                    <h4>Insurance / Claims Settings</h4>
                    <p class="ss-panel-sub">HMO and insurance claim preferences.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field"><label>Claim Number Format</label><input type="text" class="ss-input" name="claim_number_format" value="{{ $settings['claim_number_format'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>Default Insurance Provider</label><select class="ss-input" name="default_insurance_provider"><option {{ ($settings['default_insurance_provider'] ?? '') === 'PhilHealth' ? 'selected' : '' }}>PhilHealth</option></select></div>
                        <div class="ss-form-field"><label>Claim Submission Deadline</label><select class="ss-input" name="claim_submission_deadline"><option {{ ($settings['claim_submission_deadline'] ?? '') === '60' ? 'selected' : '' }}>60 Days from Discharge</option></select></div>
                        <div class="ss-form-field"><label>Appeal Window</label><select class="ss-input" name="appeal_window"><option {{ ($settings['appeal_window'] ?? '') === '15' ? 'selected' : '' }}>15 Days</option></select></div>
                    </div>
                    <ul class="ss-feature-list">
                        <li><div><strong>Auto-submit eligible claims</strong><span>Submit claims automatically once documents are complete</span></div><label class="ss-switch"><input type="checkbox" name="auto_submit_claims" value="1" {{ ($settings['auto_submit_claims'] ?? '0') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        <li><div><strong>Require document verification before submission</strong><span>Block submission until all required documents are verified</span></div><label class="ss-switch"><input type="checkbox" name="require_document_verification" value="1" {{ ($settings['require_document_verification'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        <li><div><strong>Notify patient on claim status change</strong><span>SMS/Email when a claim moves to a new status</span></div><label class="ss-switch"><input type="checkbox" name="notify_claim_status" value="1" {{ ($settings['notify_claim_status'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                    </ul>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-documents">
                <div class="ss-panel-card">
                    <h4>Document Settings</h4>
                    <p class="ss-panel-sub">Document templates and file preferences.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field"><label>Max File Size per Upload</label><select class="ss-input" name="max_file_size"><option {{ ($settings['max_file_size'] ?? '') === '10' ? 'selected' : '' }}>10 MB</option></select></div>
                        <div class="ss-form-field"><label>Allowed File Types</label><input type="text" class="ss-input" name="allowed_file_types" value="{{ $settings['allowed_file_types'] ?? '' }}"></div>
                        <div class="ss-form-field"><label>Document Retention Period</label><select class="ss-input" name="document_retention_period"><option {{ ($settings['document_retention_period'] ?? '') === '7' ? 'selected' : '' }}>7 Years</option></select></div>
                        <div class="ss-form-field"><label>Default Watermark</label><select class="ss-input" name="default_watermark"><option {{ ($settings['default_watermark'] ?? '') === 'Hospital Logo + Timestamp' ? 'selected' : '' }}>Hospital Logo + Timestamp</option></select></div>
                    </div>
                    <ul class="ss-feature-list">
                        <li><div><strong>Require verification for uploaded documents</strong><span>Staff must mark documents Verified before use in claims</span></div><label class="ss-switch"><input type="checkbox" name="require_document_verification" value="1" {{ ($settings['require_document_verification'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        <li><div><strong>Auto-flag documents nearing expiration</strong><span>Flag documents 14 days before expiry</span></div><label class="ss-switch"><input type="checkbox" name="auto_flag_expiring_documents" value="1" {{ ($settings['auto_flag_expiring_documents'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                    </ul>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-integrations">
                <div class="ss-panel-card">
                    <h4>Integrations</h4>
                    <p class="ss-panel-sub">Third-party services and API settings.</p>
                    <ul class="ss-integration-list">
                        <li><span class="icon green"><i class="fa-solid fa-hand-holding-medical"></i></span><div><strong>PhilHealth eClaims</strong><span>Direct claims submission API</span></div><span class="tag connected">Connected</span></li>
                        <li><span class="icon blue"><i class="fa-solid fa-comment-sms"></i></span><div><strong>SMS Gateway (Twilio)</strong><span>Patient SMS notifications</span></div><span class="tag connected">Connected</span></li>
                        <li><span class="icon violet"><i class="fa-regular fa-envelope"></i></span><div><strong>SMTP Email Server</strong><span>smtp.hospital.com</span></div><span class="tag connected">Connected</span></li>
                        <li><span class="icon orange"><i class="fa-brands fa-aws"></i></span><div><strong>Amazon S3 (Backup Storage)</strong><span>us-east-1</span></div><span class="tag connected">Connected</span></li>
                        <li><span class="icon"><i class="fa-solid fa-flask"></i></span><div><strong>Laboratory Information System</strong><span>Third-party LIS integration</span></div><span class="tag disconnected">Not Connected</span></li>
                    </ul>
                    <div class="ss-api-box">
                        <p><strong>API Access</strong> &mdash; Enable API for third-party integrations</p>
                        <label class="ss-switch"><input type="checkbox" name="feature_api_access_integrations" value="1" {{ ($settings['feature_api_access'] ?? '1') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-maintenance">
                <div class="ss-panel-grid">
                    <div class="ss-panel-card">
                        <h4>System Logs &amp; Cleanup</h4>
                        <ul class="ss-kv-list">
                            <li><i class="fa-regular fa-file-lines"></i><span>Log Retention Period</span><strong>{{ $settings['log_retention_period'] ?? '365' }} days</strong></li>
                            <li><i class="fa-solid fa-trash-can"></i><span>Auto-purge temp files</span><strong>{{ $settings['auto_purge_temp_files'] ?? 'Weekly' }}</strong></li>
                            <li><i class="fa-solid fa-clock-rotate-left"></i><span>Cache lifetime</span><strong>{{ $settings['cache_lifetime'] ?? '24' }} hours</strong></li>
                        </ul>
                    </div>
                    <div class="ss-panel-card">
                        <h4>Maintenance Mode</h4>
                        <p class="ss-panel-sub">Take the system offline for scheduled maintenance.</p>
                        <div class="ss-form-grid one-col">
                            <div class="ss-form-field"><label>Scheduled Window</label><input type="text" class="ss-input" name="maintenance_scheduled_window" value="{{ $settings['maintenance_scheduled_window'] ?? '' }}"></div>
                            <div class="ss-form-field"><label>Maintenance Message</label><input type="text" class="ss-input" name="maintenance_message" value="{{ $settings['maintenance_message'] ?? '' }}"></div>
                        </div>
                        <ul class="ss-feature-list">
                            <li><div><strong>Maintenance Mode</strong><span>Put system in maintenance mode</span></div><label class="ss-switch"><input type="checkbox" name="maintenance_mode" value="1" {{ ($settings['maintenance_mode'] ?? '0') == '1' ? 'checked' : '' }}><span class="ss-slider"></span></label></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-appearance">
                <div class="ss-panel-card">
                    <h4>Appearance</h4>
                    <p class="ss-panel-sub">Theme, colors and interface preferences.</p>

                    <p class="ss-field-label">Accent Color</p>
                    <div class="ss-color-swatches">
                        <span class="swatch {{ ($settings['accent_color'] ?? '#0AA66A') === '#0AA66A' ? 'active' : '' }}" style="background:#0AA66A;" data-color="#0AA66A"></span>
                        <span class="swatch {{ ($settings['accent_color'] ?? '') === '#2563EB' ? 'active' : '' }}" style="background:#2563EB;" data-color="#2563EB"></span>
                        <span class="swatch {{ ($settings['accent_color'] ?? '') === '#7C5CFC' ? 'active' : '' }}" style="background:#7C5CFC;" data-color="#7C5CFC"></span>
                        <span class="swatch {{ ($settings['accent_color'] ?? '') === '#D97706' ? 'active' : '' }}" style="background:#D97706;" data-color="#D97706"></span>
                        <span class="swatch {{ ($settings['accent_color'] ?? '') === '#DC2626' ? 'active' : '' }}" style="background:#DC2626;" data-color="#DC2626"></span>
                        <span class="swatch {{ ($settings['accent_color'] ?? '') === '#0AA6C9' ? 'active' : '' }}" style="background:#0AA6C9;" data-color="#0AA6C9"></span>
                    </div>
                    <input type="hidden" name="accent_color" id="ss-accent-color" value="{{ $settings['accent_color'] ?? '#0AA66A' }}">

                    <div class="ss-form-grid" style="margin-top:20px;">
                        <div class="ss-form-field"><label>Interface Theme</label><select class="ss-input" name="interface_theme"><option {{ ($settings['interface_theme'] ?? '') === 'Light' ? 'selected' : '' }}>Light</option><option {{ ($settings['interface_theme'] ?? '') === 'Dark' ? 'selected' : '' }}>Dark</option><option {{ ($settings['interface_theme'] ?? '') === 'System Default' ? 'selected' : '' }}>System Default</option></select></div>
                        <div class="ss-form-field"><label>Sidebar Style</label><select class="ss-input" name="sidebar_style"><option {{ ($settings['sidebar_style'] ?? '') === 'Expanded' ? 'selected' : '' }}>Expanded</option><option {{ ($settings['sidebar_style'] ?? '') === 'Collapsed by default' ? 'selected' : '' }}>Collapsed by default</option></select></div>
                        <div class="ss-form-field"><label>Font Size</label><select class="ss-input" name="font_size"><option {{ ($settings['font_size'] ?? '') === 'Default' ? 'selected' : '' }}>Default</option><option {{ ($settings['font_size'] ?? '') === 'Large' ? 'selected' : '' }}>Large</option><option {{ ($settings['font_size'] ?? '') === 'Extra Large' ? 'selected' : '' }}>Extra Large</option></select></div>
                        <div class="ss-form-field"><label>Table Density</label><select class="ss-input" name="table_density"><option {{ ($settings['table_density'] ?? '') === 'Comfortable' ? 'selected' : '' }}>Comfortable</option><option {{ ($settings['table_density'] ?? '') === 'Compact' ? 'selected' : '' }}>Compact</option></select></div>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-localization">
                <div class="ss-panel-card">
                    <h4>Localization</h4>
                    <p class="ss-panel-sub">Language, date, time and currency preferences.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field"><label>System Language</label><select class="ss-input" name="system_language"><option {{ ($settings['system_language'] ?? '') === 'English (US)' ? 'selected' : '' }}>English (US)</option><option {{ ($settings['system_language'] ?? '') === 'Filipino' ? 'selected' : '' }}>Filipino</option></select></div>
                        <div class="ss-form-field"><label>Timezone</label><select class="ss-input" name="timezone_loc"><option {{ ($settings['timezone'] ?? '') === 'Asia/Manila' ? 'selected' : '' }}>(GMT+8) Asia/Manila</option></select></div>
                        <div class="ss-form-field"><label>Date Format</label><select class="ss-input" name="date_format_loc"><option {{ ($settings['date_format'] ?? '') === 'MMM DD, YYYY' ? 'selected' : '' }}>MMM DD, YYYY</option><option {{ ($settings['date_format'] ?? '') === 'DD/MM/YYYY' ? 'selected' : '' }}>DD/MM/YYYY</option><option {{ ($settings['date_format'] ?? '') === 'MM/DD/YYYY' ? 'selected' : '' }}>MM/DD/YYYY</option></select></div>
                        <div class="ss-form-field"><label>Time Format</label><select class="ss-input" name="time_format_loc"><option {{ ($settings['time_format'] ?? '') === '12 Hour' ? 'selected' : '' }}>12 Hour (hh:mm AM/PM)</option><option {{ ($settings['time_format'] ?? '') === '24 Hour' ? 'selected' : '' }}>24 Hour</option></select></div>
                        <div class="ss-form-field"><label>Currency</label><select class="ss-input" name="currency_loc"><option {{ ($settings['currency'] ?? '') === 'PHP (₱)' ? 'selected' : '' }}>Philippine Peso (PHP) &ndash; &#8369;</option></select></div>
                        <div class="ss-form-field"><label>First Day of Week</label><select class="ss-input" name="first_day_of_week"><option {{ ($settings['first_day_of_week'] ?? '') === 'Sunday' ? 'selected' : '' }}>Sunday</option><option {{ ($settings['first_day_of_week'] ?? '') === 'Monday' ? 'selected' : '' }}>Monday</option></select></div>
                        <div class="ss-form-field"><label>Number Format</label><select class="ss-input" name="number_format"><option {{ ($settings['number_format'] ?? '') === '1,234.56' ? 'selected' : '' }}>1,234.56</option><option {{ ($settings['number_format'] ?? '') === '1.234,56' ? 'selected' : '' }}>1.234,56</option></select></div>
                        <div class="ss-form-field"><label>Measurement Units</label><select class="ss-input" name="measurement_units"><option {{ ($settings['measurement_units'] ?? '') === 'Metric (kg, cm)' ? 'selected' : '' }}>Metric (kg, cm)</option><option {{ ($settings['measurement_units'] ?? '') === 'Imperial (lb, in)' ? 'selected' : '' }}>Imperial (lb, in)</option></select></div>
                    </div>
                </div>
            </div>

        </div>

    </div>

    <div class="ss-footer-bar">
        <span>Last Updated: May 31, 2026 02:20 PM by Administrator</span>
        <span>All times are in Asia/Manila (GMT+8)</span>
        <span class="right">Changes are logged in <a href="{{ route('admin.activity-logs') }}">Activity Logs</a></span>
    </div>

    </form>

@endsection

@push('scripts')
    <script src="{{ asset('assets/js/system-settings.js') }}"></script>
@endpush