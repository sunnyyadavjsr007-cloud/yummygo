@extends('layouts.admin')

@section('title', 'Prescriptions')
@section('header', 'Pharmacy & Prescriptions')
@section('subtitle', 'Every prescription request, who received it and what happened')

@section('content')
@include('admin.pharmacy._tabs')

<div class="table-card">
    <div class="card-header bg-transparent">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Search</label>
                <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Reference or patient name">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">Status</label>
                <select name="status" class="form-select">
                    <option value="">All</option>
                    @foreach($statuses as $s)
                        <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-primary">Filter</button></div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Patient / customer</th>
                    <th>Routing</th>
                    <th>Pharmacies</th>
                    <th>Quotes</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($prescriptions as $rx)
                    <tr>
                        <td class="fw-bold">{{ $rx->reference }}</td>
                        <td>
                            <div>{{ $rx->patient_name }}</div>
                            <small class="text-muted">{{ $rx->customer->name ?? '—' }}</small>
                        </td>
                        <td>{{ ucfirst($rx->routing) }}@if($rx->radius_km) <small class="text-muted">· {{ $rx->radius_km }} km</small>@endif</td>
                        <td>{{ $rx->targets_count }}</td>
                        <td>{{ $rx->quotes_count }}</td>
                        <td><span class="badge bg-{{ in_array($rx->status, ['accepted', 'ordered', 'completed']) ? 'success' : (in_array($rx->status, ['cancelled', 'expired']) ? 'secondary' : 'warning text-dark') }}">{{ ucfirst(str_replace('_', ' ', $rx->status)) }}</span></td>
                        <td>
                            <div>{{ $rx->created_at->format('d M Y') }}</div>
                            <small class="text-muted">{{ $rx->created_at->format('h:i A') }}</small>
                        </td>
                        <td><a href="{{ route('admin.pharmacy.prescriptions.show', $rx) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-5">No prescription requests yet. They appear here when a customer uploads one from the Pharmacy tab of the app.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-transparent">{{ $prescriptions->links() }}</div>
</div>
@endsection
