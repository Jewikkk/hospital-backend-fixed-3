<div class="navbar-left">
    <button class="sidebar-toggle-btn" id="sidebarToggleBtn" type="button" aria-label="Toggle sidebar" title="Toggle sidebar">
        <i class="fa-solid fa-bars"></i>
    </button>
    <h5 class="navbar-page-title">@yield('title', 'Dashboard')</h5>
</div>

<div class="navbar-right">

    <div class="search-box">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" placeholder="Search...">
    </div>

    @php
        $notifInApp = \App\Services\NotificationSettings::inApp();
        $recentNotifs = \App\Services\NotificationSettings::bellItems(3);
        $unreadCount = \App\Services\NotificationSettings::badgeCount();
    @endphp
    <div class="nav-dropdown-wrap" style="position:relative;">
        <button class="nav-btn" id="notifBellBtn" data-no-global-action aria-label="Notifications" title="Notifications">
            <i class="fa-regular fa-bell"></i>
            @if($unreadCount > 0)
                <span class="nav-badge">{{ min($unreadCount, 9) }}</span>
            @endif
        </button>
        <div class="nav-dropdown" id="notifDropdown" style="display:none;position:absolute;right:0;top:44px;width:320px;background:#fff;border:1px solid var(--border-lighter,#e5e7eb);border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,0.12);z-index:1050;padding:12px;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                <strong style="font-size:13px;">Notifications</strong>
                <a href="{{ route('admin.activity-logs') }}" style="font-size:11px;color:var(--primary,#0AA66A);">View all</a>
            </div>
            @if(!$notifInApp)
                <p style="margin:8px 0;font-size:12px;color:#64748b;">In-app notifications are disabled in System Settings.</p>
            @else
                @forelse($recentNotifs as $notif)
                    <div style="padding:8px 0;border-bottom:1px solid #f1f5f9;">
                        <p style="margin:0;font-size:12px;font-weight:600;color:#1e293b;">{{ $notif->action }}</p>
                        <small style="color:#64748b;">{{ $notif->module }} • {{ $notif->logged_at ? \Carbon\Carbon::parse($notif->logged_at)->diffForHumans() : '' }}</small>
                    </div>
                @empty
                    <p style="margin:8px 0;font-size:12px;color:#64748b;">No new notifications.</p>
                @endforelse
                <p style="margin:8px 0 0;font-size:11px;color:#94a3b8;">You have {{ $unreadCount }} pending claims requiring review.</p>
            @endif
        </div>
    </div>
    <div class="nav-dropdown-wrap" style="position:relative;">
        <button class="nav-btn" id="notifMailBtn" data-no-global-action aria-label="Messages" title="Messages">
            <i class="fa-regular fa-envelope"></i>
        </button>
        <div class="nav-dropdown" id="mailDropdown" style="display:none;position:absolute;right:0;top:44px;width:300px;background:#fff;border:1px solid var(--border-lighter,#e5e7eb);border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,0.12);z-index:1050;padding:16px;text-align:center;">
            <i class="fa-regular fa-envelope" style="font-size:24px;color:#94a3b8;margin-bottom:8px;display:block;"></i>
            <p style="margin:0;font-size:13px;font-weight:600;">No new messages</p>
            <small style="color:#64748b;">Messages from patients and staff will appear here.</small><br>
            <a href="{{ route('admin.activity-logs') }}" style="font-size:12px;color:var(--primary,#0AA66A);margin-top:8px;display:inline-block;">View activity logs</a>
        </div>
    </div>

    <div class="profile">
        <img src="https://ui-avatars.com/api/?name={{ auth()->user()->name ?? 'Admin' }}&background=0AA66A&color=fff" alt="Profile">
        <div>
            <h6>{{ auth()->user()->name ?? 'Administrator' }}</h6>
            <small>{{ auth()->user()->role ?? 'System Administrator' }}</small>
        </div>
    </div>

</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    function toggleDropdown(btnId, dropdownId, otherId) {
        var btn = document.getElementById(btnId);
        var dd = document.getElementById(dropdownId);
        var other = document.getElementById(otherId);
        if (!btn || !dd) return;
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var isHidden = dd.style.display === 'none' || dd.style.display === '';
            if (other) other.style.display = 'none';
            dd.style.display = isHidden ? 'block' : 'none';
        });
    }
    toggleDropdown('notifBellBtn', 'notifDropdown', 'mailDropdown');
    toggleDropdown('notifMailBtn', 'mailDropdown', 'notifDropdown');
    document.addEventListener('click', function() {
        var a = document.getElementById('notifDropdown');
        var b = document.getElementById('mailDropdown');
        if (a) a.style.display = 'none';
        if (b) b.style.display = 'none';
    });
});
</script>