@extends('layouts.admin')

@section('title', 'POS Command Center')
@section('header', 'Point of Sale (POS)')
@section('subtitle', 'Universal counter billing terminal & multi-store retail operations')

@php
    $currencySymbol = App\Models\AppSetting::getValue('currency_symbol', html_entity_decode('&#8377;', ENT_QUOTES, 'UTF-8'));
    $currencyDecimals = App\Models\AppSetting::currencyDecimals();
    $taxRate = (float) App\Models\TaxSetting::query()
        ->where('is_active', true)
        ->where(fn ($query) => $query->whereNull('calculation_type')->orWhere('calculation_type', 'percentage'))
        ->sum('rate');

    $productPayload = ($products ?? collect())->map(fn ($product) => [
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

@section('styles')
<style>
    :root {
        --pos-primary: var(--primary, #4f46e5);
        --pos-primary-hover: var(--primary-hover, #4338ca);
        --pos-card-bg: var(--surface-card, #ffffff);
        --pos-ground-bg: var(--surface-ground, #f8fafc);
        --pos-border: var(--border-light, #e2e8f0);
        --pos-text: var(--text-heading, #0f172a);
        --pos-text-muted: var(--text-muted, #64748b);
    }

    .pos-admin-root {
        position: relative;
    }

    /* Dual Mode Switcher Banner */
    .pos-mode-banner {
        background: var(--pos-card-bg);
        border: 1px solid var(--pos-border);
        border-radius: 14px;
        padding: 12px 18px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 18px;
        flex-wrap: wrap;
        gap: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
    }

    .pos-nav-pills {
        display: inline-flex;
        background: var(--pos-ground-bg);
        padding: 4px;
        border-radius: 10px;
        border: 1px solid var(--pos-border);
        gap: 4px;
    }
    .pos-nav-pill {
        padding: 7px 16px;
        font-size: 13px;
        font-weight: 700;
        border-radius: 8px;
        color: var(--pos-text-muted);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.15s;
    }
    .pos-nav-pill:hover {
        color: var(--pos-text);
    }
    .pos-nav-pill.active {
        background: var(--pos-card-bg);
        color: var(--pos-primary);
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    }

    /* Terminal Store Selector Strip */
    .pos-store-selector-strip {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .pos-store-dropdown {
        min-width: 240px;
        height: 38px;
        font-size: 13px;
        font-weight: 600;
        border-radius: 8px;
        border: 1px solid var(--pos-border);
        background: var(--pos-ground-bg);
        color: var(--pos-text);
        padding: 4px 10px;
    }

    /* POS Two-Column Grid */
    .pos-shell {
        display: grid;
        grid-template-columns: minmax(0, 1.45fr) 420px;
        gap: 16px;
        align-items: start;
    }

    /* Catalog Section */
    .pos-search-card {
        background: var(--pos-card-bg);
        border: 1px solid var(--pos-border);
        border-radius: 14px;
        padding: 14px 16px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        margin-bottom: 14px;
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
        height: 100px;
        border-radius: 8px;
        background: var(--pos-ground-bg);
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--pos-text-muted);
        font-size: 24px;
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

    @media print {
        body * { visibility: hidden; }
        #adminThermalReceipt, #adminThermalReceipt * { visibility: visible; }
        #adminThermalReceipt {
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
@endsection

@section('content')
<div class="pos-admin-root">
    <!-- Dual Mode Switcher Bar -->
    <div class="pos-mode-banner">
        <div class="pos-nav-pills">
            <a href="{{ route('admin.pos.index', ['mode' => 'terminal', 'store_id' => $storeId, 'service_type' => $serviceType]) }}" class="pos-nav-pill {{ $mode === 'terminal' ? 'active' : '' }}">
                <i class="fas fa-cash-register"></i>
                <span>Live POS Terminal</span>
            </a>
            <a href="{{ route('admin.pos.index', ['mode' => 'analytics', 'store_id' => $storeId, 'service_type' => $serviceType]) }}" class="pos-nav-pill {{ $mode === 'analytics' ? 'active' : '' }}">
                <i class="fas fa-chart-pie"></i>
                <span>POS Analytics & Reports</span>
            </a>
        </div>

        @if($mode === 'terminal')
            <div class="pos-store-selector-strip">
                <form method="GET" action="{{ route('admin.pos.index') }}" class="d-flex align-items-center gap-2 m-0">
                    <input type="hidden" name="mode" value="terminal">
                    <label class="small fw-bold text-muted mb-0"><i class="fas fa-store me-1"></i> Active Store:</label>
                    <select name="store_id" class="pos-store-dropdown" onchange="this.form.submit()">
                        @foreach($stores as $s)
                            <option value="{{ $s->id }}" @selected($activeStore?->id === $s->id)>
                                {{ $s->name }} ({{ ucfirst($s->service_type ?? 'food') }}) {{ $s->is_open ? '' : 'Closed' }}
                            </option>
                        @endforeach
                    </select>
                </form>

                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary fw-bold" id="btnAdminNewBill" title="Shortcut: F1">
                        <kbd class="me-1">F1</kbd> New
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary fw-bold" id="btnAdminHoldBill" title="Shortcut: F2">
                        <kbd class="me-1">F2</kbd> Hold
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-warning fw-bold position-relative" id="btnAdminRecallBills">
                        <i class="fas fa-clock-rotate-left me-1"></i> Held (<span id="adminHeldCount">0</span>)
                    </button>
                </div>
            </div>
        @else
            <div>
                <span class="small text-muted fw-bold">Live Synced Orders Across {{ $stores->count() }} Stores</span>
            </div>
        @endif
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show mb-3" style="border-radius: 12px;">
            <i class="fas fa-circle-check me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show mb-3" style="border-radius: 12px;">
            <i class="fas fa-circle-exclamation me-2"></i> {{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($mode === 'terminal')
        <!-- LIVE POS TERMINAL MODE -->
        @if(!$activeStore)
            <div class="card p-5 text-center">
                <i class="fas fa-store-slash fa-3x mb-3 text-muted"></i>
                <h4 class="fw-bold">No Stores Found</h4>
                <p class="text-muted">Create or activate a store in your partner network to begin ring-up operations.</p>
                <a href="{{ route('admin.restaurants.create') }}" class="btn btn-primary mx-auto" style="width: max-content;">Create Store</a>
            </div>
        @else
            <form method="POST" action="{{ route('admin.pos.store') }}" id="adminPosForm">
                @csrf
                <input type="hidden" name="restaurant_id" value="{{ $activeStore->id }}">
                <div id="adminHiddenItemsContainer"></div>

                <div class="pos-shell">
                    <!-- Left: Search & Catalog -->
                    <section>
                        <div class="pos-search-card">
                            <div class="pos-search-input-group">
                                <i class="fas fa-barcode search-icon"></i>
                                <input type="search" class="pos-search-input" id="adminPosSearchInput" placeholder="Scan barcode, SKU, or search item name... (F4)" autocomplete="off">
                                <span class="pos-search-kbd">F4</span>
                            </div>

                            <!-- Categories -->
                            <div class="pos-category-scroll" id="adminCategoryTabs">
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
                        <div class="pos-products-grid" id="adminProductCards">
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
                                    <span class="in-cart-badge" id="adminCardBadge_{{ $product->id }}">0</span>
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
                                                {{ $outOfStock ? 'Out of stock' : (int) $product->stock_quantity . ' left' }}
                                            </span>
                                        @else
                                            <span class="pos-item-stock in-stock">Available</span>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="col-12 text-center py-5 text-muted">
                                    <i class="fas fa-boxes-stacked fa-3x mb-3 text-secondary"></i>
                                    <div class="fw-bold">No active products for {{ $activeStore->name }}.</div>
                                    <p class="small">Add menu items to this store to begin sales.</p>
                                </div>
                            @endforelse
                        </div>
                    </section>

                    <!-- Right: Billing Station -->
                    <aside class="pos-cart-panel">
                        <div class="pos-billing-card">
                            <div class="pos-billing-header">
                                <div>
                                    <span class="pos-billing-title"><i class="fas fa-cart-shopping me-1 text-primary"></i> Current Ticket</span>
                                    <span class="badge bg-primary ms-1" id="adminCartItemsBadge">0</span>
                                </div>
                                <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none p-0 fw-bold" id="btnAdminClearCart">
                                    <i class="fas fa-trash-can me-1"></i> Clear
                                </button>
                            </div>

                            <!-- Cart Items -->
                            <div class="pos-cart-list" id="adminCartList">
                                <div class="pos-empty-cart" id="adminEmptyCart">
                                    <i class="fas fa-basket-shopping fa-2x mb-2 text-muted"></i>
                                    <div class="fw-bold">Ticket is empty</div>
                                    <div class="small">Click products or scan SKU to ring up.</div>
                                </div>
                            </div>

                            <!-- Customer Strip -->
                            <div class="pos-customer-strip">
                                <div class="row g-2">
                                    <div class="col-6">
                                        <input type="text" name="customer_name" id="adminCustName" class="form-control form-control-sm" placeholder="Walk-in Customer" value="Walk-in Customer">
                                    </div>
                                    <div class="col-6">
                                        <input type="text" name="customer_phone" id="adminCustPhone" class="form-control form-control-sm" placeholder="Phone / GST (opt)">
                                    </div>
                                </div>
                            </div>

                            <!-- Calculations -->
                            <div class="pos-calc-box">
                                <div class="pos-calc-row">
                                    <span>Subtotal</span>
                                    <strong id="adminSubtotalDisplay">{{ $currencySymbol }}0.00</strong>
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
                                        <input type="number" name="discount_amount" id="adminDiscountInput" class="form-control form-control-sm text-end" style="width: 75px; height: 26px; padding: 2px 6px;" value="0" min="0" step="0.01">
                                        <strong id="adminDiscountDisplay">-{{ $currencySymbol }}0.00</strong>
                                    </div>
                                </div>
                                <div class="pos-calc-row">
                                    <span>Estimated Tax ({{ $taxRate }}%)</span>
                                    <strong id="adminTaxDisplay">{{ $currencySymbol }}0.00</strong>
                                </div>
                                <div class="pos-calc-row grand-total">
                                    <span>Net Total</span>
                                    <strong id="adminGrandTotalDisplay">{{ $currencySymbol }}0.00</strong>
                                </div>
                            </div>

                            <!-- Payment Methods -->
                            <div class="pos-payment-methods">
                                <div class="pos-methods-grid">
                                    <div>
                                        <input type="radio" name="payment_method" value="cash" id="adminPayCash" class="pos-method-radio" checked>
                                        <label for="adminPayCash" class="pos-method-label">
                                            <i class="fas fa-money-bill-wave text-success"></i>
                                            <span>Cash</span>
                                        </label>
                                    </div>
                                    <div>
                                        <input type="radio" name="payment_method" value="upi" id="adminPayUpi" class="pos-method-radio">
                                        <label for="adminPayUpi" class="pos-method-label">
                                            <i class="fas fa-qrcode text-primary"></i>
                                            <span>UPI / QR</span>
                                        </label>
                                    </div>
                                    <div>
                                        <input type="radio" name="payment_method" value="card" id="adminPayCard" class="pos-method-radio">
                                        <label for="adminPayCard" class="pos-method-label">
                                            <i class="fas fa-credit-card text-info"></i>
                                            <span>Card</span>
                                        </label>
                                    </div>
                                    <div>
                                        <input type="radio" name="payment_method" value="split" id="adminPaySplit" class="pos-method-radio">
                                        <label for="adminPaySplit" class="pos-method-label">
                                            <i class="fas fa-calculator text-warning"></i>
                                            <span>Split</span>
                                        </label>
                                    </div>
                                </div>

                                <!-- Quick Cash Tender -->
                                <div class="pos-quick-tender" id="adminCashTenderBox">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <label class="small fw-bold text-success mb-0">Cash Tendered</label>
                                        <input type="number" name="paid_cash" id="adminCashTenderInput" class="form-control form-control-sm text-end" style="width: 100px; font-weight: 700;" placeholder="Amount">
                                    </div>
                                    <div class="pos-cash-presets">
                                        <button type="button" class="pos-cash-preset-btn" id="btnAdminExactCash">Exact</button>
                                        <button type="button" class="pos-cash-preset-btn" data-add="50">+50</button>
                                        <button type="button" class="pos-cash-preset-btn" data-add="100">+100</button>
                                        <button type="button" class="pos-cash-preset-btn" data-add="200">+200</button>
                                        <button type="button" class="pos-cash-preset-btn" data-add="500">+500</button>
                                        <button type="button" class="pos-cash-preset-btn" data-add="2000">+2000</button>
                                    </div>
                                    <div class="pos-change-due-box">
                                        <span>Change Due to Return:</span>
                                        <span id="adminChangeDueDisplay">{{ $currencySymbol }}0.00</span>
                                    </div>
                                </div>

                                <!-- Split Box -->
                                <div class="d-none mb-2" id="adminSplitBox">
                                    <div class="row g-1">
                                        <div class="col-6"><input type="number" name="paid_cash" class="form-control form-control-sm" placeholder="Cash" step="0.01"></div>
                                        <div class="col-6"><input type="number" name="paid_upi" class="form-control form-control-sm" placeholder="UPI" step="0.01"></div>
                                        <div class="col-6"><input type="number" name="paid_card" class="form-control form-control-sm" placeholder="Card" step="0.01"></div>
                                        <div class="col-6"><input type="number" name="paid_wallet" class="form-control form-control-sm" placeholder="Wallet" step="0.01"></div>
                                    </div>
                                </div>

                                <input type="hidden" name="notes" id="adminBillNotes" value="">

                                <button type="submit" class="pos-submit-btn" id="btnAdminSubmitOrder" @disabled(!$activeStore->is_open)>
                                    <i class="fas fa-print"></i>
                                    <span>Charge & Print Receipt (F9)</span>
                                </button>
                            </div>
                        </div>
                    </aside>
                </div>
            </form>
        @endif
    @else
        <!-- POS ANALYTICS & REPORTS MODE -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card p-3 h-100" style="border-left: 4px solid #10b981;">
                    <div class="text-muted fw-bold small text-uppercase">Today's POS Turnover</div>
                    <div class="h3 fw-bold mb-0 mt-1">{{ $currencySymbol }}{{ number_format($summary['today_revenue'], $currencyDecimals) }}</div>
                    <div class="small text-muted mt-1">{{ number_format($summary['today_orders']) }} counter sales today</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card p-3 h-100" style="border-left: 4px solid #3b82f6;">
                    <div class="text-muted fw-bold small text-uppercase">Total POS Turnover</div>
                    <div class="h3 fw-bold mb-0 mt-1">{{ $currencySymbol }}{{ number_format($summary['total_revenue'], $currencyDecimals) }}</div>
                    <div class="small text-muted mt-1">{{ number_format($summary['total_orders']) }} all-time counter orders</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card p-3 h-100" style="border-left: 4px solid #f59e0b;">
                    <div class="text-muted fw-bold small text-uppercase">Cash Collections</div>
                    <div class="h3 fw-bold mb-0 mt-1">{{ $currencySymbol }}{{ number_format($summary['cash_revenue'], $currencyDecimals) }}</div>
                    <div class="small text-muted mt-1">Cash drawer payments</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card p-3 h-100" style="border-left: 4px solid #8b5cf6;">
                    <div class="text-muted fw-bold small text-uppercase">Online / UPI Collections</div>
                    <div class="h3 fw-bold mb-0 mt-1">{{ $currencySymbol }}{{ number_format($summary['online_revenue'], $currencyDecimals) }}</div>
                    <div class="small text-muted mt-1">UPI, QR, and Card payments</div>
                </div>
            </div>
        </div>

        <!-- Filter Card -->
        <div class="card mb-4">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('admin.pos.index') }}" class="row g-3 align-items-end">
                    <input type="hidden" name="mode" value="analytics">
                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Service Channel</label>
                        <select name="service_type" class="form-select form-select-sm">
                            <option value="all" @selected($serviceType === 'all')>All Channels</option>
                            <option value="food" @selected($serviceType === 'food')>Food Delivery</option>
                            <option value="grocery" @selected($serviceType === 'grocery')>Hyperdash Grocery</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Filter by Store</label>
                        <select name="store_id" class="form-select form-select-sm">
                            <option value="">All Stores</option>
                            @foreach($stores as $s)
                                <option value="{{ $s->id }}" @selected($storeId === $s->id)>{{ $s->name }} ({{ ucfirst($s->service_type ?? 'food') }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-sm btn-primary w-100">
                            <i class="fas fa-filter me-1"></i> Apply Filter
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="row g-4">
            <!-- Recent POS Orders -->
            <div class="col-lg-8">
                <div class="card h-100">
                    <div class="card-header bg-transparent py-3">
                        <h5 class="mb-0 fw-bold">Recent POS Orders Stream</h5>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Store</th>
                                    <th>Customer</th>
                                    <th>Payment</th>
                                    <th class="text-end">Total</th>
                                    <th class="text-center">Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentOrders as $order)
                                    <tr>
                                        <td>
                                            <a href="{{ route('admin.orders.show', $order->id) }}" class="fw-bold text-decoration-none">
                                                #{{ $order->order_number }}
                                            </a>
                                            <div class="small text-muted">{{ $order->created_at?->diffForHumans() }}</div>
                                        </td>
                                        <td>
                                            <div class="fw-bold">{{ $order->restaurant?->name ?? 'Store N/A' }}</div>
                                            <span class="badge bg-light text-muted" style="font-size: 10px;">{{ ucfirst($order->service_type ?? 'food') }}</span>
                                        </td>
                                        <td>
                                            <div>{{ $order->customer_name ?: 'Walk-in' }}</div>
                                            <small class="text-muted">{{ $order->customer_phone ?: '-' }}</small>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary-subtle text-primary">{{ strtoupper($order->payment_method ?? 'CASH') }}</span>
                                        </td>
                                        <td class="text-end fw-bold">
                                            {{ $currencySymbol }}{{ number_format((float) $order->total, $currencyDecimals) }}
                                        </td>
                                        <td class="text-center">
                                            <a href="{{ route('admin.pos.index', ['receipt' => $order->id, 'mode' => 'terminal', 'store_id' => $order->restaurant_id]) }}" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Print Receipt">
                                                <i class="fas fa-receipt"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-5">No POS orders recorded yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Top Stores by POS Volume -->
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-transparent py-3">
                        <h5 class="mb-0 fw-bold">Top Counter Stores</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="list-group list-group-flush">
                            @forelse($topStores as $store)
                                <div class="list-group-item d-flex justify-content-between align-items-center py-3">
                                    <div>
                                        <div class="fw-bold">{{ $store->name }}</div>
                                        <small class="text-muted">{{ number_format($store->pos_orders_count) }} orders placed</small>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-bold text-success">{{ $currencySymbol }}{{ number_format((float) ($store->pos_revenue ?? 0), $currencyDecimals) }}</div>
                                    </div>
                                </div>
                            @empty
                                <div class="text-center text-muted py-5">No store counter data yet.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

<!-- Admin Held Bills Modal -->
<div class="modal fade" id="adminHeldModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 14px;">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fas fa-clock-rotate-left me-2 text-warning"></i> Held Bills Queue</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" id="adminHeldList"></div>
        </div>
    </div>
</div>

<!-- Thermal Receipt Modal -->
@if($receiptOrder)
<div class="modal fade" id="adminReceiptModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content" style="border-radius: 14px;">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold">Receipt #{{ $receiptOrder->order_number }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-2" id="adminThermalReceipt">
                <div class="thermal-receipt-paper">
                    <div class="text-center fw-bold" style="font-size: 14px;">{{ $receiptOrder->restaurant?->name ?? 'Store' }}</div>
                    <div class="text-center small">{{ $receiptOrder->restaurant?->address ?: 'Store Counter' }}</div>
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

@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    @if($mode === 'terminal' && $activeStore)
        const products = @json($productPayload);
        const productMap = new Map(products.map(p => [String(p.id), p]));
        const currency = @json($currencySymbol);
        const decimals = Number(@json($currencyDecimals));
        const taxRate = Number(@json($taxRate));
        const heldStorageKey = 'admin_pos_held_{{ $activeStore->id }}';

        // Cart state
        const cart = new Map();

        // DOM elements
        const searchInput = document.getElementById('adminPosSearchInput');
        const categoryTabs = document.getElementById('adminCategoryTabs');
        const cardsContainer = document.getElementById('adminProductCards');
        const cartList = document.getElementById('adminCartList');
        const emptyCart = document.getElementById('adminEmptyCart');
        const cartBadge = document.getElementById('adminCartItemsBadge');
        const hiddenContainer = document.getElementById('adminHiddenItemsContainer');

        const custNameInput = document.getElementById('adminCustName');
        const custPhoneInput = document.getElementById('adminCustPhone');
        const discountInput = document.getElementById('adminDiscountInput');
        const subtotalDisplay = document.getElementById('adminSubtotalDisplay');
        const discountDisplay = document.getElementById('adminDiscountDisplay');
        const taxDisplay = document.getElementById('adminTaxDisplay');
        const grandTotalDisplay = document.getElementById('adminGrandTotalDisplay');
        const submitBtn = document.getElementById('btnAdminSubmitOrder');

        const cashTenderBox = document.getElementById('adminCashTenderBox');
        const cashTenderInput = document.getElementById('adminCashTenderInput');
        const changeDueDisplay = document.getElementById('adminChangeDueDisplay');
        const splitBox = document.getElementById('adminSplitBox');

        function money(val) {
            return currency + Number(val || 0).toFixed(decimals);
        }

        function calculateBill() {
            const subtotal = Array.from(cart.values()).reduce((sum, item) => sum + (item.product.price * item.quantity), 0);
            const discountVal = Math.min(Number(discountInput.value || 0), subtotal);
            const taxable = Math.max(0, subtotal - discountVal);
            const tax = taxable * (taxRate / 100);
            const total = taxable + tax;
            return { subtotal, discount: discountVal, tax, total };
        }

        function renderCart() {
            const items = Array.from(cart.values());
            const bill = calculateBill();

            emptyCart.classList.toggle('d-none', items.length > 0);
            cartList.querySelectorAll('.pos-cart-row').forEach(el => el.remove());
            hiddenContainer.innerHTML = '';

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
                    <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1 btn-remove-item" data-id="${item.product.id}">
                        <i class="fas fa-xmark"></i>
                    </button>
                `;
                cartList.appendChild(row);

                hiddenContainer.insertAdjacentHTML('beforeend', `
                    <input type="hidden" name="items[${idx}][id]" value="${item.product.id}">
                    <input type="hidden" name="items[${idx}][quantity]" value="${item.quantity}">
                `);
            });

            cartBadge.textContent = totalQty;
            subtotalDisplay.textContent = money(bill.subtotal);
            discountDisplay.textContent = '-' + money(bill.discount);
            taxDisplay.textContent = money(bill.tax);
            grandTotalDisplay.textContent = money(bill.total);

            // Card badges
            document.querySelectorAll('.pos-item-card').forEach(card => {
                const pid = card.dataset.id;
                const inCart = cart.get(pid);
                const badge = document.getElementById('adminCardBadge_' + pid);
                if (inCart && inCart.quantity > 0) {
                    card.classList.add('has-cart-qty');
                    if (badge) badge.textContent = inCart.quantity;
                } else {
                    card.classList.remove('has-cart-qty');
                    if (badge) badge.textContent = '0';
                }
            });

            // Update cash change
            updateChange(bill.total);
            submitBtn.disabled = items.length === 0 || @json(!$activeStore->is_open);
        }

        function updateChange(total) {
            const given = Number(cashTenderInput.value || 0);
            changeDueDisplay.textContent = money(Math.max(0, given - total));
        }

        function addToCart(productId) {
            const product = productMap.get(String(productId));
            if (!product) return;

            const existing = cart.get(String(productId)) || { product, quantity: 0 };
            const nextQty = existing.quantity + 1;

            if (product.track_inventory && nextQty > product.stock_quantity) {
                alert(`Stock limit reached! Only ${product.stock_quantity} available.`);
                return;
            }

            cart.set(String(productId), { product, quantity: nextQty });
            renderCart();
        }

        function updateQty(productId, qty) {
            const existing = cart.get(String(productId));
            if (!existing) return;

            if (qty <= 0) {
                cart.delete(String(productId));
            } else {
                if (existing.product.track_inventory && qty > existing.product.stock_quantity) {
                    alert(`Stock limit reached! Only ${existing.product.stock_quantity} available.`);
                    return;
                }
                cart.set(String(productId), { product: existing.product, quantity: qty });
            }
            renderCart();
        }

        // Event Listeners
        cardsContainer.addEventListener('click', function (e) {
            const card = e.target.closest('.pos-item-card');
            if (card && !card.classList.contains('is-disabled')) {
                addToCart(card.dataset.id);
            }
        });

        cartList.addEventListener('click', function (e) {
            const inc = e.target.closest('.btn-qty-inc');
            const dec = e.target.closest('.btn-qty-dec');
            const rem = e.target.closest('.btn-remove-item');

            if (inc) updateQty(inc.dataset.id, (cart.get(inc.dataset.id)?.quantity || 0) + 1);
            if (dec) updateQty(dec.dataset.id, (cart.get(dec.dataset.id)?.quantity || 0) - 1);
            if (rem) updateQty(rem.dataset.id, 0);
        });

        searchInput.addEventListener('input', function () {
            const q = this.value.toLowerCase().trim();
            document.querySelectorAll('.pos-item-card').forEach(card => {
                card.style.display = card.dataset.search.includes(q) ? '' : 'none';
            });
        });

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

        document.getElementById('btnAdminClearCart').addEventListener('click', function () {
            if (cart.size > 0 && confirm('Clear all items from ticket?')) {
                cart.clear();
                renderCart();
            }
        });

        // Discount buttons
        document.querySelectorAll('.pos-discount-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const pct = Number(this.dataset.pct || 0);
                const subtotal = Array.from(cart.values()).reduce((sum, item) => sum + (item.product.price * item.quantity), 0);
                discountInput.value = (Math.round((subtotal * (pct / 100)) * 100) / 100).toFixed(2);
                renderCart();
            });
        });
        discountInput.addEventListener('input', renderCart);

        // Payment method toggle
        document.querySelectorAll('input[name="payment_method"]').forEach(r => {
            r.addEventListener('change', function () {
                cashTenderBox.classList.toggle('d-none', this.value !== 'cash');
                splitBox.classList.toggle('d-none', this.value !== 'split');
                if (this.value === 'cash') {
                    const bill = calculateBill();
                    cashTenderInput.value = bill.total.toFixed(decimals);
                    updateChange(bill.total);
                }
            });
        });

        document.getElementById('btnAdminExactCash').addEventListener('click', function () {
            const bill = calculateBill();
            cashTenderInput.value = bill.total.toFixed(decimals);
            updateChange(bill.total);
        });

        document.querySelectorAll('.pos-cash-preset-btn[data-add]').forEach(btn => {
            btn.addEventListener('click', function () {
                const add = Number(this.dataset.add || 0);
                const current = Number(cashTenderInput.value || 0);
                cashTenderInput.value = (current + add).toFixed(decimals);
                updateChange(calculateBill().total);
            });
        });

        cashTenderInput.addEventListener('input', () => updateChange(calculateBill().total));

        // Held Bills
        function getHeld() {
            try { return JSON.parse(localStorage.getItem(heldStorageKey) || '[]'); } catch (e) { return []; }
        }
        function saveHeld(bills) {
            localStorage.setItem(heldStorageKey, JSON.stringify(bills));
            document.getElementById('adminHeldCount').textContent = bills.length;
        }
        document.getElementById('adminHeldCount').textContent = getHeld().length;

        document.getElementById('btnAdminNewBill').addEventListener('click', function () {
            if (cart.size > 0 && !confirm('Start a fresh bill?')) return;
            cart.clear();
            custNameInput.value = 'Walk-in Customer';
            custPhoneInput.value = '';
            discountInput.value = '0';
            cashTenderInput.value = '';
            renderCart();
            searchInput.focus();
        });

        document.getElementById('btnAdminHoldBill').addEventListener('click', function () {
            if (cart.size === 0) { alert('Add items before holding.'); return; }
            const held = getHeld();
            held.push({
                id: Date.now(),
                customer: custNameInput.value || 'Walk-in Customer',
                phone: custPhoneInput.value || '',
                items: Array.from(cart.values()).map(i => ({ id: i.product.id, quantity: i.quantity })),
                discount: discountInput.value || '0',
                time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }),
            });
            saveHeld(held);
            cart.clear();
            renderCart();
            alert('Bill held successfully.');
        });

        const adminHeldModal = new bootstrap.Modal(document.getElementById('adminHeldModal'));
        document.getElementById('btnAdminRecallBills').addEventListener('click', function () {
            const bills = getHeld();
            const list = document.getElementById('adminHeldList');
            if (bills.length === 0) {
                list.innerHTML = '<div class="text-center py-4 text-muted">No held tickets in queue.</div>';
            } else {
                list.innerHTML = bills.map((b, idx) => `
                    <div class="d-flex align-items-center justify-content-between p-2 mb-2 border rounded">
                        <div>
                            <div class="fw-bold">${b.customer} (${b.items.length} items)</div>
                            <small class="text-muted">Held at ${b.time}</small>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-success btn-admin-restore-held" data-idx="${idx}">Restore</button>
                            <button type="button" class="btn btn-sm btn-outline-danger btn-admin-delete-held" data-idx="${idx}">Delete</button>
                        </div>
                    </div>
                `).join('');
            }
            adminHeldModal.show();
        });

        document.getElementById('adminHeldList').addEventListener('click', function (e) {
            const res = e.target.closest('.btn-admin-restore-held');
            const del = e.target.closest('.btn-admin-delete-held');
            const bills = getHeld();

            if (res) {
                const idx = Number(res.dataset.idx);
                const ticket = bills[idx];
                if (ticket) {
                    cart.clear();
                    ticket.items.forEach(it => {
                        const p = productMap.get(String(it.id));
                        if (p) cart.set(String(p.id), { product: p, quantity: it.quantity });
                    });
                    custNameInput.value = ticket.customer;
                    custPhoneInput.value = ticket.phone;
                    discountInput.value = ticket.discount;
                    bills.splice(idx, 1);
                    saveHeld(bills);
                    renderCart();
                    adminHeldModal.hide();
                }
            } else if (del) {
                const idx = Number(del.dataset.idx);
                bills.splice(idx, 1);
                saveHeld(bills);
                document.getElementById('btnAdminRecallBills').click();
            }
        });

        // Shortcuts
        document.addEventListener('keydown', function (e) {
            if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey) return;
            if (e.key === 'F1') { e.preventDefault(); document.getElementById('btnAdminNewBill').click(); }
            else if (e.key === 'F2') { e.preventDefault(); document.getElementById('btnAdminHoldBill').click(); }
            else if (e.key === 'F4') { e.preventDefault(); searchInput.focus(); searchInput.select(); }
            else if (e.key === 'F9') { e.preventDefault(); document.getElementById('adminPosForm').requestSubmit(); }
        });

        // Form Submit
        document.getElementById('adminPosForm').addEventListener('submit', function (e) {
            if (cart.size === 0) {
                e.preventDefault();
                alert('Add at least one item before charging ticket.');
                return;
            }
        });

        // Initial render
        renderCart();
    @endif

    @if($receiptOrder)
        const receiptModal = new bootstrap.Modal(document.getElementById('adminReceiptModal'));
        receiptModal.show();
    @endif
});
</script>
@endsection

