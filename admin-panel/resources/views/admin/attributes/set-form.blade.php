@extends('layouts.admin')
@php $edit = $set->exists; $chosen = collect(old('attribute_ids', $set->attribute_ids ?? []))->map(fn ($i) => (int) $i)->all(); @endphp
@section('title', $edit ? 'Edit attribute set' : 'New attribute set')
@section('header', $edit ? 'Edit attribute set' : 'New attribute set')

@section('styles') @include('admin.driver-requests._style') @endsection

@section('content')
<div class="sv-shell"><div><a href="{{ route('admin.attributes.index', ['tab' => 'sets']) }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Attribute sets</a></div>
<div class="row"><div class="col-lg-7">
    <form method="POST" action="{{ $edit ? route('admin.attribute-sets.update', $set) : route('admin.attribute-sets.store') }}" class="sv-surface">@csrf @if($edit) @method('PUT') @endif
        <div class="sv-head"><h5>{{ $edit ? $set->name : 'Set details' }}</h5><div class="sub">The attributes a product asks for when this set is chosen</div></div>
        <div class="sv-body row g-3">
            <div class="col-md-7"><label class="form-label">Name</label><input name="name" value="{{ old('name', $set->name) }}" required maxlength="120" class="form-control @error('name') is-invalid @enderror" placeholder="e.g. Packaged food">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-5"><label class="form-label">Service</label><select name="service_type" class="form-select"><option value="">Every service</option>@foreach($services as $s)<option value="{{ $s->slug }}" @selected(old('service_type', $set->service_type) === $s->slug)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-12"><label class="form-label">Attributes in this set</label>
                @forelse($attributes as $a)
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="attribute_ids[]" value="{{ $a->id }}" id="a{{ $a->id }}" @checked(in_array($a->id, $chosen))><label class="form-check-label" for="a{{ $a->id }}">{{ $a->name }} <span class="text-muted small">· {{ \App\Models\ProductAttribute::TYPES[$a->input_type] ?? $a->input_type }}{{ $a->service_type ? ' · ' . $a->service_type : '' }}</span></label></div>
                @empty
                    <div class="text-muted small">No attributes yet. <a href="{{ route('admin.attributes.create') }}">Create one first</a>.</div>
                @endforelse
            </div>
            <div class="col-12"><div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="is_active" value="1" id="act" @checked(old('is_active', $set->is_active ?? true))><label class="form-check-label" for="act">Active</label></div></div>
        </div>
        <div class="sv-body"><button class="btn btn-pc">{{ $edit ? 'Save set' : 'Create set' }}</button></div>
    </form>
</div></div></div>
@endsection
