@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $pkg ? 'Edit package' : 'New package')
@section('header', $pkg ? 'Edit ' . $pkg->name : 'New rental package')
@section('subtitle', 'Hours, included kilometres and price')

@php
    $rp = 'admin.ride-panel.';
    $v = fn ($k, $d = null) => old($k, $pkg?->{$k} ?? $d);
@endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<div class="row justify-content-center"><div class="col-lg-8">
<form method="POST" class="sv-form" action="{{ $pkg ? route($rp . 'packages.update', $pkg) : route($rp . 'packages.store') }}">
    @csrf @if($pkg) @method('PUT') @endif
    <div class="sv-surface"><div class="sv-head"><h5>Package details</h5></div><div class="sv-body row g-3">
        <div class="col-md-6"><label class="form-label">Name</label><input name="name" class="form-control @error('name') is-invalid @enderror" required maxlength="120" value="{{ $v('name') }}" placeholder="e.g. 4 hours / 40 km">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-6"><label class="form-label">Vehicle type</label><select name="ride_vehicle_type_id" class="form-select"><option value="">Any vehicle</option>@foreach($rideTypes as $t)<option value="{{ $t->id }}" @selected((string) $v('ride_vehicle_type_id') === (string) $t->id)>{{ $t->name }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Hours</label><input name="hours" type="number" min="1" max="72" class="form-control" required value="{{ $v('hours', 4) }}"></div>
        <div class="col-md-3"><label class="form-label">Included km</label><input name="km_included" type="number" min="1" max="2000" class="form-control" required value="{{ $v('km_included', 40) }}"></div>
        <div class="col-md-3"><label class="form-label">Price {{ \App\Support\Currency::symbol() }}</label><input name="price" type="number" step="0.01" min="0" class="form-control" required value="{{ $v('price') }}"></div>
        <div class="col-md-3"><label class="form-label">Order in the app</label><input name="sort_order" type="number" min="0" class="form-control" value="{{ $v('sort_order', 0) }}"></div>
        <div class="col-md-6"><label class="form-label">Extra km {{ \App\Support\Currency::symbol() }}</label><input name="extra_km_fare" type="number" step="0.01" min="0" class="form-control" value="{{ $v('extra_km_fare', 12) }}"></div>
        <div class="col-md-6"><label class="form-label">Extra hour {{ \App\Support\Currency::symbol() }}</label><input name="extra_hour_fare" type="number" step="0.01" min="0" class="form-control" value="{{ $v('extra_hour_fare', 150) }}"></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked($v('is_active', true))><label class="form-check-label" for="act">Shown to customers</label></div></div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-pc">Save package</button><a href="{{ $pkg ? route($rp . 'packages.show', $pkg) : route($rp . 'packages') }}" class="btn btn-light">Cancel</a></div>
    </div></div>
</form>
</div></div>
@endsection
