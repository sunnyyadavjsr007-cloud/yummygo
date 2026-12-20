@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $b->ride_number)
@section('header', $b->ride_number)
@section('subtitle', ($b->booking_type === 'rental' ? 'Hourly rental' : 'Ride') . ' · ' . $b->created_at?->format('d M Y, h:i A'))

@php
    $rp = 'admin.ride-panel.';
    $filters = ['pending', 'scheduled', 'accepted', 'pick_up', 'ongoing', 'completed', 'cancelled'];
    $tone = ['completed' => 'ok', 'cancelled' => 'bad', 'pending' => 'warn', 'scheduled' => 'warn', 'ongoing' => 'info', 'accepted' => 'info', 'pick_up' => 'info'];
    $steps = [['Booked', $b->created_at], ['Driver accepted', $b->accepted_at], ['Completed', $b->completed_at], ['Cancelled', $b->cancelled_at]];
@endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')<a href="{{ route($rp . ($b->booking_type === 'rental' ? 'rentals' : 'rides')) }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Back to list</a>@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-7">
        <div class="sv-surface mb-3"><div class="sv-body">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <div><span class="badge-st {{ $tone[$b->status] ?? '' }} fs-6">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span>
                    @if($b->scheduled_at)<span class="small text-muted ms-2"><i class="far fa-clock"></i> Scheduled {{ $b->scheduled_at->format('d M, h:i A') }}</span>@endif</div>
                <div class="fs-4 fw-bold">{{ \App\Support\Currency::symbol() }}{{ number_format($b->fare, \App\Models\AppSetting::currencyDecimals()) }}</div>
            </div>
            <div class="mt-3 d-flex gap-3">
                <div class="text-center" style="width:18px"><i class="fas fa-circle text-success" style="font-size:.7rem"></i><div style="width:2px;height:34px;background:#e5e7eb;margin:2px auto"></div><i class="fas fa-location-dot text-danger"></i></div>
                <div><div class="fw-semibold">{{ $b->pickup_address }}</div><div class="text-muted mt-3">{{ $b->drop_address ?: '—' }}</div></div>
            </div>
        </div></div>

        <div class="sv-surface mb-3"><div class="sv-head"><h5>Trip details</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
            <dt>Vehicle</dt><dd>@if($b->vehicleType)<a class="text-decoration-none" href="{{ route($rp . 'ride-types.show', $b->vehicleType) }}">{{ $b->vehicleType->name }}</a>@else — @endif</dd>
            <dt>Distance</dt><dd>{{ number_format($b->distance_km, 1) }} km{{ $b->duration_min ? ' · ' . $b->duration_min . ' min' : '' }}</dd>
            @if($b->surge_multiplier > 1)<dt>Surge</dt><dd>×{{ $b->surge_multiplier }}</dd>@endif
            @if($b->booking_type === 'rental')<dt>Package</dt><dd>@if($b->rentalPackage)<a class="text-decoration-none" href="{{ route($rp . 'packages.show', $b->rentalPackage) }}">{{ $b->rentalPackage->name }}</a>@else {{ $b->meta['rental']['name'] ?? '—' }} @endif</dd>@endif
            <dt>Payment</dt><dd>{{ ucfirst((string) $b->payment_method) }} · <span class="badge-st {{ $b->payment_status === 'paid' ? 'ok' : '' }}">{{ ucfirst((string) $b->payment_status) }}</span></dd>
            <dt>Start PIN</dt><dd><code class="fs-6">{{ $b->start_pin }}</code></dd>
            @if($b->cancel_reason)<dt>Cancel reason</dt><dd class="text-danger">{{ $b->cancel_reason }}</dd>@endif
            @if($b->customer_rating)<dt>Customer rating</dt><dd style="color:#f59e0b">{{ str_repeat('★', (int) $b->customer_rating) }} <span class="text-muted fw-normal">{{ $b->customer_feedback }}</span></dd>@endif
        </dl></div></div>

        <div class="sv-surface"><div class="sv-head"><h5>Timeline</h5></div><div class="sv-body">
            @foreach($steps as [$label, $at])
                @if($at)<div class="d-flex justify-content-between border-bottom py-2"><span>{{ $label }}</span><span class="text-muted small">{{ $at->format('d M Y, h:i A') }}</span></div>@endif
            @endforeach
        </div></div>
    </div>

    <div class="col-lg-5">
        <div class="sv-surface mb-3"><div class="sv-head"><h5>Customer</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
            <dt>Name</dt><dd>{{ $b->user?->name ?? '—' }}</dd><dt>Phone</dt><dd>{{ $b->user?->phone ?? '—' }}</dd>
        </dl></div></div>
        <div class="sv-surface mb-3"><div class="sv-head"><h5>Driver</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
            <dt>Name</dt><dd>{{ $b->driver?->name ?? 'Not assigned' }}</dd>
            @if($b->driver)<dt>Phone</dt><dd>{{ $b->driver->phone }}</dd><dt>Vehicle</dt><dd>{{ $b->driver->vehicle_type }} {{ $b->driver->vehicle_number }}</dd>@endif
        </dl></div></div>
        <div class="sv-surface sv-form"><div class="sv-head"><div><h5>Assign or update</h5><div class="sub">Choosing a driver for a waiting booking accepts it</div></div></div><div class="sv-body">
            <form method="POST" action="{{ route($rp . 'bookings.update', $b) }}" class="row g-3">@csrf @method('PATCH')
                <div class="col-12"><label class="form-label">Driver</label><select name="driver_id" class="form-select"><option value="">No driver</option>@foreach($drivers as $d)<option value="{{ $d->id }}" @selected($b->driver_id == $d->id)>{{ $d->name }} @if($d->vehicle_number)· {{ $d->vehicle_number }}@endif</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label">Status</label><select name="status" class="form-select">@foreach($filters as $f)<option value="{{ $f }}" @selected($b->status === $f)>{{ ucwords(str_replace('_', ' ', $f)) }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label">Payment</label><select name="payment_status" class="form-select">@foreach(['pending', 'paid', 'failed', 'refunded'] as $s)<option value="{{ $s }}" @selected($b->payment_status === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
                <div class="col-12"><button class="btn btn-pc w-100">Save changes</button></div>
            </form>
        </div></div>
    </div>
</div>
@endsection
