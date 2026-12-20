@extends('storefront.layout')

@section('title', $product->name.' - '.config('app.name', 'HyperLocal'))
@section('body_class', 'sf-storefront-product-page')

@section('content')
<style>
/* ==========================================
   PRODUCT PAGE - MATCHING HOME DESIGN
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

.fm-product-page {
    background: var(--fm-bg);
    min-height: 100vh;
    padding-bottom: calc(90px + var(--fm-safe-bottom));
    font-family: Inter, 'Nunito Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
}

.fm-product-page * {
    box-sizing: border-box;
}

.fm-product-container {
    max-width: 480px;
    margin: 0 auto;
    padding: 0 12px;
}

/* ==========================================
   BREADCRUMB
   ========================================== */
.fm-product-breadcrumb {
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

.fm-product-breadcrumb::-webkit-scrollbar {
    display: none;
}

.fm-product-breadcrumb a {
    color: var(--fm-primary);
    text-decoration: none;
    white-space: nowrap;
}

.fm-product-breadcrumb a:hover {
    text-decoration: underline;
}

.fm-product-breadcrumb span {
    color: var(--fm-text-light);
    white-space: nowrap;
}

.fm-product-breadcrumb .fm-breadcrumb-current {
    color: var(--fm-text);
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 120px;
}

/* ==========================================
   PRODUCT HERO - IMAGE & SUMMARY
   ========================================== */
.fm-product-hero {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    overflow: hidden;
    box-shadow: var(--fm-shadow);
    margin-bottom: 12px;
}

/* Image Gallery */
.fm-product-media {
    position: relative;
    background: var(--fm-bg);
    padding: 0;
}

.fm-product-image-stage {
    position: relative;
    aspect-ratio: 1 / 1;
    display: none;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background: var(--fm-bg);
}

/* Swipeable carousel + dots — the mobile/PWA gallery. Desktop keeps the
   single-image-stage + click-to-switch thumbnails above (shown at the
   901px breakpoint further down), so this pair is mobile-only. */
.fm-product-gallery-track {
    display: flex;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    aspect-ratio: 1 / 1;
    background: var(--fm-bg);
}

.fm-product-gallery-track::-webkit-scrollbar {
    display: none;
}

.fm-product-gallery-track img {
    width: 100%;
    height: 100%;
    flex: 0 0 100%;
    object-fit: contain;
    scroll-snap-align: start;
}

.fm-product-gallery-track .fm-product-image-placeholder {
    flex: 0 0 100%;
}

.fm-product-gallery-dots {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 10px 0;
}

.fm-product-gallery-dots button {
    width: 6px;
    height: 6px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: var(--fm-border, #e5e7eb);
    cursor: pointer;
    transition: background var(--fm-transition), width var(--fm-transition);
}

.fm-product-gallery-dots button.is-active {
    width: 16px;
    border-radius: 3px;
    background: var(--fm-primary);
}

.fm-product-image-stage img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.fm-product-image-placeholder {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    background: var(--fm-bg);
    color: var(--fm-text-light);
}

.fm-product-image-placeholder span {
    font-size: 48px;
    font-weight: 700;
    color: var(--fm-primary);
}

.fm-product-image-placeholder small {
    font-size: 14px;
    margin-top: 4px;
    color: var(--fm-text-light);
}

/* Top Actions Overlay */
.fm-product-top-actions {
    position: absolute;
    top: 12px;
    left: 12px;
    right: 12px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    z-index: 5;
    pointer-events: none;
}

.fm-product-top-actions > * {
    pointer-events: auto;
}

.fm-product-top-actions button,
.fm-product-top-actions a {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: none;
    background: rgba(255,255,255,0.92);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    color: var(--fm-text);
    transition: all var(--fm-transition);
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    text-decoration: none;
}

.fm-product-top-actions button:active,
.fm-product-top-actions a:active {
    transform: scale(0.92);
}

.fm-product-top-actions button svg,
.fm-product-top-actions a svg {
    width: 18px;
    height: 18px;
}

.fm-product-top-actions .is-wishlisted {
    color: #ef4444;
}

.fm-product-top-actions .is-wishlisted svg {
    fill: #ef4444;
}

/* Discount Badge on Image */
.fm-product-hero-discount {
    position: absolute;
    top: 60px;
    left: 12px;
    z-index: 4;
    background: var(--fm-secondary);
    color: white;
    font-size: 12px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: var(--fm-radius-sm);
    line-height: 1.3;
}

.fm-product-hero-discount small {
    font-weight: 400;
    font-size: 9px;
    margin-left: 2px;
}

/* Thumbnails */
.fm-product-thumbs {
    display: none;
    gap: 6px;
    padding: 10px 12px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    background: var(--fm-card-bg);
}

.fm-product-thumbs::-webkit-scrollbar {
    display: none;
}

.fm-product-thumbs button {
    flex-shrink: 0;
    width: 56px;
    height: 56px;
    border-radius: var(--fm-radius-sm);
    border: 2px solid transparent;
    overflow: hidden;
    cursor: pointer;
    padding: 2px;
    background: var(--fm-bg);
    transition: border-color var(--fm-transition);
}

.fm-product-thumbs button.is-active {
    border-color: var(--fm-primary);
}

.fm-product-thumbs button img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: var(--fm-radius-sm);
}

/* ==========================================
   PRODUCT SUMMARY
   ========================================== */
.fm-product-summary {
    padding: 14px 16px 16px;
}

.fm-product-meta-line {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 11px;
    color: var(--fm-text-secondary);
    margin-bottom: 6px;
    flex-wrap: wrap;
}

.fm-product-meta-line span {
    display: flex;
    align-items: center;
    gap: 4px;
}

.fm-product-meta-line svg {
    width: 14px;
    height: 14px;
}

.fm-product-meta-line .fm-rating {
    color: #f59e0b;
    font-weight: 600;
}

.fm-product-brand {
    display: inline-block;
    font-size: 13px;
    font-weight: 600;
    color: var(--fm-primary);
    text-decoration: none;
    margin: 0 0 4px;
}

.fm-product-brand:hover {
    text-decoration: underline;
}

.fm-product-summary h1 {
    font-size: 20px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0 0 4px;
    line-height: 1.25;
}

.fm-product-summary .fm-product-unit {
    font-size: 13px;
    color: var(--fm-text-secondary);
    margin: 0 0 8px;
}

.fm-product-price-row {
    display: flex;
    align-items: baseline;
    gap: 8px;
    flex-wrap: wrap;
}

.fm-product-price-row strong {
    font-size: 24px;
    font-weight: 800;
    color: var(--fm-text);
}

.fm-product-price-row del {
    font-size: 15px;
    color: var(--fm-text-light);
    text-decoration: line-through;
}

.fm-product-price-row .fm-price-discount {
    font-size: 13px;
    font-weight: 600;
    color: var(--fm-secondary);
    background: #fff5f0;
    padding: 1px 10px;
    border-radius: var(--fm-radius-full);
}

/* Stock & Chips */
.fm-product-chips {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 10px;
    flex-wrap: wrap;
}

.fm-product-chips span {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 11px;
    font-weight: 500;
    padding: 2px 10px;
    border-radius: var(--fm-radius-full);
    background: var(--fm-bg);
    color: var(--fm-text-secondary);
}

.fm-product-chips .fm-stock-in {
    color: #22c55e;
    background: #f0fdf4;
}

.fm-product-chips .fm-stock-in::before {
    content: "\2713";
    font-weight: 700;
}

.fm-product-chips [data-product-sku]::before {
    content: "#";
    opacity: .6;
}

.fm-chip-eta {
    color: var(--fm-primary);
    background: var(--fm-primary-light);
}

.fm-product-chips .fm-stock-low {
    color: var(--fm-secondary);
    background: #fff5f0;
}

.fm-product-chips .fm-stock-out {
    color: #ef4444;
    background: #fef2f2;
}

/* ==========================================
   HIGHLIGHTS / INFO ROW
   ========================================== */
.fm-product-highlights {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 6px;
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 12px 14px;
    box-shadow: var(--fm-shadow);
    margin-bottom: 12px;
}

.fm-product-highlights article {
    display: flex;
    flex-direction: column;
    gap: 1px;
    text-align: center;
}

.fm-product-highlights article span {
    font-size: 9px;
    color: var(--fm-text-light);
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.fm-product-highlights article strong {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-text);
}

.fm-product-highlights article a {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-primary);
    text-decoration: none;
}

.fm-product-highlights article a:hover {
    text-decoration: underline;
}

.fm-product-highlights button {
    grid-column: 1 / -1;
    border: none;
    background: var(--fm-bg);
    padding: 8px;
    border-radius: var(--fm-radius-sm);
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-primary);
    cursor: pointer;
    transition: background var(--fm-transition);
    margin-top: 2px;
}

.fm-product-highlights button:active {
    transform: scale(0.98);
}

/* ==========================================
   PANELS
   ========================================== */
.fm-product-panel {
    background: var(--fm-card-bg);
    border-radius: var(--fm-radius);
    padding: 14px 16px;
    box-shadow: var(--fm-shadow);
    margin-bottom: 12px;
}

.fm-product-panel h2 {
    font-size: 15px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0 0 10px;
}

.fm-trust-badges__grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 16px;
}

.fm-trust-badge {
    display: flex;
    align-items: flex-start;
    gap: 10px;
}

.fm-trust-badge__icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--fm-primary-light);
    color: var(--fm-primary-dark, var(--fm-primary));
    flex-shrink: 0;
}

.fm-trust-badge__icon svg {
    width: 20px;
    height: 20px;
}

.fm-trust-badge strong {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: var(--fm-text);
    margin-bottom: 2px;
}

.fm-trust-badge p {
    margin: 0;
    font-size: 12px;
    color: var(--fm-text-secondary);
    line-height: 1.4;
}

/* Always one row of 3 on mobile/PWA — stacked icon-over-title, description
   dropped, so three columns fit without wrapping to 2+1. */
@media (max-width: 900px) {
    .fm-trust-badges__grid {
        grid-template-columns: repeat(3, 1fr);
        gap: 6px;
    }

    .fm-trust-badge {
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 6px;
    }

    .fm-trust-badge__icon {
        width: 34px;
        height: 34px;
    }

    .fm-trust-badge__icon svg {
        width: 17px;
        height: 17px;
    }

    .fm-trust-badge strong {
        font-size: 11px;
        margin-bottom: 0;
        line-height: 1.25;
    }

    .fm-trust-badge p {
        display: none;
    }

    /* Unit + price already shown in .fm-product-price-row above — repeating
       it here (as on desktop, see the sf-storefront-product-page override)
       just duplicated the price, so hide it and let Add to cart / Buy Now
       split the row evenly. !important because this block sits earlier in
       the file than the base .fm-product-purchase rules below it — without
       it, the later unconditional `display: flex` rule wins the cascade
       tie regardless of viewport width. */
    .fm-product-purchase .fm-purchase-info {
        display: none !important;
    }

    .fm-product-purchase form,
    .fm-product-purchase > a {
        flex: 1 !important;
    }

    .fm-product-purchase .fm-purchase-action,
    .fm-product-purchase .fm-purchase-stepper,
    .fm-buy-now {
        width: 100% !important;
    }

    .fm-buy-now {
        display: inline-flex !important;
    }
}

.fm-product-panel h3 {
    font-size: 13px;
    font-weight: 600;
    color: var(--fm-text-secondary);
    margin: 10px 0 4px;
}

/* Variants */
.fm-product-variants {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.fm-product-variants button {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 4px;
    min-width: 108px;
    padding: 10px 12px;
    border: 1.5px solid var(--fm-border);
    border-radius: 10px;
    background: #ffffff;
    font-size: 12px;
    font-weight: 500;
    color: var(--fm-text-secondary);
    cursor: pointer;
    transition: all var(--fm-transition);
    font-family: inherit;
    text-align: left;
}

.fm-product-variants button.is-active {
    border-color: var(--fm-primary);
    background: var(--fm-primary-light);
    color: var(--fm-primary);
}

.fm-product-variants button.is-disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

.fm-product-variants button .fm-variant-name {
    display: flex;
    align-items: center;
    gap: 6px;
    color: var(--fm-text);
    font-weight: 600;
}

.fm-product-variants button.is-disabled .fm-variant-name {
    text-decoration: line-through;
}

.fm-product-variants button i {
    display: inline-block;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: var(--swatch, #ddd);
    border: 1px solid var(--fm-border);
}

.fm-product-variants button .fm-variant-price-row {
    display: flex;
    align-items: baseline;
    gap: 6px;
}

.fm-product-variants button strong {
    font-weight: 700;
    font-size: 13px;
    color: var(--fm-text);
}

.fm-product-variants button del {
    font-size: 11px;
    color: var(--fm-text-light);
}

.fm-variant-discount {
    position: absolute;
    top: -1px;
    left: -1px;
    display: flex;
    flex-direction: column;
    align-items: center;
    background: var(--fm-discount, #1b72e8);
    color: #ffffff;
    font-size: 9px;
    font-weight: 800;
    line-height: 1.1;
    padding: 2px 5px;
    border-radius: 9px 0 8px 0;
}

.fm-variant-discount small {
    display: block;
    font-weight: 700;
    font-size: 7px;
}

/* Offers */
.fm-product-offers {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.fm-product-offers article {
    position: relative;
    display: grid;
    grid-template-columns: auto 1fr auto;
    align-items: center;
    gap: 10px;
    min-height: 72px;
    padding: 10px 36px 10px 14px;
    background: #ffffff;
    border: 1px solid var(--fm-border);
    border-radius: 12px;
}

.fm-product-offers article::before {
    content: "%";
    display: flex;
    align-items: center;
    justify-content: center;
    grid-row: 1 / 3;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: var(--fm-primary-light);
    color: var(--fm-primary);
    font-weight: 700;
    font-size: 15px;
}

.fm-product-offers article::after {
    content: "\203A";
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--fm-text-light);
    font-size: 18px;
}

.fm-product-offers article span {
    grid-column: 2;
    justify-self: start;
    font-size: 10px;
    font-weight: 700;
    color: var(--fm-primary);
    background: var(--fm-primary-light);
    padding: 2px 8px;
    border-radius: var(--fm-radius-sm);
}

.fm-product-offers article strong {
    grid-column: 2;
    font-size: 13px;
    font-weight: 600;
    color: var(--fm-text);
}

.fm-product-offers article p {
    grid-column: 2;
    font-size: 11px;
    color: var(--fm-text-secondary);
    margin: 0;
}

/* Brand Link */
.fm-brand-link {
    color: var(--fm-primary);
    text-decoration: none;
    font-weight: 600;
}

.fm-brand-link:hover {
    text-decoration: underline;
}

/* Description / Ingredients / Specifications (tab panels) */
.fm-product-tabs .fm-tab-panel p {
    font-size: 14px;
    line-height: 1.6;
    color: var(--fm-text-secondary);
    margin: 0 0 10px;
}

.fm-product-tabs .fm-tag-group {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 8px;
}

.fm-product-tabs .fm-tag-group span {
    font-size: 11px;
    font-weight: 500;
    padding: 3px 10px;
    border-radius: var(--fm-radius-full);
    background: var(--fm-primary-light);
    color: var(--fm-primary);
}

.fm-product-tabs .fm-ingredient-group {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.fm-product-tabs .fm-ingredient-group span {
    font-size: 12px;
    padding: 3px 12px;
    border-radius: var(--fm-radius-full);
    background: var(--fm-bg);
    color: var(--fm-text-secondary);
}

.fm-spec-table {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.fm-spec-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--fm-border);
    font-size: 13px;
}

.fm-spec-row span {
    color: var(--fm-text-secondary);
}

.fm-spec-row strong {
    color: var(--fm-text);
    font-weight: 600;
    text-align: right;
}

/* Tabs */
.fm-tabs-nav {
    display: flex;
    gap: 4px;
    overflow-x: auto;
    scrollbar-width: none;
    border-bottom: 1px solid var(--fm-border);
    margin: -6px -2px 16px;
    padding: 0 2px;
}

.fm-tabs-nav::-webkit-scrollbar {
    display: none;
}

.fm-tab-btn {
    flex-shrink: 0;
    padding: 10px 16px;
    border: none;
    background: transparent;
    color: var(--fm-text-secondary);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    border-bottom: 2px solid transparent;
    white-space: nowrap;
}

.fm-tab-btn.is-active {
    color: var(--fm-primary);
    border-bottom-color: var(--fm-primary);
}

.fm-tab-panel {
    display: none;
}

.fm-tab-panel.is-active {
    display: block;
}

/* ==========================================
   RELATED PRODUCTS
   ========================================== */
.fm-related-section {
    margin-top: 4px;
}

.fm-related-section .fm-product-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
}

.fm-related-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
}

.fm-related-head div h2 {
    font-size: 17px;
    font-weight: 700;
    color: var(--fm-text);
    margin: 0;
}

.fm-related-head div p {
    font-size: 12px;
    color: var(--fm-text-secondary);
    margin: 0;
}

.fm-related-head a {
    font-size: 12px;
    font-weight: 600;
    color: var(--fm-primary);
    text-decoration: none;
}

/* ==========================================
   BOTTOM PURCHASE BAR - Fixed
   ========================================== */
.fm-product-purchase {
    position: static;
    bottom: 0;
    left: 0;
    right: 0;
    background: var(--fm-card-bg);
    border-top: 1px solid var(--fm-border);
    padding: 8px 16px calc(8px + var(--fm-safe-bottom));
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    z-index: 50;
    max-width: 480px;
    margin: 0 auto;
    box-shadow: 0 -4px 16px rgba(0,0,0,0.06);
}

.fm-product-purchase .fm-purchase-info {
    display: flex;
    flex-direction: column;
    gap: 1px;
    min-width: 0;
}

.fm-product-purchase .fm-purchase-info span {
    font-size: 11px;
    color: var(--fm-text-secondary);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.fm-product-purchase .fm-purchase-info strong {
    font-size: 18px;
    font-weight: 700;
    color: var(--fm-text);
}

.fm-product-purchase form {
    flex-shrink: 0;
}

.fm-product-purchase .fm-purchase-action {
    padding: 10px 24px;
    border: none;
    border-radius: 10px;
    background: var(--fm-primary);
    color: white;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: background var(--fm-transition);
    font-family: inherit;
    min-width: 80px;
    text-decoration: none;
    display: inline-block;
    text-align: center;
}

.fm-product-purchase .fm-purchase-action:active {
    transform: scale(0.96);
}

.fm-product-purchase .fm-purchase-action.is-unavailable {
    background: var(--fm-text-light);
    cursor: not-allowed;
}

.fm-product-purchase .fm-purchase-action.is-unavailable:active {
    transform: none;
}

.fm-buy-now {
    display: none;
    align-items: center;
    justify-content: center;
    padding: 10px 24px;
    border: 1.5px solid #f97316;
    border-radius: 10px;
    background: #f97316;
    color: #ffffff;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    text-align: center;
    transition: background var(--fm-transition);
}

.fm-buy-now:hover {
    background: #ea6a0c;
}

.fm-product-purchase .fm-purchase-stepper {
    display: flex;
    align-items: center;
    gap: 6px;
    background: var(--fm-primary-light);
    border-radius: var(--fm-radius-full);
    padding: 2px;
}

.fm-product-purchase .fm-purchase-stepper button {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    border: none;
    background: transparent;
    font-size: 18px;
    font-weight: 300;
    color: var(--fm-primary);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background var(--fm-transition);
}

.fm-product-purchase .fm-purchase-stepper button:active {
    background: rgba(45, 170, 55, 0.15);
}

.fm-product-purchase .fm-purchase-stepper strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--fm-text);
    min-width: 24px;
    text-align: center;
}

/* ==========================================
   PRODUCT POPUPS - Category modal shell
   ========================================== */
.fm-product-popup[hidden] {
    display: none !important;
}

html body.storefront-shell.storefront-shell--v2 .sf-category-modal.fm-product-popup[hidden],
html body.storefront-shell.storefront-shell--v2 .sf-category-modal.fm-product-popup:not(.fm-sheet-visible) {
    display: none !important;
}

.fm-product-popup.fm-sheet-visible {
    display: grid !important;
    z-index: 10000 !important;
}

html body.storefront-shell.storefront-shell--v2 .sf-category-modal.fm-product-popup.fm-sheet-visible {
    display: grid !important;
}

.fm-product-popup .fm-product-modal-list {
    display: grid;
    gap: 10px;
    min-height: 0;
    padding: 14px 14px calc(18px + var(--fm-safe-bottom));
    overflow-y: auto;
    background: #f7f8fa;
}

.fm-product-popup .fm-product-modal-list article {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr);
    gap: 12px;
    align-items: start;
    padding: 12px;
    border: 1px solid #edf0f4;
    border-radius: 16px;
    background: #fff;
}

.fm-product-popup .fm-product-modal-list article span {
    color: #64748b;
    font-size: 12px;
    font-weight: 800;
}

.fm-product-popup .fm-product-modal-list article strong {
    min-width: 0;
    color: #111827;
    font-size: 13px;
    font-weight: 900;
    line-height: 1.35;
    text-align: right;
    overflow-wrap: anywhere;
}

.fm-product-popup .fm-product-modal-list article strong a {
    color: var(--fm-primary);
    text-decoration: none;
}

.fm-product-popup .fm-product-modal-list article.is-full {
    grid-template-columns: 1fr;
}

.fm-product-popup .fm-product-modal-list article.is-full strong {
    color: #475569;
    font-weight: 700;
    text-align: left;
}

.fm-product-brand-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
}

.fm-product-brand-grid .sf-category-modal__item {
    min-height: 126px;
}

.fm-product-details-sheet #fmSheetCloseBtn {
    font-size: 0 !important;
}

.fm-product-details-sheet #fmSheetCloseBtn::before {
    content: "\f00d";
    font-family: "Font Awesome 6 Free";
    font-size: 18px;
    font-weight: 900;
}

body.fm-sheet-open {
    overflow: hidden;
}

/* ==========================================
   RESPONSIVE
   ========================================== */
@media (max-width: 380px) {
    .fm-product-container { padding: 0 8px; }
    .fm-product-summary h1 { font-size: 17px; }
    .fm-product-price-row strong { font-size: 20px; }
    .fm-product-highlights { grid-template-columns: repeat(2, 1fr); gap: 8px; }
    .fm-product-highlights button { grid-column: 1 / -1; }
    .fm-product-thumbs button { width: 44px; height: 44px; }
    .fm-product-purchase .fm-purchase-action { padding: 8px 16px; font-size: 13px; min-width: 64px; }
    .fm-product-purchase .fm-purchase-info strong { font-size: 16px; }
}

@media (min-width: 481px) {
    .fm-product-container { max-width: 600px; padding: 0 16px; }
    .fm-product-purchase { max-width: 600px; }
}

/* QuickMart-style desktop PDP: one consolidated breakpoint (previously five
   overlapping/conflicting 901px blocks that kept re-deciding whether the
   purchase panel lived in a 2nd, 3rd, or sticky-floating column). The
   purchase panel now lives in the DOM inside .fm-product-summary, right
   after the price row, so a plain 2-column grid (gallery | info+buy box)
   places everything correctly without positioning tricks. */
@media (min-width: 901px) {
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-page {
        padding: 24px 0 72px !important;
        background: transparent !important;
    }

    /* Shared global container variables (layout.blade.php) — same
       gutter/max-width as home, catalog, header and footer, replacing the
       one-off 1320px cap so the product page no longer uses its own
       narrower width than the rest of the site. */
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-container {
        width: 100% !important;
        max-width: var(--sf-container-max) !important;
        margin: 0 auto !important;
        padding-inline: var(--sf-gutter) !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-breadcrumb {
        margin: 20px 0 !important;
        padding: 0 !important;
        font-size: 14px !important;
        font-weight: 500 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-breadcrumb a {
        color: var(--fm-text-secondary) !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-breadcrumb a:hover {
        color: var(--fm-primary) !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-hero {
        display: grid !important;
        grid-template-columns: 46% 54% !important;
        align-items: start !important;
        gap: 40px !important;
        margin: 0 0 40px !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        overflow: visible !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-media {
        border: 1px solid #ececec !important;
        border-radius: 20px !important;
        background: #ffffff !important;
        padding: 20px !important;
        box-shadow: 0 6px 20px rgba(0, 0, 0, .05) !important;
        position: sticky !important;
        top: calc(var(--sf-header-height, 88px) + 20px) !important;
    }

    /* Gallery kept to a fixed 560x560 (not aspect-ratio + generous
       min/max-height) — that's what was leaving ~35-40% of the fold empty. */
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-image-stage {
        display: flex !important;
        width: 560px !important;
        height: 560px !important;
        max-width: 100% !important;
        aspect-ratio: auto !important;
        min-height: 0 !important;
        max-height: none !important;
        border-radius: 14px !important;
        background: #ffffff !important;
        overflow: hidden !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-thumbs {
        display: flex !important;
    }

    /* Mobile-only swipe carousel — desktop keeps the stage + thumbnails above. */
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-gallery-track,
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-gallery-dots {
        display: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-image-stage img {
        object-fit: contain !important;
        max-width: 85% !important;
        max-height: 85% !important;
        margin: 0 auto !important;
        padding: 0 !important;
        transition: transform .25s ease !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-media:hover .fm-product-image-stage img {
        transform: scale(1.06) !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-top-actions {
        top: 16px !important;
        left: 16px !important;
        right: 16px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-hero-discount {
        top: 60px !important;
        left: 16px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-thumbs {
        display: grid !important;
        grid-auto-flow: column !important;
        grid-auto-columns: 72px !important;
        justify-content: start !important;
        gap: 10px !important;
        padding: 16px 0 0 !important;
        background: transparent !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-thumbs button {
        width: 72px !important;
        height: 72px !important;
        border-radius: 12px !important;
        transition: border-color .2s ease, transform .2s ease !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-thumbs button:hover {
        transform: translateY(-2px) !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-thumbs button.is-active {
        border-color: var(--fm-primary) !important;
        border-width: 2px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-summary {
        display: flex !important;
        flex-direction: column !important;
        gap: 16px !important;
        padding: 4px 0 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-summary > * {
        margin: 0 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-brand {
        font-size: 16px !important;
        font-weight: 600 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-summary h1 {
        max-width: 90% !important;
        color: #111827 !important;
        font-size: 42px !important;
        line-height: 1.25 !important;
        font-weight: 700 !important;
        letter-spacing: 0 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-summary .fm-product-unit {
        max-width: 560px !important;
        font-size: 14px !important;
        line-height: 1.5 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-price-row {
        gap: 12px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-price-row strong {
        font-size: 40px !important;
        font-weight: 700 !important;
        line-height: 1 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-price-row del {
        font-size: 18px !important;
        color: var(--fm-text-light) !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-purchase {
        position: static !important;
        inset: auto !important;
        width: 100% !important;
        max-width: 480px !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        transform: none !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
        display: flex !important;
        gap: 16px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-purchase .fm-purchase-info {
        display: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-purchase form,
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-purchase > a {
        flex: 1 !important;
        width: auto !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-purchase .fm-purchase-action,
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-purchase .fm-purchase-stepper,
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-buy-now {
        min-height: 56px !important;
        width: 100% !important;
        border-radius: 14px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-purchase .fm-purchase-action,
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-buy-now {
        font-size: 16px !important;
        font-weight: 600 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-buy-now {
        display: inline-flex !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-chips {
        gap: 10px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-chips span {
        min-height: 32px !important;
        padding: 0 12px !important;
        font-size: 12px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-highlights {
        display: grid !important;
        grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
        gap: 12px !important;
        margin: 20px 0 0 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-highlights article,
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-highlights button {
        min-height: 88px !important;
        margin: 0 !important;
        padding: 14px !important;
        border: 1px solid var(--fm-border) !important;
        border-radius: 14px !important;
        background: #ffffff !important;
        box-shadow: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-highlights button {
        width: 100% !important;
        justify-content: center !important;
        text-align: center !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-panel {
        margin: 0 0 18px !important;
        padding: 22px !important;
        border: 1px solid var(--fm-border) !important;
        border-radius: 16px !important;
        background: #ffffff !important;
        box-shadow: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-related-section {
        margin: 56px 0 0 !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-panel h2 {
        font-size: 19px !important;
        line-height: 1.2 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-related-head h2 {
        font-size: 32px !important;
        font-weight: 700 !important;
        line-height: 1.2 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-related-head p {
        font-size: 16px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-related-head a {
        color: var(--fm-primary) !important;
        font-weight: 600 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-variants {
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) !important;
        gap: 12px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-offers {
        grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)) !important;
        gap: 12px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-tabs .fm-tab-panel p {
        max-width: 880px !important;
        font-size: 15px !important;
        line-height: 1.7 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-tabs-nav {
        position: sticky !important;
        top: calc(var(--sf-header-height, 88px) + 8px) !important;
        background: #ffffff !important;
        z-index: 5 !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-tab-btn {
        font-size: 15px !important;
        padding: 12px 20px !important;
    }

    /* Same card grid as the catalog page's product listing (auto-fill
       columns, cards stretch to fill their cell) instead of a horizontal
       scroll shelf — one consistent "menu card" grid across desktop. */
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-related-section .fm-product-grid {
        display: grid !important;
        grid-template-columns: repeat(auto-fill, minmax(168px, 1fr)) !important;
        justify-content: stretch !important;
        align-items: stretch !important;
        gap: 16px !important;
        width: 100% !important;
        overflow: visible !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-related-section .fm-product-card {
        display: flex !important;
        width: 100% !important;
        max-width: none !important;
        min-width: 0 !important;
    }
}

@media (min-width: 1440px) {
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-related-section .fm-product-grid {
        grid-template-columns: repeat(auto-fill, minmax(184px, 1fr)) !important;
    }
}

@media (min-width: 901px) and (max-width: 1180px) {
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-hero {
        grid-template-columns: minmax(320px, 0.9fr) minmax(0, 1.1fr) !important;
        gap: 28px !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-highlights {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-highlights button {
        grid-column: 1 / -1 !important;
    }
}

@media (min-width: 901px) and (max-width: 1000px) {
    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-hero {
        grid-template-columns: 1fr !important;
    }

    html body.storefront-shell.storefront-shell--v2.sf-storefront-product-page .fm-product-media {
        position: static !important;
    }
}
</style>

<div class="fm-product-page" role="main">
    @php
        $productImages = \App\Support\StorefrontPresenter::productImages($product);
        $defaultVariant = $product->variants->firstWhere('is_default', true) ?: $product->variants->first();
        $selectedVariant = $defaultVariant;
        $price = $selectedVariant?->price ?? $product->base_price;
        $comparePrice = $selectedVariant?->compare_price ?? $product->compare_price;
        $hasDiscount = $comparePrice && (float) $comparePrice > (float) $price;
        $discountPercent = $hasDiscount ? (int) round((((float) $comparePrice - (float) $price) / max((float) $comparePrice, 1)) * 100) : null;
        $ratingCount = (int) ($product->reviews_count ?? $product->reviews->count());
        $rating = $product->reviews_avg_rating && $ratingCount > 0 ? number_format((float) $product->reviews_avg_rating, 1) : null;
        $etaMinutes = $product->preparation_time_minutes ?: data_get($product->store?->meta, 'eta_minutes');
        $etaLabel = $etaMinutes ? ((int) $etaMinutes.' mins') : (data_get($product->store?->meta, 'eta_label') ?: 'Available now');
        $variantStock = $product->track_inventory
            ? (int) ($selectedVariant?->stock_quantity ?? $product->available_quantity ?? $product->stock_quantity ?? 0)
            : null;
        $stockLabel = $product->track_inventory
            ? ($variantStock <= 0 ? 'Out of stock' : ($variantStock <= 5 ? 'Only '.$variantStock.' left' : 'In stock'))
            : 'In stock';
        $stockClass = $product->track_inventory
            ? ($variantStock <= 0 ? 'fm-stock-out' : ($variantStock <= 5 ? 'fm-stock-low' : 'fm-stock-in'))
            : 'fm-stock-in';
        $cartKey = $product->id.':'.($selectedVariant?->id ?? 0);
        $cartEntry = $cartLookup[$cartKey] ?? null;
        $quantity = (int) data_get($cartEntry, 'quantity', 0);
        $cartItemId = data_get($cartEntry, 'cart_item_id');
        $isWishlisted = in_array($product->id, $wishlistIds ?? [], true);
        $description = trim((string) ($product->description ?: $product->short_description));
        $attributes = collect($product->attributes ?? [])->filter(fn ($value) => filled(is_array($value) ? json_encode($value) : $value));
        $ingredientSource = $product->ingredients_translations[app()->getLocale()] ?? $product->ingredients_translations['en'] ?? $product->ingredients_translations ?? [];
        $ingredients = collect(is_array($ingredientSource) ? $ingredientSource : preg_split('/[,|\\n]+/', (string) $ingredientSource))->map(fn ($item) => trim((string) $item))->filter()->take(10)->values();
        $tagSource = $product->tags_translations[app()->getLocale()] ?? $product->tags_translations['en'] ?? $product->tags_translations ?? [];
        $tags = collect(is_array($tagSource) ? $tagSource : preg_split('/[,|\\n]+/', (string) $tagSource))->map(fn ($item) => trim((string) $item))->filter()->take(8)->values();
        $variantPayload = $product->variants->map(function ($variant) use ($product, $productImages, $cartLookup) {
            $variantImages = collect($variant->images ?? [])
                ->map(fn ($image) => \App\Support\StorefrontPresenter::mediaUrl($image) ?: $image)
                ->filter()
                ->values()
                ->all();
            $images = count($variantImages) ? $variantImages : $productImages;
            $price = (float) ($variant->price ?? $product->base_price ?? 0);
            $compare = (float) ($variant->compare_price ?? $product->compare_price ?? 0);
            $cartKey = $product->id.':'.($variant->id ?? 0);
            $cartEntry = $cartLookup[$cartKey] ?? null;
            $stock = $product->track_inventory ? (int) ($variant->stock_quantity ?? 0) : null;

            return [
                'id' => $variant->id,
                'name' => $variant->name ?: 'Default',
                'display_name' => $variant->name ?: ($product->short_description ?: 'Standard pack'),
                'price' => $price,
                'price_label' => \App\Support\StorefrontPresenter::money($price),
                'compare_price' => $compare > $price ? $compare : null,
                'compare_label' => $compare > $price ? \App\Support\StorefrontPresenter::money($compare) : null,
                'discount' => $compare > $price ? (int) round((($compare - $price) / max($compare, 1)) * 100) : null,
                'stock' => $stock,
                'stock_label' => $stock === null ? 'In stock' : ($stock <= 0 ? 'Out of stock' : ($stock <= 5 ? 'Only '.$stock.' left' : 'In stock')),
                'stock_class' => $stock === null ? 'fm-stock-in' : ($stock <= 0 ? 'fm-stock-out' : ($stock <= 5 ? 'fm-stock-low' : 'fm-stock-in')),
                'sku' => (string) ($variant->sku ?? ''),
                'weight' => (string) ($variant->weight ?? ''),
                'color' => (string) ($variant->color ?? ''),
                'color_hex' => (string) ($variant->color_hex ?? ''),
                'size' => (string) ($variant->size ?? ''),
                'custom_attributes' => $variant->custom_attributes ?? [],
                'images' => $images,
                'cart_key' => $cartKey,
                'cart_quantity' => (int) data_get($cartEntry, 'quantity', 0),
                'cart_item_id' => data_get($cartEntry, 'cart_item_id'),
                'is_out_of_stock' => $stock !== null && $stock <= 0,
            ];
        })->values();
        if ($variantPayload->isEmpty()) {
            $fallbackPrice = (float) ($product->base_price ?? 0);
            $fallbackCompare = (float) ($product->compare_price ?? 0);
            $cartEntry = $cartLookup[$product->id.':0'] ?? null;
            $variantPayload = collect([[
                'id' => null,
                'name' => 'Default',
                'display_name' => $product->short_description ?: 'Standard pack',
                'price' => $fallbackPrice,
                'price_label' => \App\Support\StorefrontPresenter::money($fallbackPrice),
                'compare_price' => $fallbackCompare > $fallbackPrice ? $fallbackCompare : null,
                'compare_label' => $fallbackCompare > $fallbackPrice ? \App\Support\StorefrontPresenter::money($fallbackCompare) : null,
                'discount' => $fallbackCompare > $fallbackPrice ? (int) round((($fallbackCompare - $fallbackPrice) / max($fallbackCompare, 1)) * 100) : null,
                'stock' => $product->track_inventory ? (int) ($product->available_quantity ?? $product->stock_quantity ?? 0) : null,
                'stock_label' => $product->track_inventory && (int) ($product->available_quantity ?? $product->stock_quantity ?? 0) <= 0 ? 'Out of stock' : 'In stock',
                'stock_class' => $product->track_inventory && (int) ($product->available_quantity ?? $product->stock_quantity ?? 0) <= 0 ? 'fm-stock-out' : 'fm-stock-in',
                'sku' => (string) ($product->sku ?? ''),
                'weight' => '',
                'color' => '',
                'color_hex' => '',
                'size' => '',
                'custom_attributes' => [],
                'images' => $productImages,
                'cart_key' => $product->id.':0',
                'cart_quantity' => (int) data_get($cartEntry, 'quantity', 0),
                'cart_item_id' => data_get($cartEntry, 'cart_item_id'),
                'is_out_of_stock' => $product->track_inventory && (int) ($product->available_quantity ?? $product->stock_quantity ?? 0) <= 0,
            ]]);
        }
        $initialImages = $variantPayload->first()['images'] ?: $productImages;
        $initialImage = $initialImages[0] ?? null;
        
        // Store URL
        $storeUrl = $product->store 
            ? route('storefront.stores.show', ['store' => $product->store] + ($storefrontQuery ?? []))
            : '#';
        
        // Brand URL
        $brandUrl = $product->brand 
            ? route('storefront.search', array_merge($storefrontQuery ?? [], ['brand' => $product->brand->slug]))
            : '#';
    @endphp

    <div class="fm-product-container"
         data-product-detail
         data-product-card
         data-product-id="{{ $product->id }}"
         data-selected-variant="{{ $selectedVariant?->id ?? '' }}"
         data-cart-key="{{ $cartKey }}"
         data-variants='@json($variantPayload)'
    >
        {{-- ===== BREADCRUMB ===== --}}
        <nav class="fm-product-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('storefront.home', $storefrontQuery ?? []) }}">Home</a>
            <span>/</span>
            @if($product->category)
                <a href="{{ route('storefront.categories.show', ['category' => $product->category] + ($storefrontQuery ?? [])) }}">{{ $product->category->name }}</a>
                <span>/</span>
            @endif
            <span class="fm-breadcrumb-current">{{ $product->name }}</span>
        </nav>

        {{-- ===== HERO ===== --}}
        <section class="fm-product-hero">
            <div class="fm-product-media" data-product-gallery>
                {{-- Top Actions --}}
                <div class="fm-product-top-actions">
                    <button type="button" data-product-back aria-label="Go back">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="15 18 9 12 15 6"/>
                        </svg>
                    </button>
                    <div style="display:flex;gap:4px;">
                        @auth
                            <button type="button" class="{{ $isWishlisted ? 'is-wishlisted' : '' }}" data-product-wishlist="{{ route('storefront.wishlist.toggle', $product) }}" aria-label="Save product">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                                    <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 1 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8Z"/>
                                </svg>
                            </button>
                        @else
                            <a href="{{ route('login') }}" aria-label="Sign in to save product">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                                    <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 1 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8Z"/>
                                </svg>
                            </a>
                        @endauth
                        <button type="button" data-product-share aria-label="Share product">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 12v8h16v-8"/>
                                <polyline points="16 6 12 2 8 6"/>
                                <line x1="12" y1="2" x2="12" y2="15"/>
                            </svg>
                        </button>
                    </div>
                </div>

                {{-- Discount Badge --}}
                @if($discountPercent)
                    <span class="fm-product-hero-discount" data-product-discount>{{ $discountPercent }}%<small>OFF</small></span>
                @else
                    <span class="fm-product-hero-discount" data-product-discount hidden></span>
                @endif

                {{-- Main Image (desktop) --}}
                <div class="fm-product-image-stage" data-product-image-stage>
                    @if($initialImage)
                        <img src="{{ $initialImage }}" alt="{{ $product->name }}" data-product-main-image fetchpriority="high">
                    @else
                        <div class="fm-product-image-placeholder">
                            <span>{{ Str::upper(Str::substr($product->name, 0, 1)) }}</span>
                            <small>{{ $product->category?->name ?? trans_key('storefront.fallbacks.product') }}</small>
                        </div>
                    @endif
                </div>

                {{-- Thumbnails (desktop) --}}
                @if(count($initialImages) > 1)
                    <div class="fm-product-thumbs" data-product-thumbs>
                        @foreach($initialImages as $index => $galleryImage)
                            <button type="button" class="{{ $index === 0 ? 'is-active' : '' }}" data-product-thumb="{{ $index }}">
                                <img src="{{ $galleryImage }}" alt="{{ $product->name }} thumbnail {{ $index + 1 }}" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif

                {{-- Swipeable carousel + dots (mobile/PWA) — same image set,
                     touch-scrollable instead of a tap-to-switch thumbnail
                     strip; renderImages() keeps this in sync on variant
                     change the same way it updates the desktop stage. --}}
                <div class="fm-product-gallery-track" data-product-gallery-track>
                    @if(count($initialImages))
                        @foreach($initialImages as $index => $galleryImage)
                            <img src="{{ $galleryImage }}" alt="{{ $product->name }} {{ $index + 1 }}" loading="{{ $index === 0 ? 'eager' : 'lazy' }}">
                        @endforeach
                    @else
                        <div class="fm-product-image-placeholder">
                            <span>{{ Str::upper(Str::substr($product->name, 0, 1)) }}</span>
                            <small>{{ $product->category?->name ?? trans_key('storefront.fallbacks.product') }}</small>
                        </div>
                    @endif
                </div>
                @if(count($initialImages) > 1)
                    <div class="fm-product-gallery-dots" data-product-gallery-dots>
                        @foreach($initialImages as $index => $galleryImage)
                            <button type="button" class="{{ $index === 0 ? 'is-active' : '' }}" data-product-gallery-dot="{{ $index }}" aria-label="Image {{ $index + 1 }}"></button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Summary --}}
            <div class="fm-product-summary">
                <div class="fm-product-meta-line">
                    @if($etaLabel)
                        <span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"/>
                                <polyline points="12 6 12 12 16 14"/>
                            </svg>
                            {{ $etaLabel }}
                        </span>
                    @endif
                    @if($rating)
                        <span class="fm-rating">
                            <svg viewBox="0 0 24 24" fill="currentColor">
                                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                            </svg>
                            {{ $rating }} ({{ $ratingCount }})
                        </span>
                    @endif
                </div>

                @if($product->brand)
                    <a href="{{ $brandUrl }}" class="fm-product-brand" data-product-brand-open>{{ $product->brand->name }}</a>
                @endif

                <h1>{{ $product->name }}</h1>
                <p class="fm-product-unit" data-product-unit>{{ $selectedVariant?->name ?: ($product->short_description ?: $product->category?->name) }}</p>

                <div class="fm-product-price-row">
                    <strong data-product-price>{{ \App\Support\StorefrontPresenter::money($price) }}</strong>
                    @if($hasDiscount)
                        <del data-product-compare>{{ \App\Support\StorefrontPresenter::money($comparePrice) }}</del>
                        <span class="fm-price-discount" data-product-discount-label>Save {{ \App\Support\StorefrontPresenter::money((float) $comparePrice - (float) $price) }}</span>
                    @else
                        <del data-product-compare hidden></del>
                        <span class="fm-price-discount" data-product-discount-label hidden></span>
                    @endif
                </div>

                {{-- ===== PURCHASE PANEL ===== --}}
                <div class="fm-product-purchase">
                    <div class="fm-purchase-info">
                        <span data-product-bottom-unit>{{ $selectedVariant?->name ?: 'Selected item' }}</span>
                        <strong data-product-bottom-price>{{ \App\Support\StorefrontPresenter::money($price) }}</strong>
                    </div>
                    <form action="{{ route('storefront.cart.items.store') }}" method="POST" data-cart-form data-product-id="{{ $product->id }}" data-variant-id="{{ $selectedVariant?->id ?? '' }}" data-cart-item-id="{{ $cartItemId ?? '' }}">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <input type="hidden" name="product_variant_id" value="{{ $selectedVariant?->id ?? '' }}">
                        <input type="hidden" name="quantity" value="{{ $quantity > 0 ? $quantity : 1 }}" data-cart-quantity-input>
                        @if($variantStock !== null && $variantStock <= 0)
                            <button type="button" class="fm-purchase-action is-unavailable" disabled>Out of stock</button>
                        @elseif($quantity > 0 && $cartItemId)
                            <div class="fm-purchase-stepper" data-cart-stepper>
                                <button type="button" data-cart-decrement data-cart-item-id="{{ $cartItemId }}" data-product-id="{{ $product->id }}" data-variant-id="{{ $selectedVariant?->id ?? '' }}" aria-label="Decrease quantity">−</button>
                                <strong data-cart-quantity>{{ $quantity }}</strong>
                                <button type="button" data-cart-increment data-cart-item-id="{{ $cartItemId }}" data-product-id="{{ $product->id }}" data-variant-id="{{ $selectedVariant?->id ?? '' }}" aria-label="Increase quantity">+</button>
                            </div>
                        @else
                            <button type="submit" class="fm-purchase-action" data-cart-submit>Add to cart</button>
                        @endif
                    </form>
                    @if($variantStock === null || $variantStock > 0)
                        <a href="{{ route('storefront.checkout') }}" class="fm-buy-now">Buy Now</a>
                    @endif
                </div>

                <div class="fm-product-chips">
                    <span class="{{ $stockClass }}" data-product-stock>{{ $stockLabel }}</span>
                    @if($etaLabel)
                        <span class="fm-chip-eta">Fast delivery · {{ $etaLabel }}</span>
                    @endif
                    @if($selectedVariant?->sku)
                        <span data-product-sku>SKU {{ $selectedVariant->sku }}</span>
                    @else
                        <span data-product-sku hidden></span>
                    @endif
                    @if($selectedVariant?->weight)
                        <span data-product-weight>{{ $selectedVariant->weight }}</span>
                    @else
                        <span data-product-weight hidden></span>
                    @endif
                </div>
            </div>
        </section>

        {{-- ===== TRUST BADGES ===== --}}
        <div class="fm-product-panel fm-trust-badges">
            <h2>Why shop from {{ config('app.name', 'us') }}?</h2>
            <div class="fm-trust-badges__grid">
                <div class="fm-trust-badge">
                    <span class="fm-trust-badge__icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    </span>
                    <div>
                        <strong>Fast delivery</strong>
                        <p>Get your order delivered quickly from stores near you.</p>
                    </div>
                </div>
                <div class="fm-trust-badge">
                    <span class="fm-trust-badge__icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </span>
                    <div>
                        <strong>Best prices</strong>
                        <p>Competitive pricing with regular deals and offers.</p>
                    </div>
                </div>
                <div class="fm-trust-badge">
                    <span class="fm-trust-badge__icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/></svg>
                    </span>
                    <div>
                        <strong>Wide assortment</strong>
                        <p>Products across every category, all in one place.</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ===== HIGHLIGHTS ===== --}}
        <div class="fm-product-highlights">
            <article>
                <span>Sold by</span>
                @if($product->store)
                    <a href="{{ $storeUrl }}">{{ $product->store->name }}</a>
                @else
                    <strong>Store</strong>
                @endif
            </article>
            <article>
                <span>Category</span>
                @if($product->category)
                    <a href="{{ route('storefront.categories.show', ['category' => $product->category] + ($storefrontQuery ?? [])) }}">{{ $product->category->name }}</a>
                @else
                    <strong>Product</strong>
                @endif
            </article>
            <article>
                <span>Brand</span>
                @if($product->brand)
                    <a href="{{ $brandUrl }}" data-product-brand-open>{{ $product->brand->name }}</a>
                @else
                    <strong>Local pick</strong>
                @endif
            </article>
            <article>
                <span>Returns</span>
                <strong>24 hrs</strong>
            </article>
            <button type="button" id="fmViewDetailsBtn" data-product-details-open>View full details</button>
        </div>

        {{-- ===== VARIANTS ===== --}}
        @if($variantPayload->count() > 1)
            <div class="fm-product-panel">
                <h2>Select variant</h2>
                <div class="fm-product-variants">
                    @foreach($variantPayload as $variant)
                        <button
                            type="button"
                            class="{{ ($variant['id'] ?? null) === $selectedVariant?->id ? 'is-active' : '' }} {{ $variant['is_out_of_stock'] ? 'is-disabled' : '' }}"
                            data-product-variant="{{ $variant['id'] ?? '' }}"
                            @disabled($variant['is_out_of_stock'])
                        >
                            @if($variant['discount'])
                                <span class="fm-variant-discount">{{ $variant['discount'] }}%<small>OFF</small></span>
                            @endif
                            <span class="fm-variant-name">
                                @if($variant['color'] || $variant['color_hex'])
                                    <i style="--swatch: {{ $variant['color_hex'] ?: $variant['color'] }}"></i>
                                @endif
                                {{ $variant['display_name'] }}
                            </span>
                            <span class="fm-variant-price-row">
                                <strong>{{ $variant['price_label'] }}</strong>
                                @if($variant['compare_label'])
                                    <del>{{ $variant['compare_label'] }}</del>
                                @endif
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- ===== OFFERS ===== --}}
        @if(($productCoupons ?? collect())->count() || ($productPromotions ?? collect())->count())
            <div class="fm-product-panel">
                <h2>Available offers</h2>
                <div class="fm-product-offers">
                    @foreach(($productCoupons ?? collect())->take(3) as $coupon)
                        <article>
                            <span>{{ $coupon->code }}</span>
                            <strong>{{ $coupon->title ?: \App\Support\StorefrontPresenter::couponDiscountLabel($coupon) }}</strong>
                            <p>{{ \App\Support\StorefrontPresenter::couponMinimumLabel($coupon) }}</p>
                        </article>
                    @endforeach
                    @foreach(($productPromotions ?? collect())->take(2) as $promotion)
                        <article>
                            <span>Offer</span>
                            <strong>{{ $promotion->title }}</strong>
                            <p>{{ $promotion->subtitle ?: 'Limited time seller promotion.' }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- ===== PRODUCT DETAIL TABS (description / ingredients / specifications) =====
             Same $description/$tags/$ingredients/$attributes data as before, just
             presented as tabs instead of always-stacked sections. Only tabs backed
             by real, already-fetched data are shown — no placeholder Nutrition/
             FAQ/Reviews tabs invented for content that doesn't exist. --}}
        @php
            $fmTabsAvailable = collect([
                'description' => (bool) ($description || $tags->isNotEmpty()),
                'ingredients' => $ingredients->isNotEmpty(),
                'specifications' => $attributes->isNotEmpty(),
            ])->filter();
            $fmFirstTab = $fmTabsAvailable->keys()->first();
        @endphp
        @if($fmTabsAvailable->isNotEmpty())
            <div class="fm-product-panel fm-product-tabs" data-product-tabs>
                <div class="fm-tabs-nav" role="tablist">
                    @if($fmTabsAvailable->has('description'))
                        <button type="button" class="fm-tab-btn {{ $fmFirstTab === 'description' ? 'is-active' : '' }}" data-tab-target="description" role="tab">Description</button>
                    @endif
                    @if($fmTabsAvailable->has('ingredients'))
                        <button type="button" class="fm-tab-btn {{ $fmFirstTab === 'ingredients' ? 'is-active' : '' }}" data-tab-target="ingredients" role="tab">Ingredients</button>
                    @endif
                    @if($fmTabsAvailable->has('specifications'))
                        <button type="button" class="fm-tab-btn {{ $fmFirstTab === 'specifications' ? 'is-active' : '' }}" data-tab-target="specifications" role="tab">Specifications</button>
                    @endif
                </div>
                <div class="fm-tabs-body">
                    @if($fmTabsAvailable->has('description'))
                        <div class="fm-tab-panel {{ $fmFirstTab === 'description' ? 'is-active' : '' }}" data-tab-panel="description">
                            @if($description)
                                <p>{{ $description }}</p>
                            @endif
                            @if($tags->isNotEmpty())
                                <div class="fm-tag-group">
                                    @foreach($tags as $tag)
                                        <span>{{ $tag }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                    @if($fmTabsAvailable->has('ingredients'))
                        <div class="fm-tab-panel {{ $fmFirstTab === 'ingredients' ? 'is-active' : '' }}" data-tab-panel="ingredients">
                            <div class="fm-ingredient-group">
                                @foreach($ingredients as $ingredient)
                                    <span>{{ $ingredient }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @if($fmTabsAvailable->has('specifications'))
                        <div class="fm-tab-panel {{ $fmFirstTab === 'specifications' ? 'is-active' : '' }}" data-tab-panel="specifications">
                            <div class="fm-spec-table">
                                @foreach($attributes as $key => $value)
                                    <div class="fm-spec-row">
                                        <span>{{ Str::headline((string) $key) }}</span>
                                        <strong>{{ is_array($value) ? implode(', ', $value) : $value }}</strong>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        {{-- ===== RELATED PRODUCTS ===== --}}
        @if(($relatedProducts ?? collect())->count())
            <div class="fm-related-section">
                <div class="fm-related-head">
                    <div>
                        <h2>Similar products</h2>
                        <p>More picks from this store.</p>
                    </div>
                    @if($product->store)
                        <a href="{{ route('storefront.search', array_merge($storefrontQuery ?? [], ['store' => $product->store->slug])) }}">View all</a>
                    @endif
                </div>
                <div class="fm-product-grid">
                    @foreach($relatedProducts as $relatedProduct)
                        @include('storefront.partials.product-card', ['product' => $relatedProduct])
                    @endforeach
                </div>
            </div>
        @endif
    </div>


    {{-- ===== DETAILS POPUP ===== --}}
    <div class="sf-category-modal fm-product-popup fm-product-details-sheet" id="fmDetailsSheet" data-product-details-sheet hidden>
        <button type="button" class="sf-category-modal__backdrop" id="fmSheetBackdrop" data-product-details-close aria-label="Close details"></button>
        <section class="sf-category-modal__panel" role="dialog" aria-modal="true" aria-labelledby="fmSheetTitle">
            <div class="sf-category-modal__head">
                <div>
                    <span>Full details</span>
                    <h2 id="fmSheetTitle">{{ $product->name }}</h2>
                </div>
                <button type="button" id="fmSheetCloseBtn" data-product-details-close aria-label="Close details">×</button>
            </div>
            <div class="fm-product-modal-list">
                <article>
                    <span>Variant</span>
                    <strong data-sheet-variant>{{ $selectedVariant?->name ?: 'Default' }}</strong>
                </article>
                <article>
                    <span>Stock</span>
                    <strong data-sheet-stock>{{ $stockLabel }}</strong>
                </article>
                @if($product->category?->name)
                    <article>
                        <span>Category</span>
                        <strong><a href="{{ route('storefront.categories.show', ['category' => $product->category] + ($storefrontQuery ?? [])) }}">{{ $product->category->name }}</a></strong>
                    </article>
                @endif
                @if($product->brand?->name)
                    <article>
                        <span>Brand</span>
                        <strong><a href="{{ $brandUrl }}" data-product-brand-open>{{ $product->brand->name }}</a></strong>
                    </article>
                @endif
                @if($product->store?->name)
                    <article>
                        <span>Store</span>
                        <strong><a href="{{ $storeUrl }}">{{ $product->store->name }}</a></strong>
                    </article>
                @endif
                @foreach($attributes as $key => $value)
                    <article>
                        <span>{{ Str::headline((string) $key) }}</span>
                        <strong>{{ is_array($value) ? implode(', ', $value) : $value }}</strong>
                    </article>
                @endforeach
                @if($description)
                    <article class="is-full">
                        <span>Description</span>
                        <strong>{{ $description }}</strong>
                    </article>
                @endif
            </div>
        </section>
    </div>

    @if($product->brand)
        {{-- ===== BRAND POPUP ===== --}}
        <div class="sf-category-modal fm-product-popup fm-product-brand-sheet" id="fmBrandSheet" data-product-brand-sheet hidden>
            <button type="button" class="sf-category-modal__backdrop" data-product-brand-close aria-label="Close brand"></button>
            <section class="sf-category-modal__panel" role="dialog" aria-modal="true" aria-labelledby="fmBrandSheetTitle">
                <div class="sf-category-modal__head">
                    <div>
                        <span>Brand</span>
                        <h2 id="fmBrandSheetTitle">{{ $product->brand->name }}</h2>
                    </div>
                    <button type="button" data-product-brand-close aria-label="Close brand">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="sf-category-modal__grid fm-product-brand-grid">
                    <a href="{{ $brandUrl }}" class="sf-category-modal__item">
                        <span>
                            <b>{{ Str::upper(Str::substr($product->brand->name, 0, 1)) }}</b>
                        </span>
                        <strong>View brand products</strong>
                    </a>
                    @if($product->category)
                        <a href="{{ route('storefront.categories.show', ['category' => $product->category] + ($storefrontQuery ?? [])) }}" class="sf-category-modal__item">
                            <span>
                                <b>{{ Str::upper(Str::substr($product->category->name, 0, 1)) }}</b>
                            </span>
                            <strong>{{ $product->category->name }}</strong>
                        </a>
                    @endif
                    @if($product->store)
                        <a href="{{ $storeUrl }}" class="sf-category-modal__item">
                            <span>
                                <b>{{ Str::upper(Str::substr($product->store->name, 0, 1)) }}</b>
                            </span>
                            <strong>{{ $product->store->name }}</strong>
                        </a>
                    @endif
                </div>
            </section>
        </div>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    // ==========================================
    // PRODUCT DETAIL TABS
    // ==========================================
    document.querySelectorAll('[data-product-tabs]').forEach((tabs) => {
        const buttons = tabs.querySelectorAll('[data-tab-target]');
        const panels = tabs.querySelectorAll('[data-tab-panel]');
        buttons.forEach((button) => {
            button.addEventListener('click', () => {
                const target = button.dataset.tabTarget;
                buttons.forEach((b) => b.classList.toggle('is-active', b === button));
                panels.forEach((panel) => panel.classList.toggle('is-active', panel.dataset.tabPanel === target));
            });
        });
    });

    const root = document.querySelector('[data-product-detail]');
    if (!(root instanceof HTMLElement)) return;

    const variants = JSON.parse(root.getAttribute('data-variants') || '[]');
    let selected = variants.find((variant) => String(variant.id || '') === String(root.getAttribute('data-selected-variant') || '')) || variants[0] || null;
    let activeImageIndex = 0;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // ==========================================
    // PRODUCT POPUPS
    // ==========================================
    const sheet = document.getElementById('fmDetailsSheet');
    const brandSheet = document.getElementById('fmBrandSheet');
    
    function openDetailsSheet() {
        if (!sheet) return;
        sheet.removeAttribute('hidden');
        sheet.classList.add('fm-sheet-visible');
        document.body.classList.add('sf-modal-open', 'fm-sheet-open');
        document.body.style.overflow = 'hidden';
    }

    function closeDetailsSheet() {
        if (!sheet) return;
        sheet.setAttribute('hidden', '');
        sheet.classList.remove('fm-sheet-visible');
        if (!brandSheet || brandSheet.hasAttribute('hidden')) {
            document.body.classList.remove('fm-sheet-open', 'sf-modal-open');
            document.body.style.overflow = '';
        }
    }

    function openBrandSheet() {
        if (!brandSheet) return;
        brandSheet.removeAttribute('hidden');
        brandSheet.classList.add('fm-sheet-visible');
        document.body.classList.add('sf-modal-open', 'fm-sheet-open');
        document.body.style.overflow = 'hidden';
    }

    function closeBrandSheet() {
        if (!brandSheet) return;
        brandSheet.setAttribute('hidden', '');
        brandSheet.classList.remove('fm-sheet-visible');
        if (!sheet || sheet.hasAttribute('hidden')) {
            document.body.classList.remove('fm-sheet-open', 'sf-modal-open');
            document.body.style.overflow = '';
        }
    }

    function closeProductPopups() {
        closeDetailsSheet();
        closeBrandSheet();
        document.body.classList.remove('fm-sheet-open', 'sf-modal-open');
        document.body.style.overflow = '';
    }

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
    // RENDER FUNCTIONS
    // ==========================================
    function renderPurchase() {
        const form = root.querySelector('[data-cart-form]');
        if (!(form instanceof HTMLFormElement) || !selected) return;

        const quantity = Number(selected.cart_quantity || 0);
        const itemId = selected.cart_item_id || '';
        form.setAttribute('data-variant-id', selected.id || '');
        form.setAttribute('data-cart-item-id', itemId ? String(itemId) : '');
        form.querySelector('[name="product_variant_id"]')?.setAttribute('value', selected.id || '');

        if (selected.is_out_of_stock) {
            form.innerHTML = `
                <input type="hidden" name="_token" value="${csrfToken}">
                <input type="hidden" name="product_id" value="${root.getAttribute('data-product-id') || ''}">
                <input type="hidden" name="product_variant_id" value="${selected.id || ''}">
                <input type="hidden" name="quantity" value="1" data-cart-quantity-input>
                <button type="button" class="fm-purchase-action is-unavailable" disabled>Out of stock</button>
            `;
            return;
        }

        if (quantity > 0 && itemId) {
            form.innerHTML = `
                <input type="hidden" name="_token" value="${csrfToken}">
                <input type="hidden" name="product_id" value="${root.getAttribute('data-product-id') || ''}">
                <input type="hidden" name="product_variant_id" value="${selected.id || ''}">
                <input type="hidden" name="quantity" value="${quantity}" data-cart-quantity-input>
                <div class="fm-purchase-stepper" data-cart-stepper>
                    <button type="button" data-cart-decrement data-cart-item-id="${itemId}" data-product-id="${root.getAttribute('data-product-id') || ''}" data-variant-id="${selected.id || ''}" aria-label="Decrease quantity">−</button>
                    <strong data-cart-quantity>${quantity}</strong>
                    <button type="button" data-cart-increment data-cart-item-id="${itemId}" data-product-id="${root.getAttribute('data-product-id') || ''}" data-variant-id="${selected.id || ''}" aria-label="Increase quantity">+</button>
                </div>
            `;
            return;
        }

        form.innerHTML = `
            <input type="hidden" name="_token" value="${csrfToken}">
            <input type="hidden" name="product_id" value="${root.getAttribute('data-product-id') || ''}">
            <input type="hidden" name="product_variant_id" value="${selected.id || ''}">
            <input type="hidden" name="quantity" value="1" data-cart-quantity-input>
            <button type="submit" class="fm-purchase-action" data-cart-submit>Add to cart</button>
        `;
    }

    function renderImages() {
        const images = selected?.images || [];
        activeImageIndex = Math.min(activeImageIndex, Math.max(images.length - 1, 0));
        const activeImage = images[activeImageIndex] || '';
        const mainImage = root.querySelector('[data-product-main-image]');
        const imageStage = root.querySelector('[data-product-image-stage]');

        if (activeImage && mainImage instanceof HTMLImageElement) {
            mainImage.src = activeImage;
            mainImage.hidden = false;
            mainImage.alt = root.querySelector('h1')?.textContent || 'Product image';
        } else if (imageStage instanceof HTMLElement && !mainImage) {
            const placeholder = imageStage.querySelector('[data-product-placeholder]');
            if (!placeholder) {
                imageStage.innerHTML = `
                    <div class="fm-product-image-placeholder">
                        <span>${root.querySelector('h1')?.textContent?.charAt(0)?.toUpperCase() || 'P'}</span>
                        <small>${root.querySelector('[data-product-unit]')?.textContent || 'Product'}</small>
                    </div>
                `;
            }
        }

        const thumbs = root.querySelector('[data-product-thumbs]');
        if (thumbs instanceof HTMLElement && images.length > 1) {
            thumbs.innerHTML = images.map((image, index) => `
                <button type="button" class="${index === activeImageIndex ? 'is-active' : ''}" data-product-thumb="${index}">
                    <img src="${image}" alt="Thumbnail ${index + 1}" loading="lazy">
                </button>
            `).join('');
        }

        const track = root.querySelector('[data-product-gallery-track]');
        if (track instanceof HTMLElement && images.length) {
            const productName = root.querySelector('h1')?.textContent || 'Product image';
            track.innerHTML = images.map((image, index) => `
                <img src="${image}" alt="${productName} ${index + 1}" loading="${index === 0 ? 'eager' : 'lazy'}">
            `).join('');
            track.scrollTo({ left: activeImageIndex * track.clientWidth, behavior: 'auto' });
        }

        const dots = root.querySelector('[data-product-gallery-dots]');
        if (dots instanceof HTMLElement) {
            if (images.length > 1) {
                dots.hidden = false;
                dots.innerHTML = images.map((_, index) => `
                    <button type="button" class="${index === activeImageIndex ? 'is-active' : ''}" data-product-gallery-dot="${index}" aria-label="Image ${index + 1}"></button>
                `).join('');
            } else {
                dots.hidden = true;
                dots.innerHTML = '';
            }
        }
    }

    function render() {
        if (!selected) return;

        root.setAttribute('data-selected-variant', selected.id || '');
        root.setAttribute('data-cart-key', selected.cart_key || `${root.getAttribute('data-product-id')}:0`);

        // Price
        const price = root.querySelector('[data-product-price]');
        if (price) price.textContent = selected.price_label || '';
        const bottomPrice = root.querySelector('[data-product-bottom-price]');
        if (bottomPrice) bottomPrice.textContent = selected.price_label || '';

        // Unit
        const unit = root.querySelector('[data-product-unit]');
        if (unit) unit.textContent = selected.display_name || selected.name || '';
        const bottomUnit = root.querySelector('[data-product-bottom-unit]');
        if (bottomUnit) bottomUnit.textContent = selected.display_name || selected.name || '';

        // Stock
        const stock = root.querySelector('[data-product-stock]');
        if (stock) {
            stock.textContent = selected.stock_label || 'In stock';
            stock.className = selected.stock_class || 'fm-stock-in';
        }

        // SKU
        const sku = root.querySelector('[data-product-sku]');
        if (sku) {
            if (selected.sku) {
                sku.hidden = false;
                sku.textContent = `SKU ${selected.sku}`;
            } else {
                sku.hidden = true;
            }
        }

        // Weight
        const weight = root.querySelector('[data-product-weight]');
        if (weight) {
            if (selected.weight) {
                weight.hidden = false;
                weight.textContent = selected.weight;
            } else {
                weight.hidden = true;
            }
        }

        // Compare price
        const compare = root.querySelector('[data-product-compare]');
        const discountLabel = root.querySelector('[data-product-discount-label]');
        if (compare && discountLabel) {
            if (selected.compare_label && selected.discount) {
                compare.hidden = false;
                compare.textContent = selected.compare_label;
                discountLabel.hidden = false;
                discountLabel.textContent = `Save ${selected.compare_label}`;
            } else {
                compare.hidden = true;
                discountLabel.hidden = true;
            }
        }

        // Discount badge
        const discountBadge = root.querySelector('[data-product-discount]');
        if (discountBadge) {
            if (selected.discount) {
                discountBadge.hidden = false;
                discountBadge.innerHTML = `${selected.discount}%<small>OFF</small>`;
            } else {
                discountBadge.hidden = true;
            }
        }

        // Sheet
        const sheetVariant = root.querySelector('[data-sheet-variant]');
        if (sheetVariant) sheetVariant.textContent = selected.display_name || selected.name || 'Default';
        const sheetStock = root.querySelector('[data-sheet-stock]');
        if (sheetStock) sheetStock.textContent = selected.stock_label || 'In stock';

        // Variant buttons
        root.querySelectorAll('[data-product-variant]').forEach((button) => {
            button.classList.toggle('is-active', String(button.getAttribute('data-product-variant') || '') === String(selected.id || ''));
        });

        renderImages();
        renderPurchase();
    }

    // ==========================================
    // EVENT LISTENERS
    // ==========================================

    // Swipe the mobile gallery — update the active dot to match scroll position.
    (function bindGalleryScroll() {
        const track = root.querySelector('[data-product-gallery-track]');
        if (!(track instanceof HTMLElement)) return;
        let scrollTimeout = null;
        track.addEventListener('scroll', function() {
            if (scrollTimeout) window.clearTimeout(scrollTimeout);
            scrollTimeout = window.setTimeout(function() {
                const width = track.clientWidth || 1;
                const index = Math.round(track.scrollLeft / width);
                activeImageIndex = index;
                root.querySelectorAll('[data-product-gallery-dot]').forEach((dot, idx) => {
                    dot.classList.toggle('is-active', idx === index);
                });
            }, 100);
        }, { passive: true });
    })();

    root.addEventListener('click', async function(event) {
        const variantButton = event.target.closest('[data-product-variant]');
        const thumb = event.target.closest('[data-product-thumb]');
        const galleryDot = event.target.closest('[data-product-gallery-dot]');
        const back = event.target.closest('[data-product-back]');
        const share = event.target.closest('[data-product-share]');
        const wishlist = event.target.closest('[data-product-wishlist]');
        const openDetails = event.target.closest('[data-product-details-open]');
        const openBrand = event.target.closest('[data-product-brand-open]');

        // Variant selection
        if (variantButton) {
            const variantId = variantButton.getAttribute('data-product-variant');
            selected = variants.find((v) => String(v.id || '') === String(variantId)) || selected;
            activeImageIndex = 0;
            render();
        }

        // Thumbnail click
        if (thumb) {
            activeImageIndex = Number(thumb.getAttribute('data-product-thumb') || 0);
            renderImages();
            // Update active state
            root.querySelectorAll('[data-product-thumb]').forEach((btn, idx) => {
                btn.classList.toggle('is-active', idx === activeImageIndex);
            });
        }

        // Gallery dot click — jump the mobile carousel to that image
        if (galleryDot) {
            const index = Number(galleryDot.getAttribute('data-product-gallery-dot') || 0);
            const track = root.querySelector('[data-product-gallery-track]');
            if (track instanceof HTMLElement) {
                track.scrollTo({ left: index * track.clientWidth, behavior: 'smooth' });
            }
        }

        // Back button
        if (back) {
            if (document.referrer && document.referrer.includes(window.location.origin)) {
                window.history.back();
            } else {
                window.location.assign('{{ route('storefront.home', $storefrontQuery ?? []) }}');
            }
        }

        // Share
        if (share) {
            const title = root.querySelector('h1')?.textContent || document.title;
            const url = window.location.href;
            if (navigator.share) {
                await navigator.share({ title, url }).catch(() => {});
            } else if (navigator.clipboard) {
                await navigator.clipboard.writeText(`${title}\n${url}`).catch(() => {});
                showToast('Product link copied to clipboard', 'success');
            }
        }

        // Wishlist
        if (wishlist) {
            try {
                const response = await fetch(wishlist.getAttribute('data-product-wishlist'), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                if (response.ok) {
                    wishlist.classList.toggle('is-wishlisted');
                    showToast(wishlist.classList.contains('is-wishlisted') ? 'Saved to wishlist' : 'Removed from wishlist', 'success');
                }
            } catch (error) {
                showToast('Failed to update wishlist', 'error');
            }
        }

        // ==========================================
        // DETAILS SHEET - OPEN
        // ==========================================
        if (openDetails) {
            event.preventDefault();
            event.stopPropagation();
            openDetailsSheet();
        }

        if (openBrand) {
            event.preventDefault();
            event.stopPropagation();
            openBrandSheet();
        }
    });

    // ==========================================
    // PRODUCT POPUP EVENTS
    // ==========================================
    const closeButtons = document.querySelectorAll('[data-product-details-close]');
    closeButtons.forEach(function(btn) {
        btn.addEventListener('click', function(event) {
            event.preventDefault();
            event.stopPropagation();
            closeDetailsSheet();
        });
    });

    document.querySelectorAll('[data-product-brand-open]').forEach(function(link) {
        link.addEventListener('click', function(event) {
            event.preventDefault();
            openBrandSheet();
        });
    });

    document.querySelectorAll('[data-product-brand-close]').forEach(function(btn) {
        btn.addEventListener('click', function(event) {
            event.preventDefault();
            closeBrandSheet();
        });
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeProductPopups();
        }
    });

    // ==========================================
    // CART STEPPER EVENTS (dynamic)
    // ==========================================
    root.addEventListener('click', async function(event) {
        const decrement = event.target.closest('[data-cart-decrement]');
        const increment = event.target.closest('[data-cart-increment]');

        if (decrement) {
            event.preventDefault();
            event.stopPropagation();
            await handleQuantityChange(decrement, -1);
        }
        if (increment) {
            event.preventDefault();
            event.stopPropagation();
            await handleQuantityChange(increment, 1);
        }
    });

    async function handleQuantityChange(button, delta) {
        const stepper = button.closest('[data-cart-stepper]') || button.closest('.fm-purchase-stepper');
        const quantityDisplay = stepper?.querySelector('[data-cart-quantity]');
        const cartItemId = button.dataset.cartItemId;
        const productId = button.dataset.productId;
        const variantId = button.dataset.variantId;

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
                    if (selected) {
                        selected.cart_quantity = 0;
                        selected.cart_item_id = null;
                    }
                    renderPurchase();
                    showToast('Removed from cart', 'success');
                }
            } catch (error) {
                showToast('Failed to update cart', 'error');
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
                if (selected) {
                    selected.cart_quantity = newQty;
                }
            }
        } catch (error) {
            showToast('Failed to update cart', 'error');
        }
    }

    // ==========================================
    // CART FORM SUBMIT
    // ==========================================
    root.addEventListener('submit', async function(event) {
        const form = event.target.closest('[data-cart-form]');
        if (!form) return;
        event.preventDefault();

        const submitBtn = form.querySelector('[data-cart-submit]');
        if (submitBtn) {
            submitBtn.textContent = 'Adding...';
            submitBtn.disabled = true;
        }

        try {
            const formData = new FormData(form);
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: formData
            });
            const data = await response.json();

            if (response.ok && data.success) {
                updateCartBadge(data.cart_count ?? data.data?.cart_count ?? 0);
                if (selected) {
                    selected.cart_quantity = 1;
                    selected.cart_item_id = data.cart_item_id || data.data?.cart_item_id || '';
                }
                renderPurchase();
                showToast('Added to cart', 'success');
            } else {
                showToast(data.message || 'Failed to add to cart', 'error');
                if (submitBtn) {
                    submitBtn.textContent = 'Add to cart';
                    submitBtn.disabled = false;
                }
            }
        } catch (error) {
            showToast('Network error', 'error');
            if (submitBtn) {
                submitBtn.textContent = 'Add to cart';
                submitBtn.disabled = false;
            }
        }
    });

    // ==========================================
    // KEYBOARD SHORTCUTS
    // ==========================================
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeDetailsSheet();
        }
    });

    // ==========================================
    // INIT
    // ==========================================
    render();

});
</script>
@endsection
