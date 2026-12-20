@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $t ? 'Edit ride type' : 'New ride type')
@section('header', $t ? 'Edit ' . $t->name : 'New ride type')
@section('subtitle', 'Fares are worked out from these numbers in the customer app')

@php
    $rp = 'admin.ride-panel.';
    $v = fn ($k, $d = null) => old($k, $t?->{$k} ?? $d);
@endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<form method="POST" enctype="multipart/form-data" class="sv-form" action="{{ $t ? route('admin.ride-vehicle-types.update', $t) : route('admin.ride-vehicle-types.store') }}">
    @csrf @if($t) @method('PUT') @endif
    <input type="hidden" name="_return" value="panel">
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Name and fares</h5></div><div class="sv-body row g-3">
                <div class="col-md-6"><label class="form-label">Name</label><input name="name" class="form-control @error('name') is-invalid @enderror" required maxlength="120" value="{{ $v('name') }}" placeholder="e.g. Cab XL">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-3"><label class="form-label">Seats</label><input name="capacity" type="number" min="1" max="99" class="form-control" value="{{ $v('capacity', 4) }}"></div>
                <div class="col-md-3"><label class="form-label">ETA (minutes)</label><input name="eta_mins" type="number" min="1" max="120" class="form-control" value="{{ $v('eta_mins', 5) }}"></div>
                <div class="col-md-3"><label class="form-label">Base fare {{ \App\Support\Currency::symbol() }}</label><input name="base_fare" type="number" step="0.01" min="0" class="form-control @error('base_fare') is-invalid @enderror" required value="{{ $v('base_fare', 50) }}"></div>
                <div class="col-md-3"><label class="form-label">Per km {{ \App\Support\Currency::symbol() }}</label><input name="per_km_fare" type="number" step="0.01" min="0" class="form-control" required value="{{ $v('per_km_fare', 14) }}"></div>
                <div class="col-md-3"><label class="form-label">Per minute {{ \App\Support\Currency::symbol() }}</label><input name="per_minute_fare" type="number" step="0.01" min="0" class="form-control" value="{{ $v('per_minute_fare', 1.5) }}"></div>
                <div class="col-md-3"><label class="form-label">Minimum fare {{ \App\Support\Currency::symbol() }}</label><input name="minimum_fare" type="number" step="0.01" min="0" class="form-control" value="{{ $v('minimum_fare', 60) }}"></div>
                <div class="col-md-4"><label class="form-label">Surge multiplier</label><input name="surge_multiplier" type="number" step="0.1" min="1" max="5" class="form-control" value="{{ $v('surge_multiplier', 1) }}"></div>
                <div class="col-md-4"><label class="form-label">Platform commission %</label><input name="admin_commission_percent" type="number" step="0.01" min="0" max="100" class="form-control" value="{{ $v('admin_commission_percent') }}" placeholder="Default {{ \App\Services\RideEarnings::defaultCommission() }}"><div class="form-text">Taken from each ride fare. Leave empty to use the default.</div></div>
                <div class="col-md-4"><label class="form-label">Order in the app</label><input name="sort_order" type="number" min="0" class="form-control" value="{{ $v('sort_order', 0) }}"></div>
                <div class="col-md-4"><label class="form-label">Icon name (fallback)</label><input name="icon" class="form-control" maxlength="64" value="{{ $v('icon') }}" placeholder="directions_car"></div>
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="sv-surface mb-3"><div class="sv-head"><div><h5>Vehicle image</h5><div class="sub">Shown in the ride type list in the app</div></div></div><div class="sv-body">
                @if($t?->image_url)
                    <img src="{{ $t->image_url }}" class="sv-thumb lg mb-3" alt="{{ $t->name }}">
                    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="remove_image" value="1" id="rm"><label class="form-check-label small" for="rm">Remove current image</label></div>
                @endif
                <label class="form-label">{{ $t?->image_url ? 'Replace image' : 'Upload image' }}</label>
                <input type="file" name="image" accept="image/*" class="form-control @error('image') is-invalid @enderror">@error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="small text-muted mt-1">JPG, PNG, WebP or SVG, up to 4 MB. A square picture on a plain background looks best.</div>
                <label class="form-label mt-3">…or paste an image link</label>
                <input name="image_url" type="url" class="form-control" placeholder="https://" value="{{ old('image_url') }}">
            </div></div>
            <div class="sv-surface mb-3"><div class="sv-body">
                <div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked($v('is_active', true))><label class="form-check-label" for="act">Shown to customers</label></div>
            </div></div>
            <div class="d-flex gap-2"><button class="btn btn-pc">Save ride type</button><a href="{{ $t ? route($rp . 'ride-types.show', $t) : route($rp . 'ride-types') }}" class="btn btn-light">Cancel</a></div>
        </div>
    </div>
</form>
@endsection
