@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Vehicle Classes')
@section('header', 'Vehicle Classes')
@section('subtitle', 'What each kind of driver vehicle may do')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')<a href="{{ route($rp . 'vehicle-classes.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New vehicle class</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="alert alert-light border small mb-0">A driver registers <b>one vehicle</b>, and its class decides everything they can do: <b>food and grocery delivery</b>, which <b>ride tiers</b> they may take, which <b>parcel types</b> they may carry, and which <b>documents</b> they must upload. A Cab class with no delivery means a Cab driver never sees delivery orders.</div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-6"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Class name"></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($rp . 'vehicle-classes') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
        <thead><tr><th>Class</th><th>Food &amp; grocery</th><th>Ride tiers</th><th>Parcel types</th><th>Documents</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
        @forelse($classes as $c)
            <tr>
                <td><a href="{{ route($rp . 'vehicle-classes.show', $c) }}" class="d-flex align-items-center gap-3 text-decoration-none text-reset">
                    @if($c->image_url)<img src="{{ $c->image_url }}" class="sv-thumb" alt="">@else<span class="sv-thumb-ph"><i class="fas fa-motorcycle"></i></span>@endif<span class="fw-bold">{{ $c->name }}</span></a></td>
                <td><span class="badge-st {{ $c->allows_delivery ? 'ok' : 'bad' }}">{{ $c->allows_delivery ? 'Yes' : 'No' }}</span></td>
                <td class="small">{{ collect($c->ride_vehicle_type_ids ?? [])->map(fn ($id) => $rideNames[$id] ?? null)->filter()->implode(', ') ?: '–' }}</td>
                <td class="small">{{ collect($c->parcel_vehicle_type_ids ?? [])->map(fn ($id) => $parcelNames[$id] ?? null)->filter()->implode(', ') ?: '–' }}</td>
                <td class="small">{{ count($c->document_type_ids ?? []) }} required</td>
                <td><span class="badge-st {{ $c->is_active ? 'ok' : '' }}">{{ $c->is_active ? 'Active' : 'Off' }}</span></td>
                <td class="text-end text-nowrap"><a href="{{ route($rp . 'vehicle-classes.show', $c) }}" class="btn btn-sm btn-soft">View</a> <a href="{{ route($rp . 'vehicle-classes.edit', $c) }}" class="btn btn-sm btn-light">Edit</a></td>
            </tr>
        @empty
            <tr><td colspan="7"><div class="sv-empty"><i class="fas fa-motorcycle"></i>No vehicle classes {{ $q ? 'match' : 'yet' }}.<div class="mt-2"><a href="{{ route($rp . 'vehicle-classes.create') }}" class="btn btn-pc btn-sm">Add a class</a></div></div></td></tr>
        @endforelse
        </tbody></table></div></div>
</div>
@endsection
