@extends('layouts.admin')

@section('title', 'Order #' . ($order->order_number ?? $order->id))
@section('header', 'Order #' . ($order->order_number ?? $order->id))
@section('subtitle', 'Placed on ' . $order->created_at->format('F d, Y \a\t h:i A'))

@php
    $currencySymbol = App\Models\AppSetting::sanitizedCurrencySymbol();
    $currencyDecimals = App\Models\AppSetting::currencyDecimals();
    $currencyStep = number_format(1 / pow(10, $currencyDecimals), $currencyDecimals, '.', '');
    $formatRule = fn ($type, $value) => $type === 'fixed'
        ? $currencySymbol . number_format((float) $value, $currencyDecimals)
        : number_format((float) $value, 2) . '%';
    $serviceType = $order->service_type ?? 'food';
    $isParcelOrder = $serviceType === 'parcel';
@endphp

@section('content')
<div class="page-header os-head">
    <div class="os-head-meta">
        <span class="os-chip">{{ ucfirst($serviceType) }} order</span>
        <span class="os-chip {{ ($order->payout_status ?? '') === 'Payout Released' ? 'is-ok' : '' }}">{{ $order->payout_status ?? 'Payout pending' }}</span>
        @if($order->payout_released_at)<span class="text-muted small">Released {{ $order->payout_released_at->format('d M Y, h:i A') }}</span>@endif
    </div>
    <div class="os-head-actions">
        <a href="{{ route('admin.orders.invoice', $order->id) }}" class="btn btn-light">Invoice</a>
        <a href="{{ route('admin.orders.index') }}" class="btn btn-light">Back to orders</a>
    </div>
</div>

<div class="row g-4 os-page">
    <!-- Order Status -->
    <div class="col-lg-8">
        <div class="table-card mb-4">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Order Status</h5>
            </div>
            <div class="p-4">
                <ol class="ot-steps">
                    @foreach($timeline as $step)
                        <li class="{{ $step['completed'] ? 'is-done' : '' }}">
                            <span class="ot-dot">{{ $step['completed'] ? '✓' : $loop->iteration }}</span>
                            <span class="ot-label">{{ $step['label'] }}</span>
                            @if($step['timestamp'])<span class="ot-time">{{ \Carbon\Carbon::parse($step['timestamp'])->format('h:i A') }}</span>@endif
                        </li>
                    @endforeach
                </ol>

                @if(in_array($order->status, ['pending', 'confirmed', 'preparing', 'ready_for_pickup', 'picked_up', 'on_the_way']))
                <div class="mt-4">
                    <form action="{{ route('admin.orders.update-status', $order->id) }}" method="POST" class="row g-3 align-items-end">
                        @csrf
                        @method('PUT')
                        <div class="col-md-6">
                                <label class="form-label fw-semibold">Update Status</label>
                                <select name="status" class="form-select">
                                    @foreach(['confirmed', 'preparing', 'ready_for_pickup', 'picked_up', 'on_the_way', 'delivered'] as $status)
                                        <option value="{{ $status }}" {{ $order->status == $status ? 'selected disabled' : '' }}>
                                            {{ ucfirst(str_replace('_', ' ', $status)) }}
                                        </option>
                                    @endforeach
                                    <option value="cancelled" class="text-danger">Cancel Order</option>
                                </select>
                            </div>
                            <div class="col-md-4 d-none" id="cancellationReasonDiv">
                                <label class="form-label fw-semibold">Cancellation Reason</label>
                                <input type="text" name="cancellation_reason" class="form-control" placeholder="Reason for cancellation">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">Update Status</button>
                            </div>
                        </form>
                    </div>
                    @endif
                </div>
            </div>
            
            @if($isParcelOrder && $order->parcelOrder)
            <div class="table-card mb-4">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Parcel Details</h5>
                </div>
                <div class="p-4">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="small text-muted">Package</div>
                            <div class="fw-semibold">{{ ucfirst($order->parcelOrder->package_type ?? 'Parcel') }}</div>
                        </div>
                        <div class="col-md-4">
                            <div class="small text-muted">Weight</div>
                            <div class="fw-semibold">{{ $order->parcelOrder->weight_kg }} kg</div>
                        </div>
                        <div class="col-md-4">
                            <div class="small text-muted">Delivery Option</div>
                            <div class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $order->parcelOrder->delivery_option ?? 'standard')) }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="small text-muted">Pickup Address</div>
                            <div class="fw-semibold">{{ $order->parcelOrder->pickup_address['address'] ?? $order->parcelOrder->pickup_address['line1'] ?? 'N/A' }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="small text-muted">Drop Address</div>
                            <div class="fw-semibold">{{ $order->parcelOrder->drop_address['address'] ?? $order->parcelOrder->drop_address['line1'] ?? 'N/A' }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="small text-muted">Receiver</div>
                            <div class="fw-semibold">{{ $order->parcelOrder->receiver_name ?? 'N/A' }} {{ $order->parcelOrder->receiver_phone ? '(' . $order->parcelOrder->receiver_phone . ')' : '' }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="small text-muted">Contents</div>
                            <div class="fw-semibold">{{ $order->parcelOrder->content ?? 'N/A' }}</div>
                        </div>
                    </div>
                </div>
            </div>

            @php
                $verificationStatus = $order->parcelOrder->weight_verification_status ?? 'pending';
                $verificationBadge = [
                    'pending' => 'bg-secondary',
                    'matched' => 'bg-success',
                    'adjusted' => 'bg-warning text-dark',
                    'overweight' => 'bg-danger',
                    'disputed' => 'bg-danger',
                ][$verificationStatus] ?? 'bg-secondary';
            @endphp
            <div class="table-card mb-4">
                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold">Weight Verification</h5>
                    <span class="badge rounded-3 {{ $verificationBadge }}">{{ ucfirst($verificationStatus) }}</span>
                </div>
                <div class="p-4">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <div class="small text-muted">Declared Weight</div>
                            <div class="fw-semibold">{{ $order->parcelOrder->declared_weight_kg ?? $order->parcelOrder->weight_kg }} kg</div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">Actual Weight</div>
                            <div class="fw-semibold">{{ $order->parcelOrder->actual_weight_kg !== null ? $order->parcelOrder->actual_weight_kg . ' kg' : 'Not yet verified' }}</div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">Fare Adjustment</div>
                            <div class="fw-semibold">
                                @if((float) $order->parcelOrder->weight_adjustment_amount > 0)
                                    +{{ number_format($order->parcelOrder->weight_adjustment_amount, \App\Models\AppSetting::currencyDecimals()) }}
                                    @if($order->payment_status === 'pending_adjustment')
                                        <span class="badge bg-danger rounded-3 ms-1">Unpaid</span>
                                    @endif
                                @else
                                    &mdash;
                                @endif
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="small text-muted">Verified By / At</div>
                            <div class="fw-semibold">
                                {{ $order->parcelOrder->weightVerifiedBy->name ?? 'N/A' }}
                                @if($order->parcelOrder->weight_verified_at)
                                    <div class="small text-muted">{{ $order->parcelOrder->weight_verified_at->format('d M Y, H:i') }}</div>
                                @endif
                            </div>
                        </div>
                        @if($order->parcelOrder->weight_proof_image)
                        <div class="col-12">
                            <div class="small text-muted mb-2">Weight Proof Photo</div>
                            <a href="{{ \App\Services\MediaStorage::url($order->parcelOrder->weight_proof_image) }}" target="_blank" rel="noopener noreferrer">
                                <img src="{{ \App\Services\MediaStorage::url($order->parcelOrder->weight_proof_image) }}" alt="Weight proof" style="max-width: 220px; border-radius: 8px; border: 1px solid #e3e6ea;">
                            </a>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
            @endif

            <!-- Order Items -->
            <div class="table-card">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Order Items</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 ot-items">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th>Qty</th>
                                <th>Unit price</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $displayItems = [];

                                if ($order->orderItems && $order->orderItems->count() > 0) {
                                    $displayItems = $order->orderItems->map(function ($item) {
                                        $qty = (int) ($item->quantity ?? 1);
                                        $unitPrice = (float) ($item->unit_price ?? $item->price ?? 0);
                                        $totalPrice = (float) ($item->total_price ?? ($unitPrice * $qty));

                                        return [
                                            'name' => optional($item->menuItem)->name ?? $item->item_name ?? 'Item',
                                            'quantity' => $qty,
                                            'unit_price' => $unitPrice,
                                            'total_price' => $totalPrice,
                                        ];
                                    })->all();
                                } elseif (is_array($order->items)) {
                                    $displayItems = collect($order->items)->map(function ($item) {
                                        if (! is_array($item)) {
                                            return null;
                                        }

                                        $qty = (int) ($item['quantity'] ?? $item['qty'] ?? 1);
                                        $unitPrice = (float) ($item['unit_price'] ?? $item['price'] ?? 0);
                                        $totalPrice = (float) ($item['total_price'] ?? $item['total'] ?? ($unitPrice * $qty));

                                        if ($unitPrice <= 0 && $qty > 0 && $totalPrice > 0) {
                                            $unitPrice = $totalPrice / $qty;
                                        }

                                        return [
                                            'name' => $item['name'] ?? $item['item_name'] ?? $item['title'] ?? 'Item',
                                            'quantity' => $qty,
                                            'unit_price' => $unitPrice,
                                            'total_price' => $totalPrice,
                                        ];
                                    })->filter()->all();
                                }
                            @endphp
                            @forelse($displayItems as $item)
                            <tr>
                                <td data-label="Item">{{ $item['name'] }}</td>
                                <td data-label="Qty">{{ $item['quantity'] }}</td>
                                <td data-label="Unit price">{{ $currencySymbol }}{{ number_format($item['unit_price'], App\Models\AppSetting::currencyDecimals()) }}</td>
                                <td data-label="Total" class="fw-semibold">{{ $currencySymbol }}{{ number_format($item['total_price'], App\Models\AppSetting::currencyDecimals()) }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">No items found for this order</td>
                            </tr>
                            @endforelse
                        </tbody>
                        <tfoot class="ot-sum">
                            <tr>
                                <td colspan="3" class="text-end fw-semibold">Subtotal</td>
                                <td class="fw-semibold">{{ $currencySymbol }}{{ number_format($order->subtotal ?? $order->total, App\Models\AppSetting::currencyDecimals()) }}</td>
                            </tr>
                            <tr>
                                <td colspan="3" class="text-end fw-semibold">Delivery fee</td>
                                <td>{{ $currencySymbol }}{{ number_format($order->delivery_fee ?? 0, App\Models\AppSetting::currencyDecimals()) }}</td>
                            </tr>
                            <tr>
                                <td colspan="3" class="text-end fw-semibold">Platform charge</td>
                                <td>{{ $currencySymbol }}{{ number_format($order->platform_fee ?? 0, App\Models\AppSetting::currencyDecimals()) }}</td>
                            </tr>
                            <tr>
                                <td colspan="3" class="text-end fw-semibold">Taxes and charges</td>
                                <td>{{ $currencySymbol }}{{ number_format($order->tax ?? 0, App\Models\AppSetting::currencyDecimals()) }}</td>
                            </tr>
                            @if((float) ($order->discount ?? 0) > 0)
                            <tr>
                                <td colspan="3" class="text-end fw-semibold">Coupon discount</td>
                                <td class="text-danger">-{{ $currencySymbol }}{{ number_format($order->discount, App\Models\AppSetting::currencyDecimals()) }}</td>
                            </tr>
                            @endif
                            <tr>
                                <td colspan="3" class="text-end fw-bold">Total payable</td>
                                <td class="fw-bold text-primary">{{ $currencySymbol }}{{ number_format($order->total, App\Models\AppSetting::currencyDecimals()) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Customer & Delivery Info -->
        <div class="col-lg-4">
            <!-- Customer Information -->
            <div class="table-card mb-4">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Customer Information</h5>
                </div>
                <div class="p-4">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                            <i class="fas fa-user fa-xl text-primary"></i>
                        </div>
                        <div>
                            <div class="fw-semibold">{{ $order->customer_name ?? 'Guest' }}</div>
                            <div class="small text-muted">Customer</div>
                        </div>
                    </div>
                    <hr>
                    <div class="mb-2">
                        <span class="os-ico">📞</span>
                        <span>{{ $order->customer_phone ?? 'N/A' }}</span>
                    </div>
                    <div class="mb-2">
                        <span class="os-ico">✉️</span>
                        <span>{{ $order->customer_email ?? 'N/A' }}</span>
                    </div>
                    <div>
                        <span class="os-ico">📍</span>
                        <span>{{ $order->delivery_address ?? $order->customer_address ?? 'N/A' }}</span>
                    </div>
                    @if($order->scheduled_time)
                        <div class="mt-2">
                            <span class="os-ico">🕒</span>
                            <span>Scheduled for {{ $order->scheduled_time->format('F d, Y \a\t h:i A') }}</span>
                        </div>
                    @endif
                    @if($order->special_instructions)
                        <div class="mt-3 p-3 bg-light rounded">
                            <div class="small fw-semibold mb-1">Special instructions</div>
                            <div class="small text-muted">{{ $order->special_instructions }}</div>
                        </div>
                    @endif
                </div>
            </div>
            
            <!-- Restaurant / Service Information -->
            <div class="table-card mb-4">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">{{ $isParcelOrder ? 'Service Information' : 'Store Information' }}</h5>
                </div>
                <div class="p-4">
                    @if($isParcelOrder)
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <i class="fas fa-box fa-xl text-primary"></i>
                            </div>
                            <div>
                                <div class="fw-semibold">Parcel Delivery</div>
                                <div class="small text-muted">Pickup and drop order</div>
                            </div>
                        </div>
                    @else
                    <div class="d-flex align-items-center gap-3 mb-3">
                        @if($order->restaurant && $order->restaurant->logo_image)
                            <img src="{{ \App\Services\MediaStorage::url($order->restaurant->logo_image) }}" width="50" height="50" class="rounded-circle" style="object-fit: cover;">
                        @else
                            <div class="rounded-circle bg-warning bg-opacity-10 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <i class="fas fa-store fa-xl text-warning"></i>
                            </div>
                        @endif
                        <div>
                            <div class="fw-semibold">{{ $order->restaurant->name ?? 'N/A' }}</div>
                            <div class="small text-muted">{{ $order->restaurant->phone ?? '' }}</div>
                        </div>
                    </div>
                    <hr>
                    <div>
                        <span class="os-ico">📍</span>
                        <span>{{ $order->restaurant->address ?? 'N/A' }}, {{ $order->restaurant->city ?? '' }}</span>
                    </div>
                    @endif
                </div>
            </div>
            
            <!-- Driver Assignment -->
            <div class="table-card">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Delivery Driver</h5>
                </div>
                <div class="p-4">
                    @if($order->driver)
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="rounded-circle bg-success bg-opacity-10 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                <i class="fas fa-motorcycle fa-xl text-success"></i>
                            </div>
                            <div>
                                <div class="fw-semibold">{{ $order->driver->name }}</div>
                                <div class="small text-muted">{{ $order->driver->phone }}</div>
                            </div>
                        </div>
                        <hr>
                        <div>
                            <i class="fas fa-truck me-2 text-muted"></i>
                            <span>Vehicle: {{ $order->driver->vehicle_type ?? 'N/A' }} - {{ $order->driver->vehicle_number ?? 'N/A' }}</span>
                        </div>
                    @else
                        @if(in_array($order->status, ['confirmed', 'preparing', 'ready_for_pickup']))
                            <form action="{{ route('admin.orders.assign-driver', $order->id) }}" method="POST" id="assignDriverForm">
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Select Driver</label>
                                    <select name="driver_id" id="driverSelect" class="form-select" required>
                                        <option value="">-- Select Driver --</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary w-100">Assign Driver</button>
                            </form>
                            <script>
                                fetch('{{ route("admin.orders.available-drivers", $order->id) }}')
                                    .then(response => response.json())
                                    .then(data => {
                                        if (data.success && data.drivers) {
                                            const select = document.getElementById('driverSelect');
                                            data.drivers.forEach(driver => {
                                                const option = document.createElement('option');
                                                option.value = driver.id;
                                                option.textContent = `${driver.name} - ${driver.phone}`;
                                                select.appendChild(option);
                                            });
                                        }
                                    });
                            </script>
                        @else
                            <div class="text-center py-3 text-muted">
                                <i class="fas fa-user-clock fa-2x mb-2 d-block"></i>
                                <span>No driver assigned yet</span>
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            <div class="table-card mb-4">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Transaction Details</h5>
                </div>
                <div class="p-4">
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <div class="small text-muted">Payment Method</div>
                            <div class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $order->payment_method ?? 'N/A')) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted">Payment Status</div>
                            <div>{!! $order->payment_status_badge !!}</div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted">Gateway Payment ID</div>
                            <div class="fw-semibold">{{ $order->payment_id ?: 'N/A' }}</div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted">Payment Source</div>
                            <div class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $order->payment_source ?? 'N/A')) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted">Payment Gateway</div>
                            <div class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $order->payment_gateway ?? $order->payment_method ?? 'N/A')) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted">Paid At</div>
                            <div class="fw-semibold">{{ $order->paid_at ? $order->paid_at->format('d M Y, h:i A') : 'N/A' }}</div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted">Delivery KM</div>
                            <div class="fw-semibold">{{ $deliveryDistanceKm !== null ? number_format($deliveryDistanceKm, 2) . ' km' : 'N/A' }}</div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th>Transaction ID</th>
                                    <th>Type</th>
                                    <th>Method</th>
                                    <th>Status</th>
                                    <th class="text-end">Amount</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($order->transactions as $transaction)
                                    <tr>
                                        <td>{{ $transaction->transaction_id ?? $transaction->razorpay_id ?? 'N/A' }}</td>
                                        <td>{{ ucfirst(str_replace('_', ' ', $transaction->type ?? 'payment')) }}</td>
                                        <td>{{ ucfirst(str_replace('_', ' ', $transaction->payment_method ?? $order->payment_method ?? 'N/A')) }}</td>
                                        <td>
                                            <span class="badge bg-{{ ($transaction->status ?? '') === 'success' ? 'success' : (($transaction->status ?? '') === 'failed' ? 'danger' : 'secondary') }}">
                                                {{ ucfirst($transaction->status ?? 'N/A') }}
                                            </span>
                                        </td>
                                        <td class="text-end">{{ $currencySymbol }}{{ number_format((float) ($transaction->amount ?? 0), App\Models\AppSetting::currencyDecimals()) }}</td>
                                        <td>{{ optional($transaction->created_at)->format('d M Y, h:i A') }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3">No transaction rows found for this order.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="table-card mb-4">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Payment Timeline</h5>
                </div>
                <div class="p-4">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th>Attempt</th>
                                    <th>Source</th>
                                    <th>Gateway</th>
                                    <th>Status</th>
                                    <th>Reference</th>
                                    <th>Collected By</th>
                                    <th class="text-end">Amount</th>
                                    <th>Expires</th>
                                    <th>Created</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($order->paymentAttempts->sortByDesc('created_at') as $attempt)
                                    <tr>
                                        <td>#{{ $attempt->id }}</td>
                                        <td>{{ ucfirst(str_replace('_', ' ', $attempt->source)) }}</td>
                                        <td>{{ ucfirst($attempt->gateway) }}</td>
                                        <td>
                                            <span class="badge bg-{{ $attempt->status === 'success' ? 'success' : (in_array($attempt->status, ['failed', 'expired', 'cancelled']) ? 'danger' : 'warning text-dark') }}">
                                                {{ ucfirst($attempt->status) }}
                                            </span>
                                        </td>
                                        <td class="small">
                                            {{ $attempt->transaction_id ?: ($attempt->payment_link_id ?: ($attempt->gateway_reference ?: 'N/A')) }}
                                            @if($attempt->payment_link)
                                                <div><a href="{{ $attempt->payment_link }}" target="_blank" rel="noopener">Payment link</a></div>
                                            @endif
                                        </td>
                                        <td>{{ optional($attempt->driver ?? $attempt->creator)->name ?? 'Customer' }}</td>
                                        <td class="text-end">{{ $currencySymbol }}{{ number_format((float) $attempt->amount, $currencyDecimals) }}</td>
                                        <td>{{ $attempt->expires_at ? $attempt->expires_at->format('d M Y, h:i A') : 'N/A' }}</td>
                                        <td>{{ optional($attempt->created_at)->format('d M Y, h:i A') }}</td>
                                    </tr>
                                    @if($attempt->collection_notes)
                                        <tr>
                                            <td colspan="9" class="small text-muted">Notes: {{ $attempt->collection_notes }}</td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr>
                                        <td colspan="9" class="text-center text-muted py-3">No payment attempts recorded for this order.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="table-card mb-4">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Refund Management</h5>
                </div>
                <div class="p-4">
                    <div class="mb-3">
                        <strong>Payment Status:</strong> {!! $order->payment_status_badge !!}
                    </div>
                    <div class="mb-3">
                        <strong>Refund Status:</strong> {!! $order->refund_status_badge !!}
                    </div>
                    @if($order->refund_amount)
                        <div class="mb-3">
                            <strong>Refund Amount:</strong> {{ $currencySymbol }}{{ number_format($order->refund_amount, App\Models\AppSetting::currencyDecimals()) }}
                        </div>
                    @endif
                    @if($order->refund_reason)
                        <div class="mb-3">
                            <strong>Refund Reason:</strong> {{ $order->refund_reason }}
                        </div>
                    @endif

                    @if($order->payment_status === 'success' && $order->refund_status !== 'completed')
                        <form action="{{ route('admin.orders.refund', $order->id) }}" method="POST">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Refund Reason</label>
                                <input type="text" name="refund_reason" class="form-control" required value="{{ old('refund_reason') }}">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Refund Amount</label>
                                <input type="number" name="refund_amount" class="form-control" step="{{ $currencyStep }}" max="{{ number_format($order->total, $currencyDecimals, '.', '') }}" value="{{ old('refund_amount', $order->refund_amount ?? $order->total) }}">
                                <div class="form-text">Leave empty to refund the full order total.</div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Process Refund</button>
                        </form>
                    @endif
                </div>
            </div>
            
            <!-- Earnings Breakdown -->
            <div class="table-card mt-4">
                <div class="card-header bg-transparent">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0 fw-bold">Financial Breakdown</h5>
                        <span class="badge bg-{{ $order->payout_processed ? 'success' : 'warning text-dark' }}">{{ $financials['source'] }}</span>
                    </div>
                </div>
                <div class="p-4">
                    <h6 class="fw-bold mb-3">Store Settlement</h6>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Food subtotal</span>
                        <span>{{ $currencySymbol }}{{ number_format((float) $order->subtotal, $currencyDecimals) }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Store commission ({{ $formatRule($financials['restaurant_commission_type'], $financials['restaurant_commission_value']) }})</span>
                        <span class="text-danger">-{{ $currencySymbol }}{{ number_format($financials['restaurant_commission'], $currencyDecimals) }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2"><span>GST on store commission</span><span class="text-danger">-{{ $currencySymbol }}{{ number_format($financials['gst_on_commission'], $currencyDecimals) }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span>Online payment gateway fee</span><span class="text-danger">-{{ $currencySymbol }}{{ number_format($financials['payment_gateway_fee'], $currencyDecimals) }}</span></div>
                    <div class="d-flex justify-content-between pt-2 border-top fw-bold">
                        <span>Net store earning</span>
                        <span class="text-success">{{ $currencySymbol }}{{ number_format($financials['restaurant_earning'], $currencyDecimals) }}</span>
                    </div>

                    <h6 class="fw-bold mt-4 mb-3">Driver Settlement</h6>
                    <div class="d-flex justify-content-between mb-2"><span>Delivery earning base</span><span>{{ $currencySymbol }}{{ number_format($financials['driver_base'], $currencyDecimals) }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span>Driver commission ({{ $formatRule($financials['driver_commission_type'], $financials['driver_commission_value']) }})</span><span class="text-danger">-{{ $currencySymbol }}{{ number_format($financials['driver_commission'], $currencyDecimals) }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span>Batch bonus</span><span class="text-success">+{{ $currencySymbol }}{{ number_format($financials['batch_bonus'], $currencyDecimals) }}</span></div>
                    <div class="d-flex justify-content-between pt-2 border-top fw-bold"><span>Net driver earning</span><span class="text-success">{{ $currencySymbol }}{{ number_format($financials['driver_earning'], $currencyDecimals) }}</span></div>

                    <h6 class="fw-bold mt-4 mb-3">Platform Allocation</h6>
                    <div class="d-flex justify-content-between mb-2"><span>Customer platform charge</span><span>{{ $currencySymbol }}{{ number_format((float) $order->platform_fee, $currencyDecimals) }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span>Branch commission</span><span>{{ $currencySymbol }}{{ number_format($financials['branch_commission'], $currencyDecimals) }}</span></div>
                    <div class="d-flex justify-content-between pt-2 border-top fw-bold"><span>Admin earning</span><span class="text-primary">{{ $currencySymbol }}{{ number_format($financials['admin_earning'], $currencyDecimals) }}</span></div>
                    <div class="small text-muted mt-3">Restaurant payout: {{ $order->restaurant_payout_id ? '#' . $order->restaurant_payout_id : 'Pending' }} · Driver payout: {{ $order->driver_payout_id ? '#' . $order->driver_payout_id : 'Pending' }}</div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        document.querySelector('select[name="status"]')?.addEventListener('change', function() {
            const reasonDiv = document.getElementById('cancellationReasonDiv');
            if (reasonDiv) {
                reasonDiv.classList.toggle('d-none', this.value !== 'cancelled');
            }
        });
    </script>
    @endsection



