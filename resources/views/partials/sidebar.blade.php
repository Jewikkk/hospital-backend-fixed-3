@php
    $route = request()->route() ? request()->route()->getName() : '';
    $isEmr = str_starts_with($route, 'emr.');
    $isBilling = str_starts_with($route, 'billing.');
    $isClaims = str_starts_with($route, 'claims.');
    $isAnalytics = str_starts_with($route, 'analytics.');
    // Archive Center lives under Security & Administration.
    $isAdmin = str_starts_with($route, 'admin.') || $route === 'archive.center';
@endphp

@php
    // Shared settings cache: the sidebar is part of every staff page.
    $sbShort = \App\Services\SettingsCache::value('system_short_name', 'HIMS') ?: 'HIMS';
@endphp
<div class="sidebar-header">
    <div class="logo-box"><i class="fa-solid fa-hospital"></i></div>
    <div>
        <h5>{{ $sbShort }}</h5>
        <small>Hospital System</small>
    </div>
</div>

<nav class="sidebar-menu" aria-label="Main sidebar">

    <div class="nav-label">Workspace</div>

    <a class="menu-item {{ $route === 'dashboard' ? 'active' : '' }}" href="{{ route('dashboard') }}">
        <i class="fa-solid fa-house"></i>
        <span>Dashboard</span>
    </a>

    <!-- Accordion: Electronic Medical Records -->
    @auth
    @if(auth()->user()->canAccessModule('emr'))
    <div class="sidebar-accordion" data-accordion data-accordion-state="{{ $isEmr ? 'open' : 'closed' }}">
        <button class="menu-item menu-accordion-toggle {{ $isEmr ? 'active' : '' }}" type="button" data-accordion-toggle title="Electronic Medical Records" aria-expanded="{{ $isEmr ? 'true' : 'false' }}">
            <i class="fa-solid fa-notes-medical"></i>
            <span>Electronic Medical Records</span>
            <i class="fa-solid fa-chevron-down menu-accordion-chevron" aria-hidden="true"></i>
        </button>
        <ul class="submenu" data-accordion-panel>
            <li><a class="submenu-item {{ $route === 'emr.patient-registry' ? 'active' : '' }}" href="{{ route('emr.patient-registry') }}">Patient List</a></li>
            <li><a class="submenu-item {{ $route === 'emr.patient-records' ? 'active' : '' }}" href="{{ route('emr.patient-records') }}" title="Select a patient in the registry to view their records">Patient Records</a></li>
            <li><a class="submenu-item {{ $route === 'emr.admission-history' ? 'active' : '' }}" href="{{ route('emr.admission-history') }}">Admission History</a></li>
            <li><a class="submenu-item {{ $route === 'emr.medical-history' ? 'active' : '' }}" href="{{ route('emr.medical-history') }}" title="Select a patient in the registry to view their medical history">Medical History</a></li>
            <li><a class="submenu-item {{ $route === 'emr.laboratory-results' ? 'active' : '' }}" href="{{ route('emr.laboratory-results') }}">Laboratory Results</a></li>
            <li><a class="submenu-item {{ $route === 'emr.prescriptions' ? 'active' : '' }}" href="{{ route('emr.prescriptions') }}">Prescriptions</a></li>
            {{-- <li><a class="submenu-item {{ $route === 'emr.appointments' ? 'active' : '' }}" href="{{ route('emr.appointments') }}">Appointments</a></li> --}}
        </ul>
    </div>
    @endif
    @endauth

    <!-- Accordion: Billing & Discharge -->
    @auth
    @if(auth()->user()->canAccessModule('billing'))
    <div class="sidebar-accordion" data-accordion data-accordion-state="{{ $isBilling ? 'open' : 'closed' }}">
        <button class="menu-item menu-accordion-toggle {{ $isBilling ? 'active' : '' }}" type="button" data-accordion-toggle title="Billing &amp; Discharge" aria-expanded="{{ $isBilling ? 'true' : 'false' }}">
            <i class="fa-solid fa-file-invoice-dollar"></i>
            <span>Billing &amp; Discharge</span>
            <i class="fa-solid fa-chevron-down menu-accordion-chevron" aria-hidden="true"></i>
        </button>
        <ul class="submenu" data-accordion-panel>
            <li><a class="submenu-item {{ $route === 'billing.billing' ? 'active' : '' }}" href="{{ route('billing.billing') }}">Billing</a></li>
            <li><a class="submenu-item {{ $route === 'billing.payments' ? 'active' : '' }}" href="{{ route('billing.payments') }}">Payments</a></li>
            <li><a class="submenu-item {{ $route === 'billing.discharge-clearance' ? 'active' : '' }}" href="{{ route('billing.discharge-clearance') }}">Discharge Clearance</a></li>
            <li><a class="submenu-item {{ $route === 'billing.receipts' ? 'active' : '' }}" href="{{ route('billing.receipts') }}">Receipts</a></li>
            <li><a class="submenu-item {{ $route === 'billing.billing-reports' ? 'active' : '' }}" href="{{ route('billing.billing-reports') }}">Billing Reports</a></li>
            <li><a class="submenu-item {{ $route === 'billing.service-catalog.index' ? 'active' : '' }}" href="{{ route('billing.service-catalog.index') }}">Price List</a></li>
        </ul>
    </div>
    @endif
    @endauth

    <!-- Accordion: Insurance Claims -->
    @auth
    @if(auth()->user()->canAccessModule('claims'))
    <div class="sidebar-accordion" data-accordion data-accordion-state="{{ $isClaims ? 'open' : 'closed' }}">
        <button class="menu-item menu-accordion-toggle {{ $isClaims ? 'active' : '' }}" type="button" data-accordion-toggle title="Insurance Claims" aria-expanded="{{ $isClaims ? 'true' : 'false' }}">
            <i class="fa-solid fa-file-contract"></i>
            <span>Insurance Claims</span>
            <i class="fa-solid fa-chevron-down menu-accordion-chevron" aria-hidden="true"></i>
        </button>
        <ul class="submenu" data-accordion-panel>
            <li><a class="submenu-item {{ $route === 'claims.dashboard' ? 'active' : '' }}" href="{{ route('claims.dashboard') }}">Claims Dashboard</a></li>
            <li><a class="submenu-item {{ $route === 'claims.pending' ? 'active' : '' }}" href="{{ route('claims.pending') }}">Pending Claims</a></li>
            <li><a class="submenu-item {{ $route === 'claims.approved' ? 'active' : '' }}" href="{{ route('claims.approved') }}">Approved Claims</a></li>
            <li><a class="submenu-item {{ $route === 'claims.rejected' ? 'active' : '' }}" href="{{ route('claims.rejected') }}">Rejected Claims</a></li>
            <li><a class="submenu-item {{ $route === 'claims.documents' ? 'active' : '' }}" href="{{ route('claims.documents') }}">Claim Documents</a></li>
        </ul>
    </div>
    @endif
    @endauth

    <!-- Accordion: Healthcare Analytics -->
    @auth
    @if(auth()->user()->canAccessModule('analytics'))
    <div class="sidebar-accordion" data-accordion data-accordion-state="{{ $isAnalytics ? 'open' : 'closed' }}">
        <button class="menu-item menu-accordion-toggle {{ $isAnalytics ? 'active' : '' }}" type="button" data-accordion-toggle title="Healthcare Analytics" aria-expanded="{{ $isAnalytics ? 'true' : 'false' }}">
            <i class="fa-solid fa-chart-line"></i>
            <span>Healthcare Analytics</span>
            <i class="fa-solid fa-chevron-down menu-accordion-chevron" aria-hidden="true"></i>
        </button>
        <ul class="submenu" data-accordion-panel>
            <li><a class="submenu-item {{ $route === 'analytics.executive' ? 'active' : '' }}" href="{{ route('analytics.executive') }}">Executive Dashboard</a></li>
            <li><a class="submenu-item {{ $route === 'analytics.patient' ? 'active' : '' }}" href="{{ route('analytics.patient') }}">Patient Analytics</a></li>
            <li><a class="submenu-item {{ $route === 'analytics.financial' ? 'active' : '' }}" href="{{ route('analytics.financial') }}">Financial Analytics</a></li>
            <li><a class="submenu-item {{ $route === 'analytics.operational' ? 'active' : '' }}" href="{{ route('analytics.operational') }}">Operational Analytics</a></li>
            <li><a class="submenu-item {{ $route === 'analytics.readmission' ? 'active' : '' }}" href="{{ route('analytics.readmission') }}">Readmission Intelligence</a></li>
            <li><a class="submenu-item {{ $route === 'analytics.reports' ? 'active' : '' }}" href="{{ route('analytics.reports') }}">Reports</a></li>
        </ul>
    </div>
    @endif
    @endauth

    <!-- Accordion: Security & Administration -->
    @auth
    @if(auth()->user()->canAccessModule('admin'))
    <div class="sidebar-accordion" data-accordion data-accordion-state="{{ $isAdmin ? 'open' : 'closed' }}">
        <button class="menu-item menu-accordion-toggle {{ $isAdmin ? 'active' : '' }}" type="button" data-accordion-toggle title="Security &amp; Administration" aria-expanded="{{ $isAdmin ? 'true' : 'false' }}">
            <i class="fa-solid fa-user-shield"></i>
            <span>Security &amp; Administration</span>
            <i class="fa-solid fa-chevron-down menu-accordion-chevron" aria-hidden="true"></i>
        </button>
        <ul class="submenu" data-accordion-panel>
            <li><a class="submenu-item {{ $route === 'admin.users-roles' ? 'active' : '' }}" href="{{ route('admin.users-roles') }}">Users &amp; Roles</a></li>
            <li><a class="submenu-item {{ str_starts_with($route, 'admin.privacy.') ? 'active' : '' }}" href="{{ route('admin.privacy.index') }}">Privacy &amp; Data Protection</a></li>
            @php
                // Pending portal verifications, so staff see the queue without
                // opening the page. Counted here (not shared globally) because
                // only admins render this menu.
                try {
                    $portalPendingCount = \App\Models\PatientAccount::where('status', \App\Models\PatientAccount::STATUS_PENDING)->count();
                } catch (\Throwable $e) {
                    $portalPendingCount = 0;
                }
            @endphp
            <li><a class="submenu-item {{ $route === 'admin.privacy.accounts' ? 'active' : '' }}" href="{{ route('admin.privacy.accounts') }}">Portal Accounts @if ($portalPendingCount > 0)<span class="submenu-badge">{{ $portalPendingCount }}</span>@endif</a></li>
            {{-- Archive Center lives in Security & Administration: it is the
                 restricted, audited backstop for every module's archived
                 records. Each module's own restore route stays the write
                 path, so eligibility is re-checked and a reason is required
                 per record. --}}
            <li><a class="submenu-item {{ $route === 'archive.center' ? 'active' : '' }}" href="{{ route('archive.center') }}">Archive Center</a></li>
            <li><a class="submenu-item {{ $route === 'admin.insurance.index' ? 'active' : '' }}" href="{{ route('admin.insurance.index') }}">Insurance &amp; HMO</a></li>
            <li><a class="submenu-item {{ $route === 'admin.finance-outbox' ? 'active' : '' }}" href="{{ route('admin.finance-outbox') }}">FIN-CORE Outbox</a></li>
            <li><a class="submenu-item {{ $route === 'admin.activity-logs' ? 'active' : '' }}" href="{{ route('admin.activity-logs') }}">Activity Logs</a></li>
            <li><a class="submenu-item {{ $route === 'admin.system-settings' ? 'active' : '' }}" href="{{ route('admin.system-settings') }}">System Settings</a></li>
            <li><a class="submenu-item {{ $route === 'admin.backup-restore' ? 'active' : '' }}" href="{{ route('admin.backup-restore') }}">Backup &amp; Restore</a></li>
        </ul>
    </div>
    @endif
    @endauth

</nav>

<div class="sidebar-footer">
    <a href="{{ route('analytics.reports') }}" class="btn-export"><i class="fa-solid fa-file-export"></i> Export Report</a>
    <a href="#" class="btn-logout" onclick="event.preventDefault(); if (confirm('Are you sure you want to log out?')) { document.getElementById('logout-form').submit(); }"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    <a href="mailto:support@citycare.hospital.com" title="Contact support: support@citycare.hospital.com"><i class="fa-regular fa-circle-question"></i> Support</a>
    <form id="logout-form" method="POST" action="{{ route('logout') }}" class="d-none">@csrf</form>
</div>