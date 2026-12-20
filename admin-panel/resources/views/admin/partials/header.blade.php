@php
    $headerTitle = trim($__env->yieldContent('header')) ?: trim($__env->yieldContent('title')) ?: trans_key('admin.dashboard');
    $headerTitle = html_entity_decode($headerTitle, ENT_QUOTES, 'UTF-8');
    $headerSubtitle = trim($__env->yieldContent('subtitle'));
    $headerSubtitle = html_entity_decode($headerSubtitle, ENT_QUOTES, 'UTF-8');
    $userName = auth()->user()->name ?? 'Admin';
    $userInitials = strtoupper(substr($userName, 0, 2));
    $userEmail = auth()->user()->email ?? 'admin@hyperdash.com';
    $userRole = auth()->user()->role ?? 'Super Admin';
@endphp

<div class="top-header">
    <div class="header-left">
        <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Toggle sidebar" title="Toggle Sidebar">
            <i class="fas fa-bars-staggered"></i>
        </button>

        <div class="header-title-block">
            <div class="d-flex align-items-center gap-2">
                <h1 class="header-page-title mb-0">{{ $headerTitle }}</h1>
                @if(auth()->check() && auth()->user()->hasAnyRole(['super_admin', 'admin']))
                    <button type="button" class="btn btn-sm btn-outline-dark rounded-pill d-none d-sm-inline-flex align-items-center gap-1 py-0 px-2" onclick="window.openPanelSwitcher && openPanelSwitcher()" title="Switch panel">
                        <i class="fas fa-right-left"></i> <span>Main Admin</span>
                    </button>
                @endif
                <span class="system-status-pill d-none d-sm-inline-flex" title="All services operational">
                    <span class="status-dot-pulse"></span>
                    <span>System Live</span>
                </span>
            </div>
            @if($headerSubtitle)
                <p class="header-page-subtitle mb-0">{{ $headerSubtitle }}</p>
            @endif
        </div>
    </div>

    <div class="header-center">
        <div class="header-search-wrapper">
            <i class="fas fa-search search-icon"></i>
            <input type="text" id="headerSearchInput" placeholder="{{ trans_key('admin.searchPlaceholder') ?? 'Search orders, stores, users...' }}" onkeyup="handleHeaderSearch(event)" autocomplete="off">
            <div class="search-kbd-shortcut d-none d-md-flex align-items-center gap-1">
                <kbd>Ctrl</kbd><kbd>K</kbd>
            </div>
        </div>
    </div>

    <div class="header-right">
        <div class="header-language">
            @include('components.language-switcher')
        </div>

        <div class="header-actions">
            @if(auth()->check() && auth()->user()->hasAnyRole(['super_admin', 'admin']))
                <button type="button" class="btn btn-sm btn-outline-warning d-none d-md-inline-flex align-items-center gap-1 rounded-pill px-2.5 text-dark fw-bold" onclick="window.openStudioTourModal && window.openStudioTourModal()" title="Product Card &amp; Home Layout Studio Tour" style="border-color: #f59e0b; background: #fffbeb;">
                    <i class="fas fa-wand-magic-sparkles" style="color: #ea580c;"></i>
                    <span>Studio Tour</span>
                </button>
            @endif
            <a href="{{ route('admin.push-notifications.index') }}" class="header-icon-btn position-relative" id="liveNotificationsBtn" title="{{ trans_key('admin.liveNotifications') ?? 'Notifications' }}">
                <i class="fas fa-bell"></i>
                <span class="notification-indicator"></span>
            </a>
            <button type="button" class="header-icon-btn panel-theme-toggle" onclick="togglePanelTheme()" title="{{ trans_key('admin.darkModePreview') ?? 'Toggle Dark/Light Mode' }}" aria-label="{{ trans_key('admin.darkModePreview') ?? 'Toggle Dark/Light Mode' }}">
                <i class="fas fa-moon theme-moon-icon"></i>
                <i class="fas fa-sun theme-sun-icon d-none"></i>
            </button>
        </div>

        <div class="header-divider"></div>

        <!-- User Profile Wrapper -->
        <div class="user-profile-wrapper" id="userProfileButton" onclick="toggleUserDropdown()" role="button" tabindex="0" aria-label="{{ trans_key('common.profile') ?? 'User profile' }}">
            <div class="user-avatar-pill">
                <div class="user-avatar-lg">
                    {{ $userInitials }}
                </div>
                <div class="user-meta d-none d-lg-flex flex-column text-start">
                    <span class="user-name-text">{{ $userName }}</span>
                    <span class="user-role-text">{{ ucfirst($userRole) }}</span>
                </div>
                <i class="fas fa-chevron-down user-chevron d-none d-lg-block"></i>
            </div>
        </div>

        <!-- Modern Floating Profile Dropdown -->
        <div class="profile-dropdown-menu" id="userDropdownMenu">
            <div class="dropdown-user-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="user-avatar-lg" style="width: 44px; height: 44px; font-size: 16px;">
                        {{ $userInitials }}
                    </div>
                    <div class="min-w-0 flex-fill">
                        <div class="fw-bold text-truncate" style="font-size: 14px; color: var(--text-heading);">{{ $userName }}</div>
                        <div class="small text-muted text-truncate" style="font-size: 12px;">{{ $userEmail }}</div>
                        <span class="badge bg-primary-subtle text-primary mt-1" style="font-size: 10px; font-weight: 700; border-radius: 999px;">{{ ucfirst($userRole) }}</span>
                    </div>
                </div>
            </div>

            <div class="dropdown-body-links p-2">
                <a href="{{ route('admin.dashboard') }}" class="dropdown-menu-item">
                    <i class="fas fa-gauge-high"></i>
                    <span>{{ trans_key('admin.sidebar.dashboard') ?? 'Dashboard' }}</span>
                </a>
                <a href="{{ route('admin.settings.index') }}" class="dropdown-menu-item">
                    <i class="fas fa-sliders"></i>
                    <span>{{ trans_key('common.settings') ?? 'Platform Settings' }}</span>
                </a>
                <a href="{{ route('admin.settings.assistant') }}" class="dropdown-menu-item">
                    <i class="fas fa-brain"></i>
                    <span>AI Assistant & Logs</span>
                </a>
                <a href="{{ route('admin.system-updates.index') }}" class="dropdown-menu-item">
                    <i class="fas fa-cloud-arrow-up"></i>
                    <span>System Updates</span>
                </a>
            </div>

            <div class="dropdown-divider my-1"></div>

            <div class="p-2">
                <form method="POST" action="{{ route('logout') }}" id="logoutForm" class="m-0">
                    @csrf
                    <button type="submit" class="dropdown-menu-item dropdown-logout-btn w-100 text-start">
                        <i class="fas fa-arrow-right-from-bracket"></i>
                        <span>{{ trans_key('common.logout') ?? 'Sign Out' }}</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
    /* System Live Status Pill */
    .system-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        background: rgba(16, 185, 129, 0.12);
        backdrop-filter: blur(8px);
        color: #059669;
        border: 1px solid rgba(16, 185, 129, 0.25);
        box-shadow: 0 1px 3px rgba(16, 185, 129, 0.1);
    }
    [data-theme="dark"] .system-status-pill {
        background: rgba(16, 185, 129, 0.15);
        color: #34d399;
        border-color: rgba(16, 185, 129, 0.35);
        box-shadow: 0 0 12px rgba(16, 185, 129, 0.15);
    }
    .status-dot-pulse {
        width: 6.5px;
        height: 6.5px;
        border-radius: 50%;
        background: #10b981;
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
        animation: auroraPulse 2s infinite cubic-bezier(0.66, 0, 0, 1);
    }

    /* KBD Pill */
    .search-kbd-shortcut {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        pointer-events: none;
    }
    .search-kbd-shortcut kbd {
        display: inline-block;
        padding: 2px 5px;
        font-size: 9.5px;
        font-weight: 700;
        font-family: inherit;
        line-height: 1;
        color: var(--gray-light);
        background: rgba(241, 245, 249, 0.85);
        border: 1px solid var(--border-light);
        border-radius: 4px;
        box-shadow: 0 1px 1px rgba(0,0,0,0.05);
    }
    [data-theme="dark"] .search-kbd-shortcut kbd {
        background: rgba(30, 41, 59, 0.85);
        color: #94A3B8;
        border-color: rgba(255, 255, 255, 0.1);
    }

    /* Notification dot indicator */
    .notification-indicator {
        position: absolute;
        top: 7px;
        right: 7px;
        width: 7.5px;
        height: 7.5px;
        border-radius: 50%;
        background: #ef4444;
        border: 1.5px solid #fff;
        box-shadow: 0 0 6px rgba(239, 68, 68, 0.6);
    }
    [data-theme="dark"] .notification-indicator {
        border-color: #0F172A;
    }

    /* User Profile Pill */
    .user-avatar-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 3px 8px 3px 3px;
        border-radius: 999px;
        background: transparent;
        transition: all var(--transition-fast);
    }
    .user-profile-wrapper:hover .user-avatar-pill {
        background: rgba(241, 245, 249, 0.6);
    }
    [data-theme="dark"] .user-profile-wrapper:hover .user-avatar-pill {
        background: rgba(255, 255, 255, 0.05);
    }
    .user-name-text {
        font-size: 12.5px;
        font-weight: 700;
        color: var(--dark);
        line-height: 1.2;
    }
    .user-role-text {
        font-size: 10.5px;
        font-weight: 500;
        color: var(--gray);
        line-height: 1;
    }
    .user-chevron {
        font-size: 10px;
        color: var(--gray-light);
        transition: transform var(--transition-fast);
        margin-left: 2px;
    }
    .user-profile-wrapper.active .user-chevron {
        transform: rotate(180deg);
    }

    /* Profile Dropdown Enhanced */
    .dropdown-logout-btn {
        color: #ef4444 !important;
        background: transparent;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        transition: all var(--transition-fast);
    }
    .dropdown-logout-btn:hover {
        background: rgba(239, 68, 68, 0.08) !important;
        color: #dc2626 !important;
        transform: translateX(2px);
    }
    .dropdown-logout-btn:active {
        transform: scale(0.97);
    }
</style>

<script>
    function handleHeaderSearch(event) {
        if (event.key === 'Enter') {
            const searchTerm = event.target.value.trim();
            if (searchTerm) {
                const currentPath = window.location.pathname;
                if (currentPath.includes('/admin/orders')) {
                    window.location.href = `{{ route('admin.orders.index') }}?search=${encodeURIComponent(searchTerm)}`;
                } else if (currentPath.includes('/admin/restaurants')) {
                    window.location.href = `{{ route('admin.restaurants.index') }}?search=${encodeURIComponent(searchTerm)}`;
                } else if (currentPath.includes('/admin/users')) {
                    window.location.href = `{{ route('admin.users.index') }}?search=${encodeURIComponent(searchTerm)}`;
                } else if (currentPath.includes('/admin/drivers')) {
                    window.location.href = `{{ route('admin.drivers.index') }}?search=${encodeURIComponent(searchTerm)}`;
                } else {
                    window.location.href = `{{ route('admin.orders.index') }}?search=${encodeURIComponent(searchTerm)}`;
                }
            }
        }
    }

    // Shortcut Ctrl+K / Cmd+K listener
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            const searchInput = document.getElementById('headerSearchInput');
            if (searchInput) {
                searchInput.focus();
                searchInput.select();
            }
        }
    });

    // Update moon/sun icon based on current theme
    function updateThemeIcon() {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const moonIcons = document.querySelectorAll('.theme-moon-icon');
        const sunIcons = document.querySelectorAll('.theme-sun-icon');
        moonIcons.forEach(el => el.classList.toggle('d-none', isDark));
        sunIcons.forEach(el => el.classList.toggle('d-none', !isDark));
    }
    document.addEventListener('DOMContentLoaded', updateThemeIcon);
    const originalTogglePanelTheme = window.togglePanelTheme;
    window.togglePanelTheme = function() {
        if (typeof originalTogglePanelTheme === 'function') {
            originalTogglePanelTheme();
        } else {
            const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', newTheme);
            try { localStorage.setItem('panel-theme', newTheme); } catch (e) {}
        }
        updateThemeIcon();
    };
</script>
