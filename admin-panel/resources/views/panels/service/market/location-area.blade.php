@extends('layouts.panel')
@section('panel', 'service')
@section('title', $area ? 'Edit service area' : 'New service area')
@section('header', $area ? 'Edit service area' : 'New service area in ' . $city->name)
@section('subtitle', 'Draw where professionals can work. Customers are matched by the location of their saved address, like delivery zones.')

@php
    $mk = 'admin.service-panel.market.';
    $type = old('area_type', $area?->area_type === 'polygon' ? 'polygon' : 'circle');
    $shapes = $others->filter(fn ($a) => $a->isGeofence())->map(fn ($a) => [
        'name' => $a->name, 'type' => $a->area_type, 'lat' => $a->latitude !== null ? (float) $a->latitude : null,
        'lng' => $a->longitude !== null ? (float) $a->longitude : null, 'radius_km' => (float) $a->radius_km, 'points' => $a->polygonPoints(),
    ])->values();
@endphp

@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-4">
        <div class="sv-surface sv-form"><div class="sv-body">
            @if($errors->any())
                <div class="alert alert-danger py-2 small"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" id="areaForm" action="{{ $area ? route($mk . 'areas.update', $area) : route($mk . 'areas.store') }}">
                @csrf @if($area) @method('PUT') @endif
                <input type="hidden" name="area_type" id="areaType" value="{{ $type }}">
                <input type="hidden" name="latitude" id="lat" value="{{ old('latitude', $area?->latitude) }}">
                <input type="hidden" name="longitude" id="lng" value="{{ old('longitude', $area?->longitude) }}">
                <input type="hidden" name="polygon_coordinates" id="poly" value="{{ old('polygon_coordinates', $area && $area->area_type === 'polygon' ? json_encode($area->polygonPoints()) : '') }}">

                <div class="mb-3">
                    <label class="form-label fw-semibold">City</label>
                    <select name="city_id" class="form-select form-select-sm">@foreach($cities as $c)<option value="{{ $c->id }}" @selected((int) old('city_id', $city->id) === $c->id)>{{ $c->name }}</option>@endforeach</select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Area name</label>
                    <input name="name" class="form-control form-control-sm" value="{{ old('name', $area?->name) }}" placeholder="e.g. Kothrud, Phaltan town" required maxlength="160">
                </div>

                <label class="form-label fw-semibold">Shape</label>
                <div class="btn-group w-100 mb-3" role="group">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="modeCircle">Circle (centre + radius)</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="modePolygon">Draw boundary</button>
                </div>

                <div id="circleBox" class="mb-3">
                    <div class="small text-muted mb-2">Click the map (or search a place) to set the centre, then set the radius.</div>
                    <label class="form-label small mb-1">Radius: <strong id="radiusText">{{ old('radius_km', $area?->radius_km ?? 5) }}</strong> km</label>
                    <input type="range" class="form-range" id="radius" min="0.5" max="50" step="0.5" value="{{ old('radius_km', $area?->radius_km ?? 5) }}">
                    <input type="hidden" name="radius_km" id="radiusInput" value="{{ old('radius_km', $area?->radius_km ?? 5) }}">
                </div>

                <div id="polyBox" class="mb-3" style="display:none">
                    <div class="small text-muted mb-2">Click the map to add corners of the boundary. Needs at least 3 points.</div>
                    <div class="d-flex gap-2 align-items-center">
                        <span class="badge text-bg-light" id="pointCount">0 points</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="undoPoint">Undo last</button>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="clearPoints">Clear</button>
                    </div>
                </div>

                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="active" @checked(old('is_active', $area?->is_active ?? true))>
                    <label class="form-check-label" for="active">Accepting bookings in this area</label>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-pc btn-sm">Save area</button>
                    <a href="{{ route($mk . 'cities.show', $city) }}" class="btn btn-sm btn-light">Cancel</a>
                </div>
            </form>
        </div></div>
    </div>
    <div class="col-lg-8">
        <div class="sv-surface"><div class="sv-body p-2">
            <div class="input-group input-group-sm mb-2">
                <input id="search" class="form-control" placeholder="Search a place, e.g. Phaltan, Satara">
                <button type="button" class="btn btn-outline-secondary" id="searchBtn">Search</button>
                <button type="button" class="btn btn-outline-secondary" id="useMyCity" title="Show the city on the map">Go to {{ $city->name }}</button>
            </div>
            <div id="areaMap" style="height:520px;border-radius:8px;background:#eef2f6"></div>
            <div class="small text-muted mt-2">Grey shapes are the other active areas, so you can see overlaps.</div>
        </div></div>
    </div>
</div>
@include('partials.google-maps-shim')
@endsection

@section('scripts')
<script>
(function () {
    var el = document.getElementById('areaMap');
    var others = @json($shapes);
    var cityName = @json($city->name);
    function fail() { el.innerHTML = '<div class="alert alert-warning m-0">Map could not load. Check the Google Maps API key under Settings &rarr; Map.</div>'; }

    function start() {
        var map = L.map('areaMap').setView([20.5937, 78.9629], 5);
        var typeInput = document.getElementById('areaType'), latIn = document.getElementById('lat'), lngIn = document.getElementById('lng');
        var polyIn = document.getElementById('poly'), radiusIn = document.getElementById('radiusInput');
        var slider = document.getElementById('radius'), radiusText = document.getElementById('radiusText');
        var marker = null, circle = null, polyLayer = null, points = [];
        var km = parseFloat(radiusIn.value) || 5;
        var grey = { strokeColor: '#94a3b8', color: '#94a3b8', fillColor: '#94a3b8', fillOpacity: 0.12, weight: 1, strokeWeight: 1, clickable: false };
        var blue = { strokeColor: '#2563eb', color: '#2563eb', fillColor: '#2563eb', fillOpacity: 0.18, weight: 2, strokeWeight: 2 };

        others.forEach(function (o) {
            if (o.type === 'circle' && o.lat !== null) L.circle([o.lat, o.lng], Object.assign({ radius: o.radius_km * 1000 }, grey)).addTo(map);
            if (o.type === 'polygon' && o.points) L.polygon(o.points.map(function (p) { return [p.lat, p.lng]; }), grey).addTo(map);
        });

        function setCentre(lat, lng, pan) {
            latIn.value = lat.toFixed(6); lngIn.value = lng.toFixed(6);
            if (!marker) {
                marker = L.marker([lat, lng], { draggable: true }).addTo(map);
                marker.on('dragend', function (e) { setCentre(e.latlng.lat, e.latlng.lng, false); });
                circle = L.circle([lat, lng], Object.assign({ radius: km * 1000 }, blue)).addTo(map);
            } else { marker.setLatLng([lat, lng]); circle.setLatLng([lat, lng]); }
            if (pan) map.setView([lat, lng], Math.max(11, 14 - Math.log2(Math.max(km, 1))));
        }
        function drawPoly() {
            if (polyLayer) polyLayer.remove();
            polyLayer = null;
            if (points.length >= 2) polyLayer = L.polygon(points.map(function (p) { return [p.lat, p.lng]; }), blue).addTo(map);
            polyIn.value = points.length >= 3 ? JSON.stringify(points) : '';
            document.getElementById('pointCount').textContent = points.length + ' point' + (points.length === 1 ? '' : 's');
        }
        function mode(m) {
            typeInput.value = m;
            document.getElementById('circleBox').style.display = m === 'circle' ? '' : 'none';
            document.getElementById('polyBox').style.display = m === 'polygon' ? '' : 'none';
            document.getElementById('modeCircle').classList.toggle('active', m === 'circle');
            document.getElementById('modePolygon').classList.toggle('active', m === 'polygon');
            if (marker) { marker.remove(); circle.remove(); marker = circle = null; }
            if (polyLayer) { polyLayer.remove(); polyLayer = null; }
            if (m === 'circle' && latIn.value) setCentre(parseFloat(latIn.value), parseFloat(lngIn.value), false);
            if (m === 'polygon') drawPoly();
        }

        map.on('click', function (e) {
            if (typeInput.value === 'circle') setCentre(e.latlng.lat, e.latlng.lng, false);
            else { points.push({ lat: +e.latlng.lat.toFixed(7), lng: +e.latlng.lng.toFixed(7) }); drawPoly(); }
        });
        slider.addEventListener('input', function () {
            km = parseFloat(slider.value); radiusIn.value = km; radiusText.textContent = km;
            if (circle) circle.setRadius(km * 1000);
        });
        document.getElementById('undoPoint').addEventListener('click', function () { points.pop(); drawPoly(); });
        document.getElementById('clearPoints').addEventListener('click', function () { points = []; drawPoly(); });
        document.getElementById('modeCircle').addEventListener('click', function () { mode('circle'); });
        document.getElementById('modePolygon').addEventListener('click', function () { mode('polygon'); });

        function search(q, then) {
            fetch('google-maps-shim/search?format=json&limit=1&q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (d) {
                if (d && d[0]) then(parseFloat(d[0].lat), parseFloat(d[0].lon)); else alert('Place not found');
            }).catch(function () { alert('Search failed'); });
        }
        document.getElementById('searchBtn').addEventListener('click', function () {
            var q = document.getElementById('search').value.trim();
            if (q) search(q, function (la, lo) { map.setView([la, lo], 13); });
        });
        document.getElementById('useMyCity').addEventListener('click', function () { search(cityName, function (la, lo) { map.setView([la, lo], 11); }); });
        document.getElementById('areaForm').addEventListener('submit', function (e) {
            if (typeInput.value === 'circle' && !latIn.value) { e.preventDefault(); alert('Click the map to set the centre of the area.'); }
            if (typeInput.value === 'polygon' && !polyIn.value) { e.preventDefault(); alert('Draw the boundary with at least 3 points.'); }
        });

        // load the saved shape
        var savedType = typeInput.value;
        if (polyIn.value) { try { points = JSON.parse(polyIn.value) || []; } catch (x) { points = []; } }
        mode(savedType);
        if (savedType === 'polygon' && points.length) map.fitBounds(points.map(function (p) { return [p.lat, p.lng]; }));
        else if (latIn.value) map.setView([parseFloat(latIn.value), parseFloat(lngIn.value)], 12);
        else search(cityName, function (la, lo) { map.setView([la, lo], 11); });
    }

    if (typeof L !== 'undefined') return start();
    var done = false;
    document.addEventListener('google-maps-shim:ready', function () { if (!done) { done = true; typeof L !== 'undefined' ? start() : fail(); } });
    setTimeout(function () { if (!done) { done = true; typeof L !== 'undefined' ? start() : fail(); } }, 8000);
})();
</script>
@endsection
