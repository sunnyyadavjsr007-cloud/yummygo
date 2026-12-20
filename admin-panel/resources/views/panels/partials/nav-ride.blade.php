@php
    $r = fn ($p) => request()->routeIs($p) ? 'active' : '';
    $pl = \App\Models\HomeBuilderLayout::where('service_slug', 'parcel')->first();
@endphp
<div class="t">Overview</div>
<a class="{{ $r('admin.ride-panel.dashboard') }}" href="{{ route('admin.ride-panel.dashboard') }}"><i class="fas fa-gauge"></i> Dashboard</a>
<div class="t">Operations</div>
<a class="{{ $r('admin.ride-panel.rides*') }}" href="{{ route('admin.ride-panel.rides') }}"><i class="fas fa-taxi"></i> Ride Bookings</a>
<a class="{{ $r('admin.ride-panel.rentals*') }}" href="{{ route('admin.ride-panel.rentals') }}"><i class="fas fa-clock"></i> Hourly Rentals</a>
<a class="{{ $r('admin.ride-panel.parcels*') }}" href="{{ route('admin.ride-panel.parcels') }}"><i class="fas fa-box"></i> Parcel Orders</a>
<div class="t">Drivers</div>
<a class="{{ $r('admin.ride-panel.driver-vehicles*') }}" href="{{ route('admin.ride-panel.driver-vehicles') }}"><i class="fas fa-car-on"></i> Driver Vehicles @php $__dvw = \App\Models\DriverVehicle::where('status', 'pending')->count(); @endphp @if($__dvw > 0)<span class="badge rounded-pill text-bg-warning ms-auto">{{ $__dvw }}</span>@endif</a>
<a class="{{ $r('admin.ride-panel.vehicle-classes*') }}" href="{{ route('admin.ride-panel.vehicle-classes') }}"><i class="fas fa-id-card-clip"></i> Vehicle Classes</a>
<a class="{{ $r('admin.ride-panel.document-types*') }}" href="{{ route('admin.ride-panel.document-types') }}"><i class="fas fa-file-shield"></i> Driver Documents</a>
<div class="t">Money</div>
<a class="{{ $r('admin.ride-panel.earnings*') }}" href="{{ route('admin.ride-panel.earnings') }}"><i class="fas fa-receipt"></i> Driver Earnings</a>
<a class="{{ $r('admin.ride-panel.withdrawals*') }}" href="{{ route('admin.ride-panel.withdrawals') }}"><i class="fas fa-money-bill-transfer"></i> Withdrawals</a>
<a class="{{ $r('admin.ride-panel.money-settings*') }}" href="{{ route('admin.ride-panel.money-settings') }}"><i class="fas fa-percent"></i> Commission Settings</a>
<div class="t">Configuration</div>
<a class="{{ $r('admin.ride-panel.ride-types*') . $r('admin.ride-panel.vehicles') }}" href="{{ route('admin.ride-panel.ride-types') }}"><i class="fas fa-car-side"></i> Ride Vehicle Types</a>
<a class="{{ $r('admin.ride-panel.parcel-types*') }}" href="{{ route('admin.ride-panel.parcel-types') }}"><i class="fas fa-truck-ramp-box"></i> Parcel Vehicle Types</a>
<a class="{{ $r('admin.ride-panel.packages*') }}" href="{{ route('admin.ride-panel.packages') }}"><i class="fas fa-stopwatch"></i> Rental Packages</a>
<div class="t">Customer App</div>
<a href="{{ $pl ? route('admin.home-layouts.edit', $pl) : route('admin.home-layouts.index') }}"><i class="fas fa-table-columns"></i> Home Layout Builder</a>
<a href="{{ route('admin.drivers.index') }}"><i class="fas fa-id-card"></i> Drivers</a>
