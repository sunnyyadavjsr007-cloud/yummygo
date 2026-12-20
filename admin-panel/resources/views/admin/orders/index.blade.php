@extends('layouts.admin')

@php $currencySymbol = App\Models\AppSetting::getValue('currency_symbol', '₹'); @endphp

@section('title', 'Orders')
@section('header', 'Order Management')

@section('content')
<div class="ff-page-shell">
    <section class="ff-page-hero">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 w-100">
            <div class="ff-hero-kicker">
                <i class="fas fa-bag-shopping"></i>
                Order Operations
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#exportModal">
                    <i class="fas fa-file-export me-1"></i> Export
                </button>
                <a href="{{ route('admin.orders.statistics') }}" class="btn btn-primary">
                    <i class="fas fa-chart-line me-1"></i> Analytics
                </a>
            </div>
        </div>
    </section>

    <section class="ff-stat-grid">
        <div class="ff-stat-tile" style="--tile-color:#f59e0b;">
            <div class="ff-stat-icon"><i class="fas fa-clock"></i></div>
            <div class="ff-stat-label">Pending Orders</div>
            <div class="ff-stat-value">{{ number_format($statusCounts['pending'] ?? 0) }}</div>
        </div>
        <div class="ff-stat-tile" style="--tile-color:#3b82f6;">
            <div class="ff-stat-icon"><i class="fas fa-spinner"></i></div>
            <div class="ff-stat-label">Processing</div>
            <div class="ff-stat-value">{{ number_format(($statusCounts['confirmed'] ?? 0) + ($statusCounts['preparing'] ?? 0)) }}</div>
        </div>
        <div class="ff-stat-tile" style="--tile-color:#10b981;">
            <div class="ff-stat-icon"><i class="fas fa-circle-check"></i></div>
            <div class="ff-stat-label">Delivered</div>
            <div class="ff-stat-value">{{ number_format($statusCounts['delivered'] ?? 0) }}</div>
        </div>
        <div class="ff-stat-tile" style="--tile-color:#ef4444;">
            <div class="ff-stat-icon"><i class="fas fa-circle-xmark"></i></div>
            <div class="ff-stat-label">Cancelled</div>
            <div class="ff-stat-value">{{ number_format($statusCounts['cancelled'] ?? 0) }}</div>
        </div>
    </section>

    <section class="ff-card ff-filter-card">
        <form method="GET" action="{{ route('admin.orders.index') }}" id="filterForm" class="row g-3 align-items-end">
            <div class="col-xl-3 col-md-6">
                <label class="form-label fw-bold">Search</label>
                <input type="text" name="search" class="form-control" placeholder="Order #, customer or phone..." value="{{ request('search') }}">
            </div>
            <div class="col-xl-3 col-md-6">
                <label class="form-label fw-bold">Store</label>
                <select name="restaurant_id" class="form-select">
                    <option value="">All Stores</option>
                    @foreach($restaurants as $restaurant)
                        <option value="{{ $restaurant->id }}" {{ request('restaurant_id') == $restaurant->id ? 'selected' : '' }}>
                            {{ $restaurant->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-xl-3 col-md-6">
                <label class="form-label fw-bold">Status</label>
                <select name="status" class="form-select">
                    <option value="all">All Status</option>
                    @foreach(['pending', 'confirmed', 'preparing', 'ready_for_pickup', 'delivered', 'cancelled'] as $status)
                        <option value="{{ $status }}" {{ request('status') == $status ? 'selected' : '' }}>
                            {{ ucfirst(str_replace('_', ' ', $status)) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-xl-3 col-md-6">
                <label class="form-label fw-bold">Service</label>
                <select name="service_type" class="form-select">
                    <option value="all">All Services</option>
                    <option value="food" {{ request('service_type') === 'food' ? 'selected' : '' }}>Food</option>
                    <option value="grocery" {{ request('service_type') === 'grocery' ? 'selected' : '' }}>Hyperdash</option>
                    <option value="parcel" {{ request('service_type') === 'parcel' ? 'selected' : '' }}>Parcel</option>
                </select>
            </div>
            <div class="col-xl-3 col-md-6">
                <label class="form-label fw-bold">From Date</label>
                <input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}">
            </div>
            <div class="col-xl-3 col-md-6">
                <label class="form-label fw-bold">To Date</label>
                <input type="date" name="date_to" class="form-control" value="{{ request('date_to') }}">
            </div>
            <div class="col-xl-6 col-md-12 d-flex justify-content-end align-items-end gap-2">
                <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary px-3">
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
                <div class="ff-card-subtitle">Select orders for bulk updates or open each order for full operational details.</div>
            </div>
            <button class="btn btn-outline-primary rounded-pill fw-bold" id="bulkStatusBtn" onclick="showBulkStatusModal()" disabled>
                <i class="fas fa-edit me-2"></i> Bulk Update
                <span id="selectedCount" class="badge bg-primary ms-2">0</span>
            </button>
        </div>
        <div class="table-responsive">
            <table class="table ff-table oq-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" class="form-check-input" id="selectAll"></th>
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
                            $stage = \App\Support\OrderQueue::stage($status);
                            $age = \App\Support\OrderQueue::age($order);
                            $paymentStatus = $order->payment_status ?? 'pending';
                            $paid = in_array($paymentStatus, ['success', 'paid', 'completed']);
                            $serviceType = $order->service_type ?? 'food';
                            $where = $serviceType === 'parcel' ? ($order->parcelOrder?->package_type ?? 'Parcel') : ($order->restaurant->name ?? 'Store unavailable');
                        @endphp
                        <tr class="{{ $age['late'] ? 'oq-late' : '' }}">
                            <td><input type="checkbox" class="form-check-input order-checkbox" value="{{ $order->id }}" data-status="{{ $status }}"></td>
                            <td>
                                <div class="oq-id">#{{ $order->order_number ?? $order->id }}</div>
                                <div class="oq-meta">
                                    @if($serviceType !== 'parcel')<span class="live-dot {{ ($order->restaurant->is_open ?? false) ? 'is-open' : 'is-closed' }}" title="{{ ($order->restaurant->is_open ?? false) ? 'Store open' : 'Store closed' }}"></span>@endif{{ $where }} · {{ ucfirst($serviceType) }}
                                </div>
                            </td>
                            <td>
                                <div>{{ $order->customer_name ?? 'N/A' }}</div>
                                @if($order->customer_phone)<div class="oq-meta">{{ $order->customer_phone }}</div>@endif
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
                            <td class="text-end oq-amount">{{ $currencySymbol }}{{ number_format($order->total, App\Models\AppSetting::currencyDecimals()) }}</td>
                            <td>
                                <span class="oq-pay {{ $paid ? 'is-paid' : ($paymentStatus === 'pending' ? 'is-due' : 'is-bad') }}">{{ ucfirst(str_replace('_', ' ', $paymentStatus)) }}</span>
                                @if(($order->payout_status ?? '') === 'Payout Released')<div class="oq-meta">Payout released</div>@endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-end gap-2">
                                    <a href="{{ route('admin.orders.show', $order->id) }}" class="ff-action-btn" title="View details"><i class="fas fa-eye"></i></a>
                                    <a href="{{ route('admin.orders.invoice', $order->id) }}" class="ff-action-btn" title="Download invoice"><i class="fas fa-download"></i></a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="ff-empty-state">
                                    <h5>No orders match these filters</h5>
                                    <p class="mb-0">Clear a filter or widen the date range.</p>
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

<div class="modal fade" id="bulkStatusModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <div class="modal-header border-0" style="background: linear-gradient(135deg, #111827, #f97316);">
                <h5 class="modal-title text-white fw-bold">
                    <i class="fas fa-edit me-2"></i> Bulk Update Status
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="bulkOrderIds">
                <div class="alert alert-info rounded-4 border-0">
                    You have selected <strong id="selectedOrdersCount">0</strong> order(s).
                </div>
                <label class="form-label fw-bold">Select New Status</label>
                <select id="bulkStatus" class="form-select form-select-lg">
                    <option value="">Select an available action</option>
                </select>
                <div class="form-text mt-2">
                    Cancelled paid orders may trigger refund processing according to your backend rules.
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary px-4" id="bulkUpdateConfirmBtn" onclick="bulkUpdateStatus()">
                    <i class="fas fa-save me-2"></i> Update Orders
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="exportModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4">
            <div class="modal-header border-0" style="background: linear-gradient(135deg, #111827, #f97316);">
                <h5 class="modal-title text-white fw-bold">
                    <i class="fas fa-download me-2"></i> Export Orders
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="GET" action="{{ route('admin.orders.export') }}">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label fw-bold">From Date</label>
                            <input type="date" name="date_from" class="form-control">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold">To Date</label>
                            <input type="date" name="date_to" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold">Filter by Status</label>
                            <select name="status" class="form-select">
                                <option value="all">All Orders</option>
                                <option value="pending">Pending</option>
                                <option value="confirmed">Confirmed</option>
                                <option value="preparing">Preparing</option>
                                <option value="delivered">Delivered</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="fas fa-download me-2"></i> Export Excel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="spinner-overlay" id="loadingSpinner" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,.72); z-index:9999; align-items:center; justify-content:center;">
    <div class="text-center text-white">
        <div class="spinner-border" style="width: 3rem; height: 3rem;" role="status"></div>
        <p class="mt-3 mb-0">Updating orders...</p>
    </div>
</div>

<script>
    let selectedOrders = [];

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.order-checkbox').forEach(cb => {
            cb.addEventListener('change', updateSelectedOrders);
        });

        const selectAllCheckbox = document.getElementById('selectAll');
        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                document.querySelectorAll('.order-checkbox').forEach(cb => cb.checked = this.checked);
                updateSelectedOrders();
            });
        }

        if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
            [].slice.call(document.querySelectorAll('[title]')).map(el => new bootstrap.Tooltip(el));
        }
    });

    function updateSelectedOrders() {
        selectedOrders = Array.from(document.querySelectorAll('.order-checkbox:checked')).map(cb => cb.value);

        const bulkBtn = document.getElementById('bulkStatusBtn');
        const selectedCountSpan = document.getElementById('selectedCount');

        if (bulkBtn) bulkBtn.disabled = selectedOrders.length === 0;
        if (selectedCountSpan) selectedCountSpan.textContent = selectedOrders.length;

        const selectAllCheckbox = document.getElementById('selectAll');
        const allCheckboxes = document.querySelectorAll('.order-checkbox');

        if (selectAllCheckbox && allCheckboxes.length > 0) {
            const allChecked = Array.from(allCheckboxes).every(cb => cb.checked);
            const someChecked = Array.from(allCheckboxes).some(cb => cb.checked);
            selectAllCheckbox.checked = allChecked;
            selectAllCheckbox.indeterminate = !allChecked && someChecked;
        }
    }

    function showBulkStatusModal() {
        if (selectedOrders.length === 0) {
            showToastMessage('Please select at least one order', 'warning');
            return;
        }

        document.getElementById('bulkOrderIds').value = JSON.stringify(selectedOrders);
        document.getElementById('selectedOrdersCount').textContent = selectedOrders.length;

        const labels = { confirmed: 'Accept orders', preparing: 'Start preparing', ready_for_pickup: 'Mark ready for pickup', cancelled: 'Cancel orders' };
        const transitions = {
            pending: ['confirmed', 'cancelled'],
            confirmed: ['preparing', 'cancelled'],
            accepted: ['preparing', 'cancelled'],
            preparing: ['ready_for_pickup', 'cancelled'],
            ready: ['cancelled'],
            ready_for_pickup: ['cancelled'],
        };
        const statuses = Array.from(document.querySelectorAll('.order-checkbox:checked')).map((checkbox) => checkbox.dataset.status || 'pending');
        // every move at least one selected order can make; the server skips the rest and says which
        const counts = {};
        statuses.forEach((status) => (transitions[status] || []).forEach((move) => { counts[move] = (counts[move] || 0) + 1; }));
        const available = Object.keys(counts);
        const statusSelect = document.getElementById('bulkStatus');
        statusSelect.replaceChildren(new Option('Choose an action', ''));
        available.forEach((move) => statusSelect.add(new Option(labels[move] + ' (' + counts[move] + ' of ' + statuses.length + ' orders)', move)));
        document.getElementById('bulkUpdateConfirmBtn').disabled = available.length === 0;
        document.querySelector('#bulkStatusModal .form-text').textContent = available.length
            ? 'Orders that cannot make the chosen move are left as they are, and listed afterwards. Cancelling a paid order starts its refund.'
            : 'None of the selected orders can be moved from here (delivered, cancelled or already on the way). Open the order to update it.';

        const modalElement = document.getElementById('bulkStatusModal');
        if (modalElement && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(modalElement).show();
        }
    }

    function bulkUpdateStatus() {
        const bulkOrderIdsInput = document.getElementById('bulkOrderIds');
        const statusSelect = document.getElementById('bulkStatus');
        if (!statusSelect.value) {
            showToastMessage('Select an available order action', 'warning');
            return;
        }

        let orderIds;
        try {
            orderIds = JSON.parse(bulkOrderIdsInput.value);
        } catch (e) {
            showToastMessage('Invalid order data', 'error');
            return;
        }

        const spinner = document.getElementById('loadingSpinner');
        if (spinner) spinner.style.display = 'flex';

        const updateBtn = document.getElementById('bulkUpdateConfirmBtn');
        const originalBtnHtml = updateBtn ? updateBtn.innerHTML : '';
        if (updateBtn) {
            updateBtn.disabled = true;
            updateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Updating...';
        }

        fetch('{{ route("admin.orders.bulk-status") }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                order_ids: orderIds,
                status: statusSelect.value
            })
        })
        .then(async response => {
            const data = await response.json();
            if (!response.ok && !data.message) data.message = 'The selected orders could not be updated.';
            return data;
        })
        .then(data => {
            if (spinner) spinner.style.display = 'none';
            if (updateBtn) {
                updateBtn.disabled = false;
                updateBtn.innerHTML = originalBtnHtml;
            }

            if (data.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('bulkStatusModal'));
                if (modal) modal.hide();
                showToastMessage(data.message || 'Orders updated successfully!', 'success');
                setTimeout(() => location.reload(), 1200);
            } else {
                showToastMessage(data.message || 'Failed to update orders', 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            if (spinner) spinner.style.display = 'none';
            if (updateBtn) {
                updateBtn.disabled = false;
                updateBtn.innerHTML = originalBtnHtml;
            }
            showToastMessage('Network error occurred while updating orders', 'error');
        });
    }
</script>
@endsection
