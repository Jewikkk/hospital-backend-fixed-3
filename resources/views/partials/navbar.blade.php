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

    <button class="nav-btn"><i class="fa-regular fa-bell"></i></button>
    <button class="nav-btn"><i class="fa-regular fa-envelope"></i></button>

    <div class="profile">
        <img src="https://ui-avatars.com/api/?name={{ auth()->user()->name ?? 'Admin' }}&background=0AA66A&color=fff" alt="Profile">
        <div>
            <h6>{{ auth()->user()->name ?? 'Administrator' }}</h6>
            <small>{{ auth()->user()->role ?? 'System Administrator' }}</small>
        </div>
    </div>

</div>