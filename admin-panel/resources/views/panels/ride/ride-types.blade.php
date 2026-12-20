@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Ride Vehicle Types')
@section('header', 'Ride Vehicle Types')
@section('subtitle', 'Tiers and fares customers choose from')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')<a href="{{ route($rp . 'ride-types.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New ride type</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-car-side"></i></span><div class="l">Ride types</div><div class="v">{{ $total }}</div><div class="n">{{ $active }} shown in the app</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-truck-ramp-box"></i></span><div class="l">Parcel vehicles</div><div class="v">{{ \App\Models\ParcelVehicleType::count() }}</div><div class="n"><a href="{{ route($rp . 'parcel-types') }}">Manage</a></div></div>
    </div>
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-5"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Name"></div>
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="active" @selected($status === 'active')>Active</option><option value="off" @selected($status === 'off')>Off</option></select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($rp . 'ride-types') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Vehicle</th><th>Base</th><th>Per km</th><th>Per min</th><th>Min fare</th><th>Seats</th><th>Rides</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($types as $t)
                <tr>
                    <td><a href="{{ route($rp . 'ride-types.show', $t) }}" class="d-flex align-items-center gap-3 text-decoration-none text-reset">
                        @if($t->image_url)<img src="{{ $t->image_url }}" class="sv-thumb" alt="">@else<span class="sv-thumb-ph"><i class="fas fa-car-side"></i></span>@endif
                        <span class="fw-bold">{{ $t->name }}<div class="small text-muted fw-normal">ETA {{ $t->eta_mins }} min @if($t->surge_multiplier > 1)· surge ×{{ $t->surge_multiplier }}@endif</div></span></a></td>
                    <td>{{ \App\Support\Currency::symbol() }}{{ $t->base_fare }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $t->per_km_fare }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $t->per_minute_fare }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $t->minimum_fare }}</td><td>{{ $t->capacity }}</td><td>{{ $t->bookings_count }}</td>
                    <td><span class="badge-st {{ $t->is_active ? 'ok' : '' }}">{{ $t->is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="text-end text-nowrap"><a href="{{ route($rp . 'ride-types.show', $t) }}" class="btn btn-sm btn-soft">View</a> <a href="{{ route($rp . 'ride-types.edit', $t) }}" class="btn btn-sm btn-light">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="9"><div class="sv-empty"><i class="fas fa-car-side"></i>No ride types {{ $q || $status ? 'match these filters' : 'yet' }}.<div class="mt-2"><a href="{{ route($rp . 'ride-types.create') }}" class="btn btn-pc btn-sm">Add a ride type</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $types->links() }}</div>
    </div>
</div>
@endsection
