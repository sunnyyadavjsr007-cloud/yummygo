@if(trim($__env->yieldContent('panel')) !== '')
    @include('panels.partials.sidebar-shell')
@else
<div class="sidebar" id="sidebar">
    @php
        $appName = App\Models\AppSetting::getValue('app_name', config('app.name', 'App'));
        $appLogo = App\Models\AppSetting::getValue('app_logo', null);
        $headerBrandingType = App\Models\AppSetting::getValue('header_branding_type', 'text');
        $headerBrandingType = in_array($headerBrandingType, ['text', 'logo', 'logo_text']) ? $headerBrandingType : 'text';
        $appLogoUrl = $appLogo && str_starts_with($appLogo, 'branding/')
            ? route('media.branding', ['file' => basename($appLogo)])
            : ($appLogo ? \App\Services\MediaStorage::url($appLogo) : null);
        $isAiSettingsRoute = request()->routeIs('admin.settings.assistant*');
        $isBranchRoute = request()->routeIs('admin.branches*');
        $isPeopleRoute = request()->routeIs('admin.customers.*')
            || request()->routeIs('admin.vendors.*')
            || request()->routeIs('admin.drivers.*')
            || request()->routeIs('admin.users.*');
        $isCatalogCategoryRoute = request()->routeIs('admin.global-menu-categories.*')
            || request()->routeIs('admin.attributes.*')
            || request()->routeIs('admin.attribute-sets.*');
        $isCatalogProductRoute = request()->routeIs('admin.products.*')
            || request()->routeIs('admin.reviews.*')
            || request()->routeIs('admin.master-menu-items.*');
        $isPromotionRoute = request()->routeIs('admin.promotion-engine.*')
            || request()->routeIs('admin.home-promos.*');
        $isSystemSettingsRoute = request()->routeIs('admin.settings.index')
            || request()->routeIs('admin.settings.branding')
            || request()->routeIs('admin.settings.homepage')
            || request()->routeIs('admin.settings.payment')
            || request()->routeIs('admin.payout-settings.*')
            || request()->routeIs('admin.settings.driver_assignment')
            || request()->routeIs('admin.settings.parcel')
            || request()->routeIs('admin.settings.communication')
            || request()->routeIs('admin.settings.notifications')
            || request()->routeIs('admin.settings.map')
            || request()->routeIs('admin.settings.storage')
            || request()->routeIs('admin.settings.cron')
            || request()->routeIs('admin.settings.language')
            || request()->routeIs('admin.settings.privacy')
    @endphp

    @if($__logoUrl = \App\Support\Brand::fullLogoUrl())
    <style>.sidebar-logo-section.sidebar-logo-full{justify-content:center;padding:0 16px}.sidebar-logo-full img{height:44px;width:auto;max-width:100%;object-fit:contain;display:block}[data-theme="dark"] .sidebar-logo-full img{background:#fff;border-radius:10px;padding:3px 8px}</style>
    <div class="sidebar-logo-section sidebar-logo-full"><a href="{{ route('admin.dashboard') }}"><img src="{{ $__logoUrl }}" alt="{{ config('app.name') }}"></a></div>
    @else
    <div class="sidebar-logo-section">
        <div class="sidebar-logo-icon">
            @if(($headerBrandingType === 'logo' || $headerBrandingType === 'logo_text') && $appLogo)
                <img src="{{ $appLogoUrl }}" alt="{{ $appName }}" class="sidebar-logo-image">
            @else
                <i class="fas fa-crown"></i>
            @endif
        </div>
        <div class="sidebar-logo-text">
            <div class="d-flex align-items-center gap-1">
                <h2>{{ $appName }}</h2>
                <span class="sidebar-pro-badge">PRO</span>
            </div>
            <small>{{ trans_key('admin.sidebar.operationsCenter') ?? 'Operations Center' }}</small>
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
        <!-- MAIN SECTION -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.main') }}</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.dashboard') }}" class="sidebar-nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="fas fa-chart-line"></i>
                    <span>{{ trans_key('admin.sidebar.dashboard') }}</span>
                </a>
            </li>
        </ul>

        <!-- OPERATIONS SECTION -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.operations') }}</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.orders.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">
                    <i class="fas fa-box"></i>
                    <span>{{ trans_key('admin.sidebar.orders') }}</span>
                    @php
                        $pendingOrdersCount = \App\Models\Order::whereIn('status', ['pending', 'confirmed'])->count();
                    @endphp
                    @if($pendingOrdersCount > 0)
                        <span class="sidebar-badge">{{ $pendingOrdersCount > 99 ? '99+' : $pendingOrdersCount }}</span>
                    @endif
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.pos.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.pos.*') ? 'active' : '' }}">
                    <i class="fas fa-cash-register"></i>
                    <span>{{ trans_key('admin.sidebar.posDashboard') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.dining-bookings.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.dining-bookings.*') ? 'active' : '' }}">
                    <i class="fas fa-utensils"></i>
                    <span>{{ trans_key('admin.sidebar.diningBookings') }}</span>
                    @php
                        $pendingDiningBookings = \App\Models\DiningBooking::where('status', 'pending')->count();
                    @endphp
                    @if($pendingDiningBookings > 0)
                        <span class="sidebar-badge">{{ $pendingDiningBookings > 99 ? '99+' : $pendingDiningBookings }}</span>
                    @endif
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.support.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.support.*') ? 'active' : '' }}">
                    <i class="fas fa-headset"></i>
                    <span>{{ trans_key('admin.sidebar.supportTickets') }}</span>
                    @php
                        $openTicketsCount = \App\Models\SupportTicket::whereIn('status', ['open', 'in_progress'])->count();
                    @endphp
                    @if($openTicketsCount > 0)
                        <span class="sidebar-badge" style="background: #dc3545;">{{ $openTicketsCount > 99 ? '99+' : $openTicketsCount }}</span>
                    @endif
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.reviews.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.reviews.*') ? 'active' : '' }}">
                    <i class="fas fa-star"></i>
                    <span>{{ trans_key('admin.sidebar.ratingsReviews') }}</span>
                </a>
            </li>
        </ul>

        <!-- PARTNERS & STORES SECTION -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.partnersStores') }}</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.restaurants.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.restaurants.*') ? 'active' : '' }}">
                    <i class="fas fa-store"></i>
                    <span>{{ trans_key('admin.sidebar.stores') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.restaurant-tags.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.restaurant-tags.*') ? 'active' : '' }}">
                    <i class="fas fa-tags"></i>
                    <span>Restaurant Tags</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.pharmacy.pharmacies') }}" class="sidebar-nav-link {{ request()->routeIs('admin.pharmacy.*') ? 'active' : '' }}">
                    <i class="fas fa-prescription-bottle-medical"></i>
                    <span>Pharmacy &amp; Rx</span>
                    @php
                        $pendingPharmacies = \App\Models\Restaurant::where('service_type', 'pharmacy')->whereNull('pharmacy_verified_at')->count();
                    @endphp
                    @if($pendingPharmacies > 0)
                        <span class="sidebar-badge">{{ $pendingPharmacies > 99 ? '99+' : $pendingPharmacies }}</span>
                    @endif
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.restaurant-approvals.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.restaurant-approvals.*') ? 'active' : '' }}">
                    <i class="fas fa-clipboard-check"></i>
                    <span>{{ trans_key('admin.sidebar.storeApprovals') }}</span>
                    @php
                        $pendingRestaurantApprovals = \App\Models\RestaurantLocationChangeRequest::where('status', 'pending')->count();
                    @endphp
                    @if($pendingRestaurantApprovals > 0)
                        <span class="sidebar-badge">{{ $pendingRestaurantApprovals > 99 ? '99+' : $pendingRestaurantApprovals }}</span>
                    @endif
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.partner-applications.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.partner-applications.*') ? 'active' : '' }}">
                    <i class="fas fa-handshake"></i>
                    <span>{{ trans_key('admin.sidebar.partnerApplications') }}</span>
                    @php
                        $pendingPartnerApplications = \App\Models\PartnerApplication::where('status', 'pending')->count();
                    @endphp
                    @if($pendingPartnerApplications > 0)
                        <span class="sidebar-badge">{{ $pendingPartnerApplications > 99 ? '99+' : $pendingPartnerApplications }}</span>
                    @endif
                </a>
            </li>
            <li class="sidebar-nav-item sidebar-parent" id="people-management-menu">
                <a href="#" onclick="toggleSettingsSubmenu(event)" class="sidebar-nav-link sidebar-parent-link {{ $isPeopleRoute ? 'active open' : '' }}">
                    <i class="fas fa-users"></i>
                    <span>User Management</span>
                    <i class="fas fa-chevron-down sidebar-submenu-toggle"></i>
                </a>
                <ul class="sidebar-submenu {{ $isPeopleRoute ? 'open' : '' }}">
                    <li class="sidebar-nav-item"><a href="{{ route('admin.customers.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.customers.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Customers</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.vendors.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.vendors.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Vendors</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.drivers.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.drivers.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Drivers</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.content-translations.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.content-translations.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Content Translations</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.driver-requests.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.driver-requests.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Driver Requests</span>@php $waitingDriverRequests = \App\Models\DriverServiceRequest::where('status', 'requested')->count(); @endphp @if($waitingDriverRequests > 0)<span class="badge rounded-pill text-bg-warning ms-auto">{{ $waitingDriverRequests }}</span>@endif</a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.users.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>All Users</span></a></li>
                </ul>
            </li>
            <li class="sidebar-nav-item sidebar-parent" id="branch-management-menu">
                <a href="#" onclick="toggleSettingsSubmenu(event)" class="sidebar-nav-link sidebar-parent-link {{ $isBranchRoute ? 'active open' : '' }}">
                    <i class="fas fa-code-branch"></i>
                    <span>{{ trans_key('admin.sidebar.branchManagement') }}</span>
                    <i class="fas fa-chevron-down sidebar-submenu-toggle"></i>
                </a>
                <ul class="sidebar-submenu {{ $isBranchRoute ? 'open' : '' }}">
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.index') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.allBranches') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.create') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.create') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.createBranch') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.users') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.users') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.branchUsers') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.wallets') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.wallets') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.branchWallets') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.settlements') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.settlements') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.branchSettlements') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.payouts') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.payouts') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.branchPayouts') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.reports') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.reports') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.branchReports') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.zones') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.zones') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.territoryManagement') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.branches.audit-logs') }}" class="sidebar-nav-link {{ request()->routeIs('admin.branches.audit-logs') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.auditLogs') }}</span></a></li>
                </ul>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.delivery-areas.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.delivery-areas.*') ? 'active' : '' }}">
                    <i class="fas fa-map-marker-alt"></i>
                    <span>{{ trans_key('admin.sidebar.deliveryAreas') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.offline-reasons.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.offline-reasons*') ? 'active' : '' }}">
                    <i class="fas fa-clock"></i>
                    <span>{{ trans_key('admin.sidebar.offlineReasons') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.cancellation-limits') }}" class="sidebar-nav-link {{ request()->routeIs('admin.cancellation-limits*') ? 'active' : '' }}">
                    <i class="fas fa-ban"></i>
                    <span>{{ trans_key('admin.sidebar.cancellationLimits') }}</span>
                </a>
            </li>
        </ul>

        <!-- DELIVERY & FLEET SECTION -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.deliveryFleet') }}</div>
        <ul class="sidebar-nav">

            <li class="sidebar-nav-item">
                <a href="{{ route('admin.fleet.dashboard') }}" class="sidebar-nav-link {{ request()->routeIs('admin.fleet.*') ? 'active' : '' }}">
                    <i class="fas fa-route"></i>
                    <span>{{ trans_key('admin.sidebar.fleetDashboard') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.gigs.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.gigs.*') ? 'active' : '' }}">
                    <i class="fas fa-calendar-alt"></i>
                    <span>{{ trans_key('admin.sidebar.driverGigs') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.driver-cash-collections.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.driver-cash-collections.*') ? 'active' : '' }}">
                    <i class="fas fa-hand-holding-dollar"></i>
                    <span>Cash Collections</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.settings.driver_assignment') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.driver_assignment') ? 'active' : '' }}">
                    <i class="fas fa-user-check"></i>
                    <span>{{ trans_key('admin.sidebar.driverAssignment') }}</span>
                </a>
            </li>
        </ul>

        <!-- CATALOG SECTION -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.catalog') }}</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.services.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.services.*') ? 'active' : '' }}">
                    <i class="fas fa-layer-group"></i>
                    <span>{{ trans_key('admin.sidebar.services') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item sidebar-parent" id="catalog-categories-menu">
                <a href="#" onclick="toggleSettingsSubmenu(event)" class="sidebar-nav-link sidebar-parent-link {{ $isCatalogCategoryRoute ? 'active open' : '' }}">
                    <i class="fas fa-table-cells-large"></i>
                    <span>Categories</span>
                    <i class="fas fa-chevron-down sidebar-submenu-toggle"></i>
                </a>
                <ul class="sidebar-submenu {{ $isCatalogCategoryRoute ? 'open' : '' }}">
                    <li class="sidebar-nav-item"><a href="{{ route('admin.global-menu-categories.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.global-menu-categories.index') || request()->routeIs('admin.global-menu-categories.edit') || request()->routeIs('admin.global-menu-categories.show') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Manage Categories</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.global-menu-categories.create') }}" class="sidebar-nav-link {{ request()->routeIs('admin.global-menu-categories.create') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Add Category</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.attributes.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.attributes.*') || request()->routeIs('admin.attribute-sets.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Attributes &amp; Sets</span></a></li>
                </ul>
            </li>
            <li class="sidebar-nav-item sidebar-parent" id="catalog-products-menu">
                <a href="#" onclick="toggleSettingsSubmenu(event)" class="sidebar-nav-link sidebar-parent-link {{ $isCatalogProductRoute ? 'active open' : '' }}">
                    <i class="fas fa-box-open"></i>
                    <span>Products</span>
                    @php $pendingCatalogProducts = \App\Models\MenuItem::where('approval_status', 'pending')->count(); @endphp
                    @if($pendingCatalogProducts > 0)<span class="badge rounded-pill text-bg-danger ms-auto me-2">{{ $pendingCatalogProducts }}</span>@endif
                    <i class="fas fa-chevron-down sidebar-submenu-toggle"></i>
                </a>
                <ul class="sidebar-submenu {{ $isCatalogProductRoute ? 'open' : '' }}">
                    <li class="sidebar-nav-item"><a href="{{ route('admin.products.create') }}" class="sidebar-nav-link {{ request()->routeIs('admin.products.create') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Add Product</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.products.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.products.index') || request()->routeIs('admin.products.edit') || request()->routeIs('admin.products.show') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Manage Products</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.reviews.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.reviews.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Product Reviews</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.master-menu-items.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.master-menu-items.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Master Catalogue</span></a></li>
                </ul>
            </li>
            <li class="sidebar-nav-item"><a href="{{ route('admin.brands.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.brands.*') ? 'active' : '' }}"><i class="fas fa-award"></i><span>Brands</span></a></li>
            <li class="sidebar-nav-item"><a href="{{ route('admin.cuisines.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.cuisines.*') ? 'active' : '' }}"><i class="fas fa-utensils"></i><span>Cuisines</span></a></li>
            <li class="sidebar-nav-item"><a href="{{ route('admin.grocery-menu-approvals.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.grocery-menu-approvals.*') ? 'active' : '' }}"><i class="fas fa-clipboard-check"></i><span>Menu Approvals</span></a></li>
        </ul>
            </li>
        </ul>

        <!-- MARKETING & CONTENT SECTION -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.marketingContent') }}</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item sidebar-parent" id="promotion-engine-menu">
                <a href="#" onclick="toggleSettingsSubmenu(event)" class="sidebar-nav-link sidebar-parent-link {{ $isPromotionRoute ? 'active open' : '' }}">
                    <i class="fas fa-tags"></i>
                    <span>Promotion Engine</span>
                    <i class="fas fa-chevron-down sidebar-submenu-toggle"></i>
                </a>
                <ul class="sidebar-submenu {{ $isPromotionRoute ? 'open' : '' }}">
                    <li class="sidebar-nav-item"><a href="{{ route('admin.promotion-engine.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.promotion-engine.index') || request()->routeIs('admin.promotion-engine.edit') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>All Promotions</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.promotion-engine.create') }}" class="sidebar-nav-link {{ request()->routeIs('admin.promotion-engine.create') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Create Promotion</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.promotion-engine.analytics') }}" class="sidebar-nav-link {{ request()->routeIs('admin.promotion-engine.analytics') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Promotion Analytics</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.promotion-engine.coupons') }}" class="sidebar-nav-link {{ request()->routeIs('admin.promotion-engine.coupons') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Coupon Library</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.promotion-engine.logs') }}" class="sidebar-nav-link {{ request()->routeIs('admin.promotion-engine.logs') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Promotion Logs</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.home-promos.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.home-promos.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Home Promos</span></a></li>
                </ul>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.home-layouts.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.home-layouts.*') ? 'active' : '' }}">
                    <i class="fas fa-layer-group"></i>
                    <span>Home Layouts</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.product-cards.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.product-cards.*') ? 'active' : '' }}">
                    <i class="fas fa-id-card"></i>
                    <span>Product Card Builder</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.settings.homepage') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.homepage') ? 'active' : '' }}">
                    <i class="fas fa-house-chimney"></i>
                    <span>{{ trans_key('admin.sidebar.homepageContent') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.campaigns.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.campaigns*') ? 'active' : '' }}">
                    <i class="fas fa-bullhorn"></i>
                    <span>{{ trans_key('admin.sidebar.campaigns') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.push-notifications.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.push-notifications*') ? 'active' : '' }}">
                    <i class="fas fa-paper-plane"></i>
                    <span>{{ trans_key('admin.sidebar.pushNotifications') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.celebration-types.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.celebration-types*') ? 'active' : '' }}">
                    <i class="fas fa-glass-cheers"></i>
                    <span>{{ trans_key('admin.sidebar.celebrationTypes') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.faqs.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.faqs*') ? 'active' : '' }}">
                    <i class="fas fa-circle-question"></i>
                    <span>FAQ</span>
                </a>
            </li>
        </ul>

        <!-- FINANCE SECTION -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.finance') }}</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.payouts.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.payouts.index') ? 'active' : '' }}">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>{{ trans_key('admin.sidebar.payouts') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.payouts.history') }}" class="sidebar-nav-link {{ request()->routeIs('admin.payouts.history*') ? 'active' : '' }}">
                    <i class="fas fa-history"></i>
                    <span>{{ trans_key('admin.sidebar.payoutHistory') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.commissions') }}" class="sidebar-nav-link {{ request()->routeIs('admin.commissions*') ? 'active' : '' }}">
                    <i class="fas fa-percent"></i>
                    <span>{{ trans_key('admin.sidebar.commissions') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.wallets.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.wallets.*') ? 'active' : '' }}">
                    <i class="fas fa-wallet"></i>
                    <span>{{ trans_key('admin.sidebar.wallets') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.gift-cards.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.gift-cards.*') ? 'active' : '' }}">
                    <i class="fas fa-gift"></i>
                    <span>{{ trans_key('admin.sidebar.giftCards') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.refunds.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.refunds.*') ? 'active' : '' }}">
                    <i class="fas fa-rotate-left"></i>
                    <span>{{ trans_key('admin.sidebar.refunds') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.refund-policies.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.refund-policies.*') ? 'active' : '' }}">
                    <i class="fas fa-hand-holding-usd"></i>
                    <span>{{ trans_key('admin.sidebar.refundPolicies') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.delivery-charges') }}" class="sidebar-nav-link {{ request()->routeIs('admin.delivery-charges*') ? 'active' : '' }}">
                    <i class="fas fa-truck-ramp-box"></i>
                    <span>{{ trans_key('admin.sidebar.deliveryCharges') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.taxes') }}" class="sidebar-nav-link {{ request()->routeIs('admin.taxes*') ? 'active' : '' }}">
                    <i class="fas fa-receipt"></i>
                    <span>{{ trans_key('admin.sidebar.taxesCharges') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.settings.payment') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.payment') ? 'active' : '' }}">
                    <i class="fas fa-credit-card"></i>
                    <span>{{ trans_key('admin.sidebar.payments') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.payout-settings.edit') }}" class="sidebar-nav-link {{ request()->routeIs('admin.payout-settings.*') ? 'active' : '' }}">
                    <i class="fas fa-building-columns"></i>
                    <span>{{ trans_key('admin.sidebar.payoutGateway') }}</span>
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.reports.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">
                    <i class="fas fa-chart-pie"></i>
                    <span>{{ trans_key('admin.sidebar.reports') }}</span>
                </a>
            </li>
        </ul>

        <!-- AI SECTION -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.aiAutomation') }}</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item sidebar-parent" id="ai-settings-menu">
                <a href="#" onclick="toggleSettingsSubmenu(event)" class="sidebar-nav-link sidebar-parent-link {{ $isAiSettingsRoute ? 'active open' : '' }}">
                    <i class="fas fa-robot"></i>
                    <span>{{ trans_key('admin.sidebar.aiAssistant') }}</span>
                    <i class="fas fa-chevron-down sidebar-submenu-toggle"></i>
                </a>
                <ul class="sidebar-submenu {{ $isAiSettingsRoute ? 'open' : '' }}">
                    <li class="sidebar-nav-item">
                        <a href="{{ route('admin.settings.assistant') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.assistant') ? 'active' : '' }}">
                            <i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i>
                            <span>{{ trans_key('admin.sidebar.assistantSettings') }}</span>
                        </a>
                    </li>
                    <li class="sidebar-nav-item">
                        <a href="{{ route('admin.settings.assistant.error-logs') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.assistant.error-logs') ? 'active' : '' }}">
                            <i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i>
                            <span>{{ trans_key('admin.sidebar.errorLogs') }}</span>
                        </a>
                    </li>
                </ul>
            </li>
        </ul>

        <!-- SYSTEM SECTION WITH SETTINGS SUBMENU -->
        <div class="sidebar-section-title">{{ trans_key('admin.sidebar.system') }}</div>
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item sidebar-parent" id="settings-menu">
                <a href="#" onclick="toggleSettingsSubmenu(event)" class="sidebar-nav-link sidebar-parent-link {{ $isSystemSettingsRoute ? 'active open' : '' }}">
                    <i class="fas fa-cog"></i>
                    <span>{{ trans_key('admin.sidebar.settings') }}</span>
                    <i class="fas fa-chevron-down sidebar-submenu-toggle"></i>
                </a>
                <ul class="sidebar-submenu {{ $isSystemSettingsRoute ? 'open' : '' }}">
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.index') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.generalSettings') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.branding') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.branding') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.branding') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.homepage') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.homepage') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.homepageContent') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.payment') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.payment') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Payments</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.payout-settings.edit') }}" class="sidebar-nav-link {{ request()->routeIs('admin.payout-settings.*') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Payout Gateway</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.driver_assignment') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.driver_assignment') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.driverAssignment') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.parcel') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.parcel') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Parcel Delivery</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.communication') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.communication') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.communication') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.notifications') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.notifications') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.notificationSettings') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.map') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.map') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.mapSettings') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.storage') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.storage') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.storageSettings') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.privacy') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.privacy') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.privacyLegal') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.cron') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.cron') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>{{ trans_key('admin.sidebar.cronJobs') }}</span></a></li>
                    <li class="sidebar-nav-item"><a href="{{ route('admin.settings.language') }}" class="sidebar-nav-link {{ request()->routeIs('admin.settings.language') ? 'active' : '' }}"><i class="fas fa-circle" style="font-size: 6px; margin-right: 10px;"></i><span>Language Setting</span></a></li>
                </ul>
            </li>
            <li class="sidebar-nav-item">
                <a href="{{ route('admin.system-updates.index') }}" class="sidebar-nav-link {{ request()->routeIs('admin.system-updates.*') ? 'active' : '' }}">
                    <i class="fas fa-cloud-arrow-up"></i>
                    <span>System Updates</span>
                </a>
            </li>
        </ul>

        <!-- SIDEBAR FOOTER CARD -->
        <div class="sidebar-footer-card">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="sidebar-status-dot"></span>
                    <span class="sidebar-footer-title">Hyperdash v2.5</span>
                </div>
                <span class="sidebar-health-pill">Healthy</span>
            </div>
            <div class="sidebar-footer-links">
                <a href="{{ route('admin.settings.index') }}" class="sidebar-footer-btn" title="Platform Settings">
                    <i class="fas fa-sliders"></i>
                    <span>Settings</span>
                </a>
                <a href="{{ route('admin.support.index') }}" class="sidebar-footer-btn" title="Support Tickets">
                    <i class="fas fa-headset"></i>
                    <span>Support</span>
                </a>
            </div>
        </div>
    </div>
</div>

@endif

<style>
    /* Pro Badge */
    .sidebar-pro-badge {
        display: inline-flex;
        align-items: center;
        padding: 1px 5px;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: 0.04em;
        border-radius: 4px;
        background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        color: #fff;
        line-height: 1.4;
    }

    /* ESC Shortcut Chip */
    .sidebar-esc-chip {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 9px;
        font-weight: 800;
        color: var(--text-muted);
        background: var(--surface-card);
        border: 1px solid var(--border-light);
        border-radius: 4px;
        padding: 2px 5px;
        pointer-events: none;
    }

    /* Submenu Tree Navigation */
    .sidebar-parent {
        position: relative;
    }
    
    .sidebar-parent-link {
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
    }
    
    .sidebar-submenu-toggle {
        font-size: 11px;
        color: var(--text-muted);
        transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        margin-left: auto;
    }
    
    .sidebar-parent-link.open .sidebar-submenu-toggle {
        transform: rotate(180deg);
        color: var(--primary);
    }
    
    .sidebar-submenu {
        list-style: none;
        padding-left: 14px !important;
        margin-left: 20px !important;
        margin-top: 4px;
        margin-bottom: 6px;
        border-left: 1.5px solid var(--border-light);
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    
    .sidebar-submenu.open {
        max-height: 2500px;
        overflow: visible;
    }
    
    .sidebar-submenu .sidebar-nav-link {
        padding: 7px 10px !important;
        font-size: 12.5px;
        font-weight: 500;
        border-radius: 8px;
        color: var(--text-secondary);
    }

    .sidebar-submenu .sidebar-nav-link:hover {
        color: var(--text-heading);
        background: var(--surface-ground);
    }
    
    .sidebar-submenu .sidebar-nav-link i {
        opacity: 0.5;
        font-size: 5px !important;
        transition: opacity var(--transition-fast);
    }

    .sidebar-submenu .sidebar-nav-link:hover i {
        opacity: 1;
        color: var(--primary);
    }
    
    .sidebar-submenu .sidebar-nav-link.active {
        background: rgba(79, 70, 229, 0.08);
        color: var(--primary);
        font-weight: 700;
    }
    [data-theme="dark"] .sidebar-submenu .sidebar-nav-link.active {
        background: rgba(99, 102, 241, 0.16);
        color: #818cf8;
    }
    
    /* Branding Section: .sidebar-logo-section / .sidebar-logo-icon / .sidebar-logo-mark /
       .sidebar-logo-image live in layouts/admin.blade.php — kept in one place so the logo's
       fit behavior can't drift out of sync between the two stylesheets again. */

    .sidebar-logo-text {
        min-width: 0;
        display: grid;
        gap: 1px;
    }

    .sidebar-logo-text h2 {
        max-width: 150px;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
        font-size: 14px;
        font-weight: 800;
        color: var(--dark);
        margin: 0;
        letter-spacing: -0.01em;
    }

    .sidebar-logo-text small {
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
        font-size: 10.5px;
        font-weight: 500;
        color: var(--gray);
    }

    /* Search Section */
    .sidebar-search-section {
        position: sticky;
        top: 0;
        z-index: 5;
        padding: 8px 12px;
        border-bottom: 1px solid var(--border-light);
        background: rgba(255, 255, 255, 0.85);
        backdrop-filter: blur(12px);
    }
    [data-theme="dark"] .sidebar-search-section {
        background: rgba(11, 17, 32, 0.88);
        border-bottom-color: rgba(255, 255, 255, 0.08);
    }

    .sidebar-search-box {
        position: relative;
        display: flex;
        align-items: center;
    }

    .sidebar-search-box i {
        position: absolute;
        left: 10px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--gray-light);
        font-size: 11px;
        pointer-events: none;
    }

    .sidebar-search-box input {
        width: 100%;
        height: 31px;
        padding: 5px 34px 5px 28px;
        border: 1px solid var(--border-light);
        border-radius: var(--radius-sm);
        background: rgba(248, 250, 252, 0.8);
        color: var(--dark);
        font-size: 11.5px;
        font-weight: 500;
        outline: none;
        transition: all var(--transition-fast);
    }

    .sidebar-search-box input:focus {
        border-color: var(--primary);
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    [data-theme="dark"] .sidebar-search-box input {
        background: rgba(15, 23, 42, 0.7);
        border-color: rgba(255, 255, 255, 0.08);
        color: #F8FAFC;
    }

    .sidebar-search-empty {
        padding: 8px 4px 2px;
        color: var(--gray);
        font-size: 11px;
        font-weight: 700;
        text-align: center;
    }

    .sidebar-nav-item.is-filter-hidden,
    .sidebar-section-title.is-filter-hidden {
        display: none !important;
    }

    /* Badges */
    .sidebar-nav-link .sidebar-badge {
        background: #ef4444;
        color: white;
        font-size: 9.5px;
        font-weight: 700;
        padding: 1.5px 6px;
        border-radius: 999px;
        margin-left: auto;
        min-width: 18px;
        text-align: center;
        box-shadow: 0 1px 3px rgba(239, 68, 68, 0.35);
    }

    /* Footer Card */
    .sidebar-footer-card {
        margin: 14px 10px 12px;
        padding: 10px 12px;
        border-radius: var(--radius-md);
        background: rgba(255, 255, 255, 0.65);
        backdrop-filter: blur(10px);
        border: 1px solid var(--border-light);
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
    }
    [data-theme="dark"] .sidebar-footer-card {
        background: rgba(15, 23, 42, 0.65);
        border-color: rgba(255, 255, 255, 0.08);
    }

    .sidebar-status-dot {
        width: 6.5px;
        height: 6.5px;
        border-radius: 50%;
        background: #10b981;
        display: inline-block;
        box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
        animation: auroraPulse 2s infinite cubic-bezier(0.66, 0, 0, 1);
    }

    .sidebar-footer-title {
        font-size: 11px;
        font-weight: 700;
        color: var(--dark);
    }

    .sidebar-health-pill {
        display: inline-flex;
        align-items: center;
        padding: 1px 6px;
        border-radius: 999px;
        font-size: 9px;
        font-weight: 700;
        background: rgba(16, 185, 129, 0.12);
        color: #059669;
        border: 1px solid rgba(16, 185, 129, 0.2);
    }
    [data-theme="dark"] .sidebar-health-pill {
        color: #34d399;
        background: rgba(16, 185, 129, 0.18);
        border-color: rgba(16, 185, 129, 0.3);
    }

    .sidebar-footer-links {
        display: flex;
        gap: 6px;
    }

    .sidebar-footer-btn {
        flex: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        padding: 5px 8px;
        font-size: 11px;
        font-weight: 600;
        border-radius: 6px;
        background: rgba(255, 255, 255, 0.8);
        border: 1px solid var(--border-light);
        color: var(--dark);
        text-decoration: none;
        transition: all var(--transition-fast);
        user-select: none;
    }

    .sidebar-footer-btn:hover {
        color: var(--primary);
        border-color: rgba(99, 102, 241, 0.35);
        background: #ffffff;
        transform: translateY(-1px);
        box-shadow: 0 2px 6px rgba(79, 70, 229, 0.1);
    }
    .sidebar-footer-btn:active {
        transform: scale(0.95);
    }
    .sidebar-footer-btn i {
        font-size: 10px;
    }
    [data-theme="dark"] .sidebar-footer-btn {
        background: rgba(15, 23, 42, 0.7);
        border-color: rgba(255, 255, 255, 0.08);
        color: #CBD5E1;
    }
    [data-theme="dark"] .sidebar-footer-btn:hover {
        background: rgba(15, 23, 42, 0.95);
        color: #fff;
    }
</style>

<script>
    function toggleSettingsSubmenu(event) {
        event.preventDefault();
        event.stopPropagation();
        
        const parentLink = event.currentTarget;
        const submenu = parentLink.nextElementSibling;
        
        // Toggle open class on parent link
        parentLink.classList.toggle('open');
        
        // Toggle open class on submenu
        if (submenu) {
            submenu.classList.toggle('open');
        }
    }
    
    // Keep submenu open if any settings route is active
    document.addEventListener('DOMContentLoaded', function() {
        const settingsRoutes = [
            'admin.settings.index',
            'admin.settings.homepage',
            'admin.settings.payment',
            'admin.payout-settings.edit',
            'admin.settings.driver_assignment',
            'admin.settings.parcel',
            'admin.settings.privacy',
            'admin.settings.communication',
            'admin.settings.notifications',
            'admin.settings.branding',
            'admin.settings.map',
            'admin.settings.storage',
            'admin.settings.cron',
            'admin.settings.language',
            'admin.settings.language.create'
        ];
        const currentRoute = '{{ request()->route()->getName() }}';
        
        if (settingsRoutes.includes(currentRoute)) {
            const settingsMenu = document.getElementById('settings-menu');
            const parentLink = settingsMenu?.querySelector('.sidebar-parent-link');
            const submenu = settingsMenu?.querySelector('.sidebar-submenu');
            if (parentLink && submenu) {
                parentLink.classList.add('open');
                submenu.classList.add('open');
            }
        }

        const aiRoutes = [
            'admin.settings.assistant',
            'admin.settings.assistant.error-logs'
        ];
        if (aiRoutes.includes(currentRoute)) {
            const aiMenu = document.getElementById('ai-settings-menu');
            const parentLink = aiMenu?.querySelector('.sidebar-parent-link');
            const submenu = aiMenu?.querySelector('.sidebar-submenu');
            if (parentLink && submenu) {
                parentLink.classList.add('open');
                submenu.classList.add('open');
            }
        }

        const sidebar = document.getElementById('sidebar');
        const scrollKey = 'adminSidebarScrollTop';

        if (sidebar) {
            const savedScroll = Number(sessionStorage.getItem(scrollKey));
            if (Number.isFinite(savedScroll)) {
                sidebar.scrollTop = savedScroll;
            }

            sidebar.addEventListener('scroll', function() {
                sessionStorage.setItem(scrollKey, String(sidebar.scrollTop));
            }, { passive: true });

            sidebar.querySelectorAll('a[href]:not([href="#"])').forEach(function(link) {
                link.addEventListener('click', function() {
                    sessionStorage.setItem(scrollKey, String(sidebar.scrollTop));
                });
            });
        }
        
        const sidebarSearch = document.getElementById('sidebarMenuSearch');
        const sidebarSearchEmpty = document.getElementById('sidebarSearchEmpty');
        if (sidebar && sidebarSearch) {
            const menuItems = Array.from(sidebar.querySelectorAll('.sidebar-nav-item'));
            const sectionTitles = Array.from(sidebar.querySelectorAll('.sidebar-section-title'));
            const searchableText = (element) => (element?.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();

            const refreshSectionTitles = () => {
                sectionTitles.forEach((title) => {
                    let cursor = title.nextElementSibling;
                    let hasVisibleItem = false;
                    while (cursor && !cursor.classList.contains('sidebar-section-title')) {
                        if (cursor.matches?.('.sidebar-nav')) {
                            hasVisibleItem = Array.from(cursor.querySelectorAll('.sidebar-nav-item'))
                                .some((item) => !item.classList.contains('is-filter-hidden'));
                            break;
                        }
                        cursor = cursor.nextElementSibling;
                    }
                    title.classList.toggle('is-filter-hidden', sidebarSearch.value.trim() !== '' && !hasVisibleItem);
                });
            };

            const applySidebarSearch = () => {
                const term = sidebarSearch.value.trim().toLowerCase();
                let visibleCount = 0;

                menuItems.forEach((item) => {
                    const submenu = item.querySelector(':scope > .sidebar-submenu');
                    const childItems = submenu ? Array.from(submenu.querySelectorAll('.sidebar-nav-item')) : [];
                    const ownText = searchableText(item.querySelector(':scope > .sidebar-nav-link'));
                    const childMatches = childItems.filter((child) => searchableText(child).includes(term));
                    const matches = term === '' || ownText.includes(term) || childMatches.length > 0;

                    if (term && childItems.length) {
                        childItems.forEach((child) => child.classList.toggle('is-filter-hidden', !searchableText(child).includes(term)));
                        submenu.classList.toggle('open', matches);
                        item.querySelector(':scope > .sidebar-parent-link')?.classList.toggle('open', matches);
                    } else if (!term && childItems.length) {
                        childItems.forEach((child) => child.classList.remove('is-filter-hidden'));
                    }

                    item.classList.toggle('is-filter-hidden', !matches);
                    if (matches && !item.closest('.sidebar-submenu')) visibleCount++;
                });

                refreshSectionTitles();
                if (sidebarSearchEmpty) sidebarSearchEmpty.hidden = term === '' || visibleCount > 0;
            };

            sidebarSearch.addEventListener('input', applySidebarSearch);
            sidebarSearch.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    sidebarSearch.value = '';
                    applySidebarSearch();
                    sidebarSearch.blur();
                }
            });
        }
        // Highlight support menu item when on support routes
        const supportRoute = '{{ request()->routeIs('admin.support.*') ? 'active' : '' }}';
        if (supportRoute) {
            const supportLink = document.querySelector('a[href="{{ route("admin.support.index") }}"]');
            if (supportLink) {
                supportLink.classList.add('active');
            }
        }
    });
</script>
