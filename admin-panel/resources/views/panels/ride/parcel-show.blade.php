@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Parcel ' . ($p->order?->order_number ?? '#' . $p->order_id))
@section('header', 'Parcel ' . ($p->order?->order_number ?? '#' . $p->order_id))
@section('subtitle', 'Parcel details · ' . $p->created_at?->format('d M Y, h:i A'))

@php
    $rp = 'admin.ride-panel.';
    $addr = fn ($a) => is_array($a) ? ($a['address'] ?? $a['line1'] ?? '') : (string) $a;
    $status = (string) $p->order?->status;
    $tone = $status === 'delivered' ? 'ok' : ($status === 'cancelled' ? 'bad' : 'info');
    $breakdown = is_array($p->pricing_breakdown) ? $p->pricing_breakdown : [];
@endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')
    <a href="{{ route($rp . 'parcels') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Parcels</a>
    @if($p->order)<a href="{{ route('admin.orders.show', $p->order) }}" class="btn btn-pc btn-sm">Open order <i class="fas fa-arrow-up-right-from-square ms-1"></i></a>@endif
@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-7">
        <div class="sv-surface mb-3"><div class="sv-body">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <span class="badge-st {{ $tone }} fs-6">{{ ucwords(str_replace('_', ' ', $status)) ?: 'Unknown' }}</span>
                <div class="fs-4 fw-bold">{{ \App\Support\Currency::symbol() }}{{ number_format((float) ($p->order?->total ?? 0), \App\Models\AppSetting::currencyDecimals()) }}</div>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-md-6"><div class="small fw-bold text-uppercase text-muted mb-1"><i class="fas fa-circle text-success me-1" style="font-size:.6rem"></i> Pickup · sender</div>
                    <div class="fw-semibold">{{ $p->sender_name }}</div><div class="small text-muted">{{ $p->sender_phone }}</div><div class="small mt-1">{{ $addr($p->pickup_address) ?: '—' }}</div></div>
                <div class="col-md-6"><div class="small fw-bold text-uppercase text-muted mb-1"><i class="fas fa-location-dot text-danger me-1"></i> Drop · receiver</div>
                    <div class="fw-semibold">{{ $p->receiver_name }}</div><div class="small text-muted">{{ $p->receiver_phone }}</div><div class="small mt-1">{{ $addr($p->drop_address) ?: '—' }}</div></div>
            </div>
        </div></div>

        <div class="sv-surface mb-3"><div class="sv-head"><h5>Package</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
            <dt>Type</dt><dd>{{ ucfirst((string) $p->package_type) }}{{ $p->is_fragile ? ' · fragile' : '' }}{{ $p->insurance_requested ? ' · insured' : '' }}</dd>
            <dt>Contents</dt><dd>{{ $p->content ?: '—' }}</dd>
            <dt>Weight</dt><dd>{{ $p->weight_kg }} kg @if($p->actual_weight_kg)<span class="text-muted fw-normal">(declared {{ $p->declared_weight_kg ?? $p->weight_kg }}, checked {{ $p->actual_weight_kg }})</span>@endif</dd>
            @if($p->length_cm)<dt>Size</dt><dd>{{ $p->length_cm }} × {{ $p->width_cm }} × {{ $p->height_cm }} cm</dd>@endif
            <dt>Delivery option</dt><dd>{{ ucfirst((string) $p->delivery_option) ?: 'Standard' }}</dd>
            <dt>Vehicle</dt><dd>@if($p->vehicleType)<a class="text-decoration-none" href="{{ route($rp . 'parcel-types.show', $p->vehicleType) }}">{{ $p->vehicleType->name }}</a>@else — @endif</dd>
            @if($p->gst_number)<dt>GST</dt><dd>{{ $p->gst_number }}</dd>@endif
            @if($p->weight_verification_status)<dt>Weight check</dt><dd>{{ ucfirst((string) $p->weight_verification_status) }}@if((float) $p->weight_adjustment_amount) · adjustment {{ \App\Support\Currency::symbol() }}{{ number_format((float) $p->weight_adjustment_amount, \App\Models\AppSetting::currencyDecimals()) }}@endif</dd>@endif
        </dl></div></div>

        @if($breakdown)
        <div class="sv-surface"><div class="sv-head"><h5>Price breakdown</h5></div><div class="sv-body">
            @foreach($breakdown as $label => $value)
                @if(is_scalar($value))<div class="d-flex justify-content-between border-bottom py-2 small"><span>{{ ucwords(str_replace('_', ' ', (string) $label)) }}</span><b>{{ is_numeric($value) ? \App\Support\Currency::symbol() . number_format((float) $value, \App\Models\AppSetting::currencyDecimals()) : $value }}</b></div>@endif
            @endforeach
        </div></div>
        @endif
    </div>

    <div class="col-lg-5">
        <div class="sv-surface mb-3"><div class="sv-head"><h5>Driver</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
            <dt>Name</dt><dd>{{ $p->order?->driver?->name ?? 'Not assigned' }}</dd>
            @if($p->order?->driver)<dt>Phone</dt><dd>{{ $p->order->driver->phone }}</dd>@endif
        </dl>@if($p->order)<div class="small mt-3 text-muted">Assign or change the driver from the order page.</div>@endif</div></div>
        <div class="sv-surface mb-3"><div class="sv-head"><h5>Handover codes</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
            <dt>Pickup OTP</dt><dd><code class="fs-6">{{ $p->pickup_otp ?: '—' }}</code> @if($p->pickup_verified_at)<span class="badge-st ok">verified {{ $p->pickup_verified_at->format('h:i A') }}</span>@endif</dd>
            <dt>Delivery OTP</dt><dd><code class="fs-6">{{ $p->delivery_otp ?: '—' }}</code> @if($p->delivery_verified_at)<span class="badge-st ok">verified {{ $p->delivery_verified_at->format('h:i A') }}</span>@endif</dd>
        </dl></div></div>
        @if($p->order)
        <div class="sv-surface"><div class="sv-head"><h5>Order</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
            <dt>Order number</dt><dd>{{ $p->order->order_number }}</dd>
            <dt>Customer</dt><dd>{{ $p->order->customer?->name ?? '—' }}</dd>
            <dt>Payment</dt><dd>{{ ucfirst((string) ($p->order->payment_method ?? '—')) }}</dd>
        </dl></div></div>
        @endif
    </div>
</div>
@endsection
