@extends('storefront.layout')

@section('title', ($pageTitle ?? trans_key('storefront.pageTitles.catalog')).' - '.config('app.name', 'HyperLocal'))
@section('body_class', 'sf-storefront-catalog-page')

@section('content')
<style>
/* ==========================================
   CATALOG PAGE - MATCHING HOME DESIGN
   ========================================== */
:root {
    --fm-primary: #08a126;
    --fm-primary-dark: #07851f;
    --fm-primary-light: #f2f8ef;
    --fm-primary-rgb: 8,161,38;
    --fm-secondary: #ff6b00;
    --fm-discount: #1b72e8;
    --fm-accent: #ffc107;
    --fm-bg: #f7f9f7;
    --fm-card-bg: #ffffff;
    --fm-text: #111820;
    --fm-text-secondary: #667085;
    --fm-text-light: #98a2ac;
    --fm-border: #e6eae7;
    --fm-shadow: none;
    --fm-shadow-lg: 0 8px 30px rgba(0,0,0,0.12);
    --fm-radius: 10px;
    --fm-radius-sm: 6px;
    --fm-radius-full: 9999px;
    --fm-transition: 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    --fm-safe-top: env(safe-area-inset-top, 0px);
    --fm-safe-bottom: env(safe-area-inset-bottom, 0px);
}

.fm-catalog-page {
    background: var(--fm-bg);
    min-height: 100vh;
    padding-bottom: calc(70px + var(--fm-safe-bottom));
    font-family: Inter, 'Nunito Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}

.fm-catalog-page * {
    box-sizing: border-box;
}

.fm-catalog-container {
    max-width: 480px;
    margin: 0 auto;
    padding: 0 12px;
}

.fm-catalog-breadcrumb {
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

.fm-catalog-breadcrumb::-webkit-scrollbar {
    display: none;
}

.fm-catalog-breadcrumb a {
    color: var(--fm-primary);
    text-decoration: none;
    white-space: nowrap;
}

.fm-catalog-breadcrumb a:hover {
    text-decoration: underline;
}

.fm-catalog-breadcrumb span {
    color: var(--fm-text-light);
    white-space: nowrap;
}

.fm-catalog-breadcrumb strong {
    font-weight: 600;
    color: var(--fm-text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.fm-catalog-hero {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 16px 18px;
    box-shadow: var(--fm-shadow);
    margin-bottom: 12px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
}

.fm-catalog-hero div span {
    font-size: 11px;
    color: var(--fm-text-light);
    text-transform: uppercase;
    letter-spacing: 0.3px;
    display: block;
}

.fm-catalog-hero div h1 {
    font-size: 20px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 2px 0 4px;
}

.fm-catalog-hero div p {
    font-size: 13px;
    color: var(--fm-text-secondary);
    margin: 0;
}

.fm-catalog-hero a {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-primary);
    text-decoration: none;
    flex-shrink: 0;
    padding-top: 2px;
}

.fm-catalog-hero a:hover {
    text-decoration: underline;
}

.fm-catalog-topbar {
    display: grid;
    gap: 10px;
    margin-bottom: 12px;
}
.fm-catalog-filters {
    display: flex;
    gap: 6px;
    padding: 6px 0 12px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}

.fm-catalog-filters::-webkit-scrollbar {
    display: none;
}

.fm-catalog-filters a {
    padding: 6px 14px;
    border-radius: var(--fm-radius-full);
    font-size: 12px;
    font-weight: 500;
    color: var(--fm-text-secondary);
    text-decoration: none;
    background: var(--fm-card-bg);
    border: 1px solid var(--fm-border);
    white-space: nowrap;
    transition: all var(--fm-transition);
}

.fm-catalog-filters a:active {
    transform: scale(0.95);
}

.fm-catalog-filters a.is-active {
    background: var(--fm-primary);
    color: white;
    border-color: var(--fm-primary);
}

.fm-catalog-banner-carousel {
    margin: 0 0 12px;
    overflow: hidden;
}

.fm-catalog-banner-track {
    display: grid;
    grid-auto-flow: column;
    grid-auto-columns: minmax(268px, 1fr);
    gap: 10px;
    overflow-x: auto;
    padding-bottom: 2px;
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
}

.fm-catalog-banner-track::-webkit-scrollbar {
    display: none;
}

.fm-catalog-banner-card {
    position: relative;
    min-height: 128px;
    overflow: hidden;
    border-radius: 14px;
    background: #111827;
    color: #ffffff;
    text-decoration: none;
    scroll-snap-align: start;
    box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12);
}

.fm-catalog-banner-card img,
.fm-catalog-banner-card lottie-player {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.fm-catalog-banner-card::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, rgba(15, 23, 42, 0.58), rgba(15, 23, 42, 0.08));
    pointer-events: none;
}

.fm-catalog-banner-card[data-image-only="true"]::after {
    display: none;
}

.fm-catalog-banner-copy {
    position: relative;
    z-index: 1;
    display: grid;
    gap: 4px;
    max-width: 68%;
    padding: 18px;
}

.fm-catalog-banner-copy strong {
    font-size: 18px;
    font-weight: 900;
    line-height: 1.1;
}

.fm-catalog-banner-copy span {
    font-size: 12px;
    font-weight: 700;
    line-height: 1.35;
    opacity: 0.9;
}

.fm-catalog-banner-dots {
    display: flex;
    justify-content: center;
    gap: 6px;
    padding-top: 8px;
}

.fm-catalog-banner-dots i {
    width: 6px;
    height: 6px;
    border-radius: 999px;
    background: #cbd5e1;
}

.fm-catalog-banner-dots i:first-child {
    width: 18px;
    background: var(--fm-primary);
}
.fm-catalog-section {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 14px 16px;
    box-shadow: var(--fm-shadow);
    margin-bottom: 12px;
}

.fm-catalog-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
}

.fm-catalog-section-head div h2 {
    font-size: 15px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0;
}

.fm-catalog-section-head div p {
    font-size: 12px;
    color: var(--fm-text-secondary);
    margin: 0;
}

.fm-catalog-chips {
    display: flex;
    gap: 8px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    padding: 2px 0;
}

.fm-catalog-chips::-webkit-scrollbar {
    display: none;
}

.fm-catalog-chips a {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px 6px 10px;
    border-radius: var(--fm-radius-full);
    background: var(--fm-bg);
    text-decoration: none;
    color: var(--fm-text);
    font-size: 12px;
    font-weight: 500;
    white-space: nowrap;
    transition: all var(--fm-transition);
    border: 1px solid transparent;
}

.fm-catalog-chips a:active {
    transform: scale(0.96);
}

.fm-catalog-chips a:hover {
    border-color: var(--fm-primary);
}

.fm-catalog-chips a span {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--fm-primary-light);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 11px;
    color: var(--fm-primary);
    overflow: hidden;
    flex-shrink: 0;
}

.fm-catalog-chips a span img {
    width: 18px;
    height: 18px;
    object-fit: contain;
}

.fm-catalog-products-row {
    display: block;
}

.fm-catalog-sidebar {
    display: none;
}

.fm-catalog-sidebar-list {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.fm-catalog-sidebar-link {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 10px 4px;
    border-radius: 10px;
    text-decoration: none;
    text-align: center;
    color: var(--fm-text);
    border-right: 3px solid transparent;
}

.fm-catalog-sidebar-link span {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    background: var(--fm-bg);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 13px;
    color: var(--fm-primary);
    overflow: hidden;
    flex-shrink: 0;
}

.fm-catalog-sidebar-link span img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.fm-catalog-sidebar-link strong {
    font-size: 11px;
    font-weight: 600;
    line-height: 1.25;
}

.fm-catalog-sidebar-link.is-active {
    background: var(--fm-primary-light);
    border-right-color: var(--fm-primary);
}

.fm-catalog-sidebar-link.is-active strong,
.fm-catalog-sidebar-link.is-active span {
    color: var(--fm-primary);
}

.fm-catalog-products {
    background: transparent;
    padding: 0;
    box-shadow: none;
    margin-bottom: 12px;
    min-width: 0;
}

.fm-catalog-products .fm-catalog-section-head {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 12px 16px;
    box-shadow: var(--fm-shadow);
    margin-bottom: 10px;
}

.fm-catalog-products .fm-catalog-section-head div h2 {
    font-size: 17px;
}

.fm-product-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
}

/* .fm-product-card and its internals (thumb, name, price, add button,
   stepper, etc.) are NOT redefined here — the shared
   partials/product-card.blade.php partial is the single source of truth
   for card appearance, so every page that reuses it (home, catalog,
   product-detail) renders the exact same card instead of drifting apart. */

.fm-catalog-pagination {
    display: flex;
    justify-content: center;
    gap: 6px;
    margin-top: 12px;
    padding: 10px 0;
}

.fm-catalog-pagination a,
.fm-catalog-pagination span {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 36px;
    height: 36px;
    padding: 0 10px;
    border-radius: var(--fm-radius-sm);
    font-size: 13px;
    font-weight: 500;
    color: var(--fm-text-secondary);
    text-decoration: none;
    background: var(--fm-card-bg);
    border: 1px solid var(--fm-border);
    transition: all var(--fm-transition);
}

.fm-catalog-pagination a:hover {
    background: var(--fm-primary-light);
    border-color: var(--fm-primary);
    color: var(--fm-primary);
}

.fm-catalog-pagination .is-active {
    background: var(--fm-primary);
    color: white;
    border-color: var(--fm-primary);
}

.fm-catalog-pagination .is-disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.fm-catalog-empty {
    text-align: center;
    padding: 40px 20px;
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    box-shadow: var(--fm-shadow);
}

.fm-catalog-empty h3 {
    font-size: 18px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0 0 6px;
}

.fm-catalog-empty p {
    font-size: 13px;
    color: var(--fm-text-secondary);
    margin: 0 0 14px;
}

.fm-catalog-empty a {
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

.fm-catalog-empty a:hover {
    background: var(--fm-primary-dark);
}

@media (max-width: 380px) {
    .fm-catalog-container { padding: 0 8px; }
    .fm-product-grid { gap: 6px; }
    .fm-catalog-hero div h1 { font-size: 17px; }
    .fm-catalog-filters a { font-size: 11px; padding: 4px 10px; }
}

@media (min-width: 481px) {
    .fm-catalog-container { max-width: 600px; padding: 0 16px; }
    .fm-product-grid { gap: 12px; }
}

/* QuickMart-style desktop catalog: one consolidated breakpoint (previously
   three overlapping/conflicting 900/901/1280px blocks fighting over the
   same container + grid rules). Container width defers to the shared
   `.sf-storefront-inner-page` shell in layout.blade.php, which already
   caps content at ~1280px — this block only owns the grid density. */
@media (min-width: 901px) {
    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page {
        padding: 24px 0 72px !important;
    }

    /* Shared global container variables (layout.blade.php) — same
       gutter/max-width as home, product, header and footer. */
    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-container {
        width: 100% !important;
        max-width: var(--sf-container-max) !important;
        margin: 0 auto !important;
        padding-inline: var(--sf-gutter) !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-breadcrumb {
        padding: 8px 0 18px !important;
        font-size: 13px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-topbar {
        display: grid !important;
        grid-template-columns: minmax(0, 1fr) auto !important;
        align-items: end !important;
        gap: 24px !important;
        margin: 0 0 18px !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-hero {
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-hero div h1 {
        max-width: 760px !important;
        margin: 4px 0 6px !important;
        color: var(--fm-text) !important;
        font-size: 32px !important;
        line-height: 1.1 !important;
        font-weight: 900 !important;
        letter-spacing: 0 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-hero div p {
        max-width: 560px !important;
        color: var(--fm-text-secondary) !important;
        font-size: 15px !important;
        line-height: 1.45 !important;
        font-weight: 600 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-filters {
        min-width: 0 !important;
        width: auto !important;
        display: flex !important;
        flex-wrap: wrap !important;
        align-items: center !important;
        justify-content: flex-end !important;
        gap: 10px !important;
        padding: 0 !important;
        overflow: visible !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-filters a {
        min-height: 40px !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        padding: 0 16px !important;
        border: 1px solid var(--fm-border) !important;
        border-radius: 10px !important;
        background: #ffffff !important;
        color: var(--fm-text) !important;
        box-shadow: none !important;
        font-size: 13px !important;
        font-weight: 800 !important;
        line-height: 1 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-filters a.is-active {
        border-color: var(--fm-primary) !important;
        background: var(--fm-primary-light) !important;
        color: var(--fm-primary-dark) !important;
        box-shadow: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-banner-carousel {
        display: block !important;
        margin: 0 0 18px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-banner-track {
        grid-auto-columns: minmax(420px, 520px) !important;
        justify-content: start !important;
        gap: 14px !important;
        padding-bottom: 4px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-banner-card {
        min-height: 148px !important;
        border-radius: 14px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-section {
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips {
        display: grid !important;
        grid-auto-flow: column !important;
        grid-auto-columns: 136px !important;
        grid-template-columns: none !important;
        justify-content: start !important;
        gap: 10px !important;
        overflow-x: auto !important;
        padding: 2px 0 8px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips a {
        width: 136px !important;
        min-height: 44px !important;
        padding: 6px 10px !important;
        border-radius: 12px !important;
        background: #ffffff !important;
        border-color: var(--fm-border) !important;
        box-shadow: none !important;
        font-weight: 800 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-products-row.has-sidebar {
        display: grid !important;
        grid-template-columns: 108px minmax(0, 1fr) !important;
        align-items: start !important;
        gap: 20px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-sidebar {
        display: block !important;
        position: sticky !important;
        top: calc(var(--sf-header-height, 88px) + 16px) !important;
        max-height: calc(100vh - var(--sf-header-height, 88px) - 32px) !important;
        overflow-y: auto !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-products {
        width: 100% !important;
        min-width: 0 !important;
        overflow: visible !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-products .fm-catalog-section-head {
        display: none !important;
    }

    /* Cards flex to fill their grid cell; column count grows with viewport
       width instead of a fixed count, mirroring the app's own catalog grid. */
    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-product-grid {
        display: grid !important;
        grid-template-columns: repeat(auto-fill, minmax(168px, 1fr)) !important;
        justify-content: stretch !important;
        align-items: stretch !important;
        gap: 16px !important;
        width: 100% !important;
        overflow: visible !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-product-grid > .fm-product-card {
        display: flex !important;
        width: 100% !important;
        max-width: none !important;
        min-width: 0 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-product-name {
        min-height: 28px !important;
        max-height: 28px !important;
        font-size: 12px !important;
        line-height: 1.3 !important;
        font-weight: 600 !important;
    }
}

@media (min-width: 1440px) {
    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-product-grid {
        grid-template-columns: repeat(auto-fill, minmax(184px, 1fr)) !important;
    }
}

@media (max-width: 900px) {
    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips {
        display: grid !important;
        grid-auto-flow: column !important;
        grid-auto-columns: 132px !important;
        gap: 8px !important;
        overflow-x: auto !important;
        padding-bottom: 8px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips a {
        width: 132px !important;
        min-height: 42px !important;
        padding: 6px 9px !important;
        border-radius: 12px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-product-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: 8px !important;
    }
}
/* end storefront catalog desktop alignment final */

/* storefront subcategory flat chips final */
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips a,
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips a:hover,
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips a:active,
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips a span {
    transform: none !important;
    filter: none !important;
    box-shadow: none !important;
}

html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips a {
    background: #ffffff !important;
    border: 1px solid #e2e8f0 !important;
}

html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-chips a span {
    background: #f8fafc !important;
    border: 1px solid #e2e8f0 !important;
}
/* end storefront subcategory flat chips final */

/* storefront catalog zero inner card padding final — .fm-product-info /
   .fm-product-footer excluded, they carry their own text-area padding
   from the shared card partial (partials/product-card.blade.php) now. */
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-product-card,
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-catalog-banner-card,
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-catalog-chip,
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-offer-card {
    padding: 0 !important;
}
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-catalog-banner-copy,
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-offer-card > * {
    padding: 0 !important;
}
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-product-thumb img,
html body.storefront-shell.storefront-shell--v2.sf-storefront-catalog-page .fm-catalog-page .fm-catalog-banner-card img {
    object-fit: contain !important;
    object-position: center !important;
}
/* end storefront catalog zero inner card padding final */
</style>

<div class="fm-catalog-page" role="main">
    @php
        $zoneQuery = array_filter(['zone' => $selectedZone?->slug ?? null, 'service' => $selectedService ?? null]);
        $visibleCategories = collect($subcategories ?? $categories ?? [])->take(10);
        $activeFilters = $activeFilters ?? ['sort' => 'latest', 'category' => '', 'min_rating' => 0, 'offers' => false, 'open' => false];
        $productCount = $products && method_exists($products, 'total') ? $products->total() : ($products ? $products->count() : 0);
        $storefrontQuery = $zoneQuery;
        $hasProducts = $products && $products->count() > 0;
        $catalogBanners = collect($catalogBanners ?? [])->filter(fn ($banner) => data_get($banner, 'image') || data_get($banner, 'image_url') || data_get($banner, 'lottie_url') || filled(data_get($banner, 'title')))->values();
        $catalogBannerMedia = fn ($banner) => data_get($banner, 'lottie_url') ?: data_get($banner, 'image_url') ?: data_get($banner, 'image');
        $catalogBannerIsLottie = function ($banner) use ($catalogBannerMedia) {
            $media = (string) $catalogBannerMedia($banner);
            $path = parse_url($media, PHP_URL_PATH) ?: $media;
            $mediaType = \Illuminate\Support\Str::lower((string) data_get($banner, 'media_type'));

            return in_array($mediaType, ['lottie', 'animation', 'json'], true) || \Illuminate\Support\Str::endsWith(\Illuminate\Support\Str::lower($path), '.json');
        };
        $catalogBannerImageOnly = function ($banner) {
            $mode = \Illuminate\Support\Str::lower((string) data_get($banner, 'layout_mode'));
            $title = trim((string) data_get($banner, 'title'));
            $description = trim((string) data_get($banner, 'description'));

            return in_array($mode, ['full_image', 'image_only', 'poster'], true) || ($title === '' && $description === '');
        };
        $catalogBannerUrl = function ($banner) use ($storefrontQuery) {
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
    @endphp

    <div class="fm-catalog-container">
        {{-- BREADCRUMB --}}
        <nav class="fm-catalog-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('storefront.home', $storefrontQuery ?? []) }}">Home</a>
            <span>/</span>
            <strong>{{ $activeCategory?->name ?? (($selectedService ?? null) === 'food' ? 'Food catalog' : 'Catalog') }}</strong>
        </nav>

        <div class="fm-catalog-layout">
            <div class="fm-catalog-topbar">
                {{-- HERO HEADER --}}
                <header class="fm-catalog-hero">
                    <div>
                        <span>{{ $searchTerm ?? null ? 'Search results' : $productCount.' items found' }}</span>
                        <h1>{{ ($selectedService ?? null) === 'food' ? trans_key('storefront.fallbacks.exploreCuisines') : ($heading ?? trans_key('storefront.fallbacks.catalog')) }}</h1>
                        <p>{{ $subheading ?? trans_key('storefront.fallbacks.catalogSubheading') }}</p>
                    </div>
                    <a href="{{ route('storefront.offers', $zoneQuery) }}">View offers</a>
                </header>

                {{-- FILTER ROW --}}
                <nav class="fm-catalog-filters" aria-label="Product filters">
                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'latest']) }}" class="{{ ($activeFilters['sort'] ?? '') === 'latest' ? 'is-active' : '' }}">Latest</a>
                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'popular']) }}" class="{{ ($activeFilters['sort'] ?? '') === 'popular' ? 'is-active' : '' }}">Popular</a>
                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'rating', 'rating' => 4]) }}" class="{{ ($activeFilters['sort'] ?? '') === 'rating' ? 'is-active' : '' }}">Rating 4+</a>
                    <a href="{{ request()->fullUrlWithQuery(['sort' => 'price_low']) }}" class="{{ ($activeFilters['sort'] ?? '') === 'price_low' ? 'is-active' : '' }}">Price low</a>
                    <a href="{{ request()->fullUrlWithQuery(['offers' => ($activeFilters['offers'] ?? false) ? null : 1]) }}" class="{{ ($activeFilters['offers'] ?? false) ? 'is-active' : '' }}">Offers</a>
                </nav>
            </div>

            @if($catalogBanners->isNotEmpty())
                <section class="fm-catalog-banner-carousel" aria-label="Category banners">
                    <div class="fm-catalog-banner-track">
                        @foreach($catalogBanners as $banner)
                            @php
                                $bannerMedia = $catalogBannerMedia($banner);
                                $bannerTitle = trim((string) data_get($banner, 'title'));
                                $bannerDescription = trim((string) data_get($banner, 'description'));
                                $imageOnly = $catalogBannerImageOnly($banner);
                            @endphp
                            <a class="fm-catalog-banner-card" data-image-only="{{ $imageOnly ? 'true' : 'false' }}" href="{{ $catalogBannerUrl($banner) }}">
                                @if($bannerMedia)
                                    @if($catalogBannerIsLottie($banner))
                                        <lottie-player src="{{ $bannerMedia }}" background="transparent" speed="1" loop autoplay></lottie-player>
                                    @else
                                        <img src="{{ $bannerMedia }}" alt="{{ $bannerTitle ?: 'Banner' }}" loading="lazy">
                                    @endif
                                @endif
                                @if(! $imageOnly && ($bannerTitle !== '' || $bannerDescription !== ''))
                                    <span class="fm-catalog-banner-copy">
                                        @if($bannerTitle !== '')<strong>{{ $bannerTitle }}</strong>@endif
                                        @if($bannerDescription !== '')<span>{{ $bannerDescription }}</span>@endif
                                    </span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                    @if($catalogBanners->count() > 1)
                        <div class="fm-catalog-banner-dots" aria-hidden="true">
                            @foreach($catalogBanners as $banner)<i></i>@endforeach
                        </div>
                    @endif
                </section>
            @endif
            {{-- CATEGORY CHIPS --}}
            @if($visibleCategories->count())
                <section class="fm-catalog-section" aria-label="Categories">
                    <div class="fm-catalog-section-head">
                        <div>
                            <h2>{{ $activeRootCategory?->name ?? trans_key('storefront.fallbacks.topCategories') }}</h2>
                            <p>Browse categories in this section.</p>
                        </div>
                    </div>
                    <div class="fm-catalog-chips">
                        @foreach($visibleCategories as $category)
                            @php($categoryImage = \App\Support\StorefrontPresenter::categoryImage($category))
                            <a href="{{ route('storefront.categories.show', ['category' => $category->slug] + $zoneQuery) }}">
                                <span>
                                    @if($categoryImage)
                                        <img src="{{ $categoryImage }}" alt="{{ $category->name }}" loading="lazy">
                                    @else
                                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($category->name, 0, 1)) }}
                                    @endif
                                </span>
                                <strong>{{ $category->name }}</strong>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

        {{-- PRODUCTS --}}
        <div class="fm-catalog-products-row {{ $visibleCategories->count() ? 'has-sidebar' : '' }}">
            @if($visibleCategories->count())
                <aside class="fm-catalog-sidebar" aria-label="Subcategories">
                    <div class="fm-catalog-sidebar-list">
                        @foreach($visibleCategories as $sidebarCategory)
                            @php($sidebarCategoryImage = \App\Support\StorefrontPresenter::categoryImage($sidebarCategory))
                            <a
                                href="{{ route('storefront.categories.show', ['category' => $sidebarCategory->slug] + $zoneQuery) }}"
                                class="fm-catalog-sidebar-link {{ $activeCategory && $activeCategory->id === $sidebarCategory->id ? 'is-active' : '' }}"
                            >
                                <span>
                                    @if($sidebarCategoryImage)
                                        <img src="{{ $sidebarCategoryImage }}" alt="{{ $sidebarCategory->name }}" loading="lazy">
                                    @else
                                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($sidebarCategory->name, 0, 1)) }}
                                    @endif
                                </span>
                                <strong>{{ $sidebarCategory->name }}</strong>
                            </a>
                        @endforeach
                    </div>
                </aside>
            @endif
            <section class="fm-catalog-products" aria-label="Products">
                <div class="fm-catalog-section-head">
                    <div>
                        <h2>{{ $activeCategory?->name ?? trans_key('storefront.fallbacks.products') }}</h2>
                        <p>{{ $productCount.' items found' }}</p>
                    </div>
                </div>

                @if($hasProducts)
                    <div class="fm-product-grid">
                        @foreach($products as $product)
                            @include('storefront.partials.product-card', [
                                'product' => $product,
                                'storefrontQuery' => $storefrontQuery,
                                'cartLookup' => $cartLookup ?? []
                            ])
                        @endforeach
                    </div>

                    @if(method_exists($products, 'links'))
                        <div class="fm-catalog-pagination">
                            {{ $products->withQueryString()->links('storefront.partials.pagination') }}
                        </div>
                    @endif
                @else
                    <div class="fm-catalog-empty">
                        <h3>No products found</h3>
                        <p>Try another keyword, category, or delivery location.</p>
                        <a href="{{ route('storefront.home', $zoneQuery) }}">Back to home</a>
                    </div>
                @endif
            </section>
        </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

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

        if (!productId) {
            showToast('Invalid product', 'error');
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
                updateCartBadge(data.cart_count || 0);

                const actions = card?.querySelector('[data-product-actions]');
                if (actions) {
                    const cartItemId = data.cart_item_id || data.data?.cart_item_id || '';
                    actions.innerHTML = `
                        <div class="fm-product-stepper" data-cart-stepper>
                            <button type="button" class="fm-stepper-btn" data-cart-decrement data-cart-item-id="${cartItemId}" data-product-id="${productId}" data-variant-id="${variantId || ''}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            </button>
                            <strong data-cart-quantity>1</strong>
                            <button type="button" class="fm-stepper-btn" data-cart-increment data-cart-item-id="${cartItemId}" data-product-id="${productId}" data-variant-id="${variantId || ''}">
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

        if (!cartItemId) {
            showToast('Invalid cart item', 'error');
            return;
        }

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
                            <button type="button" class="fm-product-add" data-add-to-cart data-product-id="${productId}" data-variant-id="${variantId || ''}">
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

    document.querySelectorAll('[data-cart-stepper]').forEach((stepper) => {
        const container = stepper.closest('[data-product-actions]') || stepper.parentElement;
        if (container) {
            bindStepperEvents(container);
        }
    });
});
</script>
@endsection
