@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Driver Vehicles')
@section('header', 'Driver Vehicles')
@section('subtitle', 'Each driver has one vehicle, and its class decides what they may do')

@php $rp = 'admin.ride-panel.'; $tab = fn ($s) => route($rp . 'driver-vehicles', array_filter(['status' => $s, 'class_id' => $classId, 'q' => $q])); @endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="d-flex flex-wrap gap-2">
        @foreach(['pending' => 'Waiting', 'review' => 'Needs review', 'expiring' => 'Expiring soon', 'suspended' => 'Suspended', 'approved' => 'Approved', 'all' => 'All'] as $k => $l)
            <a class="btn btn-sm rounded-pill {{ $status === $k ? 'btn-pc' : 'btn-soft' }}" href="{{ $tab($k) }}">{{ $l }}@if(isset($counts[$k]) && $counts[$k] > 0) <span class="opacity-75">· {{ $counts[$k] }}</span>@endif</a>
        @endforeach
    </div>
    @if($status === 'review')<div class="alert alert-light border small mb-0">These drivers were working before vehicle classes existed and break a rule of their class, for example a Cab driver who also delivers. Nothing was switched off. Open each one and decide: change the class, change what they do, or mark it reviewed.</div>@endif

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="col-md-5"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Driver name, phone or vehicle number"></div>
        <div class="col-md-3"><label class="form-label">Class</label><select name="class_id" class="form-select"><option value="">All</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected($classId === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($rp . 'driver-vehicles') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
        <thead><tr><th>Driver</th><th>Vehicle</th><th>Class</th><th>Documents</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
        @forelse($rows as $v)
            @php $tone = ['approved' => 'ok', 'pending' => 'warn', 'rejected' => 'bad', 'suspended' => 'bad']; @endphp
            <tr>
                <td><a class="fw-bold text-decoration-none" href="{{ route($rp . 'driver-vehicles.show', $v) }}">{{ $v->driver?->name ?? 'Driver #' . $v->driver_id }}</a><div class="small text-muted">{{ $v->driver?->phone }}</div></td>
                <td>{{ $v->vehicle_number ?: '–' }}<div class="small text-muted">{{ trim($v->make . ' ' . $v->model) }}</div></td>
                <td>{{ $v->vehicleClass?->name }}</td>
                <td class="small">{{ $v->docs_waiting > 0 ? $v->docs_waiting . ' to review' : 'All reviewed' }}</td>
                <td><span class="badge-st {{ $tone[$v->status] ?? '' }}">{{ \App\Models\DriverVehicle::STATUSES[$v->status] ?? $v->status }}</span>@if($v->needs_review)<div class="small text-danger">Needs review</div>@endif @if($v->is_legacy)<div class="small text-muted">Carried over</div>@endif</td>
                <td class="text-end"><a href="{{ route($rp . 'driver-vehicles.show', $v) }}" class="btn btn-sm {{ $v->status === 'pending' ? 'btn-pc' : 'btn-soft' }}">{{ $v->status === 'pending' ? 'Review' : 'Open' }}</a></td>
            </tr>
        @empty
            <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-id-card-clip"></i>No vehicles here.</div></td></tr>
        @endforelse
        </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div></div>
</div>
@endsection
