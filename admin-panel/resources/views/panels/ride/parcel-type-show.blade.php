@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $t->name)
@section('header', $t->name)
@section('subtitle', 'Parcel vehicle type')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')
    <a href="{{ route($rp . 'parcel-types') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Parcel vehicles</a>
    <a href="{{ route($rp . 'parcel-types.edit', $t) }}" class="btn btn-pc btn-sm">Edit</a>
@endsection

@section('content')
<div class="sv-shell"><div class="row g-3">
    <div class="col-lg-5">
        <div class="sv-surface mb-3"><div class="sv-body d-flex gap-3 align-items-center">
            @if($t->image_url)<img src="{{ $t->image_url }}" class="sv-thumb lg" alt="{{ $t->name }}">@else<span class="sv-thumb-ph lg"><i class="fas fa-truck"></i></span>@endif
            <div><div class="fs-5 fw-bold">{{ $t->name }}</div><span class="badge-st {{ $t->is_active ? 'ok' : '' }}">{{ $t->is_active ? 'Shown to customers' : 'Off' }}</span>
                @unless($t->image_url)<div class="small text-muted mt-2">No image yet. <a href="{{ route($rp . 'parcel-types.edit', $t) }}">Upload one</a>.</div>@endunless</div>
        </div></div>
        <div class="sv-surface"><div class="sv-head"><h5>Limits and fares</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
            <dt>Weight range</dt><dd>{{ rtrim(rtrim((string) $t->min_weight_kg, '0'), '.') ?: '0' }} to {{ rtrim(rtrim((string) $t->max_weight_kg, '0'), '.') }} kg</dd><dt>Extra weight</dt><dd>{{ $t->extra_weight_rate !== null ? \App\Support\Currency::symbol() . $t->extra_weight_rate . ' per kg' : 'Global rate' }}{{ $t->weight_tolerance_percent > 0 ? ' · ' . rtrim(rtrim((string) $t->weight_tolerance_percent, '0'), '.') . '% tolerance' : '' }}</dd><dt>Waiting</dt><dd>{{ $t->free_waiting_minutes }} min free · {{ \App\Support\Currency::symbol() }}{{ $t->waiting_charge_per_min }}/min after</dd><dt>Loading help</dt><dd>{{ $t->loading_help_available ? 'Yes · ' . \App\Support\Currency::symbol() . $t->loading_help_charge : 'No' }}</dd>@if($t->max_length_cm || $t->max_width_cm || $t->max_height_cm)<dt>Size limit</dt><dd>{{ $t->max_length_cm ?: '–' }} × {{ $t->max_width_cm ?: '–' }} × {{ $t->max_height_cm ?: '–' }} cm</dd>@endif<dt>Base fare</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $t->base_fare }}</dd><dt>Per km</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $t->per_km_fare }}</dd><dt>Parcels sent</dt><dd>{{ $orders }}</dd><dt>Order</dt><dd>{{ $t->sort_order }}</dd>
        </dl></div></div>
    </div>
    <div class="col-lg-7"><div class="sv-surface"><div class="sv-head"><h5>Latest parcels</h5></div>
        <div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
            @forelse($recent as $p)<tr><td><a class="fw-semibold text-decoration-none" href="{{ route($rp . 'parcels.show', $p) }}">{{ $p->order?->order_number ?? '#' . $p->order_id }}</a><div class="small text-muted">{{ $p->sender_name }} → {{ $p->receiver_name }}</div></td><td><span class="badge-st">{{ ucwords(str_replace('_', ' ', (string) $p->order?->status)) }}</span></td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format((float) ($p->order?->total ?? 0), \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
            @empty<tr><td><div class="sv-empty py-3">No parcels with this vehicle yet.</div></td></tr>@endforelse
        </tbody></table></div></div></div>
</div>
<form method="POST" action="{{ route('admin.parcel-vehicle-types.destroy', $t) }}" class="mt-3" onsubmit="return confirm('Remove {{ $t->name }}?')">@csrf @method('DELETE')<input type="hidden" name="_return" value="panel"><button class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i> Delete parcel vehicle</button></form>
</div>
@endsection
