@extends('layouts.panel')
@section('panel', 'service')
@section('title', $coupon ? 'Edit code' : 'New code')
@section('header', $coupon ? 'Edit ' . $coupon->code : 'New discount code')
@section('subtitle', 'Rules customers see and how the cost is shared')

@php
    $mk = 'admin.service-panel.market.';
    $v = fn ($key, $default = null) => old($key, $coupon?->{$key} ?? $default);
    $dt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('Y-m-d\TH:i') : null;
    $picked = old('service_ids', $coupon?->service_ids ?? []);
@endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<form method="POST" action="{{ $coupon ? route($mk . 'coupons.update', $coupon) : route($mk . 'coupons.save') }}" class="sv-form">
    @csrf @if($coupon) @method('PUT') @endif
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Code and discount</h5></div><div class="sv-body row g-3">
                <div class="col-md-4"><label class="form-label">Code</label><input name="code" class="form-control @error('code') is-invalid @enderror" required pattern="[A-Za-z0-9_-]+" minlength="3" maxlength="40" value="{{ $v('code') }}" placeholder="SUMMER25" style="text-transform:uppercase">@error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-8"><label class="form-label">Title customers see</label><input name="title" class="form-control" required maxlength="120" value="{{ $v('title') }}"></div>
                <div class="col-12"><label class="form-label">Description (optional)</label><input name="description" class="form-control" maxlength="255" value="{{ $v('description') }}"></div>
                <div class="col-md-4"><label class="form-label">Discount type</label><select name="discount_type" class="form-select"><option value="percent" @selected($v('discount_type', 'percent') === 'percent')>Percent</option><option value="flat" @selected($v('discount_type') === 'flat')>Flat amount ({{ \App\Support\Currency::symbol() }})</option></select></div>
                <div class="col-md-4"><label class="form-label">Value</label><input name="value" type="number" step="0.01" min="0.01" class="form-control @error('value') is-invalid @enderror" required value="{{ $v('value') }}">@error('value')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-4"><label class="form-label">Max discount {{ \App\Support\Currency::symbol() }} (optional)</label><input name="max_discount" type="number" step="0.01" min="0" class="form-control" value="{{ old('max_discount', $coupon?->max_discount_minor ? $coupon->max_discount_minor / 100 : '') }}"></div>
                <div class="col-md-4"><label class="form-label">Minimum order {{ \App\Support\Currency::symbol() }}</label><input name="min_order" type="number" step="0.01" min="0" class="form-control" value="{{ old('min_order', $coupon?->min_order_minor ? $coupon->min_order_minor / 100 : '') }}"></div>
            </div></div>

            <div class="sv-surface"><div class="sv-head"><div><h5>Only for these services</h5><div class="sub">Leave all unticked to allow every service</div></div></div><div class="sv-body">
                <div class="row g-2">@foreach($services as $s)<div class="col-md-4"><label class="small d-flex gap-2"><input type="checkbox" name="service_ids[]" value="{{ $s->id }}" @checked(in_array($s->id, array_map('intval', (array) $picked)))> {{ $s->name }}</label></div>@endforeach</div>
            </div></div>
        </div>

        <div class="col-lg-4">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Limits and dates</h5></div><div class="sv-body row g-3">
                <div class="col-6"><label class="form-label">Total uses</label><input name="usage_limit" type="number" min="1" class="form-control" value="{{ $v('usage_limit') }}" placeholder="No limit"></div>
                <div class="col-6"><label class="form-label">Per customer</label><input name="per_user_limit" type="number" min="1" max="100" class="form-control" value="{{ $v('per_user_limit', 1) }}"></div>
                <div class="col-12"><label class="form-label">Starts</label><input name="starts_at" type="datetime-local" class="form-control" value="{{ old('starts_at', $dt($coupon?->starts_at)) }}"></div>
                <div class="col-12"><label class="form-label">Ends</label><input name="ends_at" type="datetime-local" class="form-control @error('ends_at') is-invalid @enderror" value="{{ old('ends_at', $dt($coupon?->ends_at)) }}">@error('ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-12"><div class="form-check"><input type="hidden" name="first_booking_only" value="0"><input class="form-check-input" type="checkbox" name="first_booking_only" value="1" id="fb" @checked($v('first_booking_only', false))><label class="form-check-label" for="fb">First booking only</label></div></div>
            </div></div>
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Who pays</h5></div><div class="sv-body">
                <select name="funded_by" class="form-select mb-2"><option value="platform" @selected($v('funded_by', 'platform') === 'platform')>Platform pays</option><option value="provider" @selected($v('funded_by') === 'provider')>Provider pays</option></select>
                <div class="small text-muted">Platform: the provider still earns the full price, the discount comes out of our income. Provider: the provider earns on the discounted price.</div>
                <div class="form-check form-switch mt-3"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked($v('is_active', true))><label class="form-check-label" for="act">Code is on</label></div>
            </div></div>
            <div class="d-flex gap-2"><button class="btn btn-pc">Save code</button><a href="{{ $coupon ? route($mk . 'coupons.show', $coupon) : route($mk . 'coupons') }}" class="btn btn-light">Cancel</a></div>
        </div>
    </div>
</form>
@endsection
