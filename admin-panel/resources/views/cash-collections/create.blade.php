@extends('layouts.admin')

@section('title', 'Collect Driver Cash')

@section('content')
@php
    $decimals = App\Models\AppSetting::currencyDecimals();
    $expectedTotal = $outstandingOrders->sum('cod_outstanding_amount');
@endphp

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1>Collect Driver Cash</h1>
        <p>Select the driver and COD orders being deposited.</p>
    </div>
    <a href="{{ route($routePrefix . '.index') }}" class="btn btn-light">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route($routePrefix . '.create') }}" class="row g-3 align-items-end">
            <div class="col-md-{{ $isAdmin ? 5 : 8 }}">
                <label class="form-label">Driver</label>
                <select name="driver_id" class="form-select" required>
                    <option value="">Select Driver</option>
                    @foreach($drivers as $driver)
                        <option value="{{ $driver->id }}" @selected($selectedDriver && (int) $selectedDriver->id === (int) $driver->id)>
                            {{ $driver->name }} {{ $driver->phone ? '- ' . $driver->phone : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            @if($isAdmin)
                <div class="col-md-5">
                    <label class="form-label">Branch Scope</label>
                    <select name="branch_id" class="form-select">
                        <option value="">Driver's Branch / All</option>
                        @foreach($branches as $branchOption)
                            <option value="{{ $branchOption->id }}" @selected((string) request('branch_id') === (string) $branchOption->id)>
                                {{ $branchOption->name }} {{ $branchOption->code ? '(' . $branchOption->code . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-2">
                <button class="btn btn-primary w-100">Load</button>
            </div>
        </form>
    </div>
</div>

@if($selectedDriver)
    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Collected</div><h4>{{ $currencySymbol }}{{ number_format($summary['collected'] ?? 0, $decimals) }}</h4></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Deposited</div><h4 class="text-success">{{ $currencySymbol }}{{ number_format($summary['deposited'] ?? 0, $decimals) }}</h4></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Outstanding</div><h4 class="text-danger">{{ $currencySymbol }}{{ number_format($summary['outstanding'] ?? 0, $decimals) }}</h4></div></div></div>
        <div class="col-md-3"><div class="card"><div class="card-body"><div class="small text-muted">Pending Orders</div><h4>{{ number_format($summary['pending_orders'] ?? 0) }}</h4></div></div></div>
    </div>

    <form method="POST" action="{{ route($routePrefix . '.store') }}">
        @csrf
        <input type="hidden" name="driver_id" value="{{ $selectedDriver->id }}">
        @if($isAdmin && request('branch_id'))
            <input type="hidden" name="branch_id" value="{{ request('branch_id') }}">
        @endif

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Pending COD Orders</h5>
                <div class="fw-bold">Selected Total: <span id="selected-total">{{ $currencySymbol }}0.00</span></div>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 44px;"><input type="checkbox" id="select-all-orders" class="form-check-input"></th>
                            <th>Order</th>
                            <th>Store / Branch</th>
                            <th>Collected At</th>
                            <th class="text-end">Outstanding</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($outstandingOrders as $order)
                            <tr>
                                <td>
                                    <input type="checkbox" name="order_ids[]" value="{{ $order->id }}" class="form-check-input order-check" data-amount="{{ (float) $order->cod_outstanding_amount }}">
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $order->order_number }}</div>
                                    <div class="small text-muted">{{ ucfirst($order->service_type ?? 'food') }} - {{ ucfirst($order->status) }}</div>
                                </td>
                                <td>
                                    <div>{{ $order->restaurant?->name ?? 'Parcel Order' }}</div>
                                    <div class="small text-muted">{{ $order->branch?->name ?? 'No branch' }}</div>
                                </td>
                                <td>{{ $order->cash_collected_at?->format('d M Y, h:i A') }}</td>
                                <td class="text-end fw-bold">{{ $currencySymbol }}{{ number_format((float) $order->cod_outstanding_amount, $decimals) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center py-4 text-muted">No pending COD cash for this driver.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($outstandingOrders->isNotEmpty())
            <div class="card">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Received Amount</label>
                            <input type="number" name="received_amount" id="received-amount" step="0.01" min="0" max="{{ $expectedTotal }}" class="form-control" value="{{ number_format($expectedTotal, 2, '.', '') }}" required>
                            <div class="form-text">Can be lower than selected total for partial/short collection.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Payment Mode</label>
                            <select name="payment_mode" class="form-select" required>
                                <option value="cash">Cash</option>
                                <option value="bank_deposit">Bank Deposit</option>
                                <option value="upi">UPI</option>
                                <option value="adjustment">Adjustment</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Reference</label>
                            <input type="text" name="reference" class="form-control" placeholder="Receipt, UPI, bank ref">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Notes</label>
                            <input type="text" name="notes" class="form-control" placeholder="Optional note">
                        </div>
                    </div>
                </div>
                <div class="card-footer text-end">
                    <button class="btn btn-primary">
                        <i class="fas fa-check me-2"></i> Confirm Collection
                    </button>
                </div>
            </div>
        @endif
    </form>
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const checks = Array.from(document.querySelectorAll('.order-check'));
    const selectAll = document.getElementById('select-all-orders');
    const selectedTotal = document.getElementById('selected-total');
    const receivedAmount = document.getElementById('received-amount');
    const currency = @json($currencySymbol);

    function updateTotal() {
        const total = checks
            .filter((check) => check.checked)
            .reduce((sum, check) => sum + Number(check.dataset.amount || 0), 0);

        if (selectedTotal) {
            selectedTotal.textContent = currency + total.toFixed(window.currencyDecimals ?? 2);
        }
        if (receivedAmount) {
            receivedAmount.max = total.toFixed(window.currencyDecimals ?? 2);
            receivedAmount.value = total.toFixed(window.currencyDecimals ?? 2);
        }
    }

    checks.forEach((check) => check.addEventListener('change', updateTotal));
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checks.forEach((check) => check.checked = selectAll.checked);
            updateTotal();
        });
    }
    updateTotal();
});
</script>
@endpush
