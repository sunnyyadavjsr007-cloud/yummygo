{{-- resources/views/storefront/home-v2.blade.php --}}
@extends('storefront.layout')

@section('title', ($pageTitle ?? trans_key('storefront.pageTitles.home')).' - '.($appName ?? config('app.name', 'HyperLocal')))
@section('body_class', 'sf-app-v2-home')

@php
    $currentService = $selectedService ?? $service ?? 'grocery';
    $isFoodService = $currentService === 'food';
    $storefrontQuery = array_filter([
        'zone' => $selectedZone?->slug,
        'service' => $currentService,
    ]);
    $homeLocationState = collect($storefrontLocationState ?? []);
    $showLocationState = $homeLocationState->isNotEmpty() && ! (bool) $homeLocationState->get('serviceable', true);
    $servicesForHeader = collect($storefrontServices ?? [])->map(function ($service) {
        $key = data_get($service, 'key', data_get($service, 'slug', 'grocery'));
        return [
            'key' => $key === 'hyperlocal' ? 'grocery' : $key,
            'name' => data_get($service, 'label', data_get($service, 'name', ucfirst((string) $key))),
            'image' => data_get($service, 'header_icon_url', data_get($service, 'image')),
            'color' => data_get($service, 'header_color', '#138A36'),
        ];
    })->filter(fn ($service) => filled($service['key']) && filled($service['name']))->values();
    if ($servicesForHeader->isEmpty()) {
        $servicesForHeader = collect([
            ['key' => 'food', 'name' => 'Food', 'image' => null, 'color' => '#FF7A1A'],
            ['key' => 'grocery', 'name' => 'Hyperdash', 'image' => null, 'color' => '#138A36'],
        ]);
    }
    $activeService = $servicesForHeader->firstWhere('key', $currentService) ?: $servicesForHeader->first();
    $activeColor = $storefrontServiceColor ?? data_get($activeService, 'color', $isFoodService ? '#FF7A1A' : '#138A36');
    $activeColor = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $activeColor) ? strtoupper((string) $activeColor) : ($isFoodService ? '#FF7A1A' : '#138A36');
    $selectedLocationLabel = trim((string) (request('delivery_location') ?: request('location') ?: request('address') ?: session('delivery_location') ?: data_get(session('selected_delivery_address', []), 'address') ?: data_get(session('selected_delivery_address', []), 'label') ?: ''));
    $defaultLocationLabel = \App\Models\AppSetting::getValue('default_delivery_location', 'Select delivery address');
    $locationLabel = $selectedLocationLabel !== '' ? $selectedLocationLabel : $defaultLocationLabel;
    $locationTitle = trim(Str::before((string) $locationLabel, ','));
    if ($locationTitle === '' || Str::lower($locationTitle) === 'select delivery address') {
        $locationTitle = 'Deliver to';
    }
    $searchHint = $isFoodService ? 'Search "biryani"' : 'Search "tea"';
    $categoryItems = collect($categories ?? $foodCuisines ?? [])->values();
    $storeItems = collect($stores ?? $foodRestaurants ?? [])->values();
    $productItems = collect($products ?? $foodProducts ?? [])->values();
    $sections = collect($frontendSections ?? [])->filter(fn ($section) => (bool) data_get($section, 'enabled', true))->values();
    $bannerTypes = ['hero_banner', 'banner_carousel', 'banners', 'banner_strip', 'promotional_banners', 'promo_banner', 'offer_banner'];
    $categoryTypes = ['categories', 'cuisine_grid', 'category_grid', 'category_scroller', 'shop_by_category', 'shop_by_categories'];
    $productTypes = ['popular_dishes', 'popular_items', 'recommended_items', 'best_sellers', 'product_shelf', 'product_shelves', 'product_rail', 'product_grid', 'product_scroller', 'product_shelf_grid', 'product_shelf_scroller', 'shelf_products', 'menu_items', 'featured_products', 'featured_items', 'products_for_you'];
    $subcategoryProductTypes = ['subcategory_product_sections', 'subcategory_products', 'sub_category_products', 'subcategory_shelves'];
    $storeTypes = ['restaurant_grid', 'featured_restaurants', 'nearby_restaurants', 'popular_restaurants', 'new_arrivals', 'trending_near_you', 'restaurant_discovery', 'store_grid', 'store_scroller', 'nearby_stores', 'popular_stores', 'stores_near_you', 'recommended_for_you'];
    $brandTypes = ['shop_by_brand', 'brands', 'brand_grid', 'shop_by_brands'];
    $offerTypes = ['admin_offers', 'offers', 'coupon_grid', 'promo_codes'];
    $homePromoTypes = ['home_promo', 'home_promos', 'promo_tiles'];
    $promoCategoryGridTypes = ['promo_category_grid', 'promo_categories', 'promo_grid'];

    $mediaUrl = fn ($path) => filled($path) ? (\App\Support\StorefrontPresenter::mediaUrl($path) ?: $path) : null;
    $sectionType = fn ($section) => (string) (data_get($section, 'type') ?: data_get($section, 'section_type') ?: '');
    $sectionItemsOf = fn ($section) => collect(data_get($section, 'items', []))->filter()->values();
    $bannerPlacement = fn ($item) => filled(data_get($item, 'banner_placement')) ? (string) data_get($item, 'banner_placement') : 'home_top';
    $itemImage = function ($item) use ($mediaUrl) {
        return $mediaUrl(data_get($item, 'animation_url') ?: data_get($item, 'lottie_url') ?: data_get($item, 'json_url') ?: data_get($item, 'media_url') ?: data_get($item, 'asset_url') ?: data_get($item, 'webp_url') ?: data_get($item, 'hero_image') ?: data_get($item, 'image_url') ?: data_get($item, 'image') ?: data_get($item, 'banner_image') ?: data_get($item, 'brand_image') ?: data_get($item, 'logo_image') ?: data_get($item, 'logo') ?: data_get($item, 'icon') ?: data_get($item, 'photo'));
    };
    $bannerMedia = function ($banner) use ($itemImage) {
        return $itemImage($banner);
    };
    $sectionStyleAttr = function ($section) use ($mediaUrl) {
        $style = data_get($section, 'style', []);
        $bgColor = data_get($style, 'background_color');
        $opacity = data_get($style, 'background_opacity', 0.88);
        $bgImage = $mediaUrl(data_get($style, 'background_image_url') ?: data_get($style, 'background_image'));
        $css = [];
        if (filled($bgColor) && strtolower((string) $bgColor) !== '#ffffff') {
            $css[] = '--pwa-section-bg: '.$bgColor;
        }
        if (filled($bgImage)) {
            $css[] = "--pwa-section-bg-image: url('".str_replace("'", "\\'", $bgImage)."')";
            $css[] = '--pwa-section-bg-opacity: '.max(0, min(1, (float) $opacity));
        }

        return implode('; ', $css);
    };
    $cardStyleAttr = function ($item) use ($mediaUrl) {
        $bgColor = data_get($item, 'card_background_color');
        $bgImage = $mediaUrl(data_get($item, 'card_background_image_url') ?: data_get($item, 'card_background_image'));
        $textColor = data_get($item, 'card_text_color');
        $css = [];
        if (filled($bgColor)) {
            $css[] = '--pwa-cat-card-bg: '.$bgColor;
        }
        if (filled($bgImage)) {
            $css[] = "--pwa-cat-card-bg-image: url('".str_replace("'", "\\'", $bgImage)."')";
        }
        if (filled($textColor)) {
            $css[] = '--pwa-cat-card-text: '.$textColor;
        }

        return implode('; ', $css);
    };
    $cardToneStyleAttr = function ($item) {
        $bgColor = data_get($item, 'card_background_color');
        $textColor = data_get($item, 'card_text_color');
        $css = [];
        if (filled($bgColor)) {
            $css[] = '--pwa-cat-card-bg: '.$bgColor;
        }
        if (filled($textColor)) {
            $css[] = '--pwa-cat-card-text: '.$textColor;
        }

        return implode('; ', $css);
    };
    $subcategoryShelfStyleAttr = function ($item) use ($mediaUrl) {
        $bgColor = data_get($item, 'card_background_color') ?: data_get($item, 'background_color');
        $opacity = data_get($item, 'background_opacity', data_get($item, 'card_background_opacity', 0.88));
        $bgImage = $mediaUrl(
            data_get($item, 'card_background_image_url')
            ?: data_get($item, 'card_background_image')
            ?: data_get($item, 'background_image_url')
            ?: data_get($item, 'background_image')
        );
        $css = [];
        if (filled($bgColor) && strtolower((string) $bgColor) !== '#ffffff') {
            $css[] = '--pwa-section-bg: '.$bgColor;
        }
        if (filled($bgImage)) {
            $css[] = "--pwa-section-bg-image: url('".str_replace("'", "\\'", $bgImage)."')";
            $css[] = '--pwa-section-bg-opacity: '.max(0, min(1, (float) $opacity));
        }

        return implode('; ', $css);
    };
    $itemIsLottie = function ($item) use ($itemImage) {
        $media = (string) $itemImage($item);
        $path = parse_url($media, PHP_URL_PATH) ?: $media;
        $mediaType = Str::lower((string) (data_get($item, 'media_type') ?: data_get($item, 'type') ?: data_get($item, 'format')));
        return in_array($mediaType, ['lottie', 'animation', 'json'], true)
            || Str::endsWith(Str::lower($path), '.json');
    };
    $bannerIsLottie = fn ($banner) => $itemIsLottie($banner);
    $renderPwaMedia = function ($item, string $alt = '') use ($itemImage, $itemIsLottie) {
        $media = $itemImage($item);
        if (! filled($media)) {
            return '';
        }
        $src = e($media);
        $label = e($alt);
        if ($itemIsLottie($item)) {
            return '<lottie-player src="'.$src.'" background="transparent" speed="1" loop autoplay></lottie-player>';
        }
        return '<img src="'.$src.'" alt="'.$label.'" loading="lazy">';
    };
    $bannerOpacity = function ($banner) {
        $value = data_get($banner, 'banner_opacity', data_get($banner, 'opacity', data_get($banner, 'image_opacity', 100)));
        $number = is_numeric($value) ? (float) $value : 100;
        return max(0, min(1, $number > 1 ? $number / 100 : $number));
    };
    $bannerImageOnly = function ($banner) {
        $mode = Str::lower((string) (data_get($banner, 'layout_mode') ?: data_get($banner, 'display_mode') ?: data_get($banner, 'template') ?: ''));
        $title = trim((string) (data_get($banner, 'title') ?: data_get($banner, 'name') ?: ''));
        $description = trim((string) (data_get($banner, 'description') ?: data_get($banner, 'subtitle') ?: ''));
        return in_array($mode, ['full_image', 'image_only', 'poster'], true) || ($title === '' && $description === '');
    };
    $looksLikeProduct = fn ($item) => data_get($item, 'price') !== null || data_get($item, 'discounted_price') !== null || data_get($item, 'menu_item_id') !== null || data_get($item, 'master_menu_item_id') !== null;
    $looksLikeBrand = fn ($item) => data_get($item, 'brand_id') !== null || data_get($item, 'brand_name') !== null || data_get($item, 'brand_image') !== null;
    $looksLikeStore = fn ($item) => ! $looksLikeProduct($item) && ! $looksLikeBrand($item) && (data_get($item, 'restaurant_id') !== null || data_get($item, 'logo_image') !== null || data_get($item, 'delivery_time') !== null || data_get($item, 'is_open') !== null || data_get($item, 'rating') !== null);
    $bannerUrl = function ($banner) use ($storefrontQuery) {
        $direct = data_get($banner, 'link') ?: data_get($banner, 'redirect_url');
        if (filled($direct)) {
            return $direct;
        }
        $redirect = data_get($banner, 'redirect');
        $type = data_get($redirect, 'type', data_get($banner, 'redirect_type'));
        $id = data_get($redirect, 'id', data_get($banner, 'redirect_id', data_get($banner, 'redirect_slug')));
        if (in_array($type, ['category', 'categories'], true) && filled($id)) {
            return route('storefront.categories.show', ['category' => $id] + $storefrontQuery);
        }
        if (in_array($type, ['restaurant', 'store'], true) && filled($id)) {
            return route('storefront.stores.show', ['store' => $id] + $storefrontQuery);
        }
        if (in_array($type, ['menu_item', 'product'], true) && filled($id)) {
            return route('storefront.products.show', ['product' => $id] + $storefrontQuery);
        }
        return route('storefront.search', $storefrontQuery);
    };
    $categoryHref = fn ($category) => filled(data_get($category, 'slug') ?: data_get($category, 'id'))
        ? route('storefront.categories.show', ['category' => data_get($category, 'slug') ?: data_get($category, 'id')] + $storefrontQuery)
        : route('storefront.search', array_merge($storefrontQuery, ['q' => data_get($category, 'name', data_get($category, 'title', ''))]));
    $productHref = fn ($product) => filled(data_get($product, 'slug') ?: data_get($product, 'id') ?: data_get($product, 'menu_item_id'))
        ? route('storefront.products.show', ['product' => data_get($product, 'slug') ?: data_get($product, 'id') ?: data_get($product, 'menu_item_id')] + $storefrontQuery)
        : route('storefront.search', array_merge($storefrontQuery, ['q' => data_get($product, 'name', data_get($product, 'title', ''))]));
    $storeHref = fn ($store) => filled(data_get($store, 'slug') ?: data_get($store, 'id') ?: data_get($store, 'restaurant_id'))
        ? route('storefront.stores.show', ['store' => data_get($store, 'slug') ?: data_get($store, 'id') ?: data_get($store, 'restaurant_id')] + $storefrontQuery)
        : route('storefront.stores.index', $storefrontQuery);
    $brandHref = fn ($brand) => route('storefront.search', array_merge($storefrontQuery, ['q' => data_get($brand, 'brand_name', data_get($brand, 'name', ''))]));
    $promoHref = function ($item) use ($looksLikeStore, $looksLikeProduct, $looksLikeBrand, $storeHref, $productHref, $brandHref, $categoryHref, $storefrontQuery) {
        $products = data_get($item, 'products');
        if (is_array($products) && count($products) > 0) {
            return route('storefront.search', array_merge($storefrontQuery, ['q' => data_get($item, 'title', data_get($item, 'name', ''))]));
        }
        if ($looksLikeStore($item)) return $storeHref($item);
        if ($looksLikeProduct($item)) return $productHref($item);
        if ($looksLikeBrand($item)) return $brandHref($item);
        return $categoryHref($item);
    };
    $bannersForPlacement = function (string $placement) use ($sections, $banners, $bannerTypes, $sectionType, $sectionItemsOf, $bannerPlacement) {
        $fromSections = collect();
        foreach ($sections as $section) {
            if (! in_array($sectionType($section), $bannerTypes, true)) continue;
            $sectionItems = $sectionItemsOf($section);
            if ($bannerPlacement($section) === $placement) {
                $fromSections = $fromSections->merge($sectionItems);
            } else {
                $fromSections = $fromSections->merge($sectionItems->filter(fn ($banner) => $bannerPlacement($banner) === $placement));
            }
        }
        if ($fromSections->isNotEmpty()) return $fromSections->values();
        return collect($banners ?? [])->filter(fn ($banner) => $bannerPlacement($banner) === $placement)->values();
    };
    $headerBanners = $bannersForPlacement('home_top');
    $promoAreaBanners = $bannersForPlacement('promo_area');
    $dedicatedCarouselBanners = $bannersForPlacement('banner_carousel');
    $promoBanner = $promoAreaBanners->first() ?: $headerBanners->first();
    $rawCarouselBanners = $dedicatedCarouselBanners->isNotEmpty()
        ? $dedicatedCarouselBanners
        : ($promoAreaBanners->count() > 1 ? $promoAreaBanners->slice(1) : ($headerBanners->count() > 1 ? $headerBanners->slice(1) : collect()));
    $promoBannerMedia = $promoBanner ? $bannerMedia($promoBanner) : null;
    $carouselBanners = $rawCarouselBanners->filter(function ($banner) use ($promoBanner, $bannerMedia, $promoBannerMedia) {
        if (! $promoBanner) return true;
        $bannerId = data_get($banner, 'id');
        $promoId = data_get($promoBanner, 'id');
        if (filled($bannerId) && filled($promoId)) return (string) $bannerId !== (string) $promoId;
        return $bannerMedia($banner) !== $promoBannerMedia;
    })->values();
    $categorySection = $sections->first(fn ($section) => in_array($sectionType($section), $categoryTypes, true) && $sectionItemsOf($section)->isNotEmpty());
    $categoryItems = $categorySection ? $sectionItemsOf($categorySection) : $categoryItems;
    $adminPromoCategoryCards = $sections
        ->filter(fn ($section) => in_array($sectionType($section), $promoCategoryGridTypes, true))
        ->flatMap(fn ($section) => $sectionItemsOf($section))
        ->values();
    $promoCategoryCards = $adminPromoCategoryCards->isNotEmpty() ? $adminPromoCategoryCards : $categoryItems->take(6)->values();
    $subcategoryChipGroups = $sections
        ->filter(fn ($section) => in_array($sectionType($section), $subcategoryProductTypes, true))
        ->flatMap(fn ($section) => $sectionItemsOf($section))
        ->filter(fn ($subcategory) => collect(data_get($subcategory, 'products', []))->isNotEmpty())
        ->groupBy(fn ($subcategory) => trim((string) (data_get($subcategory, 'parent_name') ?: data_get($subcategory, 'category_name') ?: data_get($subcategory, 'subtitle') ?: 'Subcategories')) ?: 'Subcategories');
    $renderedCategories = false;
    $renderedProducts = false;
    $renderedStores = false;
@endphp

@push('styles')
<style>
    body.sf-app-v2-home { background: #f5f8fb; }
    body.sf-app-v2-home .sf-main { background: #f5f8fb; }
    body.sf-app-v2-home.sf-pwa-request { --sf-header-height: 0px; }
    @media (max-width: 899px) {
        body.sf-app-v2-home { --sf-header-height: 0px; }
        html body.storefront-shell.sf-app-v2-home .sf-header.sf-desktop-site-header,
        html body.storefront-shell.sf-app-v2-home .fm-header#storefrontHeader {
            display: none !important;
        }
    }
    .sf-pwa-v2 { min-height: 100vh; padding-bottom: 96px; color: #111827; font-family: Nunito Sans, system-ui, -apple-system, BlinkMacSystemFont, Segoe UI, sans-serif; }
    .sf-pwa-v2__header { position: sticky; top: 0; z-index: 70; min-height: 185px; padding: calc(env(safe-area-inset-top, 0px) + 10px) 16px 10px; color: #fff; overflow: hidden; background: var(--pwa-v2-accent, #2563EB); box-shadow: 0 8px 18px rgba(17,24,39,.18); }
    .sf-pwa-v2__header::before { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0,0,0,.34), rgba(0,0,0,.14), rgba(255,255,255,.04)); pointer-events: none; }
    .sf-pwa-v2__header-bg { position: absolute; inset: 0; opacity: .42; }
    .sf-pwa-v2__header-bg img, .sf-pwa-v2__header-bg lottie-player { width: 100%; height: 100%; object-fit: cover; object-position: top center; display: block; }
    .sf-pwa-v2__header-inner { position: relative; z-index: 1; max-width: 1180px; margin: 0 auto; }
    .sf-pwa-v2__top { display: flex; gap: 9px; align-items: flex-start; }
    .sf-pwa-v2__brand { display: none; align-items: center; min-width: 0; max-width: 132px; height: 40px; color: #fff; text-decoration: none; font-weight: 950; line-height: 1; }
    .sf-pwa-v2__brand img { display: block; width: auto; max-width: 132px; height: 34px; object-fit: contain; filter: drop-shadow(0 2px 5px rgba(0,0,0,.18)); }
    .sf-pwa-v2__brand span { display: block; max-width: 132px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #fff; font-size: 18px; text-shadow: 0 1px 2px rgba(0,0,0,.18); }
    .sf-pwa-v2__pin, .sf-pwa-v2__icon { width: 40px; height: 40px; display: inline-grid; place-items: center; flex: 0 0 auto; border: 1px solid rgba(255,255,255,.22); border-radius: 14px; background: rgba(255,255,255,.14); color: #fff; text-decoration: none; }
    .sf-pwa-v2__pin { width: 34px; height: 34px; border-radius: 12px; }
    .sf-pwa-v2__pin svg, .sf-pwa-v2__icon svg { width: 23px; height: 23px; stroke: currentColor; }
    .sf-pwa-v2__location { min-width: 0; flex: 1; color: #fff; text-decoration: none; }
    .sf-pwa-v2__location strong { display: flex; align-items: center; gap: 3px; max-width: 100%; font-size: 20px; line-height: 1.08; font-weight: 900; }
    .sf-pwa-v2__location span, .sf-pwa-v2__location small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: rgba(255,255,255,.88); font-size: 14px; font-weight: 700; line-height: 1.12; }
    .sf-pwa-v2__actions { display: flex; gap: 8px; }
    .sf-pwa-v2__badge { position: absolute; top: -5px; right: -5px; min-width: 18px; height: 18px; padding: 0 5px; border: 1px solid var(--pwa-v2-accent, #2563EB); border-radius: 999px; background: #ff4b55; color: #fff; font-size: 10px; font-weight: 900; line-height: 17px; text-align: center; }
    .sf-pwa-v2__search { margin-top: 11px; }
    .sf-pwa-v2__search form { height: 48px; display: flex; align-items: center; gap: 10px; padding: 0 10px 0 14px; border-radius: 17px; background: #fff; box-shadow: 0 5px 12px rgba(0,0,0,.14); }
    .sf-pwa-v2__search svg { width: 22px; height: 22px; color: #5f6670; }
    .sf-pwa-v2__search input { min-width: 0; flex: 1; border: 0; outline: 0; color: #111827; font-size: 16px; font-weight: 800; background: transparent; }
    .sf-pwa-v2__search button { width: 36px; height: 36px; display: inline-grid; place-items: center; border: 0; border-radius: 13px; background: color-mix(in srgb, var(--pwa-v2-accent, #2563EB) 12%, #fff); color: var(--pwa-v2-accent, #2563EB); }
    .sf-pwa-v2__services { margin-top: 10px; display: flex; gap: 8px; overflow-x: auto; scrollbar-width: none; padding-bottom: 1px; }
    .sf-pwa-v2__services::-webkit-scrollbar { display: none; }
    .sf-pwa-v2__service { width: 82px; height: 54px; flex: 0 0 auto; display: grid; place-items: center; gap: 3px; padding: 7px 8px; border: 1px solid rgba(0,0,0,.14); border-radius: 18px; background: rgba(255,255,255,.92); color: #111827; text-decoration: none; font-size: 13px; font-weight: 900; line-height: 1.05; text-align: center; }
    .sf-pwa-v2__service.is-active { width: 96px; border-color: rgba(255,255,255,.92); background: #fff; color: var(--service-color, var(--pwa-v2-accent, #2563EB)); box-shadow: 0 5px 12px rgba(0,0,0,.13); }
    .sf-pwa-v2__service img { width: 25px; height: 25px; object-fit: contain; }
    .sf-pwa-v2__service-fallback { width: 25px; height: 25px; display: inline-grid; place-items: center; border-radius: 9px; background: color-mix(in srgb, var(--service-color, #2563EB) 14%, #fff); color: var(--service-color, #2563EB); font-size: 12px; }
    .sf-pwa-v2__content { max-width: 1180px; margin: 0 auto; padding: 16px 14px 0; }
    .sf-pwa-v2__promo-grid { display: grid; grid-template-columns: 1.24fr .76fr; gap: 10px; }
    .sf-pwa-v2__promo { min-height: 168px; position: relative; overflow: hidden; border-radius: 20px; background: #e7f5da; color: #111827; text-decoration: none; box-shadow: 0 8px 20px rgba(17,24,39,.08); }
    .sf-pwa-v2__promo img, .sf-pwa-v2__promo lottie-player { width: 100%; height: 100%; object-fit: cover; background: #fff; display: block; }
    .sf-pwa-v2__promo-copy { position: absolute; inset: auto 14px 14px 14px; max-width: 68%; }
    .sf-pwa-v2__promo-copy h1, .sf-pwa-v2__promo-copy h2 { margin: 0; font-size: 22px; line-height: 1.04; font-weight: 950; }
    .sf-pwa-v2__promo-copy p { margin: 6px 0 0; font-size: 13px; line-height: 1.25; font-weight: 700; color: #334155; }
    .sf-pwa-v2__quick-cats { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 10px; }
    .sf-pwa-v2__cat { min-height: 78px; display: grid; place-items: center; gap: 5px; padding: 8px; border-radius: 18px; background: #fff; color: #111827; text-align: center; text-decoration: none; font-size: 12px; font-weight: 900; box-shadow: 0 6px 16px rgba(17,24,39,.07); }
    .sf-pwa-v2__cat-media { width: 46px; height: 46px; display: grid; place-items: center; overflow: hidden; border-radius: 16px; background: #f3f7ee; color: var(--pwa-v2-accent, #2563EB); font-weight: 950; }
    .sf-pwa-v2__cat-media img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
    .sf-pwa-v2__section { margin-top: 18px; }
    .sf-pwa-v2__section--art { position: relative; overflow: hidden; margin-top: 18px; padding: 22px 0 24px; background: var(--pwa-section-bg, transparent); }
    .sf-pwa-v2__section--art::before { content: ''; position: absolute; inset: 0; z-index: 0; background-image: var(--pwa-section-bg-image, none); background-size: cover; background-position: center; opacity: var(--pwa-section-bg-opacity, .88); pointer-events: none; }
    .sf-pwa-v2__section--art > * { position: relative; z-index: 1; }
    .sf-pwa-v2__section--art .sf-pwa-v2__section-head { padding-top: 0; }
    .sf-pwa-v2__section-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; margin: 0 2px 8px; }
    .sf-pwa-v2__section-head h2 { margin: 0; color: #111827; font-size: 20px; line-height: 1.08; font-weight: 950; }
    .sf-pwa-v2__section-head p { margin: 3px 0 0; color: #667085; font-size: 13px; font-weight: 700; }
    .sf-pwa-v2__section-head a { color: var(--pwa-v2-accent, #2563EB); font-size: 13px; font-weight: 900; text-decoration: none; white-space: nowrap; }
    .sf-pwa-v2__rail { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(132px, 156px); gap: 10px; overflow-x: auto; padding: 2px 2px 4px; scrollbar-width: none; }
    .sf-pwa-v2__rail::-webkit-scrollbar { display: none; }
    .sf-pwa-v2__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(146px, 1fr)); gap: 10px; }
    .sf-pwa-v2__stores { display: grid; gap: 12px; }
    .sf-pwa-v2__stores .fm-store-card { border-radius: 18px; }
    .sf-pwa-v2__banner-rail { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(276px, 1fr); gap: 10px; overflow-x: auto; padding-bottom: 2px; scrollbar-width: none; }
    .sf-pwa-v2__banner-rail::-webkit-scrollbar { display: none; }
    .sf-pwa-v2__banner { min-height: 156px; overflow: hidden; border-radius: 18px; background: #eaf1de; color: #111827; text-decoration: none; position: relative; }
    .sf-pwa-v2__banner img, .sf-pwa-v2__banner lottie-player { width: 100%; height: 100%; object-fit: cover; display: block; }
    .sf-pwa-v2__banner strong { position: absolute; left: 14px; bottom: 14px; max-width: 70%; font-size: 18px; line-height: 1.05; font-weight: 950; }
    .sf-pwa-v2__empty { margin: 34px 0; padding: 28px 20px; border-radius: 20px; background: #fff; text-align: center; color: #667085; font-weight: 800; }
    @media (min-width: 901px) { .sf-pwa-v2__header { border-radius: 0 0 28px 28px; } .sf-pwa-v2__stores { grid-template-columns: repeat(3, minmax(0,1fr)); } }
    @media (max-width: 640px) { .sf-pwa-v2__promo-grid { grid-template-columns: 1fr; } .sf-pwa-v2__quick-cats { grid-template-columns: repeat(3, minmax(0,1fr)); } .sf-pwa-v2__promo { min-height: 190px; } .sf-pwa-v2__grid { grid-template-columns: repeat(2, minmax(0,1fr)); } .sf-pwa-v2__section-head h2 { font-size: 18px; } }
    /* App V2 parity overrides: promo blend, typography, placements */
    .sf-pwa-v2, .sf-pwa-v2 * { letter-spacing: 0; }
    .sf-pwa-v2__header { height: 185px; min-height: 185px; }
    .sf-pwa-v2__location strong { font-weight: 800; }
    .sf-pwa-v2__location span, .sf-pwa-v2__location small { font-weight: 600; }
    .sf-pwa-v2__service { font-weight: 800; }
    .sf-pwa-v2__service:not(.is-active) { color: #000 !important; }
    .sf-pwa-v2__service:not(.is-active) > span:not(.sf-pwa-v2__service-fallback) { color: #000 !important; }
    .sf-pwa-v2__content { padding: 0; }
    .sf-pwa-v2__promo-blend { position: relative; height: 390px; overflow: hidden; border-radius: 0 0 22px 22px; background: linear-gradient(180deg, color-mix(in srgb, var(--pwa-v2-accent, #2563EB) 26%, #fff), #eaf1de); transform: translateY(-1px); }
    .sf-pwa-v2__promo-blend--empty { height: 224px; }
    .sf-pwa-v2__promo-blend::after { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(255,255,255,.04), rgba(255,255,255,.12), rgba(255,255,255,.06)); pointer-events: none; }
    .sf-pwa-v2__promo-bg { position: absolute; inset: 0; opacity: var(--banner-opacity, 1); }
    .sf-pwa-v2__promo-bg img, .sf-pwa-v2__promo-bg lottie-player { width: 100%; height: 100%; object-fit: cover; object-position: top center; display: block; }
    .sf-pwa-v2__promo-copy { position: absolute; z-index: 1; inset: 34px 18px auto; max-width: none; text-align: center; }
    .sf-pwa-v2__promo-copy h1, .sf-pwa-v2__promo-copy h2 { margin: 0; color: #0f172a; font-size: 22px; line-height: 1; font-weight: 900; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sf-pwa-v2__promo-copy p { margin: 5px 0 0; color: #334155; font-size: 13px; line-height: 1.12; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sf-pwa-v2__promo-card-grid { position: absolute; z-index: 1; left: 20px; right: 20px; bottom: 26px; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
    .sf-pwa-v2__promo-tile { height: 106px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 0; overflow: hidden; border: 1px solid rgba(255,255,255,.72); border-radius: 18px; background: rgba(255,255,255,.92); color: #111827; text-align: center; text-decoration: none; box-shadow: 0 8px 18px rgba(17,24,39,.10); backdrop-filter: blur(8px); }
    .sf-pwa-v2__promo-tile-media { width: 58px; height: 58px; display: grid; place-items: center; overflow: hidden; border-radius: 16px; background: #f3f7ee; color: var(--pwa-v2-accent, #2563EB); font-weight: 900; }
    .sf-pwa-v2__promo-tile-media img,
    .sf-pwa-v2__promo-tile-media lottie-player { width: 100%; height: 100%; object-fit: cover; background: #fff; display: block; }
    .sf-pwa-v2__promo-tile strong { width: 100%; color: #111827; font-size: 12px; line-height: 1.12; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sf-pwa-v2__section { margin-top: 18px; }
    .sf-pwa-v2__section--art { position: relative; overflow: hidden; margin-top: 18px; padding: 22px 0 24px; background: var(--pwa-section-bg, transparent); }
    .sf-pwa-v2__section--art::before { content: ''; position: absolute; inset: 0; z-index: 0; background-image: var(--pwa-section-bg-image, none); background-size: cover; background-position: center; opacity: var(--pwa-section-bg-opacity, .88); pointer-events: none; }
    .sf-pwa-v2__section--art > * { position: relative; z-index: 1; }
    .sf-pwa-v2__section--art .sf-pwa-v2__section-head { padding-top: 0; }
    .sf-pwa-v2__section-head { align-items: flex-start; padding: 0 14px 8px; margin: 0; }
    .sf-pwa-v2__section-head h2 { color: #05070a; font-size: 21px; line-height: 1.08; font-weight: 800; }
    .sf-pwa-v2__section-head h2 .accent { color: var(--pwa-v2-accent, #2563EB); }
    .sf-pwa-v2__section-head p { color: #6b7280; font-size: 14px; font-weight: 600; }
    .sf-pwa-v2__section-head a { color: #05070a; font-size: 15px; font-weight: 800; }
    .sf-pwa-v2__category-grid { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: 10px; padding: 0 14px 4px; }
    .sf-pwa-v2__category-card { height: 108px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 7px; padding: 0; border-radius: 18px; background: #fff; color: #111827; text-align: center; text-decoration: none; box-shadow: 0 6px 16px rgba(17,24,39,.07); }
    .sf-pwa-v2__category-media { width: 52px; height: 52px; display: grid; place-items: center; overflow: hidden; border-radius: 16px; background-color: var(--pwa-cat-card-bg, #f3f7ee); background-image: var(--pwa-cat-card-bg-image, none); background-size: cover; background-position: center; color: var(--pwa-v2-accent, #2563EB); font-weight: 900; }
    .sf-pwa-v2__category-media img { width: 100%; height: 100%; object-fit: contain; background: transparent; }
    .sf-pwa-v2__category-card strong { max-width: 100%; color: var(--pwa-cat-card-text, #111827); font-size: 12px; line-height: 1.12; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sf-pwa-v2__category-grid--brands { margin-top: 0; }
    .sf-pwa-v2__subcategory-groups { display: grid; gap: 12px; padding: 0 14px 2px; }
    .sf-pwa-v2__subcategory-group-title { margin: 0; padding: 0 4px; color: #475467; font-size: 13px; line-height: 1.1; font-weight: 900; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sf-pwa-v2__subcategory-chip-rail { display: grid; grid-auto-flow: column; grid-auto-columns: 116px; gap: 10px; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; scroll-snap-type: x proximity; }
    .sf-pwa-v2__subcategory-chip-rail::-webkit-scrollbar { display: none; }
    .sf-pwa-v2__subcategory-chip-rail--single { padding: 0 18px 4px; }
    .sf-pwa-v2__subcategory-chip { height: 116px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 7px; padding: 0; border-radius: 18px; background: #fff; color: #111827; text-align: center; text-decoration: none; box-shadow: 0 6px 16px rgba(17,24,39,.07); scroll-snap-align: start; }
    .sf-pwa-v2__subcategory-chip img, .sf-pwa-v2__subcategory-chip b { width: 52px; height: 52px; padding: 0; display: grid; place-items: center; overflow: hidden; border-radius: 16px; background-color: var(--pwa-cat-card-bg, #f3f7ee); background-image: var(--pwa-cat-card-bg-image, none); background-size: cover; background-position: center; color: var(--pwa-v2-accent, #2563EB); object-fit: contain; font-size: 12px; font-weight: 900; }
    .sf-pwa-v2__subcategory-chip span { max-width: 100%; color: var(--pwa-cat-card-text, #111827); font-size: 12px; line-height: 1.12; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: normal; overflow-wrap: normal; word-break: normal; hyphens: none; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
    .sf-pwa-v2__food-restaurants { padding: 0 14px 4px; }
    .sf-pwa-v2__food-restaurants .fm-restaurant-card { border-radius: 18px; }
    .sf-pwa-v2__restaurant-fallback { width: 100%; height: 100%; display: grid; place-items: center; background: #f5f7f8; color: #94a3b8; font-size: 32px; font-weight: 900; }
    .sf-pwa-v2__banner-rail { grid-auto-columns: minmax(308px, calc(100vw - 32px)); gap: 12px; padding: 0 16px 8px; scroll-snap-type: x mandatory; }
    .sf-pwa-v2__banner { height: 196px; min-height: 196px; border-radius: 16px; scroll-snap-align: start; }
    .sf-pwa-v2__banner--hero { height: 238px; min-height: 238px; }
    .sf-pwa-v2__banner::after { content: ''; position: absolute; inset: 0; background: linear-gradient(90deg, rgba(240,248,229,.92), rgba(240,248,229,.10) 72%); opacity: var(--copy-overlay, 1); }
    .sf-pwa-v2__banner strong { z-index: 1; left: 20px; bottom: 18px; max-width: 210px; color: #111827; font-size: 27px; line-height: 1; font-weight: 900; }
    .sf-pwa-v2__banner[data-image-only="true"]::after, .sf-pwa-v2__banner[data-image-only="true"] strong { display: none; }
    .sf-pwa-v2__dots { display: flex; justify-content: center; gap: 6px; padding-top: 7px; }
    .sf-pwa-v2__dot { width: 6px; height: 6px; border: 0; border-radius: 99px; background: #c9d7c4; transition: width .18s ease, background .18s ease; }
    .sf-pwa-v2__dot.is-active { width: 18px; background: var(--pwa-v2-accent, #2563EB); }
    .sf-pwa-v2__home-promo { position: relative; height: 226px; padding: 0 16px 8px; }
    .sf-pwa-v2__home-promo-bg { position: absolute; left: 16px; right: 16px; top: 0; height: 174px; overflow: hidden; border-radius: 16px; background: #e7f5da; }
    .sf-pwa-v2__home-promo-bg img, .sf-pwa-v2__home-promo-bg lottie-player { width: 100%; height: 100%; object-fit: cover; display: block; }
    .sf-pwa-v2__home-promo-tiles { position: absolute; left: 24px; right: 24px; bottom: 0; height: 126px; display: grid; grid-auto-flow: column; grid-auto-columns: 132px; gap: 12px; overflow-x: auto; scrollbar-width: none; }
    .sf-pwa-v2__home-promo-tile { height: 126px; display: grid; grid-template-rows: 72px 1fr; overflow: hidden; border: 1px solid #e5e7eb; border-radius: 18px; background: #fff; color: #111827; text-decoration: none; box-shadow: 0 8px 18px rgba(17,24,39,.10); }
    .sf-pwa-v2__home-promo-tile img, .sf-pwa-v2__home-promo-tile lottie-player { width: 100%; height: 72px; object-fit: cover; background: #fff; display: block; }
    .sf-pwa-v2__home-promo-tile strong { align-self: center; padding: 0 9px; font-size: 12px; line-height: 1.1; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sf-pwa-v2__brand-rail, .sf-pwa-v2__offer-rail { display: grid; grid-auto-flow: column; overflow-x: auto; scrollbar-width: none; }
    .sf-pwa-v2__brand-rail { grid-auto-columns: 106px; gap: 18px; padding: 0 18px 8px; scroll-snap-type: x proximity; }
    .sf-pwa-v2__brand-rail > a { scroll-snap-align: start; }
    .sf-pwa-v2__offer-rail { grid-auto-columns: 230px; gap: 12px; padding: 0 18px 8px; }
    .sf-pwa-v2__offer-card { min-height: 116px; padding: 14px; border-radius: 18px; background: #fff; color: #111827; box-shadow: 0 6px 16px rgba(17,24,39,.07); }
    @media (max-width: 380px) { .sf-pwa-v2__promo-card-grid { left: 14px; right: 14px; gap: 10px; } .sf-pwa-v2__promo-tile { height: 102px; } .sf-pwa-v2__promo-tile-media { width: 52px; height: 52px; } }
    /* Continuous app header + promo surface: one visual background, no split */
    .sf-pwa-v2 {
        --pwa-v2-header-h: 185px;
        --pwa-v2-promo-h: 440px;
        --pwa-v2-promo-empty-h: 260px;
        perspective: 1100px;
        background: #f5f8fb;
    }
    .sf-pwa-v2__header {
        height: var(--pwa-v2-header-h) !important;
        min-height: var(--pwa-v2-header-h) !important;
        overflow: hidden !important;
        box-shadow: none !important;
        isolation: isolate;
    }
    .sf-pwa-v2__header::before {
        background: linear-gradient(180deg, rgba(0,0,0,.50), rgba(0,0,0,.30), rgba(0,0,0,.10)) !important;
        z-index: 0;
    }
    .sf-pwa-v2__header-bg {
        opacity: calc(var(--banner-opacity, 1) * .72) !important;
        height: calc(var(--pwa-v2-header-h) + var(--pwa-v2-promo-h));
        bottom: auto !important;
        overflow: hidden;
    }
    .sf-pwa-v2__header-bg img,
    .sf-pwa-v2__header-bg lottie-player {
        position: absolute;
        inset: 0 auto auto 0;
        width: 100%;
        height: calc(var(--pwa-v2-header-h) + var(--pwa-v2-promo-h));
        object-fit: cover;
        object-position: top center;
        transform: translateZ(0);
    }
    .sf-pwa-v2__header-inner {
        height: 100%;
        display: flex;
        flex-direction: column;
    }
    .sf-pwa-v2__services {
        margin-top: auto !important;
        padding-bottom: 4px !important;
    }
    .sf-pwa-v2__content {
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: clip;
    }
    .sf-pwa-v2__promo-blend {
        height: var(--pwa-v2-promo-h) !important;
        margin: 0 !important;
        border-radius: 0 0 24px 24px !important;
        transform: translateY(-1px) !important;
        overflow: hidden !important;
        background: #f5f8fb !important;
        box-shadow: 0 18px 34px rgba(15,23,42,.10), inset 0 -1px 0 rgba(255,255,255,.55);
        isolation: isolate;
    }
    .sf-pwa-v2__promo-blend--empty {
        height: var(--pwa-v2-promo-empty-h) !important;
    }
    .sf-pwa-v2__promo-blend::before {
        content: '';
        position: absolute;
        inset: 0;
        z-index: 1;
        background: transparent;
        pointer-events: none;
    }
    .sf-pwa-v2__promo-blend::after {
        z-index: 2;
        background: transparent !important;
    }
    .sf-pwa-v2__promo-bg {
        opacity: var(--banner-opacity, 1) !important;
        height: calc(var(--pwa-v2-header-h) + var(--pwa-v2-promo-h));
        top: calc(var(--pwa-v2-header-h) * -1) !important;
        bottom: auto !important;
        z-index: 0;
        overflow: hidden;
    }
    .sf-pwa-v2__promo-bg img,
    .sf-pwa-v2__promo-bg lottie-player {
        position: absolute;
        inset: 0 auto auto 0;
        width: 100%;
        height: calc(var(--pwa-v2-header-h) + var(--pwa-v2-promo-h));
        object-fit: cover;
        object-position: top center;
        transform: translateZ(0);
    }
    .sf-pwa-v2__promo-copy {
        z-index: 4 !important;
        top: 30px !important;
        padding: 0 14px;
        text-shadow: 0 1px 0 rgba(255,255,255,.22);
    }
    .sf-pwa-v2__promo-card-grid {
        z-index: 5 !important;
        bottom: 18px !important;
        transform-style: preserve-3d;
    }
    .sf-pwa-v2__promo-tile {
        height: 124px !important;
        border: 1px solid rgba(255,255,255,.82) !important;
        border-radius: 18px !important;
        background: rgba(255,255,255,.86) !important;
        box-shadow:
            0 18px 28px rgba(15,23,42,.18),
            0 7px 0 rgba(255,255,255,.18) inset,
            0 -5px 0 rgba(15,23,42,.035) inset,
            0 2px 0 rgba(255,255,255,.34) inset !important;
        backdrop-filter: blur(14px) saturate(1.18);
        transform: translateZ(0) rotateX(0deg);
        transition: transform .18s ease, box-shadow .18s ease;
    }
    .sf-pwa-v2__promo-tile:nth-child(3n + 1) { transform: rotateX(2deg) rotateY(-2deg) translateY(1px); }
    .sf-pwa-v2__promo-tile:nth-child(3n + 2) { transform: translateY(-3px) translateZ(10px); }
    .sf-pwa-v2__promo-tile:nth-child(3n) { transform: rotateX(2deg) rotateY(2deg) translateY(1px); }
    .sf-pwa-v2__promo-tile:hover,
    .sf-pwa-v2__promo-tile:focus-visible {
        transform: translateY(-6px) translateZ(18px) scale(1.015);
        box-shadow:
            0 24px 34px rgba(15,23,42,.22),
            0 7px 0 rgba(255,255,255,.36) inset,
            0 -5px 0 rgba(15,23,42,.04) inset !important;
    }
    .sf-pwa-v2__promo-tile:active {
        transform: translateY(1px) scale(.985);
    }
    .sf-pwa-v2__promo-tile-media {
        width: 60px !important;
        height: 60px !important;
        border-radius: 17px !important;
        background:
            linear-gradient(180deg, #ffffff, color-mix(in srgb, var(--pwa-v2-accent, #2563EB) 10%, #f3f7ee)) !important;
        box-shadow:
            0 10px 16px rgba(15,23,42,.10),
            inset 0 1px 0 rgba(255,255,255,.95),
            inset 0 -3px 0 rgba(15,23,42,.04);
    }
    .sf-pwa-v2__promo-tile strong {
        font-weight: 800 !important;
        text-shadow: 0 1px 0 rgba(255,255,255,.75);
    }
    .sf-pwa-v2__promo-tile,
    .sf-pwa-v2__category-card,
    .sf-pwa-v2__cat {
        padding: 0 !important;
        gap: 0 !important;
        overflow: hidden !important;
    }
    .sf-pwa-v2__promo-tile,
    .sf-pwa-v2__category-card {
        display: grid !important;
        grid-template-rows: 34px minmax(0, 1fr) !important;
        align-items: stretch !important;
        justify-content: stretch !important;
    }
    .sf-pwa-v2__cat {
        display: grid !important;
        grid-template-rows: minmax(0, 1fr) auto !important;
        align-items: stretch !important;
        justify-items: stretch !important;
    }
    .sf-pwa-v2__promo-tile-media,
    .sf-pwa-v2__category-media,
    .sf-pwa-v2__cat-media {
        width: 100% !important;
        height: 100% !important;
        min-height: 0 !important;
        border-radius: inherit !important;
        border-bottom-left-radius: 0 !important;
        border-bottom-right-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }
    .sf-pwa-v2__promo-tile-media {
        grid-row: 2 !important;
        border-top-left-radius: 0 !important;
        border-top-right-radius: 0 !important;
        padding: 0 5px 7px !important;
        background: transparent !important;
    }
    .sf-pwa-v2__promo-tile strong {
        grid-row: 1 !important;
        align-self: stretch !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        white-space: normal !important;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
    }
    .sf-pwa-v2__promo-tile-media img,
    .sf-pwa-v2__promo-tile-media lottie-player,
    .sf-pwa-v2__category-media img,
    .sf-pwa-v2__cat-media img {
        display: block !important;
        width: 100% !important;
        height: 100% !important;
        object-fit: contain !important;
        object-position: center !important;
    }
    .sf-pwa-v2__promo-tile strong,
    .sf-pwa-v2__category-card strong,
    .sf-pwa-v2__cat > span:last-child {
        display: block !important;
        min-height: 34px !important;
        padding: 7px 6px 2px !important;
        background: rgba(255,255,255,.72) !important;
        backdrop-filter: blur(8px);
    }
    .sf-pwa-v2__promo-tile strong {
        grid-row: 1 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        min-height: 34px !important;
        padding: 6px 7px 2px !important;
        line-height: 1.05 !important;
        white-space: normal !important;
        overflow: hidden !important;
        text-overflow: clip !important;
    }
    .sf-pwa-v2__banner-rail {
        grid-auto-columns: 100vw !important;
        gap: 0 !important;
        padding: 0 0 8px !important;
        margin: 0 !important;
        scroll-padding-inline: 0 !important;
    }
    .sf-pwa-v2__banner {
        width: 100% !important;
        border-radius: 0 !important;
    }
    .sf-pwa-v2__banner img,
    .sf-pwa-v2__banner lottie-player {
        display: block !important;
        width: 100% !important;
        height: 100% !important;
        object-fit: cover !important;
        object-position: center !important;
    }
    .sf-pwa-v2__home-promo {
        padding-left: 0 !important;
        padding-right: 0 !important;
    }
    .sf-pwa-v2__home-promo-bg {
        left: 0 !important;
        right: 0 !important;
        border-radius: 0 !important;
    }
    @media (min-width: 901px) {
        .sf-pwa-v2__promo-blend { border-radius: 0 0 28px 28px !important; }
        .sf-pwa-v2__promo-card-grid { max-width: 680px; left: 50% !important; right: auto !important; width: min(680px, calc(100% - 40px)); transform: translateX(-50%); }
        .sf-pwa-v2__promo-tile:nth-child(n) { transform: translateZ(0); }
        .sf-pwa-v2__promo-tile:hover,
        .sf-pwa-v2__promo-tile:focus-visible { transform: translateY(-6px) scale(1.015); }
    }
    @media (max-width: 380px) {
        .sf-pwa-v2 { --pwa-v2-promo-h: 420px; }
        .sf-pwa-v2__promo-card-grid { bottom: 16px !important; gap: 10px !important; }
        .sf-pwa-v2__promo-tile { height: 118px !important; }
    }
    /* App-accurate collapse: image stays full strength; only service tabs freeze */
    .sf-pwa-v2 {
        --pwa-v2-current-header-h: var(--pwa-v2-header-h);
        --pwa-v2-expanded-opacity: 1;
        --pwa-v2-collapse-shift: 0px;
        --pwa-v2-services-lift: 0px;
        --pwa-v2-header-shadow-opacity: .22;
    }
    .sf-pwa-v2__header {
        height: var(--pwa-v2-current-header-h) !important;
        min-height: var(--pwa-v2-current-header-h) !important;
        transition: box-shadow .12s linear;
        box-shadow: 0 8px 18px rgba(17, 24, 39, var(--pwa-v2-header-shadow-opacity)) !important;
    }
    .sf-pwa-v2__header-bg {
        opacity: 1 !important;
    }
    .sf-pwa-v2__promo-bg {
        opacity: 1 !important;
    }
    .sf-pwa-v2__header::before {
        background:
            linear-gradient(180deg,
                color-mix(in srgb, var(--pwa-v2-accent, #2563EB) 48%, rgba(0,0,0,.28)),
                color-mix(in srgb, var(--pwa-v2-accent, #2563EB) 32%, rgba(0,0,0,.10)),
                color-mix(in srgb, var(--pwa-v2-accent, #2563EB) 18%, rgba(255,255,255,.14))) !important;
    }
    .sf-pwa-v2__promo-blend::before {
        background: transparent !important;
    }
    .sf-pwa-v2__top,
    .sf-pwa-v2__search {
        opacity: var(--pwa-v2-expanded-opacity);
        transform: translateY(var(--pwa-v2-collapse-shift));
        transition: opacity .08s linear, transform .08s linear;
        pointer-events: auto;
    }
    .sf-pwa-v2.is-collapsed .sf-pwa-v2__top,
    .sf-pwa-v2.is-collapsed .sf-pwa-v2__search {
        pointer-events: none;
    }
    .sf-pwa-v2__services {
        position: relative;
        z-index: 3;
        flex: 0 0 auto;
        transform: translateY(var(--pwa-v2-services-lift));
        transition: transform .08s linear;
        will-change: transform;
    }
    .sf-pwa-v2.is-collapsed .sf-pwa-v2__services {
        margin-top: 0 !important;
    }
    .sf-pwa-v2__header {
        position: relative !important;
        top: auto !important;
    }
    .sf-pwa-v2__services {
        transform: none !important;
        transition: none !important;
        will-change: auto !important;
    }
    .sf-pwa-v2__services-sticky {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        z-index: 95;
        padding: calc(env(safe-area-inset-top, 0px) + 8px) 16px 8px;
        background: var(--pwa-v2-accent, #2563EB);
        box-shadow: 0 8px 20px rgba(17, 24, 39, .18);
        opacity: 0;
        pointer-events: none;
        transform: translateY(-100%);
        transition: transform .18s ease, opacity .18s ease;
    }
    .sf-pwa-v2__services-sticky .sf-pwa-v2__services {
        max-width: 1180px;
        margin: 0 auto !important;
        padding-bottom: 0 !important;
    }
    .sf-pwa-v2.is-service-sticky .sf-pwa-v2__services-sticky,
    .sf-pwa-v2__services-sticky.is-active {
        opacity: 1;
        pointer-events: auto;
        transform: translateY(0);
    }
    .sf-pwa-v2__services-sticky { display: block; }
    /* V2 selected: shared desktop chrome on web, app-style V2 only for mobile/PWA. */
    .sf-v2-desktop-copy { display: none; }
    .sf-v2-pwa-copy { display: block; }
    @media (min-width: 900px) {
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-header.sf-desktop-site-header {
            display: block !important;
            visibility: visible !important;
            height: auto !important;
            min-height: 72px !important;
            padding: 0 !important;
            margin: 0 !important;
            overflow: visible !important;
            pointer-events: auto !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .fm-header#storefrontHeader,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-bottom-nav,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-pwa-copy {
            display: none !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-footer,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-app-download {
            display: block !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-header {
            display: block !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-header__top {
            display: grid !important;
            grid-template-columns: minmax(190px, 240px) minmax(320px, 1fr) auto !important;
            grid-template-areas: "brand search actions" !important;
            align-items: center !important;
            gap: 18px !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-wordmark--desktop {
            display: grid !important;
            grid-area: brand !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-wordmark--desktop .sf-wordmark__home {
            display: flex !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-search {
            display: flex !important;
            grid-area: search !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-search input,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-search svg,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-search__submit {
            display: block !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-actions {
            display: flex !important;
            grid-area: actions !important;
        }
        .sf-v2-desktop-copy { display: block !important; }
        body.sf-app-v2-home .sf-main { padding-top: 0 !important; background: var(--sf-bg, #f5f7f8) !important; }
    }
    @media (max-width: 899px) {
        .sf-v2-desktop-copy { display: none !important; }
        .sf-v2-pwa-copy { display: block; }
        html body.storefront-shell.sf-app-v2-home .sf-header.sf-desktop-site-header,
        html body.storefront-shell.sf-app-v2-home .fm-header#storefrontHeader { display: none !important; }
        body.sf-app-v2-home .sf-main { padding: 0 !important; background: #f5f8fb !important; }
    }
    /* Explicit PWA launch must always use V2 PWA, even on wide displays */
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-header.sf-desktop-site-header,
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .fm-header#storefrontHeader {
        display: none !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-desktop-copy {
        display: none !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy {
        display: block !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2 {
        min-height: 100vh !important;
        padding-bottom: 96px !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__content {
        display: block !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-main {
        padding: 0 !important;
        background: #f5f8fb !important;
    }

/* storefront pwa category subcategory flat final */
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card:hover,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card:active,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__cat,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__cat:hover,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__cat:active,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip:hover,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip:active {
    transform: none !important;
    filter: none !important;
    box-shadow: none !important;
}

html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-media,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__cat-media,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > img,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > b {
    transform: none !important;
    filter: none !important;
    box-shadow: none !important;
    background-color: var(--pwa-cat-card-bg, #f8fafc) !important;
    border: 1px solid #e2e8f0 !important;
}
/* end storefront pwa category subcategory flat final */
</style>
@endpush

@section('content')
<style id="sf-v2-runtime-branch-css">
    @media (min-width: 900px) {
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-header.sf-desktop-site-header {
            display: block !important;
            visibility: visible !important;
            height: auto !important;
            min-height: 72px !important;
            padding: 0 !important;
            margin: 0 !important;
            overflow: visible !important;
            pointer-events: auto !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .fm-header#storefrontHeader,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-bottom-nav,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-pwa-copy {
            display: none !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-footer,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-app-download {
            display: block !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-header {
            display: block !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-header__top {
            display: grid !important;
            grid-template-columns: minmax(190px, 240px) minmax(320px, 1fr) auto !important;
            grid-template-areas: "brand search actions" !important;
            align-items: center !important;
            gap: 18px !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-wordmark--desktop {
            display: grid !important;
            grid-area: brand !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-wordmark--desktop .sf-wordmark__home {
            display: flex !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-search {
            display: flex !important;
            grid-area: search !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-search input,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-search svg,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-search__submit {
            display: block !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-desktop-actions {
            display: flex !important;
            grid-area: actions !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy {
            display: block !important;
        }
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-main {
            padding-top: 0 !important;
            background: var(--sf-bg, #f5f7f8) !important;
        }
    }
    @media (max-width: 899px) {
        html body.storefront-shell.sf-app-v2-home .sf-header.sf-desktop-site-header,
        html body.storefront-shell.sf-app-v2-home .fm-header#storefrontHeader {
            display: none !important;
            visibility: hidden !important;
            height: 0 !important;
            min-height: 0 !important;
            padding: 0 !important;
            margin: 0 !important;
            overflow: hidden !important;
            pointer-events: none !important;
        }
        html body.storefront-shell.sf-app-v2-home .sf-v2-desktop-copy { display: none !important; }
        html body.storefront-shell.sf-app-v2-home .sf-v2-pwa-copy { display: block !important; }
        html body.storefront-shell.sf-app-v2-home .sf-main { padding: 0 !important; background: #f5f8fb !important; }
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-header.sf-desktop-site-header,
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .fm-header#storefrontHeader {
        display: none !important;
        visibility: hidden !important;
        height: 0 !important;
        min-height: 0 !important;
        padding: 0 !important;
        margin: 0 !important;
        overflow: hidden !important;
        pointer-events: none !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-desktop-copy { display: none !important; }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy {
        display: block !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2 {
        min-height: 100vh !important;
        padding-bottom: 96px !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__content {
        display: block !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-main { padding: 0 !important; background: #f5f8fb !important; }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-app-download { display: block !important; }
    @media (min-width: 900px) {
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-pwa-v2__brand {
            display: flex !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-pwa-v2__top,
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-pwa-v2__search {
            display: block !important;
            opacity: 1 !important;
            transform: none !important;
            pointer-events: auto !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-pwa-v2__top {
            display: flex !important;
            align-items: center !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-pwa-v2__search form {
            display: flex !important;
        }
    }

    .sf-v2-pwa-copy .sf-pwa-v2__location {
        min-width: 0 !important;
        flex: 1 1 auto !important;
        display: block !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        outline: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        color: #ffffff !important;
        text-align: left !important;
        appearance: none !important;
        -webkit-appearance: none !important;
        font-family: 'Nunito Sans', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
        cursor: pointer;
    }
    .sf-v2-pwa-copy .sf-pwa-v2__location strong {
        display: flex !important;
        align-items: center !important;
        gap: 3px !important;
        max-width: 100% !important;
        margin: 0 !important;
        color: #ffffff !important;
        font-size: 20px !important;
        line-height: 1.08 !important;
        font-weight: 800 !important;
        letter-spacing: 0 !important;
        text-shadow: none !important;
    }
    .sf-v2-pwa-copy .sf-pwa-v2__location strong > span:first-child {
        min-width: 0 !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        white-space: nowrap !important;
    }
    .sf-v2-pwa-copy .sf-pwa-v2__location strong svg {
        width: 23px !important;
        height: 23px !important;
        flex: 0 0 auto !important;
        color: #ffffff !important;
        stroke: currentColor !important;
    }
    .sf-v2-pwa-copy .sf-pwa-v2__location > span:not(:first-child),
    .sf-v2-pwa-copy .sf-pwa-v2__location > small {
        display: block !important;
        margin: 4px 0 0 !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        white-space: nowrap !important;
        color: rgba(255,255,255,.86) !important;
        font-size: 14px !important;
        line-height: 1.1 !important;
        font-weight: 600 !important;
        letter-spacing: 0 !important;
        text-shadow: none !important;
    }
    @media (min-width: 900px) {
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2 {
            background: #f5f8fb !important;
            padding-bottom: 96px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__header {
            position: sticky !important;
            top: 0 !important;
            height: auto !important;
            min-height: 0 !important;
            padding: calc(env(safe-area-inset-top, 0px) + 14px) 24px 12px !important;
            overflow: visible !important;
            border-radius: 0 !important;
            background: var(--pwa-v2-accent, #2563EB) !important;
            color: #fff !important;
            box-shadow: 0 8px 20px rgba(15, 23, 42, .14) !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__header::before,
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__header-bg {
            display: none !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__header-inner {
            width: min(1180px, 100%) !important;
            height: auto !important;
            max-width: 1180px !important;
            margin: 0 auto !important;
            display: grid !important;
            grid-template-columns: minmax(430px, 1fr) minmax(360px, 520px) !important;
            grid-template-areas: "top search" "services services" !important;
            align-items: center !important;
            column-gap: 22px !important;
            row-gap: 10px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__top {
            grid-area: top !important;
            min-width: 0 !important;
            display: grid !important;
            grid-template-columns: auto 38px minmax(180px, 1fr) auto !important;
            align-items: center !important;
            gap: 10px !important;
            opacity: 1 !important;
            transform: none !important;
            pointer-events: auto !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__brand {
            display: flex !important;
            max-width: 180px !important;
            height: 44px !important;
            align-items: center !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__brand img {
            max-width: 180px !important;
            height: 38px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__brand span {
            max-width: 180px !important;
            font-size: 18px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__pin {
            width: 38px !important;
            height: 38px !important;
            border-radius: 13px !important;
            background: rgba(255,255,255,.16) !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__location {
            min-width: 0 !important;
            max-width: none !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__location strong {
            font-size: 16px !important;
            line-height: 1.1 !important;
            font-weight: 900 !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__location > span:not(:first-child),
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__location > small {
            margin-top: 3px !important;
            font-size: 12px !important;
            line-height: 1.2 !important;
            max-width: 360px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__actions {
            display: flex !important;
            align-items: center !important;
            gap: 8px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__icon {
            width: 40px !important;
            height: 40px !important;
            border-radius: 14px !important;
            background: rgba(255,255,255,.16) !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__search {
            grid-area: search !important;
            min-width: 0 !important;
            margin: 0 !important;
            display: block !important;
            opacity: 1 !important;
            transform: none !important;
            pointer-events: auto !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__search form {
            height: 48px !important;
            display: flex !important;
            border-radius: 15px !important;
            box-shadow: none !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__services {
            grid-area: services !important;
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 0 2px !important;
            display: flex !important;
            justify-content: flex-start !important;
            gap: 10px !important;
            transform: none !important;
            overflow-x: auto !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__service {
            width: auto !important;
            min-width: 104px !important;
            height: 50px !important;
            grid-template-columns: 26px auto !important;
            grid-auto-flow: column !important;
            gap: 7px !important;
            padding: 7px 14px !important;
            border-radius: 17px !important;
            color: #111827 !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__service.is-active {
            min-width: 116px !important;
            color: var(--service-color, var(--pwa-v2-accent, #2563EB)) !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__service img,
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__service-fallback {
            width: 26px !important;
            height: 26px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__services-sticky {
            display: none !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__content {
            max-width: 1180px !important;
            margin: 0 auto !important;
            padding: 16px 24px 0 !important;
            overflow: visible !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__banner-rail {
            grid-auto-columns: minmax(440px, 1fr) !important;
            gap: 14px !important;
            padding: 0 0 8px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__banner {
            border-radius: 16px !important;
        }
    }
    /* Category/subcategory app card blocks: image sits in the brand-like tile, text stays outside. */
    .sf-v2-pwa-copy .sf-pwa-v2__category-card:not(.sf-pwa-v2__category-card--brand),
    .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip {
        height: auto !important;
        min-height: 0 !important;
        display: grid !important;
        grid-template-rows: 78px auto !important;
        align-items: start !important;
        justify-items: stretch !important;
        gap: 6px !important;
        padding: 0 !important;
        overflow: visible !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        color: #111827 !important;
        text-align: center !important;
    }
    .sf-v2-pwa-copy .sf-pwa-v2__category-card:not(.sf-pwa-v2__category-card--brand) .sf-pwa-v2__category-media,
    .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > img,
    .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > b {
        width: 100% !important;
        height: 78px !important;
        min-height: 78px !important;
        display: grid !important;
        place-items: center !important;
        overflow: hidden !important;
        border: 1px solid #e0e3de !important;
        border-radius: 14px !important;
        background-color: var(--pwa-cat-card-bg, #ffffff) !important;
        background-image: var(--pwa-cat-card-bg-image, none) !important;
        background-size: cover !important;
        background-position: center !important;
        box-shadow: 0 10px 22px rgba(17, 24, 39, .08) !important;
        color: var(--pwa-v2-accent, #2563EB) !important;
        font-weight: 900 !important;
    }
    .sf-v2-pwa-copy .sf-pwa-v2__category-card:not(.sf-pwa-v2__category-card--brand) .sf-pwa-v2__category-media img,
    .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > img {
        width: 100% !important;
        height: 100% !important;
        object-fit: contain !important;
        object-position: center !important;
        background: transparent !important;
        border-radius: 14px !important;
    }
    .sf-v2-pwa-copy .sf-pwa-v2__category-card:not(.sf-pwa-v2__category-card--brand) > strong,
    .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > span {
        display: -webkit-box !important;
        min-height: 0 !important;
        max-width: 100% !important;
        padding: 0 !important;
        background: transparent !important;
        backdrop-filter: none !important;
        color: #111827 !important;
        font-size: 12px !important;
        line-height: 1.12 !important;
        font-weight: 800 !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        white-space: normal !important;
        -webkit-line-clamp: 2 !important;
        -webkit-box-orient: vertical !important;
    }
    /* Desktop PWA guard: keep the wide layout stable and prevent the mobile sticky strip from becoming the header. */
    @media (min-width: 900px) {
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__services-sticky,
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2.is-service-sticky .sf-pwa-v2__services-sticky {
            display: none !important;
            visibility: hidden !important;
            opacity: 0 !important;
            pointer-events: none !important;
            transform: translateY(-100%) !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__header {
            position: sticky !important;
            top: 0 !important;
            z-index: 80 !important;
            width: 100% !important;
            height: auto !important;
            min-height: 154px !important;
            padding: calc(env(safe-area-inset-top, 0px) + 14px) 28px 12px !important;
            overflow: hidden !important;
            border-radius: 0 !important;
            background: var(--pwa-v2-accent, #2563EB) !important;
            box-shadow: 0 8px 20px rgba(15, 23, 42, .14) !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__header-bg,
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__header::before {
            display: none !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__header-inner {
            width: min(1180px, 100%) !important;
            max-width: 1180px !important;
            height: auto !important;
            min-height: 0 !important;
            margin: 0 auto !important;
            display: grid !important;
            grid-template-columns: minmax(360px, 1fr) minmax(360px, 520px) !important;
            grid-template-areas: "top search" "services services" !important;
            align-items: center !important;
            gap: 12px 22px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__top,
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2.is-service-sticky .sf-pwa-v2__top {
            grid-area: top !important;
            min-width: 0 !important;
            display: grid !important;
            grid-template-columns: auto 38px minmax(180px, 1fr) auto !important;
            align-items: center !important;
            gap: 10px !important;
            opacity: 1 !important;
            visibility: visible !important;
            transform: none !important;
            pointer-events: auto !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__search,
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2.is-service-sticky .sf-pwa-v2__search {
            grid-area: search !important;
            min-width: 0 !important;
            margin: 0 !important;
            display: block !important;
            opacity: 1 !important;
            visibility: visible !important;
            transform: none !important;
            pointer-events: auto !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__search form {
            display: flex !important;
            height: 48px !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__services {
            grid-area: services !important;
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            display: flex !important;
            justify-content: center !important;
            gap: 10px !important;
            overflow-x: auto !important;
            transform: none !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__content {
            width: min(1180px, calc(100vw - 48px)) !important;
            max-width: none !important;
            margin: 0 auto !important;
            padding: 22px 0 0 !important;
            overflow: visible !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__promo-blend {
            width: 100% !important;
            height: 420px !important;
            margin: 0 !important;
            border-radius: 20px !important;
            transform: none !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__banner-rail {
            grid-auto-columns: minmax(440px, 1fr) !important;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__category-grid {
            grid-template-columns: repeat(auto-fit, minmax(132px, 1fr)) !important;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
    }

    /* storefront home v2 desktop rhythm final */
@media (min-width: 900px) {
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home {
            padding: 22px 0 64px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-container {
            width: min(1440px, calc(100vw - 32px)) !important;
            max-width: none !important;
            margin: 0 auto !important;
            padding: 0 !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-banner-carousel.is-promo-banner,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .sf-pwa-v2__home-promo {
            display: none !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-banner-carousel:not(.is-promo-banner) {
            display: grid !important;
            margin: 0 0 22px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-section {
            margin: 0 0 22px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-section-head {
            margin: 0 0 12px !important;
            padding: 0 !important;
            align-items: flex-end !important;
            gap: 16px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-section-head h2 {
            color: #0f172a !important;
            font-size: 22px !important;
            line-height: 1.16 !important;
            font-weight: 900 !important;
            letter-spacing: 0 !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-category-grid,
        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-brand-grid {
            display: grid !important;
            grid-template-columns: none !important;
            grid-auto-flow: column !important;
            justify-content: start !important;
            overflow-x: auto !important;
            scrollbar-width: none !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-category-grid {
            grid-auto-columns: 98px !important;
            gap: 14px !important;
            padding: 2px 0 8px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-category-item {
            width: 98px !important;
            min-width: 98px !important;
            min-height: 106px !important;
            padding: 0 !important;
            gap: 7px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-category-item .fm-cat-icon {
            width: 72px !important;
            height: 72px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-brand-grid {
            grid-auto-columns: 128px !important;
            gap: 12px !important;
            padding: 2px 0 10px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-brand-grid .fm-brand-item {
            width: 128px !important;
            min-width: 128px !important;
            min-height: 124px !important;
            padding: 10px 8px !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            background: #ffffff !important;
            box-shadow: 0 8px 20px rgba(15, 23, 42, .06) !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-brand-grid .fm-brand-icon {
            width: 78px !important;
            height: 78px !important;
            min-height: 78px !important;
            border-radius: 10px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-product-grid {
            grid-template-columns: repeat(auto-fill, 168px) !important;
            justify-content: start !important;
            gap: 14px !important;
        }

        html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-product-card {
            width: 168px !important;
            min-width: 168px !important;
            min-height: 236px !important;
            max-height: none !important;
        }
    }

    @media (max-width: 899px) {
        html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-grid {
            grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
            gap: 8px !important;
            padding-left: 12px !important;
            padding-right: 12px !important;
        }

        html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card,
        html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__cat {
            min-height: 86px !important;
            gap: 5px !important;
            padding: 6px !important;
            border-radius: 14px !important;
        }

        html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-media,
        html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__cat-media {
            width: 58px !important;
            height: 58px !important;
            min-height: 58px !important;
            border-radius: 13px !important;
        }

        html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card strong,
        html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__cat > span:last-child {
            font-size: 10.5px !important;
            line-height: 1.12 !important;
        }
    }
/* end storefront home v2 desktop rhythm final */
/* storefront home v2 pwa compact rails final */
@media (max-width: 899px) {
    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 8px !important;
        padding: 0 12px 4px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card {
        height: auto !important;
        min-height: 86px !important;
        padding: 6px !important;
        gap: 5px !important;
        border-radius: 14px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-media {
        width: 58px !important;
        height: 58px !important;
        min-height: 58px !important;
        border-radius: 13px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card strong {
        font-size: 10.5px !important;
        line-height: 1.12 !important;
        min-height: 24px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip-rail,
    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__brand-rail,
    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__rail {
        justify-content: start !important;
        gap: 8px !important;
        padding-left: 12px !important;
        padding-right: 12px !important;
        overflow-x: auto !important;
        scrollbar-width: none !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip-rail {
        grid-auto-columns: 92px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip {
        min-height: 92px !important;
        grid-template-rows: 58px auto !important;
        gap: 5px !important;
        padding: 0 !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > img,
    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > b {
        height: 58px !important;
        min-height: 58px !important;
        border-radius: 13px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__brand-rail {
        grid-auto-columns: 96px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand {
        min-height: 98px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__rail {
        grid-auto-columns: minmax(132px, 146px) !important;
    }
}

@media (min-width: 900px) {
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__category-grid {
        grid-template-columns: repeat(auto-fill, 104px) !important;
        justify-content: start !important;
        gap: 12px !important;
        padding-left: 0 !important;
        padding-right: 0 !important;
    }

    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip-rail,
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__brand-rail,
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__rail {
        justify-content: start !important;
        gap: 12px !important;
        padding-left: 0 !important;
        padding-right: 0 !important;
    }

    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip-rail {
        grid-auto-columns: 104px !important;
    }

    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__brand-rail {
        grid-auto-columns: 112px !important;
    }

    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__rail {
        grid-auto-columns: 156px !important;
    }
}
/* end storefront home v2 pwa compact rails final */
    /* storefront pwa sticky search services final */
.sf-pwa-v2__services-sticky {
    display: block !important;
    padding: calc(env(safe-area-inset-top, 0px) + 8px) 16px 7px !important;
}
.sf-pwa-v2__services-sticky-inner {
    width: min(1180px, 100%);
    margin: 0 auto;
    display: grid;
    gap: 8px;
}
.sf-pwa-v2__services-sticky .sf-pwa-v2__search {
    display: block !important;
    margin: 0 !important;
    opacity: 1 !important;
    visibility: visible !important;
    transform: none !important;
    pointer-events: auto !important;
}
.sf-pwa-v2__services-sticky .sf-pwa-v2__search form {
    height: 45px !important;
    display: flex !important;
    box-shadow: 0 5px 14px rgba(15, 23, 42, .12) !important;
}
.sf-pwa-v2__services-sticky .sf-pwa-v2__services {
    max-width: 100% !important;
    margin: 0 !important;
    padding: 0 0 1px !important;
    gap: 8px !important;
    overflow-x: auto !important;
}
.sf-pwa-v2__services-sticky .sf-pwa-v2__service {
    height: 49px !important;
}
html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2.is-service-sticky .sf-pwa-v2__top,
html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2.is-service-sticky .sf-pwa-v2__search {
    pointer-events: auto !important;
}
@media (min-width: 900px) {
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__services-sticky,
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2.is-service-sticky .sf-pwa-v2__services-sticky {
        display: none !important;
    }
}
/* end storefront pwa sticky search services final */
/* storefront v2 desktop zero inner padding final — .fm-product-info /
   .fm-product-footer excluded, they carry their own text-area padding
   from the shared card partial now. */
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-product-card,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-category-item,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-brand-item,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-restaurant-card,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-offer-card {
    padding: 0 !important;
}
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-category-item .fm-cat-icon,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-brand-icon,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-restaurant-info,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-offer-card > * {
    padding: 0 !important;
}
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-product-thumb img,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-category-item .fm-cat-icon img,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-brand-icon img,
html body.storefront-shell .sf-v2-desktop-copy .fm-home .fm-restaurant-image img {
    object-fit: contain !important;
    object-position: center !important;
}
/* end storefront v2 desktop zero inner padding final */
/* storefront pwa zero inner block padding final */
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__promo-tile,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card.sf-pwa-v2__category-card--brand,
html body.storefront-shell .sf-v2-pwa-copy .fm-product-card,
html body.storefront-shell .sf-v2-pwa-copy .fm-restaurant-card,
html body.storefront-shell .sf-v2-pwa-copy .sf-offer-card {
    padding: 0 !important;
}

html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__promo-tile-media,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__promo-tile strong,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-media,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card strong,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > img,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > b,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > span,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand .sf-pwa-v2__category-media,
html body.storefront-shell .sf-v2-pwa-copy .fm-restaurant-info,
html body.storefront-shell .sf-v2-pwa-copy .sf-offer-card > * {
    padding: 0 !important;
}

html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand .sf-pwa-v2__category-media img,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-media img,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__promo-tile-media img,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > img,
html body.storefront-shell .sf-v2-pwa-copy .fm-product-image img,
html body.storefront-shell .sf-v2-pwa-copy .fm-restaurant-image img {
    object-fit: contain !important;
    object-position: center !important;
}
/* end storefront pwa zero inner block padding final */
/* storefront pwa subcategory fixed shelf final */
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip-rail {
    grid-auto-columns: 92px !important;
    align-items: start !important;
}
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip {
    width: 92px !important;
    height: 110px !important;
    min-height: 110px !important;
    max-height: 110px !important;
    display: grid !important;
    grid-template-rows: 78px 26px !important;
    gap: 6px !important;
    align-items: start !important;
    justify-items: stretch !important;
}
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > img,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > b {
    width: 92px !important;
    height: 78px !important;
    min-height: 78px !important;
    max-height: 78px !important;
}
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > span {
    height: 26px !important;
    min-height: 26px !important;
    max-height: 26px !important;
    line-height: 13px !important;
}
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-shelf-art {
    position: relative !important;
    overflow: hidden !important;
    border-radius: 16px !important;
    background: var(--pwa-section-bg, transparent) !important;
}
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-shelf-art::before {
    content: '';
    position: absolute;
    inset: 0;
    z-index: 0;
    background-image: var(--pwa-section-bg-image, none);
    background-size: cover;
    background-position: center;
    opacity: var(--pwa-section-bg-opacity, .88);
    pointer-events: none;
}
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__subcategory-shelf-art > * {
    position: relative;
    z-index: 1;
}
@media (min-width: 900px) {
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip-rail {
        grid-auto-columns: 104px !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip {
        width: 104px !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > img,
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__subcategory-chip > b {
        width: 104px !important;
    }
}
/* end storefront pwa subcategory fixed shelf final */
/* storefront pwa brand app sizing final */
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__brand-rail {
    grid-auto-columns: 112px !important;
    min-height: 128px !important;
    align-items: start !important;
    gap: 12px !important;
}

html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card.sf-pwa-v2__category-card--brand,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card.sf-pwa-v2__category-card--brand:hover,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card.sf-pwa-v2__category-card--brand:active {
    width: 112px !important;
    height: 128px !important;
    min-height: 128px !important;
    display: grid !important;
    grid-template-rows: minmax(0, 1fr) auto !important;
    align-items: stretch !important;
    justify-items: stretch !important;
    gap: 7px !important;
    padding: 0 !important;
    border: 0 !important;
    border-radius: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    overflow: visible !important;
    text-align: center !important;
}

html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand .sf-pwa-v2__category-media {
    width: 112px !important;
    height: 107px !important;
    min-height: 0 !important;
    display: grid !important;
    place-items: center !important;
    padding: 8px !important;
    border: 0 !important;
    border-radius: 12px !important;
    background: #ffffff !important;
    box-shadow: none !important;
    overflow: hidden !important;
    box-sizing: border-box !important;
}

html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand .sf-pwa-v2__category-media img,
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand .sf-pwa-v2__category-media lottie-player {
    display: block !important;
    width: 100% !important;
    height: 100% !important;
    max-width: 100% !important;
    max-height: 100% !important;
    object-fit: contain !important;
    object-position: center !important;
    background: transparent !important;
}

html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand strong {
    display: block !important;
    width: 100% !important;
    min-height: 14px !important;
    height: 14px !important;
    padding: 0 !important;
    margin: 0 !important;
    border: 0 !important;
    background: transparent !important;
    backdrop-filter: none !important;
    color: #111827 !important;
    font-size: 12px !important;
    line-height: 14px !important;
    font-weight: 900 !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
}

@media (max-width: 360px) {
    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__brand-rail {
        grid-auto-columns: 104px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card.sf-pwa-v2__category-card--brand,
    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card.sf-pwa-v2__category-card--brand:hover,
    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card.sf-pwa-v2__category-card--brand:active {
        width: 104px !important;
    }

    html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand .sf-pwa-v2__category-media {
        width: 104px !important;
    }
}
/* end storefront pwa brand app sizing final */
/* storefront pwa brand post zero padding final */
html body.storefront-shell .sf-v2-pwa-copy .sf-pwa-v2__category-card--brand .sf-pwa-v2__category-media {
    padding: 0 !important;
}
/* end storefront pwa brand post zero padding final */
/* storefront pwa promo overflow guard final */
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__content {
        overflow-x: hidden !important;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__promo-blend {
        box-sizing: border-box !important;
        overflow: hidden !important;
        margin-bottom: 0 !important;
        contain: paint;
    }
    html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__promo-card-grid {
        bottom: 20px !important;
    }
    @media (max-width: 380px) {
        html body.storefront-shell.sf-app-v2-home.sf-pwa-request .sf-v2-pwa-copy .sf-pwa-v2__promo-card-grid {
            bottom: 14px !important;
        }
    }
    /* end storefront pwa promo overflow guard final */
</style><div class="sf-v2-desktop-copy" data-v2-desktop-copy>
@php
    $zoneQuery = $selectedZone?->slug ? ['zone' => $selectedZone->slug] : [];
    $storefrontQuery = array_filter([
        'zone' => $selectedZone?->slug,
        'service' => $selectedService ?? null,
    ]);
    $homeBranding = ($settings ?? collect())->get('branding', collect());
    $homeBrandLogo = \App\Support\StorefrontPresenter::mediaUrl(
        ($frontendBranding ?? collect())->get('brand_logo')
        ?? $homeBranding->get('logo')
        ?? $homeBranding->get('dark_logo')
    );
    $homeBrandName = trim((string) ($homeBranding->get('app_name') ?: config('app.name', 'FreshMart')));
    
    $frontendSectionsCollection = collect($frontendSections ?? []);
    $pwaProductRenderLimit = 8;
    $desktopProductRenderLimit = 14;
    
    // Service options for switcher
    $currentService = $selectedService ?? 'grocery';
    $serviceOptions = [
        'grocery' => ['label' => 'Hyperdash', 'icon' => '🛒', 'color' => '#2daa37', 'bg' => '#e8f5e9', 'route' => route('storefront.services.show', ['service' => 'grocery'] + $storefrontQuery)],
        'food' => ['label' => 'Foods', 'icon' => '🍔', 'color' => '#6D28D9', 'bg' => '#E9D5FF', 'route' => route('storefront.services.show', ['service' => 'food'] + $storefrontQuery)],
        'parcel' => ['label' => 'Parcel', 'icon' => '📦', 'color' => '#F97316', 'bg' => '#FFEDD5', 'route' => route('storefront.services.show', ['service' => 'parcel'] + $storefrontQuery)],
    ];
    $currentServiceData = $serviceOptions[$currentService] ?? $serviceOptions['grocery'];
    $sectionToArray = function ($data) use (&$sectionToArray) {
        if (is_object($data)) {
            $data = get_object_vars($data);
        }
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                if (is_object($value) || is_array($value)) {
                    $data[$key] = $sectionToArray($value);
                }
            }
        }
        return $data;
    };

    $normalizeStoreForSection = function ($store) use ($currentService) {
        $cuisines = collect((array) data_get($store, 'meta.cuisines', data_get($store, 'cuisine_names', [])))
            ->filter()
            ->take(3)
            ->join(', ');

        return [
            'id' => data_get($store, 'id'),
            'slug' => data_get($store, 'slug'),
            'name' => data_get($store, 'name', 'Store'),
            'banner_image' => data_get($store, 'cover_image') ?: data_get($store, 'banner_image') ?: data_get($store, 'image'),
            'logo_image' => data_get($store, 'logo_image') ?: data_get($store, 'logo'),
            'cuisine_text' => $cuisines ?: data_get($store, 'description', $currentService === 'food' ? 'Fresh meals' : 'Daily essentials'),
            'rating' => data_get($store, 'reviews_avg_rating') ?: data_get($store, 'rating'),
            'total_ratings' => data_get($store, 'reviews_count') ?: data_get($store, 'total_ratings'),
            'delivery_time' => data_get($store, 'meta.eta_label') ?: data_get($store, 'delivery_time') ?: ($currentService === 'food' ? '30-40 mins' : '10-15 mins'),
            'is_open_now' => data_get($store, 'is_open', true),
            'is_pure_veg' => data_get($store, 'is_pure_veg', false),
            'is_featured' => data_get($store, 'is_featured', false),
            'service_type' => data_get($store, 'service_type', $currentService),
        ];
    };

    $normalizeProductForSection = function ($product) use ($currentService) {
        $store = data_get($product, 'store');
        $price = data_get($product, 'base_price', data_get($product, 'final_price', data_get($product, 'discounted_price', data_get($product, 'price', 0))));
        $compare = data_get($product, 'compare_price');
        $rawPrice = data_get($product, 'price');
        $discounted = data_get($product, 'discounted_price');

        if ($compare === null && $rawPrice !== null && $discounted !== null && (float) $discounted < (float) $rawPrice) {
            $compare = (float) $rawPrice;
            $price = (float) $discounted;
        }

        return [
            'id' => data_get($product, 'id') ?: data_get($product, 'menu_item_id'),
            'menu_item_id' => data_get($product, 'menu_item_id', data_get($product, 'id')),
            'name' => data_get($product, 'name', 'Product'),
            'image' => data_get($product, 'image') ?: data_get($product, 'image_url'),
            'image_url' => data_get($product, 'image_url') ?: data_get($product, 'image'),
            'images' => array_values(array_filter([
                data_get($product, 'image') ?: data_get($product, 'image_url'),
            ])),
            'base_price' => (float) ($price ?? 0),
            'price' => (float) ($price ?? 0),
            'discounted_price' => $compare !== null ? (float) ($price ?? 0) : data_get($product, 'discounted_price'),
            'compare_price' => $compare,
            'restaurant_id' => data_get($product, 'restaurant_id') ?: data_get($store, 'id'),
            'restaurant_name' => data_get($product, 'restaurant_name') ?: data_get($store, 'name'),
            'brand_id' => data_get($product, 'brand_id') ?: data_get($product, 'brand.id'),
            'brand_name' => data_get($product, 'brand_name') ?: data_get($product, 'brand.name'),
            'is_veg' => data_get($product, 'is_veg', $currentService === 'grocery'),
            'sku' => data_get($product, 'sku') ?: data_get($product, 'unit') ?: '1 unit',
            'rating' => data_get($product, 'reviews_avg_rating') ?: data_get($product, 'rating'),
            'reviews_avg_rating' => data_get($product, 'reviews_avg_rating') ?: data_get($product, 'rating'),
            'reviews_count' => data_get($product, 'reviews_count') ?: data_get($product, 'total_orders', 0),
            'total_orders' => data_get($product, 'total_orders') ?: data_get($product, 'reviews_count', 0),
            'is_active' => data_get($product, 'is_active', data_get($product, 'is_available', true)),
            'is_available' => data_get($product, 'is_available', true),
        ];
    };

    $normalizeCategoryForSection = function ($category) use ($currentService) {
        return [
            'id' => data_get($category, 'id'),
            'name' => data_get($category, 'name', data_get($category, 'title', 'Category')),
            'slug' => data_get($category, 'slug'),
            'service_type' => data_get($category, 'service_type', $currentService),
            'description' => data_get($category, 'description'),
            'icon' => data_get($category, 'icon'),
            'image' => data_get($category, 'image') ?: data_get($category, 'image_url'),
            'image_url' => data_get($category, 'image_url') ?: data_get($category, 'image'),
        ];
    };

    $fallbackStoreItems = collect($stores ?? $foodRestaurants ?? [])
        ->map($normalizeStoreForSection)
        ->filter(fn ($store) => filled(data_get($store, 'id')))
        ->values()
        ->all();

    $fallbackProductItems = collect($products ?? $foodProducts ?? [])
        ->map($normalizeProductForSection)
        ->filter(fn ($product) => filled(data_get($product, 'menu_item_id')))
        ->values()
        ->all();

    $fallbackCategoryItems = collect($categories ?? $foodCuisines ?? [])
        ->map($normalizeCategoryForSection)
        ->filter(fn ($category) => filled(data_get($category, 'id')) || filled(data_get($category, 'slug')))
        ->values()
        ->all();

    $fallbackBrandItems = collect($fallbackProductItems)
        ->map(function ($product) {
            return [
                'brand_id' => data_get($product, 'brand_id'),
                'id' => data_get($product, 'brand_id'),
                'name' => data_get($product, 'brand_name'),
                'restaurant_id' => data_get($product, 'restaurant_id'),
                'image' => data_get($product, 'brand_image'),
                'logo' => data_get($product, 'brand_logo'),
            ];
        })
        ->filter(fn ($brand) => filled(data_get($brand, 'name')))
        ->unique(fn ($brand) => data_get($brand, 'brand_id') ?: data_get($brand, 'name'))
        ->values()
        ->all();

    $categorySectionTypes = ['categories', 'cuisine_grid', 'category_grid', 'category_scroller', 'shop_by_category', 'shop_by_categories'];
    $bannerSectionTypes = ['banner_carousel', 'banners', 'banner_strip', 'promotional_banners', 'promo_banner', 'offer_banner'];
    $restaurantSectionTypes = ['restaurant_grid', 'featured_restaurants', 'nearby_restaurants', 'popular_restaurants', 'new_arrivals', 'trending_near_you', 'restaurant_discovery', 'recommended_for_you', 'store_grid', 'nearby_stores', 'popular_stores', 'stores_near_you'];
    $subcategoryProductSectionTypes = ['subcategory_product_sections', 'subcategory_products', 'sub_category_products', 'subcategory_shelves'];
    $productSectionTypes = ['popular_dishes', 'popular_items', 'recommended_items', 'best_sellers', 'product_shelf', 'product_shelves', 'product_rail', 'product_grid', 'product_scroller', 'product_shelf_grid', 'product_shelf_scroller', 'shelf_products', 'menu_items', 'featured_products', 'featured_items', 'products_for_you'];
    $offerSectionTypes = ['admin_offers', 'offers', 'coupon_grid', 'promo_codes'];
    $brandSectionTypes = ['shop_by_brand', 'brands', 'brand_grid', 'shop_by_brands'];
    $debugHomeSections = request()->boolean('debug_sections')
        || request()->boolean('debug_home')
        || request()->boolean('debug')
        || request()->has('debug_sections')
        || request()->has('debug_home')
        || request()->has('debug');
    $sectionDebugRows = [];
    
    // Convert all sections to arrays and filter
    $sectionsData = [];
    foreach ($frontendSectionsCollection as $section) {
        $sectionArray = $sectionToArray($section);
        $sectionType = $sectionArray['type'] ?? $sectionArray['section_type'] ?? $sectionArray['token'] ?? 'unknown';
        $debugToken = $sectionArray['token'] ?? $sectionArray['home_section_id'] ?? null;
        $debugTitle = $sectionArray['title'] ?? '';
        
        // Ensure items is an array, not a Collection object
        if (isset($sectionArray['items'])) {
            // Check if it's an object before using method_exists
            if (is_object($sectionArray['items'])) {
                // If it's a Collection or similar, convert to array
                if (method_exists($sectionArray['items'], 'toArray')) {
                    $sectionArray['items'] = $sectionArray['items']->toArray();
                } else {
                    $sectionArray['items'] = $sectionToArray($sectionArray['items']);
                }
            } elseif (is_array($sectionArray['items'])) {
                // If it's already an array, recursively convert nested objects
                $sectionArray['items'] = $sectionToArray($sectionArray['items']);
            }
        }

        $sectionItems = $sectionArray['items'] ?? [];
        $usesClientFeed = (bool) ($sectionArray['client_feed'] ?? false);
        $strictItems = (bool) ($sectionArray['strict_items'] ?? false);
        $knownFallbackSection = in_array($sectionType, array_merge($categorySectionTypes, $restaurantSectionTypes, $productSectionTypes, $subcategoryProductSectionTypes, $brandSectionTypes), true);
        $shouldResolveFallback = empty($sectionItems) && ($usesClientFeed || ! $strictItems || $knownFallbackSection);
        $originalItemCount = is_countable($sectionItems) ? count($sectionItems) : 0;
        $fallbackSource = null;

        if ($shouldResolveFallback) {
            if (in_array($sectionType, $categorySectionTypes, true)) {
                $sectionItems = $fallbackCategoryItems;
                $fallbackSource = 'categories';
            } elseif (in_array($sectionType, $restaurantSectionTypes, true)) {
                $sectionItems = $fallbackStoreItems;
                $fallbackSource = 'stores';
            } elseif (in_array($sectionType, $productSectionTypes, true)) {
                $sectionItems = $fallbackProductItems;
                $fallbackSource = 'products';
            } elseif (in_array($sectionType, $brandSectionTypes, true)) {
                $sectionItems = $fallbackBrandItems;
                $fallbackSource = 'brands';
            }

            if (! empty($sectionItems)) {
                $sectionArray['items'] = $sectionItems;
            }
        }

        // Skip only sections that still have no renderable data.
        if (empty($sectionArray['items']) && !($sectionArray['client_feed'] ?? false)) {
            $sectionDebugRows[] = [
                'stage' => 'normalize',
                'status' => 'skipped_empty',
                'token' => $debugToken,
                'type' => $sectionType,
                'title' => $debugTitle,
                'original_items' => $originalItemCount,
                'items' => 0,
                'client_feed' => $usesClientFeed,
                'strict_items' => $strictItems,
                'fallback_source' => $fallbackSource,
            ];
            continue;
        }

        $sectionDebugRows[] = [
            'stage' => 'normalize',
            'status' => 'accepted',
            'token' => $debugToken,
            'type' => $sectionType,
            'title' => $debugTitle,
            'original_items' => $originalItemCount,
            'items' => is_countable($sectionArray['items'] ?? []) ? count($sectionArray['items']) : 0,
            'client_feed' => $usesClientFeed,
            'strict_items' => $strictItems,
            'fallback_source' => $fallbackSource,
        ];
        
        $sectionsData[] = $sectionArray;
    }
    
    // Extract section data
    $heroSection = null;
    $heroItems = [];
    $heroImage = null;
    $heroTitle = '';
    $heroSubtitle = '';
    $heroLink = '#';
    
    $categorySection = null;
    $homeSectionCategories = [];
    
    $bannerSections = [];
    $restaurantSections = [];
    $productSections = [];
    $offerSections = [];
    $brandSection = null;
    $brands = [];
    $orderedRenderableSections = [];
    $appendOrderedSection = function (array $section, string $renderType) use (&$orderedRenderableSections, &$sectionDebugRows) {
        $section['render_type'] = $renderType;
        $orderedRenderableSections[] = $section;
        $firstItem = collect($section['items'] ?? [])->first();
        $sectionDebugRows[] = [
            'stage' => 'render',
            'status' => 'queued',
            'token' => $section['token'] ?? $section['home_section_id'] ?? null,
            'type' => $section['type'] ?? $section['section_type'] ?? null,
            'title' => $section['title'] ?? '',
            'render_type' => $renderType,
            'items' => is_countable($section['items'] ?? []) ? count($section['items']) : 0,
            'client_feed' => (bool) ($section['client_feed'] ?? false),
            'strict_items' => (bool) ($section['strict_items'] ?? false),
            'first_banner_layout' => in_array($renderType, ['hero', 'banners'], true) ? data_get($firstItem, 'layout_mode') : null,
            'first_banner_ratio' => in_array($renderType, ['hero', 'banners'], true) ? data_get($firstItem, 'image_ratio') : null,
            'first_banner_media_type' => in_array($renderType, ['hero', 'banners'], true) ? data_get($firstItem, 'media_type') : null,
            'first_banner_redirect_type' => in_array($renderType, ['hero', 'banners'], true) ? data_get($firstItem, 'redirect_type') : null,
        ];
    };
    
    foreach ($sectionsData as $section) {
        $type = $section['type'] ?? $section['section_type'] ?? $section['token'] ?? 'unknown';
        $items = $section['items'] ?? [];
        $title = $section['title'] ?? '';
        $subtitle = $section['subtitle'] ?? '';
        
        // Skip empty sections
        if (empty($items) && !($section['client_feed'] ?? false)) {
            $sectionDebugRows[] = [
                'stage' => 'render',
                'status' => 'skipped_empty',
                'token' => $section['token'] ?? $section['home_section_id'] ?? null,
                'type' => $type,
                'title' => $title,
                'items' => 0,
                'client_feed' => (bool) ($section['client_feed'] ?? false),
                'strict_items' => (bool) ($section['strict_items'] ?? false),
            ];
            continue;
        }
        
        // Categorize by type
        if (in_array($type, ['hero_banner', 'hero'])) {
            $heroSection = $section;
            $heroItems = $items;
            $heroImage = !empty($items) ? ($items[0]['image'] ?? $items[0]['image_url'] ?? null) : null;
            $heroTitle = !empty($items) ? ($items[0]['title'] ?? $title) : '';
            $heroSubtitle = !empty($items) ? ($items[0]['description'] ?? $subtitle) : '';
            $heroLink = !empty($items) ? ($items[0]['link'] ?? $items[0]['link_url'] ?? '#') : '#';
            $appendOrderedSection($section, 'hero');
        } elseif (in_array($type, $categorySectionTypes, true)) {
            $categorySection = $section;
            $homeSectionCategories = $items;
            $appendOrderedSection($section, 'categories');
        } elseif (in_array($type, $bannerSectionTypes, true)) {
            $bannerSections[] = $section;
            $appendOrderedSection($section, 'banners');
        } elseif (in_array($type, $restaurantSectionTypes, true)) {
            $restaurantSections[] = $section;
            $appendOrderedSection($section, 'restaurants');
        } elseif (in_array($type, $subcategoryProductSectionTypes, true)) {
            $subcategoryShelves = [];
            foreach ($items as $subcategoryShelf) {
                $shelfProducts = collect(data_get($subcategoryShelf, 'products', []))
                    ->map($sectionToArray)
                    ->map($normalizeProductForSection)
                    ->filter(fn ($product) => filled(data_get($product, 'menu_item_id')) && filled(data_get($product, 'restaurant_id')))
                    ->values()
                    ->all();

                if (empty($shelfProducts)) {
                    continue;
                }

                $subcategoryShelves[] = [
                    'type' => 'subcategory_product_shelf',
                    'id' => data_get($subcategoryShelf, 'id') ?: data_get($subcategoryShelf, 'subcategory_id'),
                    'subcategory_id' => data_get($subcategoryShelf, 'subcategory_id') ?: data_get($subcategoryShelf, 'id'),
                    'title' => data_get($subcategoryShelf, 'title') ?: data_get($subcategoryShelf, 'name') ?: ($title ?: 'Shop By Subcategory'),
                    'subtitle' => data_get($subcategoryShelf, 'parent_name') ?: $subtitle,
                    'image' => data_get($subcategoryShelf, 'image') ?: data_get($subcategoryShelf, 'image_url'),
                    'items' => $shelfProducts,
                    'products' => $shelfProducts,
                    'strict_items' => true,
                ];
            }

            if (! empty($subcategoryShelves)) {
                $section['items'] = $subcategoryShelves;
                $productSections[] = $section;
                $appendOrderedSection($section, 'subcategory_products');
            }
        } elseif (in_array($type, $productSectionTypes, true)) {
            $productSections[] = $section;
            $appendOrderedSection($section, 'products');
        } elseif (in_array($type, $offerSectionTypes, true)) {
            $offerSections[] = $section;
            $appendOrderedSection($section, 'offers');
        } elseif (in_array($type, $brandSectionTypes, true)) {
            $brandSection = $section;
            $brands = $items;
            $appendOrderedSection($section, 'brands');
        } else {
            $firstItem = collect($items)->first();
            if (filled(data_get($firstItem, 'menu_item_id')) || data_get($firstItem, 'price') !== null) {
                $productSections[] = $section;
                $appendOrderedSection($section, 'products');
            } elseif (filled(data_get($firstItem, 'restaurant_id')) || filled(data_get($firstItem, 'rating'))) {
                $restaurantSections[] = $section;
                $appendOrderedSection($section, 'restaurants');
            } elseif (filled(data_get($firstItem, 'brand_id'))) {
                $brandSection = $section;
                $brands = $items;
                $appendOrderedSection($section, 'brands');
            } elseif (filled(data_get($firstItem, 'code'))) {
                $offerSections[] = $section;
                $appendOrderedSection($section, 'offers');
            } else {
                $sectionDebugRows[] = [
                    'stage' => 'render',
                    'status' => 'unrendered_unknown_shape',
                    'token' => $section['token'] ?? $section['home_section_id'] ?? null,
                    'type' => $type,
                    'title' => $title,
                    'items' => is_countable($items) ? count($items) : 0,
                    'first_item_keys' => is_array($firstItem) ? implode(',', array_slice(array_keys($firstItem), 0, 12)) : null,
                ];
            }
        }
    }

    if ($currentService === 'food') {
        $isFoodStoreNearbySection = function ($section) {
            $type = (string) data_get($section, 'type', data_get($section, 'section_type', ''));
            $title = strtolower((string) data_get($section, 'title'));

            return in_array($type, ['store_grid', 'nearby_stores', 'stores_near_you'], true)
                || (str_contains($title, 'store') && str_contains($title, 'near'));
        };

        $isFoodRestaurantNearbySection = function ($section) {
            $type = (string) data_get($section, 'type', data_get($section, 'section_type', ''));
            $title = strtolower((string) data_get($section, 'title'));

            return $type === 'nearby_restaurants'
                || (str_contains($title, 'restaurant') && str_contains($title, 'near'));
        };

        $normalizeFoodNearbySection = function (array $section) {
            $subtitle = strtolower((string) data_get($section, 'subtitle'));
            $section['type'] = 'nearby_restaurants';
            $section['title'] = 'Restaurant Near You';
            if ($subtitle === '' || str_contains($subtitle, 'store')) {
                $section['subtitle'] = 'Top-rated restaurants delivering around you';
            }

            return $section;
        };

        $storeNearbySectionKey = collect($orderedRenderableSections)->search(function ($section) use ($isFoodStoreNearbySection) {
            return ($section['render_type'] ?? '') === 'restaurants' && $isFoodStoreNearbySection($section);
        });

        if ($storeNearbySectionKey !== false) {
            $orderedRenderableSections[$storeNearbySectionKey] = $normalizeFoodNearbySection($orderedRenderableSections[$storeNearbySectionKey]);
            $restaurantSections = collect($restaurantSections)
                ->filter(fn ($section) => $isFoodStoreNearbySection($section) || ! $isFoodRestaurantNearbySection($section))
                ->map(fn ($section) => $isFoodStoreNearbySection($section) ? $normalizeFoodNearbySection($section) : $section)
                ->values()
                ->all();

            $orderedRenderableSections = collect($orderedRenderableSections)
                ->reject(function ($section, $key) use ($storeNearbySectionKey, $isFoodRestaurantNearbySection, $isFoodStoreNearbySection) {
                    return $key !== $storeNearbySectionKey
                        && ($section['render_type'] ?? '') === 'restaurants'
                        && $isFoodRestaurantNearbySection($section)
                        && ! $isFoodStoreNearbySection($section);
                })
                ->values()
                ->all();
        }

        $hasRestaurantNearYou = collect($restaurantSections)->contains(fn ($section) => $isFoodRestaurantNearbySection($section));
        $nearbyRestaurantItems = collect($stores ?? $foodRestaurants ?? [])
            ->map(function ($store) {
                $cuisines = collect((array) data_get($store, 'meta.cuisines', data_get($store, 'cuisine_names', [])))
                    ->filter()
                    ->take(3)
                    ->join(', ');

                return [
                    'id' => data_get($store, 'id'),
                    'slug' => data_get($store, 'slug'),
                    'name' => data_get($store, 'name', 'Restaurant'),
                    'banner_image' => data_get($store, 'cover_image') ?: data_get($store, 'banner_image'),
                    'logo_image' => data_get($store, 'logo_image') ?: data_get($store, 'logo'),
                    'cuisine_text' => $cuisines ?: data_get($store, 'description', 'Fresh meals'),
                    'rating' => data_get($store, 'reviews_avg_rating') ?: data_get($store, 'rating'),
                    'total_ratings' => data_get($store, 'reviews_count') ?: data_get($store, 'total_ratings'),
                    'delivery_time' => data_get($store, 'meta.eta_label') ?: data_get($store, 'delivery_time') ?: '30-40 mins',
                    'is_open_now' => data_get($store, 'is_open', true),
                    'is_pure_veg' => data_get($store, 'is_pure_veg', false),
                    'is_featured' => data_get($store, 'is_featured', false),
                ];
            })
            ->filter(fn ($store) => filled(data_get($store, 'id')))
            ->values()
            ->all();

        if (! $hasRestaurantNearYou && ! empty($nearbyRestaurantItems)) {
            $nearbyRestaurantSection = [
                'type' => 'nearby_restaurants',
                'title' => 'Restaurant Near You',
                'subtitle' => 'Top-rated restaurants delivering around you',
                'items' => $nearbyRestaurantItems,
            ];
            array_unshift($restaurantSections, $nearbyRestaurantSection);
            array_unshift($orderedRenderableSections, $nearbyRestaurantSection + ['render_type' => 'restaurants']);
        }
    }
    
    if (empty($homeSectionCategories) && ! empty($fallbackCategoryItems)) {
        $categorySection = $categorySection ?: [
            'type' => 'categories',
            'title' => $currentService === 'food' ? 'Explore Categories' : 'Shop by Category',
            'subtitle' => 'Discover popular categories',
        ];
        $homeSectionCategories = $fallbackCategoryItems;
        $appendOrderedSection($categorySection + ['items' => $homeSectionCategories], 'categories');
    }

    if (empty($restaurantSections) && ! empty($fallbackStoreItems)) {
        $fallbackRestaurantSection = [
            'type' => $currentService === 'food' ? 'nearby_restaurants' : 'restaurant_grid',
            'title' => $currentService === 'food' ? 'Restaurant Near You' : 'Stores Near You',
            'subtitle' => $currentService === 'food' ? 'Top-rated restaurants delivering around you' : 'Daily essentials from nearby stores',
            'items' => $fallbackStoreItems,
        ];
        $restaurantSections[] = $fallbackRestaurantSection;
        $appendOrderedSection($fallbackRestaurantSection, 'restaurants');
    }

    if (empty($productSections) && ! empty($fallbackProductItems)) {
        $fallbackProductSection = [
            'type' => 'popular_dishes',
            'title' => $currentService === 'food' ? 'Popular Dishes' : 'Popular Products',
            'subtitle' => 'Top ordered items from nearby stores',
            'items' => $fallbackProductItems,
        ];
        $productSections[] = $fallbackProductSection;
        $appendOrderedSection($fallbackProductSection, 'products');
    }

    if (empty($brands) && ! empty($fallbackBrandItems)) {
        $brandSection = $brandSection ?: [
            'type' => 'shop_by_brand',
            'title' => 'Shop By Brand',
            'subtitle' => 'Browse trusted brands',
        ];
        $brands = $fallbackBrandItems;
        $appendOrderedSection($brandSection + ['items' => $brands], 'brands');
    }

    $bannerPlacementGroups = collect($banners ?? [])
        ->map($sectionToArray)
        ->filter(fn ($banner) => data_get($banner, 'lottie_url') || data_get($banner, 'image') || data_get($banner, 'image_url') || filled(data_get($banner, 'title')))
        ->groupBy(fn ($banner) => data_get($banner, 'banner_placement') ?: 'home_top');

    $fixedBannerSections = [];
    foreach ([
        'home_top' => ['Featured offers', 'banner_management'],
        'promo_area' => ['', 'banners'],
        'banner_carousel' => ['', 'banners'],
    ] as $placementKey => [$placementTitle, $placementRenderType]) {
        $placementItems = $bannerPlacementGroups->get($placementKey, collect())->values()->all();
        if (! empty($placementItems)) {
            $fixedBannerSections[] = [
                'type' => $placementKey === 'home_top' ? 'banner_management' : 'banner_carousel',
                'token' => 'banner:'.$placementKey,
                'title' => $placementTitle,
                'subtitle' => '',
                'items' => $placementItems,
                'strict_items' => true,
                'banner_placement' => $placementKey,
                'hide_header' => $placementKey !== 'home_top',
                'render_type' => $placementRenderType,
            ];
        }
    }

    foreach (array_reverse($fixedBannerSections) as $fixedBannerSection) {
        array_unshift($orderedRenderableSections, $fixedBannerSection);
    }

    $hasContent = !empty($orderedRenderableSections)
        || !empty($sectionsData)
        || !empty($homeSectionCategories)
        || !empty($bannerSections)
        || !empty($restaurantSections)
        || !empty($productSections)
        || !empty($offerSections)
        || !empty($brands);

    $homeSectionDebugPayload = [
        'service' => $currentService,
        'frontend_sections_count' => $frontendSectionsCollection->count(),
        'normalized_sections_count' => count($sectionsData),
        'ordered_render_sections_count' => count($orderedRenderableSections),
        'bucket_counts' => [
            'categories' => !empty($homeSectionCategories) ? 1 : 0,
            'banners' => count($bannerSections),
            'stores' => count($restaurantSections),
            'products' => count($productSections),
            'offers' => count($offerSections),
            'brands' => !empty($brands) ? 1 : 0,
        ],
        'rows' => $sectionDebugRows,
        'ordered' => collect($orderedRenderableSections)
            ->map(function ($section, $index) {
                $renderType = $section['render_type'] ?? null;
                $firstOrderedItem = collect($section['items'] ?? [])->first();
                $isBannerSection = in_array($renderType, ['hero', 'banners', 'banner_management'], true);

                return [
                    'index' => $index,
                    'token' => $section['token'] ?? $section['home_section_id'] ?? null,
                    'type' => $section['type'] ?? $section['section_type'] ?? null,
                    'render_type' => $renderType,
                    'title' => $section['title'] ?? '',
                    'items' => is_countable($section['items'] ?? []) ? count($section['items']) : 0,
                    'client_feed' => (bool) ($section['client_feed'] ?? false),
                    'strict_items' => (bool) ($section['strict_items'] ?? false),
                    'first_banner_layout' => $isBannerSection ? data_get($firstOrderedItem, 'layout_mode') : null,
                    'first_banner_ratio' => $isBannerSection ? data_get($firstOrderedItem, 'image_ratio') : null,
                    'first_banner_media_type' => $isBannerSection ? data_get($firstOrderedItem, 'media_type') : null,
                    'first_banner_image' => $isBannerSection ? data_get($firstOrderedItem, 'image_url', data_get($firstOrderedItem, 'image')) : null,
                ];
            })
            ->values()
            ->all(),
    ];

    $storefrontBannerUrl = function ($banner) use ($storefrontQuery) {
        $redirect = data_get($banner, 'redirect');
        $redirectType = data_get($redirect, 'type') ?: data_get($banner, 'redirect_type');
        $redirectId = data_get($redirect, 'id') ?: data_get($banner, 'redirect_id');
        $redirectSlug = data_get($redirect, 'slug') ?: data_get($banner, 'redirect_slug');

        if (in_array($redirectType, ['restaurant', 'store'], true)) {
            $storeId = data_get($redirect, 'id') ?: data_get($banner, 'redirect_restaurant_id') ?: $redirectId ?: $redirectSlug;
            if (filled($storeId)) {
                return route('storefront.stores.show', ['store' => $storeId] + $storefrontQuery);
            }
        }

        if ($redirectType === 'category') {
            $categoryId = data_get($redirect, 'id') ?: data_get($banner, 'redirect_category_id') ?: $redirectId ?: $redirectSlug;
            if (filled($categoryId)) {
                return route('storefront.categories.show', ['category' => $categoryId] + $storefrontQuery);
            }
        }

        if (in_array($redirectType, ['menu_item', 'product'], true)) {
            $productId = data_get($redirect, 'id') ?: data_get($banner, 'redirect_menu_item_id') ?: $redirectId ?: $redirectSlug;
            if (filled($productId)) {
                return route('storefront.products.show', ['product' => $productId] + $storefrontQuery);
            }
        }

        return data_get($banner, 'link')
            ?: data_get($banner, 'link_url')
            ?: data_get($redirect, 'url')
            ?: data_get($banner, 'redirect_url')
            ?: '#';
    };

    $storefrontBannerMedia = function ($banner) {
        return data_get($banner, 'lottie_url')
            ?: data_get($banner, 'image')
            ?: data_get($banner, 'image_url');
    };

    $storefrontBannerIsLottie = function ($banner) use ($storefrontBannerMedia) {
        $media = (string) $storefrontBannerMedia($banner);
        return data_get($banner, 'media_type') === 'lottie'
            || \Illuminate\Support\Str::endsWith(\Illuminate\Support\Str::lower(parse_url($media, PHP_URL_PATH) ?: $media), '.json');
    };

    if ($debugHomeSections) {
        \Illuminate\Support\Facades\Log::info('Storefront home section debug', $homeSectionDebugPayload);
    }
@endphp

<style>
/* ==========================================
   FRESHMART HOME STYLES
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

.fm-home {
    background: var(--fm-bg);
    min-height: 100vh;
    padding-bottom: calc(70px + var(--fm-safe-bottom));
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}

.fm-home * {
    box-sizing: border-box;
}

.fm-container {
    max-width: 480px;
    margin: 0 auto;
    padding: 0 12px;
}

/* ==========================================
   FLOATING SERVICE BUBBLE
   ========================================== */
.fm-service-float {
    position: fixed;
    bottom: calc(76px + var(--fm-safe-bottom));
    right: 16px;
    z-index: 999;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
}

.fm-service-float .fm-float-btn {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    border: 2px solid rgba(255,255,255,.92);
    background:
        radial-gradient(circle at 32% 24%, rgba(255,255,255,.98) 0 18%, rgba(255,255,255,.42) 19% 32%, transparent 33%),
        linear-gradient(145deg, #ffffff, #eef3f8);
    box-shadow:
        0 18px 28px rgba(15, 23, 42, .22),
        0 6px 0 rgba(15, 23, 42, .12),
        inset 0 3px 3px rgba(255,255,255,.96),
        inset 0 -7px 12px rgba(15,23,42,.11);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    transition: transform var(--fm-transition), box-shadow var(--fm-transition), filter var(--fm-transition);
    position: relative;
    color: var(--fm-text);
    overflow: visible;
}

.fm-service-float .fm-float-btn::after {
    content: "";
    position: absolute;
    inset: 8px 10px auto;
    height: 18px;
    border-radius: 999px;
    background: rgba(255,255,255,.42);
    pointer-events: none;
}

.fm-service-float .fm-float-btn:hover {
    transform: translateY(-3px);
    box-shadow:
        0 22px 34px rgba(15, 23, 42, .24),
        0 7px 0 rgba(15, 23, 42, .13),
        inset 0 3px 3px rgba(255,255,255,.96),
        inset 0 -7px 12px rgba(15,23,42,.11);
}

.fm-service-float .fm-float-btn:active {
    transform: translateY(3px) scale(0.94);
    box-shadow:
        0 8px 14px rgba(15, 23, 42, .18),
        0 2px 0 rgba(15, 23, 42, .12),
        inset 0 4px 9px rgba(15,23,42,.16);
}

.fm-service-float .fm-float-btn .fm-float-badge {
    position: absolute;
    top: -4px;
    right: -4px;
    z-index: 2;
    background: linear-gradient(145deg, #ff8a35, var(--fm-secondary));
    color: white;
    font-size: 8px;
    font-weight: 700;
    padding: 1px 6px;
    border-radius: var(--fm-radius-full);
    border: 2px solid white;
    box-shadow:
        0 6px 10px rgba(249, 115, 22, .3),
        inset 0 1px 1px rgba(255,255,255,.35);
}

.fm-service-float .fm-float-label {
    font-size: 9px;
    font-weight: 800;
    color: var(--fm-text);
    background: linear-gradient(145deg, rgba(255,255,255,.96), rgba(242,246,250,.92));
    backdrop-filter: blur(6px);
    padding: 3px 9px;
    border-radius: var(--fm-radius-full);
    border: 1px solid rgba(255,255,255,.86);
    box-shadow:
        0 8px 14px rgba(15, 23, 42, .14),
        inset 0 1px 1px rgba(255,255,255,.9);
    white-space: nowrap;
    text-shadow: 0 1px 0 rgba(255,255,255,.86);
}

/* ==========================================
   SERVICE POPUP
   ========================================== */
.fm-service-popup {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 10000;
    display: none;
    align-items: flex-end;
    justify-content: center;
}

.fm-service-popup.is-visible {
    display: flex;
}

.fm-service-popup .fm-popup-backdrop {
    position: absolute;
    inset: 0;
    background: rgba(0,0,0,0.4);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
}

.fm-service-popup .fm-popup-panel {
    position: relative;
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius) var(--fm-radius) 0 0;
    padding: 20px 16px calc(20px + var(--fm-safe-bottom));
    max-width: 480px;
    width: 100%;
    max-height: 80vh;
    animation: fmSlideUp 0.35s ease;
}

@keyframes fmSlideUp {
    from { transform: translateY(100%); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

.fm-service-popup .fm-popup-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--fm-border);
}

.fm-service-popup .fm-popup-header h3 {
    font-size: 18px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0;
}

.fm-service-popup .fm-popup-header button {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    border: none;
    background: var(--fm-bg);
    font-size: 18px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--fm-text-secondary);
}

.fm-service-popup .fm-popup-options {
    display: flex;
    gap: 12px;
    overflow-x: auto;
    overflow-y: hidden;
    padding: 2px 2px 10px;
    margin: 0 -2px -10px;
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
    -webkit-overflow-scrolling: touch;
}

.fm-service-popup .fm-popup-options::-webkit-scrollbar {
    display: none;
}

.fm-service-popup .fm-popup-option {
    flex: 0 0 118px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    min-height: 128px;
    padding: 14px 10px;
    border-radius: var(--fm-radius);
    border: 2px solid var(--fm-border);
    text-decoration: none;
    color: var(--fm-text);
    transition: all var(--fm-transition);
    text-align: center;
    scroll-snap-align: start;
}

.fm-service-popup .fm-popup-option.is-active {
    border-color: var(--fm-primary);
    background: var(--fm-primary-light);
}

.fm-service-popup .fm-popup-option:active {
    transform: scale(0.95);
}

.fm-service-popup .fm-popup-option .fm-option-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.fm-service-popup .fm-popup-option strong {
    font-size: 13px;
    font-weight: 600;
}

.fm-service-popup .fm-popup-option small {
    font-size: 10px;
    color: var(--fm-text-secondary);
}

.fm-service-popup .fm-popup-option .fm-option-badge {
    font-size: 8px;
    font-weight: 700;
    color: white;
    padding: 1px 8px;
    border-radius: var(--fm-radius-full);
    margin-top: 2px;
}

/* ==========================================
   SECTION STYLES
   ========================================== */
.fm-section {
    margin: 16px 0 12px;
}

.fm-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
}

.fm-section-head h2 {
    font-size: 17px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0;
}

.fm-section-head p {
    font-size: 12px;
    color: var(--fm-text-secondary);
    margin: 0;
}

.fm-section-subtitle {
    margin: -6px 0 12px;
    font-size: 12px;
    color: var(--fm-text-secondary);
}

.fm-section-debug {
    margin: 12px 0;
    padding: 12px;
    border: 1px solid #f59e0b;
    border-radius: var(--fm-radius);
    background: #fffbeb;
    color: #1f2937;
    font-size: 11px;
}

.fm-section-debug summary {
    cursor: pointer;
    font-weight: 800;
}

.fm-section-debug pre {
    max-height: 420px;
    margin: 10px 0 0;
    overflow: auto;
    white-space: pre-wrap;
    word-break: break-word;
}

.fm-section-head a,
.fm-section-head button {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-primary);
    text-decoration: none;
    border: 0;
    background: transparent;
    cursor: pointer;
    font-family: inherit;
    padding: 0;
}

/* Category Grid */
.fm-category-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px 10px;
}

.fm-category-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    position: relative;
    padding: 5px 4px 7px;
    border-radius: 16px;
    text-decoration: none;
    color: var(--fm-text);
    transition: transform var(--fm-transition), filter var(--fm-transition);
    text-align: center;
}

.fm-category-item:hover {
    transform: translateY(-2px);
}

.fm-category-item:active {
    transform: translateY(1px) scale(0.96);
}

.fm-category-item .fm-cat-icon {
    position: relative;
    width: 66px;
    height: 66px;
    border-radius: 50%;
    background:
        linear-gradient(145deg, rgba(255,255,255,.98), rgba(238,242,247,.94));
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    font-weight: 800;
    color: var(--fm-primary);
    transition: transform var(--fm-transition), box-shadow var(--fm-transition), border-color var(--fm-transition);
    overflow: hidden;
    border: 2px solid rgba(255,255,255,.92);
    box-shadow:
        0 12px 18px rgba(15, 23, 42, .16),
        0 4px 0 rgba(15, 23, 42, .08),
        inset 0 2px 2px rgba(255, 255, 255, .95),
        inset 0 -5px 10px rgba(15, 23, 42, .08);
}

.fm-category-item .fm-cat-icon::after {
    content: "";
    position: absolute;
    inset: 5px 8px auto;
    height: 20px;
    border-radius: 999px;
    background: rgba(255,255,255,.36);
    pointer-events: none;
}

.fm-category-item:hover .fm-cat-icon {
    transform: translateY(-2px);
    box-shadow:
        0 16px 24px rgba(15, 23, 42, .18),
        0 5px 0 rgba(15, 23, 42, .09),
        inset 0 2px 2px rgba(255, 255, 255, .95),
        inset 0 -5px 10px rgba(15, 23, 42, .08);
}

.fm-category-item:active .fm-cat-icon {
    transform: translateY(2px);
    box-shadow:
        0 6px 10px rgba(15, 23, 42, .14),
        0 1px 0 rgba(15, 23, 42, .08),
        inset 0 3px 7px rgba(15, 23, 42, .12);
}

.fm-category-item .fm-cat-icon img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.fm-category-item span {
    font-size: 11px;
    font-weight: 800;
    color: var(--fm-text);
    line-height: 1.2;
    max-width: 70px;
    text-shadow: 0 1px 0 rgba(255,255,255,.9);
}

/* Restaurant Grid */
.fm-restaurant-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

.fm-restaurant-card {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    overflow: hidden;
    box-shadow: var(--fm-shadow);
    text-decoration: none;
    color: var(--fm-text);
    transition: transform var(--fm-transition), box-shadow var(--fm-transition);
    border: 1px solid rgba(229, 231, 235, .72);
}

.fm-restaurant-card:active {
    transform: scale(0.97);
}

.fm-restaurant-card .fm-restaurant-image {
    position: relative;
    aspect-ratio: 4/3;
    background: var(--fm-bg);
    overflow: hidden;
}

.fm-restaurant-card .fm-restaurant-image::after {
    content: "";
    position: absolute;
    inset: auto 0 0;
    height: 46%;
    background: linear-gradient(180deg, transparent, rgba(0,0,0,.58));
    pointer-events: none;
}

.fm-restaurant-card .fm-restaurant-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.fm-restaurant-card .fm-restaurant-info {
    padding: 10px 11px 12px;
}

.fm-restaurant-card .fm-restaurant-info .fm-restaurant-name {
    font-size: 14px;
    font-weight: 700;
    color: var(--fm-text);
    display: block;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.fm-restaurant-card .fm-restaurant-info .fm-restaurant-cuisine {
    font-size: 12px;
    color: var(--fm-text-secondary);
    display: block;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.fm-restaurant-card .fm-restaurant-info .fm-restaurant-meta {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 4px;
    font-size: 10px;
    color: var(--fm-text-secondary);
}

.fm-restaurant-pill {
    position: absolute;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    gap: 3px;
    border-radius: var(--fm-radius-full);
    background: rgba(17, 24, 39, .82);
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    line-height: 1;
    padding: 5px 8px;
    backdrop-filter: blur(8px);
}

.fm-restaurant-pill--rating {
    left: 7px;
    bottom: 7px;
    background: #0f9f4b;
}

.fm-restaurant-pill--eta {
    right: 7px;
    bottom: 7px;
}

.fm-restaurant-pill--closed {
    left: 7px;
    top: 7px;
    background: rgba(239, 68, 68, .92);
}

.fm-restaurant-logo {
    position: absolute;
    z-index: 2;
    right: 7px;
    top: 7px;
    width: 36px;
    height: 36px;
    border: 2px solid #fff;
    border-radius: 10px;
    background: #fff;
    overflow: hidden;
    box-shadow: 0 8px 18px rgba(15, 23, 42, .18);
}

.fm-restaurant-logo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.fm-restaurant-card .fm-restaurant-info .fm-restaurant-meta .fm-rating {
    display: flex;
    align-items: center;
    gap: 2px;
    color: #f59e0b;
    font-weight: 600;
}

.fm-restaurant-card .fm-restaurant-info .fm-restaurant-meta .fm-rating svg {
    width: 12px;
    height: 12px;
    fill: #f59e0b;
}

/* Product Grid */
.fm-product-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}

.fm-subcategory-stack {
    display: grid;
    gap: 16px;
}

.fm-subcategory-shelf {
    display: grid;
    gap: 10px;
}

.fm-subcategory-shelf__head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 12px;
}

.fm-subcategory-shelf__head h3 {
    margin: 0;
    color: var(--fm-text);
    font-size: 15px;
    font-weight: 800;
    line-height: 1.2;
}

.fm-subcategory-shelf__head p {
    margin: 2px 0 0;
    color: var(--fm-text-secondary);
    font-size: 11px;
    line-height: 1.3;
}

.fm-subcategory-shelf__head a {
    flex: 0 0 auto;
    color: var(--fm-primary);
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
}

/* .fm-product-card and its internals (thumb, name, price, add button,
   stepper, etc.) are NOT redefined here — the shared
   partials/product-card.blade.php partial (already included via
   @@include on this page) is the single source of truth for card
   appearance, matching v1's home/catalog/product pages so the text-area
   margin fix there applies here too instead of being overridden back to
   0 by a stale duplicate. */

/* Offer Grid */
.fm-offer-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

.fm-offer-card {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 12px 14px;
    box-shadow: var(--fm-shadow);
    text-decoration: none;
    color: var(--fm-text);
    transition: transform var(--fm-transition);
    border-left: 3px solid var(--fm-primary);
}

.fm-offer-card:active {
    transform: scale(0.97);
}

.fm-offer-card strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--fm-primary);
    display: block;
}

.fm-offer-card span {
    font-size: 11px;
    color: var(--fm-text-secondary);
}

.fm-offer-card small {
    font-size: 10px;
    color: var(--fm-text-light);
    display: block;
    margin-top: 2px;
}

/* Brand Grid */
.fm-brand-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
}

.fm-brand-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    position: relative;
    padding: 5px 4px 7px;
    border-radius: 15px;
    text-decoration: none;
    color: var(--fm-text);
    transition: transform var(--fm-transition), filter var(--fm-transition);
    text-align: center;
}

.fm-brand-item:hover {
    transform: translateY(-2px);
}

.fm-brand-item:active {
    transform: translateY(1px) scale(0.96);
}

.fm-brand-item .fm-brand-icon {
    position: relative;
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background:
        linear-gradient(145deg, #ffffff, #eef3f8);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 2px solid rgba(255,255,255,.92);
    transition: transform var(--fm-transition), box-shadow var(--fm-transition), border-color var(--fm-transition);
    box-shadow:
        0 10px 16px rgba(15, 23, 42, .15),
        0 4px 0 rgba(15, 23, 42, .08),
        inset 0 2px 2px rgba(255,255,255,.95),
        inset 0 -5px 10px rgba(15,23,42,.08);
}

.fm-brand-item .fm-brand-icon::after {
    content: "";
    position: absolute;
    inset: 5px 7px auto;
    height: 17px;
    border-radius: 999px;
    background: rgba(255,255,255,.38);
    pointer-events: none;
}

.fm-brand-item:hover .fm-brand-icon {
    transform: translateY(-2px);
    box-shadow:
        0 14px 22px rgba(15, 23, 42, .17),
        0 5px 0 rgba(15, 23, 42, .09),
        inset 0 2px 2px rgba(255,255,255,.95),
        inset 0 -5px 10px rgba(15,23,42,.08);
}

.fm-brand-item:active .fm-brand-icon {
    transform: translateY(2px);
    box-shadow:
        0 5px 9px rgba(15, 23, 42, .13),
        0 1px 0 rgba(15, 23, 42, .08),
        inset 0 3px 7px rgba(15,23,42,.12);
}

.fm-brand-item .fm-brand-icon img {
    width: 40px;
    height: 40px;
    object-fit: contain;
}

.fm-brand-item span {
    font-size: 10px;
    font-weight: 800;
    color: var(--fm-text);
    line-height: 1.2;
    max-width: 56px;
    text-shadow: 0 1px 0 rgba(255,255,255,.9);
}

.fm-home-modal[hidden] {
    display: none;
}

.fm-home-modal {
    position: fixed;
    inset: 0;
    z-index: 10000;
    display: flex;
    align-items: flex-end;
    justify-content: center;
}

.fm-home-modal__backdrop {
    position: absolute;
    inset: 0;
    border: 0;
    background: rgba(15, 23, 42, .48);
    backdrop-filter: blur(8px);
}

.fm-home-modal__panel {
    position: relative;
    width: min(600px, 100%);
    max-height: 82vh;
    overflow: hidden;
    border-radius: 24px 24px 0 0;
    background: var(--fm-card-bg);
    box-shadow: 0 -18px 48px rgba(15, 23, 42, .24);
}

.fm-home-modal__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 18px;
    border-bottom: 1px solid var(--fm-border);
}

.fm-home-modal__head span {
    color: var(--fm-primary);
    font-size: 11px;
    font-weight: 900;
    letter-spacing: .04em;
    text-transform: uppercase;
}

.fm-home-modal__head h2 {
    margin: 2px 0 0;
    color: var(--fm-text);
    font-size: 20px;
    font-weight: 900;
}

.fm-home-modal__head button {
    display: grid;
    width: 38px;
    height: 38px;
    place-items: center;
    border: 1px solid var(--fm-border);
    border-radius: 14px;
    background: #fff;
    color: var(--fm-text-secondary);
}

.fm-home-modal__grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    max-height: calc(82vh - 76px);
    overflow-y: auto;
    padding: 16px 14px calc(18px + var(--fm-safe-bottom));
    background: var(--fm-bg);
}

/* Hero Banner */
.fm-hero {
    margin: 6px -12px 0;
    padding: 0 12px;
    position: relative;
}

.fm-hero-main {
    display: block;
    border-radius: var(--fm-radius);
    overflow: hidden;
    position: relative;
    background: linear-gradient(135deg, #1a8a2a, #2daa37);
    min-height: 170px;
    text-decoration: none;
    color: white;
}

.fm-hero-main.is-text-image {
    display: flex;
    min-height: 170px;
    background: linear-gradient(135deg, #fff2e8, #ffdeca);
    color: var(--fm-text);
}

.fm-hero-main.is-full-image {
    background: #111;
}

.fm-hero-main img,
.fm-hero-main lottie-player {
    width: 100%;
    height: 170px;
    object-fit: cover;
    display: block;
}

.fm-banner-media {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 0;
}

.fm-banner-media img,
.fm-banner-media lottie-player {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: cover;
}

.fm-hero-main.is-text-image .fm-banner-media {
    width: var(--banner-image-ratio, 46%);
    padding: 12px;
}

.fm-hero-main.is-text-image .fm-banner-media img,
.fm-hero-main.is-text-image .fm-banner-media lottie-player {
    object-fit: cover;
}

.fm-hero-copy {
    position: absolute;
    inset: 0;
    padding: 16px 20px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    background: linear-gradient(90deg, rgba(0,0,0,0.5) 0%, rgba(0,0,0,0.05) 70%);
}

.fm-hero-main.is-text-image .fm-hero-copy {
    position: relative;
    inset: auto;
    width: var(--banner-text-ratio, 54%);
    padding: 18px 16px;
    background: transparent;
    color: var(--fm-text);
}

.fm-hero-main.is-full-image .fm-hero-copy {
    display: none;
}

.fm-hero-copy h1 {
    font-size: 24px;
    font-weight: 700;
    margin: 0 0 2px;
    line-height: 1.2;
    color: white;
}

.fm-hero-main.is-text-image .fm-hero-copy h1 {
    color: var(--fm-secondary);
}

.fm-hero-copy p {
    font-size: 13px;
    opacity: 0.9;
    margin: 0 0 8px;
    color: rgba(255,255,255,0.9);
}

.fm-hero-main.is-text-image .fm-hero-copy p {
    color: var(--fm-text);
    opacity: 1;
}

.fm-hero-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: rgba(255,255,255,0.2);
    backdrop-filter: blur(4px);
    padding: 3px 12px 3px 8px;
    border-radius: var(--fm-radius-full);
    font-size: 10px;
    font-weight: 600;
    width: fit-content;
    color: white;
}

.fm-hero-main.is-text-image .fm-hero-badge {
    background: linear-gradient(135deg, #ff6b00, #ff7a00);
    color: #fff;
}

/* Banner Carousel */
.fm-banner-carousel {
    overflow: hidden;
    border-radius: var(--fm-radius);
    margin: 6px 0 12px;
}

.fm-banner-slide {
    display: block;
    border-radius: var(--fm-radius);
    overflow: hidden;
    position: relative;
    min-height: 150px;
    text-decoration: none;
    color: white;
}

.fm-banner-slide.is-text-image {
    display: flex;
    min-height: 150px;
    background: linear-gradient(135deg, #fff2e8, #ffdeca);
    color: var(--fm-text);
}

.fm-banner-slide.is-full-image {
    background: #111;
}

.fm-banner-slide > img,
.fm-banner-slide > lottie-player {
    width: 100%;
    height: 150px;
    object-fit: cover;
    display: block;
}

.fm-banner-slide.is-text-image .fm-banner-media {
    width: var(--banner-image-ratio, 46%);
    padding: 10px;
}

.fm-banner-slide.is-text-image .fm-banner-media img,
.fm-banner-slide.is-text-image .fm-banner-media lottie-player {
    object-fit: cover;
}

.fm-banner-slide .fm-banner-copy {
    position: absolute;
    inset: 0;
    padding: 12px 16px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    background: linear-gradient(90deg, rgba(0,0,0,0.5) 0%, rgba(0,0,0,0.05) 70%);
}

.fm-banner-slide.is-text-image .fm-banner-copy {
    position: relative;
    inset: auto;
    width: var(--banner-text-ratio, 54%);
    padding: 14px 16px;
    background: transparent;
    color: var(--fm-text);
}

.fm-banner-slide.is-full-image .fm-banner-copy {
    display: none;
}

.fm-banner-slide .fm-banner-copy h3 {
    font-size: 19px;
    font-weight: 700;
    margin: 0 0 2px;
    color: white;
}

.fm-banner-slide.is-text-image .fm-banner-copy h3 {
    color: var(--fm-secondary);
}

.fm-banner-slide .fm-banner-copy p {
    font-size: 13px;
    opacity: 0.9;
    margin: 0;
    color: rgba(255,255,255,0.9);
}

.fm-banner-slide.is-text-image .fm-banner-copy p {
    color: var(--fm-text);
    opacity: 1;
}

/* Toast */
#toast-container {
    position: fixed;
    top: calc(70px + var(--fm-safe-top));
    right: 12px;
    z-index: 9999;
    display: flex;
    flex-direction: column;
    gap: 6px;
    max-width: 300px;
    width: 100%;
    pointer-events: none;
}

#toast-container .toast {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 10px 14px;
    box-shadow: var(--fm-shadow-lg);
    display: flex;
    align-items: center;
    gap: 8px;
    pointer-events: auto;
    transform: translateX(calc(100% + 20px));
    opacity: 0;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    border-left: 3px solid var(--fm-primary);
}

#toast-container .toast.show {
    transform: translateX(0);
    opacity: 1;
}

#toast-container .toast.success { border-left-color: #22c55e; }
#toast-container .toast.error { border-left-color: #ef4444; }
#toast-container .toast.warning { border-left-color: #f59e0b; }

/* Responsive */
@media (max-width: 380px) {
    .fm-container { padding: 0 8px; }
    .fm-product-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
    .fm-category-grid { gap: 8px 6px; }
    .fm-category-item .fm-cat-icon { width: 60px; height: 60px; }
    .fm-category-item span { font-size: 10px; max-width: 62px; }
    .fm-restaurant-grid { grid-template-columns: 1fr; }
    .fm-offer-grid { grid-template-columns: 1fr; }
    .fm-brand-grid { grid-template-columns: repeat(3, 1fr); }
    .fm-service-float .fm-float-btn { width: 48px; height: 48px; font-size: 20px; }
    .fm-service-float { bottom: calc(60px + var(--fm-safe-bottom)); right: 12px; }
}

@media (min-width: 481px) {
    .fm-container { max-width: 600px; padding: 0 16px; }
    .fm-product-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
    .fm-restaurant-grid { grid-template-columns: 1fr 1fr; }
    .fm-brand-grid { grid-template-columns: repeat(5, 1fr); }
}

@media (max-width: 900px) {
    .fm-home .fm-product-grid > .fm-product-card:nth-of-type(n + {{ $pwaProductRenderLimit + 1 }}) {
        display: none !important;
    }
}

/* Flutter-matched brand carousel cards */
html body.storefront-shell .fm-brand-grid {
    display: flex !important;
    flex-wrap: nowrap !important;
    gap: 10px !important;
    margin: 0 !important;
    padding: 0 12px 14px !important;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    overscroll-behavior-x: contain !important;
    scroll-snap-type: x mandatory !important;
    scrollbar-width: none !important;
}

html body.storefront-shell .fm-brand-grid::-webkit-scrollbar {
    display: none !important;
}

html body.storefront-shell .fm-brand-grid .fm-brand-item {
    flex: 0 0 clamp(118px, 30vw, 148px) !important;
    display: grid !important;
    grid-template-rows: 78px minmax(26px, auto) !important;
    align-items: stretch !important;
    justify-items: stretch !important;
    width: clamp(118px, 30vw, 148px) !important;
    height: 122px !important;
    min-height: 122px !important;
    gap: 7px !important;
    padding: 8px !important;
    overflow: hidden !important;
    border: 1px solid #e7ebf0 !important;
    border-radius: 14px !important;
    background: #ffffff !important;
    color: var(--fm-text, #111827) !important;
    box-shadow: 0 8px 18px rgba(15, 23, 42, .07) !important;
    text-align: center !important;
    text-decoration: none !important;
    scroll-snap-align: start !important;
    transform-origin: center bottom !important;
}

html body.storefront-shell .fm-brand-grid .fm-brand-item:hover {
    transform: translateY(-3px) !important;
    box-shadow: 0 14px 28px rgba(15, 23, 42, .11) !important;
}

html body.storefront-shell .fm-brand-grid .fm-brand-item:active {
    transform: translateY(1px) scale(.98) !important;
}

html body.storefront-shell .fm-brand-grid .fm-brand-icon {
    display: grid !important;
    place-items: center !important;
    width: 100% !important;
    height: 78px !important;
    min-width: 0 !important;
    min-height: 78px !important;
    overflow: hidden !important;
    border: 0 !important;
    border-radius: 10px !important;
    background: #f8fafc !important;
    box-shadow: none !important;
    color: var(--fm-primary, #2daa37) !important;
    font-size: 30px !important;
    font-weight: 900 !important;
}

html body.storefront-shell .fm-brand-grid .fm-brand-icon::after {
    display: none !important;
}

html body.storefront-shell .fm-brand-grid .fm-brand-icon img {
    display: block !important;
    width: 100% !important;
    height: 100% !important;
    max-width: 106px !important;
    max-height: 68px !important;
    object-fit: contain !important;
    object-position: center !important;
    border-radius: 0 !important;
}

html body.storefront-shell .fm-brand-grid .fm-brand-item > span:last-of-type {
    display: -webkit-box !important;
    width: 100% !important;
    max-width: 100% !important;
    min-height: 26px !important;
    margin: 0 !important;
    overflow: hidden !important;
    color: var(--fm-text, #111827) !important;
    font-size: 12px !important;
    font-weight: 800 !important;
    line-height: 1.12 !important;
    letter-spacing: 0 !important;
    text-align: center !important;
    text-shadow: none !important;
    white-space: normal !important;
    -webkit-line-clamp: 2 !important;
    -webkit-box-orient: vertical !important;
}

html body.storefront-shell .fm-brand-grid .fm-brand-item > small {
    display: none !important;
/* storefront home v2 late card compaction final */
@media (min-width: 900px) {
    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-banner-carousel.is-promo-banner {
        display: none !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-banner-carousel:not(.is-promo-banner) {
        display: grid !important;
        margin: 0 0 22px !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-grid,
    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-brand-grid {
        display: grid !important;
        grid-template-columns: none !important;
        grid-auto-flow: column !important;
        justify-content: start !important;
        align-items: start !important;
        overflow-x: auto !important;
        overflow-y: visible !important;
        scrollbar-width: none !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-grid {
        grid-auto-columns: 98px !important;
        gap: 14px !important;
        margin: 0 !important;
        padding: 2px 0 8px !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item {
        width: 98px !important;
        min-width: 98px !important;
        min-height: 106px !important;
        padding: 0 !important;
        gap: 7px !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item .fm-cat-icon {
        width: 72px !important;
        height: 72px !important;
        min-width: 72px !important;
        min-height: 72px !important;
        border-radius: 14px !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item span {
        max-width: 92px !important;
        font-size: 12px !important;
        line-height: 1.12 !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-brand-grid {
        grid-auto-columns: 128px !important;
        gap: 12px !important;
        margin: 0 !important;
        padding: 2px 0 10px !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-brand-grid .fm-brand-item {
        width: 128px !important;
        min-width: 128px !important;
        min-height: 124px !important;
        padding: 10px 8px !important;
        gap: 7px !important;
        border: 1px solid #e2e8f0 !important;
        border-radius: 12px !important;
        background: #ffffff !important;
        box-shadow: 0 8px 20px rgba(15, 23, 42, .06) !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-brand-grid .fm-brand-icon {
        width: 78px !important;
        height: 78px !important;
        min-height: 78px !important;
        border-radius: 10px !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-product-grid {
        display: grid !important;
        grid-template-columns: repeat(auto-fill, 168px) !important;
        justify-content: start !important;
        align-items: stretch !important;
        gap: 14px !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-product-card {
        width: 168px !important;
        min-width: 168px !important;
        min-height: 236px !important;
        max-height: none !important;
    }
}
/* end storefront home v2 late card compaction final */
}
/* storefront v2 desktop category flat final */
@media (min-width: 900px) {
    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item,
    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item:hover,
    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item:active,
    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item .fm-cat-icon,
    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item:hover .fm-cat-icon,
    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item:active .fm-cat-icon {
        transform: none !important;
        filter: none !important;
        box-shadow: none !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item .fm-cat-icon {
        background: var(--fm-cat-card-bg, #f8fafc) !important;
        border: 1px solid #e2e8f0 !important;
    }

    html body.storefront-shell.sf-app-v2-home:not(.sf-pwa-request) .sf-v2-desktop-copy .fm-home .fm-category-item .fm-cat-icon::after {
        display: none !important;
        content: none !important;
    }
}
/* end storefront v2 desktop category flat final */
</style>

<div class="fm-home" role="main">
    <div class="fm-container">
        @if($debugHomeSections)
            <details class="fm-section-debug" open>
                <summary>Home section debug: {{ $homeSectionDebugPayload['ordered_render_sections_count'] }} rendered / {{ $homeSectionDebugPayload['frontend_sections_count'] }} received</summary>
                <pre>{{ json_encode($homeSectionDebugPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
            </details>
        @endif

        @if($showLocationState)
            @include('storefront.partials.location-state', ['locationState' => $homeLocationState])
        @else
        {{-- ORDERED HOME SECTIONS: follows Admin > Home Sections reorder exactly --}}
        @foreach($orderedRenderableSections as $orderedSection)
            @php
                $renderType = $orderedSection['render_type'] ?? '';
                $sectionTitle = $orderedSection['title'] ?? '';
                $sectionSubtitle = $orderedSection['subtitle'] ?? '';
                $items = $orderedSection['items'] ?? [];
            @endphp

            @if($renderType === 'hero')
                @php
                    $heroItem = $items[0] ?? [];
                    $orderedHeroImage = $storefrontBannerMedia($heroItem);
                    $orderedHeroTitle = ($heroItem['title'] ?? $sectionTitle) ?: 'Fresh Groceries Delivered Fast';
                    $orderedHeroSubtitle = ($heroItem['description'] ?? $heroItem['subtitle'] ?? $sectionSubtitle) ?: 'Get your daily essentials at your doorstep';
                    $orderedHeroLink = $storefrontBannerUrl($heroItem);
                    $orderedHeroLayout = ($heroItem['layout_mode'] ?? 'text_image') === 'full_image' ? 'full_image' : 'text_image';
                    $orderedHeroImageRatio = max(35, min(70, (int) ($heroItem['image_ratio'] ?? 46)));
                    $orderedHeroTextRatio = 100 - $orderedHeroImageRatio;
                    $orderedHeroIsLottie = $storefrontBannerIsLottie($heroItem);
                @endphp
                @if($orderedHeroImage)
                    <section class="fm-hero" aria-label="Featured offers">
                        <a href="{{ $orderedHeroLink }}" class="fm-hero-main is-{{ str_replace('_', '-', $orderedHeroLayout) }}" style="--banner-image-ratio: {{ $orderedHeroImageRatio }}%; --banner-text-ratio: {{ $orderedHeroTextRatio }}%;">
                            @if($orderedHeroLayout === 'text_image')
                                <div class="fm-hero-copy">
                                    <h1>{{ $orderedHeroTitle }}</h1>
                                    <p>{{ $orderedHeroSubtitle }}</p>
                                    <span class="fm-hero-badge">Order now</span>
                                </div>
                                <div class="fm-banner-media">
                                    @if($orderedHeroIsLottie)
                                        <lottie-player src="{{ \App\Support\StorefrontPresenter::mediaUrl($orderedHeroImage) }}" background="transparent" speed="1" loop autoplay></lottie-player>
                                    @else
                                        <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($orderedHeroImage) }}" alt="{{ $orderedHeroTitle }}" fetchpriority="high" width="480" height="140">
                                    @endif
                                </div>
                            @else
                                @if($orderedHeroIsLottie)
                                    <lottie-player src="{{ \App\Support\StorefrontPresenter::mediaUrl($orderedHeroImage) }}" background="transparent" speed="1" loop autoplay></lottie-player>
                                @else
                                    <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($orderedHeroImage) }}" alt="{{ $orderedHeroTitle }}" fetchpriority="high" width="480" height="140">
                                @endif
                            @endif
                            @if($orderedHeroLayout === 'full_image')
                            <div class="fm-hero-copy">
                                <h1>{{ $orderedHeroTitle }}</h1>
                                <p>{{ $orderedHeroSubtitle }}</p>
                                <span class="fm-hero-badge">Fast delivery</span>
                            </div>
                            @endif
                        </a>
                    </section>
                @endif

            @elseif($renderType === 'categories')
                @if(!empty($items))
                    <section class="fm-section" aria-label="{{ $sectionTitle ?: 'Shop by category' }}">
                        <div class="fm-section-head">
                            <h2>{{ $sectionTitle ?: trans_key('storefront.fallbacks.shopByCategory') }}</h2>
                            <button type="button" data-category-modal-open>See All</button>
                        </div>
                        @if($sectionSubtitle)
                            <p class="fm-section-subtitle">{{ $sectionSubtitle }}</p>
                        @endif
                        <div class="fm-category-grid" data-category-carousel>
                            @foreach(array_slice($items, 0, 8) as $category)
                                @php
                                    $catId = $category['id'] ?? null;
                                    $catName = $category['name'] ?? $category['title'] ?? trans_key('storefront.fallbacks.category');
                                    $catImage = $category['image'] ?? $category['image_url'] ?? $category['icon'] ?? null;
                                    $catSlug = $category['slug'] ?? null;
                                    $catBgColor = data_get($category, 'card_background_color');
                                    $catTextColor = data_get($category, 'card_text_color');
                                    $catBgImage = data_get($category, 'card_background_image_url') ?: \App\Support\StorefrontPresenter::categoryCardBackgroundImage($category);
                                    $catBgImageCss = is_string($catBgImage) ? str_replace("'", "\\'", $catBgImage) : null;
                                @endphp
                                <a href="{{ route('storefront.categories.show', ['category' => $catSlug ?: $catId] + $storefrontQuery) }}" class="fm-category-item" @if($catBgColor || $catBgImageCss || $catTextColor) style="{{ $catBgColor ? '--fm-cat-card-bg: '.$catBgColor.';' : '' }}{{ $catBgImageCss ? "--fm-cat-card-bg-image: url('$catBgImageCss');" : '' }}{{ $catTextColor ? '--fm-cat-card-text: '.$catTextColor.';' : '' }}" @endif>
                                    <span class="fm-cat-icon">
                                        @if($catImage)
                                            <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($catImage) }}" alt="{{ $catName }}" loading="lazy" width="66" height="66">
                                        @else
                                            {{ Str::upper(Str::substr($catName, 0, 1)) }}
                                        @endif
                                    </span>
                                    <span>{{ $catName }}</span>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif

            @elseif(in_array($renderType, ['banners', 'banner_management'], true))
                @if(!empty($items))
                    <section class="fm-banner-carousel {{ (data_get($orderedSection ?? [], 'banner_placement') ?: data_get($orderedSection ?? [], 'placement')) === 'promo_area' ? 'is-promo-banner' : '' }}" data-pwa-banner-carousel data-banner-placement="{{ data_get($orderedSection ?? [], 'banner_placement') ?: data_get($orderedSection ?? [], 'placement') }}">
                        @foreach(array_slice($items, 0, 3) as $banner)
                            @php
                                $bannerImage = $storefrontBannerMedia($banner);
                                $bannerTitle = $banner['title'] ?? '';
                                $bannerSubtitle = $banner['description'] ?? $banner['subtitle'] ?? '';
                                $bannerLink = $storefrontBannerUrl($banner);
                                $bannerLayout = ($banner['layout_mode'] ?? 'text_image') === 'full_image' ? 'full_image' : 'text_image';
                                $bannerImageRatio = max(35, min(70, (int) ($banner['image_ratio'] ?? 46)));
                                $bannerTextRatio = 100 - $bannerImageRatio;
                                $bannerIsLottie = $storefrontBannerIsLottie($banner);
                            @endphp
                            <a href="{{ $bannerLink }}" class="fm-banner-slide is-{{ str_replace('_', '-', $bannerLayout) }}" style="--banner-image-ratio: {{ $bannerImageRatio }}%; --banner-text-ratio: {{ $bannerTextRatio }}%;">
                                @if($bannerLayout === 'text_image')
                                    <div class="fm-banner-copy">
                                        @if($bannerTitle)
                                            <h3>{{ $bannerTitle }}</h3>
                                        @endif
                                        @if($bannerSubtitle)
                                            <p>{{ $bannerSubtitle }}</p>
                                        @endif
                                    </div>
                                    <div class="fm-banner-media">
                                        @if($bannerImage)
                                            @if($bannerIsLottie)
                                                <lottie-player src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" background="transparent" speed="1" loop autoplay></lottie-player>
                                            @else
                                                <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" alt="{{ $bannerTitle }}" loading="lazy" width="480" height="120">
                                            @endif
                                        @endif
                                    </div>
                                @else
                                    @if($bannerImage)
                                        @if($bannerIsLottie)
                                            <lottie-player src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" background="transparent" speed="1" loop autoplay></lottie-player>
                                        @else
                                            <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" alt="{{ $bannerTitle }}" loading="lazy" width="480" height="120">
                                        @endif
                                    @endif
                                @endif
                                @if($bannerLayout === 'full_image')
                                    <div class="fm-banner-copy">
                                        @if($bannerTitle)
                                            <h3>{{ $bannerTitle }}</h3>
                                        @endif
                                        @if($bannerSubtitle)
                                            <p>{{ $bannerSubtitle }}</p>
                                        @endif
                                    </div>
                                @endif
                            </a>
                        @endforeach
                    </section>
                @endif

            @elseif($renderType === 'restaurants')
                @php $sectionItems = $currentService === 'food' ? $items : array_slice($items, 0, 4); @endphp
                @if(!empty($sectionItems))
                    <section class="fm-section">
                        <div class="fm-section-head">
                            <div>
                                <h2>{{ $sectionTitle ?: trans_key('storefront.fallbacks.storesNearYou') }}</h2>
                                @if($sectionSubtitle)
                                    <p>{{ $sectionSubtitle }}</p>
                                @endif
                            </div>
                            <a href="{{ route('storefront.stores.index', $storefrontQuery) }}">View all -></a>
                        </div>
                        @if($currentService !== 'food')
                            <div class="fm-store-grid fm-home-store-row" aria-label="{{ $sectionTitle ?: trans_key('storefront.fallbacks.storesNearYou') }}">
                                @foreach($sectionItems as $store)
                                    @include('storefront.partials.store-card', ['store' => $store])
                                @endforeach
                            </div>
                        @endif
                        <div class="fm-restaurant-grid fm-home-pwa-store-grid {{ $currentService !== 'food' ? 'fm-home-pwa-store-grid--mobile-only' : 'fm-home-food-restaurant-row' }}">
                            @foreach($sectionItems as $item)
                                @php
                                    $restaurantId = $item['id'] ?? null;
                                    $restaurantName = $item['name'] ?? trans_key('storefront.fallbacks.restaurant');
                                    $restaurantImage = $item['banner_image'] ?? $item['image'] ?? $item['logo_image'] ?? $item['logo'] ?? null;
                                    $restaurantLogo = $item['logo_image'] ?? $item['logo'] ?? null;
                                    $restaurantCuisine = $item['cuisine_text'] ?? $item['cuisine'] ?? trans_key('storefront.fallbacks.variousCuisines');
                                    $restaurantRating = $item['rating'] ?? 0;
                                    $restaurantReviews = $item['total_ratings'] ?? $item['reviews_count'] ?? 0;
                                    $restaurantEta = $item['eta_minutes'] ?? $item['delivery_time'] ?? 30;
                                    $restaurantEtaLabel = is_numeric($restaurantEta) ? ((int) $restaurantEta).' min' : (string) $restaurantEta;
                                    $restaurantIsVeg = $item['is_pure_veg'] ?? false;
                                    $restaurantIsOpen = $item['is_open_now'] ?? $item['is_open'] ?? true;
                                    $restaurantSlug = $item['slug'] ?? null;
                                @endphp
                                <a href="{{ route('storefront.stores.show', ['store' => $restaurantSlug ?: $restaurantId] + $storefrontQuery) }}" class="fm-restaurant-card">
                                    <div class="fm-restaurant-image">
                                        @if($restaurantImage)
                                            <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($restaurantImage) }}" alt="{{ $restaurantName }}" loading="lazy" width="280" height="160">
                                        @else
                                            <div style="width:100%;height:100%;background:var(--fm-bg);display:flex;align-items:center;justify-content:center;font-size:32px;color:var(--fm-text-light);">
                                                {{ Str::upper(Str::substr($restaurantName, 0, 1)) }}
                                            </div>
                                        @endif
                                        @if($restaurantIsVeg)
                                            <span class="fm-veg-badge" style="position:absolute;top:6px;left:6px;background:rgba(0,0,0,0.6);color:white;font-size:8px;font-weight:700;padding:1px 6px;border-radius:var(--fm-radius-sm);">Pure Veg</span>
                                        @endif
                                        @if($restaurantLogo)
                                            <span class="fm-restaurant-logo">
                                                <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($restaurantLogo) }}" alt="">
                                            </span>
                                        @endif
                                        @if(!$restaurantIsOpen)
                                            <span class="fm-restaurant-pill fm-restaurant-pill--closed">Closed</span>
                                        @endif
                                        @if($restaurantRating > 0)
                                            <span class="fm-restaurant-pill fm-restaurant-pill--rating">* {{ number_format($restaurantRating, 1) }}</span>
                                        @endif
                                        <span class="fm-restaurant-pill fm-restaurant-pill--eta">{{ $restaurantEtaLabel }}</span>
                                    </div>
                                    <div class="fm-restaurant-info">
                                        <span class="fm-restaurant-name">{{ $restaurantName }}</span>
                                        <span class="fm-restaurant-cuisine">{{ $restaurantCuisine }}</span>
                                        <div class="fm-restaurant-meta">
                                            @if($restaurantRating > 0)
                                                <span class="fm-rating">
                                                    <svg viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                                                    {{ number_format($restaurantRating, 1) }}
                                                </span>
                                                <span class="fm-dot">.</span>
                                            @endif
                                            <span>{{ $restaurantReviews }} reviews</span>
                                        </div>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif

            @elseif($renderType === 'subcategory_products')
                @if(!empty($items))
                    <section class="fm-section" aria-label="{{ $sectionTitle ?: 'Shop by subcategory' }}">
                        <div class="fm-section-head">
                            <div>
                                <h2>{{ $sectionTitle ?: 'Shop By Subcategory' }}</h2>
                                @if($sectionSubtitle)
                                    <p>{{ $sectionSubtitle }}</p>
                                @endif
                            </div>
                            <a href="{{ route('storefront.search', $storefrontQuery) }}">View all -></a>
                        </div>
                        <div class="fm-subcategory-stack">
                            @foreach(array_slice($items, 0, 8) as $subcategoryShelf)
                                @php
                                    $shelfTitle = $subcategoryShelf['title'] ?? $subcategoryShelf['name'] ?? 'Products';
                                    $shelfSubtitle = $subcategoryShelf['subtitle'] ?? $subcategoryShelf['parent_name'] ?? '';
                                    $shelfProducts = $subcategoryShelf['products'] ?? $subcategoryShelf['items'] ?? [];
                                @endphp
                                @if(!empty($shelfProducts))
                                    <div class="fm-subcategory-shelf">
                                        <div class="fm-subcategory-shelf__head">
                                            <div>
                                                <h3>{{ $shelfTitle }}</h3>
                                                @if($shelfSubtitle)
                                                    <p>{{ $shelfSubtitle }}</p>
                                                @endif
                                            </div>
                                            <a href="{{ route('storefront.search', array_merge($storefrontQuery, ['q' => $shelfTitle])) }}">View all</a>
                                        </div>
                                        <div class="fm-product-grid">
                                            @foreach(array_slice($shelfProducts, 0, $desktopProductRenderLimit) as $product)
                                                @php
                                                    $sectionProduct = is_array($product) ? $product : [
                                                        'id' => data_get($product, 'id'),
                                                        'menu_item_id' => data_get($product, 'menu_item_id'),
                                                        'name' => data_get($product, 'name'),
                                                        'image' => data_get($product, 'image'),
                                                        'image_url' => data_get($product, 'image_url'),
                                                        'price' => data_get($product, 'price'),
                                                        'discounted_price' => data_get($product, 'discounted_price'),
                                                        'compare_price' => data_get($product, 'compare_price'),
                                                        'restaurant_name' => data_get($product, 'restaurant_name'),
                                                        'sku' => data_get($product, 'sku'),
                                                        'rating' => data_get($product, 'rating'),
                                                        'reviews_count' => data_get($product, 'reviews_count'),
                                                        'total_orders' => data_get($product, 'total_orders'),
                                                        'is_active' => data_get($product, 'is_active'),
                                                        'is_available' => data_get($product, 'is_available'),
                                                    ];

                                                    $sectionProductId = data_get($sectionProduct, 'id') ?: data_get($sectionProduct, 'menu_item_id');
                                                    $sectionProductPrice = data_get($sectionProduct, 'base_price', data_get($sectionProduct, 'discounted_price', data_get($sectionProduct, 'price', 0)));
                                                    $sectionProductCompare = data_get($sectionProduct, 'compare_price');

                                                    if ($sectionProductCompare === null && data_get($sectionProduct, 'discounted_price') !== null && data_get($sectionProduct, 'price') !== null && (float) data_get($sectionProduct, 'discounted_price') < (float) data_get($sectionProduct, 'price')) {
                                                        $sectionProductCompare = data_get($sectionProduct, 'price');
                                                    }

                                                    $sectionProduct['id'] = $sectionProductId;
                                                    $sectionProduct['menu_item_id'] = data_get($sectionProduct, 'menu_item_id') ?: $sectionProductId;
                                                    $sectionProduct['base_price'] = $sectionProductPrice;
                                                    $sectionProduct['compare_price'] = $sectionProductCompare;
                                                    $sectionProduct['reviews_avg_rating'] = data_get($sectionProduct, 'reviews_avg_rating', data_get($sectionProduct, 'rating', 0));
                                                    $sectionProduct['reviews_count'] = data_get($sectionProduct, 'reviews_count', data_get($sectionProduct, 'total_orders', 0));
                                                    $sectionProduct['is_active'] = data_get($sectionProduct, 'is_active', data_get($sectionProduct, 'is_available', true));
                                                    $sectionProduct['is_available'] = data_get($sectionProduct, 'is_available', true);
                                                    $sectionProduct['images'] = data_get($sectionProduct, 'images', array_values(array_filter([
                                                        data_get($sectionProduct, 'image'),
                                                        data_get($sectionProduct, 'image_url'),
                                                    ])));
                                                @endphp
                                                @include('storefront.partials.product-card', [
                                                    'product' => $sectionProduct,
                                                    'storefrontQuery' => $storefrontQuery,
                                                    'cartLookup' => $cartLookup ?? [],
                                                ])
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </section>
                @endif

            @elseif($renderType === 'products')
                @php $sectionItems = array_slice($items, 0, $desktopProductRenderLimit); @endphp
                @if(!empty($sectionItems))
                    <section class="fm-section">
                        <div class="fm-section-head">
                            <div>
                                <h2>{{ $sectionTitle ?: trans_key('storefront.fallbacks.popularDishes') }}</h2>
                                @if($sectionSubtitle)
                                    <p>{{ $sectionSubtitle }}</p>
                                @endif
                            </div>
                            <a href="{{ route('storefront.search', $storefrontQuery) }}">View all -></a>
                        </div>
                        <div class="fm-product-grid">
                            @foreach($sectionItems as $product)
                                @php
                                    $sectionProduct = is_array($product) ? $product : [
                                        'id' => data_get($product, 'id'),
                                        'menu_item_id' => data_get($product, 'menu_item_id'),
                                        'name' => data_get($product, 'name'),
                                        'image' => data_get($product, 'image'),
                                        'image_url' => data_get($product, 'image_url'),
                                        'price' => data_get($product, 'price'),
                                        'discounted_price' => data_get($product, 'discounted_price'),
                                        'compare_price' => data_get($product, 'compare_price'),
                                        'restaurant_name' => data_get($product, 'restaurant_name'),
                                        'sku' => data_get($product, 'sku'),
                                        'rating' => data_get($product, 'rating'),
                                        'reviews_count' => data_get($product, 'reviews_count'),
                                        'total_orders' => data_get($product, 'total_orders'),
                                        'is_active' => data_get($product, 'is_active'),
                                        'is_available' => data_get($product, 'is_available'),
                                    ];

                                    $sectionProductId = data_get($sectionProduct, 'id') ?: data_get($sectionProduct, 'menu_item_id');
                                    $sectionProductPrice = data_get($sectionProduct, 'base_price', data_get($sectionProduct, 'discounted_price', data_get($sectionProduct, 'price', 0)));
                                    $sectionProductCompare = data_get($sectionProduct, 'compare_price');

                                    if ($sectionProductCompare === null && data_get($sectionProduct, 'discounted_price') !== null && data_get($sectionProduct, 'price') !== null && (float) data_get($sectionProduct, 'discounted_price') < (float) data_get($sectionProduct, 'price')) {
                                        $sectionProductCompare = data_get($sectionProduct, 'price');
                                    }

                                    $sectionProduct['id'] = $sectionProductId;
                                    $sectionProduct['menu_item_id'] = data_get($sectionProduct, 'menu_item_id') ?: $sectionProductId;
                                    $sectionProduct['base_price'] = $sectionProductPrice;
                                    $sectionProduct['compare_price'] = $sectionProductCompare;
                                    $sectionProduct['reviews_avg_rating'] = data_get($sectionProduct, 'reviews_avg_rating', data_get($sectionProduct, 'rating', 0));
                                    $sectionProduct['reviews_count'] = data_get($sectionProduct, 'reviews_count', data_get($sectionProduct, 'total_orders', 0));
                                    $sectionProduct['is_active'] = data_get($sectionProduct, 'is_active', data_get($sectionProduct, 'is_available', true));
                                    $sectionProduct['is_available'] = data_get($sectionProduct, 'is_available', true);
                                    $sectionProduct['images'] = data_get($sectionProduct, 'images', array_values(array_filter([
                                        data_get($sectionProduct, 'image'),
                                        data_get($sectionProduct, 'image_url'),
                                    ])));
                                @endphp
                                @include('storefront.partials.product-card', [
                                    'product' => $sectionProduct,
                                    'storefrontQuery' => $storefrontQuery,
                                    'cartLookup' => $cartLookup ?? [],
                                ])
                            @endforeach
                        </div>
                    </section>
                @endif

            @elseif($renderType === 'offers')
                @php $sectionItems = array_slice($items, 0, 4); @endphp
                @if(!empty($sectionItems))
                    <section class="fm-section">
                        <div class="fm-section-head">
                            <div>
                                <h2>{{ $sectionTitle ?: trans_key('storefront.fallbacks.offersForYou') }}</h2>
                                @if($sectionSubtitle)
                                    <p>{{ $sectionSubtitle }}</p>
                                @endif
                            </div>
                            <a href="{{ route('storefront.offers', $storefrontQuery) }}">View all -></a>
                        </div>
                        <div class="fm-offer-grid">
                            @foreach($sectionItems as $offer)
                                @php
                                    $offerCode = $offer['code'] ?? '';
                                    $offerTitle = $offer['title'] ?? trans_key('storefront.fallbacks.specialOffer');
                                    $offerDiscount = $offer['discount_value'] ?? 0;
                                    $offerType = $offer['discount_type'] ?? 'percentage';
                                    $discountLabel = $offerType === 'percentage' ? $offerDiscount.'% OFF' : 'Rs '.$offerDiscount.' OFF';
                                    $minOrder = $offer['min_order_value'] ?? $offer['min_order_amount'] ?? null;
                                @endphp
                                <div class="fm-offer-card">
                                    <strong>{{ $discountLabel }}</strong>
                                    <span>{{ $offerTitle }}</span>
                                    @if($minOrder)
                                        <small>Min order Rs {{ $minOrder }}</small>
                                    @endif
                                    @if($offerCode)
                                        <small style="font-weight:600;color:var(--fm-primary);margin-top:4px;">Code: {{ $offerCode }}</small>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

            @elseif($renderType === 'brands')
                @if(!empty($items))
                    <section class="fm-section">
                        <div class="fm-section-head">
                            <div>
                                <h2>{{ $sectionTitle ?: trans_key('storefront.fallbacks.shopByBrand') }}</h2>
                                @if($sectionSubtitle)
                                    <p>{{ $sectionSubtitle }}</p>
                                @endif
                            </div>
                            <button type="button" data-brand-modal-open>View all -></button>
                        </div>
                        <div class="fm-brand-grid" data-brand-carousel>
                            @foreach(array_slice($items, 0, 8) as $brand)
                                @php
                                    $brandId = $brand['brand_id'] ?? $brand['id'] ?? null;
                                    $brandName = $brand['name'] ?? trans_key('storefront.fallbacks.brand');
                                    $brandImage = $brand['image'] ?? $brand['logo'] ?? $brand['image_url'] ?? null;
                                    $brandRestaurantId = $brand['restaurant_id'] ?? null;
                                @endphp
                                <a href="{{ $brandRestaurantId ? route('storefront.stores.show', ['store' => $brandRestaurantId] + $storefrontQuery) : route('storefront.search', array_merge($storefrontQuery, ['brand' => $brandName])) }}" class="fm-brand-item">
                                    <span class="fm-brand-icon">
                                        @if($brandImage)
                                            <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($brandImage) }}" alt="{{ $brandName }}" loading="lazy" width="40" height="40">
                                        @else
                                            {{ Str::upper(Str::substr($brandName, 0, 1)) }}
                                        @endif
                                    </span>
                                    <span>{{ $brandName }}</span>
                                <small>Shop now</small>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif
            @endif
        @endforeach

        @if(false)
        {{-- HERO BANNER --}}
        @if($heroImage)
            <section class="fm-hero" aria-label="Featured offers">
                <a href="{{ $heroLink }}" class="fm-hero-main">
                    <img src="{{ $heroImage }}" alt="{{ $heroTitle }}" fetchpriority="high" width="480" height="140">
                    <div class="fm-hero-copy">
                        <h1>{{ $heroTitle ?: 'Fresh Groceries Delivered Fast' }}</h1>
                        <p>{{ $heroSubtitle ?: 'Get your daily essentials at your doorstep' }}</p>
                        <span class="fm-hero-badge">⚡ 10-15 mins</span>
                    </div>
                </a>
            </section>
        @endif

        {{-- CATEGORIES --}}
        @if(!empty($homeSectionCategories))
            <section class="fm-section" aria-label="Shop by category">
                <div class="fm-section-head">
                    <h2>{{ $categorySection['title'] ?? trans_key('storefront.fallbacks.shopByCategory') }}</h2>
                    <button type="button" data-category-modal-open>See All</button>
                </div>
                <div class="fm-category-grid" data-category-carousel>
                    @foreach(array_slice($homeSectionCategories, 0, 8) as $category)
                        @php
                            $catId = $category['id'] ?? null;
                            $catName = $category['name'] ?? $category['title'] ?? trans_key('storefront.fallbacks.category');
                            $catImage = $category['image'] ?? $category['image_url'] ?? $category['icon'] ?? null;
                            $catSlug = $category['slug'] ?? null;
                            $catBgColor = data_get($category, 'card_background_color');
                            $catTextColor = data_get($category, 'card_text_color');
                            $catBgImage = data_get($category, 'card_background_image_url') ?: \App\Support\StorefrontPresenter::categoryCardBackgroundImage($category);
                            $catBgImageCss = is_string($catBgImage) ? str_replace("'", "\\'", $catBgImage) : null;
                        @endphp
                        <a href="{{ route('storefront.categories.show', ['category' => $catSlug ?: $catId] + $storefrontQuery) }}" class="fm-category-item" @if($catBgColor || $catBgImageCss || $catTextColor) style="{{ $catBgColor ? '--fm-cat-card-bg: '.$catBgColor.';' : '' }}{{ $catBgImageCss ? "--fm-cat-card-bg-image: url('$catBgImageCss');" : '' }}{{ $catTextColor ? '--fm-cat-card-text: '.$catTextColor.';' : '' }}" @endif>
                            <span class="fm-cat-icon">
                                @if($catImage)
                                    <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($catImage) }}" alt="{{ $catName }}" loading="lazy" width="66" height="66">
                                @else
                                    {{ Str::upper(Str::substr($catName, 0, 1)) }}
                                @endif
                            </span>
                            <span>{{ $catName }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- BANNER CAROUSEL --}}
        @foreach($bannerSections as $bannerSection)
            @if(!empty($bannerSection['items']))
                <section class="fm-banner-carousel {{ (data_get($bannerSection ?? [], 'banner_placement') ?: data_get($bannerSection ?? [], 'placement')) === 'promo_area' ? 'is-promo-banner' : '' }}" data-pwa-banner-carousel data-banner-placement="{{ data_get($bannerSection ?? [], 'banner_placement') ?: data_get($bannerSection ?? [], 'placement') }}">
                    @foreach(array_slice($bannerSection['items'], 0, 3) as $banner)
                        @php
                            $bannerImage = $banner['image'] ?? $banner['image_url'] ?? null;
                            $bannerTitle = $banner['title'] ?? '';
                            $bannerSubtitle = $banner['description'] ?? $banner['subtitle'] ?? '';
                            $bannerLink = $banner['link'] ?? $banner['link_url'] ?? '#';
                        @endphp
                        <a href="{{ $bannerLink }}" class="fm-banner-slide">
                            @if($bannerImage)
                                <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($bannerImage) }}" alt="{{ $bannerTitle }}" loading="lazy" width="480" height="120">
                            @endif
                            <div class="fm-banner-copy">
                                @if($bannerTitle)
                                    <h3>{{ $bannerTitle }}</h3>
                                @endif
                                @if($bannerSubtitle)
                                    <p>{{ $bannerSubtitle }}</p>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </section>
            @endif
        @endforeach

        {{-- RESTAURANT SECTIONS --}}
        @foreach($restaurantSections as $section)
            @php
                $sectionTitle = $section['title'] ?? trans_key('storefront.fallbacks.storesNearYou');
                $sectionSubtitle = $section['subtitle'] ?? '';
                $items = array_slice($section['items'], 0, 4);
            @endphp
            @if(!empty($items))
                <section class="fm-section">
                    <div class="fm-section-head">
                        <div>
                            <h2>{{ $sectionTitle }}</h2>
                            @if($sectionSubtitle)
                                <p>{{ $sectionSubtitle }}</p>
                            @endif
                        </div>
                        <a href="{{ route('storefront.stores.index', $storefrontQuery) }}">View all →</a>
                    </div>
                    <div class="fm-restaurant-grid">
                        @foreach($items as $item)
                            @php
                                $restaurantId = $item['id'] ?? null;
                                $restaurantName = $item['name'] ?? trans_key('storefront.fallbacks.restaurant');
                                $restaurantImage = $item['banner_image'] ?? $item['image'] ?? $item['logo_image'] ?? $item['logo'] ?? null;
                                $restaurantLogo = $item['logo_image'] ?? $item['logo'] ?? null;
                                $restaurantCuisine = $item['cuisine_text'] ?? $item['cuisine'] ?? trans_key('storefront.fallbacks.variousCuisines');
                                $restaurantRating = $item['rating'] ?? 0;
                                $restaurantReviews = $item['total_ratings'] ?? $item['reviews_count'] ?? 0;
                                $restaurantEta = $item['eta_minutes'] ?? $item['delivery_time'] ?? 30;
                                $restaurantEtaLabel = is_numeric($restaurantEta) ? ((int) $restaurantEta).' min' : (string) $restaurantEta;
                                $restaurantIsVeg = $item['is_pure_veg'] ?? false;
                                $restaurantIsOpen = $item['is_open_now'] ?? $item['is_open'] ?? true;
                                $restaurantSlug = $item['slug'] ?? null;
                            @endphp
                            <a href="{{ route('storefront.stores.show', ['store' => $restaurantSlug ?: $restaurantId] + $storefrontQuery) }}" class="fm-restaurant-card">
                                <div class="fm-restaurant-image">
                                    @if($restaurantImage)
                                        <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($restaurantImage) }}" alt="{{ $restaurantName }}" loading="lazy" width="280" height="160">
                                    @else
                                        <div style="width:100%;height:100%;background:var(--fm-bg);display:flex;align-items:center;justify-content:center;font-size:32px;color:var(--fm-text-light);">
                                            {{ Str::upper(Str::substr($restaurantName, 0, 1)) }}
                                        </div>
                                    @endif
                                    @if($restaurantIsVeg)
                                        <span class="fm-veg-badge" style="position:absolute;top:6px;left:6px;background:rgba(0,0,0,0.6);color:white;font-size:8px;font-weight:700;padding:1px 6px;border-radius:var(--fm-radius-sm);">🌿 Pure Veg</span>
                                    @endif
                                    @if($restaurantLogo)
                                        <span class="fm-restaurant-logo">
                                            <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($restaurantLogo) }}" alt="">
                                        </span>
                                    @endif
                                    @if(!$restaurantIsOpen)
                                        <span class="fm-restaurant-pill fm-restaurant-pill--closed">Closed</span>
                                    @endif
                                    @if($restaurantRating > 0)
                                        <span class="fm-restaurant-pill fm-restaurant-pill--rating">★ {{ number_format($restaurantRating, 1) }}</span>
                                    @endif
                                    <span class="fm-restaurant-pill fm-restaurant-pill--eta">{{ $restaurantEtaLabel }}</span>
                                </div>
                                <div class="fm-restaurant-info">
                                    <span class="fm-restaurant-name">{{ $restaurantName }}</span>
                                    <span class="fm-restaurant-cuisine">{{ $restaurantCuisine }}</span>
                                    <div class="fm-restaurant-meta">
                                        @if($restaurantRating > 0)
                                            <span class="fm-rating">
                                                <svg viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                                                {{ number_format($restaurantRating, 1) }}
                                            </span>
                                            <span class="fm-dot">•</span>
                                        @endif
                                        <span>{{ $restaurantReviews }} reviews</span>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        {{-- PRODUCT SECTIONS --}}
        @foreach($productSections as $section)
            @php
                $sectionTitle = $section['title'] ?? trans_key('storefront.fallbacks.popularDishes');
                $sectionSubtitle = $section['subtitle'] ?? '';
                $items = array_slice($section['items'], 0, $desktopProductRenderLimit);
            @endphp
            @if(!empty($items))
                <section class="fm-section">
                    <div class="fm-section-head">
                        <div>
                            <h2>{{ $sectionTitle }}</h2>
                            @if($sectionSubtitle)
                                <p>{{ $sectionSubtitle }}</p>
                            @endif
                        </div>
                        <a href="{{ route('storefront.search', $storefrontQuery) }}">View all →</a>
                    </div>
                    <div class="fm-product-grid">
                        @foreach($items as $product)
                            @php
                                $sectionProduct = is_array($product) ? $product : [
                                    'id' => data_get($product, 'id'),
                                    'menu_item_id' => data_get($product, 'menu_item_id'),
                                    'name' => data_get($product, 'name'),
                                    'image' => data_get($product, 'image'),
                                    'image_url' => data_get($product, 'image_url'),
                                    'price' => data_get($product, 'price'),
                                    'discounted_price' => data_get($product, 'discounted_price'),
                                    'compare_price' => data_get($product, 'compare_price'),
                                    'restaurant_name' => data_get($product, 'restaurant_name'),
                                    'sku' => data_get($product, 'sku'),
                                    'rating' => data_get($product, 'rating'),
                                    'reviews_count' => data_get($product, 'reviews_count'),
                                    'total_orders' => data_get($product, 'total_orders'),
                                    'is_active' => data_get($product, 'is_active'),
                                    'is_available' => data_get($product, 'is_available'),
                                ];

                                $sectionProductId = data_get($sectionProduct, 'id') ?: data_get($sectionProduct, 'menu_item_id');
                                $sectionProductPrice = data_get($sectionProduct, 'base_price', data_get($sectionProduct, 'discounted_price', data_get($sectionProduct, 'price', 0)));
                                $sectionProductCompare = data_get($sectionProduct, 'compare_price');

                                if ($sectionProductCompare === null && data_get($sectionProduct, 'discounted_price') !== null && data_get($sectionProduct, 'price') !== null && (float) data_get($sectionProduct, 'discounted_price') < (float) data_get($sectionProduct, 'price')) {
                                    $sectionProductCompare = data_get($sectionProduct, 'price');
                                }

                                $sectionProduct['id'] = $sectionProductId;
                                $sectionProduct['menu_item_id'] = data_get($sectionProduct, 'menu_item_id') ?: $sectionProductId;
                                $sectionProduct['base_price'] = $sectionProductPrice;
                                $sectionProduct['compare_price'] = $sectionProductCompare;
                                $sectionProduct['reviews_avg_rating'] = data_get($sectionProduct, 'reviews_avg_rating', data_get($sectionProduct, 'rating', 0));
                                $sectionProduct['reviews_count'] = data_get($sectionProduct, 'reviews_count', data_get($sectionProduct, 'total_orders', 0));
                                $sectionProduct['is_active'] = data_get($sectionProduct, 'is_active', data_get($sectionProduct, 'is_available', true));
                                $sectionProduct['is_available'] = data_get($sectionProduct, 'is_available', true);
                                $sectionProduct['images'] = data_get($sectionProduct, 'images', array_values(array_filter([
                                    data_get($sectionProduct, 'image'),
                                    data_get($sectionProduct, 'image_url'),
                                ])));
                            @endphp
                            @include('storefront.partials.product-card', [
                                'product' => $sectionProduct,
                                'storefrontQuery' => $storefrontQuery,
                                'cartLookup' => $cartLookup ?? [],
                            ])
                            {{--
                                        <span class="fm-add-check">✓</span>
                                    </button>
                                </div>
                            </article>
                            --}}
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        {{-- OFFER SECTIONS --}}
        @foreach($offerSections as $section)
            @php
                $sectionTitle = $section['title'] ?? trans_key('storefront.fallbacks.offersForYou');
                $sectionSubtitle = $section['subtitle'] ?? '';
                $items = array_slice($section['items'], 0, 4);
            @endphp
            @if(!empty($items))
                <section class="fm-section">
                    <div class="fm-section-head">
                        <div>
                            <h2>{{ $sectionTitle }}</h2>
                            @if($sectionSubtitle)
                                <p>{{ $sectionSubtitle }}</p>
                            @endif
                        </div>
                        <a href="{{ route('storefront.offers', $storefrontQuery) }}">View all →</a>
                    </div>
                    <div class="fm-offer-grid">
                        @foreach($items as $offer)
                            @php
                                $offerCode = $offer['code'] ?? '';
                                $offerTitle = $offer['title'] ?? trans_key('storefront.fallbacks.specialOffer');
                                $offerDiscount = $offer['discount_value'] ?? 0;
                                $offerType = $offer['discount_type'] ?? 'percentage';
                                $discountLabel = $offerType === 'percentage' ? $offerDiscount.'% OFF' : '₹'.$offerDiscount.' OFF';
                                $minOrder = $offer['min_order_value'] ?? $offer['min_order_amount'] ?? null;
                            @endphp
                            <div class="fm-offer-card">
                                <strong>{{ $discountLabel }}</strong>
                                <span>{{ $offerTitle }}</span>
                                @if($minOrder)
                                    <small>Min order ₹{{ $minOrder }}</small>
                                @endif
                                @if($offerCode)
                                    <small style="font-weight:600;color:var(--fm-primary);margin-top:4px;">Code: {{ $offerCode }}</small>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        {{-- BRAND SECTION --}}
        @if(!empty($brands))
            <section class="fm-section">
                <div class="fm-section-head">
                    <div>
                        <h2>{{ $brandSection['title'] ?? trans_key('storefront.fallbacks.shopByBrand') }}</h2>
                        @if(isset($brandSection['subtitle']))
                            <p>{{ $brandSection['subtitle'] }}</p>
                        @endif
                    </div>
                    <button type="button" data-brand-modal-open>View all →</button>
                </div>
                <div class="fm-brand-grid" data-brand-carousel>
                    @foreach(array_slice($brands, 0, 8) as $brand)
                        @php
                            $brandId = $brand['brand_id'] ?? $brand['id'] ?? null;
                            $brandName = $brand['name'] ?? trans_key('storefront.fallbacks.brand');
                            $brandImage = $brand['image'] ?? $brand['logo'] ?? $brand['image_url'] ?? null;
                            $brandRestaurantId = $brand['restaurant_id'] ?? null;
                        @endphp
                        <a href="{{ $brandRestaurantId ? route('storefront.stores.show', ['store' => $brandRestaurantId] + $storefrontQuery) : route('storefront.search', array_merge($storefrontQuery, ['brand' => $brandName])) }}" class="fm-brand-item">
                            <span class="fm-brand-icon">
                                @if($brandImage)
                                    <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($brandImage) }}" alt="{{ $brandName }}" loading="lazy" width="40" height="40">
                                @else
                                    {{ Str::upper(Str::substr($brandName, 0, 1)) }}
                                @endif
                            </span>
                            <span>{{ $brandName }}</span>
                        <small>Shop now</small>
                                </a>
                    @endforeach
                </div>
            </section>
            <div id="brandModal" class="fm-home-modal" hidden>
                <button type="button" class="fm-home-modal__backdrop" data-brand-modal-close aria-label="Close brands"></button>
                <section class="fm-home-modal__panel" role="dialog" aria-modal="true" aria-labelledby="brandModalTitle">
                    <div class="fm-home-modal__head">
                        <div>
                            <span>Browse</span>
                            <h2 id="brandModalTitle">{{ $brandSection['title'] ?? trans_key('storefront.fallbacks.shopByBrand') }}</h2>
                        </div>
                        <button type="button" data-brand-modal-close aria-label="Close brands">x</button>
                    </div>
                    <div class="fm-home-modal__grid">
                        @foreach($brands as $brand)
                            @php
                                $brandId = $brand['brand_id'] ?? $brand['id'] ?? null;
                                $brandName = $brand['name'] ?? trans_key('storefront.fallbacks.brand');
                                $brandImage = $brand['image'] ?? $brand['logo'] ?? $brand['image_url'] ?? null;
                                $brandRestaurantId = $brand['restaurant_id'] ?? null;
                                $brandUrl = $brandRestaurantId
                                    ? route('storefront.stores.show', ['store' => $brandRestaurantId] + $storefrontQuery)
                                    : route('storefront.search', array_merge($storefrontQuery, ['brand' => $brandId ?: $brandName]));
                            @endphp
                            <a href="{{ $brandUrl }}" class="fm-brand-item">
                                <span class="fm-brand-icon">
                                    @if($brandImage)
                                        <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($brandImage) }}" alt="{{ $brandName }}" loading="lazy" width="40" height="40">
                                    @else
                                        {{ Str::upper(Str::substr($brandName, 0, 1)) }}
                                    @endif
                                </span>
                                <span>{{ $brandName }}</span>
                            <small>Shop now</small>
                                </a>
                        @endforeach
                    </div>
                </section>
            </div>
        @endif
        @endif

        @if(!empty($brands))
            <div id="brandModal" class="fm-home-modal" hidden>
                <button type="button" class="fm-home-modal__backdrop" data-brand-modal-close aria-label="Close brands"></button>
                <section class="fm-home-modal__panel" role="dialog" aria-modal="true" aria-labelledby="brandModalTitle">
                    <div class="fm-home-modal__head">
                        <div>
                            <span>Browse</span>
                            <h2 id="brandModalTitle">{{ $brandSection['title'] ?? trans_key('storefront.fallbacks.shopByBrand') }}</h2>
                        </div>
                        <button type="button" data-brand-modal-close aria-label="Close brands">x</button>
                    </div>
                    <div class="fm-home-modal__grid">
                        @foreach($brands as $brand)
                            @php
                                $brandId = $brand['brand_id'] ?? $brand['id'] ?? null;
                                $brandName = $brand['name'] ?? trans_key('storefront.fallbacks.brand');
                                $brandImage = $brand['image'] ?? $brand['logo'] ?? $brand['image_url'] ?? null;
                                $brandRestaurantId = $brand['restaurant_id'] ?? null;
                                $brandUrl = $brandRestaurantId
                                    ? route('storefront.stores.show', ['store' => $brandRestaurantId] + $storefrontQuery)
                                    : route('storefront.search', array_merge($storefrontQuery, ['brand' => $brandId ?: $brandName]));
                            @endphp
                            <a href="{{ $brandUrl }}" class="fm-brand-item">
                                <span class="fm-brand-icon">
                                    @if($brandImage)
                                        <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($brandImage) }}" alt="{{ $brandName }}" loading="lazy" width="40" height="40">
                                    @else
                                        {{ Str::upper(Str::substr($brandName, 0, 1)) }}
                                    @endif
                                </span>
                                <span>{{ $brandName }}</span>
                            <small>Shop now</small>
                                </a>
                        @endforeach
                    </div>
                </section>
            </div>
        @endif

        {{-- FALLBACK: No sections configured --}}
        @if(!$hasContent)
            <div style="text-align:center;padding:40px 20px;color:var(--fm-text-secondary);">
                <div style="font-size:48px;margin-bottom:12px;">🛒</div>
                <h3 style="font-size:16px;font-weight:700;color:var(--fm-text);margin:0 0 4px;">Welcome to {{ $homeBrandName }}</h3>
                <p style="font-size:13px;">No sections configured yet. Add sections from the admin panel.</p>
            </div>
        @endif
        @endif
    </div>

    {{-- FLOATING SERVICE BUBBLE --}}
    <div class="fm-service-float" id="serviceFloat">
        <button type="button" class="fm-float-btn" id="serviceFloatTrigger" aria-label="Switch service">
            <span>{{ $currentServiceData['icon'] }}</span>
            @if($currentService === 'parcel')
                <span class="fm-float-badge">NEW</span>
            @endif
        </button>
        <span class="fm-float-label">{{ $currentServiceData['label'] }}</span>
    </div>

    {{-- SERVICE POPUP --}}
    <div class="fm-service-popup" id="servicePopup">
        <button type="button" class="fm-popup-backdrop" id="servicePopupBackdrop" aria-label="Close"></button>
        <div class="fm-popup-panel" role="dialog" aria-modal="true" aria-labelledby="servicePopupTitle">
            <div class="fm-popup-header">
                <h3 id="servicePopupTitle">Choose a service</h3>
                <button type="button" id="servicePopupClose" aria-label="Close">✕</button>
            </div>
            <div class="fm-popup-options">
                @foreach($serviceOptions as $key => $option)
                    @php
                        $isActive = $currentService === $key;
                        $route = $option['route'];
                        $badge = $key === 'parcel' ? 'NEW' : ($key === 'grocery' ? 'POPULAR' : '');
                    @endphp
                    <a href="{{ $route }}" class="fm-popup-option {{ $isActive ? 'is-active' : '' }}">
                        <span class="fm-option-icon" style="background:{{ $option['bg'] }};color:{{ $option['color'] }};">
                            {{ $option['icon'] }}
                        </span>
                        <strong>{{ $option['label'] }}</strong>
                        <small>{{ ucfirst($key) }}</small>
                        @if($badge)
                            <span class="fm-option-badge" style="background:{{ $key === 'parcel' ? '#F97316' : '#2daa37' }};">
                                {{ $badge }}
                            </span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</div>

{{-- TOAST CONTAINER --}}
<div id="toast-container"></div>

<script>
if (window.matchMedia('(min-width: 900px)').matches) {
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    @if($debugHomeSections)
    const homeSectionDebug = @json($homeSectionDebugPayload);
    console.groupCollapsed('[StorefrontHome] section debug');
    console.log(homeSectionDebug);
    console.table(homeSectionDebug.ordered || []);
    console.table(homeSectionDebug.rows || []);
    console.groupEnd();
    @endif

    // ==========================================
    // BANNER AUTOPLAY
    // ==========================================
    function initBannerAutoplay() {
        const carousels = document.querySelectorAll('[data-pwa-banner-carousel]');
        carousels.forEach((carousel) => {
            const slides = Array.from(carousel.querySelectorAll('.fm-banner-slide'));
            if (slides.length <= 1 || carousel.dataset.autoplayReady === 'true') return;
            carousel.dataset.autoplayReady = 'true';

            let index = 0;
            let paused = false;
            const visibleCount = () => window.matchMedia('(min-width: 769px)').matches ? 2 : 1;
            const maxIndex = () => Math.max(0, slides.length - visibleCount());
            const slideStep = () => {
                const first = slides[0];
                const second = slides[1];
                if (!first) return carousel.clientWidth;
                if (second) return Math.max(1, second.offsetLeft - first.offsetLeft);
                return Math.max(1, first.getBoundingClientRect().width + 14);
            };
            const goTo = (nextIndex) => {
                index = nextIndex > maxIndex() ? 0 : Math.max(0, nextIndex);
                carousel.scrollTo({ left: slideStep() * index, behavior: 'smooth' });
            };

            const timer = window.setInterval(() => {
                if (paused || document.hidden) return;
                goTo(index + 1);
            }, 3600);

            carousel.addEventListener('mouseenter', () => { paused = true; });
            carousel.addEventListener('mouseleave', () => { paused = false; });
            carousel.addEventListener('touchstart', () => { paused = true; }, { passive: true });
            carousel.addEventListener('touchend', () => { window.setTimeout(() => { paused = false; }, 1800); }, { passive: true });
            carousel.addEventListener('focusin', () => { paused = true; });
            carousel.addEventListener('focusout', () => { paused = false; });
            window.addEventListener('resize', () => goTo(Math.min(index, maxIndex())));
        });
    }

    initBannerAutoplay();
    // ==========================================
    // CATEGORY AND BRAND RAIL AUTOPLAY
    // ==========================================
    function initAutoRailCarousels() {
        const rails = document.querySelectorAll('[data-category-carousel], [data-brand-carousel]');
        rails.forEach((rail) => {
            if (rail.dataset.autoRailReady === 'true') return;
            const items = Array.from(rail.children).filter((item) => item instanceof HTMLElement);
            if (items.length <= 2) return;
            rail.dataset.autoRailReady = 'true';
            let paused = false;
            let direction = 1;
            const step = () => {
                const first = items[0];
                const second = items[1];
                if (!first) return 96;
                if (second) return Math.max(1, second.offsetLeft - first.offsetLeft);
                return Math.max(1, first.getBoundingClientRect().width + 12);
            };
            window.setInterval(() => {
                if (paused || document.hidden || rail.scrollWidth <= rail.clientWidth + 4) return;
                const maxLeft = rail.scrollWidth - rail.clientWidth;
                if (rail.scrollLeft >= maxLeft - 4) direction = -1;
                if (rail.scrollLeft <= 4) direction = 1;
                rail.scrollBy({ left: step() * direction, behavior: 'smooth' });
            }, rail.matches('[data-brand-carousel]') ? 3000 : 2600);
            rail.addEventListener('mouseenter', () => { paused = true; });
            rail.addEventListener('mouseleave', () => { paused = false; });
            rail.addEventListener('focusin', () => { paused = true; });
            rail.addEventListener('focusout', () => { paused = false; });
            rail.addEventListener('touchstart', () => { paused = true; }, { passive: true });
            rail.addEventListener('touchend', () => { window.setTimeout(() => { paused = false; }, 1800); }, { passive: true });
        });
    }

    initAutoRailCarousels();
    // ==========================================
    // TOAST
    // ==========================================
    function showToast(message, type = 'info', duration = 3000) {
        const container = document.getElementById('toast-container');
        if (!container) return;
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
        if (addBtn.dataset.cartPending === 'true') return;
        e.preventDefault();
        e.stopPropagation();
        addBtn.dataset.cartPending = 'true';
        addBtn.disabled = true;

        const productId = addBtn.dataset.productId;
        const variantId = addBtn.dataset.variantId || '';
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
                updateCartBadge(data.cart_count ?? data.data?.cart_count ?? 0);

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
        if (decrement) decrement.addEventListener('click', function(e) { e.preventDefault(); e.stopImmediatePropagation(); handleQuantityChange(this, -1); });
        if (increment) increment.addEventListener('click', function(e) { e.preventDefault(); e.stopImmediatePropagation(); handleQuantityChange(this, 1); });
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
                    updateCartBadge(data.cart_count ?? data.data?.cart_count ?? 0);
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
                updateCartBadge(data.cart_count ?? data.data?.cart_count ?? 0);
            }
        } catch (error) { showToast('Failed to update', 'error'); }
    }

    // ==========================================
    // FLOATING SERVICE BUBBLE
    // ==========================================
    const popup = document.getElementById('servicePopup');
    const floatTrigger = document.getElementById('serviceFloatTrigger');
    const backdrop = document.getElementById('servicePopupBackdrop');
    const closeBtn = document.getElementById('servicePopupClose');

    function openPopup() {
        if (!popup) return;
        popup.classList.add('is-visible');
        document.body.classList.add('sf-modal-open', 'sf-service-popup-open');
        document.body.style.overflow = 'hidden';
    }

    function closePopup() {
        if (!popup) return;
        popup.classList.remove('is-visible');
        document.body.classList.remove('sf-service-popup-open');
        if (!brandModal || brandModal.hasAttribute('hidden')) {
            document.body.classList.remove('sf-modal-open');
        }
        document.body.style.overflow = '';
    }

    if (floatTrigger) {
        floatTrigger.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            openPopup();
        });
    }

    if (backdrop) backdrop.addEventListener('click', closePopup);
    if (closeBtn) closeBtn.addEventListener('click', closePopup);

    const brandModal = document.getElementById('brandModal');
    const openBrandButtons = document.querySelectorAll('[data-brand-modal-open]');
    const closeBrandButtons = document.querySelectorAll('[data-brand-modal-close]');

    function openBrandModal() {
        if (!brandModal) return;
        brandModal.removeAttribute('hidden');
        document.body.classList.add('sf-modal-open', 'sf-brand-modal-open');
        document.body.style.overflow = 'hidden';
    }

    function closeBrandModal() {
        if (!brandModal) return;
        brandModal.setAttribute('hidden', '');
        document.body.classList.remove('sf-brand-modal-open');
        if (!popup || !popup.classList.contains('is-visible')) {
            document.body.classList.remove('sf-modal-open');
        }
        document.body.style.overflow = '';
    }

    openBrandButtons.forEach((button) => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            openBrandModal();
        });
    });
    closeBrandButtons.forEach((button) => button.addEventListener('click', closeBrandModal));

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closePopup();
            closeBrandModal();
        }
    });

    // ==========================================
    // BIND EXISTING STEPPERS
    // ==========================================
    document.querySelectorAll('[data-cart-stepper]').forEach((stepper) => {
        bindStepperEvents(stepper.parentElement || stepper);
    });

});

}</script>
</div>
@php
    // Restore PWA V2 helpers after desktop branch variables have rendered.
    $sectionType = fn ($section) => (string) (data_get($section, 'type') ?: data_get($section, 'section_type') ?: '');
    $sectionItemsOf = fn ($section) => collect(data_get($section, 'items', []))->filter()->values();
    $bannerPlacement = fn ($item) => filled(data_get($item, 'banner_placement')) ? (string) data_get($item, 'banner_placement') : 'home_top';
    $itemImage = function ($item) use ($mediaUrl) {
        return $mediaUrl(data_get($item, 'animation_url') ?: data_get($item, 'lottie_url') ?: data_get($item, 'json_url') ?: data_get($item, 'media_url') ?: data_get($item, 'asset_url') ?: data_get($item, 'webp_url') ?: data_get($item, 'hero_image') ?: data_get($item, 'image_url') ?: data_get($item, 'image') ?: data_get($item, 'banner_image') ?: data_get($item, 'brand_image') ?: data_get($item, 'logo_image') ?: data_get($item, 'logo') ?: data_get($item, 'icon') ?: data_get($item, 'photo'));
    };
    $bannerMedia = function ($banner) use ($itemImage) {
        return $itemImage($banner);
    };
    $sectionStyleAttr = function ($section) use ($mediaUrl) {
        $style = data_get($section, 'style', []);
        $bgColor = data_get($style, 'background_color');
        $opacity = data_get($style, 'background_opacity', 0.88);
        $bgImage = $mediaUrl(data_get($style, 'background_image_url') ?: data_get($style, 'background_image'));
        $css = [];
        if (filled($bgColor) && strtolower((string) $bgColor) !== '#ffffff') {
            $css[] = '--pwa-section-bg: '.$bgColor;
        }
        if (filled($bgImage)) {
            $css[] = "--pwa-section-bg-image: url('".str_replace("'", "\\'", $bgImage)."')";
            $css[] = '--pwa-section-bg-opacity: '.max(0, min(1, (float) $opacity));
        }

        return implode('; ', $css);
    };
    $cardStyleAttr = function ($item) use ($mediaUrl) {
        $bgColor = data_get($item, 'card_background_color');
        $bgImage = $mediaUrl(data_get($item, 'card_background_image_url') ?: data_get($item, 'card_background_image'));
        $textColor = data_get($item, 'card_text_color');
        $css = [];
        if (filled($bgColor)) {
            $css[] = '--pwa-cat-card-bg: '.$bgColor;
        }
        if (filled($bgImage)) {
            $css[] = "--pwa-cat-card-bg-image: url('".str_replace("'", "\\'", $bgImage)."')";
        }
        if (filled($textColor)) {
            $css[] = '--pwa-cat-card-text: '.$textColor;
        }

        return implode('; ', $css);
    };
    $cardToneStyleAttr = function ($item) {
        $bgColor = data_get($item, 'card_background_color');
        $textColor = data_get($item, 'card_text_color');
        $css = [];
        if (filled($bgColor)) {
            $css[] = '--pwa-cat-card-bg: '.$bgColor;
        }
        if (filled($textColor)) {
            $css[] = '--pwa-cat-card-text: '.$textColor;
        }

        return implode('; ', $css);
    };
    $subcategoryShelfStyleAttr = function ($item) use ($mediaUrl) {
        $bgColor = data_get($item, 'card_background_color') ?: data_get($item, 'background_color');
        $opacity = data_get($item, 'background_opacity', data_get($item, 'card_background_opacity', 0.88));
        $bgImage = $mediaUrl(
            data_get($item, 'card_background_image_url')
            ?: data_get($item, 'card_background_image')
            ?: data_get($item, 'background_image_url')
            ?: data_get($item, 'background_image')
        );
        $css = [];
        if (filled($bgColor) && strtolower((string) $bgColor) !== '#ffffff') {
            $css[] = '--pwa-section-bg: '.$bgColor;
        }
        if (filled($bgImage)) {
            $css[] = "--pwa-section-bg-image: url('".str_replace("'", "\\'", $bgImage)."')";
            $css[] = '--pwa-section-bg-opacity: '.max(0, min(1, (float) $opacity));
        }

        return implode('; ', $css);
    };
    $itemIsLottie = function ($item) use ($itemImage) {
        $media = (string) $itemImage($item);
        $path = parse_url($media, PHP_URL_PATH) ?: $media;
        $mediaType = Str::lower((string) (data_get($item, 'media_type') ?: data_get($item, 'type') ?: data_get($item, 'format')));
        return in_array($mediaType, ['lottie', 'animation', 'json'], true)
            || Str::endsWith(Str::lower($path), '.json');
    };
    $bannerIsLottie = fn ($banner) => $itemIsLottie($banner);
    $renderPwaMedia = function ($item, string $alt = '') use ($itemImage, $itemIsLottie) {
        $media = $itemImage($item);
        if (! filled($media)) {
            return '';
        }
        $src = e($media);
        $label = e($alt);
        if ($itemIsLottie($item)) {
            return '<lottie-player src="'.$src.'" background="transparent" speed="1" loop autoplay></lottie-player>';
        }
        return '<img src="'.$src.'" alt="'.$label.'" loading="lazy">';
    };
    $bannerOpacity = function ($banner) {
        $value = data_get($banner, 'banner_opacity', data_get($banner, 'opacity', data_get($banner, 'image_opacity', 100)));
        $number = is_numeric($value) ? (float) $value : 100;
        return max(0, min(1, $number > 1 ? $number / 100 : $number));
    };
    $bannerImageOnly = function ($banner) {
        $mode = Str::lower((string) (data_get($banner, 'layout_mode') ?: data_get($banner, 'display_mode') ?: data_get($banner, 'template') ?: ''));
        $title = trim((string) (data_get($banner, 'title') ?: data_get($banner, 'name') ?: ''));
        $description = trim((string) (data_get($banner, 'description') ?: data_get($banner, 'subtitle') ?: ''));
        return in_array($mode, ['full_image', 'image_only', 'poster'], true) || ($title === '' && $description === '');
    };
    $looksLikeProduct = fn ($item) => data_get($item, 'price') !== null || data_get($item, 'discounted_price') !== null || data_get($item, 'menu_item_id') !== null || data_get($item, 'master_menu_item_id') !== null;
    $looksLikeBrand = fn ($item) => data_get($item, 'brand_id') !== null || data_get($item, 'brand_name') !== null || data_get($item, 'brand_image') !== null;
    $looksLikeStore = fn ($item) => ! $looksLikeProduct($item) && ! $looksLikeBrand($item) && (data_get($item, 'restaurant_id') !== null || data_get($item, 'logo_image') !== null || data_get($item, 'delivery_time') !== null || data_get($item, 'is_open') !== null || data_get($item, 'rating') !== null);
@endphp<div class="sf-v2-pwa-copy" data-v2-pwa-copy>
<div class="sf-pwa-v2" style="--pwa-v2-accent: {{ $activeColor }};">
    <section class="sf-pwa-v2__header" aria-label="App home header">
        @if($promoBanner && $bannerMedia($promoBanner))
            <div class="sf-pwa-v2__header-bg" style="--banner-opacity: {{ $bannerOpacity($promoBanner) }};" aria-hidden="true">{!! $renderPwaMedia($promoBanner) !!}</div>
        @endif
        <div class="sf-pwa-v2__header-inner">
            <div class="sf-pwa-v2__top">
                <a class="sf-pwa-v2__brand" href="{{ route('storefront.home', $storefrontQuery) }}" aria-label="{{ trans_key('storefront.homeAria', ['brand' => $brandName ?? config('app.name', 'Hyperdash')]) }}">
                    @if(!empty($brandLogo))
                        <img src="{{ $brandLogo }}" alt="{{ $brandName ?? config('app.name', 'Hyperdash') }}">
                    @else
                        <span>{{ $brandName ?? config('app.name', 'Hyperdash') }}</span>
                    @endif
                </a>
                <span class="sf-pwa-v2__pin" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 21s7-5.1 7-11a7 7 0 1 0-14 0c0 5.9 7 11 7 11Z" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="10" r="2.4" stroke="currentColor" stroke-width="2"/></svg></span>
                <button type="button" class="sf-pwa-v2__location" id="pwaV2LocationTrigger" data-location-open aria-label="{{ trans_key('storefront.changeDeliveryLocation') }}">
                    <strong><span>{{ $locationTitle }}</span><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></strong>
                    <span id="pwaV2CurrentLocationDisplay">{{ $locationLabel }}</span>
                </button>
                <div class="sf-pwa-v2__actions">
                    @auth
                        <a class="sf-pwa-v2__icon" href="{{ route('storefront.profile') }}" aria-label="{{ trans_key('navigation.profile') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M20 21a8 8 0 0 0-16 0" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="8" r="4" stroke="currentColor" stroke-width="2"/></svg></a>
                    @else
                        <a class="sf-pwa-v2__icon" href="{{ route('login') }}" aria-label="{{ trans_key('storefront.signIn') }}"><svg viewBox="0 0 24 24" fill="none"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" stroke="currentColor" stroke-width="2"/><path d="m10 17 5-5-5-5M15 12H3" stroke="currentColor" stroke-width="2"/></svg></a>
                    @endauth
                    <a class="sf-pwa-v2__icon" href="{{ route('storefront.notifications') }}" aria-label="Notifications"><svg viewBox="0 0 24 24" fill="none"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" stroke="currentColor" stroke-width="2"/><path d="M10 21h4" stroke="currentColor" stroke-width="2"/></svg></a>
                    <a class="sf-pwa-v2__icon" href="{{ route('storefront.cart') }}" aria-label="{{ trans_key('storefront.cart') }}"><svg viewBox="0 0 24 24" fill="none"><circle cx="8" cy="21" r="1" stroke="currentColor" stroke-width="2"/><circle cx="19" cy="21" r="1" stroke="currentColor" stroke-width="2"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h8.7a2 2 0 0 0 2-1.58L21 7H5.12" stroke="currentColor" stroke-width="2"/></svg><span class="sf-pwa-v2__badge" data-storefront-cart-badge @if(($cartCount ?? 0) <= 0) hidden @endif>{{ $cartCount ?? 0 }}</span></a>
                </div>
            </div>
            <div class="sf-pwa-v2__search">
                <form action="{{ route('storefront.search', $storefrontQuery) }}" method="GET" role="search" autocomplete="off" data-storefront-live-search>
                    @foreach($storefrontQuery as $queryKey => $queryValue)
                        @if($queryKey !== 'q')<input type="hidden" name="{{ $queryKey }}" value="{{ $queryValue }}">@endif
                    @endforeach
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="8" stroke="currentColor" stroke-width="2"/><path d="m21 21-4.3-4.3" stroke="currentColor" stroke-width="2"/></svg>
                    <input name="q" type="search" value="{{ request('q') }}" placeholder="{{ $searchHint }}" aria-label="{{ trans_key('common.search') }}" data-storefront-search-input>
                    <button type="submit" aria-label="{{ trans_key('common.search') }}"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 14 0M13 6l6 6-6 6" stroke="currentColor" stroke-width="2"/></svg></button>
                    <div class="fm-search-suggestions" data-storefront-search-suggestions hidden aria-label="{{ trans_key('storefront.searchSuggestions') }}"></div>
                </form>
            </div>
            <nav class="sf-pwa-v2__services" aria-label="Services">
                @foreach($servicesForHeader as $serviceTab)
                    @php
                        $serviceKey = $serviceTab['key'];
                        $isActive = $serviceKey === $currentService;
                        $serviceQuery = array_filter(['zone' => $selectedZone?->slug, 'service' => $serviceKey]);
                    @endphp
                    <a href="{{ route('storefront.services.show', ['service' => $serviceKey] + $serviceQuery) }}" class="sf-pwa-v2__service {{ $isActive ? 'is-active' : '' }}" style="--service-color: {{ $serviceTab['color'] }};">
                        @if($serviceTab['image'])
                            <img src="{{ $serviceTab['image'] }}" alt="">
                        @else
                            <span class="sf-pwa-v2__service-fallback">{{ Str::upper(Str::substr($serviceTab['name'], 0, 1)) }}</span>
                        @endif
                        <span>{{ $serviceTab['name'] }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </section>

    <div class="sf-pwa-v2__services-sticky" data-pwa-v2-sticky-services aria-hidden="true">
        <div class="sf-pwa-v2__services-sticky-inner">
            <div class="sf-pwa-v2__search">
                <form action="{{ route('storefront.search', $storefrontQuery) }}" method="GET" role="search" autocomplete="off" data-storefront-live-search>
                    @foreach($storefrontQuery as $queryKey => $queryValue)
                        @continue($queryKey === 'q')
                        <input type="hidden" name="{{ $queryKey }}" value="{{ $queryValue }}">
                    @endforeach
                    <svg viewBox="0 0 24 24" fill="none"><path d="m21 21-4.2-4.2M10.8 18a7.2 7.2 0 1 1 0-14.4 7.2 7.2 0 0 1 0 14.4Z" stroke="currentColor" stroke-width="2"/></svg>
                    <input name="q" type="search" value="{{ request('q') }}" placeholder="{{ $searchHint }}" aria-label="{{ trans_key('common.search') }}" data-storefront-search-input tabindex="-1">
                    <button type="submit" aria-label="{{ trans_key('common.search') }}" tabindex="-1"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 14 0M13 6l6 6-6 6" stroke="currentColor" stroke-width="2"/></svg></button>
                    <div class="fm-search-suggestions" data-storefront-search-suggestions hidden aria-label="{{ trans_key('storefront.searchSuggestions') }}"></div>
                </form>
            </div>
            <nav class="sf-pwa-v2__services" aria-label="Services">
                @foreach($servicesForHeader as $serviceTab)
                    @php
                        $serviceKey = $serviceTab['key'];
                        $isActive = $serviceKey === $currentService;
                        $serviceQuery = array_filter(['zone' => $selectedZone?->slug, 'service' => $serviceKey]);
                    @endphp
                    <a href="{{ route('storefront.services.show', ['service' => $serviceKey] + $serviceQuery) }}" class="sf-pwa-v2__service {{ $isActive ? 'is-active' : '' }}" style="--service-color: {{ $serviceTab['color'] }};" tabindex="-1">
                        @if($serviceTab['image'])
                            <img src="{{ $serviceTab['image'] }}" alt="">
                        @else
                            <span class="sf-pwa-v2__service-fallback">{{ Str::upper(Str::substr($serviceTab['name'], 0, 1)) }}</span>
                        @endif
                        <span>{{ $serviceTab['name'] }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </div>

    <div class="sf-pwa-v2__content">
        @if($showLocationState)
            @include('storefront.partials.location-state', ['locationState' => $homeLocationState])
        @else
        @if($promoBanner || $promoCategoryCards->isNotEmpty())
            @php
                $promoImage = $promoBanner ? $bannerMedia($promoBanner) : null;
                $promoTitle = trim((string) (data_get($promoBanner, 'title') ?: data_get($promoBanner, 'name') ?: ''));
                $promoSubtitle = trim((string) (data_get($promoBanner, 'description') ?: data_get($promoBanner, 'subtitle') ?: ''));
                $showPromoCopy = ! $promoImage && ($promoTitle || $promoSubtitle);
            @endphp
            <section class="sf-pwa-v2__promo-blend {{ $promoCategoryCards->isEmpty() ? 'sf-pwa-v2__promo-blend--empty' : '' }}" aria-label="Promotions">
                @if($promoImage)
                    <a class="sf-pwa-v2__promo-bg" href="{{ $bannerUrl($promoBanner) }}" style="--banner-opacity: {{ $bannerOpacity($promoBanner) }};" aria-label="{{ $promoTitle ?: 'Promotion' }}">{!! $renderPwaMedia($promoBanner, $promoTitle) !!}</a>
                @endif
                @if($showPromoCopy)
                    <div class="sf-pwa-v2__promo-copy">
                        <h1>{{ $promoTitle }}</h1>
                        @if($promoSubtitle)<p>{{ $promoSubtitle }}</p>@endif
                    </div>
                @endif
                @if($promoCategoryCards->isNotEmpty())
                    @php $renderedCategories = true; @endphp
                    <div class="sf-pwa-v2__promo-card-grid">
                        @foreach($promoCategoryCards->take(6) as $card)
                            @php
                                $cardName = data_get($card, 'title', data_get($card, 'name', data_get($card, 'brand_name', 'Category')));
                                $cardImage = $itemImage($card);
                            @endphp
                            <a class="sf-pwa-v2__promo-tile" href="{{ $promoHref($card) }}">
                                <span class="sf-pwa-v2__promo-tile-media">@if($cardImage){!! $renderPwaMedia($card, $cardName) !!}@else{{ Str::upper(Str::substr($cardName, 0, 1)) }}@endif</span>
                                <strong>{{ $cardName }}</strong>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        @if($carouselBanners->isNotEmpty())
            <section class="sf-pwa-v2__section" data-pwa-v2-carousel>
                <div class="sf-pwa-v2__banner-rail">
                    @foreach($carouselBanners as $banner)
                        @php $imageOnly = $bannerImageOnly($banner); @endphp
                        <a class="sf-pwa-v2__banner" data-image-only="{{ $imageOnly ? 'true' : 'false' }}" href="{{ $bannerUrl($banner) }}">
                            @if($bannerMedia($banner)){!! $renderPwaMedia($banner, data_get($banner, 'title', 'Offer')) !!}@endif
                            @if(!$imageOnly && data_get($banner, 'title'))<strong>{{ data_get($banner, 'title') }}</strong>@endif
                        </a>
                    @endforeach
                </div>
                @if($carouselBanners->count() > 1)<div class="sf-pwa-v2__dots">@foreach($carouselBanners as $i => $banner)<button type="button" class="sf-pwa-v2__dot {{ $i === 0 ? 'is-active' : '' }}" aria-label="Go to banner {{ $i + 1 }}"></button>@endforeach</div>@endif
            </section>
        @endif

        @if($categoryItems->isNotEmpty())
            @php $categorySectionStyle = $sectionStyleAttr($categorySection); @endphp
            <section class="sf-pwa-v2__section{{ $categorySectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($categorySectionStyle) style="{{ $categorySectionStyle }}" @endif>
                <div class="sf-pwa-v2__section-head"><div><h2>{{ $isFoodService ? data_get($categorySection, 'title', 'Explore Cuisines') : 'Top Categories' }}</h2>@if(data_get($categorySection, 'subtitle'))<p>{{ data_get($categorySection, 'subtitle') }}</p>@endif</div><a href="{{ route('storefront.search', $storefrontQuery) }}">See All</a></div>
                <div class="sf-pwa-v2__category-grid">
                    @foreach($categoryItems->take(8) as $category)
                        @php $catName = data_get($category, 'name', data_get($category, 'title', 'Category')); $catImage = $itemImage($category); $catStyle = $cardStyleAttr($category); @endphp
                        <a class="sf-pwa-v2__category-card" href="{{ $categoryHref($category) }}" @if($catStyle) style="{{ $catStyle }}" @endif><span class="sf-pwa-v2__category-media">@if($catImage)<img src="{{ $catImage }}" alt="{{ $catName }}">@else{{ Str::upper(Str::substr($catName, 0, 1)) }}@endif</span><strong>{{ $catName }}</strong></a>
                    @endforeach
                </div>
            </section>
        @endif
        @if($subcategoryChipGroups->isNotEmpty())
            @php $subcategoryChipItems = $subcategoryChipGroups->flatMap(fn ($items) => $items)->values(); $subcategorySectionStyle = $sectionStyleAttr($sections->first(fn ($section) => in_array($sectionType($section), $subcategoryProductTypes, true))); @endphp
            <section class="sf-pwa-v2__section{{ $subcategorySectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($subcategorySectionStyle) style="{{ $subcategorySectionStyle }}" @endif>
                <div class="sf-pwa-v2__section-head"><div><h2>Shop By Subcategory</h2></div></div>
                <div class="sf-pwa-v2__subcategory-chip-rail sf-pwa-v2__subcategory-chip-rail--single">
                    @foreach($subcategoryChipItems as $subcategory)
                        @php
                            $subName = data_get($subcategory, 'title', data_get($subcategory, 'name', 'Products'));
                            $subImage = $itemImage($subcategory);
                            $subStyle = $cardToneStyleAttr($subcategory);
                        @endphp
                        <a class="sf-pwa-v2__subcategory-chip" href="{{ route('storefront.search', array_merge($storefrontQuery, ['q' => $subName])) }}" @if($subStyle) style="{{ $subStyle }}" @endif>
                            @if($subImage)<img src="{{ $subImage }}" alt="">@else<b>{{ Str::upper(Str::substr($subName, 0, 1)) }}</b>@endif
                            <span>{{ $subName }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        @foreach($sections as $section)
            @php
                $type = $sectionType($section);
                $sectionItems = $sectionItemsOf($section);
                $placement = $bannerPlacement($section);
                if (in_array($type, $categoryTypes, true) || in_array($type, $promoCategoryGridTypes, true)) { continue; }
                if (in_array($type, $bannerTypes, true) && in_array($placement, ['home_top', 'promo_area', 'banner_carousel'], true)) { continue; }
                if ($sectionItems->isEmpty() && ! in_array($type, $homePromoTypes, true)) { continue; }
                $title = data_get($section, 'title') ?: 'Recommended for you';
                $subtitle = data_get($section, 'subtitle');
                $sectionStyle = $sectionStyleAttr($section);
            @endphp

            @if(in_array($type, $bannerTypes, true))
                <section class="sf-pwa-v2__section{{ $sectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($sectionStyle) style="{{ $sectionStyle }}" @endif data-pwa-v2-carousel>
                    @unless(data_get($section, 'hide_header'))<div class="sf-pwa-v2__section-head"><div><h2>{{ $title }}</h2>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div></div>@endunless
                    <div class="sf-pwa-v2__banner-rail">
                        @foreach($sectionItems as $banner)
                            @php $imageOnly = $bannerImageOnly($banner); @endphp
                            <a class="sf-pwa-v2__banner {{ $type === 'hero_banner' ? 'sf-pwa-v2__banner--hero' : '' }}" data-image-only="{{ $imageOnly ? 'true' : 'false' }}" href="{{ $bannerUrl($banner) }}">
                                @if($bannerMedia($banner)){!! $renderPwaMedia($banner, data_get($banner, 'title', 'Offer')) !!}@endif
                                @if(!$imageOnly && data_get($banner, 'title'))<strong>{{ data_get($banner, 'title') }}</strong>@endif
                            </a>
                        @endforeach
                    </div>
                    @if($sectionItems->count() > 1)<div class="sf-pwa-v2__dots">@foreach($sectionItems as $i => $banner)<button type="button" class="sf-pwa-v2__dot {{ $i === 0 ? 'is-active' : '' }}" aria-label="Go to banner {{ $i + 1 }}"></button>@endforeach</div>@endif
                </section>
            @elseif(in_array($type, $subcategoryProductTypes, true))
                <section class="sf-pwa-v2__section{{ $sectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($sectionStyle) style="{{ $sectionStyle }}" @endif>
                    @foreach($sectionItems as $subcategory)
                        @php $products = collect(data_get($subcategory, 'products', []))->filter()->values(); $subBanners = collect(data_get($subcategory, 'banners', []))->filter()->values(); $subTitle = data_get($subcategory, 'title', data_get($subcategory, 'name', 'Products')); $subcategoryShelfStyle = $subcategoryShelfStyleAttr($subcategory); @endphp
                        @if($products->isNotEmpty())
                            <div class="sf-pwa-v2__section sf-pwa-v2__section--nested{{ $subcategoryShelfStyle ? ' sf-pwa-v2__subcategory-shelf-art' : '' }}" @if($subcategoryShelfStyle) style="{{ $subcategoryShelfStyle }}" @endif>
                                @if($subBanners->isNotEmpty())
                                    <div data-pwa-v2-carousel>
                                        <div class="sf-pwa-v2__banner-rail">
                                            @foreach($subBanners as $banner)
                                                @php $imageOnly = $bannerImageOnly($banner); @endphp
                                                <a class="sf-pwa-v2__banner" data-image-only="{{ $imageOnly ? 'true' : 'false' }}" href="{{ $bannerUrl($banner) }}">@if($bannerMedia($banner)){!! $renderPwaMedia($banner, data_get($banner, 'title', 'Offer')) !!}@endif @if(!$imageOnly && data_get($banner, 'title'))<strong>{{ data_get($banner, 'title') }}</strong>@endif</a>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                                <div class="sf-pwa-v2__section-head"><div><h2>{{ $subTitle }}</h2>@if(data_get($subcategory, 'subtitle'))<p>{{ data_get($subcategory, 'subtitle') }}</p>@endif</div><a href="{{ route('storefront.search', array_merge($storefrontQuery, ['q' => $subTitle])) }}">See All</a></div>
                                <div class="sf-pwa-v2__rail">
                                    @foreach($products->take($isFoodService ? 5 : 10) as $product)
                                        @include('storefront.partials.product-card', ['product' => $product, 'storefrontQuery' => $storefrontQuery, 'cartLookup' => $cartLookup ?? []])
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </section>
            @elseif(in_array($type, $homePromoTypes, true))
                @php
                    $promos = $sectionItems->filter(fn ($item) => filled($itemImage($item)) || collect(data_get($item, 'products', []))->isNotEmpty())->values();
                    $background = $promos->first() ?: (filled($itemImage($section)) ? $section : null);
                @endphp
                @if($promos->isNotEmpty() || $background)
                    <section class="sf-pwa-v2__section{{ $sectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($sectionStyle) style="{{ $sectionStyle }}" @endif>
                        <div class="sf-pwa-v2__section-head"><div><h2>{{ $title ?: 'Promos For You' }}</h2>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div></div>
                        <div class="sf-pwa-v2__home-promo">
                            @if($background && $itemImage($background))<a class="sf-pwa-v2__home-promo-bg" href="{{ $promoHref($background) }}">{!! $renderPwaMedia($background, data_get($background, 'title', 'Promo')) !!}</a>@endif
                            @if($promos->isNotEmpty())
                                <div class="sf-pwa-v2__home-promo-tiles">
                                    @foreach($promos as $promo)
                                        @php $promoName = data_get($promo, 'title', data_get($promo, 'name', 'Promo')); $promoImage = $itemImage($promo); @endphp
                                        <a class="sf-pwa-v2__home-promo-tile" href="{{ $promoHref($promo) }}">@if($promoImage){!! $renderPwaMedia($promo, $promoName) !!}@endif<strong>{{ $promoName }}</strong></a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </section>
                @endif
            @elseif(in_array($type, $productTypes, true) || $sectionItems->contains(fn ($item) => $looksLikeProduct($item)))
                @php $renderedProducts = true; @endphp
                <section class="sf-pwa-v2__section{{ $sectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($sectionStyle) style="{{ $sectionStyle }}" @endif>
                    <div class="sf-pwa-v2__section-head"><div><h2>{{ $title }}</h2>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div><a href="{{ route('storefront.search', $storefrontQuery) }}">View all</a></div>
                    <div class="sf-pwa-v2__rail">
                        @foreach($sectionItems->take(12) as $product)
                            @include('storefront.partials.product-card', ['product' => $product, 'storefrontQuery' => $storefrontQuery, 'cartLookup' => $cartLookup ?? []])
                        @endforeach
                    </div>
                </section>
            @elseif(in_array($type, $storeTypes, true) || $sectionItems->contains(fn ($item) => $looksLikeStore($item)))
                @php
                    $useCompactFoodRestaurants = $isFoodService;
                    if (! $useCompactFoodRestaurants) {
                        $renderedStores = true;
                    }
                @endphp
                <section class="sf-pwa-v2__section{{ $sectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($sectionStyle) style="{{ $sectionStyle }}" @endif>
                    <div class="sf-pwa-v2__section-head"><div><h2>{{ $title }}</h2>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div><a href="{{ route('storefront.stores.index', $storefrontQuery) }}">View all</a></div>
                    @if($useCompactFoodRestaurants)
                        <div class="fm-restaurant-grid fm-home-food-restaurant-row sf-pwa-v2__food-restaurants">
                            @foreach($sectionItems->take(6) as $item)
                                @php
                                    $restaurantId = data_get($item, 'id', data_get($item, 'restaurant_id'));
                                    $restaurantName = data_get($item, 'name', trans_key('storefront.fallbacks.restaurant'));
                                    $restaurantImage = data_get($item, 'banner_image') ?: data_get($item, 'cover_image') ?: data_get($item, 'image') ?: data_get($item, 'logo_image') ?: data_get($item, 'logo');
                                    $restaurantLogo = data_get($item, 'logo_image') ?: data_get($item, 'logo');
                                    $restaurantCuisine = data_get($item, 'cuisine_text') ?: data_get($item, 'cuisine') ?: collect((array) data_get($item, 'cuisine_names', data_get($item, 'meta.cuisines', [])))->filter()->take(3)->join(', ') ?: trans_key('storefront.fallbacks.variousCuisines');
                                    $restaurantRating = (float) (data_get($item, 'rating') ?: data_get($item, 'reviews_avg_rating') ?: 0);
                                    $restaurantReviews = (int) (data_get($item, 'total_ratings') ?: data_get($item, 'reviews_count') ?: 0);
                                    $restaurantEta = data_get($item, 'eta_minutes') ?: data_get($item, 'delivery_time') ?: data_get($item, 'meta.eta_label') ?: 30;
                                    $restaurantEtaLabel = is_numeric($restaurantEta) ? ((int) $restaurantEta).' min' : (string) $restaurantEta;
                                    $restaurantIsVeg = (bool) data_get($item, 'is_pure_veg', false);
                                    $restaurantIsOpen = (bool) data_get($item, 'is_open_now', data_get($item, 'is_open', true));
                                    $restaurantSlug = data_get($item, 'slug');
                                @endphp
                                @if($restaurantId || $restaurantSlug)
                                    <a href="{{ route('storefront.stores.show', ['store' => $restaurantSlug ?: $restaurantId] + $storefrontQuery) }}" class="fm-restaurant-card">
                                        <div class="fm-restaurant-image">
                                            @if($restaurantImage)
                                                <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($restaurantImage) }}" alt="{{ $restaurantName }}" loading="lazy" width="280" height="160">
                                            @else
                                                <div class="sf-pwa-v2__restaurant-fallback">{{ Str::upper(Str::substr($restaurantName, 0, 1)) }}</div>
                                            @endif
                                            @if($restaurantIsVeg)
                                                <span class="fm-veg-badge" style="position:absolute;top:6px;left:6px;background:rgba(0,0,0,0.6);color:white;font-size:8px;font-weight:700;padding:1px 6px;border-radius:var(--fm-radius-sm);">Pure Veg</span>
                                            @endif
                                            @if($restaurantLogo)
                                                <span class="fm-restaurant-logo"><img src="{{ \App\Support\StorefrontPresenter::mediaUrl($restaurantLogo) }}" alt=""></span>
                                            @endif
                                            @if(! $restaurantIsOpen)
                                                <span class="fm-restaurant-pill fm-restaurant-pill--closed">Closed</span>
                                            @endif
                                            @if($restaurantRating > 0)
                                                <span class="fm-restaurant-pill fm-restaurant-pill--rating">* {{ number_format($restaurantRating, 1) }}</span>
                                            @endif
                                            <span class="fm-restaurant-pill fm-restaurant-pill--eta">{{ $restaurantEtaLabel }}</span>
                                        </div>
                                        <div class="fm-restaurant-info">
                                            <span class="fm-restaurant-name">{{ $restaurantName }}</span>
                                            <span class="fm-restaurant-cuisine">{{ $restaurantCuisine }}</span>
                                            <div class="fm-restaurant-meta">
                                                @if($restaurantRating > 0)
                                                    <span class="fm-rating">
                                                        <svg viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                                                        {{ number_format($restaurantRating, 1) }}
                                                    </span>
                                                    <span class="fm-dot">.</span>
                                                @endif
                                                <span>{{ $restaurantReviews }} reviews</span>
                                            </div>
                                        </div>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    @else
                        <div class="sf-pwa-v2__stores">
                            @foreach($sectionItems->take(4) as $store)
                                @include('storefront.partials.store-card', ['store' => $store])
                            @endforeach
                        </div>
                    @endif
                </section>
            @elseif(in_array($type, $offerTypes, true) || $sectionItems->contains(fn ($item) => data_get($item, 'code') !== null))
                <section class="sf-pwa-v2__section{{ $sectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($sectionStyle) style="{{ $sectionStyle }}" @endif>
                    <div class="sf-pwa-v2__section-head"><div><h2>{{ $title }}</h2>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div><a href="{{ route('storefront.offers', $storefrontQuery) }}">View all</a></div>
                    <div class="sf-pwa-v2__grid">
                        @foreach($sectionItems->take(6) as $offer)
                            <article class="sf-offer-card"><strong>{{ data_get($offer, 'title', data_get($offer, 'code', 'Offer')) }}</strong><p>{{ data_get($offer, 'description', data_get($offer, 'subtitle', '')) }}</p>@if(data_get($offer, 'code'))<span>Code: {{ data_get($offer, 'code') }}</span>@endif</article>
                        @endforeach
                    </div>
                </section>
            @elseif(in_array($type, $brandTypes, true) || $sectionItems->contains(fn ($item) => $looksLikeBrand($item)))
                <section class="sf-pwa-v2__section{{ $sectionStyle ? ' sf-pwa-v2__section--art' : '' }}" @if($sectionStyle) style="{{ $sectionStyle }}" @endif>
                    <div class="sf-pwa-v2__section-head"><div><h2>{{ $title }}</h2>@if($subtitle)<p>{{ $subtitle }}</p>@endif</div><a href="{{ route('storefront.search', $storefrontQuery) }}">View all</a></div>
                    <div class="sf-pwa-v2__brand-rail" data-pwa-v2-brand-carousel>
                        @foreach($sectionItems->take(8) as $brand)
                            @php $brandName = data_get($brand, 'name', data_get($brand, 'brand_name', 'Brand')); $brandImage = $itemImage($brand); @endphp
                            <a class="sf-pwa-v2__category-card sf-pwa-v2__category-card--brand" href="{{ route('storefront.search', array_merge($storefrontQuery, ['q' => $brandName])) }}"><span class="sf-pwa-v2__category-media">@if($brandImage)<img src="{{ $brandImage }}" alt="{{ $brandName }}">@else{{ Str::upper(Str::substr($brandName, 0, 1)) }}@endif</span><strong>{{ $brandName }}</strong></a>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        @if(!$renderedStores && $storeItems->isNotEmpty())
            <section class="sf-pwa-v2__section">
                <div class="sf-pwa-v2__section-head"><div><h2>{{ $isFoodService ? 'Restaurants near you' : 'Stores near you' }}</h2><p>{{ $isFoodService ? 'Fresh meals from nearby kitchens' : 'Daily essentials from nearby stores' }}</p></div><a href="{{ route('storefront.stores.index', $storefrontQuery) }}">View all</a></div>
                <div class="sf-pwa-v2__stores">
                    @foreach($storeItems->take($isFoodService ? 6 : 4) as $store)
                        @include('storefront.partials.store-card', ['store' => $store])
                    @endforeach
                </div>
            </section>
        @endif

        @if(!$renderedProducts && $productItems->isNotEmpty())
            <section class="sf-pwa-v2__section">
                <div class="sf-pwa-v2__section-head"><div><h2>{{ $isFoodService ? 'Popular dishes' : 'Popular products' }}</h2><p>{{ $isFoodService ? 'Top picks around you' : 'Picked for quick checkout' }}</p></div><a href="{{ route('storefront.search', $storefrontQuery) }}">View all</a></div>
                <div class="sf-pwa-v2__rail">
                    @foreach($productItems->take(12) as $product)
                        @include('storefront.partials.product-card', ['product' => $product, 'storefrontQuery' => $storefrontQuery, 'cartLookup' => $cartLookup ?? []])
                    @endforeach
                </div>
            </section>
        @endif

        @if($storeItems->isEmpty() && $productItems->isEmpty() && $categoryItems->isEmpty() && $sections->isEmpty())
            <div class="sf-pwa-v2__empty">
                <strong>{{ data_get($frontendExperience ?? [], 'empty_home_title', 'No items available here yet') }}</strong>
                <p>{{ data_get($frontendExperience ?? [], 'empty_home_subtitle', 'Try another delivery location or browse all available products.') }}</p>
            </div>
        @endif
        @endif
    </div>
</div>
</div>@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const warmPwaV2BannerMedia = () => {
        const selector = [
            '.sf-pwa-v2__header-bg img',
            '.sf-pwa-v2__promo-bg img',
            '.sf-pwa-v2__promo-tile-media img',
            '.sf-pwa-v2__banner img',
            '.sf-pwa-v2__home-promo-bg img',
            '.sf-pwa-v2__home-promo-tile img'
        ].join(',');
        const seen = new Set();
        document.querySelectorAll(selector).forEach((image) => {
            const src = image.currentSrc || image.getAttribute('src') || image.src;
            if (!src || seen.has(src)) return;
            seen.add(src);
            image.loading = 'eager';
            image.decoding = 'async';
            const cached = new Image();
            cached.decoding = 'async';
            cached.src = src;
        });
    };
    warmPwaV2BannerMedia();

    document.querySelectorAll('[data-pwa-v2-carousel]').forEach(function (carousel) {
        const track = carousel.querySelector('.sf-pwa-v2__banner-rail');
        const slides = Array.from(carousel.querySelectorAll('.sf-pwa-v2__banner'));
        const dots = Array.from(carousel.querySelectorAll('.sf-pwa-v2__dot'));
        if (!track || slides.length <= 1) return;
        let index = 0;
        let paused = false;
        const step = () => slides[1] ? Math.max(1, slides[1].offsetLeft - slides[0].offsetLeft) : Math.max(1, slides[0].getBoundingClientRect().width + 12);
        const maxIndex = () => Math.max(0, slides.length - (window.matchMedia('(min-width: 900px)').matches ? 2 : 1));
        const activate = (next) => {
            index = next > maxIndex() ? 0 : Math.max(0, next);
            track.scrollTo({ left: step() * index, behavior: 'smooth' });
            dots.forEach((dot, dotIndex) => dot.classList.toggle('is-active', dotIndex === index));
        };
        window.setInterval(() => { if (!paused && !document.hidden) activate(index + 1); }, 5000);
        carousel.addEventListener('mouseenter', () => { paused = true; });
        carousel.addEventListener('mouseleave', () => { paused = false; });
        carousel.addEventListener('focusin', () => { paused = true; });
        carousel.addEventListener('focusout', () => { paused = false; });
        carousel.addEventListener('touchstart', () => { paused = true; }, { passive: true });
        carousel.addEventListener('touchend', () => window.setTimeout(() => { paused = false; }, 1800), { passive: true });
        dots.forEach((dot, dotIndex) => dot.addEventListener('click', () => activate(dotIndex)));
        track.addEventListener('scroll', () => {
            const next = Math.round(track.scrollLeft / step());
            if (next !== index) {
                index = Math.max(0, Math.min(maxIndex(), next));
                dots.forEach((dot, dotIndex) => dot.classList.toggle('is-active', dotIndex === index));
            }
        }, { passive: true });
    });
});
</script>
@endpush
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const root = document.querySelector('.sf-pwa-v2');
    const sourceSearch = root ? root.querySelector('.sf-pwa-v2__header .sf-pwa-v2__search') : null;
    const sourceServices = root ? root.querySelector('.sf-pwa-v2__header .sf-pwa-v2__services') : null;
    const stickyServices = root ? root.querySelector('[data-pwa-v2-sticky-services]') : null;
    if (!root || !sourceSearch || !sourceServices || !stickyServices) return;

    const focusableItems = Array.from(stickyServices.querySelectorAll('a, button, input'));
    const accent = window.getComputedStyle(root).getPropertyValue('--pwa-v2-accent').trim();
    if (accent) stickyServices.style.setProperty('--pwa-v2-accent', accent);
    document.body.appendChild(stickyServices);
    const canUseStickyServices = () => window.matchMedia('(max-width: 899px)').matches;
    let ticking = false;

function setStickyActive(active) {
        root.classList.toggle('is-service-sticky', active);
        stickyServices.classList.toggle('is-active', active);
        stickyServices.setAttribute('aria-hidden', active ? 'false' : 'true');
        focusableItems.forEach(function (item) {
            if (active) {
                item.removeAttribute('tabindex');
            } else {
                item.setAttribute('tabindex', '-1');
            }
        });
    }

    function applyStickyServices() {
        const searchTop = sourceSearch.getBoundingClientRect().top;
        const active = canUseStickyServices() && searchTop <= 8;
        setStickyActive(active);
        ticking = false;
    }

    function requestStickyServices() {
        if (ticking) return;
        ticking = true;
        window.requestAnimationFrame(applyStickyServices);
    }

    function refreshStickyServices() {
        applyStickyServices();
    }

    refreshStickyServices();
    window.setTimeout(refreshStickyServices, 250);
    window.addEventListener('load', refreshStickyServices, { once: true });
    window.addEventListener('scroll', requestStickyServices, { passive: true });
    window.addEventListener('resize', refreshStickyServices, { passive: true });
});
</script>
@endpush
@push('scripts')
<script data-feature="storefront:pwa-v2-brand-carousel">
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-pwa-v2-brand-carousel]').forEach(function (track) {
        if (!track || track.children.length < 2) return;
        var paused = false;
        var step = function () {
            var first = track.children[0];
            var second = track.children[1];
            return second ? Math.max(1, second.offsetLeft - first.offsetLeft) : 124;
        };
        var advance = function () {
            if (paused || document.hidden) return;
            var next = track.scrollLeft + step();
            if (next + track.clientWidth >= track.scrollWidth - 4) next = 0;
            track.scrollTo({ left: next, behavior: 'smooth' });
        };
        window.setInterval(advance, 3200);
        track.addEventListener('mouseenter', function () { paused = true; });
        track.addEventListener('mouseleave', function () { paused = false; });
        track.addEventListener('touchstart', function () { paused = true; }, { passive: true });
        track.addEventListener('touchend', function () { window.setTimeout(function () { paused = false; }, 1800); }, { passive: true });
    });
});
</script>
@endpush
@push('scripts')
<script data-feature="storefront:pwa-v2-location-bridge">
document.addEventListener('DOMContentLoaded', function () {
    const trigger = document.getElementById('pwaV2LocationTrigger');
    const display = document.getElementById('pwaV2CurrentLocationDisplay');
    const title = trigger ? trigger.querySelector('strong span') : null;

    function setV2LocationLabel(locationName) {
        const nextLocation = String(locationName || '').trim();
        if (!nextLocation) return;
        if (display) display.textContent = nextLocation;
        if (title) {
            const firstLine = nextLocation.split(',')[0].trim();
            title.textContent = firstLine || 'Deliver to';
        }
    }
    function syncLocationSheetAccent() {
        const root = document.querySelector('.sf-pwa-v2');
        if (!root) return;
        const accent = window.getComputedStyle(root).getPropertyValue('--pwa-v2-accent').trim();
        if (!accent) return;
        document.querySelectorAll('#locationModal, #locationMapPicker').forEach((modal) => {
            modal.style.setProperty('--sf-location-accent', accent);
            modal.style.setProperty('--sf-location-accent-dark', accent);
            modal.style.setProperty('--sf-location-accent-soft', 'color-mix(in srgb, ' + accent + ' 12%, #fff)');
            modal.style.setProperty('--sf-location-accent-line', 'color-mix(in srgb, ' + accent + ' 45%, #fff)');
            modal.style.setProperty('--lg-location-accent', accent);
            modal.style.setProperty('--lg-location-accent-soft', 'color-mix(in srgb, ' + accent + ' 11%, #fff)');
            modal.style.setProperty('--lg-map-accent', accent);
            modal.style.setProperty('--lg-map-accent-soft', 'color-mix(in srgb, ' + accent + ' 10%, #fff)');
        });
    }

    syncLocationSheetAccent();

    if (trigger) {
        trigger.addEventListener('click', function () {
            syncLocationSheetAccent();
            document.dispatchEvent(new CustomEvent('storefront:open-location-modal'));
        });
    }

    document.addEventListener('storefront:location-updated', function (event) {
        setV2LocationLabel(event.detail && event.detail.location);
    });
});
</script>
@endpush
