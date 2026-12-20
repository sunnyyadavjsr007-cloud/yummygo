@extends('layouts.restaurant')
@php
    $currencySymbol = App\Models\AppSetting::sanitizedCurrencySymbol();
    $itemImageUrl = function ($image) {
        if (is_array($image)) {
            $image = collect($image)->filter()->first();
        }

        if (!$image) {
            return null;
        }

        return str_starts_with((string) $image, 'http://') || str_starts_with((string) $image, 'https://')
            ? $image
            : \App\Services\MediaStorage::url($image);
    };
@endphp
@php
    $canManageOrders = auth()->user()->hasRestaurantPermission('manage_orders') || auth()->user()->hasRestaurantPermission('update_order_status');
@endphp

@section('title', 'Orders Management')

@section('content')
@php
    $totalOrders = array_sum($statusCounts);
    $statusMeta = [
        'pending' => ['label' => 'Pending', 'class' => 'warning'],
        'confirmed' => ['label' => 'Confirmed', 'class' => 'info'],
        'preparing' => ['label' => 'Preparing', 'class' => 'info'],
        'ready_for_pickup' => ['label' => 'Ready for Pickup', 'class' => 'success'],
        'delivered' => ['label' => 'Delivered', 'class' => 'success'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'danger'],
    ];
@endphp
<div class="ff-page-shell">
    <section class="ff-page-hero">
        <div class="ff-hero-kicker">
            <i class="fas fa-receipt"></i>
            Store Orders
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-secondary" onclick="window.location.reload()">
                <i class="fas fa-sync-alt me-1"></i> Refresh
            </button>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#exportModal">
                <i class="fas fa-download me-1"></i> Export
            </button>
        </div>
    </section>

    <section class="ff-stat-grid">
        <a href="{{ route('restaurant.orders.index') }}" class="text-decoration-none">
            <div class="ff-stat-tile" style="--tile-color:#111827;">
                <div class="ff-stat-icon"><i class="fas fa-bag-shopping"></i></div>
                <div class="ff-stat-label">Total Orders</div>
                <div class="ff-stat-value">{{ number_format($totalOrders) }}</div>
            </div>
        </a>
        <a href="{{ route('restaurant.orders.index', ['status' => 'pending']) }}" class="text-decoration-none">
            <div class="ff-stat-tile" style="--tile-color:#f59e0b;">
                <div class="ff-stat-icon"><i class="fas fa-clock"></i></div>
                <div class="ff-stat-label">Pending</div>
                <div class="ff-stat-value">{{ number_format($statusCounts['pending'] ?? 0) }}</div>
            </div>
        </a>
        <a href="{{ route('restaurant.orders.index', ['status' => 'preparing']) }}" class="text-decoration-none">
            <div class="ff-stat-tile" style="--tile-color:#3b82f6;">
                <div class="ff-stat-icon"><i class="fas fa-utensils"></i></div>
                <div class="ff-stat-label">Preparing</div>
                <div class="ff-stat-value">{{ number_format($statusCounts['preparing'] ?? 0) }}</div>
            </div>
        </a>
        <a href="{{ route('restaurant.orders.index', ['status' => 'delivered']) }}" class="text-decoration-none">
            <div class="ff-stat-tile" style="--tile-color:#10b981;">
                <div class="ff-stat-icon"><i class="fas fa-circle-check"></i></div>
                <div class="ff-stat-label">Delivered</div>
                <div class="ff-stat-value">{{ number_format($statusCounts['delivered'] ?? 0) }}</div>
            </div>
        </a>
    </section>

    <section class="ff-card ff-filter-card">
        <form method="GET" action="{{ route('restaurant.orders.index') }}" class="row g-3 align-items-end">
            <div class="col-xl-3 col-md-6">
                <label class="form-label fw-bold">Search</label>
                <input type="text" name="search" class="form-control" placeholder="Order number, customer or phone" value="{{ $searchTerm }}">
            </div>
            <div class="col-xl-2 col-md-6">
                <label class="form-label fw-bold">Status</label>
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    @foreach($statuses as $key => $label)
                        <option value="{{ $key }}" {{ $currentStatus === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-xl-2 col-md-6">
                <label class="form-label fw-bold">From Date</label>
                <input type="date" name="date_from" class="form-control" value="{{ $dateFrom }}">
            </div>
            <div class="col-xl-2 col-md-6">
                <label class="form-label fw-bold">To Date</label>
                <input type="date" name="date_to" class="form-control" value="{{ $dateTo }}">
            </div>
            <div class="col-xl-3 col-md-12 d-flex justify-content-end gap-2">
                <a href="{{ route('restaurant.orders.index') }}" class="btn btn-outline-secondary">
                    <i class="fas fa-rotate-left me-1"></i> Reset
                </a>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="fas fa-filter me-1"></i> Filter Orders
                </button>
            </div>
        </form>
    </section>

    <section class="ff-card">
        <div class="ff-card-header">
            <div>
                <h3 class="ff-card-title">Order Queue</h3>
                <div class="ff-card-subtitle">{{ $orders->total() }} orders match the current filters.</div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table ff-table oq-table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Progress</th>
                        <th>Age</th>
                        <th class="text-end">Amount</th>
                        <th>Payment</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        @php
                            $status = $order->status ?? 'pending';
                            $meta = $statusMeta[$status] ?? ['label' => ucfirst(str_replace('_', ' ', $status)), 'class' => 'info'];
                            $itemsList = [];
                            if ($order->orderItems && $order->orderItems->count() > 0) {
                                $itemsList = $order->orderItems->toArray();
                            } elseif ($order->items) {
                                $itemsList = is_string($order->items) ? (json_decode($order->items, true) ?: []) : (is_array($order->items) ? $order->items : []);
                            }
                            $itemNames = collect($itemsList)->take(2)->map(function ($item) {
                                return $item['name'] ?? $item['item_name'] ?? data_get($item, 'menu_item.name') ?? $item['title'] ?? 'Item';
                            })->implode(', ');
                            $paymentStatus = $order->payment_status ?? 'pending';
                            $paid = in_array($paymentStatus, ['success', 'paid', 'completed']);
                            $stage = \App\Support\OrderQueue::stage($status);
                            $age = \App\Support\OrderQueue::age($order);
                        @endphp
                        <tr class="{{ $age['late'] ? 'oq-late' : '' }}">
                            <td>
                                <div class="oq-id">#{{ $order->order_number }}</div>
                                <div class="oq-meta text-truncate" style="max-width: 240px;">{{ $itemNames ?: 'No items' }} · {{ count($itemsList) }} {{ count($itemsList) === 1 ? 'item' : 'items' }}</div>
                            </td>
                            <td>
                                <div>{{ $order->customer_name ?? 'Guest' }}</div>
                                <div class="oq-meta">{{ $order->customer_phone ?? '-' }}</div>
                            </td>
                            <td>
                                <div class="oq-steps" title="{{ $stage['label'] }}">
                                    @for($i = 1; $i <= 4; $i++)
                                        <span class="{{ $stage['cancelled'] ? 'is-cancelled' : ($i < $stage['n'] ? 'is-done' : ($i === $stage['n'] ? ($age['late'] ? 'is-late' : 'is-now') : '')) }}"></span>
                                    @endfor
                                </div>
                                <div class="oq-meta">{{ $stage['label'] }}</div>
                            </td>
                            <td>
                                <div class="{{ $age['late'] ? 'oq-late-text' : '' }}">{{ $age['text'] }}</div>
                                <div class="oq-meta">{{ $order->created_at->format('d M, h:i A') }}</div>
                            </td>
                            <td class="text-end oq-amount">
                                {{ $currencySymbol }}{{ number_format($order->total, App\Models\AppSetting::currencyDecimals()) }}
                                <div class="oq-meta">{{ strtoupper($order->payment_method ?? 'cash') }}</div>
                            </td>
                            <td><span class="oq-pay {{ $paid ? 'is-paid' : ($paymentStatus === 'pending' ? 'is-due' : 'is-bad') }}">{{ ucfirst($paymentStatus) }}</span></td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end flex-wrap align-items-center gap-2">
                                    <a href="{{ route('restaurant.orders.show', $order->id) }}" class="ff-action-btn" title="View details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    @if($canManageOrders && $status == 'pending')
                                        <button class="btn btn-sm btn-primary accept-order" data-id="{{ $order->id }}">Accept</button>
                                        <button class="btn btn-sm btn-light reject-order" data-id="{{ $order->id }}">Reject</button>
                                    @elseif($canManageOrders && $status == 'confirmed')
                                        <button class="btn btn-sm btn-primary update-status" data-id="{{ $order->id }}" data-status="preparing">Start preparing</button>
                                    @elseif($canManageOrders && $status == 'preparing')
                                        <button class="btn btn-sm btn-primary update-status" data-id="{{ $order->id }}" data-status="ready_for_pickup">Mark ready</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="ff-empty-state">
                                    <h5>No orders yet</h5>
                                    <p class="mb-0">New orders appear here the moment a customer places them.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer border-0 px-4 py-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="text-muted small">
                    Showing {{ $orders->firstItem() ?? 0 }} to {{ $orders->lastItem() ?? 0 }} of {{ $orders->total() }} orders
                </div>
                {{ $orders->withQueryString()->links() }}
            </div>
        </div>
    </section>
</div>
<!-- Export Modal -->
<div class="modal fade" id="exportModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold"><i class="fas fa-download me-2"></i>Export Orders</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="GET" action="{{ route('restaurant.orders.export') }}">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Date From</label>
                        <input type="date" name="date_from" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Date To</label>
                        <input type="date" name="date_to" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All</option>
                            @foreach($statuses as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4">Export CSV</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reject Order Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <div class="modal-header border-0">
                <h5 class="modal-title text-danger fw-bold"><i class="fas fa-exclamation-triangle me-2"></i>Reject Order</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="rejectForm" method="POST">
                @csrf
                <div class="modal-body">
                    <p>Please provide a reason for rejecting this order:</p>
                    <textarea name="reason" class="form-control" rows="3" required placeholder="e.g., Out of stock, Kitchen busy..."></textarea>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger px-4">Reject Order</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    let currentRejectId = null;

    // Accept Order
    document.querySelectorAll('.accept-order').forEach(btn => {
        btn.addEventListener('click', async function() {
            const orderId = this.dataset.id;
            const btnElement = this;

            btnElement.disabled = true;
            btnElement.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Accepting...';

            try {
                const response = await fetch(`/restaurant/orders/${orderId}/accept`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Content-Type': 'application/json'
                    }
                });
                const data = await response.json();

                if (data.success) {
                    showToast('Order accepted successfully!', 'success');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast(data.message || 'Failed to accept order', 'error');
                    btnElement.disabled = false;
                    btnElement.innerHTML = '<i class="fas fa-check me-1"></i> Accept Order';
                }
            } catch (error) {
                showToast('Error accepting order', 'error');
                btnElement.disabled = false;
                btnElement.innerHTML = '<i class="fas fa-check me-1"></i> Accept Order';
            }
        });
    });

    // Reject Order
    document.querySelectorAll('.reject-order').forEach(btn => {
        btn.addEventListener('click', function() {
            currentRejectId = this.dataset.id;
            const form = document.getElementById('rejectForm');
            form.action = `/restaurant/orders/${currentRejectId}/reject`;
            new bootstrap.Modal(document.getElementById('rejectModal')).show();
        });
    });

    // Update Status
    document.querySelectorAll('.update-status').forEach(btn => {
        btn.addEventListener('click', async function() {
            const orderId = this.dataset.id;
            const newStatus = this.dataset.status;

            try {
                const response = await fetch(`/restaurant/orders/${orderId}/update-status`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ status: newStatus })
                });
                const data = await response.json();

                if (data.success) {
                    showToast('Status updated successfully!', 'success');
                    location.reload();
                } else {
                    showToast(data.message || 'Failed to update status', 'error');
                }
            } catch (error) {
                showToast('Error updating status', 'error');
            }
        });
    });

    function showToast(message, type) {
        const toastContainer = document.createElement('div');
        toastContainer.className = `position-fixed bottom-0 end-0 p-3`;
        toastContainer.style.zIndex = '1100';

        const bgColor = type === 'success' ? 'bg-success' : (type === 'error' ? 'bg-danger' : 'bg-warning');
        toastContainer.innerHTML = `
            <div class="toast align-items-center text-white ${bgColor} border-0" role="alert">
                <div class="d-flex">
                    <div class="toast-body">${message}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        `;
        document.body.appendChild(toastContainer);
        const toast = new bootstrap.Toast(toastContainer.querySelector('.toast'), { delay: 3000 });
        toast.show();
        setTimeout(() => toastContainer.remove(), 3000);
    }
</script>
@endsection
