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
        $recentNotifs = \App\Services\NotificationSettings::bellItems(5);
        $unreadCount = \App\Services\NotificationSettings::badgeCount();
    @endphp
    <div class="nav-dropdown-wrap">
        <button class="nav-btn" id="notifBellBtn" data-no-global-action aria-label="Notifications" title="Notifications">
            <i class="fa-regular fa-bell" id="notifBellIcon"></i>
            @if($unreadCount > 0)
                <span class="nav-badge" id="notifBadge">{{ min($unreadCount, 9) }}</span>
            @endif
            <span class="nav-live-dot" id="notifLiveDot" title="Live notifications" hidden></span>
        </button>
        <div class="nav-dropdown" id="notifDropdown" data-live-url="{{ route('notifications.live') }}">
            <div class="nav-dropdown-header">
                <strong class="nav-dropdown-title">Notifications <span class="nav-live-pill" id="notifLivePill" title="Auto-refreshes every 30 seconds">Live</span></strong>
                @if(auth()->check() && auth()->user()->canAccessModule('admin'))
                <a href="{{ route('admin.activity-logs') }}" class="nav-dropdown-link">View all</a>
                @endif
            </div>
            <div id="notifLiveList">
                @if(!$notifInApp)
                    <p class="nav-dropdown-empty" id="notifDisabledMsg">In-app notifications are disabled in System Settings.</p>
                @else
                    @forelse($recentNotifs as $notif)
                        <div class="nav-dropdown-item">
                            <p>{{ $notif->action }}</p>
                            <small>{{ $notif->module }} • {{ $notif->logged_at ? \Carbon\Carbon::parse($notif->logged_at)->diffForHumans() : '' }}</small>
                        </div>
                    @empty
                        <p class="nav-dropdown-empty">No new notifications.</p>
                    @endforelse
                @endif
            </div>
            @if($notifInApp)
                <p class="nav-dropdown-foot" id="notifLiveFoot">You have {{ $unreadCount }} pending claims requiring review.</p>
            @endif
            <p class="nav-dropdown-updated" id="notifUpdatedAt" hidden></p>
        </div>
    </div>
    <button class="nav-btn" id="themeToggleBtn" type="button" aria-label="Toggle dark mode" title="Toggle dark mode" data-no-global-action>
        <i class="fa-solid fa-moon" id="themeToggleIcon"></i>
    </button>
    <div class="nav-dropdown-wrap">
        <button class="nav-btn" id="notifMailBtn" data-no-global-action aria-label="Messages" title="Messages">
            <i class="fa-regular fa-envelope"></i>
        </button>
        <div class="nav-dropdown nav-dropdown-center" id="mailDropdown" style="width:300px;">
            <i class="fa-regular fa-envelope"></i>
            <p>No new messages</p>
            <small>Messages from patients and staff will appear here.</small><br>
            @if(auth()->check() && auth()->user()->canAccessModule('admin'))
            <a href="{{ route('admin.activity-logs') }}" class="nav-dropdown-link" style="margin-top:8px;display:inline-block;">View activity logs</a>
            @endif
        </div>
    </div>

    <div class="nav-dropdown-wrap">
        <button class="profile profile-btn" id="profileMenuBtn" data-no-global-action aria-label="My Account" title="My Account" style="background:none;border:none;cursor:pointer;text-align:left;">
            @include('partials.avatar', ['name' => auth()->user()->name ?? 'Admin', 'size' => 45])
            <div>
                <h6>{{ auth()->user()->name ?? 'Administrator' }}</h6>
                <small>{{ auth()->user()->role ?? 'System Administrator' }}</small>
            </div>
            <i class="fa-solid fa-chevron-down" style="font-size:10px;color:var(--text-light);margin-left:4px;"></i>
        </button>
        <div class="nav-dropdown" id="profileDropdown" style="width:240px;">
            <div class="nav-dropdown-header">
                <strong class="nav-dropdown-title">My Account</strong>
            </div>
            <a href="{{ route('profile.edit', ['tab' => 'profile']) }}" class="nav-dropdown-item nav-dropdown-link" style="display:flex;gap:8px;align-items:center;padding:8px 12px;"><i class="fa-solid fa-id-card"></i> Profile details</a>
            <a href="{{ route('profile.edit', ['tab' => 'security']) }}" class="nav-dropdown-item nav-dropdown-link" style="display:flex;gap:8px;align-items:center;padding:8px 12px;"><i class="fa-solid fa-shield-halved"></i> Security (MFA)</a>
            <a href="{{ route('profile.edit', ['tab' => 'appearance']) }}" class="nav-dropdown-item nav-dropdown-link" style="display:flex;gap:8px;align-items:center;padding:8px 12px;"><i class="fa-solid fa-palette"></i> Appearance</a>
            <div style="border-top:1px solid var(--border, #eee);margin-top:4px;padding-top:4px;">
                <a href="#" class="nav-dropdown-item nav-dropdown-link" style="display:flex;gap:8px;align-items:center;padding:8px 12px;" onclick="event.preventDefault(); if (confirm('Are you sure you want to log out?')) { document.getElementById('logout-form-nav').submit(); }"><i class="fa-solid fa-right-from-bracket"></i> Log out</a>
                <form id="logout-form-nav" method="POST" action="{{ route('logout') }}" class="d-none">@csrf</form>
            </div>
        </div>
    </div>

</div>
<style>
.nav-live-dot{position:absolute;bottom:2px;right:2px;width:8px;height:8px;border-radius:50%;background:#22c55e;border:2px solid var(--bg-card, #fff);}
.nav-live-pill{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;background:#dcfce7;color:#15803d;border-radius:999px;padding:1px 7px;margin-left:6px;vertical-align:middle;}
.nav-dropdown-updated{margin:6px 0 0;font-size:10px;color:var(--text-light);}
#notifBellBtn.bell-pulse #notifBellIcon{animation:bellRing .6s ease;}
@keyframes bellRing{0%{transform:rotate(0)}20%{transform:rotate(14deg)}40%{transform:rotate(-12deg)}60%{transform:rotate(8deg)}80%{transform:rotate(-6deg)}100%{transform:rotate(0)}}
</style>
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
            if (isHidden && dropdownId === 'notifDropdown') refreshNotifications();
        });
    }
    toggleDropdown('notifBellBtn', 'notifDropdown', 'mailDropdown');
    toggleDropdown('notifMailBtn', 'mailDropdown', 'notifDropdown');
    (function () {
        var btn = document.getElementById('profileMenuBtn');
        var dd = document.getElementById('profileDropdown');
        if (btn && dd) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var isHidden = dd.style.display === 'none' || dd.style.display === '';
                var a = document.getElementById('notifDropdown');
                var b = document.getElementById('mailDropdown');
                if (a) a.style.display = 'none';
                if (b) b.style.display = 'none';
                dd.style.display = isHidden ? 'block' : 'none';
            });
            dd.addEventListener('click', function (e) { e.stopPropagation(); });
        }
    })();
    document.addEventListener('click', function() {
        var a = document.getElementById('notifDropdown');
        var b = document.getElementById('mailDropdown');
        var c = document.getElementById('profileDropdown');
        if (a) a.style.display = 'none';
        if (b) b.style.display = 'none';
        if (c) c.style.display = 'none';
    });

    // ---- Live notification bell (polling, no page reload) ----
    var dropdown = document.getElementById('notifDropdown');
    var bellBtn = document.getElementById('notifBellBtn');
    var liveUrl = dropdown ? dropdown.getAttribute('data-live-url') : null;
    var lastSignature = null;
    var pollTimer = null;
    var POLL_MS = 30000;

    function escapeHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function renderBadge(count, inApp) {
        var existing = document.getElementById('notifBadge');
        if (!inApp || !count || count <= 0) {
            if (existing) existing.remove();
            return;
        }
        var label = count > 9 ? '9' : String(count);
        if (existing) {
            if (existing.textContent !== label) existing.textContent = label;
        } else if (bellBtn) {
            var span = document.createElement('span');
            span.className = 'nav-badge';
            span.id = 'notifBadge';
            span.textContent = label;
            bellBtn.appendChild(span);
        }
    }

    function renderList(items, inApp, pendingCount) {
        var list = document.getElementById('notifLiveList');
        if (!list) return;
        if (!inApp) {
            list.innerHTML = '<p class="nav-dropdown-empty" id="notifDisabledMsg">In-app notifications are disabled in System Settings.</p>';
            var footGone = document.getElementById('notifLiveFoot');
            if (footGone) footGone.remove();
            return;
        }
        if (!items || items.length === 0) {
            list.innerHTML = '<p class="nav-dropdown-empty">No new notifications.</p>';
        } else {
            list.innerHTML = items.map(function (n) {
                var meta = escapeHtml(n.module || '');
                if (n.time_ago) meta += (meta ? ' • ' : '') + escapeHtml(n.time_ago);
                return '<div class="nav-dropdown-item"><p>' + escapeHtml(n.action || '') + '</p><small>' + meta + '</small></div>';
            }).join('');
        }
        var foot = document.getElementById('notifLiveFoot');
        var footText = 'You have ' + pendingCount + ' pending claims requiring review.';
        if (foot) {
            foot.textContent = footText;
        } else {
            var p = document.createElement('p');
            p.className = 'nav-dropdown-foot';
            p.id = 'notifLiveFoot';
            p.textContent = footText;
            list.after(p);
        }
    }

    function pulseBell() {
        if (!bellBtn) return;
        bellBtn.classList.remove('bell-pulse');
        void bellBtn.offsetWidth;
        bellBtn.classList.add('bell-pulse');
    }

    function refreshNotifications() {
        if (!liveUrl || document.hidden) return;
        fetch(liveUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data) return;
                var dot = document.getElementById('notifLiveDot');
                if (dot) dot.hidden = false;
                renderBadge(data.badge, data.in_app);
                renderList(data.items || [], data.in_app, data.pending_claims || 0);
                var sig = (data.in_app ? '1' : '0') + '|' + (data.badge || 0) + '|' + ((data.items || []).map(function (n) { return n.action + '@' + n.logged_at; }).join(';'));
                if (lastSignature !== null && sig !== lastSignature) pulseBell();
                lastSignature = sig;
                var updated = document.getElementById('notifUpdatedAt');
                if (updated) {
                    updated.hidden = false;
                    updated.textContent = 'Updated just now';
                }
            })
            .catch(function () { /* bell keeps last server-rendered state on failure */ });
    }

    if (liveUrl) {
        refreshNotifications();
        pollTimer = setInterval(refreshNotifications, POLL_MS);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) refreshNotifications();
        });
    }
});
</script>
<script>
(function () {
    var btn = document.getElementById('themeToggleBtn');
    if (!btn) return;
    var icon = document.getElementById('themeToggleIcon');
    var apUrl = @json(route('profile.appearance.update'));
    function isDark() { return document.documentElement.getAttribute('data-theme') === 'dark'; }
    function sync() { if (icon) icon.className = isDark() ? 'fa-solid fa-sun' : 'fa-solid fa-moon'; }
    sync();
    btn.addEventListener('click', function () {
        var dark = !isDark();
        document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
        sync();
        try {
            var meta = document.querySelector('meta[name="csrf-token"]');
            fetch(apUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-CSRF-TOKEN': meta ? meta.content : '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: 'theme_pref=' + encodeURIComponent(dark ? 'Dark' : 'Light'),
                credentials: 'same-origin',
                redirect: 'manual'
            });
        } catch (e) { /* local toggle still works if persistence fails */ }
    });
})();
</script>
