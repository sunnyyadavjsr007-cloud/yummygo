@extends('layouts.panel')
@section('panel', 'service')
@section('title', $city ? 'Edit city' : 'Add city')
@section('header', $city ? 'Edit ' . $city->name : 'Add a city')
@section('subtitle', 'A city groups the map areas you serve')

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="row justify-content-center"><div class="col-lg-7">
<div class="sv-surface sv-form">
    <div class="sv-head"><div><h5>{{ $city ? 'City details' : 'New city' }}</h5><div class="sub">After saving you can draw its service areas on the map.</div></div></div>
    <div class="sv-body">
        <form method="POST" action="{{ $city ? route($mk . 'cities.update', $city) : route($mk . 'cities.store') }}" class="row g-3">
            @csrf @if($city) @method('PUT') @endif
            <div class="col-12"><label class="form-label">City name</label><input name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $city?->name) }}" required maxlength="120">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label">State</label><input name="state" class="form-control" value="{{ old('state', $city?->state) }}" maxlength="120"></div>
            <div class="col-md-6"><label class="form-label">Country</label><input name="country" class="form-control" value="{{ old('country', $city?->country ?? 'India') }}" maxlength="80"></div>
            <div class="col-12"><div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="active" @checked(old('is_active', $city?->is_active ?? true))><label class="form-check-label" for="active">Operating in this city</label></div></div>
            <div class="col-12 d-flex gap-2"><button class="btn btn-pc">Save city</button><a href="{{ $city ? route($mk . 'cities.show', $city) : route($mk . 'locations') }}" class="btn btn-light">Cancel</a></div>
        </form>
    </div>
</div>
</div></div>
@endsection
