@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $t->name)
@section('header', $t->name)
@section('subtitle', 'Ride vehicle type')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')
    <a href="{{ route($rp . 'ride-types') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Ride types</a>
    <a href="{{ route($rp . 'ride-types.edit', $t) }}" class="btn btn-pc btn-sm">Edit</a>
@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-taxi"></i></span><div class="l">Rides booked</div><div class="v">{{ $booked }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-circle-check"></i></span><div class="l">Completed</div><div class="v">{{ $completed }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-indian-rupee-sign"></i></span><div class="l">Revenue</div><div class="v">{{ \App\Support\Currency::symbol() }}{{ number_format($revenue, \App\Models\AppSetting::currencyDecimals()) }}</div></div>
    </div>
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="sv-surface mb-3"><div class="sv-body d-flex gap-3 align-items-center">
                @if($t->image_url)<img src="{{ $t->image_url }}" class="sv-thumb lg" alt="{{ $t->name }}">@else<span class="sv-thumb-ph lg"><i class="fas fa-car-side"></i></span>@endif
                <div><div class="fs-5 fw-bold">{{ $t->name }}</div><span class="badge-st {{ $t->is_active ? 'ok' : '' }}">{{ $t->is_active ? 'Shown to customers' : 'Off' }}</span>
                    @unless($t->image_url)<div class="small text-muted mt-2">No image yet. <a href="{{ route($rp . 'ride-types.edit', $t) }}">Upload one</a>.</div>@endunless</div>
            </div></div>
            <div class="sv-surface"><div class="sv-head"><h5>Fares</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
                <dt>Base fare</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $t->base_fare }}</dd><dt>Per km</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $t->per_km_fare }}</dd><dt>Per minute</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $t->per_minute_fare }}</dd>
                <dt>Minimum fare</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $t->minimum_fare }}</dd><dt>Surge</dt><dd>×{{ $t->surge_multiplier }}</dd><dt>Commission</dt><dd>{{ $t->admin_commission_percent !== null ? rtrim(rtrim($t->admin_commission_percent, "0"), ".") : \App\Services\RideEarnings::defaultCommission() }}%{{ $t->admin_commission_percent === null ? " (default)" : "" }}</dd><dt>Seats</dt><dd>{{ $t->capacity }}</dd><dt>ETA</dt><dd>{{ $t->eta_mins }} min</dd><dt>Order</dt><dd>{{ $t->sort_order }}</dd>
            </dl></div></div>
        </div>
        <div class="col-lg-7">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Rental packages using it</h5></div>
                <div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
                    @forelse($packages as $p)<tr><td><a class="fw-semibold text-decoration-none" href="{{ route($rp . 'packages.show', $p) }}">{{ $p->name }}</a></td><td>{{ $p->hours }} h · {{ $p->km_included }} km</td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $p->price, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
                    @empty<tr><td><div class="sv-empty py-3">No rental package is tied to this type.</div></td></tr>@endforelse
                </tbody></table></div></div>
            <div class="sv-surface"><div class="sv-head"><h5>Latest rides</h5></div>
                <div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
                    @forelse($recent as $b)<tr><td><a class="fw-semibold text-decoration-none" href="{{ route($rp . 'rides.show', $b) }}">{{ $b->ride_number }}</a><div class="small text-muted">{{ $b->user?->name }}</div></td><td><span class="badge-st">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span></td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->fare, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
                    @empty<tr><td><div class="sv-empty py-3">No rides yet.</div></td></tr>@endforelse
                </tbody></table></div></div>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.ride-vehicle-types.destroy', $t) }}" onsubmit="return confirm('Remove {{ $t->name }}?')">@csrf @method('DELETE')<input type="hidden" name="_return" value="panel"><button class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i> Delete ride type</button></form>
</div>
@endsection
