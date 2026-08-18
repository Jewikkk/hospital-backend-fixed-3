@extends('layouts.app')

@section('title', 'System Settings')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/pages/system-settings.css') }}">
@endpush

@section('content')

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
            <button class="btn-ss-outline"><i class="fa-solid fa-arrows-rotate"></i> Reset to Default</button>
            <button class="btn-ss-primary"><i class="fa-solid fa-check"></i> Save Changes</button>
        </div>
    </div>

    <p class="ss-subtitle">Configure and manage system preferences, security, notifications, and hospital information.</p>

    <div class="ss-main-grid">

        <nav class="ss-nav">
            <button class="ss-nav-item active" data-ss-tab="general">
                <span class="icon"><i class="fa-solid fa-sliders"></i></span>
                <span class="text"><strong>General Settings</strong><small>Basic system information and preferences</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="hospital">
                <span class="icon"><i class="fa-regular fa-hospital"></i></span>
                <span class="text"><strong>Hospital Information</strong><small>Hospital profile and contact details</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="security">
                <span class="icon"><i class="fa-solid fa-user-lock"></i></span>
                <span class="text"><strong>User &amp; Security</strong><small>Authentication, password policy, session</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="roles">
                <span class="icon"><i class="fa-solid fa-user-group"></i></span>
                <span class="text"><strong>Roles &amp; Permissions</strong><small>Access control and module permissions</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="notifications">
                <span class="icon"><i class="fa-regular fa-bell"></i></span>
                <span class="text"><strong>Notifications</strong><small>Email, SMS and system notifications</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="billing">
                <span class="icon"><i class="fa-regular fa-credit-card"></i></span>
                <span class="text"><strong>Billing Settings</strong><small>Billing preferences and invoice settings</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="insurance">
                <span class="icon"><i class="fa-solid fa-shield-halved"></i></span>
                <span class="text"><strong>Insurance / Claims Settings</strong><small>HMO and insurance claim preferences</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="documents">
                <span class="icon"><i class="fa-regular fa-file-lines"></i></span>
                <span class="text"><strong>Document Settings</strong><small>Document templates and file preferences</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="integrations">
                <span class="icon"><i class="fa-solid fa-plug"></i></span>
                <span class="text"><strong>Integrations</strong><small>Third-party services and API settings</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="maintenance">
                <span class="icon"><i class="fa-solid fa-gear"></i></span>
                <span class="text"><strong>System Maintenance</strong><small>System logs, cleanup and maintenance</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="appearance">
                <span class="icon"><i class="fa-solid fa-palette"></i></span>
                <span class="text"><strong>Appearance</strong><small>Theme, colors and interface preferences</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
            <button class="ss-nav-item" data-ss-tab="localization">
                <span class="icon"><i class="fa-solid fa-globe"></i></span>
                <span class="text"><strong>Localization</strong><small>Language, date, time and currency</small></span>
                <i class="fa-solid fa-chevron-right"></i>
            </button>
        </nav>

        <div class="ss-content-col">

            <div class="ss-status-strip">
                <div class="ss-status-card">
                    <span class="icon blue"><i class="fa-solid fa-desktop"></i></span>
                    <p>System Status</p><strong>Operational</strong>
                    <span class="ss-status-sub"><span class="dot"></span> All systems are running normally</span>
                </div>
                <div class="ss-status-card">
                    <span class="icon violet"><i class="fa-solid fa-layer-group"></i></span>
                    <p>Current Version</p><strong>v2.3.1</strong>
                    <span class="ss-status-sub">Last updated on May 01, 2026</span>
                </div>
                <div class="ss-status-card">
                    <span class="icon green"><i class="fa-solid fa-database"></i></span>
                    <p>Database Status</p><strong>Connected</strong>
                    <span class="ss-status-sub">MySQL 8.0.32</span>
                </div>
                <div class="ss-status-card">
                    <span class="icon cyan"><i class="fa-solid fa-cloud-arrow-up"></i></span>
                    <p>Backup Status</p><strong>Up to date</strong>
                    <span class="ss-status-sub">Last backup: Today 02:30 AM</span>
                </div>
                <div class="ss-status-card">
                    <span class="icon navy"><i class="fa-solid fa-shield-halved"></i></span>
                    <p>License</p><strong>Premium</strong>
                    <span class="ss-status-sub">Valid until May 01, 2027</span>
                </div>
            </div>

            <div class="ss-panel active" id="ss-panel-general">

                <div class="ss-panel-grid">

                    <div class="ss-panel-card wide">
                        <h4>General Settings</h4>

                        <div class="ss-form-grid">
                            <div class="ss-form-field"><label>System Name</label><input type="text" class="ss-input" value="HIMS - Hospital Information Management System"></div>
                            <div class="ss-form-field"><label>System Short Name</label><input type="text" class="ss-input" value="HIMS"></div>
                            <div class="ss-form-field"><label>Default Dashboard</label><select class="ss-input"><option>Executive Dashboard</option></select></div>
                            <div class="ss-form-field"><label>Items Per Page</label><select class="ss-input"><option>10</option><option>25</option><option>50</option></select></div>
                            <div class="ss-form-field"><label>Date Format</label><select class="ss-input"><option>May 31, 2026 (MMM DD, YYYY)</option></select></div>
                            <div class="ss-form-field"><label>Time Format</label><select class="ss-input"><option>12 Hour (hh:mm AM/PM)</option><option>24 Hour</option></select></div>
                            <div class="ss-form-field"><label>Timezone</label><select class="ss-input"><option>(GMT+8) Asia/Manila</option></select></div>
                            <div class="ss-form-field"><label>Currency</label><select class="ss-input"><option>Philippine Peso (PHP) &ndash; &#8369;</option></select></div>
                            <div class="ss-form-field"><label>Session Timeout</label><select class="ss-input"><option>30 Minutes</option></select></div>
                            <div class="ss-form-field"><label>Max Login Attempts</label><select class="ss-input"><option>5 Attempts</option></select></div>
                        </div>

                        <div class="ss-upload-grid">
                            <div class="ss-upload-field">
                                <label>System Logo</label>
                                <div class="ss-upload-row">
                                    <div class="ss-logo-preview"><i class="fa-solid fa-hospital"></i><span>HIMS</span></div>
                                    <div class="ss-upload-box"><i class="fa-solid fa-cloud-arrow-up"></i><p>Click to upload</p><span>or drag and drop<br>PNG, JPG (Max 2MB)</span></div>
                                </div>
                            </div>
                            <div class="ss-upload-field">
                                <label>Favicon</label>
                                <div class="ss-upload-row">
                                    <div class="ss-logo-preview small"><i class="fa-solid fa-hospital"></i></div>
                                    <div class="ss-upload-box"><i class="fa-solid fa-cloud-arrow-up"></i><p>Click to upload</p><span>or drag and drop<br>ICO, PNG (Max 1MB)</span></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ss-panel-card">
                        <h4>System Features</h4>
                        <p class="ss-panel-sub">Enable or disable system modules and features.</p>

                        <ul class="ss-feature-list">
                            <li><div><strong>Electronic Medical Records (EMR)</strong><span>Enable EMR modules</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Billing &amp; Discharge Management</strong><span>Enable billing and discharge modules</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Insurance Claims Management</strong><span>Enable insurance claims modules</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Healthcare Analytics &amp; Dashboard</strong><span>Enable analytics and dashboard</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Readmission Intelligence</strong><span>Enable predictive readmission risk</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Notifications (Email/SMS)</strong><span>Enable system notifications</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>API Access</strong><span>Enable API for third-party integrations</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Maintenance Mode</strong><span>Put system in maintenance mode</span></div><label class="ss-switch"><input type="checkbox"><span class="ss-slider"></span></label></li>
                        </ul>

                        <a href="#" class="ss-manage-link" data-ss-goto="roles">Manage Feature Access <i class="fa-solid fa-arrow-right"></i></a>
                    </div>

                </div>

                <div class="ss-panel-row-3">

                    <div class="ss-panel-card">
                        <h4>Password Policy</h4>
                        <p class="ss-panel-sub">Configure password requirements for all users.</p>
                        <ul class="ss-kv-list">
                            <li><i class="fa-solid fa-ruler"></i><span>Minimum length</span><strong>8 characters</strong></li>
                            <li><i class="fa-solid fa-a"></i><span>Require uppercase letters</span><strong>Enabled</strong></li>
                            <li><i class="fa-solid fa-a"></i><span>Require lowercase letters</span><strong>Enabled</strong></li>
                            <li><i class="fa-solid fa-hashtag"></i><span>Require numbers</span><strong>Enabled</strong></li>
                            <li><i class="fa-solid fa-asterisk"></i><span>Require special characters</span><strong>Enabled</strong></li>
                            <li><i class="fa-regular fa-clock"></i><span>Password expiration</span><strong>90 days</strong></li>
                            <li><i class="fa-solid fa-rotate-left"></i><span>Prevent password reuse</span><strong>5 passwords</strong></li>
                        </ul>
                        <a href="#" class="ss-manage-link" data-ss-goto="security">Edit Password Policy <i class="fa-solid fa-arrow-right"></i></a>
                    </div>

                    <div class="ss-panel-card">
                        <h4>Security Settings</h4>
                        <p class="ss-panel-sub">Configure security and access control settings.</p>
                        <ul class="ss-kv-list">
                            <li><i class="fa-solid fa-fingerprint"></i><span>Two-Factor Authentication (MFA)</span><strong>Required for Admins</strong></li>
                            <li><i class="fa-solid fa-lock"></i><span>Account Lockout Duration</span><strong>30 minutes</strong></li>
                            <li><i class="fa-regular fa-clock"></i><span>Idle Session Timeout</span><strong>30 minutes</strong></li>
                            <li><i class="fa-solid fa-network-wired"></i><span>IP Restriction</span><strong>Disabled</strong></li>
                            <li><i class="fa-solid fa-user-group"></i><span>Allow concurrent sessions</span><strong>3 sessions</strong></li>
                            <li><i class="fa-regular fa-file-lines"></i><span>Audit Log Retention</span><strong>365 days</strong></li>
                        </ul>
                        <a href="#" class="ss-manage-link" data-ss-goto="security">Manage Security Settings <i class="fa-solid fa-arrow-right"></i></a>
                    </div>

                    <div class="ss-panel-card">
                        <h4>Email Settings</h4>
                        <p class="ss-panel-sub">Configure email server for system notifications.</p>
                        <ul class="ss-kv-list plain">
                            <li><span>Mail Driver</span><strong>SMTP</strong></li>
                            <li><span>SMTP Host</span><strong>smtp.hospital.com</strong></li>
                            <li><span>SMTP Port</span><strong>587</strong></li>
                            <li><span>Encryption</span><strong>TLS</strong></li>
                            <li><span>From Email</span><strong>no-reply@hospital.com</strong></li>
                            <li><span>From Name</span><strong>HIMS System</strong></li>
                        </ul>
                        <a href="#" class="ss-manage-link" data-ss-goto="notifications">Test Email Configuration <i class="fa-solid fa-arrow-right"></i></a>
                    </div>

                </div>

            </div>

            <div class="ss-panel" id="ss-panel-hospital">
                <div class="ss-panel-card">
                    <h4>Hospital Information</h4>
                    <p class="ss-panel-sub">Hospital profile, contact details, and accreditation shown on receipts, reports, and letterheads.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field wide"><label>Hospital Name</label><input type="text" class="ss-input" value="City Care General Hospital"></div>
                        <div class="ss-form-field"><label>Hospital Type</label><select class="ss-input"><option>Private Tertiary Hospital</option></select></div>
                        <div class="ss-form-field"><label>Bed Capacity</label><input type="text" class="ss-input" value="350"></div>
                        <div class="ss-form-field wide"><label>Address</label><input type="text" class="ss-input" value="123 Healthcare Ave., Medical City, PH 1000"></div>
                        <div class="ss-form-field"><label>Contact Number</label><input type="text" class="ss-input" value="(02) 8123-4567"></div>
                        <div class="ss-form-field"><label>Email Address</label><input type="text" class="ss-input" value="info@citycare.hospital.com"></div>
                        <div class="ss-form-field"><label>TIN</label><input type="text" class="ss-input" value="000-123-456-000"></div>
                        <div class="ss-form-field"><label>PhilHealth Accreditation No.</label><input type="text" class="ss-input" value="PH-ACC-2024-1123"></div>
                        <div class="ss-form-field"><label>DOH License No.</label><input type="text" class="ss-input" value="DOH-LIC-98213"></div>
                        <div class="ss-form-field"><label>License Expiry</label><input type="text" class="ss-input" value="Dec 31, 2026"></div>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-security">
                <div class="ss-panel-grid">
                    <div class="ss-panel-card">
                        <h4>Authentication</h4>
                        <ul class="ss-feature-list">
                            <li><div><strong>Require MFA for Administrators</strong><span>Mandatory two-factor authentication</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Require MFA for Clinical Staff</strong><span>Applies to physicians and nurses</span></div><label class="ss-switch"><input type="checkbox"><span class="ss-slider"></span></label></li>
                            <li><div><strong>Single Sign-On (SSO)</strong><span>Allow login via hospital SSO provider</span></div><label class="ss-switch"><input type="checkbox"><span class="ss-slider"></span></label></li>
                            <li><div><strong>Remember Device (30 days)</strong><span>Skip MFA on trusted devices</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                        </ul>
                    </div>
                    <div class="ss-panel-card">
                        <h4>Session &amp; Access</h4>
                        <div class="ss-form-grid one-col">
                            <div class="ss-form-field"><label>Idle Session Timeout</label><select class="ss-input"><option>30 Minutes</option></select></div>
                            <div class="ss-form-field"><label>Max Concurrent Sessions</label><select class="ss-input"><option>3 sessions</option></select></div>
                            <div class="ss-form-field"><label>Account Lockout Duration</label><select class="ss-input"><option>30 Minutes</option></select></div>
                            <div class="ss-form-field"><label>IP Restriction</label><select class="ss-input"><option>Disabled</option><option>Enabled</option></select></div>
                        </div>
                    </div>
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
                            <li><div><strong>Email Notifications</strong><span>System, billing, and claims alerts</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>SMS Notifications</strong><span>Critical alerts and OTP codes</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>In-App Notifications</strong><span>Bell icon notification center</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Daily Digest Email</strong><span>Summary of key activities each morning</span></div><label class="ss-switch"><input type="checkbox"><span class="ss-slider"></span></label></li>
                        </ul>
                    </div>
                    <div class="ss-panel-card">
                        <h4>Alert Triggers</h4>
                        <ul class="ss-feature-list">
                            <li><div><strong>Critical security events</strong><span>Locked accounts, permission changes</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>High-risk readmission alerts</strong><span>Patients flagged &ge;70% risk score</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Backup failures</strong><span>Notify administrators immediately</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                            <li><div><strong>Low storage warnings</strong><span>Alert when storage exceeds 80%</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-billing">
                <div class="ss-panel-card">
                    <h4>Billing Settings</h4>
                    <p class="ss-panel-sub">Billing preferences and invoice settings.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field"><label>Invoice Number Prefix</label><input type="text" class="ss-input" value="INV-"></div>
                        <div class="ss-form-field"><label>Receipt Number Prefix</label><input type="text" class="ss-input" value="RCPT-"></div>
                        <div class="ss-form-field"><label>Default Tax Rate (VAT)</label><input type="text" class="ss-input" value="12%"></div>
                        <div class="ss-form-field"><label>Rounding Method</label><select class="ss-input"><option>Round to nearest &#8369;0.01</option></select></div>
                        <div class="ss-form-field"><label>Default Payment Terms</label><select class="ss-input"><option>Due upon discharge</option></select></div>
                        <div class="ss-form-field"><label>Late Payment Grace Period</label><select class="ss-input"><option>7 Days</option></select></div>
                    </div>
                    <ul class="ss-feature-list">
                        <li><div><strong>Auto-generate receipt on full payment</strong><span>Skip manual receipt creation step</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                        <li><div><strong>Send invoice copy to patient email</strong><span>Automatically email invoices when generated</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                    </ul>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-insurance">
                <div class="ss-panel-card">
                    <h4>Insurance / Claims Settings</h4>
                    <p class="ss-panel-sub">HMO and insurance claim preferences.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field"><label>Claim Number Format</label><input type="text" class="ss-input" value="CLM-YYYY-####"></div>
                        <div class="ss-form-field"><label>Default Insurance Provider</label><select class="ss-input"><option>PhilHealth</option></select></div>
                        <div class="ss-form-field"><label>Claim Submission Deadline</label><select class="ss-input"><option>60 Days from Discharge</option></select></div>
                        <div class="ss-form-field"><label>Appeal Window</label><select class="ss-input"><option>15 Days</option></select></div>
                    </div>
                    <ul class="ss-feature-list">
                        <li><div><strong>Auto-submit eligible claims</strong><span>Submit claims automatically once documents are complete</span></div><label class="ss-switch"><input type="checkbox"><span class="ss-slider"></span></label></li>
                        <li><div><strong>Require document verification before submission</strong><span>Block submission until all required documents are verified</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                        <li><div><strong>Notify patient on claim status change</strong><span>SMS/Email when a claim moves to a new status</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                    </ul>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-documents">
                <div class="ss-panel-card">
                    <h4>Document Settings</h4>
                    <p class="ss-panel-sub">Document templates and file preferences.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field"><label>Max File Size per Upload</label><select class="ss-input"><option>10 MB</option></select></div>
                        <div class="ss-form-field"><label>Allowed File Types</label><input type="text" class="ss-input" value="PDF, JPG, PNG, DOCX"></div>
                        <div class="ss-form-field"><label>Document Retention Period</label><select class="ss-input"><option>7 Years</option></select></div>
                        <div class="ss-form-field"><label>Default Watermark</label><select class="ss-input"><option>Hospital Logo + Timestamp</option></select></div>
                    </div>
                    <ul class="ss-feature-list">
                        <li><div><strong>Require verification for uploaded documents</strong><span>Staff must mark documents Verified before use in claims</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
                        <li><div><strong>Auto-flag documents nearing expiration</strong><span>Flag documents 14 days before expiry</span></div><label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label></li>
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
                        <label class="ss-switch"><input type="checkbox" checked><span class="ss-slider"></span></label>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-maintenance">
                <div class="ss-panel-grid">
                    <div class="ss-panel-card">
                        <h4>System Logs &amp; Cleanup</h4>
                        <ul class="ss-kv-list">
                            <li><i class="fa-regular fa-file-lines"></i><span>Log Retention Period</span><strong>365 days</strong></li>
                            <li><i class="fa-solid fa-trash-can"></i><span>Auto-purge temp files</span><strong>Weekly</strong></li>
                            <li><i class="fa-solid fa-clock-rotate-left"></i><span>Cache lifetime</span><strong>24 hours</strong></li>
                        </ul>
                        <button class="btn-ss-outline full-width"><i class="fa-solid fa-broom"></i> Clear System Cache Now</button>
                    </div>
                    <div class="ss-panel-card">
                        <h4>Maintenance Mode</h4>
                        <p class="ss-panel-sub">Take the system offline for scheduled maintenance.</p>
                        <div class="ss-form-grid one-col">
                            <div class="ss-form-field"><label>Scheduled Window</label><input type="text" class="ss-input" value="Not scheduled"></div>
                            <div class="ss-form-field"><label>Maintenance Message</label><input type="text" class="ss-input" value="HIMS is undergoing scheduled maintenance."></div>
                        </div>
                        <ul class="ss-feature-list">
                            <li><div><strong>Maintenance Mode</strong><span>Put system in maintenance mode</span></div><label class="ss-switch"><input type="checkbox"><span class="ss-slider"></span></label></li>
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
                        <span class="swatch active" style="background:#0AA66A;"></span>
                        <span class="swatch" style="background:#2563EB;"></span>
                        <span class="swatch" style="background:#7C5CFC;"></span>
                        <span class="swatch" style="background:#D97706;"></span>
                        <span class="swatch" style="background:#DC2626;"></span>
                        <span class="swatch" style="background:#0AA6C9;"></span>
                    </div>

                    <div class="ss-form-grid" style="margin-top:20px;">
                        <div class="ss-form-field"><label>Interface Theme</label><select class="ss-input"><option>Light</option><option>Dark</option><option>System Default</option></select></div>
                        <div class="ss-form-field"><label>Sidebar Style</label><select class="ss-input"><option>Expanded</option><option>Collapsed by default</option></select></div>
                        <div class="ss-form-field"><label>Font Size</label><select class="ss-input"><option>Default</option><option>Large</option><option>Extra Large</option></select></div>
                        <div class="ss-form-field"><label>Table Density</label><select class="ss-input"><option>Comfortable</option><option>Compact</option></select></div>
                    </div>
                </div>
            </div>

            <div class="ss-panel" id="ss-panel-localization">
                <div class="ss-panel-card">
                    <h4>Localization</h4>
                    <p class="ss-panel-sub">Language, date, time and currency preferences.</p>
                    <div class="ss-form-grid">
                        <div class="ss-form-field"><label>System Language</label><select class="ss-input"><option>English (US)</option><option>Filipino</option></select></div>
                        <div class="ss-form-field"><label>Timezone</label><select class="ss-input"><option>(GMT+8) Asia/Manila</option></select></div>
                        <div class="ss-form-field"><label>Date Format</label><select class="ss-input"><option>MMM DD, YYYY</option><option>DD/MM/YYYY</option><option>MM/DD/YYYY</option></select></div>
                        <div class="ss-form-field"><label>Time Format</label><select class="ss-input"><option>12 Hour (hh:mm AM/PM)</option><option>24 Hour</option></select></div>
                        <div class="ss-form-field"><label>Currency</label><select class="ss-input"><option>Philippine Peso (PHP) &ndash; &#8369;</option></select></div>
                        <div class="ss-form-field"><label>First Day of Week</label><select class="ss-input"><option>Sunday</option><option>Monday</option></select></div>
                        <div class="ss-form-field"><label>Number Format</label><select class="ss-input"><option>1,234.56</option><option>1.234,56</option></select></div>
                        <div class="ss-form-field"><label>Measurement Units</label><select class="ss-input"><option>Metric (kg, cm)</option><option>Imperial (lb, in)</option></select></div>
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

@endsection

@push('scripts')
    <script src="{{ asset('assets/js/system-settings.js') }}"></script>
@endpush