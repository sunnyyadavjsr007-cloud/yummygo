@extends('layouts.admin')

@section('title', 'Prescription ' . $prescription->reference)
@section('header', 'Prescription ' . $prescription->reference)
@section('subtitle', 'Read-only view for support and audits')

@section('content')
@include('admin.pharmacy._tabs')

<div class="row g-3">
    <div class="col-lg-5">
        <div class="table-card p-3 mb-3">
            <h6 class="fw-bold mb-3">Request</h6>
            <dl class="row mb-0 small">
                <dt class="col-5">Status</dt><dd class="col-7">{{ ucfirst(str_replace('_', ' ', $prescription->status)) }}</dd>
                <dt class="col-5">Patient</dt><dd class="col-7">{{ $prescription->patient_name }}</dd>
                <dt class="col-5">Customer</dt><dd class="col-7">{{ $prescription->customer->name ?? '—' }}<br>{{ $prescription->customer_phone }}</dd>
                <dt class="col-5">Deliver to</dt><dd class="col-7">{{ $prescription->delivery_address }}</dd>
                <dt class="col-5">Routing</dt><dd class="col-7">{{ ucfirst($prescription->routing) }}</dd>
                <dt class="col-5">Substitutes</dt><dd class="col-7">{{ $prescription->allow_substitutes ? 'Allowed' : 'Not allowed' }}</dd>
                <dt class="col-5">Expires</dt><dd class="col-7">{{ $prescription->expires_at?->format('d M Y, h:i A') ?? '—' }}</dd>
                <dt class="col-5">Order</dt><dd class="col-7">@if($prescription->order)<a href="{{ route('admin.orders.show', $prescription->order) }}">#{{ $prescription->order->order_number ?? $prescription->order->id }}</a>@else — @endif</dd>
            </dl>
            @if($prescription->note)<p class="small mt-3 mb-0"><strong>Note:</strong> {{ $prescription->note }}</p>@endif
        </div>

        <div class="table-card p-3 mb-3">
            <h6 class="fw-bold mb-3">Prescription files ({{ $prescription->files->count() }})</h6>
            @forelse($prescription->files as $file)
                <a href="{{ route('admin.pharmacy.prescriptions.file', $file) }}" target="_blank" class="d-block mb-1"><i class="fas fa-paperclip me-1"></i>{{ basename($file->path) }} <small class="text-muted">({{ $file->mime }})</small></a>
            @empty
                <span class="text-muted small">No files attached.</span>
            @endforelse
            @if(!empty($prescription->typed_medicines))
                <h6 class="fw-bold mt-3">Typed medicines</h6>
                <ul class="small mb-0">
                    @foreach($prescription->typed_medicines as $m)
                        <li>{{ is_array($m) ? trim(($m['name'] ?? '') . (isset($m['quantity']) ? ' × ' . $m['quantity'] : '')) : $m }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="col-lg-7">
        <div class="table-card p-3 mb-3">
            <h6 class="fw-bold mb-3">Pharmacies reached ({{ $prescription->targets->count() }})</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Pharmacy</th><th>Status</th><th>Rx check</th></tr></thead>
                    <tbody>
                    @forelse($prescription->targets as $t)
                        <tr>
                            <td>{{ $t->restaurant->name ?? 'Removed' }}</td>
                            <td>{{ ucfirst($t->status) }}@if($t->decline_reason)<div class="small text-muted">{{ $t->decline_reason }}</div>@endif</td>
                            <td>{{ ucfirst($t->rx_status) }}@if($t->rx_reject_reason)<div class="small text-muted">{{ $t->rx_reject_reason }}</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-muted text-center">No verified pharmacy was in range.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="table-card p-3 mb-3">
            <h6 class="fw-bold mb-3">Quotes ({{ $prescription->quotes->count() }})</h6>
            @forelse($prescription->quotes as $q)
                <div class="border rounded p-2 mb-2">
                    <div class="d-flex justify-content-between">
                        <strong>{{ $q->restaurant->name ?? 'Pharmacy' }}</strong>
                        <span>{{ number_format($q->total, \App\Models\AppSetting::currencyDecimals()) }} <span class="badge bg-{{ $q->status === 'accepted' ? 'success' : 'secondary' }}">{{ ucfirst($q->status) }}</span></span>
                    </div>
                    <small class="text-muted">ETA {{ $q->eta_minutes ?? '—' }} min · v{{ $q->version }}</small>
                    <ul class="small mb-0 mt-1">
                        @foreach($q->items as $item)
                            <li>{{ $item->name }} × {{ $item->quantity }} — {{ number_format($item->unit_price, \App\Models\AppSetting::currencyDecimals()) }}@unless($item->is_available) <em>(unavailable)</em>@endunless @if($item->is_substitute)<em>(substitute for {{ $item->substitute_for }})</em>@endif</li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <span class="text-muted small">No quotes yet.</span>
            @endforelse
        </div>

        <div class="table-card p-3">
            <h6 class="fw-bold mb-3">Timeline</h6>
            <ul class="small mb-0">
                @foreach($prescription->events as $e)
                    <li><span class="text-muted">{{ $e->created_at->format('d M, h:i A') }}</span> — {{ str_replace('_', ' ', $e->event) }}</li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
