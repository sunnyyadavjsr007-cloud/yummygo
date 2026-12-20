@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $d ? 'Edit document' : 'New document')
@section('header', $d ? 'Edit ' . $d->name : 'New document')
@section('subtitle', 'A paper a driver uploads for their vehicle')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<div class="row"><div class="col-lg-7">
<form method="POST" class="sv-surface" action="{{ $d ? route($rp . 'document-types.update', $d) : route($rp . 'document-types.store') }}">
    @csrf @if($d) @method('PUT') @endif
    <div class="sv-head"><h5>Document</h5></div>
    <div class="sv-body row g-3">
        <div class="col-md-8"><label class="form-label">Name</label><input name="name" required maxlength="120" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $d?->name) }}" placeholder="e.g. Commercial permit">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label">Order</label><input name="sort_order" type="number" min="0" class="form-control" value="{{ old('sort_order', $d?->sort_order ?? 0) }}"></div>
        <div class="col-12"><label class="form-label">What the driver is asked for</label><input name="help" maxlength="255" class="form-control" value="{{ old('help', $d?->help) }}" placeholder="Shown under the upload button in the app"></div>
        <div class="col-12 d-flex flex-wrap gap-4">
            <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="has_number" value="1" id="hn" @checked(old('has_number', $d?->has_number))><label class="form-check-label" for="hn">Driver also types the document number</label></div>
            <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="needs_expiry" value="1" id="ne" @checked(old('needs_expiry', $d?->needs_expiry))><label class="form-check-label" for="ne">Has an expiry date</label></div>
            <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="is_active" value="1" id="ac" @checked(old('is_active', $d?->is_active ?? true))><label class="form-check-label" for="ac">Active</label></div>
        </div>
    </div>
    <div class="sv-body d-flex gap-2"><button class="btn btn-pc">Save document</button><a href="{{ route($rp . 'document-types') }}" class="btn btn-light">Cancel</a></div>
</form>
</div></div>
@endsection
