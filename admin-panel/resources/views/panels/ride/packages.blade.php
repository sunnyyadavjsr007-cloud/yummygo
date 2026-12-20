@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Rental Packages')
@section('header', 'Rental Packages')
@section('subtitle', 'Hourly rental plans with included kilometres')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')<a href="{{ route($rp . 'packages.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New package</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-5"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Package name"></div>
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="active" @selected($status === 'active')>Active</option><option value="off" @selected($status === 'off')>Off</option></select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($rp . 'packages') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Package</th><th>Hours</th><th>Included km</th><th>Price</th><th>Extra km / hour</th><th>Vehicle</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($packages as $p)
                <tr>
                    <td><a href="{{ route($rp . 'packages.show', $p) }}" class="fw-bold text-decoration-none">{{ $p->name }}</a></td>
                    <td>{{ $p->hours }} h</td><td>{{ $p->km_included }} km</td><td>{{ \App\Support\Currency::symbol() }}{{ number_format((float) $p->price, \App\Models\AppSetting::currencyDecimals()) }}</td>
                    <td class="small">{{ \App\Support\Currency::symbol() }}{{ $p->extra_km_fare }} / km · {{ \App\Support\Currency::symbol() }}{{ $p->extra_hour_fare }} / h</td>
                    <td>{{ $p->vehicleType?->name ?? 'Any' }}</td>
                    <td><span class="badge-st {{ $p->is_active ? 'ok' : '' }}">{{ $p->is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="text-end text-nowrap"><a href="{{ route($rp . 'packages.show', $p) }}" class="btn btn-sm btn-soft">View</a> <a href="{{ route($rp . 'packages.edit', $p) }}" class="btn btn-sm btn-light">Edit</a></td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="sv-empty"><i class="fas fa-stopwatch"></i>No packages {{ $q || $status ? 'match these filters' : 'yet' }}.<div class="mt-2"><a href="{{ route($rp . 'packages.create') }}" class="btn btn-pc btn-sm">Add a package</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $packages->links() }}</div>
    </div>
</div>
@endsection
