<?php
    $model = $section['model'];
    $config = is_array($section['config'] ?? null) ? $section['config'] : [];
    $items = collect($section['items'] ?? []);
    $sectionType = (string) ($model->section_type ?? '');
    $layoutVariant = (string) ($config['layout_variant'] ?? '');
    $columns = max(2, (int) ($config['grid_columns_desktop'] ?? 6));
    $mobileColumns = max(1, (int) ($config['grid_columns_mobile'] ?? 2));
    $sectionQuery = array_filter([
        'zone' => $selectedZone?->slug,
        'service' => $selectedService ?? null,
    ]);

    $effectiveVariant = match (true) {
        in_array($layoutVariant, ['hero', 'banner'], true) => 'banner',
        in_array($layoutVariant, ['scroller', 'product_rail'], true) => 'product_grid',
        in_array($layoutVariant, ['store_rail'], true) => 'store_rail',
        in_array($layoutVariant, ['category_grid'], true) => 'category_grid',
        in_array($layoutVariant, ['subcategory_chips'], true) => 'subcategory_chips',
        in_array($layoutVariant, ['combo_offer'], true) => 'combo_offer',
        in_array($sectionType, ['hero_banner', 'banner_strip'], true) => 'banner',
        $sectionType === 'category_grid' => 'category_grid',
        in_array($sectionType, ['store_grid', 'store_scroller'], true) => 'store_rail',
        in_array($sectionType, ['product_grid', 'product_scroller'], true) => 'product_grid',
        default => $layoutVariant ?: 'grid',
    };

    $renderMode = match (true) {
        in_array($effectiveVariant, ['category_grid', 'subcategory_chips'], true) => 'categories',
        $effectiveVariant === 'combo_offer' => 'combo',
        in_array($sectionType, ['product_grid', 'product_scroller'], true) => 'products',
        in_array($sectionType, ['store_grid', 'store_scroller'], true) || $effectiveVariant === 'store_rail' => 'stores',
        $sectionType === 'coupon_grid' => 'coupons',
        $sectionType === 'feature_strip' => 'features',
        in_array($sectionType, ['hero_banner', 'banner_strip'], true) => 'banners',
        default => 'generic',
    };

    $ctaLink = $config['cta_link'] ?? null;
    if (! $ctaLink) {
        $ctaLink = match (true) {
            $model->category !== null => route('storefront.categories.show', ['category' => $model->category] + $sectionQuery),
            $model->store !== null => route('storefront.stores.show', ['store' => $model->store] + $sectionQuery),
            default => route('storefront.search', $sectionQuery),
        };
    }

    $showHeader = ! ($renderMode === 'banners' && $sectionType === 'hero_banner');
    $gridStyle = '--desktop-cols: '.$columns.'; --mobile-cols: '.$mobileColumns.';';
    $lottieUrl = (string) ($config['lottie_url'] ?? '');
    $lottieResolvedUrl = $lottieUrl !== '' ? (\App\Support\StorefrontPresenter::mediaUrl($lottieUrl) ?: $lottieUrl) : '';
    $lottiePlacement = (string) ($config['lottie_placement'] ?? 'top');
    $lottieOpacity = max(0, min(100, (int) ($config['lottie_opacity'] ?? 100)));
    $sectionToken = (string) ($section['token'] ?? '');
    $sectionSource = (string) ($section['source'] ?? $config['source'] ?? 'system');
    $homeSectionId = (string) ($section['home_section_id'] ?? $config['home_section_id'] ?? '');
    $sectionStyle = is_array($section['style'] ?? null) ? $section['style'] : [];
    $sectionBgColor = $sectionStyle['background_color'] ?? $config['background_color'] ?? null;
    $sectionBgOpacity = max(0, min(1, (float) ($sectionStyle['background_opacity'] ?? $config['background_opacity'] ?? 0.88)));
    $sectionBgImageRaw = $sectionStyle['background_image_url'] ?? $sectionStyle['background_image'] ?? $config['background_image_url'] ?? $config['background_image'] ?? null;
    $sectionBgImage = filled($sectionBgImageRaw) ? (\App\Support\StorefrontPresenter::mediaUrl($sectionBgImageRaw) ?: $sectionBgImageRaw) : null;
    $sectionBgImageCss = is_string($sectionBgImage) ? str_replace("'", "\\'", $sectionBgImage) : null;
    $sectionHasBackgroundArt = filled($sectionBgImageCss);
    $sectionStyleAttr = collect([
        $sectionBgColor && $sectionHasBackgroundArt ? '--sf-custom-section-bg: '.$sectionBgColor : null,
        $sectionBgImageCss ? '--sf-custom-section-bg-image: url(\''.$sectionBgImageCss.'\')' : null,
        $sectionHasBackgroundArt ? '--sf-custom-section-bg-opacity: '.$sectionBgOpacity : null,
    ])->filter()->implode('; ');
?>

@once
<style>
            .sf-dynamic-section--art { position: relative; overflow: hidden; padding: 24px 18px 28px; background: var(--sf-custom-section-bg, transparent); }
            .sf-dynamic-section--art::before { content: ''; position: absolute; inset: 0; z-index: 0; background-image: var(--sf-custom-section-bg-image, none); background-size: cover; background-position: center; background-repeat: no-repeat; opacity: var(--sf-custom-section-bg-opacity, .88); pointer-events: none; }
            .sf-dynamic-section--art > * { position: relative; z-index: 1; }
            .sf-dynamic-section--art .sf-front-section__head, .sf-dynamic-section--art .sf-app-section__head, .sf-dynamic-section--art .sf-v3-section__head { margin-top: 0; }
            @media (max-width: 640px) { .sf-dynamic-section--art { padding: 22px 14px 24px; } }
</style>
@endonce

<section class="sf-front-section sf-app-section sf-dynamic-section<?= $sectionHasBackgroundArt ? ' sf-dynamic-section--art' : '' ?> sf-v3-section sf-v3-section--<?= e($effectiveVariant) ?>" data-section-type="<?= e($sectionType) ?>" data-layout-variant="<?= e($effectiveVariant) ?>" data-section-source="<?= e($sectionSource) ?>" data-section-token="<?= e($sectionToken) ?>" <?= $homeSectionId !== '' ? 'data-home-section-id="'.e($homeSectionId).'"' : '' ?> <?= $sectionStyleAttr !== '' ? 'style="'.e($sectionStyleAttr).'"' : '' ?>>
    <?php if ($renderMode !== 'banners' && $lottieUrl !== '' && in_array($lottiePlacement, ['top', 'background'], true)): ?>
        <lottie-player class="sf-section-lottie sf-section-lottie--<?= e($lottiePlacement) ?>" src="<?= e($lottieResolvedUrl) ?>" background="transparent" speed="1" loop autoplay style="--lottie-opacity: <?= e($lottieOpacity / 100) ?>"></lottie-player>
    <?php endif; ?>
    <?php if ($showHeader): ?>
        <div class="sf-front-section__head sf-app-section__head sf-v3-section__head">
            <div>
                <h2><?= e($model->title) ?></h2>
                <?php if ($model->subtitle): ?>
                    <p><?= e($model->subtitle) ?></p>
                <?php endif; ?>
            </div>
            <?php if (($config['cta_label'] ?? null) !== null && $config['cta_label'] !== ''): ?>
                <a href="<?= e($ctaLink ?: '#') ?>" class="sf-front-section__cta"><?= e($config['cta_label']) ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php switch ($renderMode):
        case 'categories': ?>
            <div class="sf-home-category-grid sf-home-category-grid--dynamic <?= $effectiveVariant === 'subcategory_chips' ? 'is-chip-rail' : '' ?>" data-section-grid="categories" style="<?= e($gridStyle) ?>">
                <?php foreach ($items as $category):
                    $categoryImage = \App\Support\StorefrontPresenter::categoryImage($category);
                    $categoryName = (string) ($category->name ?? '');
                    $categoryBgColor = data_get($category, 'card_background_color');
                    $categoryTextColor = data_get($category, 'card_text_color');
                    $categoryBgImage = data_get($category, 'card_background_image_url') ?: \App\Support\StorefrontPresenter::categoryCardBackgroundImage($category);
                    $categoryBgImageCss = is_string($categoryBgImage) ? str_replace("'", "\\'", $categoryBgImage) : null;
                    $categoryHasCardBg = filled($categoryBgColor) || filled($categoryBgImageCss);
                    $categoryCardStyle = collect([
                        $categoryBgColor ? '--fm-cat-card-bg: '.$categoryBgColor : null,
                        $categoryTextColor ? '--fm-cat-card-text: '.$categoryTextColor : null,
                        $categoryBgImageCss ? '--fm-cat-card-bg-image: url(\''.$categoryBgImageCss.'\')' : null,
                        $categoryBgColor ? 'background-color: '.$categoryBgColor.' !important' : null,
                        $categoryBgImageCss ? 'background-image: url(\''.$categoryBgImageCss.'\') !important' : null,
                        $categoryHasCardBg ? 'background-position: center center !important' : null,
                        $categoryHasCardBg ? 'background-size: cover !important' : null,
                        $categoryHasCardBg ? 'background-repeat: no-repeat !important' : null,
                    ])->filter()->implode('; ');
                ?>
                    <a href="<?= e(route('storefront.categories.show', ['category' => $category] + $sectionQuery)) ?>" class="sf-home-category-tile<?= $categoryHasCardBg ? ' has-admin-card-bg' : '' ?>" <?= $categoryCardStyle !== '' ? 'style="'.e($categoryCardStyle).'"' : '' ?>>
                        <div class="sf-home-category-tile__top">
                            <?php if ($categoryImage): ?>
                                <img src="<?= e($categoryImage) ?>" alt="" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false;">
                                <span class="sf-home-category-tile__fallback" hidden><?= e(Str::upper(Str::substr($categoryName, 0, 1))) ?></span>
                            <?php else: ?>
                                <span class="sf-home-category-tile__fallback"><?= e(Str::upper(Str::substr($categoryName, 0, 1))) ?></span>
                            <?php endif; ?>
                        </div>
                        <span><?= e($categoryName) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php break; ?>

        <?php case 'combo': ?>
            <div class="sf-combo-rail" data-section-grid="combo-products">
                <?php foreach ($items->chunk(2) as $combo):
                    if ($combo->count() < 2) {
                        continue;
                    }
                    $comboPrice = $combo->sum(function ($product) {
                        $variant = $product->variants->firstWhere('is_default', true) ?: $product->variants->first();
                        return (float) ($variant?->price ?? $product->base_price ?? 0);
                    });
                    $comboSavings = match ($config['combo_discount_type'] ?? 'none') {
                        'fixed' => \App\Support\StorefrontPresenter::money((float) ($config['combo_discount_value'] ?? 0)),
                        'percentage' => rtrim(rtrim(number_format((float) ($config['combo_discount_value'] ?? 0), 1), '0'), '.') . '% OFF',
                        default => '',
                    };
                ?>
                    <article class="sf-combo-card">
                        <div class="sf-combo-card__badge"><?= e($config['combo_badge'] ?? 'Combo Offer') ?></div>
                        <?php if ($comboSavings !== ''): ?>
                            <div class="sf-combo-card__saving"><?= e($comboSavings) ?></div>
                        <?php endif; ?>
                        <div class="sf-combo-card__media">
                            <?php foreach ($combo->values() as $index => $product):
                                $productImage = \App\Support\StorefrontPresenter::productImage($product);
                                $productName = (string) ($product->name ?? '');
                            ?>
                                <a href="<?= e(route('storefront.products.show', ['product' => $product] + $sectionQuery)) ?>">
                                    <?php if ($productImage): ?>
                                        <img src="<?= e($productImage) ?>" alt="<?= e($productName) ?>" loading="lazy">
                                    <?php else: ?>
                                        <span><?= e(Str::upper(Str::substr($productName, 0, 1))) ?></span>
                                    <?php endif; ?>
                                </a>
                                <?php if ($index === 0): ?>
                                    <b>+</b>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                        <h3><?= e($combo->pluck('name')->join(' + ')) ?></h3>
                        <strong><?= e(\App\Support\StorefrontPresenter::money($comboPrice)) ?></strong>
                        <?php if (($config['combo_helper_text'] ?? '') !== ''): ?>
                            <p><?= e($config['combo_helper_text']) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php break; ?>

        <?php case 'products': ?>
            <div class="sf-home-product-grid sf-home-product-grid--two-row" data-section-grid="products" style="<?= e($gridStyle) ?>">
                <?php foreach ($items->take(6) as $product): ?>
                    <?= $__env->make('storefront.partials.product-card', array_merge(get_defined_vars(), ['product' => $product]))->render(); ?>
                <?php endforeach; ?>
            </div>
            <?php break; ?>

        <?php case 'stores': ?>
            <div class="sf-home-store-grid sf-home-store-grid--nearby" data-section-grid="stores" style="<?= e($gridStyle) ?>">
                <?php foreach ($items->take(6) as $store): ?>
                    <?= $__env->make('storefront.partials.store-card', array_merge(get_defined_vars(), ['store' => $store]))->render(); ?>
                <?php endforeach; ?>
            </div>
            <?php break; ?>

        <?php case 'coupons': ?>
            <div class="sf-offer-grid sf-offer-grid--dynamic" data-section-grid="offers" style="<?= e($gridStyle) ?>">
                <?php foreach ($items as $coupon): ?>
                    <article class="sf-offer-card">
                        <div class="sf-offer-card__icon">%</div>
                        <div class="sf-offer-card__copy">
                            <strong><?= e(\App\Support\StorefrontPresenter::couponDiscountLabel($coupon, 'Instant Discount', true)) ?></strong>
                            <p><?= e(\App\Support\StorefrontPresenter::couponMinimumLabel($coupon)) ?></p>
                            <span>Code: <?= e(data_get($coupon, 'code', 'OFFER')) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php break; ?>

        <?php case 'features': ?>
            <div class="sf-feature-strip" data-section-grid="features" style="<?= e($gridStyle) ?>">
                <?php foreach ($items as $feature):
                    $featureIcon = (string) data_get($feature, 'icon', 'bolt');
                    $featureTitle = (string) data_get($feature, 'title', '');
                    $featureSubtitle = (string) data_get($feature, 'subtitle', '');
                    $featureIconSvg = match ($featureIcon) {
                        'box' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Zm0 0v18m8-13.5-8 4.5-8-4.5" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/></svg>',
                        'tag' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13 11 22l-8-8V4h10l7 7Z" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/><circle cx="8.5" cy="8.5" r="1.5" fill="currentColor"/></svg>',
                        'shield' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 7 3v6c0 4.2-2.7 7.8-7 9-4.3-1.2-7-4.8-7-9V6l7-3Z" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/></svg>',
                        default => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2 4 14h6l-1 8 9-12h-6l1-8Z" fill="currentColor"/></svg>',
                    };
                ?>
                    <article class="sf-feature-chip">
                        <span class="sf-feature-chip__icon"><?= $featureIconSvg ?></span>
                        <div class="sf-feature-chip__copy">
                            <strong><?= e($featureTitle) ?></strong>
                            <?php if ($featureSubtitle !== ''): ?>
                                <span><?= e($featureSubtitle) ?></span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php break; ?>

        <?php case 'banners': ?>
            <?php
                $bannerCount = $items->count();
                $bannerLayoutClass = $bannerCount === 1 ? 'is-single' : ($bannerCount === 2 ? 'is-double' : 'is-carousel');
            ?>
            <div class="sf-premium-banner-shell <?= e($bannerLayoutClass) ?>" data-premium-banner-shell>
                <div class="sf-mini-banner-grid sf-mini-banner-grid--dynamic sf-premium-banner-grid <?= $sectionType === 'hero_banner' ? 'sf-mini-banner-grid--hero' : '' ?> <?= e($bannerLayoutClass) ?>" data-section-grid="banners" data-banner-count="<?= e($bannerCount) ?>" data-banner-layout="<?= e($bannerLayoutClass) ?>" data-premium-banner-carousel="<?= $bannerLayoutClass === 'is-carousel' ? 'true' : 'false' ?>" style="<?= e($gridStyle) ?>">
                    <?php foreach ($items as $sectionBanner):
                        $bannerTitle = (string) data_get($sectionBanner, 'title', '');
                        $bannerSubtitle = (string) data_get($sectionBanner, 'subtitle', '');
                        $bannerRedirectType = (string) data_get($sectionBanner, 'redirect_type', '');
                        $bannerRedirectSlug = (string) (data_get($sectionBanner, 'redirect_slug') ?: data_get($sectionBanner, 'redirect_id') ?: '');
                        $bannerUrl = match ($bannerRedirectType) {
                            'product' => $bannerRedirectSlug !== '' ? route('storefront.products.show', ['product' => $bannerRedirectSlug] + $sectionQuery) : '#',
                            'category' => $bannerRedirectSlug !== '' ? route('storefront.categories.show', ['category' => $bannerRedirectSlug] + $sectionQuery) : '#',
                            'store' => $bannerRedirectSlug !== '' ? route('storefront.stores.show', ['store' => $bannerRedirectSlug] + $sectionQuery) : '#',
                            'url' => data_get($sectionBanner, 'redirect_url') ?: '#',
                            default => data_get($sectionBanner, 'redirect_url') ?: '#',
                        };
                        $bannerImage = \App\Support\StorefrontPresenter::mediaUrl(data_get($sectionBanner, 'image'));
                        $bannerMobileImage = \App\Support\StorefrontPresenter::mediaUrl(data_get($sectionBanner, 'meta.mobile_image'));
                        $bannerLottieUrl = (string) data_get($sectionBanner, 'meta.lottie_json', '');
                        $bannerLottieResolvedUrl = $bannerLottieUrl !== ''
                            ? (\App\Support\StorefrontPresenter::mediaUrl($bannerLottieUrl) ?: $bannerLottieUrl)
                            : $lottieResolvedUrl;
                        $hasBannerMedia = $bannerImage || $bannerMobileImage || $bannerLottieResolvedUrl !== '';
                        $contentMode = Str::of((string) data_get($sectionBanner, 'meta.content_mode', $hasBannerMedia ? 'image_text' : 'text_only'))->lower()->replace('-', '_')->value();
                        $contentMode = in_array($contentMode, ['image', 'image_only', 'media_only'], true) ? 'image_only' : $contentMode;
                        $showText = $contentMode !== 'image_only';
                        $bannerImageLoading = $loop->first ? 'eager' : 'lazy';
                        $bannerFetchPriority = $loop->first ? 'high' : 'auto';
                    ?>
                        <a href="<?= e($bannerUrl) ?>" class="sf-mini-banner sf-premium-banner-card sf-mini-banner--<?= e($contentMode) ?> <?= $bannerLottieResolvedUrl !== '' ? 'has-lottie' : '' ?>" data-premium-banner-card>
                            <?php if ($bannerImage || $bannerMobileImage): ?>
                                <picture>
                                    <?php if ($bannerMobileImage): ?>
                                        <source media="(max-width: 767px)" srcset="<?= e($bannerMobileImage) ?>">
                                    <?php endif; ?>
                                    <img src="<?= e($bannerImage ?: $bannerMobileImage) ?>" alt="<?= e($bannerTitle ?: $model->title) ?>" loading="<?= e($bannerImageLoading) ?>" decoding="async" fetchpriority="<?= e($bannerFetchPriority) ?>">
                                </picture>
                            <?php endif; ?>
                            <?php if ($bannerLottieResolvedUrl !== ''): ?>
                                <lottie-player class="sf-banner-lottie sf-banner-lottie--<?= e($lottiePlacement) ?>" src="<?= e($bannerLottieResolvedUrl) ?>" data-lottie-src="<?= e($bannerLottieResolvedUrl) ?>" background="transparent" renderer="svg" speed="1" loop autoplay style="--lottie-opacity: <?= e($lottieOpacity / 100) ?>"></lottie-player>
                            <?php endif; ?>
                            <?php if ($showText): ?>
                                <div>
                                    <strong><?= e($bannerTitle ?: $model->title) ?></strong>
                                    <?php if ($bannerSubtitle !== ''): ?>
                                        <span><?= e($bannerSubtitle) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php if ($bannerCount > 2): ?>
                    <button type="button" class="sf-premium-banner-nav sf-premium-banner-nav--prev" data-premium-banner-prev aria-label="Previous banner">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4"/></svg>
                    </button>
                    <button type="button" class="sf-premium-banner-nav sf-premium-banner-nav--next" data-premium-banner-next aria-label="Next banner">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4"/></svg>
                    </button>
                    <div class="sf-premium-banner-dots" data-premium-banner-dots aria-label="Banner pagination">
                        <?php foreach ($items as $dotIndex => $sectionBanner): ?>
                            <button type="button" data-premium-banner-dot="<?= e($dotIndex) ?>" class="<?= $dotIndex === 0 ? 'is-active' : '' ?>" aria-label="Go to banner <?= e($dotIndex + 1) ?>"></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php break; ?>

        <?php default: ?>
            <div class="sf-generic-section-grid" data-section-grid="generic" style="<?= e($gridStyle) ?>">
                <?php foreach ($items as $item):
                    $itemTitle = (string) (data_get($item, 'title') ?: data_get($item, 'name') ?: $model->title);
                    $itemSubtitle = (string) (data_get($item, 'subtitle') ?: data_get($item, 'description') ?: '');
                    $itemImage = \App\Support\StorefrontPresenter::mediaUrl(data_get($item, 'image') ?: data_get($item, 'icon') ?: data_get($item, 'cover_image'));
                    $itemUrl = data_get($item, 'redirect_url') ?: data_get($item, 'url') ?: $ctaLink ?: '#';
                ?>
                    <a href="<?= e($itemUrl) ?>" class="sf-generic-section-card">
                        <?php if ($itemImage): ?>
                            <img src="<?= e($itemImage) ?>" alt="<?= e($itemTitle) ?>" loading="lazy">
                        <?php endif; ?>
                        <span><?= e($itemTitle) ?></span>
                        <?php if ($itemSubtitle !== ''): ?>
                            <small><?= e($itemSubtitle) ?></small>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
    <?php endswitch; ?>
    <?php if ($renderMode !== 'banners' && $lottieUrl !== '' && $lottiePlacement === 'bottom'): ?>
        <lottie-player class="sf-section-lottie sf-section-lottie--bottom" src="<?= e($lottieResolvedUrl) ?>" background="transparent" speed="1" loop autoplay style="--lottie-opacity: <?= e($lottieOpacity / 100) ?>"></lottie-player>
    <?php endif; ?>
</section>
