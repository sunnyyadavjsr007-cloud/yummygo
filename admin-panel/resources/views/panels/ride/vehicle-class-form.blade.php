@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $c ? 'Edit vehicle class' : 'New vehicle class')
@section('header', $c ? 'Edit ' . $c->name : 'New vehicle class')
@section('subtitle', 'Services, ride tiers, parcel types and documents')

@php
    $rp = 'admin.ride-panel.';
    $ride = collect(old('ride_vehicle_type_ids', $c?->ride_vehicle_type_ids ?? []))->map(fn ($i) => (int) $i)->all();
    $parcel = collect(old('parcel_vehicle_type_ids', $c?->parcel_vehicle_type_ids ?? []))->map(fn ($i) => (int) $i)->all();
    $docs = collect(old('document_type_ids', $c?->document_type_ids ?? []))->map(fn ($i) => (int) $i)->all();
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, \App\Models\AppSetting::currencyDecimals(), '.', ''), '0'), '.') ?: '0';
@endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<form method="POST" enctype="multipart/form-data" class="sv-form" action="{{ $c ? route($rp . 'vehicle-classes.update', $c) : route($rp . 'vehicle-classes.store') }}">
    @csrf @if($c) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Details</h5></div><div class="sv-body row g-3">
                <div class="col-md-8"><label class="form-label">Name</label><input name="name" required maxlength="120" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $c?->name) }}" placeholder="e.g. Cab">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-4"><label class="form-label">Order</label><input name="sort_order" type="number" min="0" class="form-control" value="{{ old('sort_order', $c?->sort_order ?? 0) }}"></div>
                <div class="col-12 d-flex flex-wrap gap-4">
                    <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="allows_delivery" value="1" id="dl" @checked(old('allows_delivery', $c?->allows_delivery))><label class="form-check-label" for="dl"><b>Can do food and grocery delivery</b></label></div>
                    <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="is_active" value="1" id="act" @checked(old('is_active', $c?->is_active ?? true))><label class="form-check-label" for="act">Active</label></div>
                </div>
            </div></div>

            <div class="sv-surface mb-3"><div class="sv-head"><h5>Ride tiers it may take</h5><div class="sub">A ride booking goes only to a driver whose class lists that tier</div></div><div class="sv-body">
                @forelse($rideTypes as $t)<div class="form-check"><input class="form-check-input" type="checkbox" name="ride_vehicle_type_ids[]" value="{{ $t->id }}" id="r{{ $t->id }}" @checked(in_array($t->id, $ride))><label class="form-check-label" for="r{{ $t->id }}">{{ $t->name }}@unless($t->is_active) <span class="text-muted small">(off)</span>@endunless</label></div>
                @empty<div class="text-muted small">No ride vehicle types yet. <a href="{{ route($rp . 'ride-types.create') }}">Add one</a>.</div>@endforelse
            </div></div>

            <div class="sv-surface mb-3"><div class="sv-head"><h5>Parcel types it may carry</h5><div class="sub">Leave all unticked if this vehicle should not carry parcels</div></div><div class="sv-body">
                @forelse($parcelTypes as $t)<div class="form-check"><input class="form-check-input" type="checkbox" name="parcel_vehicle_type_ids[]" value="{{ $t->id }}" id="p{{ $t->id }}" @checked(in_array($t->id, $parcel))><label class="form-check-label" for="p{{ $t->id }}">{{ $t->name }} <span class="text-muted small">· {{ $kg($t->min_weight_kg) }} to {{ $kg($t->max_weight_kg) }} kg @unless($t->is_active)· off @endunless</span></label></div>
                @empty<div class="text-muted small">No parcel vehicle types yet. <a href="{{ route($rp . 'parcel-types.create') }}">Add one</a>.</div>@endforelse
            </div></div>

            <div class="sv-surface"><div class="sv-head"><h5>Documents the driver must upload</h5><div class="sub">Each one is reviewed separately, and the ones with an expiry date suspend the vehicle on that day</div></div><div class="sv-body">
                @forelse($docTypes as $d)<div class="form-check"><input class="form-check-input" type="checkbox" name="document_type_ids[]" value="{{ $d->id }}" id="d{{ $d->id }}" @checked(in_array($d->id, $docs))><label class="form-check-label" for="d{{ $d->id }}">{{ $d->name }} <span class="text-muted small">{{ $d->needs_expiry ? '· expires' : '' }}</span></label></div>
                @empty<div class="text-muted small">No documents yet. <a href="{{ route($rp . 'document-types.create') }}">Add one</a>.</div>@endforelse
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Picture</h5></div><div class="sv-body">
                @if($c?->image_url)<img src="{{ $c->image_url }}" class="sv-thumb lg mb-3" alt="">@endif
                <input type="file" name="image" accept="image/*" class="form-control @error('image') is-invalid @enderror">@error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div></div>
            <div class="d-flex gap-2"><button class="btn btn-pc">Save class</button><a href="{{ $c ? route($rp . 'vehicle-classes.show', $c) : route($rp . 'vehicle-classes') }}" class="btn btn-light">Cancel</a></div>
        </div>
    </div>
</form>
@endsection
