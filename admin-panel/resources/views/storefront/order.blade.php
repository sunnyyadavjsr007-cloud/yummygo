{{-- resources/views/storefront/order.blade.php --}}
@extends('storefront.layout')

@section('title', trans_key('storefront.pageTitles.trackOrder', ['order' => $order->order_number]).' - '.config('app.name', 'FreshMart'))

@push('styles')
<style>
.fm-order-page {
    padding: 12px 0 20px;
}

.fm-order-hero {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: var(--fm-shadow);
}

.fm-order-hero-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 8px;
}

.fm-order-hero-top h1 {
    font-size: 20px;
    font-weight: 800;
    margin: 0;
    color: var(--fm-text);
}

.fm-order-hero-top span {
    font-size: 12px;
    color: var(--fm-text-secondary);
    display: block;
}

.fm-order-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 14px;
    border-radius: var(--fm-radius-full);
    background: var(--fm-bg);
    color: var(--fm-text-secondary);
    font-size: 12px;
    font-weight: 600;
}

.fm-order-status-badge--placed { background: #e0f2fe; color: #0369a1; }
.fm-order-status-badge--confirmed { background: #dbeafe; color: #1d4ed8; }
.fm-order-status-badge--preparing { background: #fef3c7; color: #b45309; }
.fm-order-status-badge--out_for_delivery { background: #ede9fe; color: #6d28d9; }
.fm-order-status-badge--delivered { background: #d1fae5; color: #065f46; }
.fm-order-status-badge--completed { background: #d1fae5; color: #065f46; }
.fm-order-status-badge--cancelled { background: #fee2e2; color: #991b1b; }
.fm-order-status-badge--canceled { background: #fee2e2; color: #991b1b; }
.fm-order-status-badge--refunded { background: #fce7f3; color: #831843; }
.fm-order-status-badge--prescription_pending { background: #fef3c7; color: #b45309; }
.fm-order-status-badge--payment_pending { background: #fef3c7; color: #b45309; }
.fm-order-status-badge--pending { background: #fef3c7; color: #b45309; }
.fm-order-status-badge--accepted { background: #dbeafe; color: #1d4ed8; }
.fm-order-status-badge--picked_up { background: #ede9fe; color: #6d28d9; }
.fm-order-status-badge--failed { background: #fee2e2; color: #991b1b; }

.fm-order-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    margin-top: 8px;
    font-size: 13px;
    color: var(--fm-text-secondary);
}

.fm-order-meta strong {
    color: var(--fm-text);
}

.fm-order-actions {
    display: flex;
    gap: 8px;
    margin-top: 12px;
    flex-wrap: wrap;
}

.fm-order-actions a,
.fm-order-actions button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 20px;
    border-radius: var(--fm-radius-full);
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    border: none;
    cursor: pointer;
    font-family: inherit;
    transition: all var(--fm-transition);
}

.fm-order-actions .fm-btn-primary {
    background: var(--fm-primary);
    color: white;
}

.fm-order-actions .fm-btn-primary:hover {
    background: var(--fm-primary-dark);
}

.fm-order-actions .fm-btn-outline {
    background: transparent;
    color: var(--fm-text-secondary);
    border: 1px solid var(--fm-border);
}

.fm-order-actions .fm-btn-outline:hover {
    background: var(--fm-bg);
    border-color: var(--fm-text-secondary);
}

.fm-order-actions .fm-btn-danger {
    background: #fee2e2;
    color: #991b1b;
}

.fm-order-actions .fm-btn-danger:hover {
    background: #fecaca;
}

/* Order Panel */
.fm-order-panel {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 16px;
    margin-bottom: 12px;
    box-shadow: var(--fm-shadow);
}

.fm-order-panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}

.fm-order-panel-header h2 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.fm-order-panel-header p {
    font-size: 12px;
    color: var(--fm-text-secondary);
    margin: 0;
}

/* Items List */
.fm-order-item {
    display: flex;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--fm-border);
}

.fm-order-item:last-child {
    border-bottom: none;
}

.fm-order-item-image {
    width: 52px;
    height: 52px;
    border-radius: var(--fm-radius-sm);
    background: var(--fm-bg);
    flex-shrink: 0;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    color: var(--fm-text-light);
}

.fm-order-item-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.fm-order-item-info {
    flex: 1;
    min-width: 0;
}

.fm-order-item-info h3 {
    font-size: 14px;
    font-weight: 600;
    margin: 0 0 2px;
}

.fm-order-item-info p {
    font-size: 12px;
    color: var(--fm-text-secondary);
    margin: 0 0 2px;
}

.fm-order-item-info strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--fm-text);
}

.fm-order-item-verified {
    font-size: 10px;
    font-weight: 600;
    color: var(--fm-primary);
    background: var(--fm-primary-light);
    padding: 1px 8px;
    border-radius: var(--fm-radius-full);
    display: inline-block;
}

/* Bill Summary */
.fm-bill-summary dl {
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.fm-bill-summary dl > div {
    display: flex;
    justify-content: space-between;
    padding: 4px 0;
    font-size: 14px;
}

.fm-bill-summary dl > div dt {
    color: var(--fm-text-secondary);
    font-weight: 400;
}

.fm-bill-summary dl > div dd {
    font-weight: 600;
    margin: 0;
}

.fm-bill-summary dl .fm-total {
    border-top: 2px solid var(--fm-border);
    padding-top: 8px;
    margin-top: 4px;
}

.fm-bill-summary dl .fm-total dt,
.fm-bill-summary dl .fm-total dd {
    font-weight: 800;
    font-size: 16px;
    color: var(--fm-text);
}

/* Store-wise status */
.fm-store-order {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--fm-border);
}

.fm-store-order:last-child {
    border-bottom: none;
}

.fm-store-order-badge {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: var(--fm-primary-light);
    color: var(--fm-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 12px;
    flex-shrink: 0;
}

.fm-store-order-info {
    flex: 1;
}

.fm-store-order-info h3 {
    font-size: 14px;
    font-weight: 600;
    margin: 0;
}

.fm-store-order-info p {
    font-size: 12px;
    color: var(--fm-text-secondary);
    margin: 0;
}

.fm-store-order-info small {
    font-size: 11px;
    color: var(--fm-text-light);
}

/* Chat */
.fm-chat-message {
    display: flex;
    gap: 10px;
    padding: 8px 0;
    border-bottom: 1px solid var(--fm-border);
}

.fm-chat-message:last-child {
    border-bottom: none;
}

.fm-chat-avatar {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: var(--fm-primary-light);
    color: var(--fm-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 12px;
    flex-shrink: 0;
}

.fm-chat-message-info h3 {
    font-size: 13px;
    font-weight: 600;
    margin: 0 0 2px;
}

.fm-chat-message-info p {
    font-size: 13px;
    color: var(--fm-text-secondary);
    margin: 0;
}

.fm-chat-form {
    margin-top: 12px;
}

.fm-chat-form textarea {
    width: 100%;
    padding: 10px 14px;
    border: 1px solid var(--fm-border);
    border-radius: var(--fm-radius-sm);
    font-family: inherit;
    font-size: 13px;
    resize: vertical;
    min-height: 60px;
    transition: border-color var(--fm-transition);
}

.fm-chat-form textarea:focus {
    outline: none;
    border-color: var(--fm-primary);
}

.fm-chat-form button {
    margin-top: 8px;
    padding: 8px 24px;
    border: none;
    border-radius: var(--fm-radius-full);
    background: var(--fm-primary);
    color: white;
    font-weight: 600;
    cursor: pointer;
    transition: background var(--fm-transition);
}

.fm-chat-form button:hover {
    background: var(--fm-primary-dark);
}

/* Prescription */
.fm-prescription-item {
    display: flex;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--fm-border);
}

.fm-prescription-item:last-child {
    border-bottom: none;
}

.fm-prescription-icon {
    width: 40px;
    height: 40px;
    border-radius: var(--fm-radius-sm);
    background: #fee2e2;
    color: #991b1b;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 14px;
    flex-shrink: 0;
}

.fm-prescription-info h3 {
    font-size: 14px;
    font-weight: 600;
    margin: 0;
}

.fm-prescription-info p {
    font-size: 12px;
    color: var(--fm-text-secondary);
    margin: 0;
}

.fm-prescription-info small {
    font-size: 11px;
    color: var(--fm-text-light);
}

.fm-prescription-upload {
    display: grid;
    gap: 10px;
}

.fm-prescription-upload label {
    display: block;
}

.fm-prescription-upload label span {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-text-secondary);
    margin-bottom: 4px;
}

.fm-prescription-upload input[type="file"],
.fm-prescription-upload textarea {
    width: 100%;
    padding: 10px 14px;
    border: 1px solid var(--fm-border);
    border-radius: var(--fm-radius-sm);
    font-family: inherit;
    font-size: 13px;
}

.fm-prescription-upload input[type="file"]:focus,
.fm-prescription-upload textarea:focus {
    outline: none;
    border-color: var(--fm-primary);
}

.fm-prescription-upload button {
    padding: 10px 24px;
    border: none;
    border-radius: var(--fm-radius-full);
    background: var(--fm-primary);
    color: white;
    font-weight: 600;
    cursor: pointer;
    transition: background var(--fm-transition);
}

.fm-prescription-upload button:hover {
    background: var(--fm-primary-dark);
}

/* Quantity Approval */
.fm-approval-summary {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 8px;
    margin: 12px 0;
}

.fm-approval-summary div {
    padding: 12px;
    border-radius: var(--fm-radius-sm);
    background: var(--fm-bg);
    text-align: center;
}

.fm-approval-summary div strong {
    display: block;
    font-size: 16px;
    color: var(--fm-text);
}

.fm-approval-summary div span {
    font-size: 11px;
    color: var(--fm-text-secondary);
}

.fm-approval-actions {
    display: flex;
    gap: 10px;
    margin-top: 12px;
}

.fm-approval-actions button {
    padding: 10px 24px;
    border: none;
    border-radius: var(--fm-radius-full);
    font-weight: 600;
    cursor: pointer;
    transition: all var(--fm-transition);
}

.fm-approval-actions .fm-approve {
    background: var(--fm-primary);
    color: white;
}

.fm-approval-actions .fm-approve:hover {
    background: var(--fm-primary-dark);
}

.fm-approval-actions .fm-reject {
    background: #fee2e2;
    color: #991b1b;
}

.fm-approval-actions .fm-reject:hover {
    background: #fecaca;
}

/* Two column layout for desktop */
@media (min-width: 768px) {
    .fm-order-grid {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 12px;
    }
}

@media (max-width: 480px) {
    .fm-order-hero-top {
        flex-direction: column;
    }
    .fm-approval-summary {
        grid-template-columns: 1fr;
    }
    .fm-order-actions {
        flex-direction: column;
        width: 100%;
    }
    .fm-order-actions a,
    .fm-order-actions button {
        width: 100%;
        justify-content: center;
    }
}
</style>
@endpush

@section('content')
<div class="fm-order-page">
    <div class="fm-container">
        {{-- Order Header --}}
        <div class="fm-order-hero">
            <div class="fm-order-hero-top">
                <div>
                    <span>Order details</span>
                    <h1>#{{ $order->order_number }}</h1>
                    <div class="fm-order-meta">
                        <span>{{ $order->store?->name ?? trans_key('storefront.fallbacks.yourOrder') }}</span>
                        <span>•</span>
                        <span>{{ optional($order->placed_at ?? $order->created_at)->format('d M Y, h:i A') }}</span>
                    </div>
                </div>
                <div>
                    <span class="fm-order-status-badge fm-order-status-badge--{{ $order->status }}">
                        {{ \Illuminate\Support\Str::headline($order->status) }}
                    </span>
                </div>
            </div>
            <div class="fm-order-actions">
                @php
                    $closedStatuses = ['delivered', 'completed', 'cancelled', 'canceled', 'refunded'];
                    $canTrack = ! in_array($order->status, $closedStatuses, true);
                @endphp
                @if($canTrack)
                    <a href="{{ route('storefront.orders.tracking', $order) }}" class="fm-btn-primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        Track order
                    </a>
                @endif
                <a href="{{ route('storefront.orders.index') }}" class="fm-btn-outline">← Back to orders</a>
                @if(!$canTrack)
                    <a href="{{ route('storefront.home', $storefrontQuery ?? []) }}" class="fm-btn-primary">Shop again</a>
                @endif
            </div>
        </div>

        {{-- Flash Messages --}}
        @if(session('status'))
            <div class="fm-order-panel" style="border-left:3px solid var(--fm-primary);">
                <strong style="color:var(--fm-primary);">✓ {{ session('status') }}</strong>
            </div>
        @endif

        @if($errors->any())
            <div class="fm-order-panel" style="border-left:3px solid #ef4444;">
                <strong style="color:#991b1b;">Please review:</strong>
                <ul style="margin:4px 0 0;padding-left:20px;font-size:13px;color:#991b1b;">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Takeaway Closing Warning --}}
        @if($order->is_takeaway && $order->store_closes_at && in_array($order->status, ['payment_pending','prescription_pending','placed','accepted'], true))
            <div class="fm-order-panel" style="border-left:3px solid #f59e0b;">
                <strong style="color:#b45309;">Pickup store closes at {{ $order->store_closes_at->format('D, j M g:i A') }}</strong>
                <p style="font-size:13px;color:var(--fm-text-secondary);margin:4px 0 8px;">Please collect before closing, or reschedule this order.</p>
                <form method="POST" action="{{ route('storefront.orders.reschedule', $order) }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    @csrf @method('PATCH')
                    <input type="datetime-local" name="scheduled_for" min="{{ now()->format('Y-m-d\TH:i') }}" max="{{ now()->addDays(7)->format('Y-m-d\TH:i') }}" required style="padding:8px 12px;border:1px solid var(--fm-border);border-radius:var(--fm-radius-sm);font-family:inherit;">
                    <button type="submit" class="fm-btn-primary" style="padding:8px 20px;">Reschedule</button>
                </form>
            </div>
        @endif

        {{-- Quantity Approval --}}
        @php
            $pendingApproval = $order->orderStores
                ->map(fn ($storeOrder) => data_get($storeOrder->meta, 'quantity_verification'))
                ->first(fn ($approval) => data_get($approval, 'customer_approval_status') === 'pending');
            $money = fn ($value) => \App\Support\StorefrontPresenter::money($value);
        @endphp

        @if($pendingApproval)
            <div class="fm-order-panel" style="border-left:3px solid #f59e0b;">
                <div class="fm-order-panel-header">
                    <div>
                        <h2>Quantity changes need approval</h2>
                        <p style="font-size:13px;color:var(--fm-text-secondary);">Review the revised quantities from the seller.</p>
                    </div>
                </div>
                <div class="fm-approval-summary">
                    <div>
                        <strong>{{ $money(data_get($pendingApproval, 'original_total', 0)) }}</strong>
                        <span>Original total</span>
                    </div>
                    <div>
                        <strong>{{ $money(data_get($pendingApproval, 'revised_total', 0)) }}</strong>
                        <span>Revised total</span>
                    </div>
                    <div>
                        <strong>{{ $money(data_get($pendingApproval, 'refund_amount', 0)) }}</strong>
                        <span>Refund amount</span>
                    </div>
                </div>
                <div class="fm-approval-actions">
                    <form method="POST" action="{{ route('storefront.orders.quantity-changes.accept', $order) }}">
                        @csrf
                        <button type="submit" class="fm-approve">Accept changes</button>
                    </form>
                    <form method="POST" action="{{ route('storefront.orders.quantity-changes.cancel', $order) }}">
                        @csrf
                        <button type="submit" class="fm-reject">Cancel order</button>
                    </form>
                </div>
            </div>
        @endif

        {{-- Prescription --}}
        @php
            $requiresPrescription = $order->status === 'prescription_pending' || $order->prescriptions->isNotEmpty();
        @endphp

        @if($requiresPrescription)
            <div class="fm-order-panel">
                <div class="fm-order-panel-header">
                    <div>
                        <h2>Prescription</h2>
                        <p>{{ $order->prescriptions->count() }} uploaded</p>
                    </div>
                </div>
                @if($order->prescriptions->isNotEmpty())
                    @foreach($order->prescriptions as $prescription)
                        <div class="fm-prescription-item">
                            <div class="fm-prescription-icon">
                                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($prescription->original_name ?: 'RX', 0, 1)) }}
                            </div>
                            <div class="fm-prescription-info">
                                <h3>{{ $prescription->original_name ?: 'Prescription' }}</h3>
                                <p>{{ \Illuminate\Support\Str::headline($prescription->status) }}</p>
                                @if($prescription->notes)
                                    <small>{{ $prescription->notes }}</small>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @endif
                @if($order->status === 'prescription_pending')
                    <form method="POST" action="{{ route('storefront.orders.prescriptions.store', $order) }}" enctype="multipart/form-data" class="fm-prescription-upload" style="margin-top:12px;">
                        @csrf
                        <label>
                            <span>Prescription file</span>
                            <input type="file" name="prescription" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                        </label>
                        <label>
                            <span>Notes</span>
                            <textarea name="notes" rows="3" placeholder="Add pharmacy notes if needed"></textarea>
                        </label>
                        <button type="submit">Upload prescription</button>
                    </form>
                @endif
            </div>
        @endif

        {{-- Two Column Layout --}}
        <div class="fm-order-grid">
            {{-- Items --}}
            <div class="fm-order-panel">
                <div class="fm-order-panel-header">
                    <div>
                        <h2>Items</h2>
                        <p>{{ $displayItems->count() }} ordered items</p>
                    </div>
                </div>
                @foreach($displayItems as $item)
                    @php
                        $image = $item->product ? \App\Support\StorefrontPresenter::productImage($item->product) : null;
                        $verification = data_get($item->meta, 'quantity_verification');
                        $displayQuantity = data_get($verification, 'available_quantity', $item->quantity);
                    @endphp
                    <div class="fm-order-item">
                        <div class="fm-order-item-image">
                            @if($image)
                                <img src="{{ $image }}" alt="{{ $item->product?->name }}">
                            @else
                                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($item->product?->name ?? 'I', 0, 1)) }}
                            @endif
                        </div>
                        <div class="fm-order-item-info">
                            <h3>{{ $item->product?->name ?? $item->product_name ?? trans_key('storefront.fallbacks.item') }}</h3>
                            <p>Qty {{ rtrim(rtrim(number_format((float) $displayQuantity, 2), '0'), '.') }}
                                @if($verification)
                                    <span class="fm-order-item-verified">Verified</span>
                                @endif
                            </p>
                            <strong>{{ $money($item->line_total) }}</strong>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Bill Summary --}}
            <div class="fm-order-panel fm-bill-summary">
                <div class="fm-order-panel-header">
                    <div>
                        <h2>Bill summary</h2>
                        <p>{{ \Illuminate\Support\Str::headline($order->payment_status ?? 'payment') }}</p>
                    </div>
                </div>
                <dl>
                    <div><dt>Subtotal</dt><dd>{{ $money($order->subtotal) }}</dd></div>
                    @if((float) $order->discount_total > 0)
                        <div><dt>Discount</dt><dd>-{{ $money($order->discount_total) }}</dd></div>
                    @endif
                    @if((float) $order->delivery_fee > 0)
                        <div><dt>Delivery</dt><dd>{{ $money($order->delivery_fee) }}</dd></div>
                    @endif
                    @if((float) $order->tax_total > 0)
                        <div><dt>Tax</dt><dd>{{ $money($order->tax_total) }}</dd></div>
                    @endif
                    @if((float) $order->wallet_amount > 0)
                        <div><dt>Wallet used</dt><dd>-{{ $money($order->wallet_amount) }}</dd></div>
                    @endif
                    <div class="fm-total"><dt>Total</dt><dd>{{ $money($order->grand_total) }}</dd></div>
                </dl>
                @if($order->delivery_otp && $canTrack)
                    <div style="margin-top:12px;padding:12px;background:var(--fm-primary-light);border-radius:var(--fm-radius-sm);text-align:center;">
                        <strong style="color:var(--fm-primary);">Delivery OTP</strong>
                        <p style="font-size:20px;font-weight:800;margin:0;color:var(--fm-text);">{{ $order->delivery_otp }}</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- Store-wise Status --}}
        @if($order->orderStores->isNotEmpty())
            <div class="fm-order-panel">
                <div class="fm-order-panel-header">
                    <div>
                        <h2>Store-wise status</h2>
                        <p>{{ $order->orderStores->count() }} sub-orders</p>
                    </div>
                </div>
                @foreach($order->orderStores as $storeOrder)
                    <div class="fm-store-order">
                        <div class="fm-store-order-badge">{{ $storeOrder->pickup_sequence ?: $loop->iteration }}</div>
                        <div class="fm-store-order-info">
                            <h3>{{ $storeOrder->store?->name ?? $storeOrder->sub_order_number }}</h3>
                            <p>{{ \Illuminate\Support\Str::headline($storeOrder->status) }} - {{ $money($storeOrder->subtotal) }}</p>
                            @if($storeOrder->rider?->user)
                                <small>Rider: {{ $storeOrder->rider->user->name }}</small>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Chat --}}
        @php
            $customerSellerChat = $orderChats->get('customer_seller');
            $customerDriverChat = $orderChats->get('customer_driver');
        @endphp
        <div class="fm-order-panel">
            <div class="fm-order-panel-header">
                <div>
                    <h2>Chat</h2>
                    <p>Same order channels as the app</p>
                </div>
            </div>
            <div style="display:grid;gap:16px;">
                @foreach(['customer_seller' => ['title' => 'Seller chat', 'ticket' => $customerSellerChat], 'customer_driver' => ['title' => 'Driver chat', 'ticket' => $customerDriverChat]] as $channel => $chat)
                    <div style="border:1px solid var(--fm-border);border-radius:var(--fm-radius-sm);padding:12px;">
                        <h3 style="font-size:14px;font-weight:600;margin:0 0 8px;">{{ $chat['title'] }}</h3>
                        @if($chat['ticket'])
                            @foreach($chat['ticket']->replies->take(-4) as $reply)
                                <div class="fm-chat-message">
                                    <div class="fm-chat-avatar">
                                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($reply->user?->name ?? 'U', 0, 1)) }}
                                    </div>
                                    <div class="fm-chat-message-info">
                                        <h3>{{ $reply->user?->name ?? trans_key('storefront.fallbacks.user') }}</h3>
                                        <p>{{ $reply->message }}</p>
                                    </div>
                                </div>
                            @endforeach
                        @endif
                        @if(!$canTrack)
                            <p style="font-size:13px;color:var(--fm-text-secondary);">Chat is closed after order completion.</p>
                        @elseif($channel === 'customer_driver' && !$order->deliveryBoy && !$order->orderStores->contains(fn ($storeOrder) => $storeOrder->rider))
                            <p style="font-size:13px;color:var(--fm-text-secondary);">Driver chat opens after assignment.</p>
                        @else
                            <form method="POST" action="{{ route('storefront.orders.chat.reply', $order) }}" class="fm-chat-form">
                                @csrf
                                <input type="hidden" name="channel" value="{{ $channel }}">
                                <textarea name="message" rows="3" placeholder="Type your message..." required></textarea>
                                <button type="submit">Send</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Review --}}
        <div class="fm-order-panel">
            <div class="fm-order-panel-header">
                <div>
                    <h2>Rate and review</h2>
                    <p>{{ $review ? 'Your review is saved' : 'Share your experience' }}</p>
                </div>
            </div>
            <form method="POST" action="{{ route('storefront.orders.review.store', $order) }}" style="display:grid;gap:10px;">
                @csrf
                <label>
                    <span style="display:block;font-size:12px;font-weight:600;color:var(--fm-text-secondary);margin-bottom:4px;">Rating</span>
                    <select name="rating" required style="width:100%;padding:10px 14px;border:1px solid var(--fm-border);border-radius:var(--fm-radius-sm);font-family:inherit;">
                        @for($rating = 5; $rating >= 1; $rating--)
                            <option value="{{ $rating }}" @selected((int) ($review?->rating ?? 5) === $rating)>{{ $rating }} stars</option>
                        @endfor
                    </select>
                </label>
                <label>
                    <span style="display:block;font-size:12px;font-weight:600;color:var(--fm-text-secondary);margin-bottom:4px;">Review</span>
                    <textarea name="comment" rows="3" style="width:100%;padding:10px 14px;border:1px solid var(--fm-border);border-radius:var(--fm-radius-sm);font-family:inherit;resize:vertical;">{{ old('comment', $review?->comment) }}</textarea>
                </label>
                <button type="submit" style="padding:10px 24px;border:none;border-radius:var(--fm-radius-full);background:var(--fm-primary);color:white;font-weight:600;cursor:pointer;transition:background var(--fm-transition);">
                    Submit review
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
