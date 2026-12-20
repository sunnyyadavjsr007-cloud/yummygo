@php
    $types = $types ?? [];
    $sources = $sources ?? [];
    $restaurantScopes = $restaurantScopes ?? [];
    $banners = $banners ?? collect();
    $restaurants = $restaurants ?? collect();
    $cuisines = $cuisines ?? collect();
    $globalCategories = $globalCategories ?? collect();
    $menuItems = $menuItems ?? collect();
    $brands = $brands ?? collect();
    $promotions = $promotions ?? collect();
    $homePromos = $homePromos ?? collect();
    $configuration = $homeSection->configuration ?? [];
    $selectedBannerIds = old('banner_ids', $configuration['banner_ids'] ?? []);
    $selectedRestaurantIds = old('restaurant_ids', $configuration['restaurant_ids'] ?? []);
    $selectedCuisineIds = old('cuisine_ids', $configuration['cuisine_ids'] ?? []);
    $selectedGlobalCategoryIds = old('global_category_ids', $configuration['global_category_ids'] ?? []);
    $selectedCategoryHomeIds = old('category_home_ids', $configuration['category_home_ids'] ?? []);
    $selectedMenuItemIds = old('menu_item_ids', $configuration['menu_item_ids'] ?? []);
    $selectedBrandIds = old('brand_ids', $configuration['brand_ids'] ?? []);
    $brandThumbnails = old('brand_thumbnails', $configuration['brand_thumbnails'] ?? []);
    $selectedPromotionIds = old('promotion_ids', $configuration['promotion_ids'] ?? []);
    $selectedHomePromoIds = old('home_promo_ids', $configuration['home_promo_ids'] ?? []);
    $cards = old('cards', $configuration['cards'] ?? []);
    $minSpend = old('min_spend', $configuration['min_spend'] ?? 499);
    $badgeText = old('badge_text', $configuration['badge_text'] ?? 'LOWER PRICES');
    $conditionText = old('condition_text', $configuration['condition_text'] ?? '');
    $buttonText = old('button_text', $configuration['button_text'] ?? 'Explore Now');
    $gradientStart = old('gradient_start', $configuration['gradient_start'] ?? '#8AE88B');
    $gradientEnd = old('gradient_end', $configuration['gradient_end'] ?? '#16A34A');
    $tickerBgColor = old('ticker_bg_color', $configuration['ticker_bg_color'] ?? '#D6F0E0');
    $selectedCategoryId = old('category_id', $configuration['category_id'] ?? null);
    $deals = old('deals', $configuration['deals'] ?? []);
    $passTitle = old('pass_title', $configuration['pass_title'] ?? 'Saver Pass');
    $passTagline = old('pass_tagline', $configuration['pass_tagline'] ?? 'Lock lower prices on your daily essentials');
    $passPrice = old('pass_price', $configuration['pass_price'] ?? '');
    $stapleItems = old('staple_items', $configuration['staple_items'] ?? []);
    $benefits = old('benefits', $configuration['benefits'] ?? []);
    $selectedType = old('section_type', $homeSection->section_type);
    $selectedSource = old('data_source', $homeSection->data_source);
    $selectedContentTarget = old('content_target', $configuration['content_target'] ?? 'auto');
    $selectedLayoutVariant = old('layout_variant', $configuration['layout_variant'] ?? 'grid');
    $selectedScope = old('restaurant_scope', $configuration['restaurant_scope'] ?? 'featured');
    $backgroundColor = old('background_color', $configuration['background_color'] ?? '#FFFFFF');
    $backgroundOpacity = old('background_opacity', $configuration['background_opacity'] ?? 0.88);
    $backgroundImage = $configuration['background_image'] ?? null;
    $promoCardBlockStyle = old('promo_card_block_style', $configuration['promo_card_block_style'] ?? 'block');
    $promoCardTextVisibility = old('promo_card_text_visibility', $configuration['promo_card_text_visibility'] ?? 'show');
    $heroMedia = $configuration['hero_media'] ?? null;
    $globalCategoryPayload = $globalCategories->map(fn ($category) => [
        'id' => $category->id,
        'name' => $category->name,
        'subcategories' => $category->children->map(fn ($child) => [
            'id' => $child->id,
            'name' => $child->name,
        ])->values(),
    ])->values();
@endphp

<div class="row g-4">
    <div class="col-lg-8">
        <div class="table-card h-100">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Section Details</h5>
            </div>
            <div class="p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Service</label>
                        <select name="service_type" id="home_section_service_type"
                            class="form-select @error('service_type') is-invalid @enderror"
                            data-create-mode="{{ $homeSection->exists ? '0' : '1' }}"
                            @disabled($homeSection->exists) required>
                            @foreach(($services ?? collect()) as $service)
                                <option value="{{ $service->slug }}" @selected(old('service_type', $serviceType ?? 'grocery') === $service->slug)>{{ $service->name }}</option>
                            @endforeach
                        </select>
                        @if($homeSection->exists)
                            <input type="hidden" name="service_type" value="{{ $serviceType }}">
                        @endif
                        @error('service_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Only categories, stores, banners and items from this service are available.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Section Title</label>
                        <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $homeSection->title) }}" required>
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Section Type</label>
                        <select name="section_type" id="section_type" class="form-select @error('section_type') is-invalid @enderror">
                            @foreach($types as $value => $label)
                                <option value="{{ $value }}" @selected($selectedType === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('section_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Layout Style</label>
                        <select name="layout_variant" class="form-select @error('layout_variant') is-invalid @enderror">
                            <option value="grid" @selected($selectedLayoutVariant === 'grid')>Default Grid</option>
                            <option value="category_grid" @selected($selectedLayoutVariant === 'category_grid')>Category Card Grid</option>
                            <option value="subcategory_chips" @selected($selectedLayoutVariant === 'subcategory_chips')>Subcategory Chips</option>
                            <option value="product_rail" @selected($selectedLayoutVariant === 'product_rail')>Horizontal Product Rail</option>
                            <option value="store_rail" @selected($selectedLayoutVariant === 'store_rail')>Horizontal Store Rail</option>
                            <option value="banner" @selected($selectedLayoutVariant === 'banner')>Banner Strip</option>
                            <option value="hero" @selected($selectedLayoutVariant === 'hero')>Hero Banner</option>
                            <option value="combo_offer" @selected($selectedLayoutVariant === 'combo_offer')>Combo Offer</option>
                            <option value="scroller" @selected($selectedLayoutVariant === 'scroller')>Scroller</option>
                        </select>
                        @error('layout_variant')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Controls how this custom section is rendered in app/web. Background images keep the sample spacing automatically.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Subtitle</label>
                        <textarea name="subtitle" rows="2" class="form-control @error('subtitle') is-invalid @enderror">{{ old('subtitle', $homeSection->subtitle) }}</textarea>
                        @error('subtitle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 d-none" data-promo-card-style-field>
                        <label class="form-label fw-semibold">Promo Card Block</label>
                        <select name="promo_card_block_style" class="form-select @error('promo_card_block_style') is-invalid @enderror">
                            <option value="block" @selected($promoCardBlockStyle === 'block')>With Block</option>
                            <option value="transparent" @selected($promoCardBlockStyle === 'transparent')>Without Block / Transparent</option>
                        </select>
                        <div class="form-text">Transparent keeps the fixed card area but removes the white block background.</div>
                        @error('promo_card_block_style')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 d-none" data-promo-card-style-field>
                        <label class="form-label fw-semibold">Promo Card Text</label>
                        <select name="promo_card_text_visibility" class="form-select @error('promo_card_text_visibility') is-invalid @enderror">
                            <option value="show" @selected($promoCardTextVisibility === 'show')>With Text</option>
                            <option value="hide" @selected($promoCardTextVisibility === 'hide')>Without Text</option>
                        </select>
                        <div class="form-text">Image upload remains fixed; only the label text is hidden.</div>
                        @error('promo_card_text_visibility')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Data Source</label>
                        <select name="data_source" id="data_source" class="form-select @error('data_source') is-invalid @enderror">
                            @foreach($sources as $value => $label)
                                <option value="{{ $value }}" @selected($selectedSource === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('data_source')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Content Target</label>
                        <select name="content_target" id="content_target" class="form-select @error('content_target') is-invalid @enderror">
                            <option value="auto" @selected($selectedContentTarget === 'auto')>Auto detect from section type</option>
                            <option value="stores" @selected($selectedContentTarget === 'stores')>Stores</option>
                            <option value="products" @selected($selectedContentTarget === 'products')>Products</option>
                        </select>
                        @error('content_target')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Use Products for shelves or custom product rails; use Stores for store lists.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Show in Category Home Screens</label>
                        <select name="category_home_ids[]" class="form-select @error('category_home_ids') is-invalid @enderror" multiple size="6">
                            @forelse($globalCategories as $categoryHome)
                                <option value="{{ $categoryHome->id }}" @selected(in_array($categoryHome->id, $selectedCategoryHomeIds))>
                                    {{ $categoryHome->name }}
                                </option>
                                @foreach($categoryHome->children as $childHome)
                                    <option value="{{ $childHome->id }}" @selected(in_array($childHome->id, $selectedCategoryHomeIds))>
                                        {{ $categoryHome->name }} / {{ $childHome->name }}
                                    </option>
                                @endforeach
                            @empty
                                <option value="" disabled>No active categories found for this service.</option>
                            @endforelse
                        </select>
                        <div class="form-text">Choose which category home screens show this section. Leave empty to keep it on the service home only. Auto product sections are scoped to the selected category when shown there.</div>
                        @error('category_home_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        @error('category_home_ids.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Card Count</label>
                        <input type="number" name="limit" min="1" max="24" data-section-limit class="form-control @error('limit') is-invalid @enderror" value="{{ old('limit', $configuration['limit'] ?? ($selectedType === 'recommended_for_you' ? 12 : 8)) }}">
                        <div class="form-text">Recommended For You defaults to 12 and supports 1ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬ÃƒÂ¢Ã¢â€šÂ¬Ã…â€œ24 cards.</div>
                        @error('limit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Sort Order</label>
                        <input type="number" name="display_order" min="0" class="form-control @error('display_order') is-invalid @enderror" value="{{ old('display_order', $homeSection->display_order) }}">
                        @error('display_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Background Color</label>
                        <input type="text" name="background_color" class="form-control @error('background_color') is-invalid @enderror" value="{{ $backgroundColor }}" placeholder="#FFF4EC">
                        @error('background_color')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Image Opacity</label>
                        <input type="number" name="background_opacity" min="0" max="1" step="0.05" class="form-control @error('background_opacity') is-invalid @enderror" value="{{ $backgroundOpacity }}" placeholder="0.88">
                        <div class="form-text">Use `0` for hidden image and `1` for full image visibility.</div>
                        @error('background_opacity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Background Image</label>
                        <input type="file" name="background_image" class="form-control @error('background_image') is-invalid @enderror" accept="image/*">
                        @if($backgroundImage)
                            <div class="form-text">Current image: {{ $backgroundImage }}</div>
                            <div class="form-check mt-2">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="remove_background_image"
                                    name="remove_background_image"
                                    value="1"
                                    @checked(old('remove_background_image'))
                                >
                                <label class="form-check-label" for="remove_background_image">
                                    Remove current background image
                                </label>
                            </div>
                        @endif
                        @error('background_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @error('remove_background_image')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4 d-none" data-hero-media-field>
                        <label class="form-label fw-semibold">Hero / Promo Banner Background</label>
                        <input
                            type="file"
                            name="hero_media"
                            class="form-control @error('hero_media') is-invalid @enderror"
                            accept="image/*,.json,application/json"
                        >
                        <div class="form-text">Used by Hero Banner or Promo Banner sections. Promo Banner displays selected promo tiles over this image. GIF backgrounds are supported.</div>
                        @if($heroMedia)
                            <div class="form-text">Current media: {{ $heroMedia }}</div>
                            <div class="form-check mt-2">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="remove_hero_media"
                                    name="remove_hero_media"
                                    value="1"
                                    @checked(old('remove_hero_media'))
                                >
                                <label class="form-check-label" for="remove_hero_media">
                                    Remove current hero media
                                </label>
                            </div>
                        @endif
                        @error('hero_media')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @error('remove_hero_media')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Starts At</label>
                        <input type="datetime-local" name="starts_at" class="form-control @error('starts_at') is-invalid @enderror" value="{{ old('starts_at', optional($homeSection->starts_at)->format('Y-m-d\\TH:i')) }}">
                        @error('starts_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Ends At</label>
                        <input type="datetime-local" name="ends_at" class="form-control @error('ends_at') is-invalid @enderror" value="{{ old('ends_at', optional($homeSection->ends_at)->format('Y-m-d\\TH:i')) }}">
                        @error('ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="table-card">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Visibility</h5>
            </div>
            <div class="p-4">
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $homeSection->is_active))>
                    <label class="form-check-label fw-semibold" for="is_active">Active on homepage</label>
                </div>
                <p class="text-muted small mb-0">Inactive or out-of-window sections stay available in admin but are hidden from the public homepage.</p>
            </div>
        </div>
    </div>
</div>

<div class="table-card mt-4">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 fw-bold">Section Content Rules</h5>
    </div>
    <div class="p-4">
        <div class="row g-4">
            <div class="col-md-6 d-none" data-config-block="restaurant_scope">
                <label class="form-label fw-semibold">Automatic Store Feed</label>
                <select name="restaurant_scope" class="form-select">
                    @foreach($restaurantScopes as $value => $label)
                        <option value="{{ $value }}" @selected($selectedScope === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 d-none" data-config-block="popular_only">
                <label class="form-label fw-semibold d-block">Automatic Cuisine Filter</label>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" id="popular_only" name="popular_only" value="1" @checked(old('popular_only', $configuration['popular_only'] ?? false))>
                    <label class="form-check-label" for="popular_only">Use only popular cuisines</label>
                </div>
            </div>
            <div class="col-12 d-none" data-config-block="banner_ids">
                <label class="form-label fw-semibold">Select Banners</label>
                <select name="banner_ids[]" class="form-select" multiple size="8">
                    @foreach($banners as $banner)
                        <option value="{{ $banner->id }}" @selected(in_array($banner->id, $selectedBannerIds))>{{ $banner->title ?: 'Banner #'.$banner->id }}</option>
                    @endforeach
                </select>
                <div class="form-text">Used only when the data source is manual.</div>
            </div>
            <div class="col-12 d-none" data-config-block="restaurant_ids">
                <label class="form-label fw-semibold">Select Stores</label>
                <select name="restaurant_ids[]" class="form-select" multiple size="10">
                    @foreach($restaurants as $restaurant)
                        <option value="{{ $restaurant->id }}" @selected(in_array($restaurant->id, $selectedRestaurantIds))>{{ $restaurant->name }}</option>
                    @endforeach
                </select>
                <div class="form-text">Used only when the data source is manual.</div>
            </div>
            <div class="col-12 d-none" data-config-block="cuisine_ids">
                <label class="form-label fw-semibold">Select Cuisines</label>
                <select name="cuisine_ids[]" class="form-select" multiple size="10">
                    @foreach($cuisines as $cuisine)
                        <option value="{{ $cuisine->id }}" @selected(in_array($cuisine->id, $selectedCuisineIds))>{{ $cuisine->name }}</option>
                    @endforeach
                </select>
                <div class="form-text">Used only when the data source is manual.</div>
            </div>
            <div class="col-12 d-none" data-config-block="global_category_ids">
                <label class="form-label fw-semibold">Select Categories & Subcategories</label>
                <select name="global_category_ids[]" class="form-select" multiple size="10" data-global-category-select>
                    @forelse($globalCategories as $globalCategory)
                        <option
                            value="{{ $globalCategory->id }}"
                            data-category="{{ $globalCategory->name }}"
                            data-subcategory=""
                            @selected(in_array($globalCategory->id, $selectedGlobalCategoryIds))
                        >
                            {{ $globalCategory->name }}
                        </option>
                        @foreach($globalCategory->children as $child)
                            <option
                                value="{{ $child->id }}"
                                data-category="{{ $globalCategory->name }}"
                                data-subcategory="{{ $child->name }}"
                                @selected(in_array($child->id, $selectedGlobalCategoryIds))
                            >
                                {{ $globalCategory->name }} / {{ $child->name }}
                            </option>
                        @endforeach
                    @empty
                        <option value="" disabled>No global categories found.</option>
                    @endforelse
                </select>
                <div class="form-text">Used for category grid sections. Parent categories and subcategories can both be selected.</div>
            </div>
            <div class="col-12 d-none" data-config-block="menu_item_ids">
                <label class="form-label fw-semibold">Select Dishes</label>
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <select class="form-select" data-menu-filter="category" multiple size="5">
                        </select>
                        <div class="form-text">Select one or more categories.</div>
                    </div>
                    <div class="col-md-4">
                        <select class="form-select" data-menu-filter="subcategory" multiple size="5">
                        </select>
                        <div class="form-text">Select one or more subcategories.</div>
                    </div>
                    <div class="col-md-4">
                        <input type="search" class="form-control" data-menu-filter="search" placeholder="Search dishes">
                    </div>
                </div>
                <select name="menu_item_ids[]" class="form-select" multiple size="10" data-menu-item-select>
                    @forelse($menuItems as $menuItem)
                        <option
                            value="{{ $menuItem->id }}"
                            data-category="{{ $menuItem->category_name ?: 'Uncategorized' }}"
                            data-subcategory="{{ $menuItem->subcategory_name ?: '' }}"
                            data-name="{{ $menuItem->name }}"
                            @selected(in_array($menuItem->id, $selectedMenuItemIds))
                        >
                            {{ $menuItem->category_name ?: 'Uncategorized' }}
                            @if($menuItem->subcategory_name)
                                / {{ $menuItem->subcategory_name }}
                            @endif
                            - {{ $menuItem->name }}
                            @if(! $menuItem->is_active)
                                (inactive)
                            @endif
                        </option>
                    @empty
                        <option value="" disabled>No global menu items found.</option>
                    @endforelse
                </select>
                <div class="form-text">Used only when popular dishes uses manual selection.</div>
            </div>
            <div class="col-12 d-none" data-config-block="brand_ids">
                <label class="form-label fw-semibold">Select Service Brands</label>
                <select name="brand_ids[]" class="form-select" multiple size="10" data-brand-select>
                    @forelse($brands as $brand)
                        <option value="{{ $brand->id }}" @selected(in_array($brand->id, $selectedBrandIds))>
                            {{ $brand->name }}
                            @if(! $brand->is_active)
                                (inactive)
                            @endif
                        </option>
                    @empty
                        <option value="" disabled>No brands found for this service.</option>
                    @endforelse
                </select>
                <div class="form-text">Choose brands for the Spotlight section. Optional thumbnails replace their logos here; GIF thumbnails animate in the app.</div>
                <div class="row g-2 mt-2">
                    @foreach($brands as $brand)
                        @php $thumbnail = $brandThumbnails[(string) $brand->id] ?? $brandThumbnails[$brand->id] ?? null; @endphp
                        <div class="col-md-6" data-brand-thumbnail-row data-brand-id="{{ $brand->id }}">
                            <div class="border rounded p-2">
                                <div class="fw-semibold small mb-1">{{ $brand->name }} thumbnail</div>
                                <input type="file" name="brand_thumbnail_uploads[{{ $brand->id }}]" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp,image/gif,.gif">
                                @if($thumbnail)
                                    <div class="form-text text-truncate">Current: {{ $thumbnail }}</div>
                                    <label class="form-check mt-1 small">
                                        <input class="form-check-input" type="checkbox" name="remove_brand_thumbnail[{{ $brand->id }}]" value="1">
                                        <span class="form-check-label">Remove thumbnail</span>
                                    </label>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="col-12 d-none" data-config-block="home_promo_ids">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <label class="form-label fw-semibold mb-0">Select Home Promo Tiles</label>
                    <a href="{{ route('admin.home-promos.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-outline-primary btn-sm">Open Promo Index</a>
                </div>
                <select name="home_promo_ids[]" class="form-select" multiple size="10">
                    @forelse($homePromos as $promo)
                        <option value="{{ $promo->id }}" @selected(in_array($promo->id, $selectedHomePromoIds))>
                            {{ $promo->name }}
                        </option>
                    @empty
                        <option value="" disabled>No active home promos found for this service.</option>
                    @endforelse
                </select>
                <div class="form-text">Create promo tiles from Promo Index, then select them here.</div>
            </div>
            <div class="col-12 d-none" data-config-block="promotion_ids">
                <label class="form-label fw-semibold">Select Promotion Engine Offers</label>
                <select name="promotion_ids[]" class="form-select" multiple size="10">
                    @forelse($promotions as $promotion)
                        <option value="{{ $promotion->id }}" @selected(in_array($promotion->id, $selectedPromotionIds))>
                            {{ $promotion->title }} ({{ ucwords(str_replace('_', ' ', $promotion->promotion_type)) }})
                        </option>
                    @empty
                        <option value="" disabled>No active promotion-engine offers found.</option>
                    @endforelse
                </select>
                <div class="form-text">Only active Promotion Engine offers appear on the customer homepage.</div>
            </div>
            <div class="col-12 d-none" data-config-block="price_filter_cards_builder">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-1 text-dark"><i class="bi bi-tag-fill text-warning me-2"></i>Price Filter Cards (Gift / Threshold Tiers)</h6>
                        <div class="text-muted small">Configure price threshold cards (e.g. SHOP FOR ₹2000 to ₹3999 & GET GIFT AT ₹1). Tapping a card opens the filtered items screen.</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btn-add-price-card">
                        <i class="bi bi-plus-lg me-1"></i>Add Price Tier Card
                    </button>
                </div>
                <div id="price-cards-container" class="vstack gap-3">
                    @php
                        $priceCards = array_values(array_filter((array) $cards, fn ($c) => is_array($c) && (isset($c['price_range_label']) || isset($c['min_price']) || isset($c['max_price']))));
                        if (empty($priceCards) && $selectedType === 'price_filter_cards') {
                            $priceCards = [
                                ['title' => 'SHOP FOR', 'price_range_label' => '₹2000 to ₹3999', 'subtitle' => '& GET GIFT AT ₹1', 'min_price' => 2000, 'max_price' => 3999, 'bg_color' => '#FFFBEB'],
                                ['title' => 'SHOP FOR', 'price_range_label' => '₹4000 to ₹7999', 'subtitle' => '& GET GIFT AT ₹1', 'min_price' => 4000, 'max_price' => 7999, 'bg_color' => '#FFFBEB'],
                                ['title' => 'SHOP FOR', 'price_range_label' => '₹8000+', 'subtitle' => '& GET GIFT AT ₹1', 'min_price' => 8000, 'max_price' => null, 'bg_color' => '#FFFBEB'],
                            ];
                        }
                    @endphp
                    @foreach($priceCards as $pIndex => $pCard)
                        <div class="card border rounded-3 p-3 bg-light shadow-sm price-card-item" data-card-index="{{ $pIndex }}">
                            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                <span class="fw-bold text-dark"><i class="bi bi-gift text-warning me-1"></i> Card #<span class="card-num">{{ $pIndex + 1 }}</span></span>
                                <button type="button" class="btn btn-sm btn-outline-danger border-0 btn-remove-card"><i class="bi bi-trash3"></i> Remove</button>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Prefix / Title</label>
                                    <input type="text" name="cards[{{ $pIndex }}][title]" class="form-control form-control-sm" value="{{ $pCard['title'] ?? 'SHOP FOR' }}" placeholder="SHOP FOR">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Price Display Label</label>
                                    <input type="text" name="cards[{{ $pIndex }}][price_range_label]" class="form-control form-control-sm" value="{{ $pCard['price_range_label'] ?? '' }}" placeholder="₹2000 to ₹3999">
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold">Subtitle / Reward Badge</label>
                                    <input type="text" name="cards[{{ $pIndex }}][subtitle]" class="form-control form-control-sm" value="{{ $pCard['subtitle'] ?? '& GET GIFT AT ₹1' }}" placeholder="& GET GIFT AT ₹1">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Min Price (₹)</label>
                                    <input type="number" name="cards[{{ $pIndex }}][min_price]" class="form-control form-control-sm" value="{{ $pCard['min_price'] ?? '' }}" placeholder="2000" min="0">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Max Price (₹) <span class="text-muted fw-normal">(blank = +)</span></label>
                                    <input type="number" name="cards[{{ $pIndex }}][max_price]" class="form-control form-control-sm" value="{{ $pCard['max_price'] ?? '' }}" placeholder="3999" min="0">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Target Category <span class="text-muted fw-normal">(Optional)</span></label>
                                    <select name="cards[{{ $pIndex }}][category_id]" class="form-select form-select-sm">
                                        <option value="">All Categories</option>
                                        @foreach($globalCategories as $gCat)
                                            <option value="{{ $gCat->id }}" @selected(($pCard['category_id'] ?? '') == $gCat->id)>{{ $gCat->name }}</option>
                                            @foreach($gCat->children as $child)
                                                <option value="{{ $child->id }}" @selected(($pCard['category_id'] ?? '') == $child->id)>&nbsp;&nbsp;↳ {{ $child->name }}</option>
                                            @endforeach
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold">BG Color</label>
                                    <input type="color" name="cards[{{ $pIndex }}][bg_color]" class="form-control form-control-sm form-control-color w-100" value="{{ $pCard['bg_color'] ?? '#FFFBEB' }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Card Icon / 3D Image</label>
                                    <input type="file" name="cards[{{ $pIndex }}][image]" class="form-control form-control-sm" accept="image/*">
                                    @if(!empty($pCard['image']))
                                        <input type="hidden" name="cards[{{ $pIndex }}][existing_image]" value="{{ $pCard['image'] }}">
                                        <div class="d-flex align-items-center gap-2 mt-1">
                                            <img src="{{ \App\Services\MediaStorage::url($pCard['image']) }}" alt="Card Image" class="rounded border" style="width: 32px; height: 32px; object-fit: contain;">
                                            <div class="form-check small mb-0">
                                                <input type="checkbox" name="cards[{{ $pIndex }}][remove_image]" value="1" class="form-check-input" id="remove_pimg_{{ $pIndex }}">
                                                <label class="form-check-label" for="remove_pimg_{{ $pIndex }}">Remove</label>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="col-12 d-none" data-config-block="discount_promo_cards_builder">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h6 class="fw-bold mb-1 text-dark"><i class="bi bi-percent text-primary me-2"></i>Discount Promo Cards (50% OFF, 25% OFF, etc.)</h6>
                        <div class="text-muted small">Configure discount promo cards with 3D icons and gradient styling. Tapping opens the filtered items screen.</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btn-add-discount-card">
                        <i class="bi bi-plus-lg me-1"></i>Add Promo Card
                    </button>
                </div>
                <div id="discount-cards-container" class="vstack gap-3">
                    @php
                        $discountCards = array_values(array_filter((array) $cards, fn ($c) => is_array($c) && (isset($c['min_discount']) || (isset($c['headline']) && str_contains($c['headline'], '%')))));
                        if (empty($discountCards) && $selectedType === 'discount_promo_cards') {
                            $discountCards = [
                                ['headline' => '50% OFF', 'subtitle' => 'ON POPULAR BRANDS', 'min_discount' => 50, 'bg_color' => '#7C3AED'],
                                ['headline' => '25% OFF', 'subtitle' => 'BEST DEALS', 'min_discount' => 25, 'bg_color' => '#EA580C'],
                                ['headline' => '10% OFF', 'subtitle' => 'DAILY SAVINGS', 'min_discount' => 10, 'bg_color' => '#2563EB'],
                            ];
                        }
                    @endphp
                    @foreach($discountCards as $dIndex => $dCard)
                        <div class="card border rounded-3 p-3 bg-light shadow-sm discount-card-item" data-card-index="{{ $dIndex }}">
                            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                <span class="fw-bold text-dark"><i class="bi bi-lightning-charge text-danger me-1"></i> Promo Card #<span class="card-num">{{ $dIndex + 1 }}</span></span>
                                <button type="button" class="btn btn-sm btn-outline-danger border-0 btn-remove-card"><i class="bi bi-trash3"></i> Remove</button>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Headline</label>
                                    <input type="text" name="cards[{{ $dIndex }}][headline]" class="form-control form-control-sm" value="{{ $dCard['headline'] ?? '50% OFF' }}" placeholder="50% OFF">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Subtitle</label>
                                    <input type="text" name="cards[{{ $dIndex }}][subtitle]" class="form-control form-control-sm" value="{{ $dCard['subtitle'] ?? 'ON POPULAR BRANDS' }}" placeholder="ON POPULAR BRANDS">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold">Min Discount %</label>
                                    <input type="number" name="cards[{{ $dIndex }}][min_discount]" class="form-control form-control-sm" value="{{ $dCard['min_discount'] ?? 50 }}" placeholder="50" min="1" max="100">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Color / Gradient Theme</label>
                                    <div class="input-group input-group-sm">
                                        <input type="color" name="cards[{{ $dIndex }}][bg_color]" class="form-control form-control-color" value="{{ $dCard['bg_color'] ?? '#7C3AED' }}" title="Choose card color">
                                        <select class="form-select form-select-sm" onchange="this.previousElementSibling.value=this.value">
                                            <option value="#7C3AED" @selected(($dCard['bg_color'] ?? '') === '#7C3AED')>Violet</option>
                                            <option value="#EA580C" @selected(($dCard['bg_color'] ?? '') === '#EA580C')>Orange</option>
                                            <option value="#2563EB" @selected(($dCard['bg_color'] ?? '') === '#2563EB')>Blue</option>
                                            <option value="#059669" @selected(($dCard['bg_color'] ?? '') === '#059669')>Emerald</option>
                                            <option value="#DB2777" @selected(($dCard['bg_color'] ?? '') === '#DB2777')>Pink</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Map Existing Promo <span class="text-muted fw-normal">(Optional)</span></label>
                                    <select name="cards[{{ $dIndex }}][promo_id]" class="form-select form-select-sm">
                                        <option value="">-- None (Filter by Min Discount %) --</option>
                                        @if(isset($homePromos) && $homePromos->isNotEmpty())
                                            <optgroup label="Home Promos">
                                                @foreach($homePromos as $hp)
                                                    <option value="{{ $hp->id }}" @selected(($dCard['promo_id'] ?? $dCard['home_promo_id'] ?? '') == (string)$hp->id)>
                                                        {{ $hp->name }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                        @if(isset($promotions) && $promotions->isNotEmpty())
                                            <optgroup label="Promotions Engine">
                                                @foreach($promotions as $promo)
                                                    <option value="promo_{{ $promo->id }}" @selected(($dCard['promo_id'] ?? '') == "promo_{$promo->id}")>
                                                        {{ $promo->title }} ({{ ucwords(str_replace('_', ' ', $promo->promotion_type)) }})
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                    </select>
                                    <div class="form-text small">If mapped, clicking this card in the app displays products for this promo.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Target Category <span class="text-muted fw-normal">(Optional)</span></label>
                                    <select name="cards[{{ $dIndex }}][category_id]" class="form-select form-select-sm">
                                        <option value="">All Categories</option>
                                        @foreach($globalCategories as $gCat)
                                            <option value="{{ $gCat->id }}" @selected(($dCard['category_id'] ?? '') == $gCat->id)>{{ $gCat->name }}</option>
                                            @foreach($gCat->children as $child)
                                                <option value="{{ $child->id }}" @selected(($dCard['category_id'] ?? '') == $child->id)>&nbsp;&nbsp;↳ {{ $child->name }}</option>
                                            @endforeach
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Card 3D Icon / Image</label>
                                    <input type="file" name="cards[{{ $dIndex }}][image]" class="form-control form-control-sm" accept="image/*">
                                    @if(!empty($dCard['image']))
                                        <input type="hidden" name="cards[{{ $dIndex }}][existing_image]" value="{{ $dCard['image'] }}">
                                        <div class="d-flex align-items-center gap-2 mt-1">
                                            <img src="{{ \App\Services\MediaStorage::url($dCard['image']) }}" alt="Card Image" class="rounded border" style="width: 32px; height: 32px; object-fit: contain;">
                                            <div class="form-check small mb-0">
                                                <input type="checkbox" name="cards[{{ $dIndex }}][remove_image]" value="1" class="form-check-input" id="remove_dimg_{{ $dIndex }}">
                                                <label class="form-check-label" for="remove_dimg_{{ $dIndex }}">Remove</label>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <select id="promo-options-template" class="d-none">
                    <option value="">-- None (Filter by Min Discount %) --</option>
                    @if(isset($homePromos) && $homePromos->isNotEmpty())
                        <optgroup label="Home Promos">
                            @foreach($homePromos as $hp)
                                <option value="{{ $hp->id }}">{{ $hp->name }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                    @if(isset($promotions) && $promotions->isNotEmpty())
                        <optgroup label="Promotions Engine">
                            @foreach($promotions as $promo)
                                <option value="promo_{{ $promo->id }}">{{ $promo->title }} ({{ ucwords(str_replace('_', ' ', $promo->promotion_type)) }})</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
                <select id="category-options-template" class="d-none">
                    <option value="">All Categories</option>
                    @foreach($globalCategories as $gCat)
                        <option value="{{ $gCat->id }}">{{ $gCat->name }}</option>
                        @foreach($gCat->children as $child)
                            <option value="{{ $child->id }}">&nbsp;&nbsp;↳ {{ $child->name }}</option>
                        @endforeach
                    @endforeach
                </select>
            </div>

            <!-- 1. MaxxSaver Hero Banner Builder -->
            <div class="col-12 d-none" data-config-block="max_saver_builder">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-3" style="background: linear-gradient(135deg, #064E3B 0%, #047857 100%); color: white;">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <h5 class="mb-0 fw-bold text-white">MaxxSaver Hero Banner</h5>
                            </div>
                            <div class="small text-white-50">Live price-ticker strip on the left with high-converting banner on the right</div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold text-white">Min Spend Threshold (₹)</label>
                                <input type="number" name="min_spend" class="form-control form-control-sm" value="{{ $minSpend }}" placeholder="499" min="0">
                                <div class="form-text text-white-50">e.g. 499 (shows "when you shop for ₹499 or more")</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold text-white">Badge Text</label>
                                <input type="text" name="badge_text" class="form-control form-control-sm" value="{{ $badgeText }}" placeholder="LOWER PRICES">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold text-white">CTA Button Text</label>
                                <input type="text" name="button_text" class="form-control form-control-sm" value="{{ $buttonText }}" placeholder="Explore Now">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold text-white">Target Category (Optional)</label>
                                <select name="category_id" class="form-select form-select-sm">
                                    <option value="">All Categories / MaxxSaver Deals</option>
                                    @foreach($globalCategories as $gCat)
                                        <option value="{{ $gCat->id }}" @selected(($selectedCategoryId ?? '') == $gCat->id)>{{ $gCat->name }}</option>
                                        @foreach($gCat->children as $child)
                                            <option value="{{ $child->id }}" @selected(($selectedCategoryId ?? '') == $child->id)>&nbsp;&nbsp;↳ {{ $child->name }}</option>
                                        @endforeach
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-white">Condition / Subtitle Override</label>
                                <input type="text" name="condition_text" class="form-control form-control-sm" value="{{ $conditionText }}" placeholder="when you shop for ₹499 or more">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold text-white">Gradient Start</label>
                                <input type="color" name="gradient_start" class="form-control form-control-sm form-control-color w-100" value="{{ $gradientStart }}">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold text-white">Gradient End</label>
                                <input type="color" name="gradient_end" class="form-control form-control-sm form-control-color w-100" value="{{ $gradientEnd }}">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold text-white">Ticker Strip BG</label>
                                <input type="color" name="ticker_bg_color" class="form-control form-control-sm form-control-color w-100" value="{{ $tickerBgColor }}">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Real catalog deal products -->
                @php
                    $catalogProducts = $catalogProducts ?? collect();
                    $catalogById = collect($catalogProducts)->keyBy('id');
                    $maxSaverSelected = array_values(array_filter(array_map('intval', (array) old('product_ids', $configuration['product_ids'] ?? []))));
                    $dealPriceOverrides = (array) old('deal_prices', $configuration['deal_prices'] ?? []);
                @endphp
                <div class="card border rounded-3 p-3 bg-light shadow-sm">
                    <h6 class="fw-bold mb-1 text-dark"><i class="bi bi-basket3 text-success me-2"></i>Deal Products</h6>
                    <div class="text-muted small mb-2">Pick real catalogue products. The strikethrough MRP and the deal price come from the product's live selling price &mdash; set an override below only if you need a different deal price.</div>
                    <input type="search" class="form-control form-control-sm mb-2" placeholder="Filter products" data-catalog-filter="max_saver">
                    <select name="product_ids[]" class="form-select" multiple size="10" data-catalog-select="max_saver">
                        @forelse($catalogProducts as $p)
                            <option value="{{ $p['id'] }}" data-label="{{ strtolower($p['category'].' '.$p['name']) }}" @selected(in_array($p['id'], $maxSaverSelected))>
                                {{ $p['category'] }} &mdash; {{ $p['name'] }} (₹{{ rtrim(rtrim(number_format($p['price'], \App\Models\AppSetting::currencyDecimals()), '0'), '.') }})
                            </option>
                        @empty
                            <option disabled>No catalogue products found for this service.</option>
                        @endforelse
                    </select>

                    @if(! empty($maxSaverSelected))
                        <details class="mt-3">
                            <summary class="small fw-semibold text-dark">Advanced &mdash; deal price overrides</summary>
                            <div class="row g-2 mt-1">
                                @foreach($maxSaverSelected as $pid)
                                    @if($p = $catalogById->get($pid))
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">{{ \Illuminate\Support\Str::limit($p['name'], 28) }}</label>
                                            <input type="number" name="deal_prices[{{ $pid }}]" class="form-control form-control-sm" value="{{ $dealPriceOverrides[$pid] ?? '' }}" placeholder="₹{{ $p['price'] }} (live)" min="0" step="0.01">
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </details>
                    @endif
                </div>
            </div>

            <!-- 2. Saver Pass Card Builder -->
            <div class="col-12 d-none" data-config-block="saver_pass_builder">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-3" style="background: linear-gradient(135deg, #1E293B 0%, #0F172A 100%); color: white;">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-primary text-white fw-bold px-2 py-1">🎟️ VIP SAVINGS PASS</span>
                                <h5 class="mb-0 fw-bold text-white">Saver Pass Card</h5>
                            </div>
                            <div class="small text-white-50">Scalloped ticket pass card offering locked discount prices on daily grocery essentials</div>
                        </div>

                        @php
                            $passPriceAmount = old('price_amount', $configuration['price_amount'] ?? 49);
                            $passDurationDays = old('duration_days', $configuration['duration_days'] ?? 30);
                            $passDiscountPercent = old('pass_discount_percent', $configuration['pass_discount_percent'] ?? 8);
                        @endphp
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-white">Pass Title</label>
                                <input type="text" name="pass_title" class="form-control form-control-sm" value="{{ $passTitle }}" placeholder="Saver Pass">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-white">Pass Price (₹, charged)</label>
                                <input type="number" name="price_amount" class="form-control form-control-sm" value="{{ $passPriceAmount }}" placeholder="49" min="0" step="0.01" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-white">Validity (days)</label>
                                <input type="number" name="duration_days" class="form-control form-control-sm" value="{{ $passDurationDays }}" placeholder="30" min="1" max="365" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-white">Default saving on covered items (%)</label>
                                <input type="number" name="pass_discount_percent" class="form-control form-control-sm" value="{{ $passDiscountPercent }}" placeholder="8" min="0" max="90" step="0.5">
                                <div class="form-text text-white-50">Used for covered items without a per-item override.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-white">Button Label</label>
                                <input type="text" name="button_text" class="form-control form-control-sm" value="{{ $buttonText }}" placeholder="Activate Pass">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-white">Price line (display, optional)</label>
                                <input type="text" name="pass_price" class="form-control form-control-sm" value="{{ $passPrice }}" placeholder="auto (₹49 for 30 days)">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold text-white">Pass Tagline / Savings Pitch</label>
                                <input type="text" name="pass_tagline" class="form-control form-control-sm" value="{{ $passTagline }}" placeholder="Lock lower prices on your daily essentials">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Covered catalog products -->
                @php
                    $catalogProducts = $catalogProducts ?? collect();
                    $spCatalogById = collect($catalogProducts)->keyBy('id');
                    $saverPassSelected = array_values(array_filter(array_map('intval', (array) old('product_ids', $configuration['product_ids'] ?? []))));
                    $itemPassPriceOverrides = (array) old('item_pass_prices', $configuration['item_pass_prices'] ?? []);
                @endphp
                <div class="card border rounded-3 p-3 bg-light shadow-sm">
                    <h6 class="fw-bold mb-1 text-dark"><i class="bi bi-basket3 text-primary me-2"></i>Covered Products</h6>
                    <div class="text-muted small mb-2">Real catalogue products whose price is locked lower while the pass is active. The "current price" and default pass price are read from each product's live price; set a per-item override only when needed.</div>
                    <input type="search" class="form-control form-control-sm mb-2" placeholder="Filter products" data-catalog-filter="saver_pass">
                    <select name="product_ids[]" class="form-select" multiple size="10" data-catalog-select="saver_pass">
                        @forelse($catalogProducts as $p)
                            <option value="{{ $p['id'] }}" data-label="{{ strtolower($p['category'].' '.$p['name']) }}" @selected(in_array($p['id'], $saverPassSelected))>
                                {{ $p['category'] }} &mdash; {{ $p['name'] }} (₹{{ rtrim(rtrim(number_format($p['price'], \App\Models\AppSetting::currencyDecimals()), '0'), '.') }})
                            </option>
                        @empty
                            <option disabled>No catalogue products found for this service.</option>
                        @endforelse
                    </select>

                    @if(! empty($saverPassSelected))
                        <details class="mt-3">
                            <summary class="small fw-semibold text-dark">Advanced &mdash; per-item pass price overrides</summary>
                            <div class="row g-2 mt-1">
                                @foreach($saverPassSelected as $pid)
                                    @if($p = $spCatalogById->get($pid))
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">{{ \Illuminate\Support\Str::limit($p['name'], 28) }}</label>
                                            <input type="number" name="item_pass_prices[{{ $pid }}]" class="form-control form-control-sm" value="{{ $itemPassPriceOverrides[$pid] ?? '' }}" placeholder="auto" min="0" step="0.01">
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </details>
                    @endif
                </div>
            </div>

            <!-- 3. Order Again Builder -->
            <div class="col-12 d-none" data-config-block="order_again_builder">
                <div class="card border rounded-3 p-4 bg-light shadow-sm">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="badge bg-primary text-white fw-bold px-2 py-1">🔁 SMART REORDER</span>
                        <h6 class="fw-bold mb-0 text-dark">Order Again / Quick Reorder Configuration</h6>
                    </div>
                    <div class="text-muted small mb-3">Dynamically personalizes previous user orders on mobile apps into quick 2x2 reorder bundle cards.</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Maximum Categories to Show</label>
                            <input type="number" name="limit" class="form-control form-control-sm" value="{{ old('limit', $configuration['limit'] ?? 6) }}" min="1" max="12">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 5. Prescription Upload Banner Builder (Pharmacy) -->
            <div class="col-12 d-none" data-config-block="prescription_banner_builder">
                <div class="card border rounded-3 p-3 bg-light shadow-sm">
                    <div class="mb-3 pb-2 border-bottom">
                        <h6 class="fw-bold mb-1 text-dark"><i class="bi bi-file-medical text-success me-2"></i>Prescription Upload Banner</h6>
                        <div class="text-muted small">Tapping the banner opens the customer's prescription upload screen. The <strong>Title</strong> and <strong>Subtitle</strong> above are the banner headline and sub-line; the banner stays hidden until a Title is set. An optional background image can be added with the section background field.</div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Badge Text</label>
                            <input type="text" name="badge_text" maxlength="100" class="form-control form-control-sm" value="{{ $selectedType === 'prescription_banner' ? $badgeText : '' }}" placeholder="Optional, e.g. Flat 20% off medicines">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Button Text</label>
                            <input type="text" name="button_text" maxlength="100" class="form-control form-control-sm" value="{{ $selectedType === 'prescription_banner' ? $buttonText : '' }}" placeholder="Upload prescription">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Gradient Start</label>
                            <input type="color" name="gradient_start" class="form-control form-control-sm form-control-color w-100" value="{{ $selectedType === 'prescription_banner' ? $gradientStart : '#0EA5A4' }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Gradient End</label>
                            <input type="color" name="gradient_end" class="form-control form-control-sm form-control-color w-100" value="{{ $selectedType === 'prescription_banner' ? $gradientEnd : '#0F766E' }}">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Trust & Delivery Benefits Strip Builder -->
            <div class="col-12 d-none" data-config-block="benefits_strip_builder">
                <div class="card border rounded-3 p-3 bg-light shadow-sm">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <div>
                            <h6 class="fw-bold mb-1 text-dark"><i class="bi bi-shield-check text-success me-2"></i>Trust & Delivery Benefits Strip</h6>
                            <div class="text-muted small">Configure high-converting guarantee badges (10-min delivery, free delivery threshold, best quality).</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-success" id="btn-add-benefit-item">
                            <i class="bi bi-plus-lg me-1"></i>Add Benefit Badge
                        </button>
                    </div>
                    <div id="benefits-container" class="vstack gap-2">
                        @php
                            $benefitList = array_values((array) $benefits);
                            if (empty($benefitList) && $selectedType === 'benefits_strip') {
                                $benefitList = [
                                    ['icon' => 'bolt_rounded', 'title' => '10-minute delivery', 'subtitle' => 'Free delivery on ₹149+'],
                                    ['icon' => 'verified_rounded', 'title' => 'Best Quality Guarantee', 'subtitle' => 'Fresh or refund'],
                                    ['icon' => 'local_offer_rounded', 'title' => 'Unbeatable Prices', 'subtitle' => 'Direct from source'],
                                ];
                            }
                        @endphp
                        @foreach($benefitList as $bIdx => $ben)
                            <div class="card border p-2 bg-white rounded-3 shadow-none benefit-item-row" data-benefit-index="{{ $bIdx }}">
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-3">
                                        <label class="form-label small fw-semibold mb-1">Icon Type</label>
                                        <select name="benefits[{{ $bIdx }}][icon]" class="form-select form-select-sm">
                                            <option value="bolt_rounded" @selected(($ben['icon'] ?? '') === 'bolt_rounded')>⚡ Lightning / Bolt</option>
                                            <option value="verified_rounded" @selected(($ben['icon'] ?? '') === 'verified_rounded')>🛡️ Verified / Quality</option>
                                            <option value="local_offer_rounded" @selected(($ben['icon'] ?? '') === 'local_offer_rounded')>🏷️ Best Price / Offer</option>
                                            <option value="local_shipping_rounded" @selected(($ben['icon'] ?? '') === 'local_shipping_rounded')>🚚 Free Shipping</option>
                                            <option value="eco_rounded" @selected(($ben['icon'] ?? '') === 'eco_rounded')>🌱 Fresh / Organic</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold mb-1">Title</label>
                                        <input type="text" name="benefits[{{ $bIdx }}][title]" class="form-control form-control-sm" value="{{ $ben['title'] ?? '' }}" placeholder="10-minute delivery">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold mb-1">Subtitle</label>
                                        <input type="text" name="benefits[{{ $bIdx }}][subtitle]" class="form-control form-control-sm" value="{{ $ben['subtitle'] ?? '' }}" placeholder="Free delivery on ₹149+">
                                    </div>
                                    <div class="col-md-1 text-end pt-3">
                                        <button type="button" class="btn btn-sm btn-outline-danger border-0 btn-remove-benefit"><i class="bi bi-trash3"></i></button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const serviceSelect = document.getElementById('home_section_service_type');
    const typeSelect = document.getElementById('section_type');
    const sourceSelect = document.getElementById('data_source');
    const contentTargetSelect = document.getElementById('content_target');
    const blocks = document.querySelectorAll('[data-config-block]');

    // MaxxSaver / Saver Pass catalogue product filters
    document.querySelectorAll('[data-catalog-filter]').forEach((input) => {
        const key = input.dataset.catalogFilter;
        const select = document.querySelector(`[data-catalog-select="${key}"]`);
        if (!select) return;
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            Array.from(select.options).forEach((opt) => {
                if (!opt.value) return;
                opt.hidden = q !== '' && !(opt.dataset.label || opt.textContent).toLowerCase().includes(q) && !opt.selected;
            });
        });
    });
    const menuSelect = document.querySelector('[data-menu-item-select]');
    const menuCategoryFilter = document.querySelector('[data-menu-filter="category"]');
    const menuSubcategoryFilter = document.querySelector('[data-menu-filter="subcategory"]');
    const menuSearchFilter = document.querySelector('[data-menu-filter="search"]');
    const heroMediaField = document.querySelector('[data-hero-media-field]');
    const promoCardStyleFields = document.querySelectorAll('[data-promo-card-style-field]');
    const sectionLimit = document.querySelector('[data-section-limit]');
    let previousSectionType = typeSelect?.value || 'restaurant_grid';
    const globalCategories = @json($globalCategoryPayload);

    serviceSelect?.addEventListener('change', function () {
        if (serviceSelect.dataset.createMode !== '1') return;
        const url = new URL(@json(route('admin.home-sections.create')), window.location.origin);
        url.searchParams.set('service_type', serviceSelect.value);
        window.location.assign(url.toString());
    });

    const blockMap = {
        banner_carousel: {
            auto: [],
            manual: ['banner_ids'],
        },
        restaurant_grid: {
            auto: ['restaurant_scope'],
            manual: ['restaurant_ids'],
        },
        custom_section: {
            auto: ['restaurant_scope'],
            manual: ['restaurant_ids', 'banner_ids', 'global_category_ids'],
        },
        cuisine_grid: {
            auto: ['global_category_ids'],
            manual: ['global_category_ids'],
        },
        featured_restaurants: {
            auto: ['restaurant_scope'],
            manual: ['restaurant_ids'],
        },
        recommended_for_you: {
            auto: ['restaurant_scope'],
            manual: ['restaurant_ids'],
        },
        nearby_restaurants: {
            auto: [],
            manual: [],
        },
        popular_restaurants: {
            auto: ['restaurant_scope'],
            manual: ['restaurant_ids'],
        },
        new_arrivals: {
            auto: ['restaurant_scope'],
            manual: ['restaurant_ids'],
        },
        trending_near_you: {
            auto: ['restaurant_scope'],
            manual: ['restaurant_ids'],
        },
        popular_dishes: {
            auto: [],
            manual: ['menu_item_ids'],
        },
        best_deals_rail: {
            auto: [],
            manual: ['menu_item_ids'],
            auto: ['global_category_ids'],
            manual: ['global_category_ids', 'menu_item_ids'],
        },
        price_filter_cards: {
            auto: ['price_filter_cards_builder'],
            manual: ['price_filter_cards_builder'],
        },
        discount_promo_cards: {
            auto: ['discount_promo_cards_builder'],
            manual: ['discount_promo_cards_builder'],
        },
        admin_offers: {
            auto: [],
            manual: ['promotion_ids'],
        },
        home_promo: {
            auto: [],
            manual: ['home_promo_ids'],
        },
        promo_banner: {
            auto: [],
            manual: ['home_promo_ids'],
        },
        shop_by_brand: {
            auto: [],
            manual: [serviceSelect?.value !== 'food' ? 'brand_ids' : 'restaurant_ids'],
        },
        max_saver: {
            auto: ['max_saver_builder'],
            manual: ['max_saver_builder'],
        },
        saver_pass: {
            auto: ['saver_pass_builder'],
            manual: ['saver_pass_builder'],
        },
        order_again: {
            auto: ['order_again_builder'],
            manual: ['order_again_builder'],
        },
        benefits_strip: {
            auto: ['benefits_strip_builder'],
            manual: ['benefits_strip_builder'],
        },
        prescription_banner: {
            auto: ['prescription_banner_builder'],
            manual: ['prescription_banner_builder'],
        },
        flash_sale: {
            auto: ['global_category_ids'],
            manual: ['menu_item_ids', 'global_category_ids'],
        },
    };

    const storeSectionTypes = [
        'restaurant_grid',
        'featured_restaurants',
        'recommended_for_you',
        'popular_restaurants',
        'new_arrivals',
        'trending_near_you',
    ];

    const productSectionTypes = [
        'popular_dishes',
        'flash_sale',
        'best_deals_rail',
    ];

    const syncBlocks = () => {
        const selectedType = typeSelect?.value || 'restaurant_grid';
        const selectedSource = sourceSelect?.value || 'auto';
        const selectedTarget = contentTargetSelect?.value || 'auto';
        const target = selectedTarget !== 'auto'
            ? selectedTarget
            : (productSectionTypes.includes(selectedType) ? 'products' : (storeSectionTypes.includes(selectedType) ? 'stores' : 'auto'));
        const visible = [...((blockMap[selectedType] && blockMap[selectedType][selectedSource]) || [])];

        if (selectedType === 'custom_section' || storeSectionTypes.includes(selectedType) || productSectionTypes.includes(selectedType)) {
            if (selectedSource === 'auto') {
                if (target === 'products') {
                    const index = visible.indexOf('restaurant_scope');
                    if (index !== -1) visible.splice(index, 1);
                } else if (target === 'stores' && !visible.includes('restaurant_scope') && selectedType !== 'popular_dishes') {
                    visible.push('restaurant_scope');
                }
            }

            if (selectedSource === 'manual') {
                if (target === 'products') {
                    ['restaurant_ids', 'banner_ids'].forEach((name) => {
                        const index = visible.indexOf(name);
                        if (index !== -1) visible.splice(index, 1);
                    });
                    if (!visible.includes('menu_item_ids')) visible.push('menu_item_ids');
                    if (!visible.includes('global_category_ids')) visible.push('global_category_ids');
                } else if (target === 'stores') {
                    ['menu_item_ids', 'global_category_ids'].forEach((name) => {
                        const index = visible.indexOf(name);
                        if (index !== -1) visible.splice(index, 1);
                    });
                    if (!visible.includes('restaurant_ids')) visible.push('restaurant_ids');
                }
            }
        }
        heroMediaField?.classList.toggle('d-none', !['hero_banner', 'promo_banner'].includes(selectedType));
        const showPromoCardStyle = ['cuisine_grid', 'home_promo', 'custom_section'].includes(selectedType);
        promoCardStyleFields.forEach((field) => field.classList.toggle('d-none', !showPromoCardStyle));
        if (selectedType === 'recommended_for_you' &&
            previousSectionType !== 'recommended_for_you' &&
            sectionLimit && sectionLimit.value === '8') {
            sectionLimit.value = '12';
        }
        previousSectionType = selectedType;

        blocks.forEach((block) => {
            const isVisible = visible.includes(block.dataset.configBlock);
            block.classList.toggle('d-none', !isVisible);

            if (block.dataset.configBlock === 'global_category_ids') {
                block.querySelectorAll('select, input, textarea').forEach((input) => {
                    input.disabled = !isVisible;
                });
            }
        });
    };

    typeSelect?.addEventListener('change', syncBlocks);
    sourceSelect?.addEventListener('change', syncBlocks);
    contentTargetSelect?.addEventListener('change', syncBlocks);
    syncBlocks();

    const brandSelect = document.querySelector('[data-brand-select]');
    const brandThumbnailRows = document.querySelectorAll('[data-brand-thumbnail-row]');
    const syncBrandThumbnailRows = () => {
        const selected = new Set(Array.from(brandSelect?.selectedOptions || []).map((option) => option.value));
        brandThumbnailRows.forEach((row) => {
            row.classList.toggle('d-none', !selected.has(row.dataset.brandId));
        });
    };
    brandSelect?.addEventListener('change', syncBrandThumbnailRows);
    syncBrandThumbnailRows();

    const menuOptions = Array.from(menuSelect?.options || []).filter((option) => option.value);

    function selectedValues(select) {
        return Array.from(select?.selectedOptions || [])
            .map((option) => option.value)
            .filter((value) => value !== '');
    }

    function fillMenuFilters() {
        if (!menuCategoryFilter || !menuSubcategoryFilter) {
            return;
        }

        const categories = globalCategories.length
            ? globalCategories.map((category) => category.name)
            : [...new Set(menuOptions.map((option) => option.dataset.category || 'Uncategorized'))].sort();

        categories.forEach((category) => {
            const option = document.createElement('option');
            option.value = category;
            option.textContent = category;
            menuCategoryFilter.appendChild(option);
        });

        syncMenuSubcategories();
    }

    function syncMenuSubcategories() {
        if (!menuSubcategoryFilter) {
            return;
        }

        const current = selectedValues(menuSubcategoryFilter);
        const categories = selectedValues(menuCategoryFilter);
        const subcategories = categories.length && globalCategories.length
            ? globalCategories
                .filter((category) => categories.includes(category.name))
                .flatMap((category) => (category.subcategories || []).map((subcategory) => subcategory.name))
            : [...new Set(menuOptions
                .filter((option) => !categories.length || categories.includes(option.dataset.category))
                .map((option) => option.dataset.subcategory || '')
                .filter(Boolean))]
                .sort();

        menuSubcategoryFilter.innerHTML = '';
        subcategories.forEach((subcategory) => {
            const option = document.createElement('option');
            option.value = subcategory;
            option.textContent = subcategory;
            option.selected = current.includes(subcategory);
            menuSubcategoryFilter.appendChild(option);
        });
    }

    function syncMenuItems() {
        const categories = selectedValues(menuCategoryFilter);
        const subcategories = selectedValues(menuSubcategoryFilter);
        const search = (menuSearchFilter?.value || '').trim().toLowerCase();

        menuOptions.forEach((option) => {
            const matchesCategory = !categories.length || categories.includes(option.dataset.category);
            const matchesSubcategory = !subcategories.length || subcategories.includes(option.dataset.subcategory);
            const text = `${option.dataset.name || ''} ${option.dataset.category || ''} ${option.dataset.subcategory || ''}`.toLowerCase();
            const matchesSearch = !search || text.includes(search);
            option.hidden = !(matchesCategory && matchesSubcategory && matchesSearch);
        });
    }

    menuCategoryFilter?.addEventListener('change', () => {
        syncMenuSubcategories();
        syncMenuItems();
    });
    menuSubcategoryFilter?.addEventListener('change', syncMenuItems);
    menuSearchFilter?.addEventListener('input', syncMenuItems);
    fillMenuFilters();
    syncMenuItems();

    // Price Filter Cards Repeater
    const priceCardsContainer = document.getElementById('price-cards-container');
    const btnAddPriceCard = document.getElementById('btn-add-price-card');

    btnAddPriceCard?.addEventListener('click', function () {
        const nextIndex = priceCardsContainer.querySelectorAll('.price-card-item').length;
        const catOpts = document.getElementById('category-options-template')?.innerHTML || '<option value="">All Categories</option>';
        const cardHtml = `
            <div class="card border rounded-3 p-3 bg-light shadow-sm price-card-item" data-card-index="${nextIndex}">
                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                    <span class="fw-bold text-dark"><i class="bi bi-gift text-warning me-1"></i> Card #<span class="card-num">${nextIndex + 1}</span></span>
                    <button type="button" class="btn btn-sm btn-outline-danger border-0 btn-remove-card"><i class="bi bi-trash3"></i> Remove</button>
                </div>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Prefix / Title</label>
                        <input type="text" name="cards[${nextIndex}][title]" class="form-control form-control-sm" value="SHOP FOR" placeholder="SHOP FOR">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Price Display Label</label>
                        <input type="text" name="cards[${nextIndex}][price_range_label]" class="form-control form-control-sm" value="" placeholder="₹2000 to ₹3999">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Subtitle / Reward Badge</label>
                        <input type="text" name="cards[${nextIndex}][subtitle]" class="form-control form-control-sm" value="& GET GIFT AT ₹1" placeholder="& GET GIFT AT ₹1">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Min Price (₹)</label>
                        <input type="number" name="cards[${nextIndex}][min_price]" class="form-control form-control-sm" value="" placeholder="2000" min="0">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Max Price (₹) <span class="text-muted fw-normal">(blank = +)</span></label>
                        <input type="number" name="cards[${nextIndex}][max_price]" class="form-control form-control-sm" value="" placeholder="3999" min="0">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Target Category <span class="text-muted fw-normal">(Optional)</span></label>
                        <select name="cards[${nextIndex}][category_id]" class="form-select form-select-sm">
                            ${catOpts}
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">BG Color</label>
                        <input type="color" name="cards[${nextIndex}][bg_color]" class="form-control form-control-sm form-control-color w-100" value="#FFFBEB">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Card Icon / 3D Image</label>
                        <input type="file" name="cards[${nextIndex}][image]" class="form-control form-control-sm" accept="image/*">
                    </div>
                </div>
            </div>
        `;
        priceCardsContainer.insertAdjacentHTML('beforeend', cardHtml);
    });

    // Discount Promo Cards Repeater
    const discountCardsContainer = document.getElementById('discount-cards-container');
    const btnAddDiscountCard = document.getElementById('btn-add-discount-card');

    btnAddDiscountCard?.addEventListener('click', function () {
        const nextIndex = discountCardsContainer.querySelectorAll('.discount-card-item').length;
        const promoOpts = document.getElementById('promo-options-template')?.innerHTML || '<option value="">-- None (Filter by Min Discount %) --</option>';
        const catOpts = document.getElementById('category-options-template')?.innerHTML || '<option value="">All Categories</option>';
        const cardHtml = `
            <div class="card border rounded-3 p-3 bg-light shadow-sm discount-card-item" data-card-index="${nextIndex}">
                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                    <span class="fw-bold text-dark"><i class="bi bi-lightning-charge text-danger me-1"></i> Promo Card #<span class="card-num">${nextIndex + 1}</span></span>
                    <button type="button" class="btn btn-sm btn-outline-danger border-0 btn-remove-card"><i class="bi bi-trash3"></i> Remove</button>
                </div>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Headline</label>
                        <input type="text" name="cards[${nextIndex}][headline]" class="form-control form-control-sm" value="50% OFF" placeholder="50% OFF">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Subtitle</label>
                        <input type="text" name="cards[${nextIndex}][subtitle]" class="form-control form-control-sm" value="ON POPULAR BRANDS" placeholder="ON POPULAR BRANDS">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Min Discount %</label>
                        <input type="number" name="cards[${nextIndex}][min_discount]" class="form-control form-control-sm" value="50" placeholder="50" min="1" max="100">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Color / Gradient Theme</label>
                        <div class="input-group input-group-sm">
                            <input type="color" name="cards[${nextIndex}][bg_color]" class="form-control form-control-color" value="#7C3AED" title="Choose card color">
                            <select class="form-select form-select-sm" onchange="this.previousElementSibling.value=this.value">
                                <option value="#7C3AED">Violet</option>
                                <option value="#EA580C">Orange</option>
                                <option value="#2563EB">Blue</option>
                                <option value="#059669">Emerald</option>
                                <option value="#DB2777">Pink</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Map Existing Promo <span class="text-muted fw-normal">(Optional)</span></label>
                        <select name="cards[${nextIndex}][promo_id]" class="form-select form-select-sm">
                            ${promoOpts}
                        </select>
                        <div class="form-text small">If mapped, clicking this card in the app displays products for this promo.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Target Category <span class="text-muted fw-normal">(Optional)</span></label>
                        <select name="cards[${nextIndex}][category_id]" class="form-select form-select-sm">
                            ${catOpts}
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Card 3D Icon / Image</label>
                        <input type="file" name="cards[${nextIndex}][image]" class="form-control form-control-sm" accept="image/*">
                    </div>
                </div>
            </div>
        `;
        discountCardsContainer.insertAdjacentHTML('beforeend', cardHtml);
    });

    // Benefit Badges Repeater
    const benefitsContainer = document.getElementById('benefits-container');
    const btnAddBenefitItem = document.getElementById('btn-add-benefit-item');

    btnAddBenefitItem?.addEventListener('click', function () {
        const nextIndex = benefitsContainer.querySelectorAll('.benefit-item-row').length;
        const html = `
            <div class="card border p-2 bg-white rounded-3 shadow-none benefit-item-row" data-benefit-index="${nextIndex}">
                <div class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-1">Icon Type</label>
                        <select name="benefits[${nextIndex}][icon]" class="form-select form-select-sm">
                            <option value="bolt_rounded">⚡ Lightning / Bolt</option>
                            <option value="verified_rounded">🛡️ Verified / Quality</option>
                            <option value="local_offer_rounded">🏷️ Best Price / Offer</option>
                            <option value="local_shipping_rounded">🚚 Free Shipping</option>
                            <option value="eco_rounded">🌱 Fresh / Organic</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">Title</label>
                        <input type="text" name="benefits[${nextIndex}][title]" class="form-control form-control-sm" placeholder="10-minute delivery">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">Subtitle</label>
                        <input type="text" name="benefits[${nextIndex}][subtitle]" class="form-control form-control-sm" placeholder="Free delivery on ₹149+">
                    </div>
                    <div class="col-md-1 text-end pt-3">
                        <button type="button" class="btn btn-sm btn-outline-danger border-0 btn-remove-benefit"><i class="bi bi-trash3"></i></button>
                    </div>
                </div>
            </div>
        `;
        benefitsContainer.insertAdjacentHTML('beforeend', html);
    });

    // Delegate remove buttons
    document.addEventListener('click', function (e) {
        const removeBtn = e.target.closest('.btn-remove-card, .btn-remove-deal, .btn-remove-staple, .btn-remove-benefit');
        if (!removeBtn) return;
        const row = removeBtn.closest('.price-card-item, .discount-card-item, .deal-item-row, .staple-item-row, .benefit-item-row');
        if (row) {
            const container = row.parentElement;
            row.remove();
            container.querySelectorAll('.price-card-item, .discount-card-item').forEach((item, idx) => {
                const numSpan = item.querySelector('.card-num');
                if (numSpan) numSpan.textContent = idx + 1;
            });
        }
    });
});
</script>

