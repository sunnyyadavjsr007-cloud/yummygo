@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Service areas')
@section('header', 'Service areas')
@section('subtitle', 'Map areas where professionals can work')

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')<a href="{{ route($mk . 'locations') }}" class="btn btn-light btn-sm">Cities</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-surface sv-filter"><div class="sv-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3"><label class="form-label">Search</label><input name="q" value="{{ $f['q'] ?? '' }}" class="form-control" placeholder="Area name"></div>
            <div class="col-md-2"><label class="form-label">City</label><select name="city_id" class="form-select"><option value="">All</option>@foreach($cities as $c)<option value="{{ $c->id }}" @selected((string) ($f['city_id'] ?? '') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="active" @selected(($f['status'] ?? '') === 'active')>On</option><option value="off" @selected(($f['status'] ?? '') === 'off')>Off</option></select></div>
            <div class="col-md-2"><label class="form-label">Shape</label><select name="shape" class="form-select"><option value="">All</option><option value="circle" @selected(($f['shape'] ?? '') === 'circle')>Circle</option><option value="polygon" @selected(($f['shape'] ?? '') === 'polygon')>Boundary</option><option value="legacy" @selected(($f['shape'] ?? '') === 'legacy')>Not on map</option></select></div>
            <div class="col-md-1"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Go</button></div>
            <div class="col-md-2"><a href="{{ route($mk . 'areas') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
        </form>
    </div></div>

    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Area</th><th>City</th><th>Shape</th><th>Providers</th><th>On</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($areas as $a)
                <tr>
                    <td><a class="fw-bold text-decoration-none" href="{{ route($mk . 'areas.show', $a) }}">{{ $a->name }}</a></td>
                    <td class="text-muted">{{ $a->city?->name }}</td>
                    <td>@if($a->isGeofence())<span class="badge text-bg-light"><i class="fas fa-map-marker-alt me-1"></i>{{ $a->shapeLabel() }}</span>@else<span class="badge text-bg-warning" title="Open it and draw the shape to switch it to location matching">{{ $a->shapeLabel() }}</span>@endif</td>
                    <td>{{ $providerCounts[$a->id] ?? 0 }}</td>
                    <td><form method="POST" action="{{ route($mk . 'areas.toggle', $a) }}">@csrf<div class="form-check form-switch"><input class="form-check-input" type="checkbox" onchange="this.form.submit()" @checked($a->is_active)></div></form></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route($mk . 'areas.show', $a) }}" class="btn btn-sm btn-soft">View</a>
                        <a href="{{ route($mk . 'areas.edit', $a) }}" class="btn btn-sm btn-light">{{ $a->isGeofence() ? 'Edit' : 'Draw' }}</a>
                        <form method="POST" action="{{ route($mk . 'areas.destroy', $a) }}" class="d-inline" onsubmit="return confirm('Remove {{ $a->name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-draw-polygon"></i>No areas match. Open a city and draw one on the map.<div class="mt-2"><a href="{{ route($mk . 'locations') }}" class="btn btn-pc btn-sm">Go to cities</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $areas->links() }}</div>
    </div>
</div>
@endsection
