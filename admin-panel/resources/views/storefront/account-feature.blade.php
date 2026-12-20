@extends('storefront.layout')

@section('title', ($pageTitle ?? trans_key('storefront.pageTitles.account')).' - '.config('app.name', 'HyperLocal'))

@section('content')
<style>
/* ==========================================
   ACCOUNT PAGE - MATCHING HOME DESIGN
   ========================================== */
:root {
    --fm-primary: #2daa37;
    --fm-primary-dark: #1e8a2a;
    --fm-primary-light: #e8f5e9;
    --fm-secondary: #ff6b00;
    --fm-accent: #ffc107;
    --fm-bg: #f5f7f8;
    --fm-card-bg: #ffffff;
    --fm-text: #1a1a2e;
    --fm-text-secondary: #6b7280;
    --fm-text-light: #9ca3af;
    --fm-border: #e5e7eb;
    --fm-shadow: 0 2px 8px rgba(0,0,0,0.06);
    --fm-shadow-lg: 0 8px 30px rgba(0,0,0,0.12);
    --fm-radius: 10px;
    --fm-radius-sm: 6px;
    --fm-radius-full: 9999px;
    --fm-transition: 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    --fm-safe-top: env(safe-area-inset-top, 0px);
    --fm-safe-bottom: env(safe-area-inset-bottom, 0px);
}

.fm-account-page {
    background: var(--fm-bg);
    min-height: 100vh;
    padding-bottom: calc(70px + var(--fm-safe-bottom));
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}

.fm-account-page * {
    box-sizing: border-box;
}

.fm-account-container {
    max-width: 480px;
    margin: 0 auto;
    padding: 0 12px;
}

/* ==========================================
   BREADCRUMB
   ========================================== */
.fm-account-breadcrumb {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 12px 0 8px;
    font-size: 12px;
    color: var(--fm-text-secondary);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}

.fm-account-breadcrumb::-webkit-scrollbar {
    display: none;
}

.fm-account-breadcrumb a {
    color: var(--fm-primary);
    text-decoration: none;
    white-space: nowrap;
}

.fm-account-breadcrumb a:hover {
    text-decoration: underline;
}

.fm-account-breadcrumb span {
    color: var(--fm-text-light);
    white-space: nowrap;
}

.fm-account-breadcrumb strong {
    font-weight: 600;
    color: var(--fm-text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* ==========================================
   HERO HEADER
   ========================================== */
.fm-account-hero {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 16px 18px;
    box-shadow: var(--fm-shadow);
    margin-bottom: 12px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
}

.fm-account-hero div span {
    font-size: 11px;
    color: var(--fm-text-light);
    text-transform: uppercase;
    letter-spacing: 0.3px;
    display: block;
}

.fm-account-hero div h1 {
    font-size: 20px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 2px 0 4px;
}

.fm-account-hero div p {
    font-size: 13px;
    color: var(--fm-text-secondary);
    margin: 0;
}

.fm-account-hero a {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-primary);
    text-decoration: none;
    flex-shrink: 0;
    padding-top: 2px;
}

.fm-account-hero a:hover {
    text-decoration: underline;
}

/* ==========================================
   PANEL
   ========================================== */
.fm-account-panel {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 14px 16px;
    box-shadow: var(--fm-shadow);
    margin-bottom: 12px;
}

.fm-account-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
}

.fm-account-panel-head div h2 {
    font-size: 17px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0;
}

.fm-account-panel-head div p {
    font-size: 12px;
    color: var(--fm-text-secondary);
    margin: 0;
}

/* ==========================================
   PRODUCT GRID
   ========================================== */
.fm-account-product-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
}

/* ==========================================
   PRODUCT CARD - Compact 3-column
   ========================================== */
.fm-product-card {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 8px;
    box-shadow: var(--fm-shadow);
    transition: transform var(--fm-transition), box-shadow var(--fm-transition);
    position: relative;
    display: flex;
    flex-direction: column;
}

.fm-product-card:active {
    transform: scale(0.97);
}

/* Thumbnail */
.fm-product-thumb {
    position: relative;
    border-radius: var(--fm-radius-sm);
    overflow: hidden;
    background: var(--fm-bg);
    aspect-ratio: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 4px;
}

.fm-product-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.fm-product-placeholder {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    background: var(--fm-bg);
    color: var(--fm-text-light);
}

.fm-product-placeholder span {
    font-size: 24px;
    font-weight: 700;
    color: var(--fm-primary);
}

.fm-product-placeholder small {
    font-size: 10px;
    margin-top: 2px;
}

/* Discount Badge on Image */
.fm-product-discount {
    position: absolute;
    top: 4px;
    left: 4px;
    background: var(--fm-secondary);
    color: white;
    font-size: 8px;
    font-weight: 700;
    padding: 1px 6px;
    border-radius: var(--fm-radius-sm);
    line-height: 1.3;
    z-index: 2;
}

.fm-product-discount small {
    font-weight: 400;
    font-size: 7px;
    margin-left: 1px;
}

/* Product Name */
.fm-product-name {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-text);
    margin: 0 0 1px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    text-decoration: none;
    line-height: 1.3;
    min-height: 30px;
}

/* Unit */
.fm-product-unit {
    font-size: 10px;
    color: var(--fm-text-light);
    margin: 0 0 3px;
    display: -webkit-box;
    -webkit-line-clamp: 1;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

/* Rating Row */
.fm-product-rating-row {
    display: flex;
    align-items: center;
    gap: 4px;
    margin: 1px 0 3px;
}

.fm-product-stars {
    display: flex;
    align-items: center;
    gap: 2px;
    color: #f59e0b;
    font-weight: 600;
    font-size: 10px;
}

.fm-product-stars svg {
    width: 10px;
    height: 10px;
}

.fm-product-stars strong {
    color: var(--fm-text);
}

.fm-product-reviews {
    font-size: 9px;
    color: var(--fm-text-light);
}

/* Footer - Price & Add */
.fm-product-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 4px;
    margin-top: auto;
    padding-top: 3px;
}

.fm-product-price {
    display: flex;
    align-items: baseline;
    gap: 4px;
    flex-wrap: wrap;
}

.fm-product-price strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--fm-text);
}

.fm-product-price small {
    font-size: 10px;
    color: var(--fm-text-light);
    text-decoration: line-through;
}

/* Add Button */
.fm-product-add {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--fm-primary);
    color: white;
    border: none;
    font-size: 16px;
    font-weight: 300;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    transition: background var(--fm-transition), transform var(--fm-transition);
}

.fm-product-add:active {
    transform: scale(0.9);
}

.fm-product-add.is-out {
    background: var(--fm-text-light);
    cursor: not-allowed;
}

.fm-product-add .fm-add-label {
    font-size: 16px;
    font-weight: 300;
    line-height: 1;
}

.fm-product-add .fm-add-check {
    font-size: 12px;
    font-weight: 700;
    display: none;
}

.fm-product-add.is-added .fm-add-label {
    display: none;
}

.fm-product-add.is-added .fm-add-check {
    display: inline;
}

/* Stepper */
.fm-product-stepper {
    display: flex;
    align-items: center;
    gap: 2px;
    background: var(--fm-primary-light);
    border-radius: var(--fm-radius-full);
    padding: 1px;
    height: 28px;
}

.fm-stepper-btn {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    border: none;
    background: transparent;
    color: var(--fm-primary);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}

.fm-stepper-btn svg {
    width: 14px;
    height: 14px;
}

.fm-product-stepper strong {
    font-size: 12px;
    font-weight: 700;
    color: var(--fm-text);
    min-width: 16px;
    text-align: center;
}

/* ==========================================
   STAT GRID
   ========================================== */
.fm-account-stats {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

.fm-account-stats article {
    background: var(--fm-bg);
    border-radius: var(--fm-radius);
    padding: 14px 16px;
    text-align: center;
}

.fm-account-stats article span {
    font-size: 11px;
    color: var(--fm-text-light);
    text-transform: uppercase;
    letter-spacing: 0.3px;
    display: block;
}

.fm-account-stats article strong {
    font-size: 22px;
    font-weight: 800;
    color: var(--fm-primary);
    display: block;
    margin-top: 2px;
}

/* ==========================================
   EMPTY STATE
   ========================================== */
.fm-account-empty {
    text-align: center;
    padding: 40px 20px;
}

.fm-account-empty h3 {
    font-size: 18px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0 0 6px;
}

.fm-account-empty p {
    font-size: 13px;
    color: var(--fm-text-secondary);
    margin: 0 0 14px;
}

.fm-account-empty a {
    display: inline-block;
    padding: 10px 24px;
    border-radius: var(--fm-radius-full);
    background: var(--fm-primary);
    color: white;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background var(--fm-transition);
}

.fm-account-empty a:hover {
    background: var(--fm-primary-dark);
}

/* ==========================================
   RESPONSIVE
   ========================================== */
@media (max-width: 380px) {
    .fm-account-container { padding: 0 8px; }
    .fm-account-product-grid { gap: 6px; }
    .fm-product-card { padding: 6px; }
    .fm-product-name { font-size: 11px; min-height: 26px; }
    .fm-product-price strong { font-size: 12px; }
    .fm-product-add { width: 24px; height: 24px; font-size: 14px; }
    .fm-product-stepper { height: 24px; }
    .fm-stepper-btn { width: 20px; height: 20px; }
    .fm-stepper-btn svg { width: 12px; height: 12px; }
    .fm-product-stepper strong { font-size: 11px; min-width: 14px; }
    .fm-account-hero div h1 { font-size: 17px; }
    .fm-account-stats { grid-template-columns: 1fr; }
}

@media (min-width: 481px) {
    .fm-account-container { max-width: 600px; padding: 0 16px; }
    .fm-account-product-grid { gap: 12px; }
    .fm-product-card { padding: 10px; }
}

@media (min-width: 901px) {
    .fm-account-page {
        padding: 24px 0 96px;
    }

    .fm-account-container {
        width: min(1280px, calc(100vw - 96px));
        max-width: none;
        margin: 0 auto;
        padding: 0;
    }
}</style>

<div class="fm-account-page" role="main">
    @php
        $storefrontQuery = array_filter(['zone' => $selectedZone?->slug, 'service' => $selectedService ?? null]);
        $featureLabel = \Illuminate\Support\Str::headline($feature);
    @endphp

    <div class="fm-account-container">
        {{-- ===== BREADCRUMB ===== --}}
        <nav class="fm-account-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('storefront.home', $storefrontQuery) }}">Home</a>
            <span>/</span>
            <a href="{{ route('storefront.profile') }}">Profile</a>
            <span>/</span>
            <strong>{{ $featureLabel }}</strong>
        </nav>

        {{-- ===== HERO HEADER ===== --}}
        <header class="fm-account-hero">
            <div>
                <span>Account</span>
                <h1>{{ $featureLabel }}</h1>
                <p>Manage the account information available for your profile.</p>
            </div>
            <a href="{{ route('storefront.support') }}">Need help?</a>
        </header>

        {{-- ===== CONTENT ===== --}}
        <section class="fm-account-panel">
            @if($feature === 'wishlist')
                <div class="fm-account-panel-head">
                    <div>
                        <h2>Wishlist</h2>
                        <p>{{ $wishlistProducts->count() }} saved products</p>
                    </div>
                </div>
                @if($wishlistProducts->count())
                    <div class="fm-account-product-grid">
                        @foreach($wishlistProducts as $product)
                            @php
                                $productImages = \App\Support\StorefrontPresenter::productImages($product);
                                $image = $productImages[0] ?? null;
                                $defaultVariant = $product->variants->firstWhere('is_default', true) ?: $product->variants->first();
                                $price = $defaultVariant?->price ?? $product->base_price;
                                $comparePrice = $defaultVariant?->compare_price ?? $product->compare_price;
                                $hasDiscount = $comparePrice && (float) $comparePrice > (float) $price;
                                $discountPercent = $hasDiscount ? (int) round((((float) $comparePrice - (float) $price) / (float) $comparePrice) * 100) : null;
                                $productUrl = route('storefront.products.show', ['product' => $product] + $storefrontQuery);
                                $ratingCount = (int) ($product->reviews_count ?? $product->reviews?->count() ?? 0);
                                $ratingAverage = (float) ($product->reviews_avg_rating ?? 0);
                                $rating = $ratingAverage > 0 && $ratingCount > 0 ? number_format($ratingAverage, 1) : null;
                                $hasStock = ! $product->track_inventory || $product->available_quantity === null || (int) $product->available_quantity > 0;
                                $variantLabel = $defaultVariant?->name ?: ($product->short_description ?: '1 unit');
                                $cartKey = $product->id . ':' . ($defaultVariant?->id ?? 0);
                                $cartEntry = $cartLookup[$cartKey] ?? null;
                                $quantity = (int) data_get($cartEntry, 'quantity', 0);
                                $cartItemId = data_get($cartEntry, 'cart_item_id');
                            @endphp
                            <article class="fm-product-card" 
                                     data-product-card 
                                     data-product-id="{{ $product->id }}"
                                     data-variant-id="{{ $defaultVariant?->id ?? '' }}"
                                     data-cart-item-id="{{ $cartItemId ?? '' }}"
                                     data-quantity="{{ $quantity }}">

                                <a href="{{ $productUrl }}" class="fm-product-thumb" aria-label="{{ $product->name }}">
                                    @if($image)
                                        <img src="{{ $image }}" alt="{{ $product->name }}" loading="lazy" width="200" height="200">
                                    @else
                                        <div class="fm-product-placeholder">
                                            <span>{{ Str::upper(Str::substr($product->name, 0, 1)) }}</span>
                                            <small>{{ $product->category?->name ?? trans_key('storefront.fallbacks.product') }}</small>
                                        </div>
                                    @endif
                                    
                                    @if($discountPercent)
                                        <span class="fm-product-discount">{{ $discountPercent }}%<small>OFF</small></span>
                                    @endif
                                </a>

                                <a href="{{ $productUrl }}" class="fm-product-name">{{ Str::limit($product->name, 28) }}</a>
                                
                                <div class="fm-product-unit">{{ $variantLabel }}</div>

                                @if($rating)
                                    <div class="fm-product-rating-row">
                                        <span class="fm-product-stars">
                                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" fill="#f59e0b"/>
                                            </svg>
                                            <strong>{{ $rating }}</strong>
                                        </span>
                                        <span class="fm-product-reviews">({{ $ratingCount }})</span>
                                    </div>
                                @endif

                                <div class="fm-product-footer">
                                    <div class="fm-product-price">
                                        <strong>{{ \App\Support\StorefrontPresenter::money($price) }}</strong>
                                        @if($hasDiscount)
                                            <small>{{ \App\Support\StorefrontPresenter::money($comparePrice) }}</small>
                                        @endif
                                    </div>

                                    @if(! $product->is_active || ! $hasStock)
                                        <button type="button" class="fm-product-add is-out" disabled>×</button>
                                    @else
                                        <div class="fm-product-actions" data-product-actions>
                                            @if($quantity > 0 && $cartItemId)
                                                <div class="fm-product-stepper" data-cart-stepper>
                                                    <button type="button" class="fm-stepper-btn" data-cart-decrement data-cart-item-id="{{ $cartItemId }}" data-product-id="{{ $product->id }}" data-variant-id="{{ $defaultVariant?->id ?? '' }}" aria-label="Decrease">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                                            <line x1="5" y1="12" x2="19" y2="12"/>
                                                        </svg>
                                                    </button>
                                                    <strong data-cart-quantity>{{ $quantity }}</strong>
                                                    <button type="button" class="fm-stepper-btn" data-cart-increment data-cart-item-id="{{ $cartItemId }}" data-product-id="{{ $product->id }}" data-variant-id="{{ $defaultVariant?->id ?? '' }}" aria-label="Increase">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                                            <line x1="12" y1="5" x2="12" y2="19"/>
                                                            <line x1="5" y1="12" x2="19" y2="12"/>
                                                        </svg>
                                                    </button>
                                                </div>
                                            @else
                                                <button type="button" class="fm-product-add" data-add-to-cart data-product-id="{{ $product->id }}" data-variant-id="{{ $defaultVariant?->id ?? '' }}" aria-label="Add to cart">
                                                    <span class="fm-add-label">+</span>
                                                    <span class="fm-add-check">✓</span>
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="fm-account-empty">
                        <h3>Your wishlist is empty</h3>
                        <p>Save products from the product page.</p>
                        <a href="{{ route('storefront.search', $storefrontQuery) }}">Browse products</a>
                    </div>
                @endif

            @elseif($feature === 'addresses')
                <div class="fm-account-empty">
                    <h3>Manage delivery location</h3>
                    <p>Choose or update your active delivery location from the home screen.</p>
                    <a href="{{ route('storefront.home', array_merge($storefrontQuery, ['manage_location' => 1])) }}">Manage location</a>
                </div>

            @elseif($feature === 'referral')
                <div class="fm-account-panel-head">
                    <div>
                        <h2>Referral rewards</h2>
                        <p>Earn rewards by inviting friends</p>
                    </div>
                </div>
                <div class="fm-account-stats">
                    <article>
                        <span>Rewards earned</span>
                        <strong>{{ \App\Support\StorefrontPresenter::money(data_get($customerMeta, 'referral.earned_amount', 0)) }}</strong>
                    </article>
                    <article>
                        <span>Pending rewards</span>
                        <strong>{{ \App\Support\StorefrontPresenter::money(data_get($customerMeta, 'referral.pending_rewards', 0)) }}</strong>
                    </article>
                </div>

            @elseif($feature === 'prescriptions')
                <div class="fm-account-empty">
                    <h3>Prescriptions</h3>
                    <p>Prescription uploads will appear here when pharmacy ordering needs them.</p>
                    <a href="{{ route('storefront.search', array_merge($storefrontQuery, ['service' => 'pharmacy'])) }}">Browse pharmacy</a>
                </div>

            @else
                <div class="fm-account-empty">
                    <h3>{{ $featureLabel }}</h3>
                    <p>No saved information is available for this account area yet.</p>
                    <a href="{{ route('storefront.profile') }}">Back to profile</a>
                </div>
            @endif
        </section>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // ==========================================
    // TOAST
    // ==========================================
    function showToast(message, type = 'info', duration = 3000) {
        const container = document.getElementById('toast-container');
        if (!container) {
            const newContainer = document.createElement('div');
            newContainer.id = 'toast-container';
            document.body.appendChild(newContainer);
            return showToast(message, type, duration);
        }
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        const icons = { success: 'fa-check-circle', error: 'fa-exclamation-circle', warning: 'fa-triangle-exclamation', info: 'fa-info-circle' };
        toast.innerHTML = `
            <i class="fas ${icons[type] || icons.info}"></i>
            <span>${message}</span>
            <button onclick="this.closest('.toast').remove()"><i class="fas fa-times"></i></button>
        `;
        container.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add('show'));
        setTimeout(() => { toast.classList.remove('show'); setTimeout(() => toast.remove(), 400); }, duration);
    }

    window.showToast = showToast;

    // ==========================================
    // UPDATE CART BADGE
    // ==========================================
    function updateCartBadge(count) {
        const total = Number(count || 0);
        document.querySelectorAll('[data-storefront-cart-badge]').forEach((badge) => {
            badge.textContent = total;
            badge.hidden = total <= 0;
        });
        document.querySelectorAll('[data-storefront-cart-dot]').forEach((dot) => {
            dot.hidden = total <= 0;
        });
    }

    // ==========================================
    // ADD TO CART
    // ==========================================
    document.addEventListener('click', async function(e) {
        const addBtn = e.target.closest('[data-add-to-cart]');
        if (!addBtn) return;
        e.preventDefault();
        e.stopPropagation();

        const productId = addBtn.dataset.productId;
        const variantId = addBtn.dataset.variantId;
        const card = addBtn.closest('[data-product-card]');
        const addLabel = addBtn.querySelector('.fm-add-label');
        const checkLabel = addBtn.querySelector('.fm-add-check');

        try {
            if (addLabel) addLabel.style.display = 'none';
            if (checkLabel) checkLabel.style.display = 'inline';
            addBtn.classList.add('is-added');

            const response = await fetch('{{ route('storefront.cart.items.store') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ product_id: productId, product_variant_id: variantId, quantity: 1 })
            });

            const data = await response.json();

            if (response.status === 401 && data.login_url) {
                window.location.href = data.login_url;
                return;
            }

            if (response.ok && data.success) {
                updateCartBadge(data.cart_count || 0);

                const actions = card?.querySelector('[data-product-actions]');
                if (actions) {
                    const cartItemId = data.cart_item_id || data.data?.cart_item_id || '';
                    actions.innerHTML = `
                        <div class="fm-product-stepper" data-cart-stepper>
                            <button type="button" class="fm-stepper-btn" data-cart-decrement data-cart-item-id="${cartItemId}" data-product-id="${productId}" data-variant-id="${variantId}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            </button>
                            <strong data-cart-quantity>1</strong>
                            <button type="button" class="fm-stepper-btn" data-cart-increment data-cart-item-id="${cartItemId}" data-product-id="${productId}" data-variant-id="${variantId}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            </button>
                        </div>
                    `;
                    bindStepperEvents(actions);
                }

                showToast('Added to cart!', 'success');
                setTimeout(() => {
                    if (addLabel) addLabel.style.display = 'inline';
                    if (checkLabel) checkLabel.style.display = 'none';
                    addBtn.classList.remove('is-added');
                }, 1500);
            } else {
                showToast(data.message || 'Failed to add', 'error');
                if (addLabel) addLabel.style.display = 'inline';
                if (checkLabel) checkLabel.style.display = 'none';
                addBtn.classList.remove('is-added');
            }
        } catch (error) {
            showToast('Network error', 'error');
            if (addLabel) addLabel.style.display = 'inline';
            if (checkLabel) checkLabel.style.display = 'none';
            addBtn.classList.remove('is-added');
        }
    });

    // ==========================================
    // STEPPER EVENTS
    // ==========================================
    function bindStepperEvents(container) {
        const decrement = container.querySelector('[data-cart-decrement]');
        const increment = container.querySelector('[data-cart-increment]');
        if (decrement) decrement.addEventListener('click', function(e) { e.preventDefault(); handleQuantityChange(this, -1); });
        if (increment) increment.addEventListener('click', function(e) { e.preventDefault(); handleQuantityChange(this, 1); });
    }

    async function handleQuantityChange(button, delta) {
        const stepper = button.closest('[data-cart-stepper]');
        const quantityDisplay = stepper?.querySelector('[data-cart-quantity]');
        const cartItemId = button.dataset.cartItemId;
        const productId = button.dataset.productId;
        const variantId = button.dataset.variantId;
        const card = button.closest('[data-product-card]');

        let current = parseInt(quantityDisplay?.textContent || 0);
        let newQty = Math.max(0, current + delta);

        if (newQty === 0) {
            try {
                const response = await fetch(`/cart/items/${cartItemId}`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });
                if (response.ok) {
                    const data = await response.json();
                    updateCartBadge(data.cart_count || 0);
                    const actions = card?.querySelector('[data-product-actions]');
                    if (actions) {
                        actions.innerHTML = `
                            <button type="button" class="fm-product-add" data-add-to-cart data-product-id="${productId}" data-variant-id="${variantId}">
                                <span class="fm-add-label">+</span>
                                <span class="fm-add-check">✓</span>
                            </button>
                        `;
                    }
                    showToast('Removed from cart', 'success');
                }
            } catch (error) { showToast('Failed to update', 'error'); }
            return;
        }

        if (quantityDisplay) quantityDisplay.textContent = newQty;

        try {
            const response = await fetch(`/cart/items/${cartItemId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ quantity: newQty })
            });
            if (response.ok) {
                const data = await response.json();
                updateCartBadge(data.cart_count || 0);
            }
        } catch (error) { showToast('Failed to update', 'error'); }
    }

    // ==========================================
    // BIND EXISTING STEPPERS
    // ==========================================
    document.querySelectorAll('[data-cart-stepper]').forEach((stepper) => {
        bindStepperEvents(stepper.parentElement || stepper);
    });
});
</script>
@endsection
