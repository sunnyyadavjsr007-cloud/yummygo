@extends('layouts.panel')
@section('panel', 'ride')
@section('title', ($v->driver?->name ?? 'Driver') . ' · vehicle')
@section('header', $v->driver?->name ?? 'Driver')
@section('subtitle', ($v->vehicleClass?->name ?? '') . ' · ' . ($v->vehicle_number ?: 'no number'))

@php
    $rp = 'admin.ride-panel.';
    $tone = ['approved' => 'ok', 'pending' => 'warn', 'rejected' => 'bad', 'suspended' => 'bad'];
    $isFile = fn ($d) => $d && $d->file && preg_match('/\.(jpe?g|png|webp|gif)$/i', $d->file);
@endphp
@section('styles') @include('panels.ride._ui')<style>.dv-img{max-width:100%;max-height:200px;border-radius:12px;border:1px solid #e5e7eb;object-fit:contain;background:#f8fafc}</style>@endsection
@section('actions')<a href="{{ route($rp . 'driver-vehicles') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Vehicles</a>@endsection

@section('content')
<div class="sv-shell">
    @if($v->needs_review)
        <div class="alert alert-warning mb-0"><b>Needs your decision.</b> {{ $v->review_note }} The driver is still working as before.
            <form method="POST" action="{{ route($rp . 'driver-vehicles.reviewed', $v) }}" class="d-inline ms-2">@csrf<button class="btn btn-sm btn-outline-dark">Mark reviewed, keep as is</button></form></div>
    @endif

    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-circle-check"></i></span><div class="l">Status</div><div class="v" style="font-size:1.2rem"><span class="badge-st {{ $tone[$v->status] ?? '' }}">{{ \App\Models\DriverVehicle::STATUSES[$v->status] ?? $v->status }}</span></div>@if($v->status_reason)<div class="n">{{ $v->status_reason }}</div>@endif</div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-id-card-clip"></i></span><div class="l">Class</div><div class="v" style="font-size:1.2rem">{{ $v->vehicleClass?->name }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-user"></i></span><div class="l">Driver</div><div class="v" style="font-size:1.1rem">{{ $v->driver?->name }}</div><div class="n">{{ $v->driver?->phone }}</div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Vehicle</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
                <dt>Number</dt><dd>{{ $v->vehicle_number ?: '–' }}</dd><dt>Make and model</dt><dd>{{ trim($v->make . ' ' . $v->model) ?: '–' }}</dd><dt>Year</dt><dd>{{ $v->year ?: '–' }}</dd>
                <dt>Added</dt><dd>{{ $v->created_at?->format('d M Y') }}{{ $v->is_legacy ? ' · carried over' : '' }}</dd>
                @if($v->reviewer)<dt>Reviewed by</dt><dd>{{ $v->reviewer->name }}</dd>@endif
            </dl></div></div>
            <div class="sv-surface"><div class="sv-head"><h5>What this vehicle allows</h5></div><div class="sv-body"><ul class="mb-0">
                <li>Food and grocery delivery: <b>{{ $allows['delivery'] ? 'yes' : 'no' }}</b></li>
                <li>Ride tiers: <b>{{ $allows['ride_tiers'] ? implode(', ', $allows['ride_tiers']) : 'none' }}</b></li>
                <li>Parcels: <b>{{ $allows['parcels'] ? collect($allows['parcels'])->map(fn ($p) => $p['name'] . ' (' . $p['range'] . ')')->implode(', ') : 'none' }}</b></li>
            </ul></div></div>
        </div>

        <div class="col-lg-7">
            <div class="sv-surface"><div class="sv-head"><h5>Documents</h5><div class="sub">Approve or send back each one. A vehicle can be approved when all are approved.</div></div><div class="sv-body">
                @forelse($required as $t)
                    @php $d = $docs->get($t->id); @endphp
                    <div class="border rounded-3 p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div><div class="fw-bold">{{ $t->name }}</div><div class="small text-muted">{{ $d?->number ? 'No. ' . $d->number : '' }}{{ $d?->expiry_date ? ' · expires ' . $d->expiry_date->format('d M Y') . ($d->isExpired() ? ' (expired)' : '') : '' }}</div></div>
                            <span class="badge-st {{ ['approved' => 'ok', 'pending' => 'warn', 'rejected' => 'bad'][$d?->status ?? ''] ?? '' }}">{{ $d ? ucfirst($d->status) : 'Not uploaded' }}</span>
                        </div>
                        @if($d && $d->file)
                            @if($isFile($d))<a href="{{ $d->file_url }}" target="_blank"><img class="dv-img mb-2" src="{{ $d->file_url }}" alt="{{ $t->name }}"></a>@else<div class="mb-2"><a href="{{ $d->file_url }}" target="_blank" class="btn btn-sm btn-light"><i class="fas fa-file me-1"></i> Open file</a></div>@endif
                            @if($d->status === 'rejected' && $d->reject_reason)<div class="small text-danger mb-2">Sent back: {{ $d->reject_reason }}</div>@endif
                            @if($d->status !== 'approved')
                                <div class="d-flex flex-wrap gap-2 align-items-start">
                                    <form method="POST" action="{{ route($rp . 'driver-vehicles.documents.approve', $d) }}">@csrf<button class="btn btn-sm btn-pc">Approve</button></form>
                                    <form method="POST" action="{{ route($rp . 'driver-vehicles.documents.reject', $d) }}" class="d-flex gap-2">@csrf<input name="reason" required maxlength="255" class="form-control form-control-sm" placeholder="Reason the driver will read"><button class="btn btn-sm btn-outline-danger text-nowrap">Send back</button></form>
                                </div>
                            @endif
                        @else
                            <div class="small text-muted">The driver has not uploaded this yet.</div>
                        @endif
                    </div>
                @empty
                    <div class="text-muted small">This class needs no documents.</div>
                @endforelse
            </div></div>
        </div>
    </div>

    <div class="sv-surface"><div class="sv-head"><h5>Decision</h5></div><div class="sv-body d-flex flex-wrap gap-3 align-items-start">
        @if(in_array($v->status, ['pending', 'rejected']))
            <form method="POST" action="{{ route($rp . 'driver-vehicles.approve', $v) }}">@csrf<button class="btn btn-pc" @disabled($missing)>Approve vehicle</button>@if($missing)<div class="small text-muted mt-1">Waiting on: {{ implode(', ', $missing) }}</div>@endif</form>
        @endif
        @if($v->status === 'pending')
            <form method="POST" action="{{ route($rp . 'driver-vehicles.reject', $v) }}" class="d-flex gap-2">@csrf<input name="reason" required maxlength="255" class="form-control" placeholder="Reason the driver will read"><button class="btn btn-outline-danger text-nowrap">Reject vehicle</button></form>
        @endif
        @if($v->status === 'approved')
            <form method="POST" action="{{ route($rp . 'driver-vehicles.suspend', $v) }}" class="d-flex gap-2">@csrf<input name="reason" required maxlength="255" class="form-control" placeholder="Why is it suspended?"><button class="btn btn-outline-danger text-nowrap">Suspend</button></form>
        @endif
        @if($v->status === 'suspended')
            <form method="POST" action="{{ route($rp . 'driver-vehicles.reinstate', $v) }}">@csrf<button class="btn btn-pc">Reinstate</button></form>
        @endif
    </div></div>
</div>
@endsection
