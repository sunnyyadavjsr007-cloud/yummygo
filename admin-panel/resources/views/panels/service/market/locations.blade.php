@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Cities')
@section('header', 'Cities')
@section('subtitle', 'Where the marketplace operates')

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')<a href="{{ route($mk . 'cities.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> Add city</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-hero">
        <h2>Service locations</h2>
        <p>Cities hold map areas. Draw each area as a circle or a boundary on the map: a customer is served when their saved address falls inside an area that a professional covers, the same way delivery zones work for food and groceries.</p>
        <div class="sv-chips">
            <a class="sv-chip" href="{{ route($mk . 'areas') }}"><i class="fas fa-draw-polygon"></i>All map areas</a>
            <span class="sv-chip"><i class="fas fa-city"></i>{{ $kpi['cities'] }} cities</span>
            <span class="sv-chip"><i class="fas fa-map-location-dot"></i>{{ $kpi['active_areas'] }} of {{ $kpi['areas'] }} areas on</span>
        </div>
    </div>

    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-city"></i></span><div class="l">Cities</div><div class="v">{{ $kpi['cities'] }}</div><div class="n">{{ $kpi['active_cities'] }} active</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-draw-polygon"></i></span><div class="l">Map areas</div><div class="v">{{ $kpi['areas'] }}</div><div class="n">{{ $kpi['active_areas'] }} accepting bookings</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-triangle-exclamation"></i></span><div class="l">Not on the map</div><div class="v">{{ $kpi['unmapped'] }}</div><div class="n">older text-matched areas to redraw</div></div>
    </div>

    <div class="sv-surface sv-filter"><div class="sv-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-5"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="City or state"></div>
            <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="active" @selected($status === 'active')>Active</option><option value="off" @selected($status === 'off')>Switched off</option></select></div>
            <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
            <div class="col-md-2"><a href="{{ route($mk . 'locations') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
        </form>
    </div></div>

    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>City</th><th>State</th><th>Map areas</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($cities as $c)
                <tr>
                    <td><a href="{{ route($mk . 'cities.show', $c) }}" class="fw-bold text-decoration-none">{{ $c->name }}</a></td>
                    <td class="text-muted">{{ $c->state ?: '–' }}{{ $c->country && $c->country !== 'India' ? ', ' . $c->country : '' }}</td>
                    <td>{{ $c->areas_count }}</td>
                    <td><span class="badge-st {{ $c->is_active ? 'ok' : '' }}">{{ $c->is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route($mk . 'cities.show', $c) }}" class="btn btn-sm btn-soft">Open</a>
                        <a href="{{ route($mk . 'cities.edit', $c) }}" class="btn btn-sm btn-light">Edit</a>
                        <a href="{{ route($mk . 'areas.create', ['city_id' => $c->id]) }}" class="btn btn-sm btn-light" title="Draw an area"><i class="fas fa-draw-polygon"></i></a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="sv-empty"><i class="fas fa-city"></i>No cities {{ $q || $status ? 'match these filters' : 'yet' }}.<div class="mt-2"><a href="{{ route($mk . 'cities.create') }}" class="btn btn-pc btn-sm">Add the first city</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $cities->links() }}</div>
    </div>
</div>
@endsection
