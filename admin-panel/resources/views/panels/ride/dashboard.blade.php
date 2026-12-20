@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Dashboard')
@section('header', 'Ride & Parcel Dashboard')
@section('subtitle', 'Live view of rides, rentals and parcel deliveries')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="sv-hero">
        <h2>Ride &amp; Parcel</h2>
        <p>What is happening on the road right now: trips waiting for a driver, trips under way, parcels in transit and today's revenue.</p>
        <div class="sv-chips">
            <a class="sv-chip" href="{{ route($rp . 'rides', ['status' => 'pending']) }}"><i class="fas fa-magnifying-glass-location"></i>{{ $stats['searching'] }} searching for a driver</a>
            <a class="sv-chip" href="{{ route($rp . 'rides') }}"><i class="fas fa-route"></i>{{ $stats['active_rides'] }} active trips</a>
            <a class="sv-chip" href="{{ route($rp . 'parcels') }}"><i class="fas fa-truck-fast"></i>{{ $stats['parcels_active'] }} parcels in transit</a>
        </div>
    </div>

    <div class="sv-kpis">
        @foreach([
            ['Rides today', $stats['rides_today'], 'fa-taxi'], ['Rentals today', $stats['rentals_today'], 'fa-clock'], ['Active trips', $stats['active_rides'], 'fa-route'],
            ['Searching for driver', $stats['searching'], 'fa-magnifying-glass-location'], ['Ride revenue today', \App\Support\Currency::symbol() . number_format($stats['revenue_today'], \App\Models\AppSetting::currencyDecimals()), 'fa-indian-rupee-sign'],
            ['Parcels today', $stats['parcels_today'], 'fa-box'], ['Parcels in transit', $stats['parcels_active'], 'fa-truck-fast'], ['Ride-enabled drivers', $stats['ride_drivers'], 'fa-id-card'],
        ] as [$label, $value, $icon])
            <div class="sv-kpi"><span class="ic"><i class="fas {{ $icon }}"></i></span><div class="l">{{ $label }}</div><div class="v">{{ $value }}</div></div>
        @endforeach
    </div>

    <div class="sv-surface">
        <div class="sv-head"><div><h5>Recent bookings</h5><div class="sub">Latest 8</div></div><a href="{{ route($rp . 'rides') }}" class="btn btn-sm btn-soft">View all</a></div>
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Ride</th><th>Type</th><th>Customer</th><th>Route</th><th>Fare</th><th>Status</th></tr></thead><tbody>
            @forelse($recent as $b)
                <tr>
                    <td><a class="fw-bold text-decoration-none" href="{{ route($rp . 'rides.show', $b) }}">{{ $b->ride_number }}</a></td>
                    <td>{{ ucfirst($b->booking_type) }} · {{ $b->vehicleType?->name ?? '—' }}</td>
                    <td>{{ $b->user?->name ?? '—' }}</td>
                    <td class="small text-muted">{{ \Illuminate\Support\Str::limit($b->pickup_address, 28) }} → {{ \Illuminate\Support\Str::limit($b->drop_address, 28) }}</td>
                    <td>{{ \App\Support\Currency::symbol() }}{{ number_format($b->fare, \App\Models\AppSetting::currencyDecimals()) }}</td>
                    <td><span class="badge-st {{ $b->status === 'completed' ? 'ok' : ($b->status === 'cancelled' ? 'bad' : 'info') }}">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-taxi"></i>No bookings yet.</div></td></tr>
            @endforelse
            </tbody></table></div>
    </div>
</div>
@endsection
