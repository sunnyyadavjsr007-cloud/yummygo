{{-- The Ride & Parcel and Service Booking panels use the main admin's own sidebar chrome (same logo block, search, section titles, items and footer). --}}
@php
    $panelKey = trim($__env->yieldContent('panel')) ?: 'ride';
    $theme = $panelKey === 'service'
        ? ['name' => 'Service Booking', 'icon' => 'fa-screwdriver-wrench', 'sub' => 'Services panel']
        : ['name' => 'Ride & Parcel', 'icon' => 'fa-motorcycle', 'sub' => 'Rides, rentals & parcels'];

    // The panel menus are written as <div class="t">Title</div> and <a class="active" href="..."><i class="fas fa-x"></i> Label</a>.
    // Turn them into the admin sidebar markup so they look and behave exactly like the main menu.
    $raw = view('panels.partials.nav-' . $panelKey)->render();
    $html = '<ul class="sidebar-nav">';
    $html .= preg_replace_callback(
        '#<div class="t">(.*?)</div>|<a\s+(?:class="([^"]*)"\s+)?href="([^"]*)"([^>]*)>\s*<i class="([^"]*)"></i>\s*(.*?)</a>#s',
        function ($m) {
            if (($m[1] ?? '') !== '') {
                return '</ul><div class="sidebar-section-title">' . $m[1] . '</div><ul class="sidebar-nav">';
            }

            return '<li class="sidebar-nav-item"><a href="' . $m[3] . '" class="sidebar-nav-link ' . trim($m[2]) . '"' . $m[4] . '><i class="' . $m[5] . '"></i><span>' . trim($m[6]) . '</span></a></li>';
        },
        $raw
    );
    $html .= '</ul>';
    $html = str_replace('<ul class="sidebar-nav"></ul>', '', $html);
@endphp
<div class="sidebar" id="sidebar">
    @if($__logoUrl = \App\Support\Brand::fullLogoUrl())
    <style>.sidebar-logo-section.sidebar-logo-full{justify-content:center;padding:0 16px}.sidebar-logo-full img{height:44px;width:auto;max-width:100%;object-fit:contain;display:block}[data-theme="dark"] .sidebar-logo-full img{background:#fff;border-radius:10px;padding:3px 8px}</style>
    <div class="sidebar-logo-section sidebar-logo-full"><a href="{{ route('admin.dashboard') }}"><img src="{{ $__logoUrl }}" alt="{{ config('app.name') }}"></a></div>
    @else
    <div class="sidebar-logo-section">
        <div class="sidebar-logo-icon"><i class="fas {{ $theme['icon'] }}"></i></div>
        <div class="sidebar-logo-text">
            <div class="d-flex align-items-center gap-1"><h2>{{ $theme['name'] }}</h2><span class="sidebar-pro-badge">PANEL</span></div>
            <small>{{ $theme['sub'] }}</small>
        </div>
    </div>
    @endif

    <div class="sidebar-search-section">
        <div class="sidebar-search-box">
            <i class="fas fa-magnifying-glass"></i>
            <input type="search" id="sidebarMenuSearch" placeholder="Search navigation..." autocomplete="off">
            <span class="sidebar-esc-chip">ESC</span>
        </div>
        <div class="sidebar-search-empty" id="sidebarSearchEmpty" hidden>No menu matches</div>
    </div>

    <div class="sidebar-nav-wrapper">
        {!! $html !!}

        <div class="sidebar-footer-card">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="d-flex align-items-center gap-2"><span class="sidebar-status-dot"></span><span class="sidebar-footer-title">{{ $theme['name'] }}</span></div>
                <span class="sidebar-health-pill">Live</span>
            </div>
            <div class="sidebar-footer-links">
                <a href="#" onclick="openPanelSwitcher(); return false;" class="sidebar-footer-btn" title="Switch panel"><i class="fas fa-right-left"></i><span>Switch</span></a>
                <a href="{{ route('admin.settings.index') }}" class="sidebar-footer-btn" title="Platform Settings"><i class="fas fa-sliders"></i><span>Settings</span></a>
            </div>
        </div>
    </div>
</div>
