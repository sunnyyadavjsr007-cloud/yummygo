@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $t ? 'Edit parcel vehicle' : 'New parcel vehicle')
@section('header', $t ? 'Edit ' . $t->name : 'New parcel vehicle')
@section('subtitle', 'Weight limit and fares for parcels')

@php
    $rp = 'admin.ride-panel.';
    $v = fn ($k, $d = null) => old($k, $t?->{$k} ?? $d);
@endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<form method="POST" enctype="multipart/form-data" class="sv-form" action="{{ $t ? route('admin.parcel-vehicle-types.update', $t) : route('admin.parcel-vehicle-types.store') }}">
    @csrf @if($t) @method('PUT') @endif
    <input type="hidden" name="_return" value="panel">
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="sv-surface"><div class="sv-head"><h5>Details and fares</h5></div><div class="sv-body row g-3">
                <div class="col-md-6"><label class="form-label">Name</label><input name="name" class="form-control @error('name') is-invalid @enderror" required maxlength="120" value="{{ $v('name') }}" placeholder="e.g. Mini Truck">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-3"><label class="form-label">Min weight (kg)</label><input name="min_weight_kg" type="number" step="0.01" min="0" class="form-control @error('min_weight_kg') is-invalid @enderror" value="{{ $v('min_weight_kg', 0) }}">@error('min_weight_kg')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Below this, a smaller vehicle is offered.</div></div>
                <div class="col-md-3"><label class="form-label">Max weight (kg)</label><input name="max_weight_kg" type="number" step="0.01" min="1" class="form-control" required value="{{ $v('max_weight_kg', 50) }}"><div class="form-text">Above this the vehicle is not offered.</div></div>
                <div class="col-md-4"><label class="form-label">Base fare {{ \App\Support\Currency::symbol() }}</label><input name="base_fare" type="number" step="0.01" min="0" class="form-control" required value="{{ $v('base_fare', 60) }}"></div>
                <div class="col-md-4"><label class="form-label">Per km {{ \App\Support\Currency::symbol() }}</label><input name="per_km_fare" type="number" step="0.01" min="0" class="form-control" required value="{{ $v('per_km_fare', 12) }}"></div>
                <div class="col-md-4"><label class="form-label">Order in the app</label><input name="sort_order" type="number" min="0" class="form-control" value="{{ $v('sort_order', 0) }}"></div>
                <div class="col-md-6"><label class="form-label">Icon name (fallback)</label><input name="icon" class="form-control" maxlength="64" value="{{ $v('icon') }}"></div>
            </div></div>
            <div class="sv-surface mt-3"><div class="sv-head"><h5>Extra weight</h5><div class="sub">Charged when the real weight at pickup is above what the customer declared, and still within the maximum</div></div><div class="sv-body row g-3">
                <div class="col-md-6"><label class="form-label">Rate per extra kg {{ \App\Support\Currency::symbol() }}</label><input name="extra_weight_rate" type="number" step="0.01" min="0" class="form-control" value="{{ $v('extra_weight_rate') }}" placeholder="Empty uses the global rate"></div>
                <div class="col-md-6"><label class="form-label">Tolerance %</label><input name="weight_tolerance_percent" type="number" step="0.01" min="0" max="100" class="form-control" value="{{ $v('weight_tolerance_percent', 0) }}"><div class="form-text">No charge while the real weight is within this percent of the declared weight.</div></div>
            </div></div>
            <div class="sv-surface mt-3"><div class="sv-head"><h5>Waiting and loading</h5><div class="sub">Time the driver waits at pickup or drop, and help with loading</div></div><div class="sv-body row g-3">
                <div class="col-md-6"><label class="form-label">Free waiting minutes</label><input name="free_waiting_minutes" type="number" min="0" class="form-control" value="{{ $v('free_waiting_minutes', 0) }}"></div>
                <div class="col-md-6"><label class="form-label">Waiting charge per minute {{ \App\Support\Currency::symbol() }}</label><input name="waiting_charge_per_min" type="number" step="0.01" min="0" class="form-control" value="{{ $v('waiting_charge_per_min', 0) }}"></div>
                <div class="col-md-6"><div class="form-check form-switch mt-4"><input type="checkbox" class="form-check-input" name="loading_help_available" value="1" id="lh" @checked(old('loading_help_available', $t?->loading_help_available))><label class="form-check-label" for="lh">Driver can help with loading</label></div></div>
                <div class="col-md-6"><label class="form-label">Loading help charge {{ \App\Support\Currency::symbol() }}</label><input name="loading_help_charge" type="number" step="0.01" min="0" class="form-control" value="{{ $v('loading_help_charge', 0) }}"></div>
            </div></div>
            <div class="sv-surface mt-3"><div class="sv-head"><h5>Size limit (optional)</h5><div class="sub">For bulky but light goods</div></div><div class="sv-body row g-3">
                <div class="col-md-4"><label class="form-label">Length cm</label><input name="max_length_cm" type="number" step="0.01" min="1" class="form-control" value="{{ $v('max_length_cm') }}"></div>
                <div class="col-md-4"><label class="form-label">Width cm</label><input name="max_width_cm" type="number" step="0.01" min="1" class="form-control" value="{{ $v('max_width_cm') }}"></div>
                <div class="col-md-4"><label class="form-label">Height cm</label><input name="max_height_cm" type="number" step="0.01" min="1" class="form-control" value="{{ $v('max_height_cm') }}"></div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="sv-surface mb-3"><div class="sv-head"><div><h5>Vehicle image</h5><div class="sub">Shown when the customer picks a vehicle</div></div></div><div class="sv-body">
                @if($t?->image_url)
                    <img src="{{ $t->image_url }}" class="sv-thumb lg mb-3" alt="{{ $t->name }}">
                    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="remove_image" value="1" id="rm"><label class="form-check-label small" for="rm">Remove current image</label></div>
                @endif
                <label class="form-label">{{ $t?->image_url ? 'Replace image' : 'Upload image' }}</label>
                <input type="file" name="image" accept="image/*" class="form-control @error('image') is-invalid @enderror">@error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="small text-muted mt-1">JPG, PNG, WebP or SVG, up to 4 MB.</div>
                <label class="form-label mt-3">…or paste an image link</label>
                <input name="image_url" type="url" class="form-control" placeholder="https://" value="{{ old('image_url') }}">
            </div></div>
            <div class="sv-surface mb-3"><div class="sv-body"><div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked($v('is_active', true))><label class="form-check-label" for="act">Shown to customers</label></div></div></div>
            <div class="d-flex gap-2"><button class="btn btn-pc">Save vehicle</button><a href="{{ $t ? route($rp . 'parcel-types.show', $t) : route($rp . 'parcel-types') }}" class="btn btn-light">Cancel</a></div>
        </div>
    </div>
</form>
@endsection
