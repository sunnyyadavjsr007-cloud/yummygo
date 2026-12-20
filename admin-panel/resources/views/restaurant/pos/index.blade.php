@extends('layouts.restaurant')

@section('title', 'POS Terminal')
@section('subtitle', 'High-speed counter billing, synced inventory, and thermal receipts for ' . $restaurant->name . '.')

@php
    $currencySymbol = App\Models\AppSetting::getValue('currency_symbol', html_entity_decode('&#8377;', ENT_QUOTES, 'UTF-8'));
    $currencyDecimals = App\Models\AppSetting::currencyDecimals();
    $taxRate = (float) App\Models\TaxSetting::query()
        ->where('is_active', true)
        ->where(fn ($query) => $query->whereNull('calculation_type')->orWhere('calculation_type', 'percentage'))
        ->sum('rate');
    $productPayload = $products->map(fn ($product) => [
        'id' => $product->id,
        'name' => $product->name,
        'sku' => $product->sku,
        'category_id' => $product->category_id,
        'category' => $product->category?->name ?: 'General',
        'price' => (float) $product->final_price,
        'track_inventory' => (bool) $product->track_inventory,
        'stock_quantity' => (int) ($product->stock_quantity ?? 0),
        'image_url' => $product->image_url,
    ])->values();
@endphp

@section('content')
<style>
    :root {
        --pos-primary: var(--primary, #4f46e5);
        --pos-primary-hover: var(--primary-hover, #4338ca);
        --pos-success: #10b981;
        --pos-danger: #ef4444;
        --pos-card-bg: var(--surface-card, #ffffff);
        --pos-ground-bg: var(--surface-ground, #f8fafc);
        --pos-border: var(--border-light, #e2e8f0);
        --pos-text: var(--text-heading, #0f172a);
        --pos-text-muted: var(--text-muted, #64748b);
    }

    .pos-terminal-root {
        position: relative;
    }

    /* Top Command Bar */
    .pos-command-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 12px 18px;
        background: var(--pos-card-bg);
        border: 1px solid var(--pos-border);
        border-radius: 14px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.03);
        margin-bottom: 16px;
        flex-wrap: wrap;
    }

    .pos-store-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        background: rgba(16, 185, 129, 0.12);
        color: #059669;
        border: 1px solid rgba(16, 185, 129, 0.2);
    }
    .pos-store-status-pill.closed {
        background: rgba(239, 68, 68, 0.12);
        color: #dc2626;
        border-color: rgba(239, 68, 68, 0.2);
    }
    .pos-pulse-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: currentColor;
    }

    /* POS Two-Column Grid */
    .pos-shell {
        display: grid;
        grid-template-columns: minmax(0, 1.45fr) 420px;
        gap: 16px;
        align-items: start;
    }

    /* Catalog Section */
    .pos-catalog-panel {
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    .pos-search-card {
        background: var(--pos-card-bg);
        border: 1px solid var(--pos-border);
        border-radius: 14px;
        padding: 14px 16px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
    }

    .pos-search-input-group {
        position: relative;
        display: flex;
        align-items: center;
    }
    .pos-search-input-group i.search-icon {
        position: absolute;
        left: 14px;
        color: var(--pos-text-muted);
        font-size: 14px;
        pointer-events: none;
    }
    .pos-search-input {
        width: 100%;
        height: 42px;
        padding: 8px 40px 8px 40px;
        font-size: 13.5px;
        border: 1px solid var(--pos-border);
        border-radius: 10px;
        background: var(--pos-ground-bg);
        color: var(--pos-text);
        outline: none;
        transition: all 0.2s;
    }
    .pos-search-input:focus {
        background: var(--pos-card-bg);
        border-color: var(--pos-primary);
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
    }
    .pos-search-kbd {
        position: absolute;
        right: 12px;
        padding: 2px 6px;
        font-size: 10px;
        font-weight: 700;
        background: var(--pos-card-bg);
        border: 1px solid var(--pos-border);
        border-radius: 4px;
        color: var(--pos-text-muted);
        pointer-events: none;
    }

    /* Category Chips */
    .pos-category-scroll {
        display: flex;
        gap: 8px;
        overflow-x: auto;
        padding-top: 10px;
        padding-bottom: 2px;
        scrollbar-width: none;
    }
    .pos-category-scroll::-webkit-scrollbar { display: none; }
    .pos-cat-pill {
        border: 1px solid var(--pos-border);
        background: var(--pos-card-bg);
        border-radius: 999px;
        padding: 6px 14px;
        font-size: 12px;
        font-weight: 600;
        color: var(--pos-text);
        white-space: nowrap;
        cursor: pointer;
        transition: all 0.15s;
    }
    .pos-cat-pill:hover {
        border-color: var(--pos-primary);
        color: var(--pos-primary);
    }
    .pos-cat-pill.active {
        background: var(--pos-primary);
        color: #ffffff;
        border-color: var(--pos-primary);
        box-shadow: 0 2px 6px rgba(79, 70, 229, 0.25);
    }

    /* Product Grid */
    .pos-products-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
        gap: 12px;
        max-height: calc(100vh - 280px);
        overflow-y: auto;
        padding-right: 4px;
    }
    .pos-item-card {
        border: 1px solid var(--pos-border);
        border-radius: 12px;
        background: var(--pos-card-bg);
        padding: 12px;
        cursor: pointer;
        transition: all 0.15s cubic-bezier(0.4, 0, 0.2, 1);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        overflow: hidden;
        user-select: none;
    }
    .pos-item-card:hover {
        border-color: var(--pos-primary);
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0,0,0,0.06);
    }
    .pos-item-card:active {
        transform: scale(0.98);
    }
    .pos-item-card.is-disabled {
        opacity: 0.5;
        cursor: not-allowed;
        transform: none !important;
        box-shadow: none !important;
    }
    .pos-item-card .in-cart-badge {
        position: absolute;
        top: 8px;
        right: 8px;
        background: var(--pos-primary);
        color: #fff;
        border-radius: 999px;
        font-size: 10px;
        font-weight: 800;
        padding: 2px 7px;
        box-shadow: 0 2px 5px rgba(79,70,229,0.3);
        display: none;
    }
    .pos-item-card.has-cart-qty .in-cart-badge {
        display: inline-block;
    }
    .pos-item-thumb {
        width: 100%;
        height: 105px;
        border-radius: 8px;
        background: var(--pos-ground-bg);
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--pos-text-muted);
        font-size: 26px;
        font-weight: 800;
        margin-bottom: 8px;
    }
    .pos-item-thumb img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .pos-item-name {
        font-size: 13px;
        font-weight: 700;
        color: var(--pos-text);
        line-height: 1.25;
        margin-bottom: 2px;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .pos-item-meta {
        font-size: 11px;
        color: var(--pos-text-muted);
        margin-bottom: 6px;
    }
    .pos-item-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-top: auto;
    }
    .pos-item-price {
        font-size: 14px;
        font-weight: 800;
        color: var(--pos-text);
        font-variant-numeric: tabular-nums;
    }
    .pos-item-stock {
        font-size: 10px;
        font-weight: 700;
    }
    .pos-item-stock.in-stock { color: #059669; }
    .pos-item-stock.out-stock { color: #dc2626; }

    /* Billing / Checkout Station */
    .pos-cart-panel {
        position: sticky;
        top: 16px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .pos-billing-card {
        background: var(--pos-card-bg);
        border: 1px solid var(--pos-border);
        border-radius: 14px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.03);
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    .pos-billing-header {
        padding: 14px 18px;
        border-bottom: 1px solid var(--pos-border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: var(--pos-ground-bg);
    }
    .pos-billing-title {
        font-size: 14px;
        font-weight: 800;
        margin: 0;
        color: var(--pos-text);
    }

    /* Cart Items Container */
    .pos-cart-list {
        max-height: 250px;
        overflow-y: auto;
        padding: 8px 12px;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .pos-empty-cart {
        padding: 32px 16px;
        text-align: center;
        color: var(--pos-text-muted);
    }
    .pos-cart-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 8px 10px;
        border-radius: 10px;
        border: 1px solid var(--pos-border);
        background: var(--pos-card-bg);
        transition: background 0.15s;
    }
    .pos-cart-row:hover {
        background: var(--pos-ground-bg);
    }
    .pos-cart-row-title {
        font-size: 12.5px;
        font-weight: 700;
        color: var(--pos-text);
        line-height: 1.2;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .pos-cart-row-price {
        font-size: 11px;
        color: var(--pos-text-muted);
    }
    .pos-stepper {
        display: inline-flex;
        align-items: center;
        border: 1px solid var(--pos-border);
        border-radius: 8px;
        background: var(--pos-ground-bg);
        overflow: hidden;
    }
    .pos-stepper button {
        width: 26px;
        height: 26px;
        border: none;
        background: transparent;
        font-weight: 700;
        color: var(--pos-text);
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background 0.15s;
    }
    .pos-stepper button:hover {
        background: rgba(0,0,0,0.06);
    }
    .pos-stepper-qty {
        width: 28px;
        text-align: center;
        font-size: 12px;
        font-weight: 800;
        color: var(--pos-text);
    }
    .pos-cart-row-total {
        font-size: 13px;
        font-weight: 800;
        color: var(--pos-text);
        min-width: 60px;
        text-align: right;
        font-variant-numeric: tabular-nums;
    }

    /* Customer and Notes */
    .pos-customer-strip {
        padding: 10px 14px;
        border-top: 1px solid var(--pos-border);
        background: var(--pos-ground-bg);
    }

    /* Calculations Box */
    .pos-calc-box {
        padding: 12px 18px;
        border-top: 1px solid var(--pos-border);
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .pos-calc-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 12.5px;
        color: var(--pos-text-muted);
    }
    .pos-calc-row strong {
        color: var(--pos-text);
        font-variant-numeric: tabular-nums;
    }
    .pos-calc-row.grand-total {
        margin-top: 4px;
        padding-top: 8px;
        border-top: 1.5px dashed var(--pos-border);
        font-size: 16px;
        font-weight: 800;
        color: var(--pos-text);
    }
    .pos-calc-row.grand-total strong {
        font-size: 20px;
        color: var(--pos-primary);
    }

    /* Discount Quick Chips */
    .pos-discount-chips {
        display: flex;
        gap: 5px;
        margin-top: 4px;
    }
    .pos-discount-btn {
        padding: 2px 7px;
        font-size: 10px;
        font-weight: 700;
        border-radius: 6px;
        border: 1px solid var(--pos-border);
        background: var(--pos-card-bg);
        color: var(--pos-text);
        cursor: pointer;
    }
    .pos-discount-btn.active {
        background: var(--pos-primary);
        color: #fff;
        border-color: var(--pos-primary);
    }

    /* Payment Tender Section */
    .pos-payment-methods {
        padding: 12px 18px;
        border-top: 1px solid var(--pos-border);
        background: var(--pos-ground-bg);
    }
    .pos-methods-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 6px;
        margin-bottom: 10px;
    }
    .pos-method-radio {
        display: none;
    }
    .pos-method-label {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 8px 4px;
        border: 1.5px solid var(--pos-border);
        border-radius: 10px;
        background: var(--pos-card-bg);
        cursor: pointer;
        font-size: 11px;
        font-weight: 700;
        color: var(--pos-text);
        transition: all 0.15s;
        text-align: center;
        gap: 4px;
    }
    .pos-method-label i {
        font-size: 14px;
    }
    .pos-method-radio:checked + .pos-method-label {
        border-color: var(--pos-primary);
        background: rgba(79, 70, 229, 0.08);
        color: var(--pos-primary);
        box-shadow: 0 0 0 2px rgba(79, 70, 229, 0.15);
    }

    /* Quick Cash Tender Row */
    .pos-quick-tender {
        background: rgba(16, 185, 129, 0.06);
        border: 1px solid rgba(16, 185, 129, 0.2);
        border-radius: 10px;
        padding: 10px;
        margin-bottom: 8px;
    }
    .pos-cash-presets {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        margin-top: 6px;
    }
    .pos-cash-preset-btn {
        padding: 4px 8px;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 700;
        background: var(--pos-card-bg);
        border: 1px solid rgba(16, 185, 129, 0.3);
        color: #059669;
        cursor: pointer;
    }
    .pos-cash-preset-btn:hover {
        background: #059669;
        color: #fff;
    }
    .pos-change-due-box {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 6px;
        font-size: 12px;
        font-weight: 800;
        color: #059669;
    }

    /* Action Buttons */
    .pos-submit-btn {
        width: 100%;
        padding: 12px;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 800;
        background: linear-gradient(135deg, #10b981, #059669);
        border: none;
        color: #ffffff;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);
        transition: all 0.15s;
    }
    .pos-submit-btn:hover:not(:disabled) {
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(16, 185, 129, 0.35);
    }
    .pos-submit-btn:disabled {
        opacity: 0.55;
        cursor: not-allowed;
        box-shadow: none;
    }

    /* Thermal Receipt Modal */
    .thermal-receipt-paper {
        font-family: 'Courier New', Courier, monospace;
        background: #fff;
        color: #000;
        padding: 14px;
        border-radius: 6px;
        border: 1px dashed #cbd5e1;
        max-width: 320px;
        margin: 0 auto;
        font-size: 12px;
        line-height: 1.4;
    }
    .thermal-receipt-paper hr {
        border-top: 1px dashed #000;
        margin: 6px 0;
        opacity: 0.7;
    }

    /* Fullscreen Mode */
    body.pos-terminal-fullscreen {
        overflow: hidden;
    }
    body.pos-terminal-fullscreen .sidebar,
    body.pos-terminal-fullscreen .top-header,
    body.pos-terminal-fullscreen .sidebar-overlay {
        display: none !important;
    }
    body.pos-terminal-fullscreen .main-content {
        margin: 0 !important;
        padding: 12px !important;
        height: 100vh;
        overflow: hidden;
    }
    body.pos-terminal-fullscreen .pos-shell {
        height: calc(100vh - 80px);
    }
    body.pos-terminal-fullscreen .pos-products-grid {
        max-height: calc(100vh - 200px);
    }
    body.pos-terminal-fullscreen .pos-cart-list {
        max-height: calc(100vh - 460px);
    }

    @media print {
        body * { visibility: hidden; }
        #thermalReceiptContent, #thermalReceiptContent * { visibility: visible; }
        #thermalReceiptContent {
            position: absolute;
            left: 0;
            top: 0;
            width: 80mm;
            padding: 0;
            margin: 0;
            border: none !important;
        }
        .modal, .modal-backdrop, .modal-header, .modal-footer { display: none !important; }
    }

    @media (max-width: 1024px) {
        .pos-shell { grid-template-columns: 1fr; }
        .pos-cart-panel { position: static; }
    }
</style>

<div class="pos-terminal-root" id="posTerminalRoot">
    <!-- Top Command Bar -->
    <div class="pos-command-bar">
        <div class="d-flex align-items-center gap-3">
            <div>
                <h4 class="mb-0 fw-bold" style="color: var(--pos-text); font-size: 18px;">{{ $restaurant->name }} POS</h4>
                <div class="d-flex align-items-center gap-2 mt-1">
                    <span class="pos-store-status-pill {{ $restaurant->is_open ? '' : 'closed' }}">
                        <span class="pos-pulse-dot"></span>
                        <span>{{ $restaurant->is_open ? 'Store Online' : 'Store Offline' }}</span>
                    </span>
                    <span class="badge bg-light text-secondary border" style="font-size: 11px;">
                        {{ ucfirst($restaurant->service_type ?? 'food') }} Counter
                    </span>
                </div>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <button type="button" class="btn btn-sm btn-outline-primary fw-bold" id="btnNewBill" title="Shortcut: F1">
                <kbd class="me-1">F1</kbd> New Bill
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary fw-bold" id="btnHoldBill" title="Shortcut: F2">
                <kbd class="me-1">F2</kbd> Hold Bill
            </button>
            <button type="button" class="btn btn-sm btn-outline-warning fw-bold position-relative" id="btnRecallBills">
                <i class="fas fa-clock-rotate-left me-1"></i> Held (<span id="heldCountBadge">0</span>)
            </button>
            <button type="button" class="btn btn-sm btn-outline-dark" id="btnSoundToggle" title="Audio Feedback">
                <i class="fas fa-volume-high" id="soundIcon"></i>
            </button>
            <button type="button" class="btn btn-sm btn-primary" id="btnFullscreenToggle" title="Toggle Fullscreen">
                <i class="fas fa-expand me-1"></i> Fullscreen
            </button>
            <a href="{{ route('restaurant.orders.index', ['search' => 'POS']) }}" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-list-check me-1"></i> Orders
            </a>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show">
            {{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <form method="POST" action="{{ route('restaurant.pos.store') }}" id="posBillingForm">
        @csrf
        <div id="hiddenItemsContainer"></div>

        <div class="pos-shell">
            <!-- Left: Catalog & Search -->
            <section class="pos-catalog-panel">
                <div class="pos-search-card">
                    <div class="pos-search-input-group">
                        <i class="fas fa-barcode search-icon"></i>
                        <input type="search" class="pos-search-input" id="posSearchInput" placeholder="Scan barcode, SKU, or search item name... (F4)" autocomplete="off">
                        <span class="pos-search-kbd">F4</span>
                    </div>

                    <!-- Category Pills -->
                    <div class="pos-category-scroll" id="categoryTabs">
                        <button type="button" class="pos-cat-pill active" data-cat-id="all">
                            All Items ({{ $products->count() }})
                        </button>
                        @foreach($categories as $category)
                            <button type="button" class="pos-cat-pill" data-cat-id="{{ $category->id }}">
                                {{ $category->name }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Product Grid -->
                <div class="pos-products-grid" id="productCardsContainer">
                    @forelse($products as $product)
                        @php
                            $outOfStock = $product->track_inventory && (int) ($product->stock_quantity ?? 0) <= 0;
                            $firstLetter = strtoupper(substr($product->name, 0, 1));
                        @endphp
                        <div
                            class="pos-item-card {{ $outOfStock ? 'is-disabled' : '' }}"
                            data-id="{{ $product->id }}"
                            data-cat="{{ $product->category_id ?: 'none' }}"
                            data-search="{{ strtolower($product->name . ' ' . $product->sku . ' ' . ($product->category?->name ?? '')) }}"
                            data-stock="{{ $product->track_inventory ? (int) ($product->stock_quantity ?? 0) : 9999 }}"
                        >
                            <span class="in-cart-badge" id="cardBadge_{{ $product->id }}">0</span>
                            <div class="pos-item-thumb">
                                @if($product->image_url)
                                    <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy" onerror="this.remove()">
                                @else
                                    <span>{{ $firstLetter }}</span>
                                @endif
                            </div>
                            <div class="pos-item-name" title="{{ $product->name }}">{{ $product->name }}</div>
                            <div class="pos-item-meta">{{ $product->sku ?: 'SKU N/A' }} • {{ $product->category?->name ?: 'General' }}</div>
                            <div class="pos-item-footer">
                                <div class="pos-item-price">{{ $currencySymbol }}{{ number_format((float) $product->final_price, $currencyDecimals) }}</div>
                                @if($product->track_inventory)
                                    <span class="pos-item-stock {{ $outOfStock ? 'out-stock' : 'in-stock' }}">
                                        {{ $outOfStock ? 'Out of Stock' : (int) $product->stock_quantity . ' left' }}
                                    </span>
                                @else
                                    <span class="pos-item-stock in-stock">Available</span>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="col-12 text-center py-5 text-muted">
                            <i class="fas fa-boxes-stacked fa-3x mb-3 text-secondary"></i>
                            <div class="fw-bold">No available menu items found.</div>
                            <p class="small">Add products to your catalog or verify availability to start ringing up sales.</p>
                        </div>
                    @endforelse
                </div>
            </section>

            <!-- Right: Cart & Tender Station -->
            <aside class="pos-cart-panel">
                <div class="pos-billing-card">
                    <div class="pos-billing-header">
                        <div>
                            <span class="pos-billing-title"><i class="fas fa-cart-shopping me-1 text-primary"></i> Current Ticket</span>
                            <span class="badge bg-primary ms-1" id="cartTotalItemsBadge">0</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none p-0 fw-bold" id="btnClearCart">
                            <i class="fas fa-trash-can me-1"></i> Clear
                        </button>
                    </div>

                    <!-- Cart Items -->
                    <div class="pos-cart-list" id="cartListContainer">
                        <div class="pos-empty-cart" id="emptyCartView">
                            <i class="fas fa-basket-shopping fa-2x mb-2 text-muted"></i>
                            <div class="fw-bold">Ticket is empty</div>
                            <div class="small">Scan barcode or click items on the left to add.</div>
                        </div>
                    </div>

                    <!-- Customer Info Strip -->
                    <div class="pos-customer-strip">
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="text" name="customer_name" id="customerNameInput" class="form-control form-control-sm" placeholder="Walk-in Customer" value="Walk-in Customer">
                            </div>
                            <div class="col-6">
                                <input type="text" name="customer_phone" id="customerPhoneInput" class="form-control form-control-sm" placeholder="Phone / Tax Ref (opt)">
                            </div>
                        </div>
                    </div>

                    <!-- Calculations -->
                    <div class="pos-calc-box">
                        <div class="pos-calc-row">
                            <span>Subtotal</span>
                            <strong id="subtotalDisplay">{{ $currencySymbol }}0.00</strong>
                        </div>
                        <div class="pos-calc-row">
                            <div class="d-flex align-items-center gap-1">
                                <span>Discount</span>
                                <div class="pos-discount-chips">
                                    <button type="button" class="pos-discount-btn" data-pct="5">5%</button>
                                    <button type="button" class="pos-discount-btn" data-pct="10">10%</button>
                                    <button type="button" class="pos-discount-btn" data-pct="15">15%</button>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <input type="number" name="discount_amount" id="discountInput" class="form-control form-control-sm text-end" style="width: 75px; height: 26px; padding: 2px 6px;" value="0" min="0" step="0.01">
                                <strong id="discountDisplay">-{{ $currencySymbol }}0.00</strong>
                            </div>
                        </div>
                        <div class="pos-calc-row">
                            <span>Estimated Tax ({{ $taxRate }}%)</span>
                            <strong id="taxDisplay">{{ $currencySymbol }}0.00</strong>
                        </div>
                        <div class="pos-calc-row grand-total">
                            <span>Net Total</span>
                            <strong id="grandTotalDisplay">{{ $currencySymbol }}0.00</strong>
                        </div>
                    </div>

                    <!-- Payment Tender Section -->
                    <div class="pos-payment-methods">
                        <div class="pos-methods-grid">
                            <div>
                                <input type="radio" name="payment_method" value="cash" id="payMethodCash" class="pos-method-radio" checked>
                                <label for="payMethodCash" class="pos-method-label">
                                    <i class="fas fa-money-bill-wave text-success"></i>
                                    <span>Cash</span>
                                </label>
                            </div>
                            <div>
                                <input type="radio" name="payment_method" value="upi" id="payMethodUpi" class="pos-method-radio">
                                <label for="payMethodUpi" class="pos-method-label">
                                    <i class="fas fa-qrcode text-primary"></i>
                                    <span>UPI / QR</span>
                                </label>
                            </div>
                            <div>
                                <input type="radio" name="payment_method" value="card" id="payMethodCard" class="pos-method-radio">
                                <label for="payMethodCard" class="pos-method-label">
                                    <i class="fas fa-credit-card text-info"></i>
                                    <span>Card</span>
                                </label>
                            </div>
                            <div>
                                <input type="radio" name="payment_method" value="split" id="payMethodSplit" class="pos-method-radio">
                                <label for="payMethodSplit" class="pos-method-label">
                                    <i class="fas fa-calculator text-warning"></i>
                                    <span>Split</span>
                                </label>
                            </div>
                        </div>

                        <!-- Cash Quick Tender Calculator -->
                        <div class="pos-quick-tender" id="cashTenderBox">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="small fw-bold text-success mb-0">Cash Tendered</label>
                                <input type="number" name="paid_cash" id="cashTenderInput" class="form-control form-control-sm text-end" style="width: 100px; font-weight: 700;" placeholder="Amount">
                            </div>
                            <div class="pos-cash-presets">
                                <button type="button" class="pos-cash-preset-btn" id="btnExactCash">Exact</button>
                                <button type="button" class="pos-cash-preset-btn" data-add="50">+50</button>
                                <button type="button" class="pos-cash-preset-btn" data-add="100">+100</button>
                                <button type="button" class="pos-cash-preset-btn" data-add="200">+200</button>
                                <button type="button" class="pos-cash-preset-btn" data-add="500">+500</button>
                                <button type="button" class="pos-cash-preset-btn" data-add="2000">+2000</button>
                            </div>
                            <div class="pos-change-due-box">
                                <span>Change Due to Return:</span>
                                <span id="changeDueDisplay">{{ $currencySymbol }}0.00</span>
                            </div>
                        </div>

                        <!-- Split Payment Breakdown (Hidden by default) -->
                        <div class="d-none mb-2" id="splitPaymentBox">
                            <div class="row g-1">
                                <div class="col-6"><input type="number" name="paid_cash" class="form-control form-control-sm" placeholder="Cash" step="0.01"></div>
                                <div class="col-6"><input type="number" name="paid_upi" class="form-control form-control-sm" placeholder="UPI" step="0.01"></div>
                                <div class="col-6"><input type="number" name="paid_card" class="form-control form-control-sm" placeholder="Card" step="0.01"></div>
                                <div class="col-6"><input type="number" name="paid_wallet" class="form-control form-control-sm" placeholder="Wallet" step="0.01"></div>
                            </div>
                            <div class="small text-muted text-end mt-1" id="splitBalanceNote">Balance: {{ $currencySymbol }}0.00</div>
                        </div>

                        <input type="hidden" name="notes" id="billNotesInput" value="">

                        <!-- Complete Order Button -->
                        <button type="submit" class="pos-submit-btn" id="btnCompleteOrder" @disabled(! $restaurant->is_open)>
                            <i class="fas fa-print"></i>
                            <span>Charge & Print Receipt (F9)</span>
                        </button>
                    </div>
                </div>
            </aside>
        </div>
    </form>
</div>

<!-- Held Bills Modal -->
<div class="modal fade" id="heldBillsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 14px;">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-clock-rotate-left me-2 text-warning"></i> Held Bills</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" id="heldBillsList">
                <!-- Held bill rows populated dynamically -->
            </div>
        </div>
    </div>
</div>

<!-- Thermal Receipt Modal -->
@if($receiptOrder)
<div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content" style="border-radius: 14px;">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold">Receipt #{{ $receiptOrder->order_number }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-2" id="thermalReceiptContent">
                <div class="thermal-receipt-paper">
                    <div class="text-center fw-bold" style="font-size: 14px;">{{ $restaurant->name }}</div>
                    <div class="text-center small">{{ $restaurant->address ?: 'Store Counter' }}</div>
                    <hr>
                    <div class="d-flex justify-content-between">
                        <span>Ticket:</span>
                        <strong>#{{ $receiptOrder->order_number }}</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span>Date:</span>
                        <span>{{ $receiptOrder->created_at?->format('d M Y, h:i A') }}</span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span>Payment:</span>
                        <strong>{{ strtoupper($receiptOrder->payment_method) }}</strong>
                    </div>
                    @if($receiptOrder->customer_name && $receiptOrder->customer_name !== 'Walk-in Customer')
                        <div class="d-flex justify-content-between">
                            <span>Customer:</span>
                            <span>{{ $receiptOrder->customer_name }}</span>
                        </div>
                    @endif
                    <hr>
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px dashed #000;">
                                <th style="text-align: left;">Item</th>
                                <th style="text-align: center;">Qty</th>
                                <th style="text-align: right;">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($receiptOrder->orderItems as $item)
                                <tr>
                                    <td>{{ $item->menuItem?->name ?? 'Item' }}</td>
                                    <td style="text-align: center;">{{ $item->quantity }}</td>
                                    <td style="text-align: right;">{{ $currencySymbol }}{{ number_format((float) $item->total_price, $currencyDecimals) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <hr>
                    <div class="d-flex justify-content-between">
                        <span>Subtotal:</span>
                        <span>{{ $currencySymbol }}{{ number_format((float) $receiptOrder->subtotal, $currencyDecimals) }}</span>
                    </div>
                    @if((float) $receiptOrder->discount > 0)
                        <div class="d-flex justify-content-between">
                            <span>Discount:</span>
                            <span>-{{ $currencySymbol }}{{ number_format((float) $receiptOrder->discount, $currencyDecimals) }}</span>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between">
                        <span>Tax:</span>
                        <span>{{ $currencySymbol }}{{ number_format((float) $receiptOrder->tax, $currencyDecimals) }}</span>
                    </div>
                    <div class="d-flex justify-content-between fw-bold" style="font-size: 14px; margin-top: 4px;">
                        <span>TOTAL:</span>
                        <span>{{ $currencySymbol }}{{ number_format((float) $receiptOrder->total, $currencyDecimals) }}</span>
                    </div>
                    <hr>
                    <div class="text-center small text-muted">
                        Thank you for your visit!<br>
                        *** Synced Hyperdash POS ***
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="window.print()">
                    <i class="fas fa-print me-1"></i> Print Receipt
                </button>
            </div>
        </div>
    </div>
</div>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    const products = @json($productPayload);
    const productMap = new Map(products.map(p => [String(p.id), p]));
    const currency = @json($currencySymbol);
    const decimals = Number(@json($currencyDecimals));
    const taxRate = Number(@json($taxRate));
    const heldStorageKey = 'hyperdash_held_bills_{{ $restaurant->id }}';

    // State
    const cart = new Map(); // id -> { product, quantity }
    let soundEnabled = true;

    // DOM Elements
    const searchInput = document.getElementById('posSearchInput');
    const categoryTabs = document.getElementById('categoryTabs');
    const cardsContainer = document.getElementById('productCardsContainer');
    const cartList = document.getElementById('cartListContainer');
    const emptyCartView = document.getElementById('emptyCartView');
    const cartBadge = document.getElementById('cartTotalItemsBadge');
    const hiddenItemsContainer = document.getElementById('hiddenItemsContainer');

    const customerNameInput = document.getElementById('customerNameInput');
    const customerPhoneInput = document.getElementById('customerPhoneInput');
    const discountInput = document.getElementById('discountInput');
    const subtotalDisplay = document.getElementById('subtotalDisplay');
    const discountDisplay = document.getElementById('discountDisplay');
    const taxDisplay = document.getElementById('taxDisplay');
    const grandTotalDisplay = document.getElementById('grandTotalDisplay');
    const btnCompleteOrder = document.getElementById('btnCompleteOrder');

    const paymentRadios = document.querySelectorAll('input[name="payment_method"]');
    const cashTenderBox = document.getElementById('cashTenderBox');
    const cashTenderInput = document.getElementById('cashTenderInput');
    const changeDueDisplay = document.getElementById('changeDueDisplay');
    const splitPaymentBox = document.getElementById('splitPaymentBox');

    // Audio synthesizer
    function playBeep(freq = 600, duration = 0.08) {
        if (!soundEnabled) return;
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.frequency.value = freq;
            gain.gain.value = 0.1;
            osc.start();
            osc.stop(ctx.currentTime + duration);
        } catch (e) {}
    }

    function playSuccessChime() {
        if (!soundEnabled) return;
        playBeep(520, 0.08);
        setTimeout(() => playBeep(780, 0.12), 90);
    }

    // Money formatter
    function money(val) {
        return currency + Number(val || 0).toFixed(decimals);
    }

    // Calculations
    function calculateBill() {
        const subtotal = Array.from(cart.values()).reduce((sum, item) => sum + (item.product.price * item.quantity), 0);
        const discountVal = Math.min(Number(discountInput.value || 0), subtotal);
        const taxable = Math.max(0, subtotal - discountVal);
        const tax = taxable * (taxRate / 100);
        const total = taxable + tax;
        return { subtotal, discount: discountVal, tax, total };
    }

    // Render Cart
    function renderCart() {
        const items = Array.from(cart.values());
        const bill = calculateBill();

        // Update empty state
        emptyCartView.classList.toggle('d-none', items.length > 0);
        cartList.querySelectorAll('.pos-cart-row').forEach(el => el.remove());
        hiddenItemsContainer.innerHTML = '';

        let totalQty = 0;

        items.forEach((item, idx) => {
            totalQty += item.quantity;
            const lineTotal = item.product.price * item.quantity;

            const row = document.createElement('div');
            row.className = 'pos-cart-row';
            row.innerHTML = `
                <div class="flex-fill min-w-0">
                    <div class="pos-cart-row-title">${item.product.name}</div>
                    <div class="pos-cart-row-price">${money(item.product.price)} each</div>
                </div>
                <div class="pos-stepper">
                    <button type="button" class="btn-qty-dec" data-id="${item.product.id}">-</button>
                    <span class="pos-stepper-qty">${item.quantity}</span>
                    <button type="button" class="btn-qty-inc" data-id="${item.product.id}">+</button>
                </div>
                <div class="pos-cart-row-total">${money(lineTotal)}</div>
                <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1 btn-remove-item" data-id="${item.product.id}" title="Remove">
                    <i class="fas fa-xmark"></i>
                </button>
            `;
            cartList.appendChild(row);

            hiddenItemsContainer.insertAdjacentHTML('beforeend', `
                <input type="hidden" name="items[${idx}][id]" value="${item.product.id}">
                <input type="hidden" name="items[${idx}][quantity]" value="${item.quantity}">
            `);
        });

        // Update summary numbers
        cartBadge.textContent = totalQty;
        subtotalDisplay.textContent = money(bill.subtotal);
        discountDisplay.textContent = '-' + money(bill.discount);
        taxDisplay.textContent = money(bill.tax);
        grandTotalDisplay.textContent = money(bill.total);

        // Update card badges on grid
        document.querySelectorAll('.pos-item-card').forEach(card => {
            const pid = card.dataset.id;
            const inCart = cart.get(pid);
            const badge = document.getElementById('cardBadge_' + pid);
            if (inCart && inCart.quantity > 0) {
                card.classList.add('has-cart-qty');
                if (badge) badge.textContent = inCart.quantity;
            } else {
                card.classList.remove('has-cart-qty');
                if (badge) badge.textContent = '0';
            }
        });

        // Update Cash tender change
        updateChangeDue(bill.total);

        // Enable/disable submit
        btnCompleteOrder.disabled = items.length === 0 || @json(! $restaurant->is_open);
    }

    function updateChangeDue(total) {
        const cashGiven = Number(cashTenderInput.value || 0);
        const change = Math.max(0, cashGiven - total);
        changeDueDisplay.textContent = money(change);
    }

    // Add product to cart
    function addToCart(productId) {
        const product = productMap.get(String(productId));
        if (!product) return;

        const existing = cart.get(String(productId)) || { product, quantity: 0 };
        const nextQty = existing.quantity + 1;

        if (product.track_inventory && nextQty > product.stock_quantity) {
            alert(`Stock limit reached! Only ${product.stock_quantity} available for ${product.name}.`);
            return;
        }

        cart.set(String(productId), { product, quantity: nextQty });
        playBeep(650, 0.05);
        renderCart();
    }

    // Set item quantity
    function updateItemQty(productId, newQty) {
        const existing = cart.get(String(productId));
        if (!existing) return;

        if (newQty <= 0) {
            cart.delete(String(productId));
        } else {
            if (existing.product.track_inventory && newQty > existing.product.stock_quantity) {
                alert(`Stock limit reached! Only ${existing.product.stock_quantity} available.`);
                return;
            }
            cart.set(String(productId), { product: existing.product, quantity: newQty });
        }
        renderCart();
    }

    // Grid item click
    cardsContainer.addEventListener('click', function (e) {
        const card = e.target.closest('.pos-item-card');
        if (card && !card.classList.contains('is-disabled')) {
            addToCart(card.dataset.id);
        }
    });

    // Cart list interactions
    cartList.addEventListener('click', function (e) {
        const incBtn = e.target.closest('.btn-qty-inc');
        const decBtn = e.target.closest('.btn-qty-dec');
        const remBtn = e.target.closest('.btn-remove-item');

        if (incBtn) {
            const id = incBtn.dataset.id;
            updateItemQty(id, (cart.get(id)?.quantity || 0) + 1);
        } else if (decBtn) {
            const id = decBtn.dataset.id;
            updateItemQty(id, (cart.get(id)?.quantity || 0) - 1);
        } else if (remBtn) {
            const id = remBtn.dataset.id;
            updateItemQty(id, 0);
        }
    });

    // Search and barcode scanner filter
    searchInput.addEventListener('input', function () {
        const q = this.value.toLowerCase().trim();
        let exactMatch = null;

        document.querySelectorAll('.pos-item-card').forEach(card => {
            const isMatch = card.dataset.search.includes(q);
            card.style.display = isMatch ? '' : 'none';
            if (q && (card.dataset.search.startsWith(q + ' ') || card.dataset.search === q)) {
                exactMatch = card.dataset.id;
            }
        });
    });

    // Enter in search adds first/exact product immediately
    searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const visible = Array.from(document.querySelectorAll('.pos-item-card')).filter(c => c.style.display !== 'none' && !c.classList.contains('is-disabled'));
            if (visible.length === 1) {
                addToCart(visible[0].dataset.id);
                this.value = '';
                document.querySelectorAll('.pos-item-card').forEach(c => c.style.display = '');
            }
        }
    });

    // Category Tabs
    categoryTabs.addEventListener('click', function (e) {
        const tab = e.target.closest('.pos-cat-pill');
        if (!tab) return;
        categoryTabs.querySelectorAll('.pos-cat-pill').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');

        const cat = tab.dataset.catId;
        document.querySelectorAll('.pos-item-card').forEach(card => {
            card.style.display = (cat === 'all' || card.dataset.cat === cat) ? '' : 'none';
        });
    });

    // Clear cart
    document.getElementById('btnClearCart').addEventListener('click', function () {
        if (cart.size > 0 && confirm('Clear all items from ticket?')) {
            cart.clear();
            renderCart();
        }
    });

    // Discount percentage buttons
    document.querySelectorAll('.pos-discount-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const pct = Number(this.dataset.pct || 0);
            const subtotal = Array.from(cart.values()).reduce((sum, item) => sum + (item.product.price * item.quantity), 0);
            const amt = Math.round((subtotal * (pct / 100)) * 100) / 100;
            discountInput.value = amt;
            renderCart();
        });
    });

    discountInput.addEventListener('input', renderCart);

    // Payment method switcher
    paymentRadios.forEach(radio => {
        radio.addEventListener('change', function () {
            cashTenderBox.classList.toggle('d-none', this.value !== 'cash');
            splitPaymentBox.classList.toggle('d-none', this.value !== 'split');
            if (this.value === 'cash') {
                const bill = calculateBill();
                cashTenderInput.value = bill.total.toFixed(decimals);
                updateChangeDue(bill.total);
            }
        });
    });

    // Quick cash presets
    document.getElementById('btnExactCash').addEventListener('click', function () {
        const bill = calculateBill();
        cashTenderInput.value = bill.total.toFixed(decimals);
        updateChangeDue(bill.total);
    });

    document.querySelectorAll('.pos-cash-preset-btn[data-add]').forEach(btn => {
        btn.addEventListener('click', function () {
            const add = Number(this.dataset.add || 0);
            const current = Number(cashTenderInput.value || 0);
            cashTenderInput.value = (current + add).toFixed(decimals);
            updateChangeDue(calculateBill().total);
        });
    });

    cashTenderInput.addEventListener('input', function () {
        updateChangeDue(calculateBill().total);
    });

    // Held Bills Multi-Ticket Engine
    function getHeldBills() {
        try {
            return JSON.parse(localStorage.getItem(heldStorageKey) || '[]');
        } catch (e) {
            return [];
        }
    }

    function saveHeldBills(bills) {
        localStorage.setItem(heldStorageKey, JSON.stringify(bills));
        updateHeldBadge();
    }

    function updateHeldBadge() {
        const count = getHeldBills().length;
        document.getElementById('heldCountBadge').textContent = count;
    }
    updateHeldBadge();

    // F1: New Bill
    document.getElementById('btnNewBill').addEventListener('click', newBill);
    function newBill() {
        if (cart.size > 0 && !confirm('Start a fresh bill? Current items will be reset.')) return;
        cart.clear();
        customerNameInput.value = 'Walk-in Customer';
        customerPhoneInput.value = '';
        discountInput.value = '0';
        cashTenderInput.value = '';
        renderCart();
        searchInput.focus();
    }

    // F2: Hold Current Bill
    document.getElementById('btnHoldBill').addEventListener('click', holdBill);
    function holdBill() {
        if (cart.size === 0) {
            alert('Add at least one item before holding a ticket.');
            return;
        }

        const held = getHeldBills();
        const ticket = {
            id: Date.now(),
            customer: customerNameInput.value || 'Walk-in Customer',
            phone: customerPhoneInput.value || '',
            items: Array.from(cart.values()).map(i => ({ id: i.product.id, quantity: i.quantity })),
            discount: discountInput.value || '0',
            time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
        };

        held.push(ticket);
        saveHeldBills(held);
        cart.clear();
        renderCart();
        playBeep(440, 0.1);
        alert(`Bill held for ${ticket.customer}. You can recall it anytime from the Held button.`);
    }

    // Recall Held Bills
    const heldModal = new bootstrap.Modal(document.getElementById('heldBillsModal'));
    document.getElementById('btnRecallBills').addEventListener('click', function () {
        const bills = getHeldBills();
        const container = document.getElementById('heldBillsList');

        if (bills.length === 0) {
            container.innerHTML = '<div class="text-center py-4 text-muted">No held bills found in queue.</div>';
        } else {
            container.innerHTML = bills.map((b, idx) => `
                <div class="d-flex align-items-center justify-content-between p-2 mb-2 border rounded">
                    <div>
                        <div class="fw-bold">${b.customer} <span class="badge bg-light text-dark">${b.items.length} items</span></div>
                        <small class="text-muted">Held at ${b.time}</small>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-success btn-restore-held" data-idx="${idx}">Restore</button>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-delete-held" data-idx="${idx}">Delete</button>
                    </div>
                </div>
            `).join('');
        }
        heldModal.show();
    });

    document.getElementById('heldBillsList').addEventListener('click', function (e) {
        const restoreBtn = e.target.closest('.btn-restore-held');
        const deleteBtn = e.target.closest('.btn-delete-held');
        const bills = getHeldBills();

        if (restoreBtn) {
            const idx = Number(restoreBtn.dataset.idx);
            const ticket = bills[idx];
            if (ticket) {
                cart.clear();
                ticket.items.forEach(it => {
                    const p = productMap.get(String(it.id));
                    if (p) cart.set(String(p.id), { product: p, quantity: it.quantity });
                });
                customerNameInput.value = ticket.customer;
                customerPhoneInput.value = ticket.phone;
                discountInput.value = ticket.discount;
                bills.splice(idx, 1);
                saveHeldBills(bills);
                renderCart();
                heldModal.hide();
                playSuccessChime();
            }
        } else if (deleteBtn) {
            const idx = Number(deleteBtn.dataset.idx);
            bills.splice(idx, 1);
            saveHeldBills(bills);
            document.getElementById('btnRecallBills').click();
        }
    });

    // Sound toggle
    document.getElementById('btnSoundToggle').addEventListener('click', function () {
        soundEnabled = !soundEnabled;
        const icon = document.getElementById('soundIcon');
        icon.className = soundEnabled ? 'fas fa-volume-high' : 'fas fa-volume-xmark text-danger';
    });

    // Fullscreen toggle
    document.getElementById('btnFullscreenToggle').addEventListener('click', function () {
        const isFull = document.body.classList.toggle('pos-terminal-fullscreen');
        this.innerHTML = isFull ? '<i class="fas fa-compress me-1"></i> Exit Full' : '<i class="fas fa-expand me-1"></i> Fullscreen';
        if (isFull && document.documentElement.requestFullscreen && !document.fullscreenElement) {
            document.documentElement.requestFullscreen().catch(() => {});
        } else if (!isFull && document.fullscreenElement) {
            document.exitFullscreen().catch(() => {});
        }
    });

    // Global keyboard shortcuts
    document.addEventListener('keydown', function (e) {
        if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey) return;
        if (e.key === 'F1') { e.preventDefault(); newBill(); }
        else if (e.key === 'F2') { e.preventDefault(); holdBill(); }
        else if (e.key === 'F4') { e.preventDefault(); searchInput.focus(); searchInput.select(); }
        else if (e.key === 'F9') { e.preventDefault(); document.getElementById('posBillingForm').requestSubmit(); }
    });

    // Form Submit
    document.getElementById('posBillingForm').addEventListener('submit', function (e) {
        if (cart.size === 0) {
            e.preventDefault();
            alert('Add at least one product before completing order.');
            return;
        }

        const method = document.querySelector('input[name="payment_method"]:checked')?.value || 'cash';
        if (method === 'split') {
            const bill = calculateBill();
            const splitTotal = Array.from(splitPaymentBox.querySelectorAll('input')).reduce((s, i) => s + Number(i.value || 0), 0);
            if (Math.abs(splitTotal - bill.total) > 0.05) {
                e.preventDefault();
                alert(`Split payment total (${money(splitTotal)}) must match bill total (${money(bill.total)}).`);
                return;
            }
        }

        playSuccessChime();
    });

    // Auto-show receipt modal if opened with receipt param
    @if($receiptOrder)
        const receiptModal = new bootstrap.Modal(document.getElementById('receiptModal'));
        receiptModal.show();
        playSuccessChime();
    @endif

    // Initial render
    renderCart();
});
</script>
@endsection

