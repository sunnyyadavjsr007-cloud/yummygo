@php
    $r = fn ($p) => request()->routeIs($p) ? 'active' : '';
    $sl = \App\Models\HomeBuilderLayout::where('service_slug', 'services')->first();
@endphp
<div class="t">Overview</div>
<a class="{{ $r('admin.service-panel.dashboard') }}" href="{{ route('admin.service-panel.dashboard') }}"><i class="fas fa-gauge"></i> Dashboard</a>
<div class="t">Operations</div>
<a class="{{ $r('admin.service-panel.bookings*') }}" href="{{ route('admin.service-panel.bookings') }}"><i class="fas fa-calendar-check"></i> Bookings</a>
<a class="{{ $r('admin.service-panel.professionals*') }}" href="{{ route('admin.service-panel.professionals') }}"><i class="fas fa-user-gear"></i> Professionals</a>
<div class="t">Marketplace bookings</div>
<a class="{{ request()->routeIs('admin.service-panel.market.bookings*') && request('view') !== 'ops' ? 'active' : '' }}" href="{{ route('admin.service-panel.market.bookings') }}"><i class="fas fa-calendar-check"></i> All bookings</a>
<a class="{{ request()->routeIs('admin.service-panel.market.bookings*') && request('view') === 'ops' ? 'active' : '' }}" href="{{ route('admin.service-panel.market.bookings', ['view' => 'ops']) }}"><i class="fas fa-tower-broadcast"></i> Dispatch center</a>
<a class="{{ $r('admin.service-panel.market.reports*') }}" href="{{ route('admin.service-panel.market.reports') }}"><i class="fas fa-chart-line"></i> Reports</a>
<div class="t">Money</div>
<a class="{{ $r('admin.service-panel.market.finance*') }}" href="{{ route('admin.service-panel.market.finance') }}"><i class="fas fa-wallet"></i> Finance &amp; payouts</a>
<a class="{{ $r('admin.service-panel.market.reviews*') }}" href="{{ route('admin.service-panel.market.reviews') }}"><i class="fas fa-star"></i> Reviews</a>
<a class="{{ $r('admin.service-panel.market.coupons*') }}" href="{{ route('admin.service-panel.market.coupons') }}"><i class="fas fa-ticket"></i> Promotions</a>
<div class="t">Providers</div>
<a class="{{ $r('admin.service-panel.market.providers*') }}" href="{{ route('admin.service-panel.market.providers') }}"><i class="fas fa-user-check"></i> Providers &amp; verification</a>
<a class="{{ $r('admin.service-panel.market.locations*') . $r('admin.service-panel.market.cities*') }}" href="{{ route('admin.service-panel.market.locations') }}"><i class="fas fa-city"></i> Cities</a>
<a class="{{ $r('admin.service-panel.market.areas*') }}" href="{{ route('admin.service-panel.market.areas') }}"><i class="fas fa-draw-polygon"></i> Service areas (map)</a>
<div class="t">Marketplace catalog</div>
<a class="{{ $r('admin.service-panel.market.offerings*') }}" href="{{ route('admin.service-panel.market.offerings') }}"><i class="fas fa-screwdriver-wrench"></i> Services (all types)</a>
<a class="{{ $r('admin.service-panel.market.tax*') }}" href="{{ route('admin.service-panel.market.tax') }}"><i class="fas fa-percent"></i> Tax rules</a>
<div class="t">Catalogue</div>
<a class="{{ $r('admin.service-panel.categories*') }}" href="{{ route('admin.service-panel.categories') }}"><i class="fas fa-layer-group"></i> Service Categories</a>
<a class="{{ $r('admin.service-panel.catalog*') }}" href="{{ route('admin.service-panel.catalog') }}"><i class="fas fa-list-check"></i> Services Catalogue</a>
<a class="{{ $r('admin.service-panel.slots*') }}" href="{{ route('admin.service-panel.slots') }}"><i class="fas fa-clock"></i> Time Slots</a>
<div class="t">System</div>
<a class="{{ $r('admin.service-panel.market.settings*') }}" href="{{ route('admin.service-panel.market.settings') }}"><i class="fas fa-sliders"></i> Marketplace settings</a>
<a class="{{ $r('admin.service-panel.health') }}" href="{{ route('admin.service-panel.health') }}"><i class="fas fa-heart-pulse"></i> System health</a>
<div class="t">Customer App</div>
<a href="{{ $sl ? route('admin.home-layouts.edit', $sl) : route('admin.home-layouts.index') }}"><i class="fas fa-table-columns"></i> Home Layout Builder</a>
