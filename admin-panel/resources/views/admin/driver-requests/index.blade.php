@extends('layouts.admin')
@section('title', 'Driver service requests')
@section('header', 'Driver service requests')

@php use App\Services\DriverAccess; $tone = ['requested' => 'warn', 'approved' => 'ok', 'rejected' => 'bad']; $label = ['requested' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Declined']; @endphp
@section('styles') @include('admin.driver-requests._style') @endsection

@section('content')
<div class="sv-shell">
    <div class="alert alert-light border small mb-0">A driver asks to work in <b>Delivery</b> (food and grocery) or <b>Ride &amp; Parcel</b> from the app. Approve to switch the service on for them, or decline with a reason they will see.</div>

    <div class="sv-surface sv-filter"><div class="sv-body">
        <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach(['requested' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Declined', 'all' => 'All'] as $k => $l)
                <a class="btn btn-sm rounded-pill {{ $status === $k ? 'btn-pc' : 'btn-soft' }}" href="{{ route('admin.driver-requests.index', ['status' => $k]) }}">{{ $l }} @if($k !== 'all' && ($counts[$k] ?? 0) > 0)<span class="opacity-75">· {{ $counts[$k] }}</span>@endif</a>
            @endforeach
        </div>
        <form method="GET" class="row g-3 align-items-end">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="col-md-5"><label class="form-label">Driver</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Name, phone or email"></div>
            <div class="col-md-3"><label class="form-label">Service</label><select name="product" class="form-select"><option value="">All</option>@foreach(DriverAccess::PRODUCTS as $k => $l)<option value="{{ $k }}" @selected($product === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
            <div class="col-md-2"><a href="{{ route('admin.driver-requests.index') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
        </form>
    </div></div>

    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Driver</th><th>Service</th><th>Vehicle</th><th>Asked</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($rows as $r)
                <tr>
                    <td><span class="fw-bold">{{ $r->driver?->name ?? 'Driver #' . $r->driver_id }}</span><div class="small text-muted">{{ $r->driver?->phone }}</div></td>
                    <td>{{ DriverAccess::PRODUCTS[$r->product] ?? $r->product }}</td>
                    <td class="small">{{ $r->vehicle_type ?: '–' }}{{ $r->vehicle_number ? ' · ' . $r->vehicle_number : '' }}</td>
                    <td class="small">{{ $r->created_at->format('d M Y H:i') }}</td>
                    <td><span class="badge-st {{ $tone[$r->status] ?? '' }}">{{ $label[$r->status] ?? $r->status }}</span></td>
                    <td class="text-end"><a href="{{ route('admin.driver-requests.show', $r) }}" class="btn btn-sm {{ $r->status === 'requested' ? 'btn-pc' : 'btn-soft' }}">{{ $r->status === 'requested' ? 'Review' : 'Open' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-inbox"></i>No requests {{ $q || $product || $status !== 'requested' ? 'match these filters' : 'waiting' }}.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
