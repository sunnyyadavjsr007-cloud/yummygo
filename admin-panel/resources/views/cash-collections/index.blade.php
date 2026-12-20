@extends('layouts.admin')

@section('title', 'Driver Cash Collections')

@section('content')
@php
    $decimals = App\Models\AppSetting::currencyDecimals();
@endphp

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1>Driver Cash Collections</h1>
        <p>COD cash collected by delivery boys and deposited back to {{ $isAdmin ? 'admin or branch' : 'this branch' }}.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route($routePrefix . '.export', request()->query()) }}" class="btn btn-light">
            <i class="fas fa-file-excel me-2"></i> Export
        </a>
        <a href="{{ route($routePrefix . '.create') }}" class="btn btn-primary">
            <i class="fas fa-hand-holding-dollar me-2"></i> Collect Cash
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">Collected From Customers</div>
            <h4 class="mb-0">{{ $currencySymbol }}{{ number_format($summary['collected'] ?? 0, $decimals) }}</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">Deposited By Drivers</div>
            <h4 class="mb-0 text-success">{{ $currencySymbol }}{{ number_format($summary['deposited'] ?? 0, $decimals) }}</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">Outstanding Cash</div>
            <h4 class="mb-0 text-danger">{{ $currencySymbol }}{{ number_format($summary['outstanding'] ?? 0, $decimals) }}</h4>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">Pending Orders</div>
            <h4 class="mb-0">{{ number_format($summary['pending_orders'] ?? 0) }}</h4>
        </div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route($routePrefix . '.index') }}" class="row g-3 align-items-end">
            @if($isAdmin)
                <div class="col-md-3">
                    <label class="form-label">Branch</label>
                    <select name="branch_id" class="form-select">
                        <option value="">All Branches</option>
                        @foreach($branches as $branchOption)
                            <option value="{{ $branchOption->id }}" @selected((string) request('branch_id') === (string) $branchOption->id)>
                                {{ $branchOption->name }} {{ $branchOption->code ? '(' . $branchOption->code . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-3">
                <label class="form-label">Driver</label>
                <select name="driver_id" class="form-select">
                    <option value="">All Drivers</option>
                    @foreach($drivers as $driver)
                        <option value="{{ $driver->id }}" @selected((string) request('driver_id') === (string) $driver->id)>
                            {{ $driver->name }} {{ $driver->phone ? '- ' . $driver->phone : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">All</option>
                    @foreach(['settled', 'partial', 'short', 'voided'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">From</label>
                <input type="date" name="from_date" value="{{ request('from_date') }}" class="form-control">
            </div>
            <div class="col-md-2">
                <label class="form-label">To</label>
                <input type="date" name="to_date" value="{{ request('to_date') }}" class="form-control">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-primary flex-fill"><i class="fas fa-search"></i></button>
                <a href="{{ route($routePrefix . '.index') }}" class="btn btn-light"><i class="fas fa-rotate-left"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Collection</th>
                    <th>Driver</th>
                    @if($isAdmin)<th>Branch</th>@endif
                    <th>Expected</th>
                    <th>Received</th>
                    <th>Difference</th>
                    <th>Status</th>
                    <th>Collected</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($batches as $batch)
                    <tr>
                        <td>
                            <div class="fw-bold">{{ $batch->collection_number }}</div>
                            <div class="small text-muted">{{ ucfirst($batch->payment_mode) }} {{ $batch->reference ? '- ' . $batch->reference : '' }}</div>
                        </td>
                        <td>{{ $batch->driver?->name ?? '-' }}<div class="small text-muted">{{ $batch->driver?->phone }}</div></td>
                        @if($isAdmin)<td>{{ $batch->branch?->name ?? '-' }}</td>@endif
                        <td>{{ $currencySymbol }}{{ number_format((float) $batch->expected_amount, $decimals) }}</td>
                        <td class="text-success fw-semibold">{{ $currencySymbol }}{{ number_format((float) $batch->received_amount, $decimals) }}</td>
                        <td class="{{ (float) $batch->difference_amount > 0 ? 'text-danger' : 'text-muted' }}">{{ $currencySymbol }}{{ number_format((float) $batch->difference_amount, $decimals) }}</td>
                        <td><span class="badge bg-{{ $batch->status === 'settled' ? 'success' : ($batch->status === 'voided' ? 'secondary' : 'warning') }}">{{ ucfirst($batch->status) }}</span></td>
                        <td>
                            <div>{{ $batch->collector?->name ?? '-' }}</div>
                            <div class="small text-muted">{{ $batch->collected_at?->format('d M Y, h:i A') }}</div>
                        </td>
                        <td class="text-end">
                            <a href="{{ route($routePrefix . '.show', $batch) }}" class="btn btn-sm btn-light">
                                <i class="fas fa-eye"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $isAdmin ? 9 : 8 }}" class="text-center py-4 text-muted">No cash collections found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">{{ $batches->links() }}</div>
</div>
@endsection
