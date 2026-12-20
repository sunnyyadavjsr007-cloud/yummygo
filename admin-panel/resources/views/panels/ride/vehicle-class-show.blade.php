@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $c->name)
@section('header', $c->name)
@section('subtitle', 'Vehicle class')

@php $rp = 'admin.ride-panel.'; $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, \App\Models\AppSetting::currencyDecimals(), '.', ''), '0'), '.') ?: '0'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')
    <a href="{{ route($rp . 'vehicle-classes') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Classes</a>
    <a href="{{ route($rp . 'vehicle-classes.edit', $c) }}" class="btn btn-pc btn-sm">Edit</a>
@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-utensils"></i></span><div class="l">Food &amp; grocery</div><div class="v" style="font-size:1.2rem">{{ $c->allows_delivery ? 'Allowed' : 'Not allowed' }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-taxi"></i></span><div class="l">Ride tiers</div><div class="v">{{ $rides->count() }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-box"></i></span><div class="l">Parcel types</div><div class="v">{{ $parcels->count() }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-file-shield"></i></span><div class="l">Documents</div><div class="v">{{ $docs->count() }}</div></div>
    </div>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>What a driver with this vehicle can do</h5></div><div class="sv-body">
                <ul class="mb-0">
                    <li>Food and grocery delivery: <b>{{ $c->allows_delivery ? 'yes' : 'no' }}</b></li>
                    <li>Ride tiers: <b>{{ $rides->pluck('name')->implode(', ') ?: 'none' }}</b></li>
                    <li>Parcels: <b>{{ $parcels->isEmpty() ? 'none' : $parcels->map(fn ($p) => $p->name . ' (' . $kg($p->min_weight_kg) . ' to ' . $kg($p->max_weight_kg) . ' kg)')->implode(', ') }}</b></li>
                </ul></div></div>
            <span class="badge-st {{ $c->is_active ? 'ok' : '' }}">{{ $c->is_active ? 'Active' : 'Off' }}</span>
        </div>
        <div class="col-lg-6"><div class="sv-surface"><div class="sv-head"><h5>Documents required</h5></div><div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
            @forelse($docs as $d)<tr><td class="fw-semibold">{{ $d->name }}<div class="small text-muted">{{ $d->help }}</div></td><td class="small">{{ $d->needs_expiry ? 'Has an expiry date' : '' }}{{ $d->has_number ? ' · number' : '' }}</td></tr>
            @empty<tr><td><div class="sv-empty py-3">No documents required.</div></td></tr>@endforelse
        </tbody></table></div></div></div>
    </div>
    <form method="POST" action="{{ route($rp . 'vehicle-classes.destroy', $c) }}" onsubmit="return confirm('Remove {{ addslashes($c->name) }}?')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i> Delete class</button></form>
</div>
@endsection
