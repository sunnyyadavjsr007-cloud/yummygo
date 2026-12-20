{{-- resources/views/storefront/partials/store-card.blade.php --}}
@php
    $cover = \App\Support\StorefrontPresenter::storeCover($store);
    $logo = \App\Support\StorefrontPresenter::storeLogo($store);
    $storeProducts = collect(data_get($store, 'products', data_get($store, 'menu_items', [])));
    $fallbackProductImage = $storeProducts->first() ? \App\Support\StorefrontPresenter::productImage($storeProducts->first()) : null;
    $storeId = data_get($store, 'slug') ?: data_get($store, 'id');
    $storeName = data_get($store, 'name', 'Store');
    $storeUrl = route('storefront.stores.show', ['store' => $storeId] + array_filter([
        'zone' => $selectedZone?->slug,
        'service' => $selectedService ?? null,
    ]));
    $distanceValue = data_get($store, 'delivery_radius_km', data_get($store, 'distance'));
    $distance = $distanceValue ? number_format((float) $distanceValue, 1) . ' km' : 'Nearby';
    $isOpen = (bool) data_get($store, 'is_open', data_get($store, 'is_open_now', true));
    $etaLabel = data_get($store, 'meta.eta_label') ?: ($isOpen ? 'Accepting orders' : 'Scheduled orders');
    $etaMinutes = (int) (data_get($store, 'meta.eta_minutes') ?: data_get($store, 'eta_minutes') ?: data_get($store, 'delivery_time') ?: 30);
    $ratingCount = (int) (data_get($store, 'reviews_count') ?? data_get($store, 'total_ratings') ?? 0);
    $ratingAverage = (float) (data_get($store, 'reviews_avg_rating') ?? data_get($store, 'rating') ?? 0);
    $rating = $ratingAverage > 0 && $ratingCount > 0 ? number_format($ratingAverage, 1) : null;
    $minimumOrder = data_get($store, 'minimum_order_amount', data_get($store, 'min_order_amount'));
    $minOrder = $minimumOrder ? \App\Support\StorefrontPresenter::money($minimumOrder) : null;
    $storeService = $selectedService ?? 'grocery';
    $isFoodStore = in_array($storeService, ['food', 'restaurant'], true);
    $isGroceryStore = in_array($storeService, ['grocery', 'hyperlocal'], true);
@endphp

<article class="fm-store-card" data-store-id="{{ data_get($store, 'id') }}">
    {{-- Store Cover --}}
    <a href="{{ $storeUrl }}" class="fm-store-cover">
        @if($cover || $fallbackProductImage)
            <img src="{{ $cover ?: $fallbackProductImage }}" alt="{{ $storeName }}" loading="lazy" width="400" height="160">
        @else
            <div class="fm-store-cover-placeholder">
                <span>{{ Str::upper(Str::substr($storeName, 0, 1)) }}</span>
            </div>
        @endif
        
        {{-- Status Badge --}}
        <span class="fm-store-status {{ $isOpen ? 'is-open' : 'is-closed' }}">
            {{ $isOpen ? 'Open' : 'Closed' }}
        </span>

        {{-- ETA Badge --}}
        <span class="fm-store-eta">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <polyline points="12 6 12 12 16 14"/>
            </svg>
            {{ $etaMinutes }}-{{ $etaMinutes + 5 }} mins
        </span>
    </a>

    {{-- Store Info --}}
    <div class="fm-store-body">
        <div class="fm-store-header">
            <div class="fm-store-logo">
                @if($logo)
                    <img src="{{ $logo }}" alt="{{ $storeName }}" loading="lazy" width="48" height="48">
                @else
                    <span>{{ Str::upper(Str::substr($storeName, 0, 1)) }}</span>
                @endif
            </div>
            
            <div class="fm-store-name-wrapper">
                <a href="{{ $storeUrl }}" class="fm-store-name">{{ $storeName }}</a>
                @if($rating)
                    <span class="fm-store-rating">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" fill="#f59e0b"/>
                        </svg>
                        <strong>{{ $rating }}</strong>
                        <span>({{ $ratingCount }})</span>
                    </span>
                @endif
            </div>
        </div>

        {{-- Store Description --}}
        @if(data_get($store, 'description'))
            <p class="fm-store-description">{{ Str::limit(data_get($store, 'description'), 60) }}</p>
        @endif

        {{-- Store Meta --}}
        <div class="fm-store-meta">
            @if(data_get($store, 'city'))
                <span class="fm-store-meta-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
                        <circle cx="12" cy="10" r="3"/>
                    </svg>
                    {{ data_get($store, 'city') }}
                </span>
            @endif
            
            <span class="fm-store-meta-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/>
                    <polyline points="12 6 12 12 16 14"/>
                </svg>
                {{ $distance }}
            </span>

            @if($minOrder)
                <span class="fm-store-meta-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="8" x2="12" y2="16"/>
                        <line x1="8" y1="12" x2="16" y2="12"/>
                    </svg>
                    Min {{ $minOrder }}
                </span>
            @endif

            @if($isOpen)
                <span class="fm-store-meta-item fm-store-delivery-free">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>
                    </svg>
                    Free Delivery*
                </span>
            @endif
        </div>

        {{-- Action Button --}}
        <a href="{{ $storeUrl }}" class="fm-store-action">
            @if($isFoodStore)
                View Menu
            @else
                Shop Now
            @endif
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="9 18 15 12 9 6"/>
            </svg>
        </a>
    </div>
</article>

<style>
/* ==========================================
   STORE CARD - FreshMart Style
   ========================================== */
.fm-store-card {
    background: var(--fm-card-bg, #ffffff);
    border-radius: var(--fm-radius, 12px);
    box-shadow: var(--fm-shadow, 0 2px 8px rgba(0,0,0,0.06));
    overflow: hidden;
    transition: transform var(--fm-transition, 0.25s ease), box-shadow var(--fm-transition, 0.25s ease);
    display: flex;
    flex-direction: column;
    height: 100%;
}

.fm-store-card:active {
    transform: scale(0.98);
}

.fm-store-card:hover {
    box-shadow: var(--fm-shadow-lg, 0 8px 30px rgba(0,0,0,0.12));
}

/* ===== Store Cover ===== */
.fm-store-cover {
    position: relative;
    display: block;
    width: 100%;
    aspect-ratio: 16 / 9;
    overflow: hidden;
    background: var(--fm-bg, #f5f7f8);
    flex-shrink: 0;
}

.fm-store-cover img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.fm-store-cover-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, var(--fm-primary-light, #e8f5e9), var(--fm-primary, #2daa37));
    color: white;
    font-size: 48px;
    font-weight: 700;
}

/* ===== Status Badge ===== */
.fm-store-status {
    position: absolute;
    top: 8px;
    left: 8px;
    padding: 2px 10px;
    border-radius: var(--fm-radius-sm, 6px);
    font-size: 10px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    z-index: 2;
}

.fm-store-status.is-open {
    background: #22c55e;
    color: white;
}

.fm-store-status.is-closed {
    background: #ef4444;
    color: white;
}

/* ===== ETA Badge ===== */
.fm-store-eta {
    position: absolute;
    bottom: 8px;
    right: 8px;
    background: rgba(0,0,0,0.7);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    color: white;
    padding: 2px 10px;
    border-radius: var(--fm-radius-sm, 6px);
    font-size: 10px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 4px;
    z-index: 2;
}

.fm-store-eta svg {
    width: 12px;
    height: 12px;
    color: var(--fm-accent, #ffc107);
}

/* ===== Store Body ===== */
.fm-store-body {
    padding: 12px 14px 14px;
    display: flex;
    flex-direction: column;
    flex: 1;
}

/* ===== Store Header ===== */
.fm-store-header {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 6px;
}

.fm-store-logo {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    overflow: hidden;
    background: var(--fm-bg, #f5f7f8);
    flex-shrink: 0;
    border: 2px solid var(--fm-border, #e5e7eb);
    display: flex;
    align-items: center;
    justify-content: center;
}

.fm-store-logo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.fm-store-logo span {
    font-size: 18px;
    font-weight: 700;
    color: var(--fm-primary, #2daa37);
}

.fm-store-name-wrapper {
    flex: 1;
    min-width: 0;
    padding-top: 2px;
}

.fm-store-name {
    font-size: 15px;
    font-weight: 700;
    color: var(--fm-text, #1a1a2e);
    text-decoration: none;
    display: -webkit-box;
    -webkit-line-clamp: 1;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.fm-store-name:hover {
    color: var(--fm-primary, #2daa37);
}

.fm-store-rating {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    font-size: 11px;
    color: var(--fm-text-secondary, #6b7280);
    margin-top: 1px;
}

.fm-store-rating svg {
    width: 12px;
    height: 12px;
    fill: #f59e0b;
}

.fm-store-rating strong {
    font-weight: 600;
    color: var(--fm-text, #1a1a2e);
}

.fm-store-rating span {
    color: var(--fm-text-light, #9ca3af);
}

/* ===== Store Description ===== */
.fm-store-description {
    font-size: 12px;
    color: var(--fm-text-secondary, #6b7280);
    margin: 0 0 6px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    line-height: 1.4;
    min-height: 32px;
}

/* ===== Store Meta ===== */
.fm-store-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 12px;
    margin: 4px 0 10px;
}

.fm-store-meta-item {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 11px;
    color: var(--fm-text-secondary, #6b7280);
}

.fm-store-meta-item svg {
    width: 14px;
    height: 14px;
    color: var(--fm-text-light, #9ca3af);
}

.fm-store-delivery-free {
    color: var(--fm-primary, #2daa37);
    font-weight: 600;
}

.fm-store-delivery-free svg {
    color: var(--fm-primary, #2daa37);
}

/* ===== Action Button ===== */
.fm-store-action {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 16px;
    background: var(--fm-primary, #2daa37);
    color: white;
    border: none;
    border-radius: var(--fm-radius-sm, 6px);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    transition: background var(--fm-transition, 0.25s ease), transform var(--fm-transition, 0.25s ease);
    margin-top: auto;
    width: 100%;
}

.fm-store-action:active {
    transform: scale(0.97);
}

.fm-store-action:hover {
    background: var(--fm-primary-dark, #1e8a2a);
}

.fm-store-action svg {
    width: 16px;
    height: 16px;
    transition: transform var(--fm-transition, 0.25s ease);
}

.fm-store-action:hover svg {
    transform: translateX(2px);
}

/* ==========================================
   STORE GRID - Multiple cards
   ========================================== */
.fm-store-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

/* ==========================================
   RESPONSIVE
   ========================================== */
@media (max-width: 380px) {
    .fm-store-grid {
        gap: 8px;
    }
    .fm-store-body {
        padding: 8px 10px 10px;
    }
    .fm-store-name {
        font-size: 13px;
    }
    .fm-store-logo {
        width: 36px;
        height: 36px;
    }
    .fm-store-logo span {
        font-size: 14px;
    }
    .fm-store-description {
        font-size: 11px;
        min-height: 28px;
    }
    .fm-store-meta-item {
        font-size: 10px;
    }
    .fm-store-action {
        font-size: 12px;
        padding: 6px 12px;
    }
}

@media (min-width: 481px) {
    .fm-store-grid {
        grid-template-columns: repeat(3, 1fr);
        gap: 16px;
    }
    .fm-store-body {
        padding: 14px 16px 16px;
    }
}

@media (min-width: 768px) {
    .fm-store-grid {
        grid-template-columns: repeat(4, 1fr);
        gap: 20px;
    }
    .fm-store-name {
        font-size: 16px;
    }
    .fm-store-logo {
        width: 52px;
        height: 52px;
    }
    .fm-store-cover {
        aspect-ratio: 16 / 8;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    // ==========================================
    // STORE CARD INTERACTIONS
    // ==========================================
    document.querySelectorAll('.fm-store-card').forEach((card) => {
        // Click on card to navigate (except when clicking on action button or links)
        card.addEventListener('click', function(e) {
            const target = e.target.closest('a, button, .fm-store-action');
            if (target) return;
            
            const link = this.querySelector('.fm-store-name');
            if (link) {
                window.location.href = link.href;
            }
        });

        // Touch feedback
        card.addEventListener('touchstart', function() {
            this.style.transform = 'scale(0.98)';
        }, { passive: true });

        card.addEventListener('touchend', function() {
            this.style.transform = '';
        }, { passive: true });

        card.addEventListener('touchcancel', function() {
            this.style.transform = '';
        }, { passive: true });
    });

    // ==========================================
    // STORE STATUS AUTO-REFRESH (Optional)
    // ==========================================
    function checkStoreStatus() {
        const now = new Date();
        const hour = now.getHours();
        const isOpen = hour >= 7 && hour < 22;
        
        document.querySelectorAll('.fm-store-status').forEach((badge) => {
            if (!badge.classList.contains('is-open') && !badge.classList.contains('is-closed')) {
                badge.classList.add(isOpen ? 'is-open' : 'is-closed');
                badge.textContent = isOpen ? 'Open' : 'Closed';
            }
        });
    }

    checkStoreStatus();

});
</script>
