@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $pkg->name)
@section('header', $pkg->name)
@section('subtitle', 'Rental package')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')
    <a href="{{ route($rp . 'packages') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Packages</a>
    <a href="{{ route($rp . 'packages.edit', $pkg) }}" class="btn btn-pc btn-sm">Edit</a>
@endsection

@section('content')
<div class="sv-shell"><div class="row g-3">
    <div class="col-lg-5"><div class="sv-surface"><div class="sv-head"><h5>Plan</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
        <dt>Status</dt><dd><span class="badge-st {{ $pkg->is_active ? 'ok' : '' }}">{{ $pkg->is_active ? 'Shown to customers' : 'Off' }}</span></dd>
        <dt>Duration</dt><dd>{{ $pkg->hours }} hours</dd><dt>Included</dt><dd>{{ $pkg->km_included }} km</dd><dt>Price</dt><dd>{{ \App\Support\Currency::symbol() }}{{ number_format((float) $pkg->price, \App\Models\AppSetting::currencyDecimals()) }}</dd>
        <dt>Extra km</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $pkg->extra_km_fare }}</dd><dt>Extra hour</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $pkg->extra_hour_fare }}</dd>
        <dt>Vehicle</dt><dd>@if($pkg->vehicleType)<a class="text-decoration-none" href="{{ route($rp . 'ride-types.show', $pkg->vehicleType) }}">{{ $pkg->vehicleType->name }}</a>@else Any vehicle @endif</dd>
        <dt>Rentals booked</dt><dd>{{ $bookings }}</dd>
    </dl></div></div></div>
    <div class="col-lg-7"><div class="sv-surface"><div class="sv-head"><h5>Latest rentals</h5></div>
        <div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
            @forelse($recent as $b)<tr><td><a class="fw-semibold text-decoration-none" href="{{ route($rp . 'rides.show', $b) }}">{{ $b->ride_number }}</a><div class="small text-muted">{{ $b->user?->name }}</div></td><td><span class="badge-st">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span></td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->fare, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
            @empty<tr><td><div class="sv-empty py-3">Nobody has booked this package yet.</div></td></tr>@endforelse
        </tbody></table></div></div></div>
</div>
<form method="POST" action="{{ route($rp . 'packages.destroy', $pkg) }}" class="mt-3" onsubmit="return confirm('Remove this package?')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i> Delete package</button></form>
</div>
@endsection
