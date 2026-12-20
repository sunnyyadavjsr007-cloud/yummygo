@extends('layouts.admin')

@section('title', 'Cash Collection Details')

@section('content')
@php
    $decimals = App\Models\AppSetting::currencyDecimals();
@endphp

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1>{{ $batch->collection_number }}</h1>
        <p>Driver COD cash collection details.</p>
    </div>
    <a href="{{ route($routePrefix . '.index') }}" class="btn btn-light">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Expected</div><h4>{{ $currencySymbol }}{{ number_format((float) $batch->expected_amount, $decimals) }}</h4></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Received</div><h4 class="text-success">{{ $currencySymbol }}{{ number_format((float) $batch->received_amount, $decimals) }}</h4></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Difference</div><h4 class="{{ (float) $batch->difference_amount > 0 ? 'text-danger' : '' }}">{{ $currencySymbol }}{{ number_format((float) $batch->difference_amount, $decimals) }}</h4></div></div></div>
    <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Status</div><h4>{{ ucfirst($batch->status) }}</h4></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-body row g-3">
        <div class="col-md-3"><div class="text-muted small">Driver</div><div class="fw-bold">{{ $batch->driver?->name ?? '-' }}</div><div class="small text-muted">{{ $batch->driver?->phone }}</div></div>
        <div class="col-md-3"><div class="text-muted small">Branch</div><div class="fw-bold">{{ $batch->branch?->name ?? '-' }}</div></div>
        <div class="col-md-3"><div class="text-muted small">Collected By</div><div class="fw-bold">{{ $batch->collector?->name ?? '-' }}</div><div class="small text-muted">{{ $batch->collected_at?->format('d M Y, h:i A') }}</div></div>
        <div class="col-md-3"><div class="text-muted small">Payment</div><div class="fw-bold">{{ ucfirst(str_replace('_', ' ', $batch->payment_mode)) }}</div><div class="small text-muted">{{ $batch->reference ?: 'No reference' }}</div></div>
        @if($batch->notes)
            <div class="col-12"><div class="text-muted small">Notes</div><div>{{ $batch->notes }}</div></div>
        @endif
        @if($batch->isVoided())
            <div class="col-12">
                <div class="alert alert-secondary mb-0">
                    Voided by {{ $batch->voidedBy?->name ?? 'admin' }} on {{ $batch->voided_at?->format('d M Y, h:i A') }}.
                    <div class="small">{{ $batch->void_reason }}</div>
                </div>
            </div>
        @endif
    </div>
</div>

<div class="card mb-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Order</th><th>Store</th><th>Expected</th><th>Received</th><th>Status</th></tr></thead>
            <tbody>
                @foreach($batch->items as $item)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $item->order?->order_number ?? '#' . $item->order_id }}</div>
                            <div class="small text-muted">{{ $item->order?->cash_collected_at?->format('d M Y, h:i A') }}</div>
                        </td>
                        <td>{{ $item->order?->restaurant?->name ?? 'Parcel Order' }}</td>
                        <td>{{ $currencySymbol }}{{ number_format((float) $item->expected_amount, $decimals) }}</td>
                        <td>{{ $currencySymbol }}{{ number_format((float) $item->received_amount, $decimals) }}</td>
                        <td><span class="badge bg-{{ $item->status === 'settled' ? 'success' : 'warning' }}">{{ ucfirst($item->status) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@if(! $batch->isVoided())
    <div class="card border-danger">
        <div class="card-header text-danger fw-bold">Void / Reverse Collection</div>
        <div class="card-body">
            <form method="POST" action="{{ route($routePrefix . '.void', $batch) }}" class="row g-3 align-items-end" onsubmit="return confirm('Void this cash collection and restore outstanding COD amounts?');">
                @csrf
                <div class="col-md-9">
                    <label class="form-label">Reason</label>
                    <input type="text" name="void_reason" class="form-control" required maxlength="1000" placeholder="Explain why this collection is being reversed">
                </div>
                <div class="col-md-3">
                    <button class="btn btn-outline-danger w-100">Void Collection</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection
