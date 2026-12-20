@php
    $r = fn ($p) => request()->routeIs($p) ? 'active' : '';
    $role = $ctx['role'] ?? 'owner';
    $can = fn ($a) => \App\Modules\ServiceBooking\Support\ProviderAccess::allows($role, $a);
@endphp
<div class="t">Overview</div>
<a class="{{ $r('provider.dashboard') }}" href="{{ route('provider.dashboard') }}"><i class="fas fa-gauge"></i> Dashboard</a>
@if($can('bookings'))
<div class="t">Work</div>
<a class="{{ $r('provider.requests') }}" href="{{ route('provider.requests') }}"><i class="fas fa-bell"></i> Booking requests</a>
<a class="{{ $r('provider.bookings') }}" href="{{ route('provider.bookings') }}"><i class="fas fa-calendar-check"></i> My bookings</a>
@endif
<a class="{{ $r('provider.reviews') }}" href="{{ route('provider.reviews') }}"><i class="fas fa-star"></i> Reviews</a>
@if($can('finance'))
<div class="t">Money</div>
<a class="{{ $r('provider.earnings') }}" href="{{ route('provider.earnings') }}"><i class="fas fa-wallet"></i> Earnings &amp; payouts</a>
@endif
<div class="t">My business</div>
<a class="{{ $r('provider.profile') }}" href="{{ route('provider.profile') }}"><i class="fas fa-id-card"></i> Profile &amp; bank</a>
@if($can('documents'))<a class="{{ $r('provider.documents') }}" href="{{ route('provider.documents') }}"><i class="fas fa-file-shield"></i> Documents</a>@endif
<a class="{{ $r('provider.services') }}" href="{{ route('provider.services') }}"><i class="fas fa-screwdriver-wrench"></i> My services &amp; pricing</a>
<a class="{{ $r('provider.schedule') }}" href="{{ route('provider.schedule') }}"><i class="fas fa-calendar-days"></i> Hours &amp; areas</a>
@if($can('technicians'))<a class="{{ $r('provider.technicians') }}" href="{{ route('provider.technicians') }}"><i class="fas fa-helmet-safety"></i> Technicians</a>@endif
@if($can('staff'))<a class="{{ $r('provider.staff') }}" href="{{ route('provider.staff') }}"><i class="fas fa-users"></i> My team</a>@endif
