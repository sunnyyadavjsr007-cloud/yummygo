@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Parcel Vehicle Types')
@section('header', 'Parcel Vehicle Types')
@section('subtitle', 'Vehicles customers pick for parcels, with weight limits and fares')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')<a href="{{ route($rp . 'parcel-types.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New parcel vehicle</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-truck-ramp-box"></i></span><div class="l">Parcel vehicles</div><div class="v">{{ $total }}</div><div class="n">{{ $active }} shown in the app</div></div>
    </div>
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-5"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Name"></div>
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="active" @selected($status === 'active')>Active</option><option value="off" @selected($status === 'off')>Off</option></select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($rp . 'parcel-types') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Vehicle</th><th>Max weight</th><th>Base</th><th>Per km</th><th>Parcels</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($types as $t)
                <tr>
                    <td><a href="{{ route($rp . 'parcel-types.show', $t) }}" class="d-flex align-items-center gap-3 text-decoration-none text-reset">
                        @if($t->image_url)<img src="{{ $t->image_url }}" class="sv-thumb" alt="">@else<span class="sv-thumb-ph"><i class="fas fa-truck"></i></span>@endif
                        <span class="fw-bold">{{ $t->name }}</span></a></td>
                    <td>{{ rtrim(rtrim((string) $t->max_weight_kg, '0'), '.') }} kg</td><td>{{ \App\Support\Currency::symbol() }}{{ $t->base_fare }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $t->per_km_fare }}</td><td>{{ $t->parcel_orders_count }}</td>
                    <td><span class="badge-st {{ $t->is_active ? 'ok' : '' }}">{{ $t->is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="text-end text-nowrap"><a href="{{ route($rp . 'parcel-types.show', $t) }}" class="btn btn-sm btn-soft">View</a> <a href="{{ route($rp . 'parcel-types.edit', $t) }}" class="btn btn-sm btn-light">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="sv-empty"><i class="fas fa-truck-ramp-box"></i>No parcel vehicles {{ $q || $status ? 'match these filters' : 'yet' }}.<div class="mt-2"><a href="{{ route($rp . 'parcel-types.create') }}" class="btn btn-pc btn-sm">Add a parcel vehicle</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $types->links() }}</div>
    </div>
</div>
@endsection
