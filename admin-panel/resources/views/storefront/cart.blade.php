{{-- resources/views/storefront/cart.blade.php --}}
@extends('storefront.layout')

@section('title', trans_key('storefront.pageTitles.cart').' - '.config('app.name', 'FreshMart'))
@section('body_class', 'sf-app-cart-body')

@section('content')
@php
    $items = collect($cart?->items ?? [])->filter(function ($item) {
        return $item->product && (int) ($item->quantity ?? 0) > 0;
    })->values();
    $hasCartItems = $items->isNotEmpty();
    $summary = $hasCartItems ? ($summary ?? []) : [];
    $subtotal = $hasCartItems ? (float) data_get($summary, 'subtotal', 0) : 0.0;
    $discount = $hasCartItems ? (float) data_get($summary, 'discount_total', data_get($summary, 'coupon_discount_total', 0)) : 0.0;
    $couponDiscount = $hasCartItems ? (float) data_get($summary, 'coupon_discount_total', 0) : 0.0;
    $comboDiscount = $hasCartItems ? (float) data_get($summary, 'combo_discount_total', 0) : 0.0;
    $deliveryFee = $hasCartItems ? (float) data_get($summary, 'delivery_fee', 0) : 0.0;
    $platformFee = $hasCartItems ? (float) data_get($summary, 'platform_fee', 0) : 0.0;
    $taxTotal = $hasCartItems ? (float) data_get($summary, 'tax_total', 0) : 0.0;
    $payableAmount = $hasCartItems ? (float) data_get($summary, 'payable_amount', $cartTotal ?? 0) : 0.0;
    $itemQuantity = $hasCartItems ? (int) $items->sum('quantity') : 0;
    $isGrocery = ($selectedService ?? 'grocery') !== 'food';
    $cartBaseTotal = $hasCartItems ? (float) ($cartTotal ?? $subtotal) : 0.0;
    $freeDeliveryRemaining = $hasCartItems && $freeDeliveryThreshold !== null ? max(0, (float) $freeDeliveryThreshold - $cartBaseTotal) : null;
    $freeDeliveryProgress = $hasCartItems && $freeDeliveryThreshold ? min(100, max(8, ($cartBaseTotal / max(1, (float) $freeDeliveryThreshold)) * 100)) : 0;
    $storeLogo = $hasCartItems && $cart?->store ? \App\Support\StorefrontPresenter::storeLogo($cart->store) : null;
@endphp

<style>
.fm-cart {
    padding-bottom: 100px;
    background: var(--fm-bg, #f5f7f8);
    min-height: 100vh;
}

.fm-cart-topbar {
    background: var(--fm-card-bg, #ffffff);
    padding: 12px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    z-index: 10;
    border-bottom: 1px solid var(--fm-border, #e5e7eb);
}

.fm-cart-topbar button {
    border: none;
    background: none;
    font-size: 20px;
    cursor: pointer;
    color: var(--fm-text, #1a1a2e);
    padding: 4px;
}

.fm-cart-topbar strong {
    font-size: 16px;
    font-weight: 700;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-store-card {
    background: var(--fm-card-bg, #ffffff);
    border-radius: var(--fm-radius, 10px);
    padding: 14px 16px;
    box-shadow: var(--fm-shadow, 0 2px 8px rgba(0,0,0,0.06));
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 12px 0 0;
}

.fm-cart-store-card__logo {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: var(--fm-bg, #f5f7f8);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    font-weight: 700;
    color: var(--fm-primary, #2daa37);
    overflow: hidden;
    flex-shrink: 0;
}

.fm-cart-store-card__logo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.fm-cart-store-card h1 {
    font-size: 15px;
    font-weight: 700;
    margin: 0;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-store-card p {
    font-size: 12px;
    color: var(--fm-text-secondary, #6b7280);
    margin: 0;
}

.fm-cart-store-card small {
    font-size: 10px;
    color: var(--fm-primary, #2daa37);
}

.fm-cart-store-card a {
    margin-left: auto;
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-primary, #2daa37);
    text-decoration: none;
    padding: 4px 12px;
    background: var(--fm-primary-light, #e8f5e9);
    border-radius: var(--fm-radius-full, 9999px);
}

.fm-cart-address-card {
    background: var(--fm-card-bg, #ffffff);
    border-radius: var(--fm-radius, 10px);
    padding: 12px 16px;
    box-shadow: var(--fm-shadow, 0 2px 8px rgba(0,0,0,0.06));
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 8px 0;
}

.fm-cart-address-card span {
    color: var(--fm-primary, #2daa37);
    font-size: 18px;
}

.fm-cart-address-card div {
    flex: 1;
}

.fm-cart-address-card strong {
    font-size: 13px;
    font-weight: 600;
    display: block;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-address-card p {
    font-size: 12px;
    color: var(--fm-text-secondary, #6b7280);
    margin: 0;
}

.fm-cart-address-card button {
    border: none;
    background: none;
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-primary, #2daa37);
    cursor: pointer;
}

.fm-cart-free-delivery {
    background: var(--fm-primary-light, #e8f5e9);
    border-radius: var(--fm-radius, 10px);
    padding: 10px 16px;
    margin: 8px 0;
}

.fm-cart-free-delivery div {
    display: flex;
    align-items: center;
    gap: 8px;
}

.fm-cart-free-delivery svg {
    width: 18px;
    height: 18px;
    color: var(--fm-primary, #2daa37);
}

.fm-cart-free-delivery strong {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-free-delivery i {
    display: block;
    height: 4px;
    background: var(--fm-border, #e5e7eb);
    border-radius: 4px;
    margin-top: 6px;
    overflow: hidden;
}

.fm-cart-free-delivery i b {
    display: block;
    height: 100%;
    background: var(--fm-primary, #2daa37);
    border-radius: 4px;
    transition: width 0.5s ease;
}

.fm-cart-item {
    background: var(--fm-card-bg, #ffffff);
    border-radius: var(--fm-radius, 10px);
    padding: 12px 16px;
    box-shadow: var(--fm-shadow, 0 2px 8px rgba(0,0,0,0.06));
    display: flex;
    gap: 12px;
    margin-bottom: 8px;
}

.fm-cart-item__image {
    width: 56px;
    height: 56px;
    border-radius: var(--fm-radius-sm, 6px);
    background: var(--fm-bg, #f5f7f8);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    font-weight: 700;
    color: var(--fm-primary, #2daa37);
    overflow: hidden;
    flex-shrink: 0;
}

.fm-cart-item__image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.fm-cart-item__copy {
    flex: 1;
    min-width: 0;
}

.fm-cart-item__copy h2 {
    font-size: 14px;
    font-weight: 600;
    margin: 0 0 1px;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-item__copy p {
    font-size: 12px;
    color: var(--fm-text-secondary, #6b7280);
    margin: 0 0 4px;
}

.fm-cart-item__price {
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.fm-cart-item__price span {
    font-size: 12px;
    color: var(--fm-text-light, #9ca3af);
    text-decoration: line-through;
}

.fm-cart-item__price strong {
    font-size: 15px;
    font-weight: 700;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-item__actions {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 4px;
}

.fm-cart-counter {
    display: flex;
    align-items: center;
    gap: 2px;
    background: var(--fm-bg, #f5f7f8);
    border-radius: var(--fm-radius-full, 9999px);
    padding: 2px;
}

.fm-cart-counter button {
    border: none;
    background: none;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    font-size: 16px;
    font-weight: 300;
    cursor: pointer;
    color: var(--fm-text, #1a1a2e);
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background var(--fm-transition, 0.25s ease);
}

.fm-cart-counter button:hover {
    background: rgba(0,0,0,0.05);
}

.fm-cart-counter b {
    min-width: 20px;
    text-align: center;
    font-size: 14px;
    font-weight: 700;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-remove {
    border: none;
    background: none;
    font-size: 18px;
    color: var(--fm-text-light, #9ca3af);
    cursor: pointer;
    padding: 4px;
    transition: color var(--fm-transition, 0.25s ease);
}

.fm-cart-remove:hover {
    color: #ef4444;
}

.fm-cart-bill-card {
    background: var(--fm-card-bg, #ffffff);
    border-radius: var(--fm-radius, 10px);
    padding: 16px;
    box-shadow: var(--fm-shadow, 0 2px 8px rgba(0,0,0,0.06));
    margin: 8px 0;
}

.fm-cart-bill-card h2 {
    font-size: 13px;
    font-weight: 700;
    color: var(--fm-text-light, #9ca3af);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin: 0 0 12px;
}

.fm-cart-bill-card dl {
    margin: 0;
}

.fm-cart-bill-card dl div {
    display: flex;
    justify-content: space-between;
    padding: 4px 0;
    font-size: 13px;
    color: var(--fm-text-secondary, #6b7280);
}

.fm-cart-bill-card dl div.is-green {
    color: var(--fm-primary, #2daa37);
}

.fm-cart-bill-card dl div.is-total {
    font-weight: 700;
    font-size: 16px;
    color: var(--fm-text, #1a1a2e);
    border-top: 1px solid var(--fm-border, #e5e7eb);
    margin-top: 4px;
    padding-top: 8px;
}

.fm-cart-bill-card dl dt {
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 400;
}

.fm-cart-bill-card dl dt svg {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    color: var(--fm-text-light, #9ca3af);
}

.fm-cart-bill-card dl div.is-green dt svg {
    color: var(--fm-primary, #2daa37);
}

.fm-cart-bill-card dl dd {
    font-weight: 600;
    margin: 0;
}

.fm-cart-offers {
    background: var(--fm-card-bg, #ffffff);
    border-radius: var(--fm-radius, 10px);
    padding: 16px;
    box-shadow: var(--fm-shadow, 0 2px 8px rgba(0,0,0,0.06));
    margin: 8px 0;
}

.fm-cart-offers h2 {
    font-size: 15px;
    font-weight: 700;
    margin: 0 0 8px;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-offers div {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.fm-cart-offers a {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 12px;
    background: var(--fm-bg, #f5f7f8);
    border-radius: var(--fm-radius-sm, 6px);
    text-decoration: none;
    color: var(--fm-text, #1a1a2e);
}

.fm-cart-offers a b {
    font-size: 12px;
    font-weight: 700;
    color: var(--fm-primary, #2daa37);
    background: var(--fm-primary-light, #e8f5e9);
    padding: 2px 8px;
    border-radius: var(--fm-radius-sm, 6px);
}

.fm-cart-offers a span {
    flex: 1;
    font-size: 13px;
    font-weight: 500;
}

.fm-cart-offers a small {
    font-size: 11px;
    color: var(--fm-text-secondary, #6b7280);
}

.fm-cart-bottom-bar {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: var(--fm-card-bg, #ffffff);
    padding: 12px 16px;
    border-top: 1px solid var(--fm-border, #e5e7eb);
    z-index: 20;
    max-width: 480px;
    margin: 0 auto;
}

.fm-cart-bottom-bar a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: var(--fm-primary, #2daa37);
    color: white;
    padding: 12px 16px;
    border-radius: var(--fm-radius, 10px);
    text-decoration: none;
}

.fm-cart-bottom-bar a span strong {
    font-size: 18px;
    font-weight: 700;
    display: block;
}

.fm-cart-bottom-bar a span small {
    font-size: 12px;
    opacity: 0.8;
}

.fm-cart-bottom-bar a b {
    font-size: 14px;
    font-weight: 600;
    background: rgba(255,255,255,0.2);
    padding: 6px 16px;
    border-radius: var(--fm-radius-full, 9999px);
}

.fm-empty-cart {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 60vh;
    text-align: center;
}

.fm-empty-cart div svg {
    width: 80px;
    height: 80px;
    color: var(--fm-text-light, #9ca3af);
}

.fm-empty-cart h1 {
    font-size: 20px;
    font-weight: 700;
    margin: 12px 0 4px;
    color: var(--fm-text, #1a1a2e);
}

.fm-empty-cart p {
    font-size: 14px;
    color: var(--fm-text-secondary, #6b7280);
    margin: 0 0 16px;
}

.fm-empty-cart a {
    display: inline-block;
    padding: 10px 32px;
    background: var(--fm-primary, #2daa37);
    color: white;
    border-radius: var(--fm-radius-full, 9999px);
    text-decoration: none;
    font-weight: 600;
}

@media (max-width: 380px) {
    .fm-cart-item { padding: 10px 12px; }
    .fm-cart-item__image { width: 48px; height: 48px; }
}

@media (min-width: 901px) {
    /* Shared global container variables (layout.blade.php) — same
       gutter/max-width as home, catalog, product, header and footer,
       boosted to the same specificity pattern used everywhere else this
       pass so it isn't silently overridden by the older reference CSS. */
    html body.storefront-shell.storefront-shell--v2.sf-storefront-inner-page .fm-cart {
        width: 100%;
        max-width: var(--sf-container-max);
        margin: 0 auto;
        padding: 24px var(--sf-gutter) 120px;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-inner-page .fm-cart-bottom-bar {
        max-width: var(--sf-container-max);
    }
}</style>

<div class="fm-cart">
    <div class="fm-cart-topbar">
        <button type="button" onclick="history.length > 1 ? history.back() : window.location.assign(@js(route('storefront.home', $storefrontQuery ?? [])))" aria-label="Go back">
            <svg viewBox="0 0 24 24" aria-hidden="true" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m15 18-6-6 6-6"/>
            </svg>
        </button>
        <strong>{{ $isGrocery ? 'Cart' : 'Your Cart' }}</strong>
        @if($hasCartItems)
            <form action="{{ route('storefront.cart.clear') }}" method="POST">
                @csrf
                @method('DELETE')
                <button type="submit" aria-label="Clear cart">
                    <svg viewBox="0 0 24 24" aria-hidden="true" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 6h18M8 6V4h8v2m-9 4 1 10h8l1-10"/>
                    </svg>
                </button>
            </form>
        @else
            <span></span>
        @endif
    </div>

    @if($hasCartItems)
        <div style="padding: 0 12px;">
            <div class="fm-cart-store-card">
                <div class="fm-cart-store-card__logo">
                    @if($storeLogo)
                        <img src="{{ $storeLogo }}" alt="{{ $cart?->store?->name }}">
                    @else
                        <span>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($cart?->store?->name ?? 'S', 0, 1)) }}</span>
                    @endif
                </div>
                <div>
                    <h1>{{ $cart?->store?->name ?? trans_key('storefront.fallbacks.store') }}</h1>
                    <p>{{ $itemQuantity }} item{{ $itemQuantity === 1 ? '' : 's' }} in cart</p>
                    @if($cart?->store?->is_open)
                        <small>Open and accepting orders</small>
                    @endif
                </div>
                <a href="{{ route('storefront.search', $storefrontQuery ?? []) }}">Add items</a>
            </div>

            <div class="fm-cart-address-card">
                <span>📍</span>
                <div>
                    <strong>Delivery address</strong>
                    <p>{{ session('delivery_location', 'Select delivery location') }}</p>
                </div>
                <button type="button" data-reference-location-trigger>Change</button>
            </div>

            @if($freeDeliveryThreshold !== null)
                <div class="fm-cart-free-delivery">
                    <div>
                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                            <path d="M3 7h11v10H3zM14 10h4l3 4v3h-7z"/>
                            <circle cx="7" cy="18" r="2"/>
                            <circle cx="18" cy="18" r="2"/>
                        </svg>
                        <strong>{{ $freeDeliveryRemaining <= 0 ? '🎉 You unlocked free delivery!' : 'Add '.\App\Support\StorefrontPresenter::money($freeDeliveryRemaining).' more for free delivery' }}</strong>
                    </div>
                    <i><b style="width: {{ $freeDeliveryProgress }}%"></b></i>
                </div>
            @endif

            <div style="display:grid;gap:8px;margin:8px 0;">
                @foreach($items as $item)
                    @php
                        $product = $item->product;
                        $image = $product ? \App\Support\StorefrontPresenter::productImage($product) : null;
                        $unitPrice = (float) ($item->unit_price ?? 0);
                        $lineTotal = (float) ($item->line_total ?? ($unitPrice * $item->quantity));
                    @endphp
                    <div class="fm-cart-item">
                        <a class="fm-cart-item__image" href="{{ $product ? route('storefront.products.show', ['product' => $product] + ($storefrontQuery ?? [])) : '#' }}">
                            @if($image)
                                <img src="{{ $image }}" alt="{{ $product?->name }}">
                            @else
                                <span>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($product?->name ?? 'I', 0, 1)) }}</span>
                            @endif
                        </a>
                        <div class="fm-cart-item__copy">
                            <h2>{{ $product?->name ?? trans_key('storefront.fallbacks.productUnavailable') }}</h2>
                            <p>{{ $item->productVariant?->name ?: 'Regular' }}</p>
                            <div class="fm-cart-item__price">
                                <span>{{ \App\Support\StorefrontPresenter::money($unitPrice) }}</span>
                                <strong>{{ \App\Support\StorefrontPresenter::money($lineTotal) }}</strong>
                            </div>
                            <div class="fm-cart-item__actions">
                                <div class="fm-cart-counter">
                                    @if((int) $item->quantity > 1)
                                        <form action="{{ route('storefront.cart.items.update', $item) }}" method="POST">@csrf @method('PUT')<button type="submit" name="quantity" value="{{ (int) $item->quantity - 1 }}">−</button></form>
                                    @else
                                        <form action="{{ route('storefront.cart.items.destroy', $item) }}" method="POST">@csrf @method('DELETE')<button type="submit">−</button></form>
                                    @endif
                                    <b>{{ (int) $item->quantity }}</b>
                                    <form action="{{ route('storefront.cart.items.update', $item) }}" method="POST">@csrf @method('PUT')<button type="submit" name="quantity" value="{{ (int) $item->quantity + 1 }}">+</button></form>
                                </div>
                                <form action="{{ route('storefront.cart.items.destroy', $item) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button class="fm-cart-remove" type="submit" aria-label="Remove {{ $product?->name ?? 'item' }}">×</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="fm-cart-bill-card">
                <h2>Bill Details</h2>
                <dl>
                    <div><dt><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 2 5 6v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V6l-4-4Z"/><path d="M5 6h14"/></svg>Item total</dt><dd>{{ \App\Support\StorefrontPresenter::money($subtotal) }}</dd></div>
                    @if($comboDiscount > 0)<div class="is-green"><dt><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12V8H6a2 2 0 0 1 0-4h12v4"/><path d="M4 6v12a2 2 0 0 0 2 2h14v-4"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg>Bundle savings</dt><dd>-{{ \App\Support\StorefrontPresenter::money($comboDiscount) }}</dd></div>@endif
                    @if($couponDiscount > 0)<div class="is-green"><dt><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m20.59 13.41-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82Z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>Coupon savings</dt><dd>-{{ \App\Support\StorefrontPresenter::money($couponDiscount) }}</dd></div>@endif
                    @if($discount > 0 && $comboDiscount <= 0 && $couponDiscount <= 0)<div class="is-green"><dt><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m20.59 13.41-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82Z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>Discount</dt><dd>-{{ \App\Support\StorefrontPresenter::money($discount) }}</dd></div>@endif
                    <div><dt><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="6" width="15" height="12" rx="1"/><path d="M16 10h4l3 3v5h-7"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/></svg>Delivery fee</dt><dd>{{ $deliveryFee > 0 ? \App\Support\StorefrontPresenter::money($deliveryFee) : 'FREE' }}</dd></div>
                    @if($platformFee > 0)<div><dt><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="13" rx="2"/><path d="M8 8V6a4 4 0 0 1 8 0v2"/></svg>Platform fee</dt><dd>{{ \App\Support\StorefrontPresenter::money($platformFee) }}</dd></div>@endif
                    @if($taxTotal > 0)<div><dt><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v4H4z"/><path d="M4 8v12h16V8"/><path d="M9 12h6"/></svg>Taxes</dt><dd>{{ \App\Support\StorefrontPresenter::money($taxTotal) }}</dd></div>@endif
                    <div class="is-total"><dt>To pay</dt><dd>{{ \App\Support\StorefrontPresenter::money($payableAmount) }}</dd></div>
                </dl>
            </div>

            @if(($availableCoupons ?? collect())->count())
                <div class="fm-cart-offers">
                    <h2>Available offers</h2>
                    <div>
                        @foreach($availableCoupons as $coupon)
                            <a href="{{ route('storefront.checkout', ['coupon' => $coupon->code]) }}">
                                <b>{{ $coupon->code }}</b>
                                <span>{{ $coupon->title ?: \App\Support\StorefrontPresenter::couponDiscountLabel($coupon) }}</span>
                                <small>{{ \App\Support\StorefrontPresenter::couponMinimumLabel($coupon) }}</small>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="fm-cart-bottom-bar">
            <a href="{{ route('storefront.checkout') }}">
                <span>
                    <strong>{{ \App\Support\StorefrontPresenter::money($payableAmount) }}</strong>
                    <small>{{ $itemQuantity }} item{{ $itemQuantity === 1 ? '' : 's' }}</small>
                </span>
                <b>{{ $isGrocery ? 'Confirm cart' : 'Proceed to checkout' }}</b>
            </a>
        </div>
    @else
        <div class="fm-empty-cart">
            <div>
                <svg viewBox="0 0 96 96" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 28h12l7 34h30l8-24H38"/>
                    <circle cx="45" cy="74" r="5"/>
                    <circle cx="70" cy="74" r="5"/>
                </svg>
                <h1>Your cart is empty</h1>
                <p>Add your favourite items and come back here to confirm cart.</p>
                <a href="{{ route('storefront.home', $storefrontQuery ?? []) }}">Start shopping</a>
            </div>
        </div>
    @endif
</div>
@endsection
