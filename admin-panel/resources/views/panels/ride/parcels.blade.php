@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Parcel Orders')
@section('header', 'Parcel Orders')
@section('subtitle', number_format($parcels->total()) . ' total')

@php $rp = 'admin.ride-panel.'; $tone = fn ($s) => $s === 'delivered' ? 'ok' : ($s === 'cancelled' ? 'bad' : 'info'); @endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="sv-surface sv-filter"><div class="sv-body">
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a class="btn btn-sm rounded-pill {{ request('status') ? 'btn-soft' : 'btn-pc' }}" href="{{ route($rp . 'parcels') }}">All</a>
            @foreach(['pending', 'confirmed', 'picked_up', 'out_for_delivery', 'delivered', 'cancelled'] as $f)
                <a class="btn btn-sm rounded-pill {{ request('status') === $f ? 'btn-pc' : 'btn-soft' }}" href="{{ route($rp . 'parcels', ['status' => $f]) }}">{{ ucwords(str_replace('_', ' ', $f)) }}</a>
            @endforeach
        </div>
        <form class="row g-3 align-items-end" method="GET">
            @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
            <div class="col-md-6"><label class="form-label">Search</label><input class="form-control" name="q" value="{{ $q }}" placeholder="Sender or receiver name / phone"></div>
            <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Search</button></div>
            <div class="col-md-2"><a href="{{ route($rp . 'parcels') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
        </form>
    </div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Parcel</th><th>Sender → Receiver</th><th>Package</th><th>Vehicle</th><th>Driver</th><th>Total</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($parcels as $p)
                @php
                    $pick = is_array($p->pickup_address) ? ($p->pickup_address['address'] ?? $p->pickup_address['line1'] ?? '') : (string) $p->pickup_address;
                    $drop = is_array($p->drop_address) ? ($p->drop_address['address'] ?? $p->drop_address['line1'] ?? '') : (string) $p->drop_address;
                @endphp
                <tr>
                    <td><a href="{{ route($rp . 'parcels.show', $p) }}" class="fw-bold text-decoration-none">{{ $p->order?->order_number ?? '#' . $p->order_id }}</a><div class="small text-muted">{{ $p->created_at?->format('d M, h:i A') }}</div></td>
                    <td class="small"><div>{{ $p->sender_name }} · {{ $p->sender_phone }}</div><div class="text-muted">{{ \Illuminate\Support\Str::limit($pick, 34) }}</div>
                        <div class="mt-1">{{ $p->receiver_name }} · {{ $p->receiver_phone }}</div><div class="text-muted">{{ \Illuminate\Support\Str::limit($drop, 34) }}</div></td>
                    <td>{{ ucfirst((string) $p->package_type) }}<div class="small text-muted">{{ $p->weight_kg }} kg @if($p->is_fragile)· fragile @endif</div></td>
                    <td>{{ $p->vehicleType?->name ?? '—' }}</td>
                    <td>{{ $p->order?->driver?->name ?? '—' }}</td>
                    <td>{{ \App\Support\Currency::symbol() }}{{ number_format((float) ($p->order?->total ?? 0), \App\Models\AppSetting::currencyDecimals()) }}</td>
                    <td><span class="badge-st {{ $tone((string) $p->order?->status) }}">{{ ucwords(str_replace('_', ' ', (string) $p->order?->status)) }}</span></td>
                    <td class="text-end"><a href="{{ route($rp . 'parcels.show', $p) }}" class="btn btn-sm btn-soft">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="sv-empty"><i class="fas fa-box"></i>No parcel orders {{ $q || request('status') ? 'match these filters' : 'yet' }}.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $parcels->links() }}</div>
    </div>
</div>
@endsection
