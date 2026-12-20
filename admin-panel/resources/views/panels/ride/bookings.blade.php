@extends('layouts.panel')
@section('panel', 'ride')
@section('title', $type === 'rental' ? 'Hourly Rentals' : 'Ride Bookings')
@section('header', $type === 'rental' ? 'Hourly Rentals' : 'Ride Bookings')
@section('subtitle', number_format($bookings->total()) . ' total')

@php
    $rp = 'admin.ride-panel.';
    $filters = ['pending', 'scheduled', 'accepted', 'pick_up', 'ongoing', 'completed', 'cancelled'];
    $route = $type === 'rental' ? $rp . 'rentals' : $rp . 'rides';
    $tone = ['completed' => 'ok', 'cancelled' => 'bad', 'pending' => 'warn', 'scheduled' => 'warn', 'ongoing' => 'info', 'accepted' => 'info', 'pick_up' => 'info'];
@endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="sv-surface sv-filter"><div class="sv-body">
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a class="btn btn-sm rounded-pill {{ $status ? 'btn-soft' : 'btn-pc' }}" href="{{ route($route) }}">All</a>
            @foreach($filters as $f)
                <a class="btn btn-sm rounded-pill {{ $status === $f ? 'btn-pc' : 'btn-soft' }}" href="{{ route($route, ['status' => $f]) }}">{{ ucwords(str_replace('_', ' ', $f)) }} @if(($counts[$f] ?? 0) > 0)<span class="opacity-75">· {{ $counts[$f] }}</span>@endif</a>
            @endforeach
        </div>
        <form class="row g-3 align-items-end" method="GET">
            @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <div class="col-md-6"><label class="form-label">Search</label><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Ride number or address"></div>
            <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Search</button></div>
            <div class="col-md-2"><a href="{{ route($route) }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
        </form>
    </div></div>

    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Ride</th><th>Customer</th><th>Route</th><th>Vehicle</th><th>Fare</th><th>Driver</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($bookings as $b)
                <tr>
                    <td><a href="{{ route($rp . 'rides.show', $b) }}" class="fw-bold text-decoration-none">{{ $b->ride_number }}</a><div class="small text-muted">{{ $b->created_at?->format('d M, h:i A') }}</div></td>
                    <td>{{ $b->user?->name ?? '—' }}<div class="small text-muted">{{ $b->user?->phone }}</div></td>
                    <td class="small" style="max-width:260px"><div>{{ \Illuminate\Support\Str::limit($b->pickup_address, 40) }}</div><div class="text-muted">→ {{ \Illuminate\Support\Str::limit($b->drop_address, 40) }}</div>
                        @if($b->booking_type === 'rental')<span class="badge-st warn mt-1 d-inline-block">{{ $b->meta['rental']['name'] ?? 'Rental' }}</span>@endif</td>
                    <td>{{ $b->vehicleType?->name ?? '—' }}<div class="small text-muted">{{ number_format($b->distance_km, 1) }} km</div></td>
                    <td>{{ \App\Support\Currency::symbol() }}{{ number_format($b->fare, \App\Models\AppSetting::currencyDecimals()) }}<div class="small text-muted">{{ $b->payment_method }} · {{ $b->payment_status }}</div></td>
                    <td>{{ $b->driver?->name ?? '—' }}</td>
                    <td><span class="badge-st {{ $tone[$b->status] ?? '' }}">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span></td>
                    <td class="text-end"><a href="{{ route($rp . 'rides.show', $b) }}" class="btn btn-sm btn-soft">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="sv-empty"><i class="fas fa-taxi"></i>Nothing here yet.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $bookings->links() }}</div>
    </div>
</div>
@endsection
