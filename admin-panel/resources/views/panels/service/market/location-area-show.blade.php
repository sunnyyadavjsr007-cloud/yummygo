@extends('layouts.panel')
@section('panel', 'service')
@section('title', $area->name)
@section('header', $area->name)
@section('subtitle', ($area->city?->name ?? '') . ' · ' . $area->shapeLabel())

@php
    $mk = 'admin.service-panel.market.';
    $shape = ['type' => $area->area_type, 'lat' => $area->latitude !== null ? (float) $area->latitude : null, 'lng' => $area->longitude !== null ? (float) $area->longitude : null,
        'radius_km' => (float) $area->radius_km, 'points' => $area->polygonPoints()];
@endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')
    <a href="{{ route($mk . 'areas') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Areas</a>
    <a href="{{ route($mk . 'areas.edit', $area) }}" class="btn btn-pc btn-sm"><i class="fas fa-draw-polygon me-1"></i> {{ $area->isGeofence() ? 'Edit on map' : 'Draw on map' }}</a>
@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-5">
        <div class="sv-surface mb-3"><div class="sv-head"><h5>Details</h5></div><div class="sv-body">
            <dl class="sv-kv mb-0">
                <dt>City</dt><dd><a href="{{ route($mk . 'cities.show', $area->city_id) }}" class="text-decoration-none">{{ $area->city?->name }}</a></dd>
                <dt>Status</dt><dd><span class="badge-st {{ $area->is_active ? 'ok' : '' }}">{{ $area->is_active ? 'Accepting bookings' : 'Off' }}</span></dd>
                <dt>Shape</dt><dd>{{ $area->shapeLabel() }}</dd>
                @if($area->latitude !== null)<dt>Centre</dt><dd>{{ number_format((float) $area->latitude, 5) }}, {{ number_format((float) $area->longitude, 5) }}</dd>@endif
                <dt>Services limited to it</dt><dd>{{ $services }}</dd>
            </dl>
            @unless($area->isGeofence())
                <div class="alert alert-warning small mt-3 mb-0">This is an older area matched by text. It is not on the map, so it cannot match customers by location. Draw it to switch it over.</div>
            @endunless
        </div></div>
        <div class="sv-surface"><div class="sv-head"><div><h5>Providers serving it</h5><div class="sub">{{ $providers->count() }} chosen this area</div></div></div>
            <div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
                @forelse($providers as $p)
                    <tr><td><a class="fw-semibold text-decoration-none" href="{{ route($mk . 'providers.show', $p->id) }}">{{ $p->display_name }}</a></td><td><span class="badge-st {{ $p->status === 'approved' ? 'ok' : '' }}">{{ ucfirst($p->status) }}</span></td><td class="text-end small text-muted">{{ $p->is_active ? '' : 'paused' }}</td></tr>
                @empty
                    <tr><td><div class="sv-empty"><i class="fas fa-user-gear"></i>No provider has chosen this area yet.</div></td></tr>
                @endforelse
            </tbody></table></div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="sv-surface"><div class="sv-body p-2"><div id="areaMap" style="height:480px;border-radius:14px;background:#eef2f6"></div></div></div>
    </div>
</div>
@include('partials.google-maps-shim')
@endsection

@section('scripts')
<script>
(function () {
    var el = document.getElementById('areaMap'), s = @json($shape);
    function start() {
        var map = L.map('areaMap');
        var style = { strokeColor: '#6d28d9', color: '#6d28d9', fillColor: '#6d28d9', fillOpacity: .2, weight: 2, strokeWeight: 2 };
        if (s.type === 'circle' && s.lat !== null) {
            L.circle([s.lat, s.lng], Object.assign({ radius: s.radius_km * 1000 }, style)).addTo(map);
            L.marker([s.lat, s.lng]).addTo(map);
            map.setView([s.lat, s.lng], Math.max(8, Math.round(14 - Math.log2(Math.max(s.radius_km, 1)))));
        } else if (s.type === 'polygon' && s.points) {
            var pts = s.points.map(function (p) { return [p.lat, p.lng]; });
            L.polygon(pts, style).addTo(map);
            map.fitBounds(pts);
        } else if (s.lat !== null) { map.setView([s.lat, s.lng], 11); }
        else { map.setView([20.5937, 78.9629], 5); }
    }
    function fail() { el.innerHTML = '<div class="alert alert-warning m-0">Map could not load. Check the Google Maps API key under Settings &rarr; Map.</div>'; }
    if (typeof L !== 'undefined') return start();
    var done = false;
    document.addEventListener('google-maps-shim:ready', function () { if (!done) { done = true; typeof L !== 'undefined' ? start() : fail(); } });
    setTimeout(function () { if (!done) { done = true; typeof L !== 'undefined' ? start() : fail(); } }, 8000);
})();
</script>
@endsection
