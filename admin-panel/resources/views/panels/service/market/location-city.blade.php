@extends('layouts.panel')
@section('panel', 'service')
@section('title', $city->name)
@section('header', $city->name)
@section('subtitle', trim(($city->state ? $city->state . ', ' : '') . $city->country))

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')
    <a href="{{ route($mk . 'locations') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Cities</a>
    <a href="{{ route($mk . 'cities.edit', $city) }}" class="btn btn-light btn-sm">Edit city</a>
    <a href="{{ route($mk . 'areas.create', ['city_id' => $city->id]) }}" class="btn btn-pc btn-sm"><i class="fas fa-draw-polygon me-1"></i> Draw an area</a>
@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-surface"><div class="sv-body">
        <dl class="sv-kv mb-0">
            <dt>Status</dt><dd><span class="badge-st {{ $city->is_active ? 'ok' : '' }}">{{ $city->is_active ? 'Active' : 'Off' }}</span></dd>
            <dt>Map areas</dt><dd>{{ $areas->count() }} ({{ $areas->where('is_active', true)->count() }} on)</dd>
        </dl>
    </div></div>

    <div class="sv-surface">
        <div class="sv-head"><div><h5>Map areas in {{ $city->name }}</h5><div class="sub">Customers inside one of these shapes can book</div></div></div>
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Area</th><th>Shape</th><th>On</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($areas as $a)
                <tr>
                    <td><a class="fw-bold text-decoration-none" href="{{ route($mk . 'areas.show', $a) }}">{{ $a->name }}</a></td>
                    <td>@if($a->isGeofence())<span class="badge text-bg-light"><i class="fas fa-map-marker-alt me-1"></i>{{ $a->shapeLabel() }}</span>@else<span class="badge text-bg-warning">{{ $a->shapeLabel() }}</span>@endif</td>
                    <td><form method="POST" action="{{ route($mk . 'areas.toggle', $a) }}">@csrf<div class="form-check form-switch"><input class="form-check-input" type="checkbox" onchange="this.form.submit()" @checked($a->is_active)></div></form></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route($mk . 'areas.show', $a) }}" class="btn btn-sm btn-soft">View</a>
                        <a href="{{ route($mk . 'areas.edit', $a) }}" class="btn btn-sm btn-light">{{ $a->isGeofence() ? 'Edit on map' : 'Draw on map' }}</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4"><div class="sv-empty"><i class="fas fa-draw-polygon"></i>No areas drawn yet.<div class="mt-2"><a href="{{ route($mk . 'areas.create', ['city_id' => $city->id]) }}" class="btn btn-pc btn-sm">Draw the first area</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
    </div>

    <form method="POST" action="{{ route($mk . 'cities.destroy', $city) }}" onsubmit="return confirm('Delete {{ $city->name }} and all its areas?')">@csrf @method('DELETE')
        <button class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i> Delete city</button>
    </form>
</div>
@endsection
