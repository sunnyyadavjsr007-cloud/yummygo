@extends('layouts.admin')
@php $edit = $attribute->exists; @endphp
@section('title', $edit ? 'Edit attribute' : 'New attribute')
@section('header', $edit ? 'Edit attribute' : 'New attribute')

@section('styles') @include('admin.driver-requests._style') @endsection

@section('content')
<div class="sv-shell"><div><a href="{{ route('admin.attributes.index') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Attributes</a></div>
<div class="row"><div class="col-lg-7">
    <form method="POST" action="{{ $edit ? route('admin.attributes.update', $attribute) : route('admin.attributes.store') }}" class="sv-surface">@csrf @if($edit) @method('PUT') @endif
        <div class="sv-head"><h5>{{ $edit ? $attribute->name : 'Attribute details' }}</h5></div>
        <div class="sv-body row g-3">
            <div class="col-md-8"><label class="form-label">Name</label><input name="name" value="{{ old('name', $attribute->name) }}" required maxlength="120" class="form-control @error('name') is-invalid @enderror" placeholder="e.g. Pack size">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><label class="form-label">Unit (optional)</label><input name="unit" value="{{ old('unit', $attribute->unit) }}" maxlength="30" class="form-control" placeholder="kg, ml, cm"></div>
            <div class="col-md-6"><label class="form-label">Answer type</label><select name="input_type" id="attrType" class="form-select">@foreach(\App\Models\ProductAttribute::TYPES as $k => $l)<option value="{{ $k }}" @selected(old('input_type', $attribute->input_type) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Service</label><select name="service_type" class="form-select"><option value="">Every service</option>@foreach($services as $s)<option value="{{ $s->slug }}" @selected(old('service_type', $attribute->service_type) === $s->slug)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-12" id="attrOptions"><label class="form-label">Choices</label><textarea name="options_text" rows="4" class="form-control @error('options_text') is-invalid @enderror" placeholder="One choice per line">{{ old('options_text', implode("\n", $attribute->options ?? [])) }}</textarea>@error('options_text')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">For Colour, use a name or a hex code such as #E11D48.</div></div>
            <div class="col-md-4"><label class="form-label">Order</label><input name="sort_order" type="number" min="0" value="{{ old('sort_order', $attribute->sort_order ?? 0) }}" class="form-control"></div>
            <div class="col-12 d-flex flex-wrap gap-4">
                <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="is_required" value="1" id="req" @checked(old('is_required', $attribute->is_required))><label class="form-check-label" for="req">Required when adding a product</label></div>
                <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="is_filterable" value="1" id="fil" @checked(old('is_filterable', $attribute->is_filterable))><label class="form-check-label" for="fil">Use as a filter in the app and web</label></div>
                <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="is_active" value="1" id="act" @checked(old('is_active', $attribute->is_active ?? true))><label class="form-check-label" for="act">Active</label></div>
            </div>
        </div>
        <div class="sv-body"><button class="btn btn-pc">{{ $edit ? 'Save attribute' : 'Create attribute' }}</button></div>
    </form>
</div></div></div>
<script>
(function () { const t = document.getElementById('attrType'), o = document.getElementById('attrOptions');
  const sync = () => { o.style.display = ['select', 'multiselect', 'color'].includes(t.value) ? '' : 'none'; };
  t.addEventListener('change', sync); sync(); })();
</script>
@endsection
