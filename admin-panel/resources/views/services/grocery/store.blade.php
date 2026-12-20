@php
    $currency = \App\Models\AppSetting::getValue('currency_symbol', '₹');
    $logo = $store->logo_image ? \App\Services\MediaStorage::url($store->logo_image) : null;
    $cover = $store->cover_image ? \App\Services\MediaStorage::url($store->cover_image) : $logo;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $store->name }} Store</title>
    @include('services.partials.pwa-style', ['accent' => '#078B2F', 'accentDark' => '#0E6F2C'])
</head>
<body>
<main class="svc-shell">
    <header class="svc-top">
        <a class="svc-icon" href="{{ route('pwa.grocery.index') }}">‹</a>
        <h1 class="svc-title">{{ $store->name }}</h1>
        <button class="svc-icon" type="button" onclick="goCheckout()">🛒</button>
    </header>

    <section class="svc-hero">
        <h2>{{ $store->name }}</h2>
        <p>{{ number_format($store->rating ?? 0, 1) }} ★ • {{ $store->delivery_time ?? 'Delivery time unavailable' }} • {{ $store->is_open ? 'Open' : 'Closed' }}</p>
        @if($promos->isNotEmpty())
            <span class="svc-btn light">{{ $promos->first()->code ?? 'Offer available' }}</span>
        @endif
        @if($cover)
            <img src="{{ $cover }}" alt="{{ $store->name }}">
        @endif
    </section>

    @foreach($store->categories as $category)
        @php $items = $category->menuItems->where('is_available', true); @endphp
        @continue($items->isEmpty())
        <section>
            <div class="svc-section">
                <h2>{{ $category->name }}</h2>
                <a href="#top">Top</a>
            </div>
            @foreach($items as $item)
                <article class="svc-card svc-row">
                    @if($item->image)
                        <img class="svc-thumb" src="{{ \App\Services\MediaStorage::url($item->image) }}" alt="{{ $item->name }}">
                    @else
                        <div class="svc-fallback">{{ strtoupper(substr($item->name, 0, 1)) }}</div>
                    @endif
                    <div style="min-width:0;flex:1">
                        <h3 class="svc-name">{{ $item->name }}</h3>
                        <p class="svc-meta">{{ $item->description }}</p>
                        <div class="svc-price">{{ $currency }}{{ number_format($item->discounted_price ?? $item->price, \App\Models\AppSetting::currencyDecimals()) }} @if($item->discounted_price)<del>{{ $currency }}{{ number_format($item->price, \App\Models\AppSetting::currencyDecimals()) }}</del>@endif</div>
                    </div>
                    <button class="svc-btn" type="button" onclick="addItem({{ $item->id }}, @js($item->name), {{ (float) ($item->discounted_price ?? $item->price) }})">Add</button>
                </article>
            @endforeach
        </section>
    @endforeach

    @if($store->categories->flatMap->menuItems->isEmpty())
        <div class="svc-card svc-empty">This store has no approved Hyperdash items listed right now.</div>
    @endif
</main>
@include('services.partials.grocery-nav')
<script>
    const storeId = @json($store->id);
    const storeOpen = @json((bool) $store->is_open);
    let cart = [];
    try { cart = JSON.parse(localStorage.getItem('cart_' + storeId) || '[]'); } catch (e) { cart = []; }
    function syncCart() {
        localStorage.setItem('cart_' + storeId, JSON.stringify(cart));
        localStorage.setItem('checkout_cart', JSON.stringify(cart));
        localStorage.setItem('checkout_restaurant_id', storeId);
    }
    function addItem(id, name, price) {
        if (!storeOpen) { alert('This store is currently closed.'); return; }
        const existing = cart.find((item) => item.id === id);
        if (existing) existing.quantity += 1;
        else cart.push({ id, name, price:Number(price), base_price:Number(price), quantity:1, selected_variant:null, selected_add_ons:[], option_key:'{}' });
        syncCart();
    }
    function goCheckout() {
        syncCart();
        if (!cart.length) { alert('Add at least one item first.'); return; }
        window.location.href = @json(route('checkout.index')) + '?cart=' + encodeURIComponent(JSON.stringify(cart));
    }
</script>
</body>
</html>
