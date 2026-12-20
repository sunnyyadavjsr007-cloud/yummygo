@php
    $currency = \App\Models\AppSetting::getValue('currency_symbol', '₹');
    $banner = $banners->first();
    $heroImage = $banner?->image ? \App\Services\MediaStorage::url($banner->image) : null;
    $categorySection = $homeSections->first(fn ($section) => in_array($section['type'], ['categories', 'cuisine_grid'], true));
    $subcategorySections = $homeSections->filter(fn ($section) => in_array($section['type'], ['subcategory_product_sections', 'subcategory_products', 'sub_category_products', 'subcategory_shelves'], true));
    $productSections = $homeSections->filter(fn ($section) => collect($section['items'] ?? [])->contains(fn ($item) => data_get($item, 'price') !== null && data_get($item, 'restaurant_id') !== null));
    $storeSections = $homeSections->filter(fn ($section) => in_array($section['type'], ['restaurant_grid', 'featured_restaurants', 'recommended_for_you', 'nearby_restaurants', 'popular_restaurants', 'new_arrivals', 'trending_near_you', 'shop_by_brand'], true));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hyperdash</title>
    @include('services.partials.pwa-style', ['accent' => '#168A23', 'accentDark' => '#075A28'])
    <style>
        .g-address small{display:block;font-size:11px;font-weight:600}.g-address strong{font-size:17px}.g-search{border-radius:28px;height:54px}.g-hero{height:205px;border-radius:16px}.g-categories{grid-auto-columns:78px}.g-category{display:grid;gap:7px;text-align:center;font-size:11px;font-weight:800}.g-category img,.g-category span{width:72px;height:72px;border-radius:15px;object-fit:cover;background:#f6f4e9}.g-category span{display:grid;place-items:center;color:var(--svc-accent);font-size:27px}.g-products{grid-auto-columns:158px}.g-product{height:238px;display:flex;flex-direction:column}.g-product .svc-thumb{height:112px;object-fit:contain}.g-add{float:right;width:36px;height:36px;border-radius:50%;display:grid;place-items:center;background:var(--svc-accent);color:#fff;font-size:24px}.g-trust{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:22px;padding:16px 8px;background:#f3f8e8;border-radius:14px;text-align:center;font-size:10px;font-weight:800}.g-trust b{display:block;color:var(--svc-accent);font-size:23px}
    </style>
</head>
<body>
<main class="svc-shell">
    <header class="svc-top">
        <div class="svc-loc g-address"><span class="svc-icon">●</span><span><small>Deliver to</small><strong>{{ request('location', 'Choose delivery location') }}</strong></span></div>
        <a class="svc-icon" href="{{ route('customer.orders.index', ['service_type' => 'grocery']) }}">♢</a>
    </header>
    <form class="svc-search g-search" action="{{ route('pwa.grocery.index') }}" method="GET">
        <span>⌕</span><input name="q" value="{{ request('q') }}" placeholder="Search for Milk, Bread, Eggs..."><button class="svc-icon" type="submit">↵</button>
    </form>
    @if($banner)
        <section class="svc-hero g-hero">
            <h1>{{ $banner->title }}</h1><p>{{ $banner->description }}</p>
            @if($heroImage)<img src="{{ $heroImage }}" alt="{{ $banner->title }}">@endif
        </section>
    @endif

    @if($categorySection && collect($categorySection['items'] ?? [])->isNotEmpty())
        <div class="svc-scroll g-categories">
            @foreach($categorySection['items'] as $category)
                <a class="g-category" href="{{ route('pwa.grocery.index', ['q' => data_get($category, 'name')]) }}">
                    @if(data_get($category, 'image_url') ?: data_get($category, 'image'))<img src="{{ data_get($category, 'image_url') ?: data_get($category, 'image') }}" alt="{{ data_get($category, 'name') }}">@else<span>G</span>@endif
                    {{ data_get($category, 'name') }}
                </a>
            @endforeach
        </div>
    @endif

    @foreach($subcategorySections as $section)
        @php
            $shelves = collect($section['items'] ?? [])->filter(fn ($shelf) => collect(data_get($shelf, 'products', []))->isNotEmpty());
        @endphp
        @if($shelves->isNotEmpty())
            <section>
                <div class="svc-section"><h2>{{ $section['title'] ?? 'Shop By Subcategory' }}</h2><a href="{{ route('pwa.grocery.index') }}">View All â†’</a></div>
                @foreach($shelves as $shelf)
                    @php
                        $shelfProducts = collect(data_get($shelf, 'products', []))
                            ->filter(fn ($item) => data_get($item, 'price') !== null && data_get($item, 'restaurant_id') !== null)
                            ->take(8);
                    @endphp
                    @if($shelfProducts->isNotEmpty())
                        <div class="svc-section" style="padding-top:4px"><h2 style="font-size:16px">{{ data_get($shelf, 'title') ?: data_get($shelf, 'name') }}</h2><a href="{{ route('pwa.grocery.index', ['q' => data_get($shelf, 'name')]) }}">View All â†’</a></div>
                        <div class="svc-scroll g-products">
                            @foreach($shelfProducts as $item)
                                <article class="svc-card svc-product g-product">
                                    @if(data_get($item, 'image_url') ?: data_get($item, 'image'))<img class="svc-thumb" src="{{ data_get($item, 'image_url') ?: data_get($item, 'image') }}" alt="{{ data_get($item, 'name') }}">@else<div class="svc-fallback">G</div>@endif
                                    <h3 class="svc-name">{{ data_get($item, 'name') }}</h3><p class="svc-meta">{{ data_get($item, 'restaurant_name') }}</p>
                                    <div style="margin-top:auto"><span class="svc-price">{{ $currency }}{{ number_format(data_get($item, 'discounted_price') ?? data_get($item, 'price'), \App\Models\AppSetting::currencyDecimals()) }}</span><a class="g-add" href="{{ route('pwa.grocery.store', data_get($item, 'restaurant_id')) }}">+</a></div>
                                </article>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </section>
        @endif
    @endforeach

    @foreach($productSections as $section)
        <section><div class="svc-section"><h2>{{ $section['title'] }}</h2><a href="{{ route('pwa.grocery.index') }}">View All →</a></div>
            <div class="svc-scroll g-products">
                @foreach($section['items'] as $item)
                    <article class="svc-card svc-product g-product">
                        @if(data_get($item, 'image_url') ?: data_get($item, 'image'))<img class="svc-thumb" src="{{ data_get($item, 'image_url') ?: data_get($item, 'image') }}" alt="{{ data_get($item, 'name') }}">@else<div class="svc-fallback">G</div>@endif
                        <h3 class="svc-name">{{ data_get($item, 'name') }}</h3><p class="svc-meta">{{ data_get($item, 'restaurant_name') }}</p>
                        <div style="margin-top:auto"><span class="svc-price">{{ $currency }}{{ number_format(data_get($item, 'discounted_price') ?? data_get($item, 'price'), \App\Models\AppSetting::currencyDecimals()) }}</span><a class="g-add" href="{{ route('pwa.grocery.store', data_get($item, 'restaurant_id')) }}">+</a></div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    @foreach($storeSections as $section)
        <section><div class="svc-section"><h2>{{ $section['title'] }}</h2><a href="{{ route('pwa.grocery.index') }}">View All →</a></div>
            @forelse($section['items'] as $store)
                <a class="svc-card svc-row" href="{{ route('pwa.grocery.store', data_get($store, 'restaurant_id') ?: data_get($store, 'id')) }}">
                    @if(data_get($store, 'logo_image') ?: data_get($store, 'image'))<img class="svc-thumb" src="{{ data_get($store, 'logo_image') ?: data_get($store, 'image') }}" alt="{{ data_get($store, 'name') }}">@else<div class="svc-fallback">S</div>@endif
                    <div style="min-width:0;flex:1"><h3 class="svc-name">{{ data_get($store, 'name') }}</h3><p class="svc-meta">{{ data_get($store, 'delivery_time') ? data_get($store, 'delivery_time').' min delivery' : 'Delivery time unavailable' }}</p></div><strong>›</strong>
                </a>
            @empty<div class="svc-card svc-empty">No stores are available in this section.</div>@endforelse
        </section>
    @endforeach

    <div class="g-trust"><div><b>✓</b>Quality Products</div><div><b>♜</b>Fast Delivery</div><div><b>◉</b>Customer Support</div></div>
</main>
@include('services.partials.grocery-nav')
</body>
</html>
