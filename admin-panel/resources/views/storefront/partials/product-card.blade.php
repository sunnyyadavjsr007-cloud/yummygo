{{-- resources/views/storefront/partials/product-card.blade.php --}}
@php
    // Safely handle product data
    if (empty($product) || !(is_object($product) || is_array($product))) {
        return;
    }

    $images = \App\Support\StorefrontPresenter::productImages($product);
    $image = $images[0] ?? null;

    // Safely get variant data
    $variants = data_get($product, 'variants', collect());
    $defaultVariant = null;
    if ($variants instanceof \Illuminate\Support\Collection) {
        $defaultVariant = $variants->firstWhere('is_default', true) ?: $variants->first();
    } elseif (is_array($variants)) {
        $defaultVariant = collect($variants)->firstWhere('is_default', true) ?: collect($variants)->first();
    }

    $price = data_get($defaultVariant, 'price') ?? data_get($product, 'base_price') ?? data_get($product, 'discounted_price') ?? data_get($product, 'price') ?? 0;
    $comparePrice = data_get($defaultVariant, 'compare_price') ?? data_get($product, 'compare_price') ?? (data_get($product, 'discounted_price') !== null ? data_get($product, 'price') : 0);
    $variantLabel = data_get($defaultVariant, 'name') ?: (data_get($product, 'short_description') ?: (data_get($product, 'category.name') ?: '1 unit'));

    $hasDiscount = $comparePrice && (float) $comparePrice > (float) $price;
    $discountPercent = $hasDiscount ? (int) round((((float) $comparePrice - (float) $price) / (float) $comparePrice) * 100) : null;
    $savingAmount = $hasDiscount ? ((float) $comparePrice - (float) $price) : 0;

    $productUrl = route('storefront.products.show', ['product' => data_get($product, 'id')] + array_filter([
        'zone' => $selectedZone?->slug,
        'service' => $selectedService ?? null,
    ]));

    // Real store delivery-time estimate for the card badge (never a hardcoded
    // number — omitted entirely when the store hasn't configured one).
    // StorefrontStoreAdapter keeps these inside ->meta[], so the adapter
    // shape needs the nested path; plain array payloads keep it flat.
    $storeEtaLabel = data_get($product, 'store.meta.delivery_time_label')
        ?: data_get($product, 'store.delivery_time_label')
        ?: data_get($product, 'store.delivery_time')
        ?: data_get($product, 'store.meta.eta_label')
        ?: data_get($product, 'store.eta_label');
    $storeEtaLabel = $storeEtaLabel ? trim((string) $storeEtaLabel) : null;
    if ($storeEtaLabel !== null && $storeEtaLabel !== '' && ! Str::contains(Str::lower($storeEtaLabel), 'min')) {
        $storeEtaLabel .= ' mins';
    }

    // Cart data
    $productId = data_get($product, 'id');
    $variantId = data_get($defaultVariant, 'id');
    $cartKey = $productId . ':' . ($variantId ?? 0);
    $cartEntry = data_get($cartLookup, $cartKey);
    $quantity = (int) data_get($cartEntry, 'quantity', 0);
    $cartItemId = data_get($cartEntry, 'cart_item_id');

    $hasStock = data_get($product, 'in_stock', true) && (! data_get($product, 'track_inventory', false) || data_get($product, 'available_quantity', data_get($product, 'stock_quantity')) === null || (int) data_get($product, 'available_quantity', data_get($product, 'stock_quantity', 0)) > 0);
    $productName = data_get($product, 'name', 'Product');
    $categoryName = data_get($product, 'category.name', data_get($product, 'category_name', ''));
    $storeName = data_get($product, 'store.name', data_get($product, 'restaurant_name', ''));
    $storeSlug = data_get($product, 'store.slug');
    $isActive = data_get($product, 'is_active', data_get($product, 'is_available', true));

    $cardService = $selectedService ?? request('service', 'hyperlocal');
    $isFoodCard = in_array($cardService, ['food', 'restaurant'], true);
    $isGroceryCard = in_array($cardService, ['grocery', 'hyperlocal'], true);

    // Featured / bestseller — real fields already on the model (is_recommended,
    // is_bestseller), not a fabricated "featured" flag.
    $isFeatured = (bool) data_get($product, 'is_recommended', false);
    $isBestseller = ! $isFeatured && (bool) data_get($product, 'is_bestseller', false);

    // Veg / non-veg indicator, matching MenuItem::diet_label's own fallback logic.
    $dietLabel = data_get($product, 'diet_label');
    if (! $dietLabel) {
        $isVeg = data_get($product, 'is_veg');
        $dietLabel = data_get($product, 'food_type') ?: ($isVeg === true ? 'veg' : ($isVeg === false ? 'non_veg' : null));
    }

    // Wishlist state — same lookup pattern the product detail page already
    // uses ($wishlistIds passed from the controller); defaults to false
    // when the including screen hasn't supplied it.
    $wishlistIdsList = $wishlistIds ?? [];
    $isWishlisted = $productId && in_array($productId, $wishlistIdsList, true);
    $wishlistToggleUrl = $productId ? route('storefront.wishlist.toggle', $productId) : null;

    // Variant-choice count, shown as a small badge with the option names in
    // a native title tooltip (no JS tooltip library needed).
    $variantCount = $variants instanceof \Illuminate\Support\Collection ? $variants->count() : (is_array($variants) ? count($variants) : 0);
    $variantNames = collect($variants)->map(fn ($v) => data_get($v, 'name'))->filter()->take(6)->implode(', ');

    // Ratings — product-level, falling back to the store's rating.
    $productRatingCount = (int) (data_get($product, 'reviews_count') ?? data_get($product, 'total_orders') ?? 0);
    $productRatingAverage = (float) (data_get($product, 'reviews_avg_rating') ?? data_get($product, 'rating') ?? 0);
    $storeRatingCount = (int) (data_get($product, 'store.reviews_count') ?? 0);
    $storeRatingAverage = (float) (data_get($product, 'store.reviews_avg_rating') ?? 0);
    $ratingCount = $productRatingCount > 0 ? $productRatingCount : $storeRatingCount;
    $ratingAverage = $productRatingAverage > 0 ? $productRatingAverage : $storeRatingAverage;
    $rating = $ratingAverage > 0 ? $ratingAverage : null;

    $quickViewId = 'qv-' . $productId . '-' . Str::random(6);

    // Check if product is valid
    $isValidProduct = $productId && $isActive;

    $money = fn ($value) => \App\Support\StorefrontPresenter::money($value);

    // Per-variant rows for the quick-view picker (only built when there's
    // more than one variant — a single-variant product just uses the
    // existing price/add row above, same as before).
    $variantRows = $variantCount > 1
        ? collect($variants)->map(function ($variant) use ($productId, $cartLookup, $money) {
            $vId = data_get($variant, 'id');
            $vPrice = data_get($variant, 'price') ?? 0;
            $vComparePrice = data_get($variant, 'compare_price');
            $vHasDiscount = $vComparePrice && (float) $vComparePrice > (float) $vPrice;
            $vDiscountPercent = $vHasDiscount ? (int) round((((float) $vComparePrice - (float) $vPrice) / (float) $vComparePrice) * 100) : null;
            $vCartEntry = data_get($cartLookup, $productId . ':' . ($vId ?? 0));
            $vQuantity = (int) data_get($vCartEntry, 'quantity', 0);
            $vCartItemId = data_get($vCartEntry, 'cart_item_id');

            return [
                'id' => $vId,
                'name' => data_get($variant, 'name') ?: '1 unit',
                'price_label' => $money($vPrice),
                'compare_price_label' => $vHasDiscount ? $money($vComparePrice) : null,
                'discount_percent' => $vDiscountPercent,
                'quantity' => $vQuantity,
                'cart_item_id' => $vCartItemId,
            ];
        })->values()
        : collect();
@endphp

@if($isValidProduct)
<article class="fm-product-card"
         data-product-card
         data-product-url="{{ $productUrl }}"
         data-product-id="{{ $productId }}"
         data-variant-id="{{ $variantId ?? '' }}"
         data-cart-item-id="{{ $cartItemId ?? '' }}"
         data-quantity="{{ $quantity }}"
         role="link"
         tabindex="0">

    {{-- Thumbnail --}}
    <div class="fm-product-thumb">
        @if($image)
            <img src="{{ $image }}" alt="{{ $productName }}" loading="lazy" width="200" height="200">
        @else
            <div class="fm-product-placeholder">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                <span>{{ Str::upper(Str::substr($productName, 0, 1)) }}</span>
            </div>
        @endif

        @if($discountPercent)
            <span class="fm-product-discount">{{ $discountPercent }}%<small>OFF</small></span>
        @endif

        @if($isFeatured || $isBestseller)
            <span class="fm-product-featured">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                {{ $isFeatured ? 'Featured' : 'Bestseller' }}
            </span>
        @endif

        <div class="fm-product-card-actions">
            @if($wishlistToggleUrl)
                <button type="button" class="fm-product-icon-btn {{ $isWishlisted ? 'is-active' : '' }}" data-product-wishlist="{{ $wishlistToggleUrl }}" aria-label="Save product">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="{{ $isWishlisted ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 1 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8Z"/></svg>
                </button>
            @endif
            <button type="button" class="fm-product-icon-btn" data-quick-view-open="{{ $quickViewId }}" aria-label="Quick view">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
        </div>

        @if($dietLabel === 'veg' || $dietLabel === 'non_veg')
            <span class="fm-product-diet fm-product-diet--{{ $dietLabel }}" aria-label="{{ $dietLabel === 'veg' ? 'Vegetarian' : 'Non-vegetarian' }}"></span>
        @endif
    </div>

    {{-- Product Info --}}
    <div class="fm-product-info">
        <div class="fm-product-meta-row">
            @if($storeEtaLabel)
                <span class="fm-product-eta">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                    </svg>
                    {{ Str::upper($storeEtaLabel) }}
                </span>
            @endif
            @if($variantCount > 1)
                <span class="fm-product-variant-count" title="{{ $variantNames }}">{{ $variantCount }} options</span>
            @endif
        </div>

        <a href="{{ $productUrl }}" class="fm-product-name">{{ Str::limit($productName, 30) }}</a>

        @if($rating || ($isFoodCard && $storeName))
            <div class="fm-product-rating-row">
                @if($rating)
                    <span class="fm-product-stars">
                        @for($i = 1; $i <= 5; $i++)
                            <svg viewBox="0 0 24 24" aria-hidden="true" fill="{{ $i <= round($rating) ? '#f5a623' : '#e2e5e9' }}"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                        @endfor
                        <strong>{{ number_format($rating, 1) }}</strong>
                    </span>
                    <span class="fm-product-reviews">({{ $ratingCount }})</span>
                @endif
                @if($isFoodCard && $storeName)
                    <a href="{{ $storeSlug ? route('storefront.stores.show', ['store' => $storeSlug]) : '#' }}" class="fm-product-store" onclick="event.stopPropagation()">{{ $storeName }}</a>
                @endif
            </div>
        @endif

        <div class="fm-product-unit">{{ $variantLabel }}</div>
    </div>

    {{-- Footer --}}
    <div class="fm-product-footer">
        <div class="fm-product-price">
            <strong>{{ $money($price) }}</strong>
            @if($hasDiscount)
                <small>{{ $money($comparePrice) }}</small>
            @endif
        </div>

        @if(! $isActive || ! $hasStock)
            <button type="button" class="fm-product-add is-out" disabled>Sold out</button>
        @else
            <div class="fm-product-actions" data-product-actions>
                @if($quantity > 0 && $cartItemId)
                    <div class="fm-product-stepper" data-cart-stepper>
                        <button type="button" class="fm-stepper-btn" data-cart-decrement data-cart-item-id="{{ $cartItemId }}" data-product-id="{{ $productId }}" data-variant-id="{{ $variantId ?? '' }}" aria-label="Decrease">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                <line x1="5" y1="12" x2="19" y2="12"/>
                            </svg>
                        </button>
                        <strong data-cart-quantity>{{ $quantity }}</strong>
                        <button type="button" class="fm-stepper-btn" data-cart-increment data-cart-item-id="{{ $cartItemId }}" data-product-id="{{ $productId }}" data-variant-id="{{ $variantId ?? '' }}" aria-label="Increase">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                <line x1="12" y1="5" x2="12" y2="19"/>
                                <line x1="5" y1="12" x2="19" y2="12"/>
                            </svg>
                        </button>
                    </div>
                @else
                    <button type="button" class="fm-product-add" data-add-to-cart data-product-id="{{ $productId }}" data-variant-id="{{ $variantId ?? '' }}" aria-label="Add to cart">
                        <svg class="fm-add-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                        <span class="fm-add-label">Add</span>
                        <span class="fm-add-check" style="display:none;">Added</span>
                    </button>
                @endif
            </div>
        @endif
    </div>

    {{-- Discount Badge --}}
    @if($hasDiscount)
        <div class="fm-product-discount-badge">
            <span class="fm-discount-percent">{{ $discountPercent }}% OFF</span>
            @if($savingAmount > 0)
                <span class="fm-discount-saving">Save {{ $money($savingAmount) }}</span>
            @endif
        </div>
    @endif
</article>

{{-- Quick view modal — a compact peek (image, price, add-to-cart) rather
     than the reference app's full variant-attribute picker; that would need
     a separate variant-matching endpoint out of scope for this pass. --}}
<div class="fm-quickview" id="{{ $quickViewId }}" data-quick-view hidden>
    <button type="button" class="fm-quickview-backdrop" data-quick-view-close aria-label="Close quick view"></button>
    <div class="fm-quickview-panel"
         role="dialog"
         aria-modal="true"
         data-product-card
         data-product-url="{{ $productUrl }}"
         data-product-id="{{ $productId }}"
         data-variant-id="{{ $variantId ?? '' }}"
         data-cart-item-id="{{ $cartItemId ?? '' }}"
         data-quantity="{{ $quantity }}">
        <button type="button" class="fm-quickview-close" data-quick-view-close aria-label="Close">
            <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
        <div class="fm-quickview-image">
            @if($image)
                <img src="{{ $image }}" alt="{{ $productName }}" loading="lazy">
            @else
                <div class="fm-product-placeholder">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                    <span>{{ Str::upper(Str::substr($productName, 0, 1)) }}</span>
                </div>
            @endif
        </div>
        <div class="fm-quickview-body">
            <a href="{{ $productUrl }}" class="fm-quickview-name">{{ $productName }}</a>
            @if($variantRows->isEmpty())
                <div class="fm-quickview-unit">{{ $variantLabel }}</div>
            @endif
            @if($rating)
                <div class="fm-product-rating-row">
                    <span class="fm-product-stars">
                        @for($i = 1; $i <= 5; $i++)
                            <svg viewBox="0 0 24 24" aria-hidden="true" fill="{{ $i <= round($rating) ? '#f5a623' : '#e2e5e9' }}"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                        @endfor
                        <strong>{{ number_format($rating, 1) }}</strong>
                    </span>
                    <span class="fm-product-reviews">({{ $ratingCount }})</span>
                </div>
            @endif

            @if($variantRows->isNotEmpty())
                {{-- Full variant picker — one row per option, each with its
                     own price/discount and independent Add/stepper, matching
                     the reference's multi-option quick view. --}}
                <div class="fm-quickview-variants">
                    @foreach($variantRows as $row)
                        <div class="fm-quickview-variant-row">
                            <div class="fm-quickview-variant-info">
                                <span class="fm-quickview-variant-name">{{ $row['name'] }}</span>
                                <span class="fm-product-price">
                                    <strong>{{ $row['price_label'] }}</strong>
                                    @if($row['compare_price_label'])
                                        <small>{{ $row['compare_price_label'] }}</small>
                                    @endif
                                </span>
                            </div>
                            @if(! $isActive || ! $hasStock)
                                <button type="button" class="fm-product-add is-out" disabled>Sold out</button>
                            @else
                                <div class="fm-product-actions" data-product-actions>
                                    @if($row['quantity'] > 0 && $row['cart_item_id'])
                                        <div class="fm-product-stepper" data-cart-stepper>
                                            <button type="button" class="fm-stepper-btn" data-cart-decrement data-cart-item-id="{{ $row['cart_item_id'] }}" data-product-id="{{ $productId }}" data-variant-id="{{ $row['id'] }}" aria-label="Decrease">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                            </button>
                                            <strong data-cart-quantity>{{ $row['quantity'] }}</strong>
                                            <button type="button" class="fm-stepper-btn" data-cart-increment data-cart-item-id="{{ $row['cart_item_id'] }}" data-product-id="{{ $productId }}" data-variant-id="{{ $row['id'] }}" aria-label="Increase">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                            </button>
                                        </div>
                                    @else
                                        <button type="button" class="fm-product-add" data-add-to-cart data-product-id="{{ $productId }}" data-variant-id="{{ $row['id'] }}" aria-label="Add {{ $row['name'] }} to cart">
                                            <span class="fm-add-label">Add</span>
                                            <span class="fm-add-check" style="display:none;">Added</span>
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="fm-product-footer fm-quickview-footer">
                    <div class="fm-product-price">
                        <strong>{{ $money($price) }}</strong>
                        @if($hasDiscount)
                            <small>{{ $money($comparePrice) }}</small>
                        @endif
                    </div>
                    @if(! $isActive || ! $hasStock)
                        <button type="button" class="fm-product-add is-out" disabled>Sold out</button>
                    @else
                        <div class="fm-product-actions" data-product-actions>
                            @if($quantity > 0 && $cartItemId)
                                <div class="fm-product-stepper" data-cart-stepper>
                                    <button type="button" class="fm-stepper-btn" data-cart-decrement data-cart-item-id="{{ $cartItemId }}" data-product-id="{{ $productId }}" data-variant-id="{{ $variantId ?? '' }}" aria-label="Decrease">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    </button>
                                    <strong data-cart-quantity>{{ $quantity }}</strong>
                                    <button type="button" class="fm-stepper-btn" data-cart-increment data-cart-item-id="{{ $cartItemId }}" data-product-id="{{ $productId }}" data-variant-id="{{ $variantId ?? '' }}" aria-label="Increase">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    </button>
                                </div>
                            @else
                                <button type="button" class="fm-product-add" data-add-to-cart data-product-id="{{ $productId }}" data-variant-id="{{ $variantId ?? '' }}" aria-label="Add to cart">
                                    <span class="fm-add-label">Add</span>
                                    <span class="fm-add-check" style="display:none;">Added</span>
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

<style>
/* ==========================================
   PRODUCT CARD
   ========================================== */
.fm-product-card {
    background: var(--fm-card-bg, #ffffff);
    border: 1px solid var(--fm-border, #e6eae7);
    border-radius: var(--fm-radius, 10px);
    padding: 0;
    box-shadow: var(--fm-shadow, none);
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 220px;
    max-height: 320px;
    transition: transform var(--fm-transition, 0.25s ease), border-color var(--fm-transition, 0.25s ease), box-shadow var(--fm-transition, 0.25s ease);
    position: relative;
    cursor: pointer;
}

.fm-product-card:hover {
    box-shadow: 0 6px 20px rgba(15, 23, 42, 0.08);
}

.fm-product-card:active {
    transform: scale(0.98);
}

.fm-product-thumb {
    position: relative;
    border-radius: var(--fm-radius-sm, 6px);
    overflow: hidden;
    background: var(--fm-bg, #f5f7f8);
    aspect-ratio: 1 / 1;
    width: 100%;
    flex-shrink: 0;
    margin-bottom: 4px;
}

.fm-product-thumb img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    display: block;
    transition: transform 0.3s ease;
}

.fm-product-card:hover .fm-product-thumb img {
    transform: scale(1.04);
}

.fm-product-placeholder {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    width: 100%;
    height: 100%;
    background: var(--fm-bg, #f5f7f8);
    color: var(--fm-text-light, #9ca3af);
}

.fm-product-placeholder svg {
    width: 32%;
    height: 32%;
    max-width: 48px;
    max-height: 48px;
    color: var(--fm-text-light, #c2c8d0);
}

.fm-product-placeholder span {
    font-size: 13px;
    font-weight: 700;
    color: var(--fm-text-light, #9ca3af);
}

.fm-product-discount {
    position: absolute;
    top: 4px;
    left: 4px;
    background: var(--fm-discount, #1b72e8);
    color: white;
    display: flex;
    flex-direction: column;
    align-items: center;
    font-size: 9px;
    font-weight: 800;
    padding: 2px 5px;
    border-radius: var(--fm-radius-sm, 6px);
    line-height: 1.15;
    z-index: 2;
}

.fm-product-discount small {
    display: block;
    font-weight: 700;
    font-size: 7px;
    margin: 0;
}

.fm-product-featured {
    position: absolute;
    bottom: 4px;
    right: 4px;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    gap: 3px;
    background: linear-gradient(135deg, var(--fm-accent, #ffc107), #ff9f1c);
    color: #ffffff;
    font-size: 8px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    padding: 2px 6px;
    border-radius: 999px;
}

.fm-product-featured svg {
    width: 8px;
    height: 8px;
}

.fm-product-card-actions {
    position: absolute;
    top: 4px;
    right: 4px;
    z-index: 3;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.fm-product-icon-btn {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    border: none;
    background: rgba(255, 255, 255, 0.92);
    box-shadow: 0 1px 4px rgba(15, 23, 42, 0.12);
    color: var(--fm-text-secondary, #667085);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.fm-product-icon-btn svg {
    width: 14px;
    height: 14px;
}

.fm-product-icon-btn.is-active {
    color: var(--fm-primary, #08a126);
}

.fm-product-diet {
    position: absolute;
    bottom: 4px;
    left: 4px;
    z-index: 2;
    width: 13px;
    height: 13px;
    border: 1.5px solid;
    border-radius: 2px;
    background: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
}

.fm-product-diet::after {
    content: "";
    width: 6px;
    height: 6px;
    border-radius: 50%;
}

.fm-product-diet--veg {
    border-color: #1a7d1a;
}

.fm-product-diet--veg::after {
    background: #1a7d1a;
}

.fm-product-diet--non_veg {
    border-color: #b3261e;
}

.fm-product-diet--non_veg::after {
    background: #b3261e;
}

.fm-product-info {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-height: 0;
    padding: 0 10px;
    gap: 4px;
}

.fm-product-meta-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 4px;
}

.fm-product-name {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-text, #1a1a2e);
    margin: 0;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    text-decoration: none;
    line-height: 1.3;
    min-height: 28px;
    max-height: 28px;
}

.fm-product-name:hover {
    color: var(--fm-primary, #2daa37);
}

.fm-product-unit {
    font-size: 10px;
    color: var(--fm-text-light, #9ca3af);
    margin: 0;
    display: -webkit-box;
    -webkit-line-clamp: 1;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 14px;
}

.fm-product-eta {
    display: flex;
    align-items: center;
    gap: 3px;
    color: var(--fm-text-secondary, #667085);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 0.2px;
    background: var(--fm-primary-light, #f2f8ef);
    padding: 2px 6px;
    border-radius: 999px;
}

.fm-product-eta svg {
    width: 10px;
    height: 10px;
    flex-shrink: 0;
    color: var(--fm-primary, #08a126);
}

.fm-product-variant-count {
    font-size: 9px;
    font-weight: 700;
    color: #97650f;
    background: #fff6e0;
    padding: 2px 6px;
    border-radius: 999px;
    white-space: nowrap;
}

.fm-product-rating-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
    min-height: 14px;
}

.fm-product-stars {
    display: flex;
    align-items: center;
    gap: 1px;
}

.fm-product-stars svg {
    width: 9px;
    height: 9px;
}

.fm-product-stars strong {
    margin-left: 3px;
    font-size: 10px;
    font-weight: 700;
    color: var(--fm-text, #1a1a2e);
}

.fm-product-reviews {
    font-size: 9px;
    color: var(--fm-text-light, #9ca3af);
}

.fm-product-store {
    font-size: 9px;
    color: var(--fm-text-secondary, #667085);
    font-weight: 600;
    text-decoration: none;
    max-width: 80px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.fm-product-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 4px;
    padding: 6px 10px 10px;
    margin-top: auto;
    border-top: 1px solid var(--fm-border, #e5e7eb);
    flex-shrink: 0;
    min-height: 32px;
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
    color: var(--fm-text, #1a1a2e);
}

.fm-product-price small {
    font-size: 10px;
    color: var(--fm-text-light, #9ca3af);
    text-decoration: line-through;
}

.fm-product-add {
    min-width: 68px;
    height: 30px;
    padding: 0 12px;
    border-radius: 8px;
    background: #ffffff;
    color: var(--fm-primary, #08a126);
    border: 1.5px solid var(--fm-primary, #08a126);
    font-size: 12px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.2px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    flex-shrink: 0;
    transition: background var(--fm-transition, 0.25s ease), transform var(--fm-transition, 0.25s ease);
}

.fm-add-icon {
    display: none;
}

.fm-product-add:active {
    transform: scale(0.95);
}

.fm-product-add.is-out {
    min-width: 72px;
    background: #f3f4f6;
    color: var(--fm-text-light, #98a2ac);
    font-size: 10px;
    font-weight: 700;
    cursor: not-allowed;
}

.fm-product-add .fm-add-label,
.fm-product-add .fm-add-check {
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
}

.fm-product-add .fm-add-check {
    display: none;
}

.fm-product-add.is-added {
    background: var(--fm-primary-dark, var(--fm-primary, #08a126));
}

.fm-product-add.is-added .fm-add-icon,
.fm-product-add.is-added .fm-add-label {
    display: none;
}

.fm-product-add.is-added .fm-add-check {
    display: inline;
}

.fm-product-stepper {
    display: flex;
    align-items: center;
    gap: 2px;
    background: var(--fm-primary-light, #f2f8ef);
    border-radius: 8px;
    padding: 1px 2px;
    height: 30px;
}

.fm-stepper-btn {
    width: 26px;
    height: 26px;
    border-radius: 6px;
    border: none;
    background: transparent;
    color: var(--fm-primary, #08a126);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background var(--fm-transition, 0.25s ease);
}

.fm-stepper-btn:hover {
    background: rgba(var(--fm-primary-rgb, 8,161,38), 0.14);
}

.fm-stepper-btn svg {
    width: 14px;
    height: 14px;
}

.fm-product-stepper strong {
    font-size: 12px;
    font-weight: 700;
    color: var(--fm-primary, #08a126);
    min-width: 18px;
    text-align: center;
}

.fm-product-discount-badge {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 2px 10px 8px;
    flex-shrink: 0;
    min-height: 18px;
}

.fm-discount-percent {
    font-size: 9px;
    font-weight: 600;
    color: var(--fm-discount, #1b72e8);
    background: #eaf2fe;
    padding: 1px 6px;
    border-radius: var(--fm-radius-sm, 6px);
    display: inline-block;
}

.fm-discount-saving {
    font-size: 9px;
    color: var(--fm-primary, #2daa37);
    font-weight: 600;
    display: inline-block;
}

/* ==========================================
   QUICK VIEW MODAL
   ========================================== */
.fm-quickview {
    position: fixed;
    inset: 0;
    z-index: 10030;
}

.fm-quickview[hidden] {
    display: none;
}

.fm-quickview-backdrop {
    position: absolute;
    inset: 0;
    border: 0;
    background: rgba(15, 23, 42, 0.5);
    cursor: pointer;
}

.fm-quickview-panel {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: min(480px, calc(100vw - 32px));
    max-height: calc(100vh - 48px);
    overflow-y: auto;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25);
    cursor: default;
}

.fm-quickview-close {
    position: absolute;
    top: 12px;
    right: 12px;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    border: 1px solid var(--fm-border, #e6eae7);
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 2;
}

.fm-quickview-close svg {
    width: 16px;
    height: 16px;
}

.fm-quickview-image {
    width: 100%;
    aspect-ratio: 4 / 3;
    background: var(--fm-bg, #f5f7f8);
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 16px 16px 0 0;
    overflow: hidden;
}

.fm-quickview-image img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.fm-quickview-body {
    padding: 16px 20px 20px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.fm-quickview-name {
    font-size: 16px;
    font-weight: 700;
    color: var(--fm-text, #1a1a2e);
    text-decoration: none;
}

.fm-quickview-unit {
    font-size: 12px;
    color: var(--fm-text-secondary, #667085);
}

.fm-quickview-footer {
    border-top: 1px solid var(--fm-border, #e5e7eb);
    margin-top: 6px;
    padding-top: 12px;
}

.fm-quickview-variants {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-top: 8px;
    border-top: 1px solid var(--fm-border, #e5e7eb);
    padding-top: 12px;
}

.fm-quickview-variant-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 8px 10px;
    border: 1px solid var(--fm-border, #e5e7eb);
    border-radius: var(--fm-radius, 10px);
}

.fm-quickview-variant-info {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}

.fm-quickview-variant-name {
    font-size: 13px;
    font-weight: 600;
    color: var(--fm-text, #1a1a2e);
}

.fm-quickview-variant-row .fm-product-add {
    min-width: 64px;
}

/* ==========================================
   RESPONSIVE
   ========================================== */
@media (max-width: 380px) {
    .fm-product-card {
        min-height: 190px;
        max-height: 280px;
    }
    .fm-product-name {
        font-size: 11px;
        min-height: 24px;
        max-height: 24px;
    }
    .fm-product-price strong {
        font-size: 12px;
    }
    .fm-product-price small {
        font-size: 9px;
    }
    .fm-product-add {
        min-width: 56px;
        height: 26px;
        padding: 0 10px;
        font-size: 11px;
    }
    .fm-product-stepper {
        height: 26px;
    }
    .fm-stepper-btn {
        width: 22px;
        height: 22px;
    }
    .fm-stepper-btn svg {
        width: 12px;
        height: 12px;
    }
    .fm-product-stepper strong {
        font-size: 11px;
        min-width: 14px;
    }
}

@media (min-width: 481px) {
    .fm-product-card {
        min-height: 220px;
        max-height: 320px;
    }
    .fm-product-name {
        font-size: 12px;
        min-height: 28px;
        max-height: 28px;
    }
    .fm-product-price strong {
        font-size: 14px;
    }
    .fm-product-add {
        min-width: 68px;
        height: 30px;
        padding: 0 12px;
        font-size: 12px;
    }
    .fm-product-stepper {
        height: 30px;
    }
    .fm-stepper-btn {
        width: 26px;
        height: 26px;
    }
    .fm-stepper-btn svg {
        width: 14px;
        height: 14px;
    }
    .fm-product-stepper strong {
        font-size: 12px;
        min-width: 16px;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    if (window.__storefrontProductCardScriptReady) {
        return;
    }
    window.__storefrontProductCardScriptReady = true;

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

    function publishCartUpdate(data) {
        const payload = data?.data || data || {};
        window.HyperLocal = window.HyperLocal || {};
        window.HyperLocal.cartPayload = payload;
        document.dispatchEvent(new CustomEvent('storefront:cart-updated', { detail: payload }));
    }

    // ==========================================
    // PRODUCT DETAILS NAVIGATION
    // ==========================================
    function isProductCardControl(target) {
        return Boolean(target.closest('a, button, input, select, textarea, label, form, [data-product-actions], [data-cart-stepper], [data-add-to-cart]'));
    }

    document.addEventListener('click', function(e) {
        const card = e.target.closest('[data-product-card][data-product-url]');
        if (!card || isProductCardControl(e.target)) return;
        const url = card.dataset.productUrl;
        if (url) window.location.assign(url);
    });

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const card = e.target.closest('[data-product-card][data-product-url]');
        if (!card || isProductCardControl(e.target)) return;
        const url = card.dataset.productUrl;
        if (!url) return;
        e.preventDefault();
        window.location.assign(url);
    });

    // ==========================================
    // WISHLIST TOGGLE
    // ==========================================
    document.addEventListener('click', async function(e) {
        const btn = e.target.closest('[data-product-wishlist]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        if (btn.dataset.pending === 'true') return;
        btn.dataset.pending = 'true';

        try {
            const response = await fetch(btn.dataset.productWishlist, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            const data = await response.json();
            if (response.status === 401 && data.login_url) {
                window.location.href = data.login_url;
                return;
            }
            if (data.success !== false) {
                btn.classList.toggle('is-active');
                showToast(btn.classList.contains('is-active') ? 'Saved to wishlist' : 'Removed from wishlist', 'success');
            }
        } catch (error) {
            console.error('Wishlist toggle error:', error);
            showToast('Failed to update wishlist', 'error');
        } finally {
            delete btn.dataset.pending;
        }
    });

    // ==========================================
    // QUICK VIEW MODAL
    // ==========================================
    document.addEventListener('click', function(e) {
        const openBtn = e.target.closest('[data-quick-view-open]');
        if (openBtn) {
            e.preventDefault();
            e.stopPropagation();
            const modal = document.getElementById(openBtn.dataset.quickViewOpen);
            if (modal) {
                modal.hidden = false;
                document.body.classList.add('fm-quickview-open');
            }
            return;
        }
        const closeBtn = e.target.closest('[data-quick-view-close]');
        if (closeBtn) {
            e.preventDefault();
            const modal = closeBtn.closest('[data-quick-view]');
            if (modal) {
                modal.hidden = true;
                document.body.classList.remove('fm-quickview-open');
            }
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Escape') return;
        document.querySelectorAll('[data-quick-view]:not([hidden])').forEach((modal) => {
            modal.hidden = true;
            document.body.classList.remove('fm-quickview-open');
        });
    });

    // ==========================================
    // ADD TO CART
    // ==========================================
    document.addEventListener('click', async function(e) {
        const addBtn = e.target.closest('[data-add-to-cart]');
        if (!addBtn) return;
        if (addBtn.dataset.cartPending === 'true') return;
        e.preventDefault();
        e.stopPropagation();
        addBtn.dataset.cartPending = 'true';
        addBtn.disabled = true;

        const productId = addBtn.dataset.productId;
        const variantId = addBtn.dataset.variantId;
        const card = addBtn.closest('[data-product-card]');
        const addLabel = addBtn.querySelector('.fm-add-label');
        const checkLabel = addBtn.querySelector('.fm-add-check');

        if (!productId) {
            showToast('Product not found', 'error');
            return;
        }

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
                body: JSON.stringify({
                    product_id: productId,
                    product_variant_id: variantId || null,
                    quantity: 1
                })
            });

            const data = await response.json();

            if (response.status === 401 && data.login_url) {
                window.location.href = data.login_url;
                return;
            }

            if (response.ok && data.success) {
                updateCartBadge(data.cart_count ?? data.data?.cart_count ?? 0);
                publishCartUpdate(data);
                const wrapper = card?.querySelector('[data-product-actions]');
                if (wrapper) {
                    const cartItemId = data.cart_item_id || data.data?.cart_item_id || '';
                    wrapper.innerHTML = `
                        <div class="fm-product-stepper" data-cart-stepper>
                            <button type="button" class="fm-stepper-btn" data-cart-decrement data-cart-item-id="${cartItemId}" data-product-id="${productId}" data-variant-id="${variantId || ''}" aria-label="Decrease quantity">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                    <line x1="5" y1="12" x2="19" y2="12"/>
                                </svg>
                            </button>
                            <strong data-cart-quantity>1</strong>
                            <button type="button" class="fm-stepper-btn" data-cart-increment data-cart-item-id="${cartItemId}" data-product-id="${productId}" data-variant-id="${variantId || ''}" aria-label="Increase quantity">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                    <line x1="12" y1="5" x2="12" y2="19"/>
                                    <line x1="5" y1="12" x2="19" y2="12"/>
                                </svg>
                            </button>
                        </div>
                    `;
                    bindStepperEvents(wrapper);
                }

                showToast('Added to cart!', 'success');
                setTimeout(() => {
                    if (addLabel) addLabel.style.display = 'inline';
                    if (checkLabel) checkLabel.style.display = 'none';
                    addBtn.classList.remove('is-added');
                    delete addBtn.dataset.cartPending;
                    addBtn.disabled = false;
                }, 1500);
            } else {
                showToast(data.message || 'Failed to add', 'error');
                if (addLabel) addLabel.style.display = 'inline';
                if (checkLabel) checkLabel.style.display = 'none';
                addBtn.classList.remove('is-added');
                delete addBtn.dataset.cartPending;
                addBtn.disabled = false;
            }
        } catch (error) {
            console.error('Add to cart error:', error);
            showToast('Network error', 'error');
            if (addLabel) addLabel.style.display = 'inline';
            if (checkLabel) checkLabel.style.display = 'none';
            addBtn.classList.remove('is-added');
            delete addBtn.dataset.cartPending;
            addBtn.disabled = false;
        }
    });

    // ==========================================
    // STEPPER EVENTS
    // ==========================================
    function bindStepperEvents(container) {
        const decrement = container.querySelector('[data-cart-decrement]');
        const increment = container.querySelector('[data-cart-increment]');

        if (decrement) {
            decrement.removeEventListener('click', null);
            decrement.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopImmediatePropagation();
                handleQuantityChange(this, -1);
            });
        }

        if (increment) {
            increment.removeEventListener('click', null);
            increment.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopImmediatePropagation();
                handleQuantityChange(this, 1);
            });
        }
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
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                });

                if (response.ok) {
                    const data = await response.json();
                    updateCartBadge(data.cart_count ?? data.data?.cart_count ?? 0);
                    publishCartUpdate(data);
                    const wrapper = card?.querySelector('[data-product-actions]');
                    if (wrapper) {
                        wrapper.innerHTML = `
                            <button type="button" class="fm-product-add" data-add-to-cart data-product-id="${productId}" data-variant-id="${variantId || ''}" aria-label="Add to cart">
                                <svg class="fm-add-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                                <span class="fm-add-label">Add</span>
                                <span class="fm-add-check" style="display:none;">Added</span>
                            </button>
                        `;
                    }
                    showToast('Removed from cart', 'success');
                }
            } catch (error) {
                console.error('Remove from cart error:', error);
                showToast('Failed to update', 'error');
            }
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
                updateCartBadge(data.cart_count ?? data.data?.cart_count ?? 0);
                publishCartUpdate(data);
            }
        } catch (error) {
            console.error('Update cart error:', error);
            showToast('Failed to update', 'error');
            if (quantityDisplay) quantityDisplay.textContent = current;
        }
    }

    // ==========================================
    // BIND EXISTING STEPPERS
    // ==========================================
    document.querySelectorAll('[data-cart-stepper]').forEach((stepper) => {
        bindStepperEvents(stepper.parentElement || stepper);
    });

});
</script>
@endif
