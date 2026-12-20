{{-- resources/views/layouts/restaurant.blade.php --}}
<!DOCTYPE html>
<html lang="{{ current_language() }}" dir="{{ is_rtl() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $currencySymbol = App\Models\AppSetting::sanitizedCurrencySymbol();
        $currencyDecimals = App\Models\AppSetting::currencyDecimals();
        $appFavicon = App\Models\AppSetting::getValue('app_favicon');
        $brandingUrl = function (?string $path) {
            if (!$path) {
                return asset('favicon.ico');
            }

            return str_starts_with($path, 'branding/')
                ? route('media.branding', ['file' => basename($path)])
                : \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        };
        $pusherCluster = config('broadcasting.connections.pusher.options.cluster', 'mt1');
        $savedPusherHost = App\Models\AppSetting::getValue('pusher_host', '');
        $frontendPusherHost = $savedPusherHost
            ? preg_replace('/^api-/', 'ws-', $savedPusherHost)
            : 'ws-' . ($pusherCluster ?: 'mt1') . '.pusher.com';
        $pusherRuntimeConfig = [
            'enabled' => config('broadcasting.default') === 'pusher',
            'key' => config('broadcasting.connections.pusher.key'),
            'cluster' => $pusherCluster,
            'host' => $frontendPusherHost,
            'port' => (int) config('broadcasting.connections.pusher.options.port', 443),
            'scheme' => config('broadcasting.connections.pusher.options.scheme', 'https'),
        ];
    @endphp
    <meta name="restaurant-id" content="{{ auth()->user()->activeRestaurant()?->id ?? '' }}">
    <title>@yield('title', 'Store Dashboard') - {{ $appName ?? config('app.name') }}</title>
    <link rel="icon" href="{{ $appFavicon ? $brandingUrl($appFavicon) : asset('favicon.ico') }}">
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Vite-built app assets -->
        <script>
            window.currencySymbol = @json($currencySymbol);
            window.currencyDecimals = @json($currencyDecimals);
            window.AppBroadcastConfig = @json($pusherRuntimeConfig);
            window.formatCurrency = function(value) {
                const decimals = Number.isFinite(Number(window.currencyDecimals))
                    ? Number(window.currencyDecimals)
                    : 2;
                const amount = Number.parseFloat(value);
                const safeAmount = Number.isFinite(amount) ? amount : 0;

                return `${window.currencySymbol || '₹'}${safeAmount.toFixed(decimals)}`;
            };
            window.cleanCurrencyPlaceholders = function(root = document.body) {
                const symbol = window.currencySymbol || '₹';
                const placeholder = '{' + '{ $currencySymbol }}';
                const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
                let node;

                while ((node = walker.nextNode())) {
                    if (node.nodeValue && node.nodeValue.includes(placeholder)) {
                        node.nodeValue = node.nodeValue.replaceAll(placeholder, symbol);
                    }
                }
            };

            document.addEventListener('DOMContentLoaded', function() {
                window.cleanCurrencyPlaceholders();

                const observer = new MutationObserver(function(mutations) {
                    mutations.forEach(function(mutation) {
                        mutation.addedNodes.forEach(function(node) {
                            const placeholder = '{' + '{ $currencySymbol }}';
                            if (node.nodeType === Node.TEXT_NODE && node.nodeValue.includes(placeholder)) {
                                node.nodeValue = node.nodeValue.replaceAll(placeholder, window.currencySymbol || '₹');
                            } else if (node.nodeType === Node.ELEMENT_NODE) {
                                window.cleanCurrencyPlaceholders(node);
                            }
                        });
                    });
                });

                observer.observe(document.body, { childList: true, subtree: true });
            });
        </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --ui-scale: 0.9;
            --viewport-height: calc(100vh / var(--ui-scale, 1));
            --primary: {{ $primaryColor ?? '#8B5CF6' }};
            --primary-light: {{ $primaryLight ?? '#F5F3FF' }};
            --primary-dark: {{ $primaryDark ?? '#7C3AED' }};
            --primary-subtle: color-mix(in srgb, var(--primary) 10%, transparent);
            --primary-glow: color-mix(in srgb, var(--primary) 26%, transparent);
            --secondary: {{ $secondaryColor ?? '#0F172A' }};
            --success: #10B981;
            --success-light: #ECFDF5;
            --warning: #F59E0B;
            --warning-light: #FFFBEB;
            --danger: #F43F5E;
            --danger-light: #FFF1F2;
            --info: #0EA5E9;
            --info-light: #F0F9FF;
            --purple: #8B5CF6;
            --purple-light: #F5F3FF;
            --dark: #0F172A;
            --light: #F8FAFC;
            --gray: #64748B;
            --gray-light: #94A3B8;
            --border: #E2E8F0;
            --border-light: rgba(226, 232, 240, 0.85);
            --sidebar-width: 272px;
            --topbar-height: 68px;
            /* Bento radii — bigger, softer than a typical enterprise admin */
            --radius-xs: 10px;
            --radius-sm: 14px;
            --radius-md: 18px;
            --radius-lg: 24px;
            --radius-xl: 30px;
            --radius-full: 9999px;
            --shadow-xs: 0 1px 2px 0 rgba(30, 20, 55, 0.05);
            --shadow-sm: 0 2px 8px rgba(30, 20, 55, 0.06), 0 1px 2px -1px rgba(50, 35, 90, 0.05);
            --shadow-card: 0 2px 8px rgba(30, 20, 55, 0.06), 0 14px 30px -14px rgba(50, 35, 90, 0.18);
            --shadow-float: 0 8px 18px rgba(30, 20, 55, 0.08), 0 26px 52px -18px color-mix(in srgb, var(--primary) 30%, rgba(50, 35, 90, .2));
            --shadow-dropdown: 0 10px 24px rgba(30, 20, 55, 0.10), 0 34px 66px -22px rgba(50, 35, 90, 0.28);
            --font-sans: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            /* Frosted-glass surface tokens (Material 3 bento look) */
            --glass-blur: blur(18px) saturate(150%);
            --glass-bg-light: rgba(255, 255, 255, 0.72);
            --glass-border-light: rgba(255, 255, 255, 0.75);
            --glass-bg-dark: rgba(30, 28, 39, 0.72);
            --glass-border-dark: rgba(255, 255, 255, 0.08);
            --nav-surface: rgba(255, 255, 255, 0.86);
            --topbar-surface: rgba(255, 255, 255, 0.68);
            --sheet-outline: rgba(120, 110, 150, 0.16);
            --transition-fast: 0.15s cubic-bezier(0.16, 1, 0.3, 1);
            --transition-normal: 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: var(--font-sans);
            font-size: 13px;
            zoom: var(--ui-scale);
            background:
                radial-gradient(1100px 720px at 4% -8%, color-mix(in srgb, var(--primary) 12%, transparent), transparent 55%),
                radial-gradient(960px 700px at 108% 0%, rgba(56, 189, 248, 0.09), transparent 55%),
                radial-gradient(900px 760px at 104% 110%, rgba(236, 72, 153, 0.07), transparent 55%),
                radial-gradient(760px 640px at -6% 114%, color-mix(in srgb, var(--primary) 8%, transparent), transparent 58%),
                linear-gradient(160deg, #f8f7fc 0%, #f5f3fa 46%, #fbf6f8 100%);
            background-attachment: fixed;
            color: #3b3652;
            overflow-x: hidden;
            min-height: var(--viewport-height);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            letter-spacing: -0.01em;
        }

        a { color: inherit; text-decoration: none; }

        /* Modern Scrollbars */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-track {
            background: transparent;
        }
        ::-webkit-scrollbar-thumb {
            background: rgba(148, 163, 184, 0.28);
            border-radius: var(--radius-full);
        }
        ::-webkit-scrollbar-thumb:hover {
            background: rgba(100, 116, 139, 0.45);
        }

        /* ========== TOP HEADER (Floating Glassmorphism) ========== */
        .top-header {
            position: fixed;
            top: 0;
            left: var(--sidebar-width);
            right: 0;
            height: var(--topbar-height);
            background: var(--topbar-surface);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border-bottom: 1px solid var(--sheet-outline);
            z-index: 1030;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 0 28px;
            transition: all var(--transition-normal);
        }

        .top-header.scrolled {
            background: color-mix(in srgb, var(--topbar-surface) 100%, #fff 8%);
            box-shadow: var(--shadow-sm);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
            flex: 1;
            min-width: 0;
        }

        .menu-toggle {
            display: none;
            width: 40px;
            height: 40px;
            align-items: center;
            justify-content: center;
            background: #fff;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            font-size: 16px;
            color: var(--gray);
            cursor: pointer;
            transition: all 0.2s;
            box-shadow: var(--shadow-xs);
        }

        .menu-toggle:hover {
            border-color: var(--primary);
            color: var(--primary);
            background: var(--primary-light);
        }

        .header-title-block {
            min-width: 0;
            overflow: hidden;
        }

        .header-page-title {
            margin: 0;
            font-size: 19px;
            font-weight: 800;
            color: var(--dark);
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            letter-spacing: -0.02em;
        }

        .header-page-subtitle {
            margin: 2px 0 0;
            font-size: 12px;
            line-height: 1.35;
            color: var(--gray);
            font-weight: 500;
            max-width: 520px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .header-center {
            display: flex;
            justify-content: center;
            flex: 1;
            max-width: 460px;
        }

        .header-search-wrapper {
            position: relative;
            width: 100%;
        }

        .header-search-wrapper .search-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-light);
            font-size: 14px;
            pointer-events: none;
            transition: color 0.2s;
        }

        .header-search-wrapper input {
            width: 100%;
            height: 44px;
            padding: 8px 42px 8px 38px;
            border: 1px solid transparent;
            border-radius: var(--radius-full);
            font-size: 13.5px;
            background: color-mix(in srgb, var(--primary) 4%, #ffffff);
            color: var(--dark);
            transition: all 0.2s ease;
            outline: none;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.7);
        }

        .header-search-wrapper input:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px var(--primary-glow);
        }

        .header-search-wrapper .search-shortcut {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 10.5px;
            font-weight: 700;
            color: var(--gray-light);
            background: #E2E8F0;
            padding: 2px 6px;
            border-radius: var(--radius-xs);
            letter-spacing: 0.05em;
            pointer-events: none;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 14px;
            justify-content: flex-end;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .header-icon-btn {
            position: relative;
            width: 42px;
            height: 42px;
            border-radius: var(--radius-full);
            border: 1px solid var(--sheet-outline);
            background: color-mix(in srgb, var(--primary) 4%, #ffffff);
            color: var(--gray);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
            box-shadow: none;
        }

        .header-icon-btn:hover {
            border-color: color-mix(in srgb, var(--primary) 40%, transparent);
            color: var(--primary);
            background: var(--primary-light);
            transform: translateY(-1px);
            box-shadow: var(--shadow-sm);
        }

        .header-icon-btn .badge-notification {
            position: absolute;
            top: -3px;
            right: -3px;
            min-width: 17px;
            height: 17px;
            border-radius: var(--radius-full);
            background: var(--danger);
            color: #fff;
            font-size: 9.5px;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 4px;
            border: 2px solid #fff;
            box-shadow: 0 2px 4px rgba(244, 63, 94, 0.35);
        }

        .header-pill-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 11px;
            border-radius: var(--radius-full);
            font-size: 12px;
            font-weight: 700;
            background: var(--success-light);
            color: #065F46;
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        .header-pill-badge .pulse-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--success);
            box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            animation: pulseGreen 1.8s infinite;
        }

        @keyframes pulseGreen {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { transform: scale(1); box-shadow: 0 0 0 5px rgba(16, 185, 129, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        .header-divider {
            width: 1px;
            height: 24px;
            background: var(--border);
        }

        /* User profile in Header */
        .user-profile-wrapper {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            padding: 4px 14px 4px 4px;
            border-radius: var(--radius-full);
            border: 1px solid var(--sheet-outline);
            background: color-mix(in srgb, var(--primary) 4%, #ffffff);
            transition: all 0.2s;
            box-shadow: none;
        }

        .user-profile-wrapper:hover {
            border-color: color-mix(in srgb, var(--primary) 35%, transparent);
            box-shadow: var(--shadow-sm);
        }

        .user-avatar-lg {
            width: 34px;
            height: 34px;
            border-radius: var(--radius-full);
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 800;
            position: relative;
            flex-shrink: 0;
            letter-spacing: 0.04em;
        }

        .user-avatar-lg::after {
            content: '';
            position: absolute;
            bottom: 0;
            right: 0;
            width: 9px;
            height: 9px;
            background: var(--success);
            border-radius: 50%;
            border: 1.5px solid #fff;
        }

        .user-info-text {
            display: flex;
            flex-direction: column;
            line-height: 1.2;
            text-align: left;
        }

        .user-info-text .user-name {
            font-size: 13px;
            font-weight: 700;
            color: var(--dark);
        }

        .user-info-text .user-role {
            font-size: 11px;
            color: var(--gray);
            font-weight: 500;
        }

        .user-dropdown-arrow {
            color: var(--gray);
            font-size: 10px;
            margin-left: 2px;
            transition: transform 0.2s ease;
        }

        .user-profile-wrapper[aria-expanded="true"] .user-dropdown-arrow {
            transform: rotate(180deg);
        }

        /* Profile Dropdown Menu */
        .profile-dropdown-menu,
        .dropdown-menu {
            background: #fff;
            border: 1px solid var(--border-light);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-dropdown);
            padding: 8px;
        }

        .profile-dropdown-menu {
            position: absolute;
            top: calc(100% + 12px);
            right: 0;
            min-width: 260px;
            display: none;
            z-index: 1050;
        }

        .profile-dropdown-menu.show {
            display: block;
            animation: slideDown 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-8px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .dropdown-user-header {
            padding: 12px 14px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 6px;
        }

        .dropdown-menu-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 12px;
            border-radius: var(--radius-sm);
            color: #334155;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.15s;
        }

        .dropdown-menu-item:hover {
            background: var(--primary-light);
            color: var(--primary);
        }

        .dropdown-menu-item i {
            width: 16px;
            text-align: center;
            font-size: 14px;
            color: var(--gray);
        }
        .dropdown-menu-item:hover i { color: var(--primary); }

        .dropdown-menu-item.text-danger { color: var(--danger); }
        .dropdown-menu-item.text-danger:hover { background: var(--danger-light); color: var(--danger); }
        .dropdown-menu-item.text-danger i { color: var(--danger); }

        .dropdown-divider {
            border-top: 1px solid var(--border);
            margin: 6px 0;
        }

        /* ========== SIDEBAR (Enterprise Clean) ========== */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: var(--sidebar-width);
            height: var(--viewport-height);
            background: var(--nav-surface);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border-right: 1px solid var(--sheet-outline);
            box-shadow: var(--shadow-float);
            z-index: 1040;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            overflow-x: hidden;
            scrollbar-width: thin;
            scrollbar-color: rgba(148, 163, 184, 0.28) transparent;
            transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .sidebar-logo-section {
            padding: 0 20px;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            align-items: center;
            gap: 12px;
            height: var(--topbar-height);
            min-height: var(--topbar-height);
            flex-shrink: 0;
        }

        .sidebar-logo-icon {
            width: 42px;
            height: 42px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 20px;
            flex-shrink: 0;
            overflow: hidden;
            box-shadow: 0 4px 12px var(--primary-glow);
            transition: transform var(--transition-fast);
        }

        .sidebar-logo-image {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }

        .sidebar-logo-section:hover .sidebar-logo-icon {
            transform: scale(1.05);
        }

        .sidebar-logo-text h2 {
            font-size: 17px;
            font-weight: 800;
            color: var(--dark);
            margin: 0;
            letter-spacing: -0.02em;
            line-height: 1.15;
        }

        .sidebar-logo-text h2 span {
            color: var(--primary);
            font-weight: 800;
        }

        .sidebar-logo-text small {
            font-size: 11px;
            color: var(--gray);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .sidebar-search-section {
            position: sticky;
            top: 0;
            z-index: 3;
            padding: 10px 14px;
            border-bottom: 1px solid var(--sheet-outline);
            background: color-mix(in srgb, var(--nav-surface) 100%, #fff 6%);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            flex-shrink: 0;
        }

        .sidebar-search-box {
            position: relative;
        }

        .sidebar-search-box i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-light);
            font-size: 12px;
            pointer-events: none;
        }

        .sidebar-search-box input {
            width: 100%;
            height: 36px;
            padding: 6px 30px 6px 34px;
            border: 1px solid transparent;
            border-radius: var(--radius-full);
            background: color-mix(in srgb, var(--primary) 4%, #ffffff);
            color: var(--dark);
            font-size: 12.5px;
            font-weight: 600;
            outline: none;
            transition: all 0.2s ease;
        }

        .sidebar-search-box input:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px var(--primary-glow);
        }

        .sidebar-nav-wrapper {
            flex: 1;
            padding: 14px 10px 32px;
        }

        .sidebar-section-title {
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--gray-light);
            font-weight: 800;
            padding: 16px 12px 6px;
        }

        .sidebar-section-title:first-child { padding-top: 0; }

        .sidebar-nav { list-style: none; padding: 0; margin: 0; }
        .sidebar-nav-item { margin-bottom: 2px; }

        .sidebar-nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
            border-radius: var(--radius-full);
            color: #475569;
            text-decoration: none;
            font-size: 13.5px;
            font-weight: 600;
            transition: all 0.15s ease;
            position: relative;
        }

        .sidebar-nav-link:hover {
            background: color-mix(in srgb, var(--primary) 8%, transparent);
            color: var(--dark);
            transform: none;
        }

        .sidebar-nav-link.active {
            background: color-mix(in srgb, var(--primary) 15%, #ffffff) !important;
            color: color-mix(in srgb, var(--primary) 72%, #1c1430) !important;
            font-weight: 700;
            box-shadow: none;
        }

        .sidebar-nav-link.active::before {
            display: none;
        }

        .sidebar-nav-link i {
            width: 20px;
            text-align: center;
            font-size: 14.5px;
            flex-shrink: 0;
            color: #94A3B8;
            transition: color 0.15s;
        }

        .sidebar-nav-link:hover i { color: #475569; }
        .sidebar-nav-link.active i { color: var(--primary); }

        .sidebar-parent-link { cursor: pointer; }

        .sidebar-submenu-toggle {
            margin-left: auto;
            font-size: 10.5px;
            color: #94A3B8;
            transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .sidebar-parent-link.open .sidebar-submenu-toggle { transform: rotate(180deg); }

        .sidebar-submenu {
            list-style: none;
            padding-left: 18px;
            margin-top: 2px;
            margin-bottom: 2px;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            position: relative;
        }

        .sidebar-submenu::before {
            content: '';
            position: absolute;
            left: 20px;
            top: 4px;
            bottom: 4px;
            width: 1px;
            background: var(--border);
        }

        .sidebar-submenu.open {
            max-height: 9999px;
            overflow: visible;
        }

        .sidebar-submenu .sidebar-nav-link {
            padding: 7px 10px 7px 16px;
            font-size: 12.5px;
            font-weight: 500;
            color: #64748B;
        }

        .sidebar-submenu .sidebar-nav-link:hover { background: #F8FAFC; color: var(--dark); }

        .sidebar-submenu .sidebar-nav-link.active {
            background: color-mix(in srgb, var(--primary) 15%, #ffffff);
            color: color-mix(in srgb, var(--primary) 72%, #1c1430);
            font-weight: 700;
        }

        .sidebar-badge,
        .badge-notification {
            margin-left: auto;
            background: var(--danger);
            color: #fff;
            font-size: 10px;
            padding: 2px 7px;
            border-radius: var(--radius-full);
            font-weight: 800;
            min-width: 18px;
            text-align: center;
            box-shadow: 0 2px 5px rgba(244, 63, 94, 0.25);
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.4);
            backdrop-filter: blur(4px);
            z-index: 1035;
        }

        .sidebar-overlay.show { display: block; }

        /* ========== MAIN CONTENT CONTAINER ========== */
        .main-content {
            margin-left: var(--sidebar-width);
            margin-top: var(--topbar-height);
            min-height: calc(100vh - var(--topbar-height));
            width: calc(100% - var(--sidebar-width));
            overflow-x: hidden;
            background: transparent;
        }

        .page-content {
            padding: 20px 24px 72px;
            max-width: 1680px;
            margin-inline: auto;
        }

        .page-content > .container-fluid,
        .page-content > .container,
        .page-content > div[class*="container-fluid"] {
            padding-left: 0 !important;
            padding-right: 0 !important;
            max-width: 100% !important;
        }

        /* ========== PAGE HERO HEADER ========== */
        .page-header,
        .ff-hero-kicker {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 700;
            color: var(--dark);
            padding: 6px 14px;
            border-radius: var(--radius-full);
            background: #ffffff;
            border: 1px solid var(--border);
            box-shadow: var(--shadow-xs);
        }
        .ff-hero-kicker i { color: var(--primary); }

        .page-header,
        .ff-page-hero,
        .panel-dashboard-hero,
        .seller-hero,
        .reports-hero,
        .settings-hero,
        .dash-hero {
            position: static;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
            margin: 0 0 20px;
            padding: 0 0 16px;
            border: 0;
            border-bottom: 1px solid var(--border-light);
            border-radius: 0;
            background: transparent;
            box-shadow: none;
            color: var(--dark);
            overflow: visible;
            width: 100%;
        }

        .page-header > div:only-child {
            width: 100%;
        }

        .page-header h1, .page-header .display-5,
        .ff-page-hero h1,
        .panel-dashboard-hero h1, .seller-hero h1, .reports-hero h1, .settings-hero h1, .dash-hero h1 {
            color: var(--dark);
            font-size: clamp(20px, 2vw, 24px);
            line-height: 1.25;
            font-weight: 800;
            letter-spacing: -0.025em;
            margin: 0;
        }

        .page-header p, .page-header .text-muted,
        .ff-page-hero p,
        .panel-dashboard-hero p, .seller-hero p, .reports-hero p, .settings-hero p, .dash-hero p {
            color: var(--gray);
            margin: 3px 0 0;
            font-weight: 500;
            font-size: 12.5px;
        }

        .panel-hero-actions, .hero-chip-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        .panel-hero-action {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            height: 35px;
            padding: 0 14px;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(8px);
            color: var(--dark);
            font-weight: 600;
            font-size: 12.5px;
            text-decoration: none;
            box-shadow: var(--shadow-xs);
            transition: all var(--transition-fast);
        }

        .panel-hero-action:hover {
            border-color: #CBD5E1;
            transform: translateY(-1.5px);
            box-shadow: var(--shadow-sm);
        }

        .panel-hero-action:active {
            transform: scale(0.96);
        }

        .panel-hero-action.is-primary {
            border-color: var(--primary);
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #fff;
            box-shadow: 0 4px 12px var(--primary-glow);
        }

        .panel-hero-action.is-primary:hover {
            background: var(--primary-dark);
            box-shadow: 0 6px 16px var(--primary-glow);
        }

        /* ========== CARDS & PANELS (Glassmorphism Pro) ========== */
        .stat-card,
        .table-card,
        .card:not(.modal-content):not(.profile-dropdown-menu):not(.dropdown-menu),
        .content-card,
        .filter-section,
        .filter-card,
        .modern-card,
        .settings-card,
        .info-card,
        .chart-card,
        .range-panel,
        .dash-panel,
        .ff-card,
        .stat-card-modern,
        .ff-table-card {
            border: 1px solid var(--glass-border-light);
            border-radius: var(--radius-lg);
            background: var(--glass-bg-light);
            backdrop-filter: blur(16px) saturate(180%);
            -webkit-backdrop-filter: blur(16px) saturate(180%);
            box-shadow: var(--shadow-card), inset 0 1px 1px 0 rgba(255, 255, 255, 0.9);
            transition: all var(--transition-normal);
            position: relative;
            animation: glassFadeUp 0.35s cubic-bezier(0.16, 1, 0.3, 1) backwards;
        }

        .stat-card:hover,
        .table-card:hover,
        .modern-card:hover,
        .card:hover:not(.modal-content):not(.profile-dropdown-menu):not(.dropdown-menu) {
            box-shadow: var(--shadow-float), inset 0 1px 1px 0 rgba(255, 255, 255, 1);
            border-color: rgba(99, 102, 241, 0.32);
            transform: translateY(-2px);
        }

        .stat-card {
            padding: 18px;
            height: 100%;
        }

        .stat-card .icon {
            width: 40px;
            height: 40px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            flex-shrink: 0;
            transition: transform var(--transition-fast);
        }

        .stat-card:hover .icon {
            transform: scale(1.06) rotate(2deg);
        }

        .stat-card .icon.primary { background: var(--primary-light); color: var(--primary); }
        .stat-card .icon.success { background: var(--success-light); color: var(--success); }
        .stat-card .icon.warning { background: var(--warning-light); color: var(--warning); }
        .stat-card .icon.info { background: var(--info-light); color: var(--info); }
        .stat-card .icon.danger { background: var(--danger-light); color: var(--danger); }

        .table-card .card-header,
        .table-container .card-header,
        .card-header {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--border-light);
            padding: 14px 18px;
            border-top-left-radius: var(--radius-lg) !important;
            border-top-right-radius: var(--radius-lg) !important;
        }

        .card-header h5 {
            color: var(--dark);
            font-size: 14.5px;
            font-weight: 700;
            letter-spacing: -0.01em;
            margin: 0;
        }

        .card-footer {
            border-top: 1px solid var(--border-light);
            background: rgba(255, 255, 255, 0.8);
            padding: 12px 18px;
            border-bottom-left-radius: var(--radius-lg) !important;
            border-bottom-right-radius: var(--radius-lg) !important;
        }

        .card-title, .section-title, .panel-title {
            color: var(--dark);
            font-weight: 700;
            letter-spacing: -0.01em;
        }

        /* ff-* stat grid system */
        .ff-page-shell { display: grid; gap: 18px; }

        .ff-stat-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
        }

        .ff-stat-tile {
            position: relative;
            overflow: hidden;
            min-height: 92px;
            padding: 16px 18px;
            min-height: 86px;
            padding: 14px 18px;
            border-radius: var(--radius-lg);
            border: 1px solid var(--glass-border-light);
            background: var(--glass-bg-light);
            backdrop-filter: blur(16px);
            box-shadow: var(--shadow-card), inset 0 1px 1px 0 rgba(255, 255, 255, 0.9);
            display: flex;
            display: grid;
            grid-template-columns: 42px 1fr;
            grid-template-rows: auto auto;
            grid-template-areas:
                "icon label"
                "icon value";
            align-items: center;
            gap: 14px;
            column-gap: 14px;
            row-gap: 2px;
            transition: all var(--transition-normal);
            animation: glassFadeUp 0.35s cubic-bezier(0.16, 1, 0.3, 1) backwards;
        }

        .ff-stat-tile:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-float);
            border-color: color-mix(in srgb, var(--tile-color, var(--primary)) 40%, transparent);
        }

        .ff-stat-tile::after {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--tile-color, var(--primary));
            opacity: 0.95;
        }

        .ff-stat-icon {
            grid-area: icon;
            position: relative;
            width: 42px;
            height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: var(--radius-md);
            color: #ffffff;
            background: var(--tile-color, var(--primary));
            box-shadow: 0 4px 10px color-mix(in srgb, var(--tile-color, var(--primary)) 30%, transparent);
            transition: transform var(--transition-fast);
            flex-shrink: 0;
            font-size: 16px;
        }

        .ff-stat-tile:hover .ff-stat-icon {
            transform: scale(1.08) rotate(3deg);
        }

        .ff-stat-label {
            grid-area: label;
            color: var(--gray);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin: 0;
        }

        .ff-stat-value {
            grid-area: value;
            color: var(--dark);
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-top: 2px;
            line-height: 1.15;
            font-variant-numeric: tabular-nums;
        }

        .ff-stat-info {
            grid-column: 2;
            grid-row: 1 / span 2;
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .ff-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 18px;
            border-bottom: 1px solid var(--border-light);
        }

        .ff-card-title {
            margin: 0;
            color: var(--dark);
            font-size: 14.5px;
            font-weight: 700;
            letter-spacing: -0.01em;
        }

        .ff-card-subtitle { color: var(--gray); font-size: 11.5px; margin-top: 2px; }
        .ff-filter-card { padding: 16px; }

        /* ========== TABLES (Modern Enterprise Compact) ========== */
        .table, .ff-table {
            margin-bottom: 0;
            color: #334155;
            vertical-align: middle;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table thead th, .ff-table thead th {
            border: 0;
            border-bottom: 1px solid var(--border);
            color: var(--gray);
            background: rgba(248, 250, 252, 0.75);
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-weight: 700;
            padding: 9px 14px;
            white-space: nowrap;
        }

        .table tbody td, .ff-table tbody td {
            padding: 9px 14px;
            vertical-align: middle;
            border-top: 0;
            border-bottom: 1px solid rgba(241, 245, 249, 0.8);
            font-size: 13px;
            transition: background 0.15s ease;
        }

        .table tbody tr:last-child td { border-bottom: 0; }
        .table tbody tr:hover td, .ff-table tbody tr:hover td { background: rgba(248, 250, 252, 0.85); }

        .ff-action-btn {
            width: 30px;
            height: 30px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: var(--radius-sm);
            border: 1px solid var(--border);
            background: rgba(255, 255, 255, 0.85);
            color: #475569;
            text-decoration: none;
            transition: all var(--transition-fast);
            box-shadow: var(--shadow-xs);
        }

        .ff-action-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
            background: var(--primary-light);
            transform: translateY(-1.5px) scale(1.05);
            box-shadow: 0 3px 8px var(--primary-glow);
        }

        .ff-action-btn:active {
            transform: scale(0.92);
        }

        .ff-action-btn.danger:hover {
            border-color: var(--danger);
            color: var(--danger);
            background: var(--danger-light);
            box-shadow: 0 3px 8px rgba(244, 63, 94, 0.25);
        }

        .table td .btn-group,
        .ff-table td .btn-group {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .table td .btn-group > form,
        .ff-table td .btn-group > form {
            display: inline-flex;
            margin: 0;
        }

        .table td .btn-group > .btn,
        .table td .btn-group form > .btn {
            border-radius: var(--radius-sm) !important;
        }

        .table td:last-child,
        .ff-table td:last-child {
            white-space: nowrap;
        }

        .table .form-switch,
        .ff-table .form-switch {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 24px;
            margin: 0;
        }

        .table .form-check-input,
        .ff-table .form-check-input {
            cursor: pointer;
            margin-top: 0;
        }

        /* Modern Soft Badges with Status Dots */
        .ff-soft-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 9px;
            border-radius: var(--radius-full);
            font-size: 11px;
            font-weight: 700;
            background: #F1F5F9;
            color: #475569;
            letter-spacing: 0.01em;
        }

        .ff-soft-badge.success { background: var(--success-light); color: #065F46; border: 1px solid rgba(16, 185, 129, 0.2); }
        .ff-soft-badge.warning { background: var(--warning-light); color: #92400E; border: 1px solid rgba(245, 158, 11, 0.2); }
        .ff-soft-badge.danger { background: var(--danger-light); color: #9F1239; border: 1px solid rgba(244, 63, 94, 0.2); }
        .ff-soft-badge.info { background: var(--info-light); color: #1E40AF; border: 1px solid rgba(59, 130, 246, 0.2); }

        .ff-empty-state { padding: 40px 18px; text-align: center; color: var(--gray); }
        .ff-empty-state i { font-size: 34px; opacity: 0.35; margin-bottom: 10px; }

        .fw-black { font-weight: 800; }

        /* ========== BADGES ========== */
        .badge, .badge-status, .status-badge, .badge-modern {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 9px;
            border-radius: var(--radius-full);
            font-weight: 700;
            font-size: 10.5px;
            letter-spacing: 0.02em;
        }

        .badge-pending { background: var(--warning-light); color: #92400E; border: 1px solid rgba(245, 158, 11, 0.2); }
        .badge-confirmed { background: var(--info-light); color: #1E40AF; border: 1px solid rgba(14, 165, 233, 0.2); }
        .badge-preparing { background: var(--purple-light); color: #5B21B6; border: 1px solid rgba(139, 92, 246, 0.2); }
        .badge-ready_for_pickup { background: var(--primary-light); color: var(--primary-dark); border: 1px solid var(--primary-glow); }
        .badge-delivered { background: var(--success-light); color: #065F46; border: 1px solid rgba(16, 185, 129, 0.2); }
        .badge-cancelled { background: var(--danger-light); color: #9F1239; border: 1px solid rgba(244, 63, 94, 0.2); }
        .badge-success { background: var(--success-light); color: #065F46; }
        .badge-warning { background: var(--warning-light); color: #92400E; }
        .badge-danger { background: var(--danger-light); color: #9F1239; }
        .badge-info { background: var(--info-light); color: #1E40AF; }
        .badge-primary { background: var(--primary-light); color: var(--primary-dark); }

        /* ========== BUTTONS (Tactile & Specular UX) ========== */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 36px;
            border-radius: var(--radius-full);
            font-weight: 600;
            font-size: 13px;
            padding: 6px 16px;
            transition: all var(--transition-fast);
            box-shadow: none;
            cursor: pointer;
            position: relative;
            user-select: none;
            white-space: nowrap;
            line-height: 1.4;
            border: 1px solid transparent;
        }

        .btn:hover {
            transform: translateY(-1px);
        }

        .btn:active {
            transform: scale(0.97) translateY(1px);
        }

        .btn-sm { min-height: 30px; padding: 4px 12px; font-size: 12px; border-radius: var(--radius-full); }
        .btn-lg { min-height: 42px; padding: 8px 20px; font-size: 14px; border-radius: var(--radius-full); }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%) !important;
            border-color: var(--primary) !important;
            color: #ffffff !important;
            box-shadow: 0 3px 12px -1px var(--primary-glow);
        }

        .btn-primary:hover {
            filter: brightness(1.08);
            border-color: var(--primary) !important;
            color: #ffffff !important;
            box-shadow: 0 5px 16px 0 var(--primary-glow);
            transform: translateY(-1.5px);
        }

        .btn-secondary {
            background: #475569 !important;
            border-color: #475569 !important;
            color: #ffffff !important;
            box-shadow: var(--shadow-xs);
        }

        .btn-secondary:hover {
            background: #334155 !important;
            border-color: #334155 !important;
            color: #ffffff !important;
        }

        .btn-success {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%) !important;
            border-color: #059669 !important;
            color: #ffffff !important;
            box-shadow: 0 3px 10px rgba(16, 185, 129, 0.3);
        }
        .btn-success:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%) !important;
            color: #ffffff !important;
            box-shadow: 0 5px 14px rgba(16, 185, 129, 0.4);
        }

        .btn-danger {
            background: linear-gradient(135deg, #F43F5E 0%, #E11D48 100%) !important;
            border-color: #E11D48 !important;
            color: #ffffff !important;
            box-shadow: 0 3px 10px rgba(244, 63, 94, 0.3);
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #E11D48 0%, #BE123C 100%) !important;
            color: #ffffff !important;
            box-shadow: 0 5px 14px rgba(244, 63, 94, 0.4);
        }

        .btn-outline-primary {
            border: 1.5px solid var(--primary) !important;
            color: var(--primary) !important;
            background: color-mix(in srgb, var(--primary) 8%, transparent) !important;
            box-shadow: none;
        }

        .btn-outline-primary:hover {
            background: var(--primary) !important;
            color: #ffffff !important;
            border-color: var(--primary) !important;
            transform: translateY(-1.5px);
            box-shadow: 0 4px 12px var(--primary-glow);
        }

        .btn-light,
        .btn-glass,
        .btn-outline-secondary,
        .btn-outline-light {
            border: 1px solid #CBD5E1 !important;
            background: #FFFFFF !important;
            color: #1E293B !important;
            box-shadow: var(--shadow-xs);
        }

        .btn-light:hover,
        .btn-glass:hover,
        .btn-outline-secondary:hover,
        .btn-outline-light:hover {
            background: #F8FAFC !important;
            border-color: var(--primary) !important;
            color: var(--primary) !important;
            box-shadow: var(--shadow-sm);
        }

        .btn-outline-success {
            border: 1.5px solid #10B981 !important;
            background: #ECFDF5 !important;
            color: #059669 !important;
        }
        .btn-outline-success:hover {
            background: #10B981 !important;
            color: #ffffff !important;
        }

        .btn-outline-danger {
            border: 1.5px solid #F43F5E !important;
            background: #FFF1F2 !important;
            color: #E11D48 !important;
        }
        .btn-outline-danger:hover {
            background: #F43F5E !important;
            color: #ffffff !important;
        }

        .btn-outline-warning {
            border: 1.5px solid #F59E0B !important;
            background: #FFFBEB !important;
            color: #D97706 !important;
        }
        .btn-outline-warning:hover {
            background: #F59E0B !important;
            color: #ffffff !important;
        }

        .btn-outline-info {
            border: 1.5px solid #0EA5E9 !important;
            background: #F0F9FF !important;
            color: #0284C7 !important;
        }
        .btn-outline-info:hover {
            background: #0EA5E9 !important;
            color: #ffffff !important;
        }

        /* Animations */
        @keyframes glassFadeUp {
            from {
                opacity: 0;
                transform: translateY(10px) scale(0.995);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @keyframes auroraPulse {
            0% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            }
            70% {
                transform: scale(1);
                box-shadow: 0 0 0 6px rgba(16, 185, 129, 0);
            }
            100% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
            }
        }

        /* ========== FORM CONTROLS ========== */
        .form-control, .form-select, .input-group-text {
            min-height: 36px;
            border: 1px solid var(--border);
            border-radius: var(--radius-md);
            padding: 6px 12px;
            font-size: 13px;
            background-color: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(6px);
            color: var(--dark);
            transition: all var(--transition-fast);
            box-shadow: var(--shadow-xs);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            background-color: #fff;
            box-shadow: 0 0 0 3px var(--primary-glow);
            transform: translateY(-1px);
        }

        .form-label, label {
            color: #475569;
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 6px;
        }

        /* ========== PAGINATION ========== */
        .pagination { gap: 4px; margin-bottom: 0; }

        .pagination .page-link {
            border-radius: var(--radius-full);
            color: #475569;
            border: 1px solid var(--border);
            padding: 6px 12px;
            font-weight: 600;
            font-size: 13px;
            box-shadow: var(--shadow-xs);
            transition: all 0.15s ease;
        }

        .pagination .page-link:hover {
            border-color: var(--primary);
            color: var(--primary);
            background: var(--primary-light);
        }

        .pagination .page-item.active .page-link {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
            box-shadow: 0 4px 10px var(--primary-glow);
        }

        /* ========== MODALS ========== */
        .modal-content {
            border: 1px solid var(--border-light);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-dropdown);
            overflow: hidden;
        }

        .modal-backdrop { background-color: rgba(15, 23, 42, 0.5); backdrop-filter: blur(4px); }
        .modal-backdrop.show { opacity: 1; }

        .modal-header {
            background: #fff;
            border-bottom: 1px solid var(--border-light);
            padding: 18px 24px;
        }

        .modal-header .modal-title, .modal-header h5 {
            color: var(--dark);
            font-weight: 800;
            font-size: 17px;
            letter-spacing: -0.01em;
        }

        .modal-body { padding: 24px; }
        .modal-footer {
            background: #F8FAFC;
            border-top: 1px solid var(--border-light);
            padding: 14px 24px;
        }

        .alert {
            border-radius: var(--radius-md);
            border: 1px solid transparent;
            box-shadow: var(--shadow-xs);
            padding: 12px 16px;
            font-size: 13.5px;
            font-weight: 500;
        }

        /* ========== TOASTS ========== */
        .custom-toast-message {
            position: fixed;
            bottom: 24px;
            right: 24px;
            padding: 14px 20px;
            border-radius: var(--radius-md);
            color: #fff;
            font-size: 13.5px;
            font-weight: 600;
            z-index: 10000;
            animation: slideInRight 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: var(--shadow-dropdown);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .toast-success { background: var(--success); }
        .toast-error { background: var(--danger); }
        .toast-warning { background: var(--warning); }
        .toast-info { background: var(--info); }

        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        @keyframes slideOutRight {
            from { transform: translateX(0); opacity: 1; }
            to { transform: translateX(100%); opacity: 0; }
        }

        .toast-slide-out { animation: slideOutRight 0.3s ease forwards; }

        /* ========== RESPONSIVE ========== */
        @media (max-width: 1199px) {
            .ff-stat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        @media (max-width: 1024px) {
            .sidebar { transform: translateX(-100%); box-shadow: var(--shadow-dropdown); }
            .sidebar.mobile-open { transform: translateX(0); }
            .top-header { left: 0; }
            .main-content { margin-left: 0; width: 100%; }
            .menu-toggle { display: flex; }
            .header-center { display: none; }
        }

        @media (max-width: 767px) {
            .page-header, .ff-page-hero { align-items: flex-start; flex-direction: column; padding-bottom: 16px; }
            .panel-hero-actions, .hero-chip-row { justify-content: flex-start; }
            .ff-stat-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 640px) {
            .page-content { padding: 18px 16px; }
            .header-search-wrapper { display: none; }
            .header-actions .header-icon-btn:nth-child(2),
            .header-actions .header-icon-btn:nth-child(3) { display: none; }
            .header-page-title { max-width: 42vw; font-size: 16px; }
        }

        /* ========== DARK MODE (Glassmorphism, violet-tinted) ========== */
        html[data-theme="dark"] {
            color-scheme: dark;
            --light: #141219;
            --border: #2a2635;
            --border-light: rgba(255, 255, 255, 0.08);
            --dark: #F8FAFC;
            --nav-surface: rgba(30, 28, 39, 0.78);
            --topbar-surface: rgba(28, 26, 37, 0.66);
            --sheet-outline: rgba(200, 190, 235, 0.14);
            /* Consumed by page-local stylesheets (e.g. the POS terminal) that theme
               themselves off these tokens instead of the .card/.stat-card class list. */
            --surface-card: rgba(15, 23, 42, 0.62);
            --surface-ground: rgba(255, 255, 255, 0.04);
            --text-heading: #F8FAFC;
            --text-muted: #94A3B8;
        }

        html[data-theme="dark"] body {
            background: radial-gradient(1100px 720px at 4% -8%, color-mix(in srgb, var(--primary) 24%, transparent), transparent 55%),
                        radial-gradient(960px 700px at 108% 0%, rgba(56, 189, 248, 0.11), transparent 55%),
                        radial-gradient(900px 760px at 104% 112%, rgba(236, 72, 153, 0.10), transparent 55%),
                        linear-gradient(160deg, #141219 0%, #17151f 48%, #1a141c 100%);
            background-attachment: fixed;
            color: #CBD5E1;
        }

        html[data-theme="dark"] .top-header {
            background: var(--topbar-surface);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border-bottom-color: var(--sheet-outline);
        }

        html[data-theme="dark"] .top-header.scrolled {
            background: color-mix(in srgb, var(--topbar-surface) 100%, #000 8%);
        }

        html[data-theme="dark"] .sidebar {
            background: var(--nav-surface);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border-right-color: var(--sheet-outline);
        }

        html[data-theme="dark"] .sidebar-logo-section { border-bottom-color: var(--sheet-outline); }
        html[data-theme="dark"] .sidebar-search-section { background: color-mix(in srgb, var(--nav-surface) 100%, #000 8%); border-bottom-color: var(--sheet-outline); }
        html[data-theme="dark"] .sidebar-search-box input { background: rgba(15, 23, 42, 0.7); border-color: rgba(255, 255, 255, 0.1); color: #F8FAFC; }
        html[data-theme="dark"] .sidebar-logo-text h2 { color: #F8FAFC; }
        html[data-theme="dark"] .sidebar-section-title { color: #64748B; }
        html[data-theme="dark"] .sidebar-nav-link { color: #94A3B8; }
        html[data-theme="dark"] .sidebar-nav-link:hover { background: rgba(255, 255, 255, 0.05); color: #fff; }
        html[data-theme="dark"] .sidebar-nav-link.active {
            background: color-mix(in srgb, var(--primary) 24%, transparent);
            color: #fff;
        }
        html[data-theme="dark"] .sidebar-nav-link.active i { color: #fff; }

        html[data-theme="dark"] .btn-light,
        html[data-theme="dark"] .btn-glass,
        html[data-theme="dark"] .btn-outline-secondary,
        html[data-theme="dark"] .btn-outline-light {
            background: rgba(15, 23, 42, 0.85) !important;
            border-color: rgba(255, 255, 255, 0.15) !important;
            color: #F8FAFC !important;
        }
        html[data-theme="dark"] .btn-light:hover,
        html[data-theme="dark"] .btn-glass:hover,
        html[data-theme="dark"] .btn-outline-secondary:hover,
        html[data-theme="dark"] .btn-outline-light:hover {
            background: rgba(15, 23, 42, 1) !important;
            border-color: var(--primary) !important;
            color: #ffffff !important;
        }
        html[data-theme="dark"] :where(.header-icon-btn, .menu-toggle, .user-profile-wrapper, .sf-language-switcher summary, .header-language) {
            background: rgba(15, 23, 42, 0.75);
            backdrop-filter: blur(10px);
            border-color: rgba(255, 255, 255, 0.08);
            color: #F8FAFC;
        }

        html[data-theme="dark"] .header-page-title { color: #F8FAFC; }
        html[data-theme="dark"] .header-page-subtitle { color: #94A3B8; }
        html[data-theme="dark"] .header-search-wrapper input { background: rgba(15, 23, 42, 0.75); border-color: rgba(255, 255, 255, 0.08); color: #F8FAFC; }
        html[data-theme="dark"] .header-search-wrapper input::placeholder { color: #64748B; }
        html[data-theme="dark"] .header-search-wrapper .search-shortcut { background: rgba(30, 41, 59, 0.8); color: #94A3B8; }

        html[data-theme="dark"] :where(.dropdown-menu, .profile-dropdown-menu, .modal-content) {
            background: rgba(15, 23, 42, 0.88);
            backdrop-filter: blur(20px);
            border-color: rgba(255, 255, 255, 0.1);
            color: #E2E8F0;
            box-shadow: 0 16px 40px rgba(0, 0, 0, 0.6);
        }

        html[data-theme="dark"] :where(.dropdown-menu a, .dropdown-menu button, .dropdown-menu-item, .profile-dropdown-menu a) { color: #E2E8F0; }
        html[data-theme="dark"] :where(.dropdown-menu-item:hover) { background: rgba(255, 255, 255, 0.08); color: #fff; }

        html[data-theme="dark"] .page-content :where(.stat-card, .table-card, .card, .content-card, .filter-section, .filter-card, .modern-card, .settings-card, .info-card, .chart-card, .range-panel, .dash-panel, .ff-card, .list-group, .list-group-item, .legal-preview, .settings-directory__card, .ff-stat-tile):not(.modal-content):not(.profile-dropdown-menu) {
            background: rgba(15, 23, 42, 0.62);
            backdrop-filter: blur(18px) saturate(190%);
            -webkit-backdrop-filter: blur(18px) saturate(190%);
            border-color: rgba(255, 255, 255, 0.08);
            color: #CBD5E1;
            box-shadow: 0 8px 30px -4px rgba(0, 0, 0, 0.45), inset 0 1px 0 0 rgba(255, 255, 255, 0.07);
        }

        html[data-theme="dark"] .page-content :where(.stat-card:hover, .table-card:hover, .modern-card:hover, .card:hover:not(.modal-content):not(.profile-dropdown-menu):not(.dropdown-menu), .ff-stat-tile:hover) {
            box-shadow: 0 14px 36px -4px rgba(79, 70, 229, 0.25), inset 0 1px 0 0 rgba(255, 255, 255, 0.12);
            border-color: rgba(99, 102, 241, 0.42) !important;
            transform: translateY(-2px);
        }

        html[data-theme="dark"] .page-content :where(.card-header, .card-body, .card-footer, .ff-card-header) {
            background: transparent;
            border-color: rgba(255, 255, 255, 0.08);
            color: #E2E8F0;
        }

        html[data-theme="dark"] .page-content :where(h1, h2, h3, h4, h5, h6, .card-title, .section-title, .panel-title, .fw-bold, .text-dark, label, .form-label, .ff-stat-value) {
            color: #F8FAFC !important;
            -webkit-text-fill-color: #F8FAFC;
        }

        html[data-theme="dark"] .page-content :where(p, small, .text-muted, .text-secondary, .form-text, .ff-stat-label) {
            color: #94A3B8;
            -webkit-text-fill-color: #94A3B8;
        }

        html[data-theme="dark"] .page-content :where(.page-header, .ff-page-hero, .panel-dashboard-hero, .seller-hero, .reports-hero, .settings-hero, .dash-hero) {
            border-bottom-color: rgba(255, 255, 255, 0.08);
            color: #E2E8F0;
        }

        html[data-theme="dark"] .ff-hero-kicker {
            background: rgba(15, 23, 42, 0.75);
            border-color: rgba(255, 255, 255, 0.12);
            color: #E2E8F0;
        }

        html[data-theme="dark"] .page-content :where(.table, .ff-table) { color: #CBD5E1; }
        html[data-theme="dark"] .page-content :where(.table thead th, .ff-table thead th) { background: rgba(9, 13, 22, 0.85); border-color: rgba(255, 255, 255, 0.08); color: #94A3B8; }
        html[data-theme="dark"] .page-content :where(.table tbody td, .ff-table tbody td) { background: transparent; border-color: rgba(255, 255, 255, 0.05); color: #CBD5E1; }
        html[data-theme="dark"] .page-content :where(.table tbody tr:hover td, .ff-table tbody tr:hover td) { background: rgba(255, 255, 255, 0.04); }

        html[data-theme="dark"] .page-content :where(.form-control, .form-select, .input-group-text, textarea) {
            background-color: rgba(11, 17, 32, 0.8);
            border-color: rgba(255, 255, 255, 0.1);
            color: #F8FAFC;
        }

        html[data-theme="dark"] .page-content :where(.form-control, textarea)::placeholder { color: #64748B; }

        html[data-theme="dark"] .page-content :where(.btn-glass, .btn-light, .btn-outline-secondary, .btn-outline-info, .btn-outline-success, .btn-outline-warning, .btn-outline-danger, .panel-hero-action:not(.is-primary), .ff-action-btn) {
            background: rgba(15, 23, 42, 0.7) !important;
            backdrop-filter: blur(8px);
            border-color: rgba(255, 255, 255, 0.1) !important;
            color: #E2E8F0 !important;
        }

        html[data-theme="dark"] :where(.pagination .page-link) { background: rgba(15, 23, 42, 0.7); border-color: rgba(255, 255, 255, 0.1); color: #E2E8F0; }
        html[data-theme="dark"] :where(.alert-success, .alert-warning, .alert-danger, .alert-info) { border-color: rgba(255, 255, 255, 0.1); background: rgba(15, 23, 42, 0.8); color: #E2E8F0; }
    </style>

    <style>
        /* Restaurant-panel-specific additions not part of the shared admin design system */
        .direct-chat-fab {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark)) !important;
            box-shadow: 0 20px 60px var(--primary-glow) !important;
        }

        .direct-chat-panel {
            border-radius: var(--radius-lg) !important;
        }
    </style>


    <link rel="stylesheet" href="{{ asset('css/unslop-theme.css') }}?v={{ file_exists(public_path('css/unslop-theme.css')) ? filemtime(public_path('css/unslop-theme.css')) : time() }}">
    @yield('styles')

    <style>
        /* Seller panels use compact page headers; action buttons remain visible. */
        .page-header,
        .panel-dashboard-hero,
        .seller-hero,
        .settings-hero {
            position: static !important;
            isolation: auto !important;
            overflow: visible !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 16px !important;
            min-height: 0 !important;
            margin: 0 0 20px !important;
            padding: 0 0 16px !important;
            border: 0 !important;
            border-bottom: 1px solid var(--border, #e5e7eb) !important;
            border-radius: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            color: var(--dark, #1f2937) !important;
        }

        .page-header::before,
        .page-header::after,
        .panel-dashboard-hero::before,
        .panel-dashboard-hero::after,
        .seller-hero::before,
        .seller-hero::after,
        .settings-hero::before,
        .settings-hero::after {
            display: none !important;
            content: none !important;
        }

        .page-header > *,
        .panel-dashboard-hero > *,
        .seller-hero > *,
        .settings-hero > * {
            position: static !important;
            z-index: auto !important;
        }

        .page-header h1,
        .page-header .display-5,
        .panel-dashboard-hero h1,
        .seller-hero h1,
        .settings-hero h1 {
            color: var(--dark, #1f2937) !important;
            background: none !important;
            -webkit-text-fill-color: currentColor !important;
            font-size: clamp(22px, 2.3vw, 30px) !important;
            line-height: 1.2 !important;
            font-weight: 800 !important;
            letter-spacing: 0 !important;
            margin: 0 !important;
        }

        .page-header p,
        .page-header .text-muted,
        .panel-dashboard-hero p,
        .seller-hero p,
        .settings-hero p {
            color: var(--gray, #6b7280) !important;
            margin: 4px 0 0 !important;
            font-weight: 500 !important;
        }

        .panel-hero-kicker,
        .hero-kicker {
            display: none !important;
        }

        .panel-hero-actions,
        .hero-stats {
            display: flex !important;
            align-items: center !important;
            flex-wrap: wrap !important;
            justify-content: flex-end !important;
            gap: 10px !important;
        }

        .panel-hero-action {
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
            min-height: 40px !important;
            padding: 9px 14px !important;
            border: 1px solid var(--border, #e5e7eb) !important;
            border-radius: 10px !important;
            background: #fff !important;
            color: var(--dark, #1f2937) !important;
            font-weight: 700 !important;
            text-decoration: none !important;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .05) !important;
        }

        .panel-hero-action.is-primary {
            border-color: var(--primary, #2daa37) !important;
            background: var(--primary, #2daa37) !important;
            color: #fff !important;
        }

        html[data-theme="dark"] .panel-hero-action {
            border-color: rgba(255, 255, 255, 0.1) !important;
            background: rgba(15, 23, 42, 0.7) !important;
            color: #E2E8F0 !important;
        }

        html[data-theme="dark"] .panel-hero-action.is-primary {
            border-color: var(--primary, #2daa37) !important;
            background: var(--primary, #2daa37) !important;
            color: #fff !important;
        }

        @media (max-width: 768px) {
            .page-header,
            .panel-dashboard-hero,
            .seller-hero,
            .settings-hero {
                align-items: flex-start !important;
                flex-direction: column !important;
            }

            .panel-hero-actions,
            .hero-stats {
                justify-content: flex-start !important;
            }
        }

        .page-content .page-header,
        .page-content .panel-dashboard-hero,
        .page-content .seller-hero,
        .page-content .settings-hero {
            display: grid !important;
            grid-template-columns: minmax(0, 1fr) auto !important;
            align-items: center !important;
            width: 100% !important;
        }

        .page-content .page-header :where(h1, h2, h3, h4, h5, p, span, small, div, i, .text-white, .text-muted),
        .page-content .panel-dashboard-hero :where(h1, h2, h3, h4, h5, p, span, small, div, i, .text-white, .text-muted),
        .page-content .seller-hero :where(h1, h2, h3, h4, h5, p, span, small, div, i, .text-white, .text-muted),
        .page-content .settings-hero :where(h1, h2, h3, h4, h5, p, span, small, div, i, .text-white, .text-muted) {
            color: var(--dark, #1f2937) !important;
            -webkit-text-fill-color: currentColor !important;
        }

        .page-content .page-header :where(p, small, .text-muted),
        .page-content .panel-dashboard-hero :where(p, small, .text-muted),
        .page-content .seller-hero :where(p, small, .text-muted),
        .page-content .settings-hero :where(p, small, .text-muted) {
            color: var(--gray, #6b7280) !important;
        }

        .page-content .page-header :where(.btn, a.btn, .panel-hero-action),
        .page-content .panel-dashboard-hero :where(.btn, a.btn, .panel-hero-action),
        .page-content .seller-hero :where(.btn, a.btn, .panel-hero-action),
        .page-content .settings-hero :where(.btn, a.btn, .panel-hero-action) {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 8px !important;
            min-height: 40px !important;
            white-space: nowrap !important;
            border-radius: 10px !important;
            color: var(--dark, #1f2937) !important;
            -webkit-text-fill-color: currentColor !important;
        }

        .page-content .page-header :where(.btn-primary, .is-primary),
        .page-content .panel-dashboard-hero :where(.btn-primary, .is-primary),
        .page-content .seller-hero :where(.btn-primary, .is-primary),
        .page-content .settings-hero :where(.btn-primary, .is-primary) {
            color: #fff !important;
            -webkit-text-fill-color: #fff !important;
        }

        .main-content .page-content .page-header {
            position: static !important;
            overflow: visible !important;
            padding: 0 0 16px !important;
            border: 0 !important;
            border-bottom: 1px solid var(--border, #e5e7eb) !important;
            border-radius: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            color: var(--dark, #1f2937) !important;
        }

        .main-content .page-content .page-header::before,
        .main-content .page-content .page-header::after {
            display: none !important;
            content: none !important;
        }

        .main-content .page-content .page-header > .d-flex,
        .main-content .page-content .page-header > .row {
            width: 100% !important;
            gap: 12px !important;
        }

        .main-content .page-content .page-header h1,
        .main-content .page-content .page-header h2,
        .main-content .page-content .page-header .display-5 {
            color: var(--dark, #1f2937) !important;
            background: none !important;
            -webkit-text-fill-color: var(--dark, #1f2937) !important;
            font-size: clamp(22px, 2.3vw, 30px) !important;
            line-height: 1.2 !important;
            font-weight: 800 !important;
            letter-spacing: 0 !important;
            margin: 0 !important;
        }

        .main-content .page-content .page-header p,
        .main-content .page-content .page-header small,
        .main-content .page-content .page-header .text-muted {
            color: var(--gray, #6b7280) !important;
            -webkit-text-fill-color: var(--gray, #6b7280) !important;
            margin: 4px 0 0 !important;
        }

        .main-content .page-content .page-header .btn {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 8px !important;
            min-height: 40px !important;
            border-radius: 10px !important;
            white-space: nowrap !important;
            backdrop-filter: none !important;
        }

        .main-content .page-content .page-header .btn-primary,
        .main-content .page-content .page-header .btn-success,
        .main-content .page-content .page-header .btn-danger,
        .main-content .page-content .page-header .btn-warning,
        .main-content .page-content .page-header .btn-info {
            color: #fff !important;
            -webkit-text-fill-color: #fff !important;
        }

        .main-content .page-content .page-header .btn-primary {
            border-color: var(--primary, #2daa37) !important;
            background: var(--primary, #2daa37) !important;
        }

        .main-content .page-content .page-header .btn-success {
            border-color: var(--success, #10b981) !important;
            background: var(--success, #10b981) !important;
        }

        .main-content .page-content .page-header .btn-danger {
            border-color: var(--danger, #ef4444) !important;
            background: var(--danger, #ef4444) !important;
        }

        .main-content .page-content .page-header .btn-warning {
            border-color: var(--warning, #f59e0b) !important;
            background: var(--warning, #f59e0b) !important;
        }

        .main-content .page-content .page-header .btn-info {
            border-color: var(--info, #3b82f6) !important;
            background: var(--info, #3b82f6) !important;
        }

        @media (max-width: 768px) {
            .page-content .page-header,
            .page-content .panel-dashboard-hero,
            .page-content .seller-hero,
            .page-content .settings-hero {
                grid-template-columns: 1fr !important;
            }

            .main-content .page-content .page-header > .d-flex,
            .main-content .page-content .page-header > .row {
                align-items: flex-start !important;
                flex-direction: column !important;
            }
        }
    </style>

    <script>
        (function() {
            const key = 'panel-theme';
            const savedTheme = localStorage.getItem(key) || 'light';
            document.documentElement.setAttribute('data-theme', savedTheme);

            window.setPanelTheme = function(theme) {
                const nextTheme = theme === 'dark' ? 'dark' : 'light';
                document.documentElement.setAttribute('data-theme', nextTheme);
                localStorage.setItem(key, nextTheme);
                document.querySelectorAll('.panel-theme-toggle i').forEach(function(icon) {
                    icon.classList.toggle('fa-sun', nextTheme === 'dark');
                    icon.classList.toggle('fa-moon', nextTheme !== 'dark');
                });
            };

            window.togglePanelTheme = function() {
                const currentTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
                window.setPanelTheme(currentTheme === 'dark' ? 'light' : 'dark');
            };

            document.addEventListener('DOMContentLoaded', function() {
                window.setPanelTheme(document.documentElement.getAttribute('data-theme') || savedTheme);
            });
        })();
    </script>
</head>
<body>
    <!-- Sidebar Overlay for Mobile -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
    
    <!-- Sidebar -->
    @include('restaurant.partials.sidebar')
    
    <!-- Top Header -->
    @include('restaurant.partials.header')
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="page-content">
            @include('partials.demo-banner')
            @yield('content')
        </div>
    </div>

    <!-- Order Toast Container -->
    <div id="orderToastContainer" class="order-toast-container"></div>
    @include('partials.direct-chat-widget')

    <!-- Reject Order Modal -->
    <div class="modal fade" id="rejectOrderModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 rounded-4">
                <div class="modal-header border-0 px-4 pt-4">
                    <h5 class="modal-title fw-bold">Reject Order</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body px-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Reason for Rejection</label>
                        <textarea id="rejectReason" class="form-control" rows="3" 
                                  placeholder="Please provide a reason for rejecting this order..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4">
                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="confirmRejectBtn" class="btn btn-danger rounded-3">
                        <i class="fas fa-times-circle me-2"></i> Reject Order
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // ========== UI Helpers ==========
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.toggle('mobile-open');
            overlay.classList.toggle('show');
            document.body.style.overflow = sidebar.classList.contains('mobile-open') ? 'hidden' : '';
        }
        
        function closeSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.remove('mobile-open');
            overlay.classList.remove('show');
            document.body.style.overflow = '';
        }
        
        function toggleUserDropdown() {
            const dropdown = document.getElementById('userDropdownMenu');
            dropdown.classList.toggle('show');
        }
        
        document.addEventListener('click', function(event) {
            const dropdown = document.getElementById('userDropdownMenu');
            const userProfile = document.getElementById('userProfileButton');
            if (dropdown && userProfile && !userProfile.contains(event.target) && !dropdown.contains(event.target)) {
                dropdown.classList.remove('show');
            }
        });
        
        function toggleRestaurantStatus() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            const indicator = document.getElementById('statusIndicator');
            const text = document.getElementById('statusLabel');
            
            fetch('{{ route("restaurant.toggle-status") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Content-Type': 'application/json',
                },
            })
            .then(response => response.json())
            .then(data => {
                if (data.is_open) {
                    indicator.className = 'status-indicator online';
                    text.textContent = 'Online';
                    showToastMessage('Store is now Online', 'success');
                } else {
                    indicator.className = 'status-indicator offline';
                    text.textContent = 'Offline';
                    showToastMessage('Store is now Offline', 'warning');
                }
            })
            .catch(error => console.error('Error:', error));
        }
        
        // Auto-hide alerts
        setTimeout(function() {
            // the demo notice stays for the whole visit; flash messages go
            document.querySelectorAll('.alert:not(.demo-banner)').forEach(function(alert) {
                if (alert.closest('.modal, [data-persist]')) return; // notes inside dialogs are part of the dialog
                alert.style.transition = 'opacity 0.3s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 300);
            });
        }, 4000);
        
        // ========== Toast Message Helper ==========
        function showToastMessage(message, type = 'info') {
            const toast = document.createElement('div');
            toast.className = `custom-toast-message toast-${type}`;
            toast.innerHTML = `
                <div class="d-flex align-items-center gap-2">
                    <i class="fas ${getToastIcon(type)}"></i>
                    <span>${message}</span>
                </div>
            `;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.classList.add('toast-slide-out');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }
        
        function getToastIcon(type) {
            switch(type) {
                case 'success': return 'fa-check-circle';
                case 'error': return 'fa-exclamation-circle';
                case 'warning': return 'fa-exclamation-triangle';
                default: return 'fa-info-circle';
            }
        }
        
        // ========== Real-time Order Manager ==========
        class RealTimeOrderManager {
            constructor() {
                this.pollingInterval = null;
                this.lastCheckTime = null;
                this.pendingOrders = new Map();
                this.pollingFrequency = 5000; // 5 seconds
                this.audioContext = null;
                this.toastContainer = document.getElementById('orderToastContainer');
                this.currentOrderForReject = null;
                this.init();
            }
            
            init() {
                // Initialize last check time
                this.lastCheckTime = new Date();
                this.lastCheckTime.setMinutes(this.lastCheckTime.getMinutes() - 5);
                
                // Initialize audio
                this.initAudio();
                
                // Start polling
                this.startPolling();
                
                // Listen for page visibility
                document.addEventListener('visibilitychange', () => {
                    if (!document.hidden) {
                        this.refreshCounts();
                    }
                });
                
                // Request notification permission
                if ('Notification' in window && Notification.permission === 'default') {
                    Notification.requestPermission();
                }
                
                // Initialize reject modal handler
                this.initRejectModal();
                
                console.log('Real-time order manager initialized');
            }
            
            initAudio() {
                // Create a beep sound using Web Audio API
                this.audioContext = null;
                this.useWebAudio = true;
            }
            
            initAudioContext() {
                if (this.audioContext) return;
                try {
                    this.audioContext = new (window.AudioContext || window.webkitAudioContext)();
                } catch(e) {
                    this.useWebAudio = false;
                    console.log('Web Audio API not supported');
                }
            }
            
            playNotificationSound() {
                if (!this.useWebAudio) return;
                
                if (!this.audioContext) {
                    this.initAudioContext();
                }
                
                if (this.audioContext && this.audioContext.state === 'suspended') {
                    this.audioContext.resume();
                }
                
                try {
                    const oscillator = this.audioContext.createOscillator();
                    const gainNode = this.audioContext.createGain();
                    
                    oscillator.connect(gainNode);
                    gainNode.connect(this.audioContext.destination);
                    
                    oscillator.frequency.value = 880;
                    gainNode.gain.value = 0.3;
                    
                    oscillator.start();
                    gainNode.gain.exponentialRampToValueAtTime(0.00001, this.audioContext.currentTime + 0.5);
                    oscillator.stop(this.audioContext.currentTime + 0.5);
                } catch(e) {
                    console.log('Could not play sound:', e);
                }
            }
            
            startPolling() {
                this.pollingInterval = setInterval(() => {
                    this.checkNewOrders();
                }, this.pollingFrequency);
            }
            
            async checkNewOrders() {
                try {
                    const response = await fetch(`/restaurant/orders/check-new?last_check=${encodeURIComponent(this.lastCheckTime.toISOString())}`, {
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        }
                    });
                    
                    if (!response.ok) throw new Error('Network response was not ok');
                    
                    const data = await response.json();
                    
                    if (data.success && data.new_orders && data.new_orders.length > 0) {
                        data.new_orders.forEach(order => {
                            if (!this.pendingOrders.has(order.id)) {
                                this.pendingOrders.set(order.id, order);
                                this.showOrderNotification(order);
                                this.playNotificationSound();
                            }
                        });
                    }
                    
                    if (data.server_time) {
                        this.lastCheckTime = new Date(data.server_time);
                    }
                    
                    this.updatePendingBadge(data.pending_count || 0);
                    
                } catch (error) {
                    console.error('Error checking orders:', error);
                }
            }
            
            async refreshCounts() {
                try {
                    const response = await fetch('/restaurant/orders/counts', {
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        }
                    });
                    
                    if (!response.ok) throw new Error('Network response was not ok');
                    
                    const counts = await response.json();
                    this.updateDashboardStats(counts);
                    
                } catch (error) {
                    console.error('Error refreshing counts:', error);
                }
            }
            
            showOrderNotification(order) {
                // Show browser notification if page is hidden
                if (document.hidden && Notification.permission === 'granted') {
                    new Notification('New Order Received!', {
                        body: `Order #${order.id} from ${order.customer_name} - ${this.formatCurrency(order.total)}`,
                        icon: @json(App\Models\AppSetting::getValue('app_favicon') ? \Illuminate\Support\Facades\Storage::disk('public')->url(App\Models\AppSetting::getValue('app_favicon')) : asset('favicon.ico')),
                        tag: `order-${order.id}`
                    });
                }
                
                // Create toast notification
                const toast = document.createElement('div');
                toast.className = 'order-toast';
                toast.dataset.orderId = order.id;
                toast.innerHTML = `
                    <div class="order-toast-header">
                        <div class="d-flex align-items-center gap-2">
                            <div class="order-toast-icon">
                                <i class="fas fa-bell"></i>
                            </div>
                            <strong class="order-toast-title">New Order Received!</strong>
                        </div>
                        <button class="order-toast-close" onclick="this.closest('.order-toast').remove()">&times;</button>
                    </div>
                    <div class="order-toast-body">
                        <div class="d-flex align-items-center gap-3">
                            <div class="flex-grow-1">
                                <div class="fw-bold fs-6">Order #${order.id}</div>
                                <div class="small text-muted">${this.escapeHtml(order.customer_name)} • ${order.items_count} items</div>
                                ${order.items_preview ? `<div class="small text-muted mt-1">${this.escapeHtml(order.items_preview)}</div>` : ''}
                                <div class="fw-bold text-primary mt-2">${this.formatCurrency(order.total)}</div>
                            </div>
                            <div class="order-toast-actions">
                                <button class="btn-accept-order" data-order-id="${order.id}">
                                    <i class="fas fa-check me-1"></i> Accept
                                </button>
                                <button class="btn-reject-order" data-order-id="${order.id}">
                                    <i class="fas fa-times me-1"></i> Reject
                                </button>
                            </div>
                        </div>
                    </div>
                `;
                
                // Add event listeners
                const acceptBtn = toast.querySelector('.btn-accept-order');
                const rejectBtn = toast.querySelector('.btn-reject-order');
                
                acceptBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    this.acceptOrder(order.id, toast);
                });
                
                rejectBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    this.showRejectModal(order.id, toast);
                });
                
                // Add to container
                if (this.toastContainer) {
                    this.toastContainer.appendChild(toast);
                } else {
                    document.body.appendChild(toast);
                }
                
                // Auto remove after 25 seconds
                setTimeout(() => {
                    if (toast && toast.parentNode) {
                        toast.classList.add('toast-slide-out');
                        setTimeout(() => toast.remove(), 300);
                    }
                }, 25000);
            }
            
            async acceptOrder(orderId, toastElement) {
                try {
                    const response = await fetch(`/restaurant/orders/${orderId}/accept`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        }
                    });
                    
                    const data = await response.json();
                    
                    if (data.success) {
                        if (toastElement) toastElement.remove();
                        this.pendingOrders.delete(orderId);
                        showToastMessage('Order accepted successfully!', 'success');
                        
                        // Refresh current page if on orders page
                        if (window.location.pathname.includes('/restaurant/orders')) {
                            setTimeout(() => location.reload(), 500);
                        } else {
                            this.refreshCounts();
                        }
                    } else {
                        showToastMessage(data.message || 'Failed to accept order', 'error');
                    }
                } catch (error) {
                    console.error('Error accepting order:', error);
                    showToastMessage('Failed to accept order. Please try again.', 'error');
                }
            }
            
            showRejectModal(orderId, toastElement) {
                this.currentOrderForReject = { orderId, toastElement };
                const modalElement = document.getElementById('rejectOrderModal');
                const modal = new bootstrap.Modal(modalElement);
                const reasonTextarea = document.getElementById('rejectReason');
                if (reasonTextarea) reasonTextarea.value = '';
                modal.show();
            }
            
            initRejectModal() {
                const confirmBtn = document.getElementById('confirmRejectBtn');
                if (confirmBtn) {
                    confirmBtn.addEventListener('click', async () => {
                        if (!this.currentOrderForReject) return;
                        
                        const reason = document.getElementById('rejectReason')?.value.trim();
                        if (!reason) {
                            showToastMessage('Please provide a reason for rejection', 'warning');
                            return;
                        }
                        
                        try {
                            const response = await fetch(`/restaurant/orders/${this.currentOrderForReject.orderId}/reject`, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({ reason: reason })
                            });
                            
                            const data = await response.json();
                            
                            if (data.success) {
                                if (this.currentOrderForReject.toastElement) {
                                    this.currentOrderForReject.toastElement.remove();
                                }
                                this.pendingOrders.delete(this.currentOrderForReject.orderId);
                                
                                const modal = bootstrap.Modal.getInstance(document.getElementById('rejectOrderModal'));
                                modal.hide();
                                
                                showToastMessage('Order rejected successfully!', 'warning');
                                
                                if (window.location.pathname.includes('/restaurant/orders')) {
                                    setTimeout(() => location.reload(), 500);
                                } else {
                                    this.refreshCounts();
                                }
                            } else {
                                showToastMessage(data.message || 'Failed to reject order', 'error');
                            }
                        } catch (error) {
                            console.error('Error rejecting order:', error);
                            showToastMessage('Failed to reject order. Please try again.', 'error');
                        } finally {
                            this.currentOrderForReject = null;
                        }
                    });
                }
            }
            
            updatePendingBadge(count) {
                const badge = document.getElementById('pendingOrdersBadge');
                if (badge) {
                    if (count > 0) {
                        badge.textContent = count > 99 ? '99+' : count;
                        badge.style.display = 'flex';
                        badge.classList.add('badge-pulse');
                        setTimeout(() => badge.classList.remove('badge-pulse'), 500);
                    } else {
                        badge.style.display = 'none';
                    }
                }
                
                // Update title
                if (count > 0) {
                    document.title = `(${count}) ${document.title.replace(/^\(\d+\)\s/, '')}`;
                } else {
                    document.title = document.title.replace(/^\(\d+\)\s/, '');
                }
            }
            
            updateDashboardStats(counts) {
                // Update pending orders card count
                const pendingCard = document.querySelector('.stat-card .pending-count');
                if (pendingCard && counts.pending !== undefined) {
                    pendingCard.textContent = counts.pending;
                }
                
                // Update today's orders count
                const todayOrdersCard = document.querySelector('.stat-card .today-orders');
                if (todayOrdersCard && counts.total_today !== undefined) {
                    todayOrdersCard.textContent = counts.total_today;
                }
            }
            
            escapeHtml(text) {
                if (!text) return '';
                const div = document.createElement('div');
                div.textContent = text;
                return div.innerHTML;
            }

            formatCurrency(value) {
                let symbol = window.currencySymbol || '₹';
                if (String(symbol).includes('{{') || String(symbol).includes('currencySymbol') || String(symbol).includes('â')) {
                    symbol = '₹';
                }

                if (String(symbol).includes('â') || String(symbol).includes('Ã¢')) {
                    symbol = String.fromCharCode(0x20B9);
                }

                if (String(symbol).charCodeAt(0) === 226 || String(symbol).charCodeAt(0) === 195) {
                    symbol = String.fromCharCode(0x20B9);
                }

                    const amount = Number.parseFloat(value);
                    const decimals = Number.isInteger(window.currencyDecimals) ? parseInt(window.currencyDecimals) : 2;
                    const pad = (n, d) => n.toFixed(d);
                    return `${symbol}${Number.isFinite(amount) ? amount.toFixed(decimals) : (decimals ? (0).toFixed(decimals) : '0')}`;
            }
            
            stopPolling() {
                if (this.pollingInterval) {
                    clearInterval(this.pollingInterval);
                }
            }
        }
    </script>
    
    @include('partials.web-visit-tracker', ['panel' => 'restaurant'])
    @include('partials.responsive-fix')
    @yield('scripts')
</body>
</html>
