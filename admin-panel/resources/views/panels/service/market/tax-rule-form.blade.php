@extends('layouts.panel')
@section('panel', 'service')
@section('title', $rule ? 'Edit tax rule' : 'New tax rule')
@section('header', $rule ? 'Edit ' . $rule->name : 'New tax rule')
@section('subtitle', 'Attach it to services from the service page')

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="row justify-content-center"><div class="col-lg-6">
<div class="sv-surface sv-form">
    <div class="sv-head"><h5>Tax rule</h5></div>
    <div class="sv-body">
        <form method="POST" action="{{ $rule ? route($mk . 'tax.update', $rule) : route($mk . 'tax.store') }}" class="row g-3">
            @csrf @if($rule) @method('PUT') @endif
            <div class="col-md-8"><label class="form-label">Name</label><input name="name" class="form-control @error('name') is-invalid @enderror" required maxlength="120" value="{{ old('name', $rule?->name) }}" placeholder="e.g. GST 18%">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><label class="form-label">Rate %</label><input name="rate" type="number" step="0.0001" min="0" max="100" class="form-control @error('rate') is-invalid @enderror" required value="{{ old('rate', $rule?->rate) }}">@error('rate')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><div class="form-check"><input type="hidden" name="tax_inclusive" value="0"><input class="form-check-input" type="checkbox" name="tax_inclusive" value="1" id="ti" @checked(old('tax_inclusive', $rule?->tax_inclusive ?? false))><label class="form-check-label" for="ti">Prices already include this tax</label></div></div>
            <div class="col-12"><div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $rule?->is_active ?? true))><label class="form-check-label" for="act">Rule is on</label></div></div>
            @if($rule && $services->isNotEmpty())
                <div class="col-12"><div class="small text-muted fw-bold text-uppercase mb-1">Services using it</div>@foreach($services as $s)<a class="badge text-bg-light text-decoration-none me-1" href="{{ route($mk . 'offerings.edit', $s->id) }}">{{ $s->name }}</a>@endforeach</div>
            @endif
            <div class="col-12 d-flex gap-2"><button class="btn btn-pc">Save rule</button><a href="{{ route($mk . 'tax') }}" class="btn btn-light">Cancel</a></div>
        </form>
    </div>
</div>
</div></div>
@endsection
