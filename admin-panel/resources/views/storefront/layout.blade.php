{{-- resources/views/storefront/layout.blade.php --}}
<!DOCTYPE html>
<html lang="{{ current_language() }}" dir="{{ is_rtl() ? 'rtl' : 'ltr' }}">
<head>
    @php
        $documentAppName = trim((string) ($appName ?? \App\Models\AppSetting::getValue('app_name', config('app.name', 'FreshMart'))));
        $storefrontDefaultThemeColor = '#2daa37';
        $storefrontThemeLayout = $selectedStorefrontHomeLayout ?? $storefrontHomeLayout ?? 'v1';
        $storefrontThemeColor = (string) ($storefrontThemeColor ?? $storefrontDefaultThemeColor);
        $storefrontThemeColor = preg_match('/^#[0-9A-Fa-f]{6}$/', $storefrontThemeColor) ? strtoupper($storefrontThemeColor) : $storefrontDefaultThemeColor;
        $storefrontThemeColorDark = (string) ($storefrontThemeColorDark ?? '#1e8a2a');
        $storefrontThemeColorDark = preg_match('/^#[0-9A-Fa-f]{6}$/', $storefrontThemeColorDark) ? strtoupper($storefrontThemeColorDark) : '#1e8a2a';
        $storefrontThemeColorLight = (string) ($storefrontThemeColorLight ?? '#e8f5e9');
        $storefrontThemeColorLight = preg_match('/^#[0-9A-Fa-f]{6}$/', $storefrontThemeColorLight) ? strtoupper($storefrontThemeColorLight) : '#e8f5e9';
        $storefrontThemeColorRgb = (string) ($storefrontThemeColorRgb ?? '45, 170, 55');
        $storefrontThemeColorRgb = preg_match('/^\d{1,3},\s*\d{1,3},\s*\d{1,3}$/', $storefrontThemeColorRgb) ? $storefrontThemeColorRgb : '45, 170, 55';
        $storefrontManifestUrl = asset('manifest.webmanifest');
        if ($storefrontThemeLayout === 'v2' && \Illuminate\Support\Facades\Route::has('storefront.pwa.manifest')) {
            $storefrontManifestUrl = route('storefront.pwa.manifest', array_filter([
                'service' => $selectedService ?? $service ?? request('service'),
                'pwa' => request()->boolean('pwa') ? 1 : null,
            ]));
        }
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('meta_description', $documentAppName.' - local stores and essentials delivered fast')">
    <meta name="theme-color" content="{{ $storefrontThemeColor }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ $documentAppName }}">
    <link rel="manifest" href="{{ $storefrontManifestUrl }}">
    <link rel="apple-touch-icon" href="{{ asset('icon/icon-192x192.png') }}">
    <title>@yield('title', $documentAppName)</title>

    <!-- ========================================== -->
    <!-- STOREFRONT ASSETS -->
    <!-- ========================================== -->
    @vite([
        'resources/css/storefront.css',
        'resources/css/storefront-mobile-fix.css',
        'resources/css/storefront-reference-home.css',
    ])
    <link rel="stylesheet" href="{{ asset('css/storefront-reference-home-live.css') }}?v={{ @filemtime(public_path('css/storefront-reference-home-live.css')) ?: time() }}">

    <!-- ========================================== -->
    <!-- FONTS & ICONS -->
    <!-- ========================================== -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    @php
        $storefrontMapsKey = ($googleMapsApiKey ?? null)
            ?: config('services.google_maps.key')
            ?: config('services.maps.google_places_key')
            ?: config('services.maps.google_maps_key')
            ?: \App\Models\AppSetting::getValue('google_places_api_key')
            ?: \App\Models\AppSetting::getValue('google_maps_api_key')
            ?: \App\Models\AppSetting::getValue('google_maps_key');
    @endphp
    <script defer src="{{ asset('vendor/lottie-player/lottie-player.js') }}?v={{ @filemtime(public_path('vendor/lottie-player/lottie-player.js')) ?: time() }}"></script>
    @if(filled($storefrontMapsKey))
        <script defer src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($storefrontMapsKey) }}&libraries=places&loading=async"></script>
    @endif
    @stack('styles')

    <style>
        /* ==========================================
           GLOBAL STOREFRONT STYLES
           ========================================== */
        :root {
            --sf-primary: {{ $storefrontThemeColor }};
            --sf-primary-dark: {{ $storefrontThemeColorDark }};
            --sf-primary-light: {{ $storefrontThemeColorLight }};
            --sf-primary-rgb: {{ $storefrontThemeColorRgb }};
            --sf-secondary: #ff6b00;
            --sf-accent: #ffc107;
            --sf-bg: #f5f7f8;
            --sf-card-bg: #ffffff;
            --sf-text: #1a1a2e;
            --sf-text-secondary: #6b7280;
            --sf-text-light: #9ca3af;
            --sf-border: #e5e7eb;
            --sf-shadow: 0 2px 8px rgba(0,0,0,0.06);
            --sf-shadow-lg: 0 8px 30px rgba(0,0,0,0.12);
            --sf-radius: 10px;
            --sf-radius-sm: 6px;
            --sf-radius-full: 9999px;
            --sf-transition: 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            --sf-safe-top: env(safe-area-inset-top, 0px);
            --sf-safe-bottom: env(safe-area-inset-bottom, 0px);
            --sf-header-height: 56px;
            --sf-bottom-nav-height: 56px;
            --sf-desktop-max-width: 1200px;
            --sf-desktop-sidebar-width: 220px;

            /* Single source of truth for desktop horizontal spacing, shared by
               header, footer, home, catalog, product and cart containers.
               Fluid gutter matches QuickMart's real desktop margins exactly at
               two calibrated viewports: 80px @1440px, 140px @1920px
               (clamp(24px, 12.5vw - 100px, 140px)); container-max caps
               content at 1640px so the gutter (not the content) keeps
               growing on ultra-wide viewports beyond 1920px. */
            --sf-gutter: clamp(24px, calc(12.5vw - 100px), 140px);
            --sf-container-max: 1640px;

            --fm-primary: var(--sf-primary);
            --fm-primary-dark: var(--sf-primary-dark);
            --fm-primary-light: var(--sf-primary-light);
            --fm-secondary: var(--sf-secondary);
            --fm-accent: var(--sf-accent);
            --fm-bg: var(--sf-bg);
            --fm-card-bg: var(--sf-card-bg);
            --fm-text: var(--sf-text);
            --fm-text-secondary: var(--sf-text-secondary);
            --fm-text-light: var(--sf-text-light);
            --fm-border: var(--sf-border);
            --fm-shadow: var(--sf-shadow);
            --fm-shadow-lg: var(--sf-shadow-lg);
            --fm-radius: var(--sf-radius);
            --fm-radius-sm: var(--sf-radius-sm);
            --fm-radius-full: var(--sf-radius-full);
            --fm-transition: var(--sf-transition);
            --fm-safe-top: var(--sf-safe-top);
            --fm-safe-bottom: var(--sf-safe-bottom);
        }

        * {
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        html {
            scroll-behavior: smooth;
            -webkit-text-size-adjust: 100%;
        }

        body {
            margin: 0;
            font-family: 'Nunito Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: var(--sf-bg);
            color: var(--sf-text);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            padding-top: var(--sf-safe-top);
            padding-bottom: calc(var(--sf-bottom-nav-height) + var(--sf-safe-bottom));
            min-height: 100vh;
            min-height: 100dvh;
            overflow-x: hidden;
        }

        /* Hide header on service selector page */
        body.sf-service-selector-page .sf-header,
        body.sf-service-selector-page .fm-header {
            display: none !important;
        }
        
        body.sf-service-selector-page .sf-main {
            padding-top: 0 !important;
        }

        body.sf-no-storefront-header .sf-header,
        body.sf-no-storefront-header .fm-header {
            display: none !important;
        }

        body.sf-no-storefront-header .sf-main {
            padding-top: 0 !important;
        }

        body.sf-no-bottom-nav {
            padding-bottom: var(--sf-safe-bottom);
        }

        body.sf-no-bottom-nav .sf-bottom-nav {
            display: none !important;
        }

        html body.sf-modal-open .sf-bottom-nav,
        html body.sf-location-modal-open .sf-bottom-nav,
        html body.sf-category-modal-open .sf-bottom-nav,
        html body.sf-brand-modal-open .sf-bottom-nav,
        html body.sf-service-popup-open .sf-bottom-nav,
        html body.fm-sheet-open .sf-bottom-nav,
        html body.sf-parcel-picker-open .sf-bottom-nav {
            transform: translateY(calc(100% + 24px)) !important;
            opacity: 0 !important;
            visibility: hidden !important;
            pointer-events: none !important;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        img {
            max-width: 100%;
            height: auto;
            display: block;
        }

        button {
            font-family: inherit;
            cursor: pointer;
        }

        input, textarea, select {
            font-family: inherit;
        }

        /* ===== SCROLLBAR ===== */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-track {
            background: transparent;
        }
        ::-webkit-scrollbar-thumb {
            background: var(--sf-border);
            border-radius: 4px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: var(--sf-text-light);
        }

        /* ==========================================
           CONTAINER - Desktop Responsive
           ========================================== */
        .sf-container {
            max-width: 480px;
            margin: 0 auto;
            padding: 0 12px;
        }

        /* ==========================================
           HEADER - Desktop
           ========================================== */
        .sf-header {
            background: var(--sf-card-bg);
            position: sticky;
            top: 0;
            z-index: 100;
            border-bottom: 1px solid var(--sf-border);
            padding-top: calc(8px + var(--sf-safe-top));
        }

        .sf-header__inner {
            max-width: var(--sf-desktop-max-width);
            margin: 0 auto;
            padding: 0 16px;
        }

        /* ==========================================
           DESKTOP HEADER
           ========================================== */
        .sf-desktop-header {
            display: none;
        }

        .sf-desktop-header__top {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 8px 0;
        }

        .sf-desktop-brand {
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            flex-shrink: 0;
        }

        .sf-desktop-brand img {
            height: 36px;
            width: auto;
            max-width: 140px;
            object-fit: contain;
        }

        .sf-desktop-brand strong {
            font-size: 22px;
            font-weight: 800;
            color: var(--sf-primary);
            letter-spacing: -0.5px;
        }

        .sf-desktop-brand strong span {
            font-weight: 300;
            color: var(--sf-text-secondary);
        }

        .sf-desktop-location {
            display: flex;
            align-items: center;
            gap: 6px;
            background: var(--sf-bg);
            padding: 6px 14px 6px 10px;
            border-radius: var(--sf-radius-full);
            cursor: pointer;
            border: none;
            font-family: inherit;
            flex-shrink: 0;
            transition: background var(--sf-transition);
        }

        .sf-desktop-location:hover {
            background: #e8eaed;
        }

        .sf-desktop-location svg {
            width: 18px;
            height: 18px;
            color: var(--sf-primary);
        }

        .sf-desktop-location-info {
            display: flex;
            flex-direction: column;
            line-height: 1.2;
            text-align: left;
        }

        .sf-desktop-location-info small {
            font-size: 9px;
            color: var(--sf-text-light);
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .sf-desktop-location-info strong {
            font-size: 12px;
            color: var(--sf-text);
            font-weight: 600;
        }

        .sf-desktop-search {
            flex: 1;
            min-width: 200px;
        }

        .sf-desktop-search form {
            display: flex;
            align-items: center;
            background: var(--sf-bg);
            border-radius: var(--sf-radius-full);
            padding: 0 16px;
            border: 2px solid transparent;
            transition: border-color var(--sf-transition), box-shadow var(--sf-transition);
        }

        .sf-desktop-search form:focus-within {
            border-color: var(--sf-primary);
            box-shadow: 0 0 0 3px rgba(var(--sf-primary-rgb), 0.1);
            background: white;
        }

        .sf-desktop-search input {
            flex: 1;
            border: none;
            background: transparent;
            padding: 10px 0;
            font-size: 14px;
            font-family: inherit;
            color: var(--sf-text);
            outline: none;
            min-width: 0;
        }

        .sf-desktop-search input::placeholder {
            color: var(--sf-text-light);
        }

        .sf-desktop-search button {
            background: none;
            border: none;
            padding: 8px 0 8px 12px;
            color: var(--sf-primary);
            cursor: pointer;
            flex-shrink: 0;
        }

        .sf-desktop-search button svg {
            width: 20px;
            height: 20px;
        }

        .sf-desktop-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        .sf-desktop-actions a,
        .sf-desktop-actions button {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: var(--sf-radius-full);
            font-size: 13px;
            font-weight: 600;
            color: var(--sf-text-secondary);
            text-decoration: none;
            border: none;
            background: transparent;
            cursor: pointer;
            transition: background var(--sf-transition), color var(--sf-transition);
        }

        .sf-desktop-actions a:hover,
        .sf-desktop-actions button:hover {
            background: var(--sf-bg);
            color: var(--sf-text);
        }

        .sf-desktop-actions a svg,
        .sf-desktop-actions button svg {
            width: 18px;
            height: 18px;
        }

        .sf-desktop-cart {
            position: relative;
            background: var(--sf-primary);
            color: white !important;
            padding: 6px 16px !important;
            border-radius: var(--sf-radius-full) !important;
        }

        .sf-desktop-cart:hover {
            background: var(--sf-primary-dark) !important;
            color: white !important;
        }

        .sf-desktop-cart .sf-cart-badge-desktop {
            position: absolute;
            top: -4px;
            right: -4px;
            background: var(--sf-secondary);
            color: white;
            font-size: 10px;
            font-weight: 700;
            min-width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid white;
            padding: 0 4px;
        }

        /* ==========================================
           MOBILE HEADER
           ========================================== */
        .sf-mobile-header {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .sf-mobile-header__top {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sf-mobile-brand {
            display: flex;
            align-items: center;
            gap: 4px;
            text-decoration: none;
            flex-shrink: 0;
        }

        .sf-mobile-brand img {
            height: 28px;
            width: auto;
            max-width: 100px;
            object-fit: contain;
        }

        .sf-mobile-brand strong {
            font-size: 18px;
            font-weight: 800;
            color: var(--sf-primary);
            letter-spacing: -0.5px;
        }

        .sf-mobile-brand strong span {
            font-weight: 300;
            color: var(--sf-text-secondary);
        }

        .sf-mobile-location {
            display: flex;
            align-items: center;
            gap: 4px;
            background: var(--sf-bg);
            padding: 4px 10px 4px 6px;
            border-radius: var(--sf-radius-full);
            cursor: pointer;
            border: none;
            font-family: inherit;
            flex: 1;
            min-width: 0;
            transition: background var(--sf-transition);
        }

        .sf-mobile-location:active {
            transform: scale(0.97);
        }

        .sf-mobile-location svg {
            width: 16px;
            height: 16px;
            color: var(--sf-primary);
            flex-shrink: 0;
        }

        .sf-mobile-location-info {
            display: flex;
            flex-direction: column;
            line-height: 1.2;
            min-width: 0;
            text-align: left;
        }

        .sf-mobile-location-info small {
            font-size: 8px;
            color: var(--sf-text-light);
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .sf-mobile-location-info strong {
            font-size: 11px;
            color: var(--sf-text);
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sf-mobile-actions {
            display: flex;
            align-items: center;
            gap: 2px;
            flex-shrink: 0;
        }

        .sf-mobile-actions a {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            color: var(--sf-text);
            text-decoration: none;
            position: relative;
        }

        .sf-mobile-actions svg {
            width: 20px;
            height: 20px;
        }

        .sf-cart-badge {
            position: absolute;
            top: 1px;
            right: 1px;
            background: var(--sf-secondary);
            color: white;
            font-size: 8px;
            font-weight: 700;
            min-width: 16px;
            height: 16px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid white;
            padding: 0 3px;
        }

        /* ===== SEARCH BAR ===== */
        .sf-searchbar {
            position: relative;
            width: 100%;
        }

        .sf-searchbar form {
            display: flex;
            align-items: center;
            background: var(--sf-bg);
            border-radius: var(--sf-radius-full);
            padding: 0 14px;
            border: 2px solid transparent;
            transition: border-color var(--sf-transition), box-shadow var(--sf-transition);
        }

        .sf-searchbar form:focus-within {
            border-color: var(--sf-primary);
            box-shadow: 0 0 0 3px rgba(var(--sf-primary-rgb), 0.1);
            background: white;
        }

        .sf-searchbar__icon {
            color: var(--sf-text-light);
            flex-shrink: 0;
            margin-right: 8px;
        }

        .sf-searchbar__icon svg {
            width: 16px;
            height: 16px;
        }

        .sf-searchbar input {
            flex: 1;
            border: none;
            background: transparent;
            padding: 8px 0;
            font-size: 13px;
            font-family: inherit;
            color: var(--sf-text);
            outline: none;
            min-width: 0;
        }

        .sf-searchbar input::placeholder {
            color: var(--sf-text-light);
        }

        .sf-searchbar__submit {
            background: none;
            border: none;
            padding: 6px 0 6px 10px;
            color: var(--sf-primary);
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            font-family: inherit;
            flex-shrink: 0;
        }

        /* ==========================================
           SHARED HOME-STYLE HEADER
           ========================================== */
        body.storefront-shell--v2 .fm-header {
            width: min(600px, 100%);
            margin: 0 auto;
            background: var(--sf-card-bg);
            padding: 10px 12px;
            position: sticky;
            top: 0;
            z-index: 100;
            border-bottom: 1px solid var(--sf-border);
            padding-top: calc(10px + var(--sf-safe-top));
        }

        body.storefront-shell--v2 .fm-header-top {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        body.storefront-shell--v2 .fm-brand {
            display: flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            flex: 1 1 0;
            min-width: 0;
            max-width: none;
        }

        body.storefront-shell--v2 .fm-brand img {
            height: 28px;
            width: auto;
            max-width: 72px;
            object-fit: contain;
            flex: 0 0 auto;
        }

        body.storefront-shell--v2 .fm-brand strong {
            max-width: 100%;
            overflow: hidden;
            color: var(--sf-primary);
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body.storefront-shell--v2 .fm-location {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            flex: 0 0 clamp(142px, 42vw, 176px);
            min-width: 0;
            max-width: 176px;
            padding: 7px 10px;
            border: 0;
            border-radius: var(--sf-radius-full);
            background: var(--sf-bg);
            color: var(--sf-text);
            font-family: inherit;
            cursor: pointer;
            transition: background var(--sf-transition), transform var(--sf-transition);
        }

        body.storefront-shell--v2 .fm-location:active {
            transform: scale(.97);
        }

        body.storefront-shell--v2 .fm-location svg {
            width: 18px;
            height: 18px;
            color: var(--sf-primary);
            flex-shrink: 0;
        }

        body.storefront-shell--v2 .fm-location-info {
            display: flex;
            min-width: 0;
            flex-direction: column;
            line-height: 1.2;
            text-align: left;
        }

        body.storefront-shell--v2 .fm-location-info small {
            color: var(--sf-text-light);
            font-size: 8px;
            letter-spacing: .3px;
            text-transform: uppercase;
        }

        body.storefront-shell--v2 .fm-location-info strong {
            overflow: hidden;
            color: var(--sf-text);
            font-size: 11px;
            font-weight: 600;
            max-width: 118px;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body.storefront-shell--v2 .fm-actions {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-shrink: 0;
        }

        body.storefront-shell--v2 .fm-actions a {
            position: relative;
            display: flex;
            width: 34px;
            height: 34px;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            color: var(--sf-text);
            text-decoration: none;
        }

        body.storefront-shell--v2 .fm-actions svg {
            width: 20px;
            height: 20px;
        }

        body.storefront-shell--v2 .fm-cart-badge {
            position: absolute;
            top: 1px;
            right: 1px;
            display: flex;
            min-width: 16px;
            height: 16px;
            align-items: center;
            justify-content: center;
            padding: 0 3px;
            border: 2px solid #fff;
            border-radius: 50%;
            background: var(--sf-secondary);
            color: #fff;
            font-size: 8px;
            font-weight: 700;
        }

        body.storefront-shell--v2 .fm-search {
            position: relative;
            margin-top: 8px;
        }

        body.storefront-shell--v2 .fm-search form {
            display: flex;
            align-items: center;
            padding: 0 14px;
            border: 2px solid transparent;
            border-radius: var(--sf-radius-full);
            background: var(--sf-bg);
            transition: border-color var(--sf-transition), box-shadow var(--sf-transition), background var(--sf-transition);
        }

        body.storefront-shell--v2 .fm-search form:focus-within {
            border-color: var(--sf-primary);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(var(--sf-primary-rgb), .1);
        }

        body.storefront-shell--v2 .fm-search-icon {
            margin-right: 8px;
            color: var(--sf-text-light);
            flex-shrink: 0;
        }

        body.storefront-shell--v2 .fm-search-icon svg {
            width: 16px;
            height: 16px;
        }

        body.storefront-shell--v2 .fm-search input {
            flex: 1;
            min-width: 0;
            padding: 8px 0;
            border: 0;
            outline: 0;
            background: transparent;
            color: var(--sf-text);
            font-family: inherit;
            font-size: 13px;
        }

        body.storefront-shell--v2 .fm-search input::placeholder {
            color: var(--sf-text-light);
        }

        body.storefront-shell--v2 .fm-search button {
            padding: 6px 0 6px 10px;
            border: 0;
            background: transparent;
            color: var(--sf-primary);
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            flex-shrink: 0;
        }

        body.storefront-shell--v2 .fm-search-suggestions {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            left: 0;
            z-index: 160;
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-height: min(420px, 60vh);
            overflow-y: auto;
            padding: 10px;
            border: 1px solid var(--sf-border);
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 10px 30px rgba(15, 23, 42, .14);
            scrollbar-width: none;
        }

        body.storefront-shell--v2 .fm-search-suggestions[hidden] {
            display: none;
        }

        body.storefront-shell--v2 .fm-search-suggestions::-webkit-scrollbar {
            display: none;
        }

        body.storefront-shell--v2 .fm-search-suggestion {
            flex: 0 0 auto;
            display: grid;
            grid-template-columns: 56px minmax(0, 1fr);
            gap: 9px;
            align-items: center;
            min-height: 70px;
            padding: 8px;
            border: 1px solid var(--sf-border);
            border-radius: 10px;
            color: var(--sf-text);
            text-decoration: none;
            background: #fff;
        }

        body.storefront-shell--v2 .fm-search-suggestion img,
        body.storefront-shell--v2 .fm-search-suggestion__image {
            width: 56px;
            height: 56px;
            border-radius: 8px;
            object-fit: cover;
            background: var(--sf-bg);
        }

        body.storefront-shell--v2 .fm-search-suggestion__image {
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--sf-primary);
            font-weight: 800;
        }

        body.storefront-shell--v2 .fm-search-suggestion strong,
        body.storefront-shell--v2 .fm-search-suggestion small {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body.storefront-shell--v2 .fm-search-suggestion strong {
            font-size: 13px;
            font-weight: 700;
        }

        body.storefront-shell--v2 .fm-search-suggestion small {
            margin-top: 2px;
            color: var(--sf-text-light);
            font-size: 11px;
        }

        body.storefront-shell--v2 .fm-search-suggestion__meta {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 5px;
            font-size: 12px;
            font-weight: 700;
            color: var(--sf-text);
        }

        body.storefront-shell--v2 .fm-search-suggestion__meta del {
            color: var(--sf-text-light);
            font-size: 10px;
            font-weight: 500;
        }

        body.storefront-shell--v2 .fm-search-suggestion__offer {
            padding: 2px 5px;
            border-radius: 5px;
            background: #fff1e8;
            color: #ea580c;
            font-size: 9px;
            font-weight: 800;
        }

        html body.storefront-shell.storefront-shell--v2 .fm-header#storefrontHeader {
            display: block !important;
            width: min(600px, 100%) !important;
            height: auto !important;
            min-height: 0 !important;
            max-height: none !important;
            margin: 0 auto !important;
            padding: 10px 12px !important;
            padding-top: calc(10px + var(--sf-safe-top)) !important;
            overflow: visible !important;
            border: 0 !important;
            border-bottom: 1px solid var(--sf-border) !important;
            background: var(--sf-card-bg) !important;
            box-shadow: none !important;
        }

        html body.storefront-shell.storefront-shell--v2 .fm-header#storefrontHeader::before,
        html body.storefront-shell.storefront-shell--v2 .fm-header#storefrontHeader::after {
            display: none !important;
            content: none !important;
        }

        html body.storefront-shell.storefront-shell--v2 .fm-header#storefrontHeader .fm-header-top {
            display: flex !important;
            height: auto !important;
            min-height: 34px !important;
            max-height: none !important;
            align-items: center !important;
            gap: 8px !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: visible !important;
        }

        html body.storefront-shell.storefront-shell--v2 .fm-header#storefrontHeader .fm-search {
            display: block !important;
            height: auto !important;
            min-height: 0 !important;
            max-height: none !important;
            margin: 8px 0 0 !important;
            padding: 0 !important;
            overflow: visible !important;
        }

        html body.storefront-shell.storefront-shell--v2 .fm-header#storefrontHeader .fm-search form {
            min-height: 44px !important;
        }

        body:not(.storefront-home-layout--v1) .sf-v1-service-tabs {
            display: none !important;
        }

        body.storefront-home-layout--v1 .sf-v1-service-tabs {
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 10px 0 0;
            padding: 0 1px 2px;
            overflow-x: auto;
            scrollbar-width: none;
        }

        body.storefront-home-layout--v1 .sf-v1-service-tabs::-webkit-scrollbar {
            display: none;
        }

        body.storefront-home-layout--v1 .sf-v1-service-tab {
            flex: 0 0 82px;
            display: grid;
            grid-template-columns: 1fr;
            grid-template-rows: 25px auto;
            justify-items: center;
            align-items: center;
            gap: 3px;
            min-height: 54px;
            padding: 7px 8px;
            border: 1px solid var(--sf-border);
            border-radius: 18px;
            background: #fff;
            color: var(--sf-text);
            font-size: 12px;
            font-weight: 900;
            line-height: 1.05;
            text-align: center;
            text-decoration: none;
            transition: background var(--sf-transition), border-color var(--sf-transition), color var(--sf-transition), box-shadow var(--sf-transition);
        }

        body.storefront-home-layout--v1 .sf-v1-service-tab.is-active {
            flex-basis: 96px;
            border-color: color-mix(in srgb, var(--service-color, var(--sf-primary)) 55%, #fff);
            background: color-mix(in srgb, var(--service-color, var(--sf-primary)) 10%, #fff);
            color: var(--service-color, var(--sf-primary));
            box-shadow: 0 8px 18px color-mix(in srgb, var(--service-color, var(--sf-primary)) 16%, transparent);
        }

        body.storefront-home-layout--v1 .sf-v1-service-tab img,
        body.storefront-home-layout--v1 .sf-v1-service-tab__fallback {
            width: 25px;
            height: 25px;
            border-radius: 9px;
        }

        body.storefront-home-layout--v1 .sf-v1-service-tab img {
            object-fit: cover;
        }

        body.storefront-home-layout--v1 .sf-v1-service-tab__fallback {
            display: grid;
            place-items: center;
            background: color-mix(in srgb, var(--service-color, var(--sf-primary)) 12%, #fff);
            color: var(--service-color, var(--sf-primary));
            font-size: 12px;
            font-weight: 900;
        }

        body.storefront-home-layout--v1 .sf-v1-service-tab span:last-child {
            display: block;
            width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* ==========================================
           MAIN CONTENT - Desktop
           ========================================== */
        .sf-main {
            padding: 12px 0 80px;
            min-height: calc(100vh - var(--sf-header-height) - var(--sf-bottom-nav-height));
        }

        .sf-main .sf-container {
            max-width: var(--sf-desktop-max-width);
            margin: 0 auto;
            padding: 0 16px;
        }

        .sf-main .fm-container {
            width: 100%;
            max-width: min(var(--sf-desktop-max-width), 100%);
            margin: 0 auto;
            padding: 0 16px;
        }

        /* ==========================================
           DESKTOP LAYOUT - Two Column
           ========================================== */
        .sf-desktop-layout {
            display: grid;
            grid-template-columns: var(--sf-desktop-sidebar-width) 1fr;
            gap: 24px;
            max-width: var(--sf-desktop-max-width);
            margin: 0 auto;
            padding: 0 16px;
        }

        .sf-desktop-sidebar {
            position: sticky;
            top: calc(var(--sf-header-height) + 16px);
            height: fit-content;
            max-height: calc(100vh - var(--sf-header-height) - 40px);
            overflow-y: auto;
            padding: 16px 0;
        }

        .sf-desktop-sidebar::-webkit-scrollbar {
            width: 3px;
        }

        .sf-desktop-sidebar h3 {
            font-size: 13px;
            font-weight: 700;
            color: var(--sf-text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 0 0 8px;
            padding: 0 12px;
        }

        .sf-desktop-sidebar nav {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .sf-desktop-sidebar nav a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            border-radius: var(--sf-radius-sm);
            font-size: 13px;
            font-weight: 500;
            color: var(--sf-text-secondary);
            text-decoration: none;
            transition: all var(--sf-transition);
        }

        .sf-desktop-sidebar nav a:hover {
            background: var(--sf-bg);
            color: var(--sf-text);
        }

        .sf-desktop-sidebar nav a.is-active {
            background: var(--sf-primary-light);
            color: var(--sf-primary);
            font-weight: 600;
        }

        .sf-desktop-sidebar nav a svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .sf-desktop-sidebar nav a span {
            flex: 1;
        }

        .sf-desktop-sidebar nav a .sf-sidebar-badge {
            font-size: 10px;
            font-weight: 600;
            background: var(--sf-primary-light);
            color: var(--sf-primary);
            padding: 1px 8px;
            border-radius: var(--sf-radius-full);
        }

        .sf-desktop-content {
            min-width: 0;
        }

        @media (min-width: 901px) {
            html body.storefront-shell.sf-storefront-inner-page .sf-main {
                width: 100%;
                max-width: var(--sf-desktop-max-width);
                margin: 0 auto;
                padding: 24px 16px 40px;
            }

            html body.storefront-shell.sf-storefront-inner-page .sf-main > :where(section, div, main, form):not(.sf-app-download) {
                max-width: 100%;
            }

            html body.storefront-shell.sf-storefront-inner-page :where(.sf-container, .fm-container, .fm-support, .fm-orders, .fm-order, .fm-wallet, .fm-checkout, .fm-cart, .fm-account-feature, .sf-reference-inner) {
                width: 100%;
                max-width: var(--sf-desktop-max-width);
                margin-left: auto;
                margin-right: auto;
                padding-left: 0;
                padding-right: 0;
            }

            html body.storefront-shell.sf-storefront-inner-page :where(.sf-reference-inner__layout, .fm-support-grid, .fm-account-grid, .fm-wallet-grid, .fm-order-grid, .fm-checkout-grid) {
                width: 100%;
                max-width: var(--sf-desktop-max-width);
            }

            html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__layout {
                display: grid;
                grid-template-columns: minmax(190px, 240px) minmax(0, 1fr);
                gap: 24px;
                align-items: start;
            }

            html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__side {
                display: block;
                position: sticky;
                top: calc(var(--sf-header-height) + 20px);
            }

            html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__feed {
                min-width: 0;
                max-width: none;
            }

            html body.storefront-shell.sf-storefront-inner-page .pwa-profile-app {
                width: min(100%, 720px);
                max-width: 720px;
                min-height: auto;
                margin: 0 auto;
                padding: 24px 28px 40px;
                border: 1px solid rgba(15, 23, 42, .08);
                border-radius: 18px;
                box-shadow: 0 20px 55px rgba(15, 23, 42, .08);
            }

            html body.storefront-shell.sf-storefront-inner-page :where(.fm-support-card, .fm-profile-card, .fm-order-card, .fm-wallet-card, .fm-checkout-card, .fm-cart-card) {
                min-width: 0;
            }
        }
        /* ==========================================
           BOTTOM NAVIGATION - Mobile Only
           ========================================== */
        .sf-bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--sf-card-bg);
            border-top: 1px solid var(--sf-border);
            display: flex;
            justify-content: space-around;
            padding: 4px 0 calc(4px + var(--sf-safe-bottom));
            z-index: 100;
            max-width: 480px;
            margin: 0 auto;
            box-shadow: 0 -2px 8px rgba(0,0,0,0.06);
            height: var(--sf-bottom-nav-height);
        }

        .sf-bottom-nav a,
        .sf-bottom-nav button {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1px;
            text-decoration: none;
            color: var(--sf-text-light);
            font-size: 9px;
            font-weight: 500;
            transition: color var(--sf-transition);
            padding: 2px 8px;
            border: none;
            background: none;
            cursor: pointer;
            font-family: inherit;
            position: relative;
        }

        .sf-bottom-nav .is-active {
            color: var(--sf-primary);
        }

        .sf-bottom-nav svg {
            width: 20px;
            height: 20px;
        }

        .sf-bottom-nav .sf-nav-badge {
            position: relative;
        }

        .sf-bottom-nav .sf-badge-dot {
            position: absolute;
            top: -3px;
            right: -3px;
            width: 6px;
            height: 6px;
            background: var(--sf-secondary);
            border-radius: 50%;
            border: 2px solid white;
        }

        .sf-bottom-nav.is-hidden {
            transform: translateY(100%);
        }

        /* ==========================================
           TOAST NOTIFICATIONS
           ========================================== */
        #toast-container {
            position: fixed;
            top: calc(70px + var(--sf-safe-top));
            right: 16px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 6px;
            max-width: 360px;
            width: 100%;
            pointer-events: none;
        }

        #toast-container .toast {
            background: var(--sf-card-bg);
            border-radius: var(--sf-radius);
            padding: 12px 16px;
            box-shadow: var(--sf-shadow-lg);
            display: flex;
            align-items: center;
            gap: 10px;
            pointer-events: auto;
            transform: translateX(calc(100% + 20px));
            opacity: 0;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border-left: 3px solid var(--sf-primary);
        }

        #toast-container .toast.show {
            transform: translateX(0);
            opacity: 1;
        }

        #toast-container .toast.success { border-left-color: #22c55e; }
        #toast-container .toast.error { border-left-color: #ef4444; }
        #toast-container .toast.warning { border-left-color: #f59e0b; }

        #toast-container .toast i {
            font-size: 16px;
            color: var(--sf-text-secondary);
        }

        #toast-container .toast span {
            flex: 1;
            font-size: 13px;
            font-weight: 500;
            color: var(--sf-text);
        }

        #toast-container .toast button {
            border: none;
            background: transparent;
            color: var(--sf-text-light);
            cursor: pointer;
            padding: 4px;
        }

        /* ==========================================
           LOCATION MODAL
           ========================================== */
        .sf-location-modal {
            position: fixed;
            inset: 0;
            z-index: 10000 !important;
            display: flex;
            align-items: flex-end;
            justify-content: center;
        }

        .sf-location-modal[hidden] {
            display: none;
        }

        .sf-location-modal__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(15, 23, 42, .48);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .sf-location-modal__panel {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-rows: auto minmax(0, 1fr) auto;
            background: var(--sf-card-bg);
            border-radius: 24px 24px 0 0;
            padding: 0;
            max-width: 600px;
            width: 100%;
            max-height: 85vh;
            overflow: hidden;
            box-shadow: 0 -18px 48px rgba(15, 23, 42, .24);
            animation: slideUp 0.35s ease;
        }

        @keyframes slideUp {
            from { transform: translateY(100%); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .sf-location-modal__head {
            padding: 18px 18px 12px;
            border-bottom: 1px solid #eef0f4;
        }

        .sf-location-modal__head h3 {
            color: #111827;
            font-size: 20px;
            font-weight: 900;
            line-height: 1.1;
            margin: 0 0 2px;
        }

        .sf-location-modal__head p {
            font-size: 13px;
            color: var(--sf-text-secondary);
            margin: 0;
            font-weight: 700;
        }

        .sf-location-modal__actions {
            min-height: 0;
            overflow-y: auto;
            padding: 14px 14px calc(16px + var(--sf-safe-bottom));
            background: #f7f8fa;
        }

        .sf-location-modal__manual {
            display: grid;
            gap: 8px;
        }

        .sf-location-modal__manual-row {
            display: flex;
            align-items: center;
            gap: 8px;
            min-height: 48px;
            padding: 0 8px 0 14px;
            border: 2px solid transparent;
            border-radius: var(--sf-radius-full);
            background: #fff;
            box-shadow: 0 8px 24px rgba(15, 23, 42, .06);
            transition: border-color var(--sf-transition), box-shadow var(--sf-transition);
        }

        .sf-location-modal__manual-row:focus-within {
            border-color: var(--sf-primary);
            box-shadow: 0 0 0 3px rgba(var(--sf-primary-rgb), .1);
        }

        .sf-location-modal__manual-row input {
            flex: 1;
            min-width: 0;
            padding: 12px 0;
            border: 0;
            background: transparent;
            color: var(--sf-text);
            font-size: 14px;
            outline: none;
        }

        .sf-location-modal__manual-row button {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            padding: 0;
            border: none;
            border-radius: 50%;
            background: var(--sf-primary);
            color: white;
            cursor: pointer;
            transition: background var(--sf-transition), transform var(--sf-transition);
        }

        .sf-location-modal__manual-row button:active {
            transform: scale(.96);
        }

        .sf-location-modal__suggestions {
            display: none;
            overflow: hidden;
            border: 1px solid #edf0f4;
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 16px 34px rgba(15, 23, 42, .1);
        }

        .sf-location-modal__suggestion {
            display: grid;
            width: 100%;
            grid-template-columns: 38px minmax(0, 1fr);
            gap: 10px;
            align-items: start;
            padding: 12px;
            border: 0;
            border-bottom: 1px solid #f1f3f6;
            background: #fff;
            color: #111827;
            text-align: left;
        }

        .sf-location-modal__suggestion:last-child {
            border-bottom: 0;
        }

        .sf-location-modal__suggestion:hover,
        .sf-location-modal__suggestion:focus-visible {
            background: #f8fafc;
            outline: none;
        }

        .sf-location-modal__suggestion .sf-location-modal__suggestion-icon {
            display: grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border-radius: 50%;
            background: #eaf8ed;
            color: var(--sf-primary);
            font-size: 15px;
        }

        .sf-location-modal__suggestion strong {
            display: block;
            overflow: hidden;
            color: #111827;
            font-size: 14px;
            font-weight: 900;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sf-location-modal__suggestion span {
            display: block;
            overflow: hidden;
            margin-top: 2px;
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.3;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sf-location-modal__hint {
            margin: 0;
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
        }

        .sf-location-modal__hint.is-error {
            color: var(--sf-secondary);
        }

        .sf-location-modal__current {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            border: 1px solid #edf0f4;
            background: #fff;
            border-radius: 18px;
            margin: 12px 0;
        }

        .sf-location-modal__current span {
            font-size: 18px;
            color: var(--sf-primary);
        }

        .sf-location-modal__current small {
            font-size: 10px;
            color: var(--sf-text-light);
            display: block;
        }

        .sf-location-modal__current strong {
            font-size: 13px;
            font-weight: 900;
        }

        .sf-location-modal__saved {
            margin: 10px 0 2px;
        }

        .sf-location-modal__saved small {
            display: block;
            margin-bottom: 6px;
            font-size: 11px;
            color: var(--sf-text-light);
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .sf-location-modal__saved-address {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #edf0f4;
            border-radius: 16px;
            background: #fff;
            text-align: left;
            margin-bottom: 8px;
            font-size: 12px;
            box-shadow: 0 8px 20px rgba(15, 23, 42, .05);
        }

        .sf-location-modal__saved-address i {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: var(--sf-primary-light);
            color: var(--sf-primary);
            flex: 0 0 auto;
        }

        .sf-location-modal__saved-address b {
            display: block;
            font-size: 13px;
            color: #111827;
        }

        .sf-location-modal__saved-address span {
            display: block;
            color: var(--sf-text-secondary);
            line-height: 1.35;
        }

        .sf-location-modal__saved-address em {
            margin-left: auto;
            color: var(--sf-primary);
            font-style: normal;
            font-size: 12px;
            font-weight: 900;
        }

        .sf-location-modal__footer {
            display: flex;
            gap: 10px;
            margin-top: 12px;
        }

        .sf-location-modal__footer button {
            flex: 1;
            min-height: 46px;
            padding: 12px;
            border: none;
            border-radius: var(--sf-radius-full);
            background: var(--sf-primary);
            color: white;
            font-weight: 900;
            font-size: 14px;
            cursor: pointer;
            transition: background var(--sf-transition);
        }

        .sf-location-modal__footer button:hover {
            background: var(--sf-primary-dark);
        }

        .sf-location-modal__close {
            position: absolute;
            top: 12px;
            right: 12px;
            border: none;
            border: 1px solid #eef0f4;
            background: #fff;
            border-radius: 14px;
            width: 38px;
            height: 38px;
            display: grid;
            place-items: center;
            cursor: pointer;
            font-size: 16px;
        }

        .sf-location-modal--app {
            --sf-location-accent: var(--sf-primary, #f5b400);
            --sf-location-accent-dark: var(--sf-location-accent);
            --sf-location-accent-soft: color-mix(in srgb, var(--sf-location-accent) 12%, #fff);
            --sf-location-accent-line: color-mix(in srgb, var(--sf-location-accent) 45%, #fff);
            --sf-location-ink: #111827;
            --sf-location-muted: #6b7280;
            --sf-location-faint: #9ca3af;
            --sf-location-line: #e5e7eb;
            --sf-location-canvas: #f8f8f8;
        }

        .sf-location-modal--app .sf-location-modal__backdrop {
            background: rgba(15, 23, 42, .56);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }

        .sf-location-modal--app .sf-location-modal__panel {
            max-width: 560px;
            max-height: min(82vh, 720px);
            border-radius: 30px 30px 0 0;
            background: var(--sf-location-canvas);
            box-shadow: 0 -24px 70px rgba(15, 23, 42, .28);
        }

        .sf-location-modal--app .sf-location-modal__grabber {
            width: 46px;
            height: 5px;
            margin: 10px auto 0;
            border-radius: 999px;
            background: #d9dde5;
        }

        .sf-location-modal--app .sf-location-modal__head {
            padding: 16px 16px 12px;
            border-bottom: 0;
        }

        .sf-location-modal--app .sf-location-modal__head-row {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .sf-location-modal--app .sf-location-modal__head-icon {
            width: 40px;
            height: 40px;
            border-radius: 15px;
            display: grid;
            place-items: center;
            background: var(--sf-location-accent-soft);
            color: var(--sf-location-accent-dark);
            flex: 0 0 auto;
            font-size: 20px;
        }

        .sf-location-modal--app svg {
            width: 1.15em;
            height: 1.15em;
            display: block;
        }

        .sf-location-modal--app .sf-location-modal__title {
            min-width: 0;
            flex: 1;
        }

        .sf-location-modal--app .sf-location-modal__head h3 {
            margin: 0;
            color: var(--sf-location-ink);
            font-size: 20px;
            line-height: 1.1;
            letter-spacing: 0;
            font-weight: 900;
        }

        .sf-location-modal--app .sf-location-modal__head p {
            margin: 2px 0 0;
            color: var(--sf-location-muted);
            font-size: 12px;
            font-weight: 700;
            line-height: 1.25;
        }

        .sf-location-modal--app .sf-location-modal__actions {
            display: grid;
            gap: 10px;
            padding: 0 16px calc(18px + var(--sf-safe-bottom));
            background: transparent;
        }

        .sf-location-modal--app .sf-location-modal__section-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin: 12px 0 0;
            color: var(--sf-location-muted);
            font-size: 12px;
            font-weight: 900;
            letter-spacing: .8px;
            text-transform: uppercase;
        }

        .sf-location-modal--app .sf-location-modal__manual {
            gap: 8px;
        }

        .sf-location-modal--app .sf-location-modal__action-tile,
        .sf-location-modal--app .sf-location-modal__manual-row {
            display: flex;
            align-items: center;
            width: 100%;
            min-height: 64px;
            gap: 12px;
            padding: 12px 14px;
            border: 1px solid var(--sf-location-line);
            border-radius: 20px;
            background: #fff !important;
            color: var(--sf-location-ink) !important;
            text-align: left;
            box-shadow: none;
            cursor: pointer;
            transition: border-color var(--sf-transition), box-shadow var(--sf-transition), transform var(--sf-transition);
        }

        .sf-location-modal.sf-location-modal--app .sf-location-modal__action-tile,
        .sf-location-modal.sf-location-modal--app .sf-location-modal__manual-row,
        .sf-location-modal.sf-location-modal--app .sf-location-modal__detect,
        .sf-location-modal.sf-location-modal--app .sf-location-modal__suggestion,
        .sf-location-modal.sf-location-modal--app .sf-location-modal__saved-address {
            background-color: #fff !important;
            background-image: none !important;
            color: var(--sf-location-ink) !important;
        }

        .sf-location-modal--app .sf-location-modal__detect,
        .sf-location-modal--app .sf-location-modal__suggestion,
        .sf-location-modal--app .sf-location-modal__saved-address {
            background: #fff !important;
            color: var(--sf-location-ink) !important;
        }

        .sf-location-modal--app .sf-location-modal__action-tile:active,
        .sf-location-modal--app .sf-location-modal__manual-row:active {
            transform: scale(.99);
        }

        .sf-location-modal--app .sf-location-modal__manual-row:focus-within,
        .sf-location-modal--app .sf-location-modal__saved-address.is-selected {
            border-color: var(--sf-location-accent);
            box-shadow: 0 0 0 3px rgba(245, 180, 0, .12);
        }

        .sf-location-modal--app .sf-location-modal__action-icon {
            width: 40px;
            height: 40px;
            border-radius: 14px;
            display: grid;
            place-items: center;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent-dark) !important;
            flex: 0 0 auto;
            font-size: 17px;
        }

        .sf-location-modal--app .sf-location-modal__action-icon svg {
            width: 21px;
            height: 21px;
        }

        .sf-location-modal--app .sf-location-modal__action-copy {
            min-width: 0;
            flex: 1;
            display: grid;
            gap: 3px;
        }

        .sf-location-modal--app .sf-location-modal__action-copy b {
            display: flex;
            align-items: center;
            gap: 8px;
            overflow: hidden;
            color: var(--sf-location-ink);
            font-size: 14.5px;
            font-weight: 900;
            line-height: 1.2;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sf-location-modal--app .sf-location-modal__action-copy small,
        .sf-location-modal--app .sf-location-modal__action-copy > span:not(.sf-location-modal__address-badge) {
            display: block;
            margin-top: 0;
            overflow: hidden;
            color: var(--sf-location-muted);
            font-size: 12px;
            font-weight: 600;
            line-height: 1.35;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sf-location-modal--app .sf-location-modal__manual-row input {
            width: 100%;
            min-width: 0;
            padding: 0;
            border: 0;
            background: transparent;
            color: var(--sf-location-ink);
            font-size: 13px;
            font-weight: 600;
            line-height: 1.35;
            outline: none;
        }

        .sf-location-modal--app .sf-location-modal__manual-row input::placeholder {
            color: var(--sf-location-faint);
        }

        .sf-location-modal--app .sf-location-modal__action-chevron,
        .sf-location-modal--app .sf-location-modal__manual-row button {
            width: 28px;
            height: 28px;
            border: 0;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: transparent;
            color: var(--sf-location-faint) !important;
            flex: 0 0 auto;
            font-size: 19px;
            box-shadow: none;
        }

        .sf-location-modal--app .sf-location-modal__manual-row button {
            width: 40px;
            height: 40px;
            border-radius: 14px;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent-dark) !important;
        }

        .sf-location-modal--app .sf-location-modal__suggestions {
            border-color: var(--sf-location-line);
            border-radius: 20px;
            box-shadow: none;
        }

        .sf-location-modal--app .sf-location-modal__suggestion {
            grid-template-columns: 42px minmax(0, 1fr);
            gap: 12px;
            align-items: center;
            padding: 12px 14px;
        }

        .sf-location-modal--app .sf-location-modal__suggestion .sf-location-modal__suggestion-icon {
            width: 42px;
            height: 42px;
            border-radius: 14px;
            display: grid;
            place-items: center;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent-dark) !important;
        }

        .sf-location-modal--app .sf-location-modal__suggestion .sf-location-modal__suggestion-icon svg {
            width: 21px;
            height: 21px;
        }

        .sf-location-modal--app .sf-location-modal__hint {
            min-height: 16px;
            margin: 0 2px;
        }

        .sf-location-modal--app .sf-location-modal__hint.is-error {
            color: var(--sf-location-accent-dark);
        }

        .sf-location-modal--app .sf-location-modal__saved {
            display: grid;
            gap: 10px;
            margin: 2px 0 0;
        }

        .sf-location-modal--app .sf-location-modal__saved-manage {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: var(--sf-location-accent-dark);
            font-size: 13px;
            font-weight: 900;
            text-decoration: none;
            text-transform: none;
            letter-spacing: 0;
        }

        .sf-location-modal--app .sf-location-modal__saved-address {
            position: relative;
            align-items: flex-start;
            gap: 12px;
            margin: 0;
            padding: 14px 44px 14px 14px;
            border: 1px solid var(--sf-location-line);
            border-radius: 22px;
            box-shadow: 0 12px 24px rgba(245, 180, 0, .06);
        }

        .sf-location-modal--app .sf-location-modal__saved-address.is-selected {
            background: #fff !important;
        }

        .sf-location-modal--app .sf-location-modal__saved-address em {
            position: absolute;
            top: 14px;
            right: 14px;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: #f9fafb;
            color: #d1d5db;
            font-size: 12px;
        }

        .sf-location-modal--app .sf-location-modal__saved-address.is-selected em {
            background: var(--sf-location-accent) !important;
            color: var(--sf-location-ink) !important;
        }

        .sf-location-modal--app .sf-location-modal__address-badge {
            display: inline-flex;
            margin-left: 8px;
            padding: 4px 8px;
            border-radius: 999px;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent-dark) !important;
            font-size: 10px;
            font-weight: 900;
            vertical-align: middle;
            flex: 0 0 auto;
        }

        .sf-location-modal--app .sf-location-modal__empty {
            margin: 0;
            padding: 8px 2px 0;
            color: var(--sf-location-muted);
            font-size: 13px;
            font-weight: 600;
        }

        .sf-location-modal--app .sf-location-modal__close {
            position: static;
            width: 40px;
            height: 40px;
            flex: 0 0 auto;
            border-radius: 16px;
            border-color: var(--sf-location-line);
            color: var(--sf-location-ink);
            box-shadow: none;
        }

        .sf-location-modal.sf-location-modal--app {
            align-items: flex-end;
        }

        .sf-location-modal--app .sf-location-modal__backdrop {
            background: rgba(17, 24, 39, .58);
            backdrop-filter: blur(7px);
            -webkit-backdrop-filter: blur(7px);
        }

        .sf-location-modal--app .sf-location-modal__panel {
            width: 100%;
            max-width: 640px;
            max-height: min(82vh, 760px);
            border-radius: 31px 31px 0 0;
            background: #f8f8f8;
            box-shadow: 0 -20px 52px rgba(15, 23, 42, .22);
        }

        .sf-location-modal--app .sf-location-modal__grabber {
            width: 64px;
            height: 5px;
            margin-top: 12px;
            background: #dfe2ea;
        }

        .sf-location-modal--app .sf-location-modal__head {
            padding: 24px 22px 18px;
        }

        .sf-location-modal--app .sf-location-modal__head-row {
            gap: 14px;
        }

        .sf-location-modal--app .sf-location-modal__head-icon,
        .sf-location-modal--app .sf-location-modal__action-icon {
            width: 54px;
            height: 54px;
            border-radius: 18px;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent) !important;
        }

        .sf-location-modal--app .sf-location-modal__head-icon svg,
        .sf-location-modal--app .sf-location-modal__action-icon svg {
            width: 24px;
            height: 24px;
        }

        .sf-location-modal--app .sf-location-modal__head h3 {
            font-size: 22px;
            font-weight: 900;
        }

        .sf-location-modal--app .sf-location-modal__head p {
            margin-top: 4px;
            font-size: 14px;
            font-weight: 700;
        }

        .sf-location-modal--app .sf-location-modal__close {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: #fff;
            border-color: #e6e8ee;
        }

        .sf-location-modal--app .sf-location-modal__actions {
            gap: 14px;
            padding: 0 22px calc(24px + var(--sf-safe-bottom));
        }

        .sf-location-modal--app .sf-location-modal__action-tile,
        .sf-location-modal--app .sf-location-modal__manual-row,
        .sf-location-modal--app .sf-location-modal__saved-address {
            min-height: 88px;
            gap: 16px;
            padding: 17px 18px;
            border-radius: 24px;
            border-color: #e4e6eb;
            box-shadow: 0 8px 20px rgba(15, 23, 42, .045);
        }

        .sf-location-modal--app .sf-location-modal__manual-row {
            padding-right: 14px;
            overflow: hidden;
        }

        .sf-location-modal--app .sf-location-modal__action-copy {
            gap: 4px;
        }

        .sf-location-modal--app .sf-location-modal__action-copy b {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
            color: #111827;
            font-size: 16px;
            font-weight: 900;
            line-height: 1.18;
            white-space: normal;
        }

        .sf-location-modal--app .sf-location-modal__action-copy small,
        .sf-location-modal--app .sf-location-modal__action-copy > span:not(.sf-location-modal__address-badge) {
            color: #6b7280;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.3;
            white-space: normal;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        .sf-location-modal--app .sf-location-modal__manual-row .sf-location-modal__action-copy {
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .sf-location-modal--app .sf-location-modal__manual-row .sf-location-modal__action-copy b {
            order: 1;
        }

        .sf-location-modal--app .sf-location-modal__manual-row input {
            order: 2;
            display: block;
            width: 100%;
            min-width: 0;
            height: auto;
            padding: 0;
            color: #6b7280;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.3;
            text-overflow: ellipsis;
        }

        .sf-location-modal--app .sf-location-modal__manual-row button,
        .sf-location-modal--app .sf-location-modal__action-chevron,
        .sf-location-modal--app .sf-location-modal__saved-address em {
            width: 34px;
            height: 34px;
            color: #9ca3af !important;
            background: transparent !important;
        }

        .sf-location-modal--app .sf-location-modal__section-label {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 12px;
            margin: 22px 0 -2px;
            font-size: 13px;
            font-weight: 900;
            letter-spacing: .55px;
        }

        .sf-location-modal--app .sf-location-modal__saved-manage {
            margin-left: auto;
        }

        .sf-location-modal--app .sf-location-modal__saved {
            display: grid;
            gap: 14px;
            margin-top: 0;
            padding: 0 !important;
            border: 0 !important;
            border-radius: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
        }

        .sf-location-modal--app .sf-location-modal__saved-address {
            padding-right: 52px;
        }

        .sf-location-modal--app .sf-location-modal__saved-address.is-selected {
            border-color: #ecd67e;
            box-shadow: 0 8px 20px rgba(245, 180, 0, .08);
        }

        .sf-location-modal--app .sf-location-modal__saved-address em {
            position: absolute;
            top: 50%;
            right: 16px;
            transform: translateY(-50%);
            font-size: 18px;
        }

        .sf-location-modal--app .sf-location-modal__saved-address.is-selected em {
            background: transparent !important;
            color: #9ca3af !important;
        }

        .sf-location-modal--app .sf-location-modal__address-badge {
            margin-left: 6px;
            padding: 3px 8px;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent) !important;
        }

        @media (max-width: 640px) {
            .sf-location-modal--app .sf-location-modal__panel {
                max-width: none;
                max-height: 82vh;
            }
        }

        .sf-location-modal--fa .sf-location-modal__panel {
            width: 100% !important;
            max-width: 640px !important;
            max-height: min(77vh, 760px) !important;
            border-radius: 30px 30px 0 0 !important;
            background: #f8f8f8 !important;
        }

        .sf-location-modal--fa .sf-location-modal__grabber {
            width: 64px !important;
            height: 5px !important;
            margin: 12px auto 0 !important;
            border-radius: 999px !important;
            background: #d9dde5 !important;
        }

        .sf-location-modal--fa .sf-location-modal__head {
            padding: 24px 22px 18px !important;
            border-bottom: 0 !important;
        }

        .sf-location-modal--fa .sf-location-modal__head-row {
            display: grid !important;
            grid-template-columns: 54px minmax(0, 1fr) 52px !important;
            gap: 16px !important;
            align-items: center !important;
        }

        .sf-location-modal--fa .sf-location-modal__head-icon,
        .sf-location-modal--fa .sf-location-modal__action-icon {
            width: 54px !important;
            height: 54px !important;
            display: grid !important;
            place-items: center !important;
            border-radius: 18px !important;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent) !important;
            font-size: 21px !important;
            line-height: 1 !important;
        }

        .sf-location-modal--fa .sf-location-modal__head-icon i,
        .sf-location-modal--fa .sf-location-modal__action-icon i,
        .sf-location-modal--fa .sf-location-modal__action-chevron i,
        .sf-location-modal--fa .sf-location-modal__saved-address em i,
        .sf-location-modal--fa .sf-location-modal__close i,
        .sf-location-modal--fa .sf-location-modal__saved-manage i {
            display: block !important;
            width: auto !important;
            height: auto !important;
            line-height: 1 !important;
        }

        .sf-location-modal--fa .sf-location-modal__head h3 {
            margin: 0 !important;
            font-size: 23px !important;
            line-height: 1.08 !important;
            font-weight: 900 !important;
        }

        .sf-location-modal--fa .sf-location-modal__head p {
            margin: 4px 0 0 !important;
            font-size: 14px !important;
            line-height: 1.2 !important;
            font-weight: 700 !important;
            color: #6b7280 !important;
        }

        .sf-location-modal--fa .sf-location-modal__close {
            width: 52px !important;
            height: 52px !important;
            display: grid !important;
            place-items: center !important;
            border: 1px solid #e6e8ee !important;
            border-radius: 50% !important;
            background: #fff !important;
            color: #111827 !important;
            font-size: 24px !important;
        }

        .sf-location-modal--fa .sf-location-modal__actions {
            display: grid !important;
            gap: 14px !important;
            padding: 0 22px calc(24px + var(--sf-safe-bottom)) !important;
            overflow-y: auto !important;
            background: transparent !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual,
        .sf-location-modal--fa .sf-location-modal__saved {
            display: grid !important;
            gap: 14px !important;
            margin: 0 !important;
            padding: 0 !important;
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-row,
        .sf-location-modal--fa .sf-location-modal__action-tile,
        .sf-location-modal--fa .sf-location-modal__saved-address {
            display: grid !important;
            grid-template-columns: 54px minmax(0, 1fr) 28px !important;
            align-items: center !important;
            gap: 16px !important;
            width: 100% !important;
            min-height: 88px !important;
            margin: 0 !important;
            padding: 16px 18px !important;
            border: 1px solid #e4e6eb !important;
            border-radius: 20px !important;
            background: #fff !important;
            box-shadow: none !important;
            text-align: left !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-row > .sf-location-modal__action-icon,
        .sf-location-modal--fa .sf-location-modal__action-tile > .sf-location-modal__action-icon,
        .sf-location-modal--fa .sf-location-modal__saved-address > .sf-location-modal__action-icon {
            grid-column: 1 !important;
            grid-row: 1 !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-row > .sf-location-modal__action-copy,
        .sf-location-modal--fa .sf-location-modal__action-tile > .sf-location-modal__action-copy,
        .sf-location-modal--fa .sf-location-modal__saved-address > .sf-location-modal__action-copy {
            grid-column: 2 !important;
            grid-row: 1 !important;
            min-width: 0 !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: center !important;
            align-items: flex-start !important;
            gap: 6px !important;
            text-align: left !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-row > .sf-location-modal__action-copy b {
            order: 0 !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-row > button,
        .sf-location-modal--fa .sf-location-modal__action-tile > .sf-location-modal__action-chevron,
        .sf-location-modal--fa .sf-location-modal__saved-address > em {
            grid-column: 3 !important;
            grid-row: 1 !important;
            position: static !important;
            transform: none !important;
            width: 28px !important;
            height: 28px !important;
            display: grid !important;
            place-items: center !important;
            margin: 0 !important;
            padding: 0 !important;
            border: 0 !important;
            border-radius: 50% !important;
            background: transparent !important;
            color: #9ca3af !important;
            font-size: 18px !important;
            font-style: normal !important;
            box-shadow: none !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-row > button {
            color: var(--sf-location-accent) !important;
        }

        .sf-location-modal--fa .sf-location-modal__action-copy b {
            display: flex !important;
            align-items: center !important;
            flex-wrap: wrap !important;
            gap: 7px !important;
            color: #111827 !important;
            font-size: 16px !important;
            line-height: 1.18 !important;
            font-weight: 900 !important;
            white-space: normal !important;
            overflow: visible !important;
        }

        .sf-location-modal--fa .sf-location-modal__action-copy small,
        .sf-location-modal--fa .sf-location-modal__action-copy > span:not(.sf-location-modal__address-badge) {
            color: #6b7280 !important;
            font-size: 14px !important;
            line-height: 1.3 !important;
            font-weight: 600 !important;
            white-space: normal !important;
            overflow: hidden !important;
            display: -webkit-box !important;
            -webkit-line-clamp: 2 !important;
            -webkit-box-orient: vertical !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-row input {
            order: 1 !important;
            width: 100% !important;
            min-width: 0 !important;
            height: 20px !important;
            padding: 0 !important;
            border: 0 !important;
            background: transparent !important;
            color: #6b7280 !important;
            font-size: 14px !important;
            line-height: 1.3 !important;
            font-weight: 600 !important;
            outline: 0 !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-row input::placeholder {
            color: #9ca3af !important;
            opacity: 1 !important;
        }

        .sf-location-modal--fa .sf-location-modal__section-label {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 12px !important;
            margin: 22px 0 -2px !important;
            color: #6b7280 !important;
            font-size: 13px !important;
            line-height: 1.2 !important;
            font-weight: 900 !important;
            letter-spacing: .55px !important;
            text-transform: uppercase !important;
        }

        .sf-location-modal--fa .sf-location-modal__saved-manage {
            display: inline-flex !important;
            align-items: center !important;
            gap: 6px !important;
            margin-left: auto !important;
            color: var(--sf-location-accent) !important;
            font-size: 13px !important;
            font-weight: 900 !important;
            text-transform: none !important;
            letter-spacing: 0 !important;
        }

        .sf-location-modal--fa .sf-location-modal__saved-address {
            min-height: 88px !important;
            border-radius: 10px !important;
            padding-right: 18px !important;
        }

        .sf-location-modal--fa .sf-location-modal__saved-address.is-selected {
            border-color: var(--sf-location-accent-line) !important;
            box-shadow: none !important;
        }

        .sf-location-modal--fa .sf-location-modal__address-badge {
            display: inline-flex !important;
            align-items: center !important;
            margin-left: 4px !important;
            padding: 3px 8px !important;
            border-radius: 999px !important;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent) !important;
            font-size: 11px !important;
            font-weight: 900 !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-card {
            display: grid !important;
            grid-template-columns: 54px minmax(0, 1fr) 28px !important;
            align-items: center !important;
            column-gap: 16px !important;
            width: 100% !important;
            min-height: 88px !important;
            margin: 0 !important;
            padding: 16px 18px !important;
            border: 1px solid #e4e6eb !important;
            border-radius: 20px !important;
            background: #fff !important;
            box-shadow: none !important;
            direction: ltr !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-card:focus-within {
            border-color: var(--sf-location-accent-line) !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-icon {
            grid-column: 1 !important;
            width: 54px !important;
            height: 54px !important;
            display: grid !important;
            place-items: center !important;
            border-radius: 18px !important;
            background: var(--sf-location-accent-soft) !important;
            color: var(--sf-location-accent) !important;
            font-size: 21px !important;
            line-height: 1 !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-body {
            grid-column: 2 !important;
            min-width: 0 !important;
            width: 100% !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: center !important;
            align-items: flex-start !important;
            gap: 7px !important;
            margin: 0 !important;
            padding: 0 !important;
            text-align: left !important;
            cursor: text !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-title {
            width: 100% !important;
            display: block !important;
            color: #111827 !important;
            font-size: 16px !important;
            font-weight: 900 !important;
            line-height: 1.18 !important;
            text-align: left !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-body input {
            width: 100% !important;
            min-width: 0 !important;
            height: 19px !important;
            display: block !important;
            margin: 0 !important;
            padding: 0 !important;
            border: 0 !important;
            outline: 0 !important;
            background: transparent !important;
            color: #6b7280 !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            line-height: 1.3 !important;
            text-align: left !important;
            direction: ltr !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-body input::placeholder {
            color: #9ca3af !important;
            opacity: 1 !important;
        }

        .sf-location-modal--fa .sf-location-modal__manual-arrow {
            grid-column: 3 !important;
            width: 28px !important;
            height: 28px !important;
            display: grid !important;
            place-items: center !important;
            margin: 0 !important;
            padding: 0 !important;
            border: 0 !important;
            border-radius: 50% !important;
            background: transparent !important;
            color: var(--sf-location-accent) !important;
            font-size: 18px !important;
            line-height: 1 !important;
            box-shadow: none !important;
        }

        @media (max-width: 640px) {
            .sf-location-modal--fa .sf-location-modal__panel {
                max-width: none !important;
                max-height: 77vh !important;
            }
        }

        .lg-location-sheet {
            --lg-location-accent: var(--sf-location-accent, var(--sf-primary, #2443d8));
            --lg-location-accent-soft: color-mix(in srgb, var(--lg-location-accent) 11%, #fff);
            --lg-location-line: #e1e5eb;
            --lg-location-text: #17181c;
            --lg-location-muted: #6b7280;
            position: fixed;
            inset: 0;
            z-index: 10000 !important;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            color: var(--lg-location-text);
            font-family: 'Nunito Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .lg-location-sheet[hidden] { display: none !important; }
        .lg-location-sheet__backdrop { position: absolute; inset: 0; background: rgba(0, 0, 0, .55); }
        .lg-location-sheet__panel { position: relative; z-index: 1; width: 100%; max-width: 640px; height: min(77vh, 780px); display: grid; grid-template-rows: auto 1fr auto; overflow: hidden; border-radius: 28px 28px 0 0; background: #fff; box-shadow: 0 -22px 60px rgba(15, 23, 42, .22); animation: slideUp .28s ease; }
        .lg-location-sheet__grabber { width: 80px; height: 5px; margin: 18px auto 0; border-radius: 999px; background: #d7dbe3; }
        .lg-location-sheet__close { position: absolute; top: 16px; right: 22px; width: 36px; height: 36px; display: grid; place-items: center; border: 0; background: transparent; color: #111827; font-size: 22px; line-height: 1; box-shadow: none; }
        .lg-location-sheet__body { min-height: 0; overflow-y: auto; padding: 24px 27px 18px; }
        .lg-location-sheet__title { margin: 0 0 16px; color: var(--lg-location-text); font-size: 17px; line-height: 1.2; font-weight: 900; letter-spacing: 0; }
        .lg-location-sheet__search-wrap { display: grid; gap: 8px; margin-bottom: 16px; }
        .lg-location-sheet__search-card { height: 58px; display: grid; grid-template-columns: 40px minmax(0, 1fr); align-items: center; gap: 14px; padding: 0 16px; border: 1px solid var(--lg-location-line); border-radius: 12px; background: #fff; }
        .lg-location-sheet__search-icon { width: 40px; height: 40px; display: grid; place-items: center; color: #777b84; font-size: 20px; line-height: 1; }
        .lg-location-sheet__search-card input { width: 100%; min-width: 0; height: 40px; padding: 0; border: 0; outline: 0; background: transparent; color: var(--lg-location-text); font-size: 14px; font-weight: 600; line-height: 1.2; }
        .lg-location-sheet__search-card input::placeholder { color: #c4c7ce; opacity: 1; }
        .lg-location-sheet__hint { min-height: 16px; margin: 0 2px; color: var(--lg-location-muted); font-size: 12px; font-weight: 700; }
        .lg-location-sheet__hint.is-error { color: var(--lg-location-accent); }
        .lg-location-sheet__suggestions { display: none; overflow: hidden; border: 1px solid var(--lg-location-line); border-radius: 14px; background: #fff; }
        .lg-location-sheet__suggestion { width: 100%; display: grid; grid-template-columns: 40px minmax(0, 1fr); gap: 12px; align-items: center; padding: 12px 14px; border: 0; border-bottom: 1px solid #eef0f4; background: #fff; color: var(--lg-location-text); text-align: left; }
        .lg-location-sheet__suggestion:last-child { border-bottom: 0; }
        .lg-location-sheet__suggestion-icon { width: 40px; height: 40px; display: grid; place-items: center; color: var(--lg-location-accent); font-size: 18px; }
        .lg-location-sheet__suggestion strong, .lg-location-sheet__suggestion span span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .lg-location-sheet__suggestion strong { font-size: 14px; font-weight: 900; }
        .lg-location-sheet__suggestion span span { margin-top: 2px; color: var(--lg-location-muted); font-size: 12px; font-weight: 600; }
        .lg-location-sheet__current { width: 100%; min-height: 82px; display: grid; grid-template-columns: 48px minmax(0, 1fr) 28px; align-items: center; gap: 16px; margin: 0 0 24px; padding: 16px 20px; border: 0; border-radius: 12px; background: var(--lg-location-accent-soft); color: var(--lg-location-accent); text-align: left; }
        .lg-location-sheet__current-icon { width: 48px; height: 48px; display: grid; place-items: center; color: var(--lg-location-accent); font-size: 23px; }
        .lg-location-sheet__current-copy { display: grid; gap: 3px; min-width: 0; }
        .lg-location-sheet__current-copy strong { color: var(--lg-location-accent); font-size: 15.5px; line-height: 1.16; font-weight: 900; }
        .lg-location-sheet__current-copy small { color: var(--lg-location-accent); font-size: 12.5px; line-height: 1.2; font-weight: 600; }
        .lg-location-sheet__current-arrow { display: grid; place-items: center; color: var(--lg-location-accent); font-size: 25px; line-height: 1; }
        .lg-location-sheet__saved { display: block; margin: 0; padding: 0; }
        .lg-location-sheet__saved-list { display: grid; gap: 0; }
        .lg-location-sheet__saved-row { width: 100%; min-height: 78px; display: grid; grid-template-columns: 38px minmax(0, 1fr); align-items: center; gap: 14px; padding: 14px 0; border: 0; border-bottom: 1px solid #eceef3; background: transparent; color: var(--lg-location-text); text-align: left; }
        .lg-location-sheet__saved-row:last-child { border-bottom: 0; }
        .lg-location-sheet__saved-icon { width: 38px; height: 38px; display: grid; place-items: center; color: color-mix(in srgb, var(--lg-location-accent) 70%, #f97316); font-size: 21px; }
        .lg-location-sheet__saved-copy { min-width: 0; display: grid; gap: 5px; }
        .lg-location-sheet__saved-copy strong { overflow: hidden; color: var(--lg-location-text); font-size: 13.5px; line-height: 1.15; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }
        .lg-location-sheet__saved-copy small { overflow: hidden; color: #2f3138; font-size: 12.5px; line-height: 1.3; font-weight: 500; text-overflow: ellipsis; white-space: nowrap; }
        .lg-location-sheet__empty { margin: 0; padding: 14px 2px 0; color: var(--lg-location-muted); font-size: 13px; line-height: 1.35; font-weight: 600; }
        .lg-location-sheet__add { min-height: 58px; display: flex; align-items: center; justify-content: center; gap: 10px; margin: 0 22px calc(14px + var(--sf-safe-bottom)); border: 0; border-radius: 13px; background: var(--lg-location-accent); color: #fff; text-decoration: none; font-size: 15px; font-weight: 800; line-height: 1; box-shadow: 0 10px 22px color-mix(in srgb, var(--lg-location-accent) 22%, transparent); }
        .lg-location-sheet__add span { font-size: 22px; font-weight: 400; line-height: 1; }
        @media (max-width: 640px) { .lg-location-sheet__panel { max-width: none; height: 77vh; } .lg-location-sheet__body { padding: 24px 22px 18px; } }
        .lg-map-picker {
            --lg-map-accent: var(--sf-location-accent, var(--sf-primary, #2443d8));
            --lg-map-accent-soft: color-mix(in srgb, var(--lg-map-accent) 10%, #fff);
            position: fixed;
            inset: 0;
            z-index: 10020 !important;
            overflow: hidden;
            background: #eef2f7;
            color: #17181c;
            font-family: 'Nunito Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .lg-map-picker[hidden] { display: none !important; }
        .lg-map-picker__map { position: absolute; inset: 0; background: #eef2f7; }
        .lg-map-picker__map-fallback { position: absolute; inset: 0; display: grid; place-items: center; padding: 28px; color: #6b7280; font-size: 14px; font-weight: 700; text-align: center; background: linear-gradient(135deg, #eef2f7, #fff); }
        .lg-map-picker__top { position: absolute; z-index: 3; top: max(16px, env(safe-area-inset-top)); left: 20px; right: 20px; display: grid; grid-template-columns: 48px minmax(0, 1fr); gap: 10px; align-items: center; }
        .lg-map-picker__back { width: 48px; height: 48px; display: grid; place-items: center; border: 1px solid #e2e5ec; border-radius: 12px; background: #fff; color: #111827; font-size: 20px; box-shadow: 0 6px 18px rgba(15, 23, 42, .12); }
        .lg-map-picker__search { min-width: 0; height: 48px; display: grid; grid-template-columns: 36px minmax(0, 1fr); align-items: center; gap: 10px; padding: 0 14px; border: 1px solid #e2e5ec; border-radius: 12px; background: #fff; box-shadow: 0 6px 18px rgba(15, 23, 42, .12); }
        .lg-map-picker__search i { color: #7a808c; font-size: 18px; }
        .lg-map-picker__search input { width: 100%; height: 40px; min-width: 0; border: 0; outline: 0; color: #17181c; font-size: 14px; font-weight: 600; background: transparent; }
        .lg-map-picker__search input::placeholder { color: #a0a6b2; opacity: 1; }
        .lg-map-picker__suggestions { position: absolute; z-index: 4; top: calc(max(18px, env(safe-area-inset-top)) + 62px); left: 82px; right: 20px; display: none; overflow: hidden; max-height: 280px; border: 1px solid #e2e5ec; border-radius: 14px; background: #fff; box-shadow: 0 14px 30px rgba(15, 23, 42, .14); }
        .lg-map-picker__suggestion { width: 100%; display: grid; grid-template-columns: 34px minmax(0, 1fr); gap: 10px; align-items: center; padding: 11px 13px; border: 0; border-bottom: 1px solid #eef0f4; background: #fff; text-align: left; }
        .lg-map-picker__suggestion:last-child { border-bottom: 0; }
        .lg-map-picker__suggestion i { color: var(--lg-map-accent); font-size: 17px; }
        .lg-map-picker__suggestion strong, .lg-map-picker__suggestion span span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .lg-map-picker__suggestion strong { color: #17181c; font-size: 13.5px; font-weight: 900; }
        .lg-map-picker__suggestion span span { margin-top: 2px; color: #6b7280; font-size: 12px; font-weight: 600; }
        .lg-map-picker__pin { position: absolute; z-index: 2; left: 50%; top: 50%; display: grid; place-items: center; width: 34px; height: 46px; transform: translate(-50%, -100%); color: var(--lg-map-accent); font-size: 34px; text-shadow: 0 6px 14px rgba(15, 23, 42, .25); pointer-events: none; }
        .lg-map-picker__current { position: absolute; z-index: 3; left: 50%; bottom: calc(152px + var(--sf-safe-bottom)); transform: translateX(-50%); min-height: 40px; display: inline-flex; align-items: center; gap: 8px; padding: 0 16px; border: 1px solid color-mix(in srgb, var(--lg-map-accent) 35%, #fff); border-radius: 12px; background: rgba(255, 255, 255, .96); color: var(--lg-map-accent); font-size: 12.5px; font-weight: 800; box-shadow: 0 10px 22px rgba(15, 23, 42, .12); white-space: nowrap; }
        .lg-map-picker__bottom { position: absolute; z-index: 3; left: 0; right: 0; bottom: 0; padding: 14px 20px calc(16px + var(--sf-safe-bottom)); border-radius: 20px 20px 0 0; background: #fff; box-shadow: 0 -12px 34px rgba(15, 23, 42, .14); }
        .lg-map-picker__summary { display: grid; grid-template-columns: 40px minmax(0, 1fr) auto; align-items: center; gap: 11px; margin-bottom: 14px; }
        .lg-map-picker__summary-icon { width: 40px; height: 40px; display: grid; place-items: center; border-radius: 12px; background: var(--lg-map-accent-soft); color: var(--lg-map-accent); font-size: 19px; }
        .lg-map-picker__summary strong { display: block; overflow: hidden; color: #17181c; font-size: 13.5px; line-height: 1.18; font-weight: 900; text-overflow: ellipsis; white-space: nowrap; }
        .lg-map-picker__summary small { display: -webkit-box; overflow: hidden; margin-top: 3px; color: #626b7a; font-size: 12px; line-height: 1.25; font-weight: 600; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .lg-map-picker__change { min-height: 34px; padding: 0 12px; border: 1px solid color-mix(in srgb, var(--lg-map-accent) 35%, #dfe4ee); border-radius: 10px; background: #fff; color: var(--lg-map-accent); font-size: 11.5px; font-weight: 900; }
        .lg-map-picker__confirm { width: 100%; min-height: 56px; border: 0; border-radius: 13px; background: var(--lg-map-accent); color: #fff; font-size: 14.5px; font-weight: 800; line-height: 1; box-shadow: 0 12px 24px color-mix(in srgb, var(--lg-map-accent) 25%, transparent); }
        .lg-map-picker__confirm:disabled, .lg-map-picker__current:disabled { opacity: .62; cursor: wait; }
        @media (min-width: 700px) { .lg-map-picker { inset: auto; left: 50%; top: 50%; width: min(430px, calc(100vw - 40px)); height: min(860px, calc(100vh - 32px)); border-radius: 28px; transform: translate(-50%, -50%); box-shadow: 0 24px 70px rgba(15, 23, 42, .28); } }
        @media (max-width: 420px) { .lg-map-picker__top { left: 14px; right: 14px; grid-template-columns: 46px minmax(0, 1fr); } .lg-map-picker__back { width: 46px; height: 46px; } .lg-map-picker__search { height: 46px; } .lg-map-picker__suggestions { left: 70px; right: 14px; } .lg-map-picker__current { bottom: calc(146px + var(--sf-safe-bottom)); } .lg-map-picker__bottom { padding-left: 16px; padding-right: 16px; } }
        /* ==========================================
           CATEGORY MODAL
           ========================================== */
        .sf-category-modal {
            position: fixed;
            inset: 0;
            z-index: 10000 !important;
        }

        .sf-category-modal[hidden] {
            display: none;
        }

        .sf-category-modal__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(0,0,0,0.5);
        }

        .sf-category-modal__panel {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--sf-card-bg);
            border-radius: var(--sf-radius) var(--sf-radius) 0 0;
            max-height: 80vh;
            overflow-y: auto;
            padding: 16px calc(16px + var(--sf-safe-bottom));
            animation: slideUp 0.3s ease;
        }

        .sf-category-modal__head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }

        .sf-category-modal__head h2 {
            font-size: 16px;
            font-weight: 700;
            margin: 0;
        }

        .sf-category-modal__head span {
            font-size: 11px;
            color: var(--sf-text-light);
            display: block;
        }

        .sf-category-modal__head button {
            border: none;
            background: var(--sf-bg);
            border-radius: 50%;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 16px;
        }

        .sf-category-modal__grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
        }

        .sf-category-modal__item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            padding: 10px 6px;
            border-radius: var(--sf-radius-sm);
            transition: background var(--sf-transition);
            text-decoration: none;
            color: var(--sf-text);
            text-align: center;
        }

        .sf-category-modal__item:hover {
            background: var(--sf-bg);
        }

        .sf-category-modal__item span {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: var(--sf-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            font-weight: 700;
            color: var(--sf-primary);
            overflow: hidden;
        }

        .sf-category-modal__item span img {
            width: 28px;
            height: 28px;
            object-fit: contain;
        }

        .sf-category-modal__item strong {
            font-size: 11px;
            font-weight: 500;
        }

        /* ==========================================
           FOOTER
           ========================================== */
        .sf-footer {
            background: var(--sf-card-bg);
            border-top: 1px solid var(--sf-border);
            padding: 32px 0 16px;
            margin-top: 16px;
        }

        html body.storefront-shell .sf-footer .sf-container {
            max-width: var(--sf-container-max) !important;
            margin: 0 auto !important;
            padding-inline: var(--sf-gutter) !important;
        }

        .sf-footer__grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .sf-footer__brand {
            grid-column: 1 / -1;
        }

        .sf-footer__brand p {
            color: var(--sf-text-secondary);
            font-size: 13px;
            max-width: 32ch;
            margin: 6px 0;
        }

        .sf-footer__column h4 {
            font-size: 14px;
            font-weight: 800;
            color: var(--sf-text);
            margin: 0 0 10px;
        }

        .sf-footer__column a {
            display: block;
            font-size: 13px;
            color: var(--sf-text-secondary);
            padding: 5px 0;
            transition: color var(--sf-transition);
        }

        .sf-footer__column a:hover {
            color: var(--sf-primary);
        }

        .sf-footer__socials {
            display: flex;
            gap: 10px;
            margin-top: 6px;
        }

        .sf-footer__socials a {
            color: var(--sf-text-secondary);
            font-size: 13px;
        }

        /* ==========================================
           RESPONSIVE BREAKPOINTS
           ========================================== */
        @media (min-width: 768px) {
            /* Show desktop header, hide mobile */
            .sf-desktop-header {
                display: block;
            }
            
            .sf-mobile-header {
                display: none;
            }
            
            .sf-bottom-nav {
                display: none !important;
            }
            
            .sf-main {
                padding-bottom: 16px;
            }
            
            .sf-footer__grid {
                grid-template-columns: 2fr 1fr 1fr 1fr;
            }
            
            .sf-footer__brand {
                grid-column: 1;
            }
            
            .sf-category-modal__grid {
                grid-template-columns: repeat(4, 1fr);
            }
            
            .sf-container {
                max-width: var(--sf-container-max);
                padding-inline: var(--sf-gutter);
            }

            /* Desktop sidebar layout */
            .sf-desktop-layout {
                display: grid;
                grid-template-columns: var(--sf-desktop-sidebar-width) 1fr;
                gap: 24px;
            }
        }

        @media (min-width: 1024px) {
            :root {
                --sf-desktop-sidebar-width: 240px;
            }

            .sf-desktop-layout {
                gap: 32px;
            }
        }

        @media (max-width: 767px) {
            .sf-desktop-header {
                display: none !important;
            }
            
            .sf-mobile-header {
                display: flex !important;
            }
            
            .sf-bottom-nav {
                display: flex !important;
            }
            
            .sf-desktop-layout {
                display: block !important;
            }
            
            .sf-desktop-sidebar {
                display: none !important;
            }
        }

        /* ==========================================
           UTILITY
           ========================================== */
        @media (min-width: 901px) {
            html body.storefront-shell.storefront-shell--v2 .sf-header.sf-desktop-site-header {
                display: block !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-header#storefrontHeader {
                display: none !important;
            }

            html body.storefront-shell.storefront-shell--v2 .sf-bottom-nav {
                display: none !important;
            }

            html body.storefront-shell.storefront-shell--v2.sf-storefront-home-page .sf-desktop-header__top,
            html body.storefront-shell.sf-storefront-inner-page .sf-desktop-header__top {
                grid-template-columns: minmax(190px, 230px) minmax(320px, 1fr) auto !important;
                grid-template-areas: "brand search actions" !important;
                gap: 18px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .sf-wordmark--desktop {
                grid-area: brand !important;
            }

            html body.storefront-shell.storefront-shell--v2 .sf-desktop-search {
                position: relative !important;
                grid-area: search !important;
                width: 100% !important;
                max-width: none !important;
                justify-self: stretch !important;
            }

            html body.storefront-shell.storefront-shell--v2 .sf-desktop-actions {
                grid-area: actions !important;
            }

            html body.storefront-shell.storefront-shell--v2 .sf-desktop-search__submit {
                position: absolute !important;
                top: 50% !important;
                right: 10px !important;
                z-index: 1 !important;
                display: inline-grid !important;
                width: 36px !important;
                height: 36px !important;
                place-items: center !important;
                padding: 0 !important;
                border: 0 !important;
                border-radius: 12px !important;
                background: transparent !important;
                color: #fff !important;
                transform: translateY(-50%) !important;
            }

            html body.storefront-shell.storefront-shell--v2 .sf-desktop-search__submit svg {
                width: 18px !important;
                height: 18px !important;
                color: currentColor !important;
            }

            html body.storefront-shell.storefront-shell--v2 #desktopCartBadge[hidden],
            html body.storefront-shell.storefront-shell--v2 .sf-desktop-cart .sf-badge-count[hidden] {
                display: none !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-product-grid {
                grid-template-columns: repeat(auto-fill, 146px) !important;
                justify-content: start !important;
                align-items: start !important;
                gap: 8px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-product-grid > .fm-product-card:nth-of-type(n + 15) {
                display: none !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-product-card {
                width: 146px !important;
                max-width: 146px !important;
                min-width: 0 !important;
                min-height: 200px !important;
                max-height: 280px !important;
                padding: 8px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-product-name {
                min-height: 28px !important;
                max-height: 28px !important;
                font-size: 12px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-product-price strong {
                font-size: 14px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-product-add {
                width: 28px !important;
                height: 28px !important;
                font-size: 16px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-product-stepper {
                height: 28px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-stepper-btn {
                width: 24px !important;
                height: 24px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-stepper-btn svg {
                width: 14px !important;
                height: 14px !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-product-stepper strong {
                min-width: 16px !important;
                font-size: 12px !important;
            }
        }

        @media (max-width: 900px) {
            html body.storefront-shell.storefront-shell--v2 .sf-header.sf-desktop-site-header {
                display: none !important;
            }

            html body.storefront-shell.storefront-shell--v2 .fm-header#storefrontHeader {
                display: block !important;
            }

            html body.storefront-shell.storefront-shell--v2:not(.sf-no-bottom-nav) .sf-bottom-nav {
                display: grid !important;
            }
        }
        /* App download promo above footer */
        html body.storefront-shell .sf-app-download {
            display: block;
            padding: 34px 0 22px;
            background: #fff;
        }

        html body.storefront-shell .sf-app-download .sf-container {
            width: min(1180px, calc(100vw - 32px));
            max-width: none;
            margin: 0 auto;
            padding: 0;
        }

        html body.storefront-shell .sf-app-download__inner {
            position: relative;
            display: grid;
            min-height: 430px;
            grid-template-columns: minmax(280px, .9fr) minmax(320px, 1.1fr);
            gap: 30px;
            align-items: center;
            overflow: hidden;
            border-radius: 26px;
            background:
                radial-gradient(circle at 74% 28%, rgba(var(--sf-primary-rgb), .14), transparent 34%),
                radial-gradient(circle at 18% 80%, rgba(255, 181, 71, .18), transparent 32%),
                linear-gradient(135deg, rgba(255,255,255,.96) 0%, rgba(255,255,255,.84) 48%, rgba(248,250,252,.92) 100%);
            box-shadow: 0 18px 44px rgba(15, 23, 42, .08);
            padding: 46px 44px;
        }

        html body.storefront-shell .sf-app-download__copy {
            position: relative;
            z-index: 2;
            max-width: 410px;
        }

        html body.storefront-shell .sf-app-download__eyebrow {
            display: inline-flex;
            min-height: 32px;
            align-items: center;
            padding: 0 16px;
            border-radius: 999px;
            background: rgba(var(--sf-primary-rgb), .1);
            color: var(--sf-primary);
            font-size: 15px;
            font-weight: 850;
            line-height: 1;
        }

        html body.storefront-shell .sf-app-download h2 {
            margin: 22px 0 18px;
            color: #111827;
            font-size: 42px;
            font-weight: 950;
            line-height: 1.12;
            letter-spacing: 0;
        }

        html body.storefront-shell .sf-app-download p {
            margin: 0;
            color: #4b5563;
            font-size: 20px;
            font-weight: 650;
            line-height: 1.62;
        }

        html body.storefront-shell .sf-app-download__actions {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            margin-top: 34px;
        }

        html body.storefront-shell .sf-app-download__media {
            position: relative;
            z-index: 1;
            display: grid;
            min-height: 330px;
            place-items: center;
        }

        html body.storefront-shell .sf-app-download__media img {
            display: block;
            width: min(100%, 560px);
            height: auto;
            max-height: 390px;
            object-fit: contain;
            filter: drop-shadow(0 22px 34px rgba(15, 23, 42, .16));
        }

        html body.storefront-shell .sf-app-download__placeholder {
            position: relative;
            display: flex;
            width: min(100%, 480px);
            min-height: 280px;
            align-items: center;
            justify-content: center;
            gap: 16px;
        }

        html body.storefront-shell .sf-app-download__placeholder span {
            display: block;
            width: 118px;
            height: 230px;
            border: 8px solid #101828;
            border-radius: 24px;
            background:
                linear-gradient(#eff6ff 0 16%, transparent 16%),
                repeating-linear-gradient(0deg, rgba(var(--sf-primary-rgb), .1) 0 12px, #fff 12px 26px);
            box-shadow: 0 18px 28px rgba(15, 23, 42, .13);
        }

        html body.storefront-shell .sf-app-download__placeholder span:nth-child(2) {
            width: 136px;
            height: 270px;
            background:
                linear-gradient(var(--sf-primary) 0 20%, transparent 20%),
                repeating-linear-gradient(90deg, #f9fafb 0 22px, rgba(var(--sf-primary-rgb), .08) 22px 44px);
            transform: translateY(-10px);
        }

        html body.storefront-shell .sf-app-download__placeholder span:nth-child(3) {
            background:
                linear-gradient(#f8fafc 0 20%, transparent 20%),
                repeating-linear-gradient(0deg, #eef2ff 0 16px, #fff 16px 34px);
        }

        @media (max-width: 768px) {
            html body.storefront-shell .sf-app-download {
                padding: 24px 0 18px;
            }

            html body.storefront-shell .sf-app-download .sf-container {
                width: min(100%, calc(100vw - 18px));
            }

            html body.storefront-shell .sf-app-download__inner {
                min-height: 0;
                grid-template-columns: 1fr;
                gap: 18px;
                border-radius: 22px;
                padding: 28px 20px 24px;
            }

            html body.storefront-shell .sf-app-download__copy {
                max-width: none;
            }

            html body.storefront-shell .sf-app-download h2 {
                margin: 18px 0 14px;
                font-size: 38px;
            }

            html body.storefront-shell .sf-app-download p {
                font-size: 18px;
                line-height: 1.56;
            }

            html body.storefront-shell .sf-app-download__actions {
                gap: 12px;
                margin-top: 26px;
            }

            html body.storefront-shell .sf-app-download__media {
                min-height: 210px;
            }

            html body.storefront-shell .sf-app-download__media img {
                max-height: 260px;
            }

            html body.storefront-shell .sf-app-download__placeholder {
                min-height: 210px;
                transform: scale(.78);
                transform-origin: center;
            }
        }
        /* Storefront app badges and service selector nav */
        html body.storefront-shell .sf-app-download .sf-app-download__actions a {
            display: inline-flex !important;
            width: 150px !important;
            min-width: 0 !important;
            max-width: 150px !important;
            min-height: 0 !important;
            height: auto !important;
            align-items: center !important;
            justify-content: center !important;
            padding: 0 !important;
            overflow: visible !important;
            border: 0 !important;
            border-radius: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            line-height: 0 !important;
        }

        html body.storefront-shell .sf-app-download .sf-app-download__actions img {
            display: block !important;
            width: 100% !important;
            height: auto !important;
            margin: 0 !important;
            padding: 0 !important;
            border: 0 !important;
            border-radius: 0 !important;
            object-fit: contain !important;
        }

        body.storefront-shell .sf-bottom-nav__services .sf-service-selector-icon {
            position: relative;
            display: grid;
            width: 24px;
            height: 24px;
            place-items: center;
            border-radius: 9px;
            background: linear-gradient(135deg, #00a63e 0%, #44d47e 45%, #ff8a1f 100%);
            box-shadow: 0 7px 14px rgba(22, 163, 74, 0.22);
        }

        body.storefront-shell .sf-bottom-nav__services .sf-service-selector-icon::before,
        body.storefront-shell .sf-bottom-nav__services .sf-service-selector-icon::after,
        body.storefront-shell .sf-bottom-nav__services .sf-service-selector-icon span {
            content: "";
            width: 5px;
            height: 5px;
            border-radius: 2px;
            background: #fff;
            box-shadow: 8px 0 0 rgba(255,255,255,.92), 0 8px 0 rgba(255,255,255,.82), 8px 8px 0 rgba(255,255,255,.72);
        }

        body.storefront-shell .sf-bottom-nav__services .sf-service-selector-icon::before,
        body.storefront-shell .sf-bottom-nav__services .sf-service-selector-icon::after {
            position: absolute;
            box-shadow: none;
        }

        body.storefront-shell .sf-bottom-nav__services .sf-service-selector-icon::before {
            top: 5px;
            left: 5px;
        }

        body.storefront-shell .sf-bottom-nav__services .sf-service-selector-icon::after {
            right: 5px;
            bottom: 5px;
        }

        body.storefront-shell .sf-bottom-nav__services.is-active .sf-service-selector-icon {
            transform: translateY(-1px);
            box-shadow: 0 9px 18px rgba(22, 163, 74, 0.3);
        }
        /* Storefront page loading spinner */
        body.storefront-shell .sf-page-loader {
            position: fixed;
            inset: 0;
            z-index: 100000;
            display: grid !important;
            place-items: center;
            background: rgba(255, 255, 255, 0.94);
            transition: opacity 0.18s ease, visibility 0.18s ease;
        }

        body.storefront-shell.sf-page-ready .sf-page-loader {
            opacity: 0 !important;
            visibility: hidden !important;
            pointer-events: none !important;
        }

        body.storefront-shell .sf-page-loader span {
            width: 46px;
            height: 46px;
            border: 4px solid #e5e7eb;
            border-top-color: var(--sf-primary, #2daa37);
            border-radius: 999px;
            animation: sf-auth-spin 0.8s linear infinite;
        }

        @keyframes sf-auth-spin {
            to { transform: rotate(360deg); }
        }

        .sf-hidden { display: none !important; }
        .sf-text-center { text-align: center; }
    </style>
</head>
@php
    $storefrontHomeLayoutCandidate = $storefrontHomeLayout ?? 'v1';
    $storefrontHomeLayout = in_array($storefrontHomeLayoutCandidate, ['v1', 'v2', 'v3'], true) ? $storefrontHomeLayoutCandidate : 'v1';
    $isStorefrontHomeRoute = request()->routeIs('storefront.home');
    $isServiceSelectorRoute = request()->routeIs('storefront.services.index');
    $isCartOrCheckoutRoute = request()->routeIs('storefront.cart', 'storefront.checkout');
    $storefrontDisplayMode = \Illuminate\Support\Str::lower((string) (request()->query('mode') ?: request()->query('display')));
    $isStorefrontPwaRequest = request()->boolean('pwa') || in_array($storefrontDisplayMode, ['pwa', 'standalone', 'mobile'], true);
    $hideStorefrontHeader = $isServiceSelectorRoute || $isCartOrCheckoutRoute;
    $hideStorefrontBottomNav = $isServiceSelectorRoute || $isCartOrCheckoutRoute;
    $bodyClasses = 'storefront-shell storefront-shell--v2 storefront-home-layout--' . $storefrontHomeLayout . ' storefront-service--' . ($selectedService ?? 'hyperlocal');
    $bodyClasses .= $isStorefrontHomeRoute ? ' sf-storefront-home-page' : ' sf-storefront-inner-page';
    $bodyClasses .= $isServiceSelectorRoute ? ' sf-service-selector-page' : '';
    $bodyClasses .= $isStorefrontPwaRequest ? ' sf-pwa-request' : '';
    $bodyClasses .= $hideStorefrontHeader ? ' sf-no-storefront-header' : '';
    $bodyClasses .= $hideStorefrontBottomNav ? ' sf-no-bottom-nav' : '';
    
    // Extract zone slug safely
    $zoneSlug = null;
    if (isset($selectedZone)) {
        if (is_object($selectedZone) && property_exists($selectedZone, 'slug')) {
            $zoneSlug = $selectedZone->slug;
        } elseif (is_array($selectedZone) && isset($selectedZone['slug'])) {
            $zoneSlug = $selectedZone['slug'];
        }
    }
    
    // Ensure storefrontServices is properly formatted as array of arrays
    $servicesList = collect($storefrontServices ?? [])->map(function ($service) {
        $key = data_get($service, 'key', data_get($service, 'slug', 'grocery'));
        $key = $key === 'hyperlocal' ? 'grocery' : $key;

        return [
            'key' => $key,
            'name' => data_get($service, 'label', data_get($service, 'name', ucfirst((string) $key))),
            'image' => data_get($service, 'header_icon_url', data_get($service, 'image')),
            'color' => data_get($service, 'header_color', data_get($service, 'color', '#138A36')),
        ];
    })->filter(function ($service) {
        return filled($service['key']) && filled($service['name']);
    })->values()->toArray();

    if (empty($servicesList)) {
        $servicesList = [
            ['key' => 'food', 'name' => 'Food', 'image' => null, 'color' => '#FF7A1A'],
            ['key' => 'grocery', 'name' => 'Hyperdash', 'image' => null, 'color' => '#138A36'],
        ];
    }
    $storefrontRuntimePayload = [
        'locale' => str_replace('_', '-', current_language()),
        'csrf_token' => csrf_token(),
        'cart_count' => $cartCount ?? 0,
        'cart_total' => $cartTotal ?? 0,
        'cart_total_label' => $cartTotalLabel ?? \App\Support\StorefrontPresenter::money(0),
        'cart_lookup' => $cartLookup ?? [],
        'location_lookup_url' => \Illuminate\Support\Facades\Route::has('storefront.location.lookup') ? route('storefront.location.lookup') : null,
        'translations' => [
            'cartItems' => trans_key('storefront.runtime.cartItems'),
            'cartItemsInCart' => trans_key('storefront.runtime.cartItemsInCart'),
            'addedQuantity' => trans_key('storefront.runtime.addedQuantity'),
            'added' => trans_key('storefront.runtime.added'),
            'cartUpdated' => trans_key('storefront.runtime.cartUpdated'),
            'cartUpdateFailed' => trans_key('storefront.runtime.cartUpdateFailed'),
            'cartNetworkError' => trans_key('storefront.runtime.cartNetworkError'),
            'locationLookupUnavailable' => trans_key('storefront.runtime.locationLookupUnavailable'),
            'deliveryZoneUnavailable' => trans_key('storefront.runtime.deliveryZoneUnavailable'),
            'deliveryZoneFindFailed' => trans_key('storefront.runtime.deliveryZoneFindFailed'),
            'movePinOrSearch' => trans_key('storefront.runtime.movePinOrSearch'),
            'pickupLocation' => trans_key('storefront.runtime.pickupLocation'),
            'dropLocation' => trans_key('storefront.runtime.dropLocation'),
            'googleMapsUnavailable' => trans_key('storefront.runtime.googleMapsUnavailable'),
            'parcelRequestFailed' => trans_key('storefront.runtime.parcelRequestFailed'),
            'noParcelBookings' => trans_key('storefront.runtime.noParcelBookings'),
            'signInParcelFare' => trans_key('storefront.runtime.signInParcelFare'),
            'gettingLiveFare' => trans_key('storefront.runtime.gettingLiveFare'),
            'fareEstimateReady' => trans_key('storefront.runtime.fareEstimateReady'),
            'unableToGetFare' => trans_key('storefront.runtime.unableToGetFare'),
            'signInBookParcel' => trans_key('storefront.runtime.signInBookParcel'),
            'bookingParcel' => trans_key('storefront.runtime.bookingParcel'),
            'parcelBookedSuccessfully' => trans_key('storefront.runtime.parcelBookedSuccessfully'),
            'unableToBookParcel' => trans_key('storefront.runtime.unableToBookParcel'),
            'geolocationNotSupportedBrowser' => trans_key('storefront.runtime.geolocationNotSupportedBrowser'),
            'detectingPickupLocation' => trans_key('storefront.runtime.detectingPickupLocation'),
            'pickupLocationUpdated' => trans_key('storefront.runtime.pickupLocationUpdated'),
            'unableAccessCurrentLocation' => trans_key('storefront.runtime.unableAccessCurrentLocation'),
            'locationSetTo' => trans_key('storefront.runtime.locationSetTo'),
            'locationSaveFailed' => trans_key('storefront.runtime.locationSaveFailed'),
            'noAddressSuggestions' => trans_key('storefront.runtime.noAddressSuggestions'),
            'selectAddressSuggestion' => trans_key('storefront.runtime.selectAddressSuggestion'),
            'loadingAddressSuggestions' => trans_key('storefront.runtime.loadingAddressSuggestions'),
            'googleSuggestionsNotConfigured' => trans_key('storefront.runtime.googleSuggestionsNotConfigured'),
            'findingAddressDetails' => trans_key('storefront.runtime.findingAddressDetails'),
            'addressReadFailed' => trans_key('storefront.runtime.addressReadFailed'),
            'savedAddressSelected' => trans_key('storefront.runtime.savedAddressSelected'),
            'savedAddressSaveFailed' => trans_key('storefront.runtime.savedAddressSaveFailed'),
            'currentLocation' => trans_key('common.current'),
            'locationGetFailed' => trans_key('storefront.runtime.locationGetFailed'),
            'geolocationNotSupported' => trans_key('storefront.runtime.geolocationNotSupported'),
            'typeTwoCharacters' => trans_key('storefront.runtime.typeTwoCharacters'),
            'locationSearchFailed' => trans_key('storefront.runtime.locationSearchFailed'),
            'enterAddressSearch' => trans_key('storefront.runtime.enterAddressSearch'),
            'checkingCoverage' => trans_key('storefront.runtime.checkingCoverage'),
            'deliveryZoneMatched' => trans_key('storefront.runtime.deliveryZoneMatched'),
            'detectingLocation' => trans_key('storefront.runtime.detectingLocation'),
            'installedSuccessfully' => trans_key('storefront.runtime.installedSuccessfully', ['brand' => $documentAppName ?? config('app.name', 'HyperLocal')]),
        ],
    ];
@endphp
<body class="{{ $bodyClasses }} @yield('body_class')" data-storefront='@json($storefrontRuntimePayload)'>
    @if($isStorefrontHomeRoute && ($selectedStorefrontHomeLayout ?? $storefrontHomeLayout) === 'v2')
        <script>
            (function () {
                var params = new URLSearchParams(window.location.search);
                if (params.has('pwa') || params.get('mode') === 'pwa' || params.get('mode') === 'desktop' || params.has('desktop')) return;
                var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
                var touchMobile = window.innerWidth < 900 && (navigator.maxTouchPoints || 0) > 0;
                if (!standalone && !touchMobile) return;
                params.set('pwa', '1');
                window.location.replace(window.location.pathname + '?' + params.toString() + window.location.hash);
            })();
        </script>
    @endif    <div class="sf-page-loader" id="storefrontPageLoader" role="status" aria-live="polite" aria-label="Loading">
        <span aria-hidden="true"></span>
    </div>
    <script>
        (function () {
            function markStorefrontReady() {
                if (document.body) {
                    document.body.classList.add('sf-page-ready');
                }
            }

            if (document.readyState === 'complete') {
                window.setTimeout(markStorefrontReady, 120);
            } else {
                window.addEventListener('load', function () {
                    window.setTimeout(markStorefrontReady, 120);
                }, { once: true });
            }

            window.setTimeout(markStorefrontReady, 4000);
        })();
    </script>
    @php
        $settings = collect($settings ?? []);
        $fallbackBrandLogo = \App\Models\AppSetting::getValue('app_logo')
            ?: \App\Models\AppSetting::getValue('brand_logo')
            ?: \App\Models\AppSetting::getValue('logo');
        $branding = collect($settings->get('branding') ?: [
            'app_name' => \App\Models\AppSetting::getValue('app_name', config('app.name', 'FreshMart')),
            'logo' => $fallbackBrandLogo,
            'brand_logo' => $fallbackBrandLogo,
            'dark_logo' => \App\Models\AppSetting::getValue('dark_logo'),
            'header_branding_type' => \App\Models\AppSetting::getValue('header_branding_type', 'logo_text'),
        ]);
        $frontendBranding = collect($frontendBranding ?? [
            'brand_logo' => $branding->get('brand_logo') ?: $branding->get('logo'),
            'brand_tagline' => \App\Models\AppSetting::getValue('tagline', 'Everything local, delivered fast.'),
            'brand_text_segments' => [],
        ]);
        $frontendFooter = collect($frontendFooter ?? [
            'columns' => [],
            'social_links' => [],
            'copyright_text' => null,
        ]);
        $brandLogo = \App\Support\StorefrontPresenter::mediaUrl(
            $frontendBranding->get('brand_logo')
            ?? $branding->get('logo')
            ?? $branding->get('dark_logo')
        );
        $adminBrandName = trim((string) ($branding->get('app_name') ?: config('app.name', 'FreshMart')));
        $brandName = $adminBrandName;
        $headerBrandingType = $branding->get('header_branding_type') ?: 'logo_text';
        $showHeaderLogo = $brandLogo && in_array($headerBrandingType, ['logo', 'logo_text'], true);
        $showHeaderText = $headerBrandingType === 'text' || $headerBrandingType === 'logo_text' || ! $showHeaderLogo;
        $footerColumns = collect($frontendFooter->get('columns') ?: []);
        $footerSocialLinks = collect($frontendFooter->get('social_links') ?: [])
            ->filter(fn ($link) => filled(data_get($link, 'label')) && filled(data_get($link, 'url')));
        $footerCopy = $frontendFooter->get('copyright_text') ?: ('Â© ' . date('Y') . ' ' . $brandName . '. ' . trans_key('common.allRightsReserved'));
        $storefrontCart = $headerCart ?? ($cart ?? null);
        $storefrontCartItemsPayload = collect(data_get($storefrontCart, 'items', []))->map(function ($item) {
            $product = data_get($item, 'product');
            $quantity = (int) data_get($item, 'quantity', 0);
            $unitPrice = (float) data_get($item, 'unit_price', 0);
            $lineTotal = (float) data_get($item, 'line_total', $unitPrice * $quantity);

            return [
                'id' => data_get($item, 'id', data_get($item, 'row.id')),
                'cart_item_id' => data_get($item, 'id', data_get($item, 'row.id')),
                'product_id' => data_get($product, 'id'),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'product_variant_id' => data_get($item, 'row.product_variant_id'),
                'product' => $product ? [
                    'id' => data_get($product, 'id'),
                    'name' => data_get($product, 'name'),
                    'sku' => data_get($product, 'sku'),
                    'image' => \App\Support\StorefrontPresenter::productImage($product),
                    'store' => data_get($product, 'store') ? [
                        'id' => data_get($product, 'store.id'),
                        'name' => data_get($product, 'store.name'),
                    ] : null,
                ] : null,
            ];
        })->values()->all();
        $storefrontCartPayload = [
            'cart' => [
                'items' => $storefrontCartItemsPayload,
                'store' => data_get($storefrontCart, 'store') ? [
                    'id' => data_get($storefrontCart, 'store.id'),
                    'name' => data_get($storefrontCart, 'store.name'),
                    'is_open' => data_get($storefrontCart, 'store.is_open'),
                ] : null,
            ],
            'cart_count' => $cartCount ?? 0,
            'cart_total' => $cartTotal ?? 0,
            'cart_total_label' => $cartTotalLabel ?? \App\Support\StorefrontPresenter::money(0),
            'cart_lookup' => $cartLookup ?? [],
            'summary' => $summary ?? [],
        ];
        $defaultDeliveryLocation = \App\Models\AppSetting::getValue('default_delivery_location', 'Phaltan, Maharashtra');
        $defaultDeliveryLatitude = \App\Models\AppSetting::getValue('default_delivery_latitude', '17.9912');
        $defaultDeliveryLongitude = \App\Models\AppSetting::getValue('default_delivery_longitude', '74.4318');
        $selectedDeliveryLocation = trim((string) (request('delivery_location') ?: request('location') ?: request('address') ?: session('delivery_location') ?: data_get(session('selected_delivery_address', []), 'address') ?: data_get(session('selected_delivery_address', []), 'label') ?: ''));
        $currentDeliveryLocation = $selectedDeliveryLocation !== '' ? $selectedDeliveryLocation : $defaultDeliveryLocation;
        $currentDeliveryLatitude = data_get(session('delivery_coordinates', []), 'latitude', session('delivery_lat'));
        $currentDeliveryLongitude = data_get(session('delivery_coordinates', []), 'longitude', session('delivery_lng'));
        $currentDeliveryLatitude = filled($currentDeliveryLatitude) ? $currentDeliveryLatitude : $defaultDeliveryLatitude;
        $currentDeliveryLongitude = filled($currentDeliveryLongitude) ? $currentDeliveryLongitude : $defaultDeliveryLongitude;
        $locationSearchValue = $selectedDeliveryLocation !== '' ? $currentDeliveryLocation : '';
        $modalSavedAddresses = collect($savedAddresses ?? []);
        $layoutCategories = collect($categories ?? []);
        $uiIcon = function (string $name): string {
            $attrs = 'viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';
            return match ($name) {
                'home' => '<svg '.$attrs.'><path d="m3 10 9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M9 20v-6h6v6"/></svg>',
                'filter' => '<svg '.$attrs.'><path d="M3 5h18"/><path d="M6 12h12"/><path d="M10 19h4"/></svg>',
                'store' => '<svg '.$attrs.'><path d="M4 10h16l-1-5H5l-1 5Z"/><path d="M5 10v9h14v-9"/><path d="M9 19v-5h6v5"/></svg>',
                'receipt' => '<svg '.$attrs.'><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2Z"/><path d="M8 7h8"/><path d="M8 12h8"/><path d="M8 17h5"/></svg>',
                'user' => '<svg '.$attrs.'><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="8" r="4"/></svg>',
                'cart' => '<svg '.$attrs.'><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h8.7a2 2 0 0 0 2-1.58L21 7H5.12"/></svg>',
                'search' => '<svg '.$attrs.'><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>',
                'tag' => '<svg '.$attrs.'><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="8" cy="8" r="1.5"/></svg>',
                'wallet' => '<svg '.$attrs.'><path d="M3 7h18v13H3z"/><path d="M16 12h5v4h-5z"/><path d="M3 7l3-4h12l3 4"/></svg>',
                'support' => '<svg '.$attrs.'><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/></svg>',
                'logout' => '<svg '.$attrs.'><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>',
                'login' => '<svg '.$attrs.'><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/></svg>',
                default => '<svg '.$attrs.'><circle cx="12" cy="12" r="9"/></svg>',
            };
        };
        $locationIcon = function (string $name): string {
            $class = match ($name) {
                'pin', 'location-dot' => 'fa-solid fa-location-dot',
                'search' => 'fa-solid fa-magnifying-glass',
                'close' => 'fa-solid fa-xmark',
                'chevron' => 'fa-solid fa-chevron-right',
                'crosshair' => 'fa-solid fa-location-crosshairs',
                'map' => 'fa-regular fa-map',
                'sliders' => 'fa-solid fa-sliders',
                'home' => 'fa-solid fa-house',
                'briefcase' => 'fa-solid fa-briefcase',
                'check' => 'fa-solid fa-check',
                'shield-plus' => 'fa-solid fa-shield-halved',
                default => 'fa-regular fa-circle',
            };

            return '<i class="'.$class.'" aria-hidden="true"></i>';
        };
        
        // Desktop sidebar nav items
        $desktopNavItems = [
            ['name' => trans_key('navigation.home'), 'route' => 'storefront.home', 'icon' => 'home'],
            ['name' => trans_key('storefront.categories'), 'route' => 'storefront.categories.index', 'icon' => 'filter'],
            ['name' => trans_key('storefront.stores'), 'route' => 'storefront.stores.index', 'icon' => 'store'],
            ['name' => trans_key('navigation.orders'), 'route' => 'storefront.orders.index', 'icon' => 'receipt'],
            ['name' => trans_key('storefront.offers'), 'route' => 'storefront.offers', 'icon' => 'tag'],
            ['name' => trans_key('storefront.wallet'), 'route' => 'storefront.wallet', 'icon' => 'wallet'],
            ['name' => trans_key('navigation.support'), 'route' => 'storefront.support', 'icon' => 'support'],
        ];
        if(auth()->check()) {
            $desktopNavItems[] = ['name' => trans_key('navigation.profile'), 'route' => 'storefront.profile', 'icon' => 'user'];
        } else {
            $desktopNavItems[] = ['name' => trans_key('storefront.signIn'), 'route' => 'login', 'icon' => 'login'];
        }
        $storefrontSearchPlaceholder = ($selectedService ?? 'grocery') === 'food'
            ? trans_key('storefront.searchRestaurants')
            : trans_key('storefront.searchGroceries');
        $layoutCategorySource = collect($categories ?? $foodCuisines ?? []);
        if ($layoutCategorySource->isEmpty() && class_exists(\App\Models\GlobalMenuCategory::class)) {
            $layoutCategorySource = \App\Models\GlobalMenuCategory::query()
                ->where('service_type', $selectedService ?? 'grocery')
                ->active()
                ->parents()
                ->orderBy('display_order')
                ->orderBy('name')
                ->limit(16)
                ->get();
        }
        $layoutCategoryItems = $layoutCategorySource->map(function ($category) {
            $id = data_get($category, 'id');
            $name = data_get($category, 'name', data_get($category, 'title', trans_key('storefront.fallbacks.category')));
            $slug = data_get($category, 'slug');
            $image = data_get($category, 'image') ?: data_get($category, 'image_url') ?: data_get($category, 'icon');

            return [
                'id' => $id,
                'name' => $name,
                'slug' => $slug,
                'route_key' => $slug ?: $id,
                'image' => $image,
            ];
        })->filter(fn ($category) => filled($category['route_key']) && filled($category['name']))->values();
        $showGlobalCategorySidebar = false;
    @endphp

    <!-- ========================================== -->
    <!-- HEADER - Desktop and PWA -->
    <!-- ========================================== -->
    @if(!$hideStorefrontHeader)
    <header class="sf-header sf-desktop-site-header" role="banner" aria-label="{{ trans_key('storefront.mainNavigation') }}">
        <div class="sf-container">
            <div class="sf-header__inner">
                <div class="sf-desktop-header">
                    <div class="sf-desktop-header__top">
                        <div class="sf-wordmark sf-wordmark--desktop">
                            <a href="{{ route('storefront.home', $storefrontQuery ?? []) }}" class="sf-wordmark__home" aria-label="{{ trans_key('storefront.homeAria', ['brand' => $brandName]) }}">
                                @if($showHeaderLogo)
                                    <img src="{{ $brandLogo }}" alt="{{ $brandName }}" width="176" height="42">
                                @endif
                                @if($showHeaderText)
                                    <span class="sf-wordmark__text">{{ $brandName }}</span>
                                @endif
                            </a>
                            <button type="button" class="sf-desktop-location sf-desktop-location--under-logo" id="desktopLocationTrigger" aria-label="{{ trans_key('storefront.changeDeliveryLocation') }}">
                                <span>{{ trans_key('storefront.deliveringTo') }}</span>
                                <strong id="desktopLocationDisplay">{{ $currentDeliveryLocation }}</strong>
                            </button>
                        </div>

                        <form class="sf-desktop-search" action="{{ route('storefront.search', $storefrontQuery ?? []) }}" method="GET" role="search" autocomplete="off" data-storefront-live-search>
                            @foreach(($storefrontQuery ?? []) as $queryKey => $queryValue)
                                @if($queryKey !== 'q')
                                    <input type="hidden" name="{{ $queryKey }}" value="{{ $queryValue }}">
                                @endif
                            @endforeach
                            {!! $uiIcon('search') !!}
                            <input
                                name="q"
                                type="search"
                                value="{{ request('q') }}"
                                placeholder="{{ $storefrontSearchPlaceholder }}"
                                aria-label="{{ trans_key('common.search') }}"
                                data-storefront-search-input
                            >
                            <button type="submit" class="sf-desktop-search__submit" aria-label="{{ trans_key('common.search') }}">
                                {!! $uiIcon('search') !!}
                            </button>
                            <div class="fm-search-suggestions sf-desktop-search-suggestions" data-storefront-search-suggestions hidden aria-label="{{ trans_key('storefront.searchSuggestions') }}"></div>
                        </form>

                        <nav class="sf-desktop-actions" aria-label="Quick actions">
                            @if($layoutCategoryItems->isNotEmpty())
                                <button type="button" class="sf-desktop-link sf-desktop-link--button" data-category-modal-open aria-expanded="false">
                                    {!! $uiIcon('filter') !!}
                                    <span>{{ trans_key('storefront.categories') }}</span>
                                </button>
                            @endif
                            @if(\Illuminate\Support\Facades\Route::has('language.switch'))
                                <div class="sf-storefront-language">
                                    @include('components.language-switcher', ['supportedLanguages' => \App\Helpers\LanguageHelper::getSupportedLanguages(), 'currentLanguage' => current_language()])
                                </div>
                            @endif
                            <a href="{{ route('storefront.offers', $storefrontQuery ?? []) }}" class="sf-desktop-link">
                                {!! $uiIcon('tag') !!}
                                <span>{{ trans_key('storefront.offers') }}</span>
                            </a>
                            @auth
                                <a href="{{ route('storefront.orders.index') }}" class="sf-desktop-link">
                                    {!! $uiIcon('receipt') !!}
                                    <span>{{ trans_key('navigation.orders') }}</span>
                                </a>
                                <a href="{{ route('storefront.profile') }}" class="sf-desktop-icon" aria-label="{{ trans_key('navigation.profile') }}">
                                    {!! $uiIcon('user') !!}
                                </a>
                            @else
                                <a href="{{ route('login') }}" class="sf-desktop-link">
                                    {!! $uiIcon('login') !!}
                                    <span>{{ trans_key('storefront.signIn') }}</span>
                                </a>
                            @endauth
                            <a href="{{ route('storefront.cart') }}" class="sf-desktop-cart" data-home-cart-trigger aria-expanded="false">
                                {!! $uiIcon('cart') !!}
                                <div>
                                    <span>{{ trans_key('storefront.cart') }}</span>
                                    <strong id="desktopCartTotal">{{ $cartTotalLabel ?? \App\Support\StorefrontPresenter::money(0) }}</strong>
                                </div>
                                <span
                                    class="sf-badge-count"
                                    id="desktopCartBadge"
                                    data-storefront-cart-badge
                                    @if(($cartCount ?? 0) <= 0) hidden @endif
                                >{{ $cartCount ?? 0 }}</span>
                            </a>
                        </nav>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <header class="fm-header" id="storefrontHeader" role="banner" aria-label="PWA header">
        <div class="fm-header-top">
            <a href="{{ route('storefront.home', $storefrontQuery ?? []) }}" class="fm-brand" aria-label="{{ trans_key('storefront.homeAria', ['brand' => $brandName]) }}">
                @if($showHeaderLogo)
                    <img src="{{ $brandLogo }}" alt="{{ $brandName }}" width="100" height="28">
                @endif
                @if($showHeaderText)
                    <strong>{{ $brandName }}</strong>
                @endif
            </a>

            <button type="button" class="fm-location" id="locationTrigger" aria-label="{{ trans_key('storefront.changeDeliveryLocation') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
                    <circle cx="12" cy="10" r="3"/>
                </svg>
                <span class="fm-location-info">
                    <small>{{ trans_key('storefront.deliveringTo') }}</small>
                    <strong id="currentLocationDisplay">{{ $currentDeliveryLocation }}</strong>
                </span>
            </button>

            <nav class="fm-actions" aria-label="Quick actions">
                <a href="{{ route('storefront.cart') }}" aria-label="{{ trans_key('storefront.cart') }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="9" cy="21" r="1"/>
                        <circle cx="20" cy="21" r="1"/>
                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
                    </svg>
                    <span
                        class="fm-cart-badge"
                        id="mobileCartBadge"
                        data-storefront-cart-badge
                        @if(($cartCount ?? 0) <= 0) hidden @endif
                    >{{ $cartCount ?? 0 }}</span>
                </a>
                @auth
                    <a href="{{ route('storefront.profile') }}" aria-label="{{ trans_key('navigation.profile') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                            <circle cx="12" cy="7" r="4"/>
                        </svg>
                    </a>
                @else
                    <a href="{{ route('login') }}" aria-label="{{ trans_key('storefront.signIn') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
                            <polyline points="10 17 15 12 10 7"/>
                            <line x1="15" y1="12" x2="3" y2="12"/>
                        </svg>
                    </a>
                @endauth
            </nav>
        </div>

        <div class="fm-search">
            <form action="{{ route('storefront.search', $storefrontQuery ?? []) }}" method="GET" role="search" autocomplete="off" data-storefront-live-search>
                @foreach(($storefrontQuery ?? []) as $queryKey => $queryValue)
                    @if($queryKey !== 'q')
                        <input type="hidden" name="{{ $queryKey }}" value="{{ $queryValue }}">
                    @endif
                @endforeach
                <span class="fm-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"/>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                </span>
                <input
                    name="q"
                    type="search"
                    value="{{ request('q') }}"
                    placeholder="{{ $storefrontSearchPlaceholder }}"
                    aria-label="{{ trans_key('common.search') }}"
                    id="storefrontSearchInput"
                    data-storefront-search-input
                >
                <button type="submit" aria-label="{{ trans_key('common.search') }}">{{ trans_key('common.search') }}</button>
            </form>
            <div class="fm-search-suggestions" id="storefrontSearchSuggestions" data-storefront-search-suggestions hidden aria-label="{{ trans_key('storefront.searchSuggestions') }}"></div>
        </div>
        @if($storefrontHomeLayout === 'v1' && !empty($servicesList))
            <nav class="sf-v1-service-tabs" aria-label="Services">
                @foreach($servicesList as $serviceTab)
                    @php
                        $serviceKey = $serviceTab['key'];
                        $serviceQuery = array_filter([
                            'zone' => $zoneSlug,
                            'service' => $serviceKey,
                        ]);
                        $isActiveService = (($selectedService ?? 'grocery') === $serviceKey) || (($selectedService ?? null) === 'hyperlocal' && $serviceKey === 'grocery');
                    @endphp
                    <a href="{{ route('storefront.services.show', ['service' => $serviceKey] + $serviceQuery) }}" class="sf-v1-service-tab {{ $isActiveService ? 'is-active' : '' }}" style="--service-color: {{ $serviceTab['color'] }};">
                        @if(!empty($serviceTab['image']))
                            <img src="{{ \App\Services\MediaStorage::url($serviceTab['image']) }}" alt="" loading="lazy">
                        @else
                            <span class="sf-v1-service-tab__fallback" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($serviceTab['name'], 0, 1)) }}</span>
                        @endif
                        <span>{{ $serviceTab['name'] }}</span>
                    </a>
                @endforeach
            </nav>
        @endif
    </header>
    @endif

    <!-- ========================================== -->
    <!-- MAIN CONTENT -->
    <!-- ========================================== -->
    @if($showGlobalCategorySidebar)
        <button type="button" class="sf-global-sidebar-toggle" data-global-category-toggle aria-expanded="true" aria-label="Toggle categories">
            {!! $uiIcon('filter') !!}
            <span>Categories</span>
        </button>
        <div class="sf-global-desktop-shell" data-global-category-shell>
            <aside class="sf-global-category-sidebar" data-global-category-sidebar aria-label="All categories">
                <div class="sf-global-category-sidebar__head">
                    <span>{!! $uiIcon('filter') !!} All Categories</span>
                    <button type="button" data-global-category-toggle aria-label="Hide categories">&times;</button>
                </div>
                <nav class="sf-global-category-sidebar__list">
                    @foreach($layoutCategoryItems as $category)
                        @php
                            $categoryRouteKey = $category['route_key'];
                            $categoryName = $category['name'];
                            $categoryImage = $category['image'];
                        @endphp
                        <a href="{{ route('storefront.categories.show', ['category' => $categoryRouteKey] + ($storefrontQuery ?? [])) }}" class="sf-global-category-sidebar__link">
                            <span>
                                @if($categoryImage)
                                    <img src="{{ \App\Support\StorefrontPresenter::mediaUrl($categoryImage) }}" alt="{{ $categoryName }}" loading="lazy" width="28" height="28">
                                @else
                                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($categoryName, 0, 1)) }}
                                @endif
                            </span>
                            <strong>{{ $categoryName }}</strong>
                        </a>
                    @endforeach
                </nav>
            </aside>
            <main class="sf-main" role="main">
                @yield('content')
            </main>
        </div>
    @else
        <main class="sf-main" role="main">
            @yield('content')
        </main>
    @endif

    @unless($isStorefrontHomeRoute)
        <style id="storefront-inner-desktop-override">
            @media (min-width: 901px) {
                html body.storefront-shell.sf-storefront-inner-page .sf-main {
                    width: 100% !important;
                    max-width: none !important;
                    margin: 0 !important;
                    padding: 24px clamp(24px, 4vw, 72px) 48px !important;
                    min-height: calc(100vh - var(--sf-header-height, 88px)) !important;
                }

                /* Catalog/product/cart/checkout containers self-manage their
                   horizontal gutter via --sf-gutter, so .sf-main must not add
                   its own horizontal padding on top of theirs — that would
                   stack two gutters and overshoot the calibrated margin. */
                html body.storefront-shell.sf-storefront-inner-page.sf-storefront-catalog-page .sf-main,
                html body.storefront-shell.sf-storefront-inner-page.sf-storefront-product-page .sf-main,
                html body.storefront-shell.sf-storefront-inner-page.sf-app-cart-body .sf-main,
                html body.storefront-shell.sf-storefront-inner-page.sf-app-checkout-body .sf-main {
                    padding-left: 0 !important;
                    padding-right: 0 !important;
                }

                html body.storefront-shell.sf-storefront-inner-page:not(.sf-storefront-catalog-page):not(.sf-storefront-product-page) .sf-main > :where(section, div, main, form):not(.sf-app-download):not(.fm-cart):not(.fm-checkout-container) {
                    width: 100% !important;
                    max-width: min(1280px, calc(100vw - clamp(48px, 8vw, 144px))) !important;
                    margin-left: auto !important;
                    margin-right: auto !important;
                }

                html body.storefront-shell.sf-storefront-inner-page:not(.sf-storefront-catalog-page):not(.sf-storefront-product-page) :where(.sf-container, .fm-container, .fm-account-container, .fm-catalog-container, .fm-product-container, .fm-support, .fm-orders, .fm-order, .fm-wallet, .fm-checkout, .fm-account-feature, .sf-reference-inner, .sf-food-screen, .sf-profile-screen, .pwa-profile-app) {
                    width: 100% !important;
                    max-width: min(1280px, calc(100vw - clamp(48px, 8vw, 144px))) !important;
                    margin-left: auto !important;
                    margin-right: auto !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-app {
                    width: 100% !important;
                    max-width: min(1280px, calc(100vw - 96px)) !important;
                    min-width: 340px !important;
                    margin-left: auto !important;
                    margin-right: auto !important;
                    justify-self: center !important;
                    padding: 28px clamp(28px, 3vw, 48px) 48px !important;
                    border: 1px solid rgba(15, 23, 42, 0.08) !important;
                    border-radius: 18px !important;
                    box-shadow: 0 20px 55px rgba(15, 23, 42, 0.08) !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-identity {
                    grid-template-columns: 72px minmax(0, 1fr) 40px !important;
                    gap: 18px !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-person {
                    min-width: 0 !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-row {
                    min-width: 0 !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-row__title {
                    white-space: normal !important;
                    overflow-wrap: break-word !important;
                    word-break: break-word !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-avatar {
                    width: 72px !important;
                    height: 72px !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-person strong,
                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-person span {
                    white-space: normal !important;
                    overflow-wrap: break-word !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-menu {
                    display: grid !important;
                    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                    column-gap: 28px !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-row,
                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-logout {
                    min-width: 0 !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-row--language,
                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-logout {
                    grid-column: span 2 !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__layout {
                    display: grid !important;
                    grid-template-columns: minmax(190px, 240px) minmax(0, 1fr) !important;
                    gap: 24px !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__side {
                    display: block !important;
                    position: sticky !important;
                    top: calc(var(--sf-header-height, 88px) + 20px) !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__feed {
                    max-width: none !important;
                    min-width: 0 !important;
                }

                html body.storefront-shell.sf-storefront-inner-page :where(.fm-support-grid, .fm-account-grid, .fm-wallet-grid, .fm-order-grid, .fm-checkout-grid) {
                    width: 100% !important;
                }

                html body.storefront-shell.sf-storefront-inner-page :where(.fm-cart-bottom-bar, .fm-checkout-bottom-bar) {
                    max-width: min(1280px, calc(100vw - clamp(48px, 8vw, 144px))) !important;
                }
            }

            @media (min-width: 901px) and (max-width: 1100px) {
                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-menu {
                    grid-template-columns: 1fr !important;
                }

                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-row--language,
                html body.storefront-shell.sf-storefront-inner-page .pwa-profile-logout {
                    grid-column: auto !important;
                }
            }
        </style>
    @endunless
<!-- ========================================== -->
    <!-- FOOTER -->
    <!-- ========================================== -->
    @php
        $storefrontBodyClass = $__env->yieldContent('body_class');
        $isV2StorefrontHome = str_contains($storefrontBodyClass, 'sf-app-v2-home');
        $hideStorefrontFooter = (! $isV2StorefrontHome && str_contains($storefrontBodyClass, 'sf-app-')) || str_contains($storefrontBodyClass, 'sf-service-selector-page');
    @endphp
    @unless($hideStorefrontFooter)
    @php
        $appPromoImage = collect(['images/mobile.png', 'images/mobile.jpg', 'images/mobile.jpeg'])
            ->first(fn ($imagePath) => file_exists(public_path($imagePath)));
        $appStoreBadge = 'images/app-store-badge.svg';
        $playStoreBadge = 'images/google-play-badge.svg';
        $appStoreUrl = \App\Models\AppSetting::getValue('customer_app_store_url', '') ?: '#';
        $playStoreUrl = \App\Models\AppSetting::getValue('customer_play_store_url', '') ?: '#';
    @endphp
    <section class="sf-app-download" aria-label="Download our apps">
        <div class="sf-container">
            <div class="sf-app-download__inner">
                <div class="sf-app-download__copy">
                    <span class="sf-app-download__eyebrow">Download Our Apps</span>
                    <h2>Shop Smarter,<br>Faster</h2>
                    <p>Get exclusive deals, faster checkout, and real-time order tracking. Download our app now and enjoy seamless shopping experience.</p>
                    <div class="sf-app-download__actions" aria-label="App download links">
                        <a href="{{ $appStoreUrl }}" aria-label="Download on the App Store" @if($appStoreUrl !== '#') target="_blank" rel="noopener" @endif>
                            <img src="{{ asset($appStoreBadge) }}" alt="Download on the App Store" loading="lazy" width="646" height="190">
                        </a>
                        <a href="{{ $playStoreUrl }}" aria-label="Get it on Google Play" @if($playStoreUrl !== '#') target="_blank" rel="noopener" @endif>
                            <img src="{{ asset($playStoreBadge) }}" alt="Get it on Google Play" loading="lazy" width="646" height="190">
                        </a>
                    </div>
                </div>
                <div class="sf-app-download__media">
                    @if($appPromoImage)
                        <img src="{{ asset($appPromoImage) }}" alt="Mobile app screens" loading="lazy" width="560" height="420">
                    @else
                        <div class="sf-app-download__placeholder" aria-hidden="true">
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
    <footer class="sf-footer" role="contentinfo">
        <div class="sf-container">
            <div class="sf-footer__grid">
                <div class="sf-footer__column sf-footer__brand">
                    <div>
                        @if($brandLogo)
                            <img src="{{ $brandLogo }}" alt="{{ $brandName }}" style="height: 36px; max-width: 160px; object-fit: contain;">
                        @else
                            <span style="font-size: 20px; font-weight: 800; color: var(--sf-primary);">
                                {{ $brandName }}
                            </span>
                        @endif
                    </div>
                    @if($frontendBranding->get('brand_tagline'))
                        <p>{{ $frontendBranding->get('brand_tagline') }}</p>
                    @endif
                    @if($footerSocialLinks->isNotEmpty())
                        <div class="sf-footer__socials">
                            @foreach($footerSocialLinks as $link)
                                <a href="{{ data_get($link, 'url') }}" target="_blank" rel="noopener" aria-label="{{ data_get($link, 'label') }}">
                                    <i class="fab fa-{{ strtolower(data_get($link, 'label')) }}"></i>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                @forelse($footerColumns as $column)
                    <div class="sf-footer__column">
                        <h4>{{ data_get($column, 'title') }}</h4>
                        @foreach(collect(data_get($column, 'links', []))->filter(fn ($link) => filled(data_get($link, 'label'))) as $link)
                            @php
                                $footerUrl = data_get($link, 'url') ?: '#';
                            @endphp
                            <a href="{{ $footerUrl }}">{{ data_get($link, 'label') }}</a>
                        @endforeach
                    </div>
                @empty
                    <div class="sf-footer__column">
                        <h4>{{ trans_key('storefront.shop') }}</h4>
                        <a href="{{ route('storefront.search') }}">{{ trans_key('storefront.allProducts') }}</a>
                        <a href="{{ route('storefront.offers') }}">{{ trans_key('storefront.offers') }}</a>
                    </div>
                    <div class="sf-footer__column">
                        <h4>{{ trans_key('storefront.account') }}</h4>
                        @auth
                            <a href="{{ route('storefront.profile') }}">{{ trans_key('navigation.profile') }}</a>
                            <a href="{{ route('storefront.orders.index') }}">{{ trans_key('navigation.orders') }}</a>
                            <a href="{{ route('storefront.wallet') }}">{{ trans_key('storefront.wallet') }}</a>
                        @else
                            <a href="{{ route('login') }}">{{ trans_key('storefront.signIn') }}</a>
                            <a href="{{ route('register') }}">{{ trans_key('common.register') }}</a>
                        @endauth
                    </div>
                    <div class="sf-footer__column">
                        <h4>{{ trans_key('navigation.support') }}</h4>
                        <a href="{{ route('storefront.support') }}">{{ trans_key('storefront.helpCenter') }}</a>
                        <a href="{{ route('storefront.support') }}#contact">{{ trans_key('storefront.contactUs') }}</a>
                    </div>
                @endforelse
                <div class="sf-footer__column">
                    <h4>{{ trans_key('storefront.partner') }}</h4>
                    <a href="{{ route('storefront.seller-application') }}">{{ trans_key('storefront.becomeSeller') }}</a>
                </div>
            </div>

            <div style="border-top: 1px solid var(--sf-border); margin-top: 20px; padding-top: 16px; text-align: center; color: var(--sf-text-light); font-size: 12px;">
                {{ $footerCopy }}
            </div>
        </div>
    </footer>
    @endunless

    <!-- ========================================== -->
    <!-- TOAST CONTAINER -->
    <!-- ========================================== -->
    <div id="toast-container"></div>

    <!-- ========================================== -->
    <!-- LOCATION MODAL -->
    <!-- ========================================== -->
    <div id="locationModal" class="lg-location-sheet" hidden>
        <div class="lg-location-sheet__backdrop" id="locationModalBackdrop"></div>
        <section class="lg-location-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="locationSheetTitle">
            <div class="lg-location-sheet__grabber" aria-hidden="true"></div>
            <button id="closeLocationModal" class="lg-location-sheet__close" type="button" aria-label="{{ trans_key('storefront.closeLocationModal') }}">
                {!! $locationIcon('close') !!}
            </button>

            <div class="lg-location-sheet__body">
                <h3 id="locationSheetTitle" class="lg-location-sheet__title">Select Delivery Location</h3>

                <div class="lg-location-sheet__search-wrap">
                    <div class="lg-location-sheet__search-card">
                        <span class="lg-location-sheet__search-icon">{!! $locationIcon('search') !!}</span>
                        <input type="text" id="locationSearchInput" value="{{ $locationSearchValue }}" placeholder="Search Location" autocomplete="street-address" data-google-places-enabled="{{ filled($storefrontMapsKey) ? '1' : '0' }}">
                    </div>
                    <input type="hidden" id="locationLatitude" value="{{ $currentDeliveryLatitude }}">
                    <input type="hidden" id="locationLongitude" value="{{ $currentDeliveryLongitude }}">
                    <div id="locationSuggestions" class="lg-location-sheet__suggestions" role="listbox" aria-label="{{ trans_key('storefront.addressSuggestions') }}"></div>
                    <p id="locationFeedback" class="lg-location-sheet__hint"></p>
                </div>

                <button type="button" class="lg-location-sheet__current" id="useCurrentLocationCard">
                    <span class="lg-location-sheet__current-icon">{!! $locationIcon('crosshair') !!}</span>
                    <span class="lg-location-sheet__current-copy">
                        <strong>Select Current Location</strong>
                        <small>using GPS</small>
                    </span>
                    <span class="lg-location-sheet__current-arrow">{!! $locationIcon('chevron') !!}</span>
                </button>

                <span id="locationModalCurrentLabel" hidden>{{ $currentDeliveryLocation }}</span>
                <section class="lg-location-sheet__saved" aria-label="Saved locations">
                    @if($modalSavedAddresses->isNotEmpty())
                        <div class="lg-location-sheet__saved-list">
                            @foreach($modalSavedAddresses as $savedAddress)
                                @php
                                    $savedAddressLabel = data_get($savedAddress, 'label', data_get($savedAddress, 'name', data_get($savedAddress, 'type', trans_key('storefront.savedAddress'))));
                                    $savedAddressLine = collect([
                                        data_get($savedAddress, 'address_line_1', data_get($savedAddress, 'address')),
                                        data_get($savedAddress, 'address_line_2'),
                                        data_get($savedAddress, 'city'),
                                        data_get($savedAddress, 'state'),
                                        data_get($savedAddress, 'postal_code', data_get($savedAddress, 'pincode')),
                                    ])->filter()->implode(', ');
                                @endphp
                                <button
                                    type="button"
                                    class="lg-location-sheet__saved-row"
                                    data-location-saved-address="{{ e(json_encode([
                                        'label' => $savedAddressLabel,
                                        'address' => $savedAddressLine,
                                        'latitude' => data_get($savedAddress, 'latitude'),
                                        'longitude' => data_get($savedAddress, 'longitude'),
                                    ])) }}"
                                >
                                    <span class="lg-location-sheet__saved-icon">{!! $locationIcon('pin') !!}</span>
                                    <span class="lg-location-sheet__saved-copy">
                                        <strong>{{ $savedAddressLabel }}</strong>
                                        <small>{{ $savedAddressLine }}</small>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @else
                        <p class="lg-location-sheet__empty">No saved addresses yet.</p>
                    @endif
                </section>
            </div>

            <button class="lg-location-sheet__add" id="openLocationMapPicker" type="button">
                <span aria-hidden="true">+</span>
                Add New Address
            </button>
        </section>
    </div>

    <div id="locationMapPicker" class="lg-map-picker" hidden>
        <div class="lg-map-picker__map" id="locationMapCanvas" aria-label="Delivery location map"></div>
        <div class="lg-map-picker__top">
            <button type="button" class="lg-map-picker__back" id="closeLocationMapPicker" aria-label="Back to location selector">
                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
            </button>
            <label class="lg-map-picker__search" for="locationMapSearchInput">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="text" id="locationMapSearchInput" placeholder="Search Your Location Here" autocomplete="street-address">
            </label>
        </div>
        <div id="locationMapSuggestions" class="lg-map-picker__suggestions" role="listbox" aria-label="Map address suggestions"></div>
        <span class="lg-map-picker__pin" aria-hidden="true"><i class="fa-solid fa-location-dot"></i></span>
        <button type="button" class="lg-map-picker__current" id="locationMapUseCurrent">
            <i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i>
            Use Current Location
        </button>
        <div class="lg-map-picker__bottom">
            <div class="lg-map-picker__summary">
                <span class="lg-map-picker__summary-icon"><i class="fa-solid fa-location-arrow" aria-hidden="true"></i></span>
                <span>
                    <strong id="locationMapCity">{{ $selectedDeliveryLocation !== '' ? Str::before($currentDeliveryLocation, ',') : 'Select location' }}</strong>
                    <small id="locationMapAddress">{{ $selectedDeliveryLocation !== '' ? $currentDeliveryLocation : 'Search or move the map to choose delivery address' }}</small>
                </span>
                <button type="button" class="lg-map-picker__change" id="locationMapChange">Change</button>
            </div>
            <button type="button" class="lg-map-picker__confirm" id="locationMapConfirm">Confirm Location</button>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- BOTTOM NAVIGATION (Mobile Only) -->
    <!-- ========================================== -->
    @unless($hideStorefrontBottomNav)
    <nav class="sf-bottom-nav" aria-label="{{ trans_key('storefront.mainNavigation') }}">
        <a href="{{ route('storefront.home', $storefrontQuery ?? []) }}" class="{{ request()->routeIs('storefront.home') ? 'is-active' : '' }}">
            {!! $uiIcon('home') !!}
            <span>{{ trans_key('navigation.home') }}</span>
        </a>
        <button type="button" id="categoryModalTrigger" class="{{ request()->routeIs('storefront.categories.*') ? 'is-active' : '' }}">
            {!! $uiIcon('filter') !!}
            <span>{{ trans_key('storefront.categories') }}</span>
        </button>
        <a href="{{ route('storefront.services.index') }}" class="sf-bottom-nav__services {{ request()->routeIs('storefront.services.*') ? 'is-active' : '' }}">
            <span class="sf-service-selector-icon" aria-hidden="true">
                <span></span>
            </span>
            <span>Services</span>
        </a>
        @auth
            <a href="{{ route('storefront.orders.index') }}" class="{{ request()->routeIs('storefront.orders.*') ? 'is-active' : '' }}">
                {!! $uiIcon('receipt') !!}
                <span>{{ trans_key('navigation.orders') }}</span>
            </a>
            <a href="{{ route('storefront.profile') }}" class="{{ request()->routeIs('storefront.profile') ? 'is-active' : '' }}">
                {!! $uiIcon('user') !!}
                <span>{{ trans_key('navigation.profile') }}</span>
            </a>
        @else
            <a href="{{ route('login') }}">
                {!! $uiIcon('login') !!}
                <span>{{ trans_key('storefront.account') }}</span>
            </a>
        @endauth
    </nav>
    @endunless

    <!-- ========================================== -->
    <!-- CATEGORY MODAL -->
    <!-- ========================================== -->
    <div id="categoryModal" class="sf-category-modal" hidden>
        <button type="button" id="categoryModalBackdrop" class="sf-category-modal__backdrop" aria-label="{{ trans_key('storefront.closeCategories') }}"></button>
        <section class="sf-category-modal__panel" role="dialog" aria-modal="true" aria-labelledby="categoryModalTitle">
            <div class="sf-category-modal__head">
                <div>
                    <span>{{ trans_key('storefront.browse') }}</span>
                    <h2 id="categoryModalTitle">{{ trans_key('storefront.allCategories') }}</h2>
                </div>
                <button type="button" id="categoryModalClose" aria-label="{{ trans_key('storefront.closeCategories') }}">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="sf-category-modal__grid">
                @forelse($layoutCategories as $category)
                    @php
                        $categoryImage = \App\Support\StorefrontPresenter::categoryImage($category);
                        $categoryRouteKey = is_array($category)
                            ? (data_get($category, 'slug') ?: data_get($category, 'id'))
                            : $category;
                        $categoryName = is_string($category) ? $category : data_get($category, 'name', trans_key('storefront.category'));
                        $categoryUrl = route('storefront.categories.show', ['category' => $categoryRouteKey] + ($storefrontQuery ?? []));
                    @endphp
                    <a href="{{ $categoryUrl }}" class="sf-category-modal__item">
                        <span>
                            @if($categoryImage)
                                <img src="{{ $categoryImage }}" alt="{{ $categoryName }}" loading="lazy">
                            @else
                                <b>{{ Str::upper(Str::substr($categoryName, 0, 1)) }}</b>
                            @endif
                        </span>
                        <strong>{{ $categoryName }}</strong>
                    </a>
                    @foreach(collect(data_get($category, 'children', []))->take(6) as $childCategory)
                        @php
                            $childImage = \App\Support\StorefrontPresenter::categoryImage($childCategory);
                            $childRouteKey = is_array($childCategory)
                                ? (data_get($childCategory, 'slug') ?: data_get($childCategory, 'id'))
                                : $childCategory;
                            $childName = is_string($childCategory) ? $childCategory : data_get($childCategory, 'name', trans_key('storefront.category'));
                            $childUrl = route('storefront.categories.show', ['category' => $childRouteKey] + ($storefrontQuery ?? []));
                        @endphp
                        <a href="{{ $childUrl }}" class="sf-category-modal__item" style="opacity:0.8;">
                            <span style="width:36px;height:36px;font-size:14px;">
                                @if($childImage)
                                    <img src="{{ $childImage }}" alt="{{ $childName }}" loading="lazy">
                                @else
                                    <b>{{ Str::upper(Str::substr($childName, 0, 1)) }}</b>
                                @endif
                            </span>
                            <strong>{{ $childName }}</strong>
                        </a>
                    @endforeach
                @empty
                    <div style="grid-column:1/-1;text-align:center;padding:30px 0;color:var(--sf-text-light);">{{ trans_key('storefront.noCategories') }}</div>
                @endforelse
            </div>
        </section>
    </div>


    <!-- ========================================== -->
    <!-- HEADER CART DRAWER (Desktop) -->
    <!-- ========================================== -->
    @php
        $headerCartEtaLabel = data_get($storefrontCart, 'store.meta.delivery_time_label')
            ?: data_get($storefrontCart, 'store.delivery_time_label')
            ?: data_get($storefrontCart, 'store.delivery_time')
            ?: data_get($storefrontCart, 'store.meta.eta_label')
            ?: data_get($storefrontCart, 'store.eta_label');
        $headerCartEtaLabel = $headerCartEtaLabel ? trim((string) $headerCartEtaLabel) : null;
        if ($headerCartEtaLabel !== null && $headerCartEtaLabel !== '' && ! \Illuminate\Support\Str::contains(\Illuminate\Support\Str::lower($headerCartEtaLabel), 'min')) {
            $headerCartEtaLabel .= ' mins';
        }
        $headerCartSummary = data_get($storefrontCart, 'summary', []);
    @endphp
    <div id="storefrontHeaderCartDrawer" class="sf-header-cart-drawer" hidden>
        <button type="button" class="sf-header-cart-drawer__backdrop" data-header-cart-close aria-label="Close cart"></button>
        <aside class="sf-header-cart-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="headerCartDrawerTitle">
            <div class="sf-header-cart-drawer__head">
                <div>
                    <span>{{ trans_key('storefront.cart') }}</span>
                    <h2 id="headerCartDrawerTitle">Your Cart</h2>
                </div>
                <button type="button" data-header-cart-close aria-label="Close cart">
                    <i class="fas fa-times" aria-hidden="true"></i>
                </button>
            </div>
            @if($headerCartEtaLabel)
                <div class="sf-header-cart-drawer__eta" data-header-cart-eta @if(empty($storefrontCartItemsPayload)) hidden @endif>
                    <span class="sf-header-cart-drawer__eta-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    </span>
                    <div>
                        <strong>Delivery in {{ $headerCartEtaLabel }}</strong>
                        <span>Shipment of {{ collect($storefrontCartItemsPayload)->sum('quantity') }} item(s)</span>
                    </div>
                </div>
            @endif
            <div class="sf-header-cart-drawer__items" data-header-cart-items>
                @foreach($storefrontCartItemsPayload as $cartDrawerItem)
                    @php
                        $cartDrawerProduct = data_get($cartDrawerItem, 'product', []);
                        $cartDrawerName = data_get($cartDrawerProduct, 'name', 'Item');
                        $cartDrawerImage = data_get($cartDrawerProduct, 'image');
                        $cartDrawerQty = (int) data_get($cartDrawerItem, 'quantity', 0);
                        $cartDrawerUnit = (float) data_get($cartDrawerItem, 'unit_price', 0);
                        $cartDrawerLine = (float) data_get($cartDrawerItem, 'line_total', 0);
                        $cartDrawerItemId = data_get($cartDrawerItem, 'cart_item_id', data_get($cartDrawerItem, 'id'));
                    @endphp
                    <div class="sf-header-cart-drawer__item" data-header-cart-row data-cart-item-id="{{ $cartDrawerItemId }}">
                        <span>
                            @if($cartDrawerImage)
                                <img src="{{ $cartDrawerImage }}" alt="{{ $cartDrawerName }}" loading="lazy" width="56" height="56">
                            @else
                                {{ Str::upper(Str::substr($cartDrawerName, 0, 1)) }}
                            @endif
                        </span>
                        <div>
                            <strong>{{ $cartDrawerName }}</strong>
                            <small>{{ $cartDrawerQty }} x {{ \App\Support\StorefrontPresenter::money($cartDrawerUnit) }}</small>
                            <div class="sf-header-cart-drawer__stepper" data-header-cart-stepper>
                                <button type="button" data-header-cart-qty data-delta="-1" data-cart-item-id="{{ $cartDrawerItemId }}" data-quantity="{{ $cartDrawerQty }}" aria-label="Decrease quantity">-</button>
                                <output>{{ $cartDrawerQty }}</output>
                                <button type="button" data-header-cart-qty data-delta="1" data-cart-item-id="{{ $cartDrawerItemId }}" data-quantity="{{ $cartDrawerQty }}" aria-label="Increase quantity">+</button>
                            </div>
                        </div>
                        <b>{{ \App\Support\StorefrontPresenter::money($cartDrawerLine) }}</b>
                    </div>
                @endforeach
            </div>
            <div class="sf-header-cart-drawer__empty" data-header-cart-empty @if(!empty($storefrontCartItemsPayload)) hidden @endif>
                <strong>Your cart is empty</strong>
                <span>Add items from nearby stores and they will appear here.</span>
            </div>
            <div class="sf-header-cart-drawer__bill" data-header-cart-bill @if(empty($storefrontCartItemsPayload)) hidden @endif>
                <strong>Bill details</strong>
                <div class="sf-header-cart-drawer__bill-row">
                    <span>Items total</span>
                    <b data-header-cart-bill-subtotal>{{ \App\Support\StorefrontPresenter::money(data_get($headerCartSummary, 'subtotal', 0)) }}</b>
                </div>
                <div class="sf-header-cart-drawer__bill-row" data-header-cart-bill-delivery-row @if((float) data_get($headerCartSummary, 'delivery_fee', 0) <= 0) hidden @endif>
                    <span>Delivery fee</span>
                    <b data-header-cart-bill-delivery>{{ \App\Support\StorefrontPresenter::money(data_get($headerCartSummary, 'delivery_fee', 0)) }}</b>
                </div>
                <div class="sf-header-cart-drawer__bill-row" data-header-cart-bill-platform-row @if((float) data_get($headerCartSummary, 'platform_fee', 0) <= 0) hidden @endif>
                    <span>Platform fee</span>
                    <b data-header-cart-bill-platform>{{ \App\Support\StorefrontPresenter::money(data_get($headerCartSummary, 'platform_fee', 0)) }}</b>
                </div>
                <div class="sf-header-cart-drawer__bill-row" data-header-cart-bill-tax-row @if((float) data_get($headerCartSummary, 'tax_total', 0) <= 0) hidden @endif>
                    <span>Taxes</span>
                    <b data-header-cart-bill-tax>{{ \App\Support\StorefrontPresenter::money(data_get($headerCartSummary, 'tax_total', 0)) }}</b>
                </div>
            </div>
            <div class="sf-header-cart-drawer__foot">
                <div>
                    <span>To pay</span>
                    <strong data-header-cart-total>{{ $cartTotalLabel ?? \App\Support\StorefrontPresenter::money(0) }}</strong>
                </div>
                <a href="{{ route('storefront.checkout') }}">Checkout</a>
                <a href="{{ route('storefront.cart') }}" class="sf-header-cart-drawer__edit">Edit cart</a>
            </div>
        </aside>
    </div>
    <!-- ========================================== -->
    <!-- SCRIPTS -->
    <!-- ========================================== -->
    @stack('scripts')
    <style id="storefront-desktop-header-admin-match">
@media (min-width: 901px) {
            html body.storefront-shell {
                --sf-desktop-header-h: 92px;
            }

            html body.storefront-shell .sf-header.sf-desktop-site-header {
                position: sticky !important;
                top: 0 !important;
                z-index: 1030 !important;
                height: var(--sf-desktop-header-h) !important;
                min-height: var(--sf-desktop-header-h) !important;
                padding: 0 !important;
                border-bottom: 1px solid #e2e8f0 !important;
                background: #ffffff !important;
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
                overflow: visible !important;
            }

            html body.storefront-shell .sf-header.sf-desktop-site-header > .sf-container,
            html body.storefront-shell .sf-header.sf-desktop-site-header .sf-header__inner,
            html body.storefront-shell .sf-desktop-header {
                width: min(1440px, calc(100vw - 32px)) !important;
                max-width: none !important;
                height: var(--sf-desktop-header-h) !important;
                min-height: var(--sf-desktop-header-h) !important;
                margin: 0 auto !important;
                padding: 0 !important;
            }

            html body.storefront-shell .sf-desktop-header__top {
                width: 100% !important;
                height: var(--sf-desktop-header-h) !important;
                min-height: var(--sf-desktop-header-h) !important;
                display: grid !important;
                grid-template-columns: minmax(220px, 270px) minmax(420px, 640px) minmax(0, auto) !important;
                grid-template-areas: "brand search actions" !important;
                gap: 24px !important;
                align-items: center !important;
            }

            html body.storefront-shell .sf-wordmark--desktop {
                grid-area: brand !important;
                min-width: 0 !important;
                height: 66px !important;
                display: flex !important;
                flex-direction: column !important;
                justify-content: center !important;
                align-items: flex-start !important;
                gap: 5px !important;
            }

            html body.storefront-shell .sf-wordmark--desktop .sf-wordmark__home {
                display: inline-flex !important;
                align-items: center !important;
                max-width: 100% !important;
                min-height: 34px !important;
                color: #0f172a !important;
                text-decoration: none !important;
                overflow: hidden !important;
            }

            html body.storefront-shell .sf-wordmark--desktop .sf-wordmark__home img {
                width: auto !important;
                max-width: 168px !important;
                max-height: 40px !important;
                object-fit: contain !important;
            }

            html body.storefront-shell .sf-wordmark__text {
                max-width: 230px !important;
                overflow: hidden !important;
                color: #0f172a !important;
                font-size: 32px !important;
                line-height: .95 !important;
                font-weight: 900 !important;
                letter-spacing: 0 !important;
                text-overflow: ellipsis !important;
                white-space: nowrap !important;
            }

            html body.storefront-shell .sf-desktop-location--under-logo {
                display: inline-flex !important;
                width: 100% !important;
                max-width: 230px !important;
                min-height: 18px !important;
                gap: 6px !important;
                padding: 0 !important;
                border: 0 !important;
                background: transparent !important;
                color: #64748b !important;
                box-shadow: none !important;
                justify-content: flex-start !important;
            }

            html body.storefront-shell .sf-desktop-location--under-logo span {
                display: none !important;
            }

            html body.storefront-shell .sf-desktop-location--under-logo strong {
                display: block !important;
                min-width: 0 !important;
                max-width: 100% !important;
                overflow: hidden !important;
                color: #64748b !important;
                font-size: 13px !important;
                font-weight: 800 !important;
                line-height: 1.2 !important;
                text-overflow: ellipsis !important;
                white-space: nowrap !important;
            }

            html body.storefront-shell .sf-desktop-search {
                grid-area: search !important;
                position: relative !important;
                width: 100% !important;
                max-width: 640px !important;
                height: 58px !important;
                margin: 0 !important;
                justify-self: center !important;
                align-self: center !important;
            }

            html body.storefront-shell .sf-desktop-search form {
                height: 58px !important;
                margin: 0 !important;
            }

            html body.storefront-shell .sf-desktop-search input {
                width: 100% !important;
                height: 58px !important;
                min-height: 58px !important;
                padding: 0 54px 0 56px !important;
                border: 1px solid #e2e8f0 !important;
                border-radius: 16px !important;
                background: #ffffff !important;
                color: #0f172a !important;
                font-size: 15px !important;
                font-weight: 650 !important;
                box-shadow: 0 10px 26px rgba(15, 23, 42, 0.04) !important;
                outline: none !important;
            }

            html body.storefront-shell .sf-desktop-search input:focus {
                border-color: var(--sf-primary, #2daa37) !important;
                box-shadow: 0 0 0 3px rgba(var(--sf-primary-rgb, 45, 170, 55), 0.10) !important;
            }

            html body.storefront-shell .sf-desktop-search > svg:first-child {
                left: 20px !important;
                width: 22px !important;
                height: 22px !important;
                color: #0f172a !important;
            }

            html body.storefront-shell .sf-desktop-search__submit {
                right: 10px !important;
                width: 38px !important;
                height: 38px !important;
                border-radius: 12px !important;
                color: var(--sf-primary, #2daa37) !important;
            }

            html body.storefront-shell .sf-desktop-actions {
                grid-area: actions !important;
                height: 62px !important;
                min-width: 0 !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: flex-end !important;
                gap: 8px !important;
                justify-self: end !important;
                align-self: center !important;
                overflow: visible !important;
            }

            html body.storefront-shell .sf-desktop-link,
            html body.storefront-shell .sf-desktop-link--button,
            html body.storefront-shell .sf-desktop-icon,
            html body.storefront-shell .sf-desktop-cart,
            html body.storefront-shell .sf-storefront-language .sf-language-switcher summary {
                height: 58px !important;
                min-height: 58px !important;
                border: 1px solid #e2e8f0 !important;
                border-radius: 14px !important;
                background: #ffffff !important;
                color: #0f172a !important;
                box-shadow: none !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                text-decoration: none !important;
            }

            html body.storefront-shell .sf-desktop-link,
            html body.storefront-shell .sf-desktop-link--button,
            html body.storefront-shell .sf-storefront-language .sf-language-switcher summary {
                width: 58px !important;
                min-width: 58px !important;
                padding: 0 !important;
            }

            html body.storefront-shell .sf-desktop-icon {
                width: 58px !important;
                min-width: 58px !important;
                padding: 0 !important;
                border-radius: 14px !important;
            }

            html body.storefront-shell .sf-desktop-link span,
            html body.storefront-shell .sf-storefront-language .sf-language-switcher summary small {
                display: none !important;
            }

            html body.storefront-shell .sf-storefront-language .sf-language-switcher summary strong {
                display: block !important;
                color: #0f172a !important;
                font-size: 13px !important;
                font-weight: 900 !important;
                line-height: 1 !important;
            }

            html body.storefront-shell .sf-desktop-link svg,
            html body.storefront-shell .sf-desktop-icon svg,
            html body.storefront-shell .sf-storefront-language .sf-language-switcher summary svg,
            html body.storefront-shell .sf-desktop-cart svg {
                width: 22px !important;
                height: 22px !important;
                flex: 0 0 auto !important;
            }

            html body.storefront-shell .sf-desktop-link:hover,
            html body.storefront-shell .sf-desktop-icon:hover,
            html body.storefront-shell .sf-desktop-cart:hover,
            html body.storefront-shell .sf-storefront-language .sf-language-switcher summary:hover {
                border-color: var(--sf-primary, #2daa37) !important;
                background: #f8fafc !important;
                color: var(--sf-primary, #2daa37) !important;
            }

            html body.storefront-shell .sf-desktop-cart {
                width: 118px !important;
                min-width: 118px !important;
                padding: 0 12px !important;
                gap: 10px !important;
            }

            html body.storefront-shell .sf-desktop-cart div {
                min-width: 0 !important;
                display: grid !important;
                gap: 2px !important;
                text-align: left !important;
            }

            html body.storefront-shell .sf-desktop-cart div span {
                display: block !important;
                color: #0f172a !important;
                font-size: 11px !important;
                line-height: 1 !important;
                font-weight: 900 !important;
            }

            html body.storefront-shell .sf-desktop-cart div strong {
                display: block !important;
                color: #0f172a !important;
                font-size: 12px !important;
                line-height: 1 !important;
                font-weight: 900 !important;
            }
        }

        @media (min-width: 901px) and (max-width: 1180px) {
            html body.storefront-shell .sf-desktop-header__top {
                grid-template-columns: minmax(180px, 220px) minmax(280px, 1fr) auto !important;
                gap: 14px !important;
            }

            html body.storefront-shell .sf-wordmark__text {
                font-size: 26px !important;
                max-width: 190px !important;
            }

            html body.storefront-shell .sf-desktop-search {
                max-width: 520px !important;
            }

            html body.storefront-shell .sf-desktop-actions {
                gap: 6px !important;
            }

            html body.storefront-shell .sf-desktop-link,
            html body.storefront-shell .sf-desktop-link--button,
            html body.storefront-shell .sf-desktop-icon,
            html body.storefront-shell .sf-storefront-language .sf-language-switcher summary {
                width: 50px !important;
                min-width: 50px !important;
            }

            html body.storefront-shell .sf-desktop-cart {
                width: 106px !important;
                min-width: 106px !important;
            }
        }
</style>
    <style id="storefront-desktop-content-final-guard">
        @media (min-width: 901px) {
            html body.storefront-shell.sf-storefront-inner-page .sf-global-desktop-shell {
                display: block !important;
                width: min(1440px, calc(100vw - 32px)) !important;
                max-width: none !important;
                margin: 0 auto !important;
                padding: 0 0 46px !important;
                background: #f8faf9 !important;
            }

            html body.storefront-shell.sf-storefront-inner-page :where(.sf-global-category-sidebar, .sf-global-sidebar-toggle) {
                display: none !important;
            }

            html body.storefront-shell.sf-storefront-inner-page .sf-global-desktop-shell > .sf-main {
                width: 100% !important;
                max-width: none !important;
                min-width: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            html body.storefront-shell.sf-storefront-inner-page > .sf-main {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                min-width: 0 !important;
                margin: 0 !important;
                padding: 24px clamp(16px, 1.8vw, 28px) 48px !important;
            }

            html body.storefront-shell.sf-storefront-inner-page:not(.sf-storefront-catalog-page):not(.sf-storefront-product-page):not(.sf-app-cart-body):not(.sf-app-checkout-body) > .sf-main > :where(section, div, main, form):not(.sf-app-download),
            html body.storefront-shell.sf-storefront-inner-page:not(.sf-storefront-catalog-page):not(.sf-storefront-product-page) :where(.sf-reference-inner, .sf-profile-screen, .sf-food-screen, .pwa-profile-app, .fm-container, .fm-account-container, .fm-wallet, .fm-support, .fm-orders, .fm-order, .fm-account-feature) {
                width: min(1440px, calc(100vw - 32px)) !important;
                max-width: none !important;
                min-width: 0 !important;
                margin-left: auto !important;
                margin-right: auto !important;
            }

            /* QuickMart-style desktop catalog/product: fluid full width instead
               of a centered narrow column. .sf-main already provides a
               consistent side gutter (line above) for every inner page, so
               these just need to stop imposing their own max-width cap.
               .fm-catalog-container / .fm-product-container are excluded —
               they carry the shared --sf-gutter/--sf-container-max system
               instead (see their own dedicated rules), which this block
               would otherwise override back to zero padding. */
            html body.storefront-shell.storefront-shell--v2.sf-storefront-inner-page.sf-storefront-catalog-page > .sf-main > :where(section, div, main, form):not(.sf-app-download):not(.fm-catalog-container),
            html body.storefront-shell.storefront-shell--v2.sf-storefront-inner-page.sf-storefront-product-page > .sf-main > :where(section, div, main, form):not(.sf-app-download):not(.fm-product-container) {
                width: 100% !important;
                max-width: none !important;
                min-width: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__layout {
                display: grid !important;
                width: min(1440px, calc(100vw - 32px)) !important;
                max-width: none !important;
                margin-left: auto !important;
                margin-right: auto !important;
                grid-template-columns: 210px minmax(0, 1fr) !important;
                gap: 14px !important;
            }

            html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__side {
                display: block !important;
                position: sticky !important;
                top: calc(var(--sf-header-height, 88px) + 14px) !important;
                align-self: start !important;
            }

            html body.storefront-shell.sf-storefront-inner-page .sf-reference-inner__feed {
                width: 100% !important;
                max-width: none !important;
                min-width: 0 !important;
            }
        }
    </style>
    @vite('resources/js/storefront.js')
    <script>
        window.HyperLocal = window.HyperLocal || {};
        window.HyperLocal.cartPayload = @json($storefrontCartPayload);
    </script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const drawer = document.getElementById('storefrontHeaderCartDrawer');
        if (!drawer) return;

        const desktopQuery = window.matchMedia('(min-width: 1024px)');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const closeButtons = drawer.querySelectorAll('[data-header-cart-close]');
        const triggers = document.querySelectorAll('[data-home-cart-trigger]');
        const itemsPanel = drawer.querySelector('[data-header-cart-items]');
        const emptyPanel = drawer.querySelector('[data-header-cart-empty]');
        const totalDisplay = drawer.querySelector('[data-header-cart-total]');
        const checkoutLink = drawer.querySelector('.sf-header-cart-drawer__foot a:not(.sf-header-cart-drawer__edit)');
        const currencySymbol = @json(\App\Support\StorefrontPresenter::currencySymbol());
        const decimalDigits = @json(\App\Support\StorefrontPresenter::decimalDigits());
        let closeTimer = null;

        function setTriggerState(open) {
            triggers.forEach((trigger) => trigger.setAttribute('aria-expanded', open ? 'true' : 'false'));
        }

        function money(value) {
            const amount = Number(value || 0);
            return `${currencySymbol}${amount.toFixed(Number(decimalDigits || 0))}`;
        }

        function escapeHtml(value) {
            return String(value || '').replace(/[&<>"']/g, (char) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
            })[char]);
        }

        function normalizePayload(detail) {
            return detail?.data || detail || window.HyperLocal?.cartPayload || {};
        }

        function updateBadges(payload) {
            const count = Number(payload.cart_count || 0);
            document.querySelectorAll('[data-storefront-cart-badge]').forEach((badge) => {
                badge.textContent = count;
                badge.hidden = count <= 0;
            });
            document.querySelectorAll('[data-storefront-cart-dot]').forEach((dot) => { dot.hidden = count <= 0; });
            const totalLabel = payload.cart_total_label || money(payload.cart_total || payload.summary?.payable_amount || 0);
            if (totalDisplay) totalDisplay.textContent = totalLabel;
            const desktopTotal = document.getElementById('desktopCartTotal');
            if (desktopTotal) desktopTotal.textContent = totalLabel;
            if (checkoutLink) checkoutLink.classList.toggle('is-disabled', count <= 0);
            updateBillBreakdown(payload.summary || {}, count);
        }

        function updateBillBreakdown(summary, count) {
            const bill = drawer.querySelector('[data-header-cart-bill]');
            const eta = drawer.querySelector('[data-header-cart-eta]');
            if (bill) bill.hidden = count <= 0;
            if (eta) eta.hidden = count <= 0;
            if (!bill) return;

            const setRow = (rowAttr, valueAttr, amount) => {
                const row = bill.querySelector(`[${rowAttr}]`);
                const value = bill.querySelector(`[${valueAttr}]`);
                if (value) value.textContent = money(amount);
                if (row) row.hidden = Number(amount || 0) <= 0;
            };

            const subtotalValue = bill.querySelector('[data-header-cart-bill-subtotal]');
            if (subtotalValue) subtotalValue.textContent = money(summary.subtotal || 0);
            setRow('data-header-cart-bill-delivery-row', 'data-header-cart-bill-delivery', summary.delivery_fee);
            setRow('data-header-cart-bill-platform-row', 'data-header-cart-bill-platform', summary.platform_fee);
            setRow('data-header-cart-bill-tax-row', 'data-header-cart-bill-tax', summary.tax_total);
        }

        function itemTemplate(item) {
            const product = item.product || {};
            const id = item.cart_item_id || item.id || product.id || '';
            const name = product.name || item.name || 'Item';
            const qty = Number(item.quantity || 0);
            const unit = Number(item.unit_price || 0);
            const line = Number(item.line_total || unit * qty);
            const image = product.image ? `<img src="${escapeHtml(product.image)}" alt="${escapeHtml(name)}" loading="lazy" width="56" height="56">` : escapeHtml(name.slice(0, 1).toUpperCase());
            return `
                <div class="sf-header-cart-drawer__item" data-header-cart-row data-cart-item-id="${escapeHtml(id)}">
                    <span>${image}</span>
                    <div>
                        <strong>${escapeHtml(name)}</strong>
                        <small>${qty} x ${money(unit)}</small>
                        <div class="sf-header-cart-drawer__stepper" data-header-cart-stepper>
                            <button type="button" data-header-cart-qty data-delta="-1" data-cart-item-id="${escapeHtml(id)}" data-quantity="${qty}" aria-label="Decrease quantity">-</button>
                            <output>${qty}</output>
                            <button type="button" data-header-cart-qty data-delta="1" data-cart-item-id="${escapeHtml(id)}" data-quantity="${qty}" aria-label="Increase quantity">+</button>
                        </div>
                    </div>
                    <b>${money(line)}</b>
                </div>`;
        }

        function renderCart(payload) {
            const items = Array.isArray(payload.cart?.items) ? payload.cart.items : [];
            if (itemsPanel) itemsPanel.innerHTML = items.map(itemTemplate).join('');
            if (emptyPanel) emptyPanel.hidden = items.length > 0;
            updateBadges(payload);
        }

        function openDrawer() {
            clearTimeout(closeTimer);
            renderCart(window.HyperLocal?.cartPayload || {});
            drawer.hidden = false;
            document.body.classList.add('sf-header-cart-open');
            setTriggerState(true);
            window.requestAnimationFrame(() => drawer.classList.add('is-open'));
        }

        function closeDrawer() {
            drawer.classList.remove('is-open');
            document.body.classList.remove('sf-header-cart-open');
            setTriggerState(false);
            closeTimer = window.setTimeout(() => { drawer.hidden = true; }, 240);
        }

        async function updateQuantity(button) {
            const id = button.dataset.cartItemId;
            const current = Number(button.dataset.quantity || 0);
            const next = Math.max(0, current + Number(button.dataset.delta || 0));
            if (!id || button.dataset.pending === 'true') return;
            button.dataset.pending = 'true';
            button.closest('[data-header-cart-stepper]')?.querySelectorAll('button').forEach((control) => control.disabled = true);
            try {
                const response = await fetch(`/cart/items/${encodeURIComponent(id)}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ quantity: next })
                });
                const data = await response.json();
                if (!response.ok || data.success === false) throw new Error(data.message || 'Cart update failed');
                const payload = normalizePayload(data);
                window.HyperLocal = window.HyperLocal || {};
                window.HyperLocal.cartPayload = payload;
                document.dispatchEvent(new CustomEvent('storefront:cart-updated', { detail: payload }));
            } catch (error) {
                window.showToast?.(error.message || 'Failed to update cart', 'error');
                renderCart(window.HyperLocal?.cartPayload || {});
            }
        }

        document.addEventListener('click', function(event) {
            const trigger = event.target.closest('[data-home-cart-trigger]');
            if (trigger && desktopQuery.matches) {
                event.preventDefault();
                openDrawer();
                return;
            }
            const qtyButton = event.target.closest('[data-header-cart-qty]');
            if (qtyButton && drawer.contains(qtyButton)) {
                event.preventDefault();
                updateQuantity(qtyButton);
            }
        });

        closeButtons.forEach((button) => button.addEventListener('click', closeDrawer));
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeDrawer(); });
        document.addEventListener('storefront:cart-updated', (event) => renderCart(normalizePayload(event.detail)));
        renderCart(window.HyperLocal?.cartPayload || {});
    });
    </script>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        'use strict';

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const storefrontRuntime = JSON.parse(document.body.getAttribute('data-storefront') || '{}');
        const sfT = (key, replacements = {}) => {
            let value = storefrontRuntime.translations?.[key] || key;
            Object.entries(replacements).forEach(([name, replacement]) => {
                value = value.replaceAll(`:${name}`, String(replacement));
                value = value.replaceAll(`{${name}}`, String(replacement));
            });
            return value;
        };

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
        // LOCATION MODAL
        // ==========================================
        const locationModal = document.getElementById('locationModal');
        const locationTrigger = document.getElementById('locationTrigger');
        const desktopLocationTrigger = document.getElementById('desktopLocationTrigger');
        const locationModalBackdrop = document.getElementById('locationModalBackdrop');
        const closeLocationModal = document.getElementById('closeLocationModal');
        const useCurrentLocationBtn = document.getElementById('useCurrentLocationBtn');
        const useCurrentLocationCard = document.getElementById('useCurrentLocationCard');
        const locationSearchInput = document.getElementById('locationSearchInput');
        const locationConfirmBtn = document.getElementById('locationConfirmBtn');
        const locationSuggestions = document.getElementById('locationSuggestions');
        const locationFeedback = document.getElementById('locationFeedback');
        const locationLatitude = document.getElementById('locationLatitude');
        const locationLongitude = document.getElementById('locationLongitude');
        const locationModalCurrentLabel = document.getElementById('locationModalCurrentLabel');
        const manualLocationRow = locationSearchInput?.closest('.lg-location-sheet__search-card');
        const currentLocationDisplay = document.getElementById('currentLocationDisplay');
        const desktopLocationDisplay = document.getElementById('desktopLocationDisplay');
        const googlePlacesEnabled = locationSearchInput?.dataset.googlePlacesEnabled === '1';
        let placesAutocompleteService = null;
        let placesDetailsService = null;
        let placesGeocoder = null;
        let locationSearchTimer = null;
        let activeLocationPrediction = null;
        const locationSuggestionPinIcon = '<i class="fa-solid fa-location-dot" aria-hidden="true"></i>';
        const openLocationMapPickerBtn = document.getElementById('openLocationMapPicker');
        const locationMapPicker = document.getElementById('locationMapPicker');
        const closeLocationMapPicker = document.getElementById('closeLocationMapPicker');
        const locationMapCanvas = document.getElementById('locationMapCanvas');
        const locationMapSearchInput = document.getElementById('locationMapSearchInput');
        const locationMapSuggestions = document.getElementById('locationMapSuggestions');
        const locationMapUseCurrent = document.getElementById('locationMapUseCurrent');
        const locationMapConfirm = document.getElementById('locationMapConfirm');
        const locationMapChange = document.getElementById('locationMapChange');
        const locationMapCity = document.getElementById('locationMapCity');
        const locationMapAddress = document.getElementById('locationMapAddress');
        let locationMap = null;
        let locationMapGeocoder = null;
        let locationMapSearchTimer = null;
        let locationMapResolving = false;
        let locationMapSelected = {
            address: @json($currentDeliveryLocation),
            city: @json(Str::before($currentDeliveryLocation, ',')),
            latitude: Number(locationLatitude?.value || '') || null,
            longitude: Number(locationLongitude?.value || '') || null
        };
        function setLocationFeedback(message, type = 'info') {
            if (!locationFeedback) return;
            locationFeedback.textContent = message || '';
            locationFeedback.classList.toggle('is-error', type === 'error');
        }

        function escapeHtml(value) {
            const div = document.createElement('div');
            div.textContent = value || '';
            return div.innerHTML;
        }

        function hideLocationSuggestions() {
            if (!locationSuggestions) return;
            locationSuggestions.innerHTML = '';
            locationSuggestions.style.display = 'none';
        }

        function ensureGooglePlaces() {
            if (!googlePlacesEnabled || !window.google?.maps?.places || !window.google?.maps?.Geocoder) return false;
            placesAutocompleteService ||= new google.maps.places.AutocompleteService();
            placesDetailsService ||= new google.maps.places.PlacesService(document.createElement('div'));
            placesGeocoder ||= new google.maps.Geocoder();
            return true;
        }

        async function saveLocation(locationName, latitude = '', longitude = '') {
            setLocationLabels(locationName, latitude, longitude);
            if (locationLatitude) locationLatitude.value = latitude || '';
            if (locationLongitude) locationLongitude.value = longitude || '';
            const response = await fetch('{{ route('storefront.location.update') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    location: locationName,
                    lat: latitude || null,
                    lng: longitude || null,
                    latitude: latitude || null,
                    longitude: longitude || null
                })
            });
            if (!response.ok) {
                throw new Error(sfT('locationSaveFailed'));
            }
        }

        function renderPlacePredictions(predictions) {
            if (!locationSuggestions) return;
            if (!predictions.length) {
                hideLocationSuggestions();
                setLocationFeedback(sfT('noAddressSuggestions'), 'error');
                return;
            }

            locationSuggestions.innerHTML = predictions.map((prediction, index) => {
                const mainText = prediction.structured_formatting?.main_text || prediction.description;
                const secondaryText = prediction.structured_formatting?.secondary_text || '';
                return `
                    <button type="button" class="lg-location-sheet__suggestion" data-place-index="${index}" role="option">
                        <span class="lg-location-sheet__suggestion-icon">${locationSuggestionPinIcon}</span>
                        <span>
                            <strong>${escapeHtml(mainText)}</strong>
                            <span>${escapeHtml(secondaryText || prediction.description)}</span>
                        </span>
                    </button>
                `;
            }).join('');
            locationSuggestions.style.display = 'block';
            locationSuggestions.querySelectorAll('[data-place-index]').forEach((button) => {
                button.addEventListener('click', () => selectPlacePrediction(predictions[Number(button.dataset.placeIndex)]));
            });
            setLocationFeedback(sfT('selectAddressSuggestion'));
        }

        function fetchPlacePredictions(query) {
            if (!ensureGooglePlaces()) {
                hideLocationSuggestions();
                if (googlePlacesEnabled) {
                    setLocationFeedback(sfT('loadingAddressSuggestions'));
                    setTimeout(() => {
                        if (locationSearchInput?.value.trim() === query && ensureGooglePlaces()) {
                            fetchPlacePredictions(query);
                        }
                    }, 450);
                } else {
                    setLocationFeedback(sfT('googleSuggestionsNotConfigured'), 'error');
                }
                return;
            }
            placesAutocompleteService.getPlacePredictions({
                input: query,
                types: ['geocode']
            }, (predictions, status) => {
                if (status !== google.maps.places.PlacesServiceStatus.OK || !predictions) {
                    renderPlacePredictions([]);
                    return;
                }
                renderPlacePredictions(predictions);
            });
        }

        function selectPlacePrediction(prediction) {
            if (!prediction || !ensureGooglePlaces()) return;
            activeLocationPrediction = prediction;
            setLocationFeedback(sfT('findingAddressDetails'));
            placesDetailsService.getDetails({
                placeId: prediction.place_id,
                fields: ['formatted_address', 'geometry', 'name']
            }, async (place, status) => {
                if (status !== google.maps.places.PlacesServiceStatus.OK || !place?.geometry?.location) {
                    setLocationFeedback(sfT('addressReadFailed'), 'error');
                    return;
                }
                const latitude = place.geometry.location.lat();
                const longitude = place.geometry.location.lng();
                const locationName = place.formatted_address || place.name || prediction.description;
                try {
                    await saveLocation(locationName, latitude, longitude);
                    hideLocationSuggestions();
                    closeLocationModalFn();
                    showToast(sfT('locationSetTo', { location: locationName }), 'success');
                    setTimeout(() => window.location.reload(), 700);
                } catch (error) {
                    setLocationFeedback(sfT('locationSaveFailed'), 'error');
                }
            });
        }

        function openLocationModal() {
            if (!locationModal) return;
            locationModal.removeAttribute('hidden');
            document.body.classList.add('sf-modal-open');
            document.body.classList.add('sf-location-modal-open');
            document.body.style.overflow = 'hidden';
        }

        function closeLocationModalFn() {
            if (!locationModal) return;
            locationModal.setAttribute('hidden', '');
            document.body.classList.remove('sf-location-modal-open');
            document.body.classList.remove('sf-modal-open');
            document.body.style.overflow = '';
            if (locationSuggestions) locationSuggestions.style.display = 'none';
            if (locationFeedback) locationFeedback.textContent = '';
        }

        function setLocationLabels(locationName, latitude = '', longitude = '') {
            if (currentLocationDisplay) {
                currentLocationDisplay.textContent = locationName;
            }
            if (desktopLocationDisplay) {
                desktopLocationDisplay.textContent = locationName;
            }
            if (locationModalCurrentLabel) {
                locationModalCurrentLabel.textContent = locationName;
            }
            if (locationSearchInput) {
                locationSearchInput.value = locationName;
            }
            document.dispatchEvent(new CustomEvent('storefront:location-updated', {
                detail: { location: locationName, latitude, longitude }
            }));
        }

        if (locationTrigger) {
            locationTrigger.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openLocationModal();
            });
        }

        if (desktopLocationTrigger) {
            desktopLocationTrigger.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openLocationModal();
            });
        }

        document.addEventListener('click', function(e) {
            const delegatedLocationTrigger = e.target.closest('[data-location-open]');
            if (!delegatedLocationTrigger) return;
            e.preventDefault();
            openLocationModal();
        });

        document.addEventListener('storefront:open-location-modal', openLocationModal);

        if (locationModalBackdrop) {
            locationModalBackdrop.addEventListener('click', closeLocationModalFn);
        }

        if (closeLocationModal) {
            closeLocationModal.addEventListener('click', closeLocationModalFn);
        }

        // Saved addresses
        document.querySelectorAll('[data-location-saved-address]').forEach((button) => {
            button.addEventListener('click', async function() {
                const address = JSON.parse(this.dataset.locationSavedAddress || '{}');
                const label = address.address || address.label || '';
                document.querySelectorAll('[data-location-saved-address]').forEach((item) => {
                    item.classList.toggle('is-selected', item === this);
                });
                if (locationSearchInput) locationSearchInput.value = label;
                if (locationModalCurrentLabel) locationModalCurrentLabel.textContent = label || @json($currentDeliveryLocation);
                if (locationLatitude) locationLatitude.value = address.latitude ?? '';
                if (locationLongitude) locationLongitude.value = address.longitude ?? '';
                setLocationFeedback(sfT('savedAddressSelected'));
                if (!label) return;

                try {
                    await saveLocation(label, address.latitude ?? '', address.longitude ?? '');
                    closeLocationModalFn();
                    showToast(sfT('locationSetTo', { location: label }), 'success');
                    setTimeout(() => window.location.reload(), 500);
                } catch (error) {
                    setLocationFeedback(sfT('savedAddressSaveFailed'), 'error');
                }
            });
        });

        const detectCurrentLocation = function() {
                if (navigator.geolocation) {
                    navigator.geolocation.getCurrentPosition(
                        async (pos) => {
                            const latitude = pos.coords.latitude;
                            const longitude = pos.coords.longitude;
                            try {
                                let locationName = sfT('currentLocation');
                                if (ensureGooglePlaces() && placesGeocoder) {
                                    const geocodeResult = await new Promise((resolve) => {
                                        placesGeocoder.geocode({ location: { lat: latitude, lng: longitude } }, (results, status) => {
                                            resolve(status === google.maps.GeocoderStatus.OK && results?.[0] ? results[0] : null);
                                        });
                                    });
                                    locationName = geocodeResult?.formatted_address || locationName;
                                }
                                await saveLocation(locationName, latitude, longitude);
                                hideLocationSuggestions();
                                closeLocationModalFn();
                                showToast(sfT('locationSetTo', { location: locationName }), 'success');
                                setTimeout(() => window.location.reload(), 700);
                            } catch (err) {
                                showToast(sfT('locationSaveFailed'), 'error');
                            }
                        },
                        () => {
                            showToast(sfT('locationGetFailed'), 'warning');
                        }
                    );
                } else {
                    showToast(sfT('geolocationNotSupported'), 'warning');
                }
        };

        function parseLocationCoordinate(value) {
            const number = Number(value);
            return Number.isFinite(number) ? number : null;
        }

        function extractLocationCity(result, fallback = '') {
            const components = result?.address_components || [];
            const preferred = ['locality', 'postal_town', 'administrative_area_level_2', 'administrative_area_level_1'];
            for (const type of preferred) {
                const match = components.find((component) => component.types?.includes(type));
                if (match?.long_name) return match.long_name;
            }
            return (fallback || result?.formatted_address || '').split(',')[0]?.trim() || 'Selected location';
        }

        function getLocationPickerCenter() {
            const latitude = parseLocationCoordinate(locationLatitude?.value);
            const longitude = parseLocationCoordinate(locationLongitude?.value);
            if (latitude === null || longitude === null) return null;
            return { lat: latitude, lng: longitude };
        }

        function ensureLocationMap() {
            if (!locationMapPicker || !locationMapCanvas) return false;
            if (!window.google?.maps?.Map || !window.google?.maps?.Geocoder) {
                locationMapCanvas.innerHTML = '<div class="lg-map-picker__map-fallback">Map is unavailable because Google Maps is not configured for this storefront.</div>';
                return false;
            }
            const center = getLocationPickerCenter();
            if (!center) {
                locationMapCanvas.innerHTML = '<div class="lg-map-picker__map-fallback">Search a location or use GPS to choose an address.</div>';
                return false;
            }
            if (!locationMap) {
                locationMapGeocoder = new google.maps.Geocoder();
                locationMap = new google.maps.Map(locationMapCanvas, {
                    center,
                    zoom: 16,
                    disableDefaultUI: true,
                    clickableIcons: true,
                    gestureHandling: 'greedy',
                    mapTypeControl: false,
                    streetViewControl: false,
                    fullscreenControl: false
                });
                locationMap.addListener('idle', () => {
                    const center = locationMap.getCenter();
                    if (!center) return;
                    updateLocationMapSelection(center.lat(), center.lng(), '', true);
                });
            } else {
                locationMap.setCenter(center);
            }
            google.maps.event.trigger(locationMap, 'resize');
            return true;
        }

        function setLocationMapBusy(isBusy) {
            locationMapResolving = isBusy;
            if (locationMapConfirm) {
                locationMapConfirm.disabled = isBusy;
                locationMapConfirm.textContent = isBusy ? 'Resolving...' : 'Confirm Location';
            }
        }

        function updateLocationMapSummary(city, address) {
            if (locationMapCity) locationMapCity.textContent = city || 'Selected location';
            if (locationMapAddress) locationMapAddress.textContent = address || 'Search or move the map to choose delivery address';
        }

        function hideLocationMapSuggestions() {
            if (!locationMapSuggestions) return;
            locationMapSuggestions.innerHTML = '';
            locationMapSuggestions.style.display = 'none';
        }

        async function updateLocationMapSelection(latitude, longitude, address = '', reverseLookup = false) {
            locationMapSelected.latitude = latitude;
            locationMapSelected.longitude = longitude;
            if (address) {
                locationMapSelected.address = address;
                locationMapSelected.city = address.split(',')[0]?.trim() || 'Selected location';
                updateLocationMapSummary(locationMapSelected.city, address);
                return;
            }
            if (!reverseLookup || !locationMapGeocoder) return;
            const geocodeResult = await new Promise((resolve) => {
                locationMapGeocoder.geocode({ location: { lat: latitude, lng: longitude } }, (results, status) => {
                    resolve(status === google.maps.GeocoderStatus.OK && results?.[0] ? results[0] : null);
                });
            });
            const resolvedAddress = geocodeResult?.formatted_address || locationMapSelected.address || @json($currentDeliveryLocation);
            const city = extractLocationCity(geocodeResult, resolvedAddress);
            locationMapSelected.address = resolvedAddress;
            locationMapSelected.city = city;
            updateLocationMapSummary(city, resolvedAddress);
        }

        function renderLocationMapPredictions(predictions) {
            if (!locationMapSuggestions) return;
            if (!predictions.length) {
                hideLocationMapSuggestions();
                return;
            }
            locationMapSuggestions.innerHTML = predictions.map((prediction, index) => {
                const mainText = prediction.structured_formatting?.main_text || prediction.description;
                const secondaryText = prediction.structured_formatting?.secondary_text || prediction.description;
                return `
                    <button type="button" class="lg-map-picker__suggestion" data-map-place-index="${index}" role="option">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                        <span><strong>${escapeHtml(mainText)}</strong><span>${escapeHtml(secondaryText)}</span></span>
                    </button>
                `;
            }).join('');
            locationMapSuggestions.style.display = 'block';
            locationMapSuggestions.querySelectorAll('[data-map-place-index]').forEach((button) => {
                button.addEventListener('click', () => selectLocationMapPrediction(predictions[Number(button.dataset.mapPlaceIndex)]));
            });
        }

        function fetchLocationMapPredictions(query) {
            if (!ensureGooglePlaces()) {
                hideLocationMapSuggestions();
                return;
            }
            placesAutocompleteService.getPlacePredictions({ input: query, types: ['geocode'] }, (predictions, status) => {
                if (status !== google.maps.places.PlacesServiceStatus.OK || !predictions) {
                    renderLocationMapPredictions([]);
                    return;
                }
                renderLocationMapPredictions(predictions);
            });
        }

        function selectLocationMapPrediction(prediction) {
            if (!prediction || !ensureGooglePlaces()) return;
            placesDetailsService.getDetails({
                placeId: prediction.place_id,
                fields: ['formatted_address', 'geometry', 'name', 'address_components']
            }, async (place, status) => {
                if (status !== google.maps.places.PlacesServiceStatus.OK || !place?.geometry?.location) return;
                const latitude = place.geometry.location.lat();
                const longitude = place.geometry.location.lng();
                const address = place.formatted_address || place.name || prediction.description;
                const city = extractLocationCity(place, address);
                locationMapSelected = { address, city, latitude, longitude };
                updateLocationMapSummary(city, address);
                if (locationMapSearchInput) locationMapSearchInput.value = address;
                hideLocationMapSuggestions();
                locationMapSearchInput?.blur();
                if (locationMap) locationMap.panTo({ lat: latitude, lng: longitude });
            });
        }

        function openLocationMapPicker() {
            if (!locationMapPicker) return;
            if (locationModal) locationModal.setAttribute('hidden', '');
            locationMapPicker.removeAttribute('hidden');
            document.body.classList.add('sf-modal-open');
            document.body.classList.add('sf-location-modal-open');
            document.body.style.overflow = 'hidden';
            updateLocationMapSummary(locationMapSelected.city, locationMapSelected.address);
            setTimeout(() => {
                if (ensureLocationMap()) {
                    const center = getLocationPickerCenter();
                    if (center) updateLocationMapSelection(center.lat, center.lng, locationMapSelected.address, !locationMapSelected.address);
                }
                locationMapSearchInput?.focus();
            }, 80);
        }

        function closeLocationMapPickerFn(returnToSheet = true) {
            if (returnToSheet instanceof Event) returnToSheet = true;
            if (!locationMapPicker) return;
            locationMapPicker.setAttribute('hidden', '');
            hideLocationMapSuggestions();
            if (returnToSheet) {
                openLocationModal();
                return;
            }
            document.body.classList.remove('sf-location-modal-open');
            document.body.classList.remove('sf-modal-open');
            document.body.style.overflow = '';
        }

        if (openLocationMapPickerBtn) {
            openLocationMapPickerBtn.addEventListener('click', openLocationMapPicker);
        }
        if (closeLocationMapPicker) {
            closeLocationMapPicker.addEventListener('click', closeLocationMapPickerFn);
        }
        if (locationMapChange) {
            locationMapChange.addEventListener('click', () => locationMapSearchInput?.focus());
        }
        if (locationMapSearchInput) {
            locationMapSearchInput.addEventListener('input', () => {
                clearTimeout(locationMapSearchTimer);
                const query = locationMapSearchInput.value.trim();
                if (query.length < 2) {
                    hideLocationMapSuggestions();
                    return;
                }
                locationMapSearchTimer = setTimeout(() => fetchLocationMapPredictions(query), 260);
            });
        }
        if (locationMapUseCurrent) {
            locationMapUseCurrent.addEventListener('click', () => {
                if (!navigator.geolocation || locationMapResolving) return;
                locationMapUseCurrent.disabled = true;
                navigator.geolocation.getCurrentPosition(async (pos) => {
                    const latitude = pos.coords.latitude;
                    const longitude = pos.coords.longitude;
                    if (locationMap) locationMap.panTo({ lat: latitude, lng: longitude });
                    await updateLocationMapSelection(latitude, longitude, '', true);
                    locationMapUseCurrent.disabled = false;
                }, () => {
                    locationMapUseCurrent.disabled = false;
                    showToast(sfT('locationGetFailed'), 'warning');
                });
            });
        }
        if (locationMapConfirm) {
            locationMapConfirm.addEventListener('click', async () => {
                if (locationMapResolving) return;
                const latitude = locationMapSelected.latitude;
                const longitude = locationMapSelected.longitude;
                if (latitude === null || longitude === null) {
                    showToast(sfT('typeTwoCharacters'), 'warning');
                    return;
                }
                try {
                    setLocationMapBusy(true);
                    if (!locationMapSelected.address) {
                        await updateLocationMapSelection(latitude, longitude, '', true);
                    }
                    const address = locationMapSelected.address || @json($currentDeliveryLocation);
                    await saveLocation(address, latitude, longitude);
                    closeLocationMapPickerFn(false);
                    showToast(sfT('locationSetTo', { location: address }), 'success');
                    setTimeout(() => window.location.reload(), 700);
                } catch (error) {
                    showToast(sfT('locationSaveFailed'), 'error');
                } finally {
                    setLocationMapBusy(false);
                }
            });
        }
        // Use Current Location
        if (useCurrentLocationBtn) {
            useCurrentLocationBtn.addEventListener('click', detectCurrentLocation);
        }

        if (useCurrentLocationCard) {
            useCurrentLocationCard.addEventListener('click', detectCurrentLocation);
        }

        if (manualLocationRow && locationSearchInput) {
            manualLocationRow.addEventListener('click', (event) => {
                if (event.target.closest('button')) return;
                locationSearchInput.focus();
            });
        }

        // Location Search
        if (locationSearchInput) {
            const performSearch = async () => {
                const query = locationSearchInput.value.trim();
                const latitude = locationLatitude?.value || '';
                const longitude = locationLongitude?.value || '';
                if (query.length < 2 && (!latitude || !longitude)) {
                    hideLocationSuggestions();
                    setLocationFeedback(sfT('typeTwoCharacters'));
                    return;
                }

                try {
                    let locationName = query;
                    let resolvedLatitude = latitude;
                    let resolvedLongitude = longitude;

                    if (ensureGooglePlaces() && placesGeocoder && query) {
                        const geocodeResult = await new Promise((resolve) => {
                            placesGeocoder.geocode({ address: query }, (results, status) => {
                                resolve(status === google.maps.GeocoderStatus.OK && results?.[0] ? results[0] : null);
                            });
                        });
                        if (geocodeResult?.geometry?.location) {
                            locationName = geocodeResult.formatted_address || query;
                            resolvedLatitude = geocodeResult.geometry.location.lat();
                            resolvedLongitude = geocodeResult.geometry.location.lng();
                        }
                    }

                    await saveLocation(locationName, resolvedLatitude, resolvedLongitude);
                    hideLocationSuggestions();
                    closeLocationModalFn();
                    showToast(sfT('locationSetTo', { location: locationName }), 'success');
                    setTimeout(() => window.location.reload(), 700);
                } catch (err) {
                    showToast(sfT('locationSearchFailed'), 'error');
                }
            };

            if (locationConfirmBtn) locationConfirmBtn.addEventListener('click', performSearch);
            locationSearchInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') performSearch();
            });
            locationSearchInput.addEventListener('input', () => {
                activeLocationPrediction = null;
                clearTimeout(locationSearchTimer);
                const query = locationSearchInput.value.trim();
                if (query.length < 2) {
                    hideLocationSuggestions();
                    setLocationFeedback('');
                    return;
                }
                locationSearchTimer = setTimeout(() => fetchPlacePredictions(query), 260);
            });
        }

        // ==========================================
        // CATEGORY MODAL
        // ==========================================
        const categoryModal = document.getElementById('categoryModal');
        const categoryModalTrigger = document.getElementById('categoryModalTrigger');
        const categoryModalBackdrop = document.getElementById('categoryModalBackdrop');
        const categoryModalClose = document.getElementById('categoryModalClose');

        function openCategoryModal() {
            if (!categoryModal) return;
            categoryModal.removeAttribute('hidden');
            document.body.classList.add('sf-modal-open');
            document.body.classList.add('sf-category-modal-open');
            document.body.style.overflow = 'hidden';
            document.querySelectorAll('[data-category-modal-open], #categoryModalTrigger').forEach((trigger) => trigger.setAttribute('aria-expanded', 'true'));
        }

        function closeCategoryModalFn() {
            if (!categoryModal) return;
            categoryModal.setAttribute('hidden', '');
            document.body.classList.remove('sf-category-modal-open');
            document.body.classList.remove('sf-modal-open');
            document.body.style.overflow = '';
            document.querySelectorAll('[data-category-modal-open], #categoryModalTrigger').forEach((trigger) => trigger.setAttribute('aria-expanded', 'false'));
        }

        if (categoryModalTrigger) categoryModalTrigger.addEventListener('click', openCategoryModal);
        document.addEventListener('click', function(e) {
            const delegatedCategoryTrigger = e.target.closest('[data-category-modal-open]');
            if (!delegatedCategoryTrigger) return;
            e.preventDefault();
            openCategoryModal();
        });
        if (categoryModalBackdrop) categoryModalBackdrop.addEventListener('click', closeCategoryModalFn);
        if (categoryModalClose) categoryModalClose.addEventListener('click', closeCategoryModalFn);
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') closeCategoryModalFn();
        });

        // ==========================================
        // BOTTOM NAV VISIBILITY (Mobile only)
        // ==========================================
        const bottomNav = document.querySelector('.sf-bottom-nav');
        let lastScrollY = window.scrollY;
        let scrollTicking = false;

        function updateBottomNavVisibility() {
            if (!bottomNav) return;
            if (document.body.classList.contains('sf-modal-open') || document.body.classList.contains('sf-category-modal-open')) {
                scrollTicking = false;
                return;
            }

            const currentY = Math.max(0, window.scrollY);
            const scrollingDown = currentY > lastScrollY + 10;
            const scrollingUp = currentY < lastScrollY - 10;

            if (currentY < 100 || scrollingUp) {
                bottomNav.classList.remove('is-hidden');
            } else if (scrollingDown && window.innerWidth < 768) {
                bottomNav.classList.add('is-hidden');
            }

            lastScrollY = currentY;
            scrollTicking = false;
        }

        window.addEventListener('scroll', () => {
            if (!scrollTicking) {
                window.requestAnimationFrame(updateBottomNavVisibility);
                scrollTicking = true;
            }
        }, { passive: true });

        // ==========================================
        // SEARCH
        // ==========================================
        document.querySelectorAll('[data-storefront-search-input]').forEach((searchInput) => {
            const searchForm = searchInput.closest('form');
            const searchShell = searchInput.closest('.fm-search')
                || searchInput.closest('[data-storefront-live-search]')
                || searchForm;
            const suggestionsPanel = searchShell?.querySelector('[data-storefront-search-suggestions]')
                || document.getElementById('storefrontSearchSuggestions');
            let searchTimer = null;
            let searchAbort = null;

            const money = (value) => {
                const amount = Number(value || 0);
                return '{{ \App\Support\StorefrontPresenter::currencySymbol() }}' + amount.toFixed({{ \App\Support\StorefrontPresenter::decimalDigits() }});
            };

            const escapeHtml = (value) => String(value || '').replace(/[&<>"']/g, (char) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            })[char]);

            const hideSearchSuggestions = () => {
                if (!suggestionsPanel) return;
                suggestionsPanel.hidden = true;
                suggestionsPanel.innerHTML = '';
            };

            const renderSearchSuggestions = (products, stores) => {
                if (!suggestionsPanel) return;
                const items = [...products.slice(0, 8), ...stores.slice(0, 4)];
                if (!items.length) {
                    hideSearchSuggestions();
                    return;
                }

                suggestionsPanel.innerHTML = items.map((item) => {
                    const initial = escapeHtml((item.name || '?').slice(0, 1).toUpperCase());
                    const image = item.image
                        ? `<img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.name)}" loading="lazy">`
                        : `<span class="fm-search-suggestion__image">${initial}</span>`;
                    const isProduct = item.type === 'product';
                    const price = isProduct ? `<span>${money(item.price)}</span>` : '';
                    const compare = isProduct && Number(item.compare_price || 0) > Number(item.price || 0)
                        ? `<del>${money(item.compare_price)}</del>`
                        : '';
                    const offer = item.offer_label
                        ? `<span class="fm-search-suggestion__offer">${escapeHtml(item.offer_label)}</span>`
                        : '';
                    const rating = !isProduct && Number(item.rating || 0) > 0
                        ? `<span>${Number(item.rating).toFixed(1)} rating</span>`
                        : '';

                    return `
                        <a class="fm-search-suggestion" href="${escapeHtml(item.url || '#')}">
                            ${image}
                            <span>
                                <strong>${escapeHtml(item.name)}</strong>
                                <small>${escapeHtml(item.subtitle || (isProduct ? 'Product' : 'Store'))}</small>
                                <span class="fm-search-suggestion__meta">${price}${compare}${offer}${rating}</span>
                            </span>
                        </a>
                    `;
                }).join('');
                suggestionsPanel.hidden = false;
            };

            const fetchSearchSuggestions = () => {
                const query = searchInput.value.trim();
                if (query.length < 2 || !searchForm) {
                    hideSearchSuggestions();
                    return;
                }

                if (searchAbort) searchAbort.abort();
                searchAbort = new AbortController();
                const url = new URL(searchForm.action, window.location.origin);
                new FormData(searchForm).forEach((value, key) => {
                    if (key !== 'q') url.searchParams.set(key, value);
                });
                url.searchParams.set('q', query);
                url.searchParams.set('live', '1');

                fetch(url.toString(), {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: searchAbort.signal,
                    credentials: 'same-origin',
                })
                    .then((response) => response.ok ? response.json() : Promise.reject())
                    .then((payload) => renderSearchSuggestions(payload.products || [], payload.stores || []))
                    .catch((error) => {
                        if (error?.name !== 'AbortError') hideSearchSuggestions();
                    });
            };

            searchInput.addEventListener('input', () => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(fetchSearchSuggestions, 220);
            });

            searchInput.addEventListener('focus', fetchSearchSuggestions);

            searchInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    const form = searchInput.closest('form');
                    if (form) form.submit();
                }
                if (e.key === 'Escape') {
                    hideSearchSuggestions();
                }
            });

            document.addEventListener('click', (event) => {
                if (!event.target.closest('[data-storefront-live-search], .fm-search')) {
                    hideSearchSuggestions();
                }
            });
        });
        // ==========================================
        // SERVICE WORKER + WEB/PWA PUSH REGISTRATION
        // ==========================================
        const storefrontPushRuntime = {
            firebaseConfigUrl: @json(route('storefront.pwa.firebase-config')),
            tokenUrl: @json(route('storefront.pwa.fcm-token.store')),
            authenticated: @json(auth()->check()),
            csrfToken,
        };

        function storefrontNotificationUrl(data = {}) {
            const target = data.deep_link || data.click_action || data.url || data.link || '/';
            try {
                return new URL(target, window.location.origin).href;
            } catch (error) {
                return window.location.origin + '/';
            }
        }

        function showStorefrontForegroundNotification(payload = {}) {
            if (!('Notification' in window) || Notification.permission !== 'granted') {
                return;
            }

            const data = payload.data || {};
            const notification = payload.notification || {};
            const title = notification.title || data.notification_title || data.title || '{{ addslashes($documentAppName) }}';
            const notice = new Notification(title, {
                body: notification.body || data.notification_body || data.body || '',
                icon: data.icon || '/pwa-icon-512.png',
                image: notification.image || data.image_url || data.image || undefined,
                data: {
                    ...data,
                    url: storefrontNotificationUrl(data),
                },
            });

            notice.onclick = function () {
                window.focus();
                window.location.href = notice.data?.url || '/';
                notice.close();
            };
        }

        async function registerStorefrontPush(registration) {
            if (!storefrontPushRuntime.authenticated || !('Notification' in window) || !window.isSecureContext) {
                return;
            }

            const permission = Notification.permission === 'default'
                ? await Notification.requestPermission()
                : Notification.permission;

            if (permission !== 'granted') {
                return;
            }

            const configResponse = await fetch(storefrontPushRuntime.firebaseConfigUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!configResponse.ok) {
                return;
            }

            const configPayload = await configResponse.json();
            if (!configPayload.enabled || !configPayload.firebaseConfig) {
                return;
            }

            const [firebaseApp, firebaseMessaging] = await Promise.all([
                import('https://www.gstatic.com/firebasejs/10.12.5/firebase-app.js'),
                import('https://www.gstatic.com/firebasejs/10.12.5/firebase-messaging.js'),
            ]);

            if (typeof firebaseMessaging.isSupported === 'function' && !(await firebaseMessaging.isSupported())) {
                return;
            }

            const app = firebaseApp.getApps().length
                ? firebaseApp.getApps()[0]
                : firebaseApp.initializeApp(configPayload.firebaseConfig);
            const messaging = firebaseMessaging.getMessaging(app);
            const tokenOptions = { serviceWorkerRegistration: registration };
            if (configPayload.vapidKey) {
                tokenOptions.vapidKey = configPayload.vapidKey;
            }

            const token = await firebaseMessaging.getToken(messaging, tokenOptions);
            if (!token) {
                return;
            }

            const storedToken = localStorage.getItem('storefront:fcm-token');
            if (storedToken !== token) {
                const tokenResponse = await fetch(storefrontPushRuntime.tokenUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': storefrontPushRuntime.csrfToken,
                    },
                    body: JSON.stringify({
                        fcm_token: token,
                        target_app: 'customer',
                    }),
                });

                if (tokenResponse.ok) {
                    localStorage.setItem('storefront:fcm-token', token);
                }
            }

            firebaseMessaging.onMessage(messaging, showStorefrontForegroundNotification);
        }

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/service-worker.js', { scope: '/', updateViaCache: 'none' })
                    .then((registration) => registerStorefrontPush(registration).catch(() => {}))
                    .catch(() => {});
            });
        }

        // ==========================================
        // PWA INSTALL PROMPT
        // ==========================================
        let deferredPrompt;
        const pwaInstallPromptSeenKey = 'freshmart:pwa-install-prompt-seen';

        window.addEventListener('beforeinstallprompt', (e) => {
            if (localStorage.getItem(pwaInstallPromptSeenKey) === '1' || window.innerWidth >= 768) return;
            if (document.getElementById('storefrontPwaInstallBanner')) return;
            e.preventDefault();
            deferredPrompt = e;

            const banner = document.createElement('div');
            banner.id = 'storefrontPwaInstallBanner';
            banner.style.cssText = `
                position: fixed;
                bottom: calc(76px + env(safe-area-inset-bottom, 0px));
                left: 16px;
                right: 16px;
                background: #ffffff;
                border-radius: 12px;
                padding: 16px;
                box-shadow: 0 8px 30px rgba(0,0,0,0.15);
                z-index: 999;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                max-width: 448px;
                margin: 0 auto;
                animation: slideUp 0.4s ease;
            `;
            banner.innerHTML = `
                <div style="display:flex;align-items:center;gap:10px;">
                    <div style="width:40px;height:40px;border-radius:10px;background:{{ $storefrontThemeColor }};display:flex;align-items:center;justify-content:center;color:white;font-weight:800;font-size:18px;">ðŸ›’</div>
                    <div>
                        <strong style="font-size:14px;color:#1a1a2e;">Install {{ $brandName }}</strong>
                        <p style="font-size:12px;color:#6b7280;margin:0;">Get faster access from your home screen</p>
                    </div>
                </div>
                <div style="display:flex;gap:8px;flex-shrink:0;">
                    <button id="pwaInstallLater" style="border:none;background:transparent;color:#6b7280;font-weight:500;font-size:13px;padding:6px 12px;cursor:pointer;">Later</button>
                    <button id="pwaInstallNow" style="border:none;background:{{ $storefrontThemeColor }};color:white;font-weight:600;font-size:13px;padding:8px 16px;border-radius:8px;cursor:pointer;">Install</button>
                </div>
            `;
            document.body.appendChild(banner);

            document.getElementById('pwaInstallNow')?.addEventListener('click', async () => {
                if (deferredPrompt) {
                    deferredPrompt.prompt();
                    await deferredPrompt.userChoice.catch(() => null);
                    deferredPrompt = null;
                }
                banner.remove();
                localStorage.setItem(pwaInstallPromptSeenKey, '1');
            });

            document.getElementById('pwaInstallLater')?.addEventListener('click', () => {
                banner.remove();
                localStorage.setItem(pwaInstallPromptSeenKey, '1');
            });
        });

        window.addEventListener('appinstalled', () => {
            showToast(sfT('installedSuccessfully'), 'success');
            localStorage.setItem(pwaInstallPromptSeenKey, '1');
        });
        
    });
    </script>
</body>
</html>
