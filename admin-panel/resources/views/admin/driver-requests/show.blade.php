@extends('layouts.admin')
@section('title', 'Request #' . $req->id)
@section('header', 'Service request #' . $req->id)

@php use App\Services\DriverAccess; $tone = ['requested' => 'warn', 'approved' => 'ok', 'rejected' => 'bad']; $label = ['requested' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Declined']; @endphp
@section('styles') @include('admin.driver-requests._style') @endsection

@section('content')
<div class="sv-shell">
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <a href="{{ route('admin.driver-requests.index') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Requests</a>
        @if($driver)<a href="{{ route('admin.drivers.show', $driver) }}" class="btn btn-soft btn-sm">Open driver</a>@endif
    </div>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Request</h5><span class="badge-st {{ $tone[$req->status] ?? '' }}">{{ $label[$req->status] ?? $req->status }}</span></div><div class="sv-body"><dl class="sv-kv mb-0">
                <dt>Driver</dt><dd>{{ $driver?->name ?? '#' . $req->driver_id }}<div class="small text-muted fw-normal">{{ $driver?->phone }} {{ $driver?->email }}</div></dd>
                <dt>Wants to work in</dt><dd>{{ DriverAccess::PRODUCTS[$req->product] ?? $req->product }}</dd>
                <dt>Asked</dt><dd>{{ $req->created_at->format('d M Y H:i') }}</dd>
                @if($req->status !== 'requested')<dt>Decided</dt><dd>{{ $req->decided_at?->format('d M Y H:i') }}{{ $req->decider ? ' by ' . $req->decider->name : '' }}</dd>
                    @if($req->decision_note)<dt>Note</dt><dd class="fw-normal">{{ $req->decision_note }}</dd>@endif @endif
            </dl></div></div>
            <div class="sv-surface mb-3"><div class="sv-head"><h5>What the driver filled in</h5></div><div class="sv-body">
                @php $docs = $req->documents ?? []; $ans = $req->answers ?? []; $section = null; @endphp
                @forelse($fields as $f)
                    @php
                        $val = $ans[$f['key']] ?? null;
                        $isDoc = $f['type'] === 'photo';
                        $url = $isDoc && ! empty($docs[$f['key']]) ? \App\Services\MediaStorage::url($docs[$f['key']]) : null;
                        $labels = collect($f['options'] ?? [])->pluck('label', 'value');
                        $text = match (true) {
                            $f['type'] === 'checkbox' => $val ? 'Yes' : null,
                            $f['type'] === 'select' => $val !== null ? ($labels[$val] ?? $val) : null,
                            $f['type'] === 'multiselect' => $val ? collect($val)->map(fn ($v) => $labels[$v] ?? $v)->implode(', ') : null,
                            default => $val,
                        };
                    @endphp
                    @if(($f['section'] ?? null) !== $section)
                        @php $section = $f['section'] ?? null; @endphp
                        @if($section)<div class="small fw-bold text-muted text-uppercase mt-3 mb-1">{{ $section }}</div>@endif
                    @endif
                    <div class="d-flex justify-content-between gap-3 border-bottom py-2 small">
                        <span class="text-muted">{{ $f['label'] }}</span>
                        @if($isDoc)
                            @if($url)<a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="{{ $f['label'] }}" style="height:54px;border-radius:8px;border:1px solid #e5e7eb"></a>@else<span class="text-muted">not sent</span>@endif
                        @else
                            <span class="fw-semibold text-end">{{ $text !== null && $text !== '' ? $text : '–' }}</span>
                        @endif
                    </div>
                @empty
                    <div class="text-muted small">No details.</div>
                @endforelse
                @if(! $ans && $req->message)<div class="small mt-2"><b>Message:</b> {{ $req->message }}</div>@endif
                @if(! $ans && ($req->vehicle_type || $req->vehicle_number))<div class="small"><b>Vehicle:</b> {{ $req->vehicle_type }} {{ $req->vehicle_number }}</div>@endif
            </div></div>
            <div class="sv-surface"><div class="sv-head"><h5>What this driver can work in now</h5></div><div class="sv-body">
                @foreach($access as $p)
                    <div class="d-flex justify-content-between border-bottom py-2"><span>{{ $p['label'] }}</span><span class="badge-st {{ ['enabled' => 'ok', 'requested' => 'warn', 'rejected' => 'bad'][$p['status']] ?? '' }}">{{ ['enabled' => 'Enabled', 'requested' => 'Asked', 'rejected' => 'Declined', 'none' => 'Not enabled'][$p['status']] ?? $p['status'] }}</span></div>
                @endforeach
                @if($others->isNotEmpty())<div class="small fw-bold text-muted text-uppercase mt-3 mb-1">Earlier requests</div>
                    @foreach($others as $o)<div class="small d-flex justify-content-between py-1"><span>{{ DriverAccess::PRODUCTS[$o->product] ?? $o->product }} · {{ $o->created_at->format('d M') }}</span><a href="{{ route('admin.driver-requests.show', $o) }}" class="text-decoration-none">{{ $label[$o->status] ?? $o->status }}</a></div>@endforeach @endif
            </div></div>
        </div>
        <div class="col-lg-6">
            @if($req->status === 'requested')
            <div class="sv-surface sv-form mb-3"><div class="sv-head"><div><h5>Approve</h5><div class="sub">{{ $req->product === 'delivery' ? 'Switches on food and grocery orders for this driver.' : 'Switches on rides and rentals. Pick parcel vehicles to also allow parcels.' }}</div></div></div><div class="sv-body">
                <form method="POST" action="{{ route('admin.driver-requests.approve', $req) }}" class="row g-3">@csrf
                    @if($req->product === 'ride_parcel')
                        <div class="col-12"><label class="form-label">Parcel vehicles (optional)</label>
                            <div class="row g-1">@forelse($parcelTypes as $t)<div class="col-6"><label class="small d-flex gap-2"><input type="checkbox" name="parcel_vehicle_type_ids[]" value="{{ $t->id }}" @checked(in_array($t->id, $wantedParcelTypes))> {{ $t->name }}</label></div>@empty<div class="small text-muted">No parcel vehicles are set up yet.</div>@endforelse</div></div>
                    @endif
                    <div class="col-12"><label class="form-label">Note (optional)</label><input name="note" class="form-control" maxlength="255"></div>
                    <div class="col-12"><button class="btn btn-pc">Approve</button></div>
                </form></div></div>
            <div class="sv-surface sv-form"><div class="sv-head"><div><h5>Decline</h5><div class="sub">The driver sees your reason in the app.</div></div></div><div class="sv-body">
                <form method="POST" action="{{ route('admin.driver-requests.reject', $req) }}" class="row g-3">@csrf
                    <div class="col-12"><input name="reason" class="form-control @error('reason') is-invalid @enderror" placeholder="Reason, e.g. Please add your vehicle number" required minlength="3">@error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><button class="btn btn-outline-danger">Decline</button></div>
                </form></div></div>
            @endif
        </div>
    </div>
</div>
@endsection
