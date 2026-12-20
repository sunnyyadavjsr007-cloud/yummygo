{{-- resources/views/restaurant/dashboard.blade.php --}}
@extends('layouts.restaurant')

@section('title', 'Dashboard')

@php
    $currencySymbol = App\Models\AppSetting::getValue('currency_symbol', html_entity_decode('&#8377;', ENT_QUOTES, 'UTF-8'));
    $currencyDecimals = App\Models\AppSetting::currencyDecimals();
    if (str_contains($currencySymbol, '{{') || str_contains($currencySymbol, 'currencySymbol')) {
        $currencySymbol = html_entity_decode('&#8377;', ENT_QUOTES, 'UTF-8');
    }
    $activeRestaurantCount = $selectedScope === 'all'
        ? $restaurants->where('is_open', true)->count()
        : (($restaurant?->is_open ?? false) ? 1 : 0);
    $restaurantLabel = $selectedScope === 'all'
        ? 'All Stores'
        : ($restaurant->name ?? 'Store');
    $displayOrders = $activeOrders->isNotEmpty() ? $activeOrders : $recentOrders->take(5);

    $hour = now()->hour;
    $timeGreeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $ownerName = auth()->user()->name ?? 'there';

    $statusTone = [
        'delivered' => 'success',
        'cancelled' => 'danger',
        'refunded' => 'danger',
        'pending' => 'warning',
        'confirmed' => 'info',
        'preparing' => 'info',
        'ready_for_pickup' => 'primary',
        'on_the_way' => 'primary',
    ];
@endphp

@section('styles')
<style>
    .ops-dashboard {
        display: flex;
        flex-direction: column;
        gap: 18px;
    }

    /* Hero Banner */
    .dashboard-hero-banner {
        position: relative;
        overflow: hidden;
        border-radius: var(--radius-lg);
        padding: 18px 24px;
        background: linear-gradient(135deg, color-mix(in srgb, var(--primary) 8%, transparent) 0%, rgba(14, 165, 233, 0.05) 50%, rgba(16, 185, 129, 0.05) 100%), var(--glass-bg-light);
        backdrop-filter: blur(16px) saturate(180%);
        -webkit-backdrop-filter: blur(16px) saturate(180%);
        border: 1px solid var(--glass-border-light);
        box-shadow: var(--shadow-card), inset 0 1px 1px 0 rgba(255, 255, 255, 0.9);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }
    [data-theme="dark"] .dashboard-hero-banner {
        background: linear-gradient(135deg, color-mix(in srgb, var(--primary) 14%, transparent) 0%, rgba(14, 165, 233, 0.07) 50%, rgba(16, 185, 129, 0.06) 100%), var(--glass-bg-dark);
        border-color: rgba(255, 255, 255, 0.08);
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4);
    }
    .hero-greeting-title {
        font-size: 20px;
        font-weight: 800;
        color: var(--dark);
        letter-spacing: -0.02em;
        margin: 0;
        line-height: 1.25;
    }
    .hero-live-clock {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 9px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.85);
        border: 1px solid var(--border-light);
        color: var(--dark);
        font-size: 11px;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        box-shadow: var(--shadow-xs);
    }
    [data-theme="dark"] .hero-live-clock {
        background: rgba(15, 23, 42, 0.75);
        border-color: rgba(255, 255, 255, 0.08);
        color: #F8FAFC;
    }
    .hero-live-clock .pulse-dot {
        width: 6.5px;
        height: 6.5px;
        border-radius: 50%;
        background: #10B981;
    }
    .hero-greeting-subtitle {
        font-size: 12.5px;
        color: var(--gray);
        font-weight: 500;
        margin: 4px 0 0;
    }
    .hero-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .hero-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        height: 36px;
        padding: 0 14px;
        border-radius: var(--radius-sm);
        font-size: 12.5px;
        font-weight: 600;
        text-decoration: none;
        transition: all var(--transition-fast);
        user-select: none;
        white-space: nowrap;
    }
    .hero-btn:hover { transform: translateY(-1.5px); }
    .hero-btn-primary {
        background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
        border: 1px solid var(--primary);
        color: #ffffff !important;
        box-shadow: 0 3px 12px -1px var(--primary-glow);
    }
    .hero-btn-primary:hover { color: #ffffff !important; filter: brightness(1.08); }
    .hero-btn-glass {
        background: rgba(255, 255, 255, 0.85);
        backdrop-filter: blur(8px);
        border: 1px solid var(--border-light);
        color: var(--dark) !important;
        box-shadow: var(--shadow-xs);
    }
    .hero-btn-glass i { color: var(--primary); }
    .hero-btn-glass:hover {
        color: var(--primary) !important;
        border-color: var(--primary);
        background: #ffffff;
        box-shadow: var(--shadow-sm);
    }
    [data-theme="dark"] .hero-btn-glass {
        background: rgba(15, 23, 42, 0.7);
        border-color: rgba(255, 255, 255, 0.08);
        color: #CBD5E1 !important;
    }
    [data-theme="dark"] .hero-btn-glass:hover {
        background: rgba(15, 23, 42, 0.95);
        border-color: var(--primary);
        color: #ffffff !important;
    }

    /* KPI Grid */
    .ops-kpis {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 12px;
    }
    .ops-card {
        border: 1px solid var(--glass-border-light);
        border-radius: var(--radius-md);
        background: var(--glass-bg-light);
        backdrop-filter: blur(16px) saturate(180%);
        -webkit-backdrop-filter: blur(16px) saturate(180%);
        box-shadow: var(--shadow-card), inset 0 1px 1px 0 rgba(255, 255, 255, 0.9);
        padding: 14px;
        min-height: 122px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        transition: all var(--transition-normal);
        position: relative;
        overflow: hidden;
    }
    .ops-card:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-float), inset 0 1px 1px 0 rgba(255, 255, 255, 1);
        border-color: color-mix(in srgb, var(--tone, var(--primary)) 40%, transparent);
    }
    .ops-card::after {
        content: "";
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 3px;
        background: linear-gradient(90deg, var(--tone, var(--primary)), color-mix(in srgb, var(--tone, var(--primary)) 30%, transparent));
        opacity: 0.9;
    }
    [data-theme="dark"] .ops-card {
        background: var(--glass-bg-dark);
        border-color: rgba(255, 255, 255, 0.08);
        box-shadow: 0 6px 20px rgba(0, 0, 0, 0.4), inset 0 1px 0 0 rgba(255, 255, 255, 0.08);
    }
    [data-theme="dark"] .ops-card:hover {
        border-color: var(--tone, var(--primary));
        box-shadow: 0 10px 24px color-mix(in srgb, var(--tone, var(--primary)) 20%, transparent);
    }
    .ops-card-top { display: flex; justify-content: space-between; align-items: center; gap: 6px; }
    .ops-icon {
        width: 32px; height: 32px;
        border-radius: var(--radius-sm);
        display: inline-flex; align-items: center; justify-content: center;
        color: var(--tone, var(--primary));
        background: color-mix(in srgb, var(--tone, var(--primary)) 12%, transparent);
        font-size: 13.5px;
    }
    .ops-card:hover .ops-icon { transform: scale(1.08) rotate(3deg); }
    .ops-chip {
        border-radius: 999px;
        padding: 2px 7px;
        background: rgba(241, 245, 249, 0.85);
        color: var(--gray);
        font-size: 10.5px;
        font-weight: 700;
        white-space: nowrap;
        border: 1px solid var(--border-light);
    }
    [data-theme="dark"] .ops-chip {
        background: rgba(30, 41, 59, 0.7);
        color: #94A3B8;
        border-color: rgba(255, 255, 255, 0.08);
    }
    .ops-label { margin-top: 6px; color: var(--gray); font-size: 11.5px; font-weight: 600; }
    .ops-value {
        margin-top: 2px; color: var(--dark); font-size: 19px; line-height: 1.15;
        font-weight: 800; font-variant-numeric: tabular-nums; letter-spacing: -0.02em;
    }
    .ops-sub { margin-top: 4px; color: var(--gray-light); font-size: 11px; font-weight: 500; }

    /* Panels & Grids */
    .ops-grid-main { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(340px, .85fr); gap: 14px; }
    .ops-grid-third { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
    .ops-panel {
        border: 1px solid var(--glass-border-light);
        border-radius: var(--radius-lg);
        background: var(--glass-bg-light);
        backdrop-filter: blur(16px) saturate(180%);
        -webkit-backdrop-filter: blur(16px) saturate(180%);
        box-shadow: var(--shadow-card), inset 0 1px 1px 0 rgba(255, 255, 255, 0.9);
        display: flex;
        flex-direction: column;
    }
    [data-theme="dark"] .ops-panel {
        background: var(--glass-bg-dark);
        border-color: rgba(255, 255, 255, 0.08);
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.4), inset 0 1px 0 0 rgba(255, 255, 255, 0.07);
    }
    .ops-panel-head {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 12px 18px; border-bottom: 1px solid var(--border-light);
    }
    .ops-panel-title { margin: 0; color: var(--dark); font-size: 14.5px; font-weight: 700; letter-spacing: -0.01em; }
    .ops-panel-link {
        color: var(--primary); text-decoration: none; font-size: 11.5px; font-weight: 700;
        display: inline-flex; align-items: center; gap: 4px; transition: all var(--transition-fast);
    }
    .ops-panel-link:hover { color: var(--primary-dark); transform: translateX(2px); }
    .ops-muted { color: var(--gray); font-size: 11.5px; font-weight: 500; margin-top: 2px; }
    .ops-chart { height: 290px; padding: 12px 16px 16px; position: relative; }
    .period-badge {
        display: inline-flex; align-items: center; padding: 3px 8px;
        border-radius: var(--radius-sm); font-size: 11px; font-weight: 700;
        background: color-mix(in srgb, var(--primary) 12%, transparent);
        color: var(--primary);
        border: 1px solid color-mix(in srgb, var(--primary) 20%, transparent);
    }

    /* Service-style rows (used for Store Revenue Split) */
    .service-list { display: flex; flex-direction: column; }
    .service-row {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 11px 18px; border-bottom: 1px solid var(--border-light);
        transition: background var(--transition-fast);
    }
    .service-row:last-child { border-bottom: 0; }
    .service-row:hover { background: rgba(255, 255, 255, 0.5); }
    [data-theme="dark"] .service-row:hover { background: rgba(255, 255, 255, 0.03); }
    .meter {
        height: 5px; border-radius: 999px; background: rgba(241, 245, 249, 0.85);
        border: 1px solid var(--border-light); overflow: hidden; margin-top: 6px;
    }
    [data-theme="dark"] .meter { background: rgba(30, 41, 59, 0.7); border-color: rgba(255, 255, 255, 0.08); }
    .meter > span { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, var(--primary), #06B6D4); }

    /* Tables */
    .ops-table { width: 100%; margin: 0; border-collapse: collapse; }
    .ops-table th {
        padding: 9px 14px; color: var(--gray); background: rgba(248, 250, 252, 0.7);
        border-bottom: 1px solid var(--border-light);
        font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em;
    }
    [data-theme="dark"] .ops-table th { background: rgba(9, 13, 22, 0.7); border-bottom-color: rgba(255, 255, 255, 0.08); }
    .ops-table td {
        padding: 9px 14px; border-bottom: 1px solid rgba(241, 245, 249, 0.8);
        color: var(--dark); vertical-align: middle; font-size: 12.5px; transition: background var(--transition-fast);
    }
    .ops-table tr:last-child td { border-bottom: 0; }
    .ops-table tr:hover td { background: color-mix(in srgb, var(--primary) 3%, transparent); }
    [data-theme="dark"] .ops-table tr:hover td { background: rgba(255, 255, 255, 0.03); }

    /* Table Action Button */
    .table-action-btn {
        width: 30px; height: 30px; border-radius: var(--radius-sm);
        display: inline-flex; align-items: center; justify-content: center;
        border: 1px solid var(--border-light); background: rgba(255, 255, 255, 0.85);
        color: var(--gray); font-size: 12px; text-decoration: none; transition: all var(--transition-fast);
    }
    .table-action-btn:hover {
        border-color: var(--primary); color: var(--primary); background: #ffffff;
        transform: translateY(-1px); box-shadow: var(--shadow-xs);
    }
    [data-theme="dark"] .table-action-btn { background: rgba(15, 23, 42, 0.7); border-color: rgba(255, 255, 255, 0.08); color: #94A3B8; }
    [data-theme="dark"] .table-action-btn:hover { background: rgba(15, 23, 42, 0.95); border-color: var(--primary); color: #ffffff; }

    /* Compact Rows & Entity Cells */
    .compact-list { display: flex; flex-direction: column; }
    .compact-row {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 10px 18px; border-bottom: 1px solid var(--border-light); transition: background var(--transition-fast);
    }
    .compact-row:last-child { border-bottom: 0; }
    .compact-row:hover { background: rgba(255, 255, 255, 0.4); }
    [data-theme="dark"] .compact-row:hover { background: rgba(255, 255, 255, 0.03); }
    .entity-cell { display: flex; align-items: center; gap: 10px; min-width: 0; }
    .entity-avatar {
        width: 32px; height: 32px; border-radius: var(--radius-sm);
        display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
        background: rgba(241, 245, 249, 0.85); border: 1px solid var(--border-light);
        color: var(--dark); font-weight: 800; overflow: hidden; font-size: 12px;
        transition: transform var(--transition-fast);
    }
    .compact-row:hover .entity-avatar { transform: scale(1.06); }
    .entity-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .entity-main { min-width: 0; }
    .entity-title { color: var(--dark); font-weight: 600; font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .entity-sub { margin-top: 1px; color: var(--gray); font-size: 11px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    /* Status Badges */
    .status-badge {
        display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px;
        border-radius: 999px; font-size: 10.5px; font-weight: 700; white-space: nowrap; border: 1px solid transparent;
    }
    .status-badge::before { content: ""; width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
    .status-badge.success { background: rgba(16, 185, 129, 0.12); color: #059669; border-color: rgba(16, 185, 129, 0.25); }
    [data-theme="dark"] .status-badge.success { color: #34d399; background: rgba(16, 185, 129, 0.18); }
    .status-badge.danger { background: rgba(239, 68, 68, 0.12); color: #dc2626; border-color: rgba(239, 68, 68, 0.25); }
    [data-theme="dark"] .status-badge.danger { color: #f87171; background: rgba(239, 68, 68, 0.18); }
    .status-badge.warning { background: rgba(245, 158, 11, 0.12); color: #d97706; border-color: rgba(245, 158, 11, 0.25); }
    [data-theme="dark"] .status-badge.warning { color: #fbbf24; background: rgba(245, 158, 11, 0.18); }
    .status-badge.info { background: rgba(14, 165, 233, 0.12); color: #0284c7; border-color: rgba(14, 165, 233, 0.25); }
    [data-theme="dark"] .status-badge.info { color: #38bdf8; background: rgba(14, 165, 233, 0.18); }
    .status-badge.primary {
        background: color-mix(in srgb, var(--primary) 12%, transparent);
        color: var(--primary);
        border-color: color-mix(in srgb, var(--primary) 25%, transparent);
    }
    [data-theme="dark"] .status-badge.primary { color: #c4b5fd; background: rgba(139, 92, 246, 0.18); }

    .ops-empty { padding: 30px 16px; color: var(--gray); text-align: center; font-weight: 500; font-size: 12.5px; }

    @media (max-width: 1500px) {
        .ops-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .ops-grid-main, .ops-grid-third { grid-template-columns: 1fr; }
    }

    @media (max-width: 768px) {
        .dashboard-hero-banner { flex-direction: column; align-items: flex-start; }
        .ops-kpis { grid-template-columns: 1fr; }
        .ops-chart { height: 250px; padding: 10px; }
    }
</style>
@endsection

@section('content')
<div class="ops-dashboard">
    <!-- Hero Banner -->
    <div class="dashboard-hero-banner">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <h2 class="hero-greeting-title">👋 Welcome back, {{ $ownerName }}</h2>
                <div class="hero-live-clock">
                    <span class="live-dot"></span>
                    <span id="dashboardLiveTime">{{ now()->format('h:i A') }}</span>
                </div>
            </div>
            <p class="hero-greeting-subtitle">
                {{ $restaurantLabel }} · {{ number_format($totalOrders) }} orders, {{ number_format($pendingOrders) }} pending
            </p>
        </div>
        <div class="hero-actions">
            <a href="{{ route('storefront.home') }}" class="hero-btn hero-btn-primary" title="View your live storefront">
                <span>View storefront</span>
            </a>
            <a href="{{ route('restaurant.orders.index') }}" class="hero-btn hero-btn-glass" title="Manage all orders">
                <span>Manage orders</span>
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <section class="ops-kpis">
        <div class="ops-card" style="--tone:#10b981;">
            <div>
                <div class="ops-label">💰 Total revenue</div>
                <div class="ops-value">{{ $currencySymbol }}{{ number_format($totalRevenue, $currencyDecimals) }}</div>
                <div class="ops-sub">Delivered orders</div>
            </div>
        </div>

        <div class="ops-card" style="--tone:#3b82f6;">
            <div>
                <div class="ops-label">📦 Total orders</div>
                <div class="ops-value">{{ number_format($totalOrders) }}</div>
                <div class="ops-sub">{{ number_format($pendingOrders) }} active, {{ number_format($deliveredOrdersCount) }} delivered</div>
            </div>
        </div>

        <div class="ops-card" style="--tone:#8b5cf6;">
            <div>
                <div class="ops-label">👥 Customers</div>
                <div class="ops-value">{{ number_format($totalCustomers) }}</div>
                <div class="ops-sub">Ordered at least once</div>
            </div>
        </div>

        <div class="ops-card" style="--tone:#f59e0b;">
            <div>
                <div class="ops-label">⭐ Average rating</div>
                <div class="ops-value">{{ number_format($avgRating, 1) }}</div>
                <div class="ops-sub">Out of 5</div>
            </div>
        </div>

        <div class="ops-card" style="--tone:#06b6d4;">
            <div>
                <div class="ops-label">⏳ Pending payouts</div>
                <div class="ops-value">{{ $currencySymbol }}{{ number_format($payoutSummary['pending_amount'], $currencyDecimals) }}</div>
                <div class="ops-sub">{{ $payoutSummary['pending_count'] }} queued</div>
            </div>
        </div>
    </section>

    <!-- Chart & Live Orders -->
    <section class="ops-grid-main">
        <div class="ops-panel">
            <div class="ops-panel-head">
                <div>
                    <h3 class="ops-panel-title">📈 Revenue Trend</h3>
                    <div class="ops-muted">Delivered orders and revenue across the last 14 days</div>
                </div>
                <span class="period-badge">Last 14 Days</span>
            </div>
            <div class="ops-chart">
                <canvas id="dashboardRevenueTrend"></canvas>
            </div>
        </div>

        <div class="ops-panel">
            <div class="ops-panel-head">
                <h3 class="ops-panel-title">⚡ Live Orders</h3>
                <a href="{{ route('restaurant.orders.index') }}" class="ops-panel-link">
                    <span>View All</span>
                    <i class="fas fa-arrow-right"></i>
                </a>
            </div>
            <div class="compact-list">
                @forelse($displayOrders as $order)
                    @php
                        $tone = $statusTone[$order->status] ?? 'primary';
                        $itemsCount = $order->order_items_count;
                        if (!$itemsCount && is_array($order->items)) {
                            $itemsCount = collect($order->items)->sum(fn ($item) => (int) ($item['quantity'] ?? $item['qty'] ?? 1));
                        }
                    @endphp
                    <a href="{{ route('restaurant.orders.show', $order->id) }}" class="compact-row" style="text-decoration:none;">
                        <div class="entity-cell">
                            <div class="entity-avatar">{{ strtoupper(substr($order->customer->name ?? 'G', 0, 1)) }}</div>
                            <div class="entity-main">
                                <div class="entity-title">#{{ $order->order_number ?? $order->id }} • {{ $order->customer->name ?? 'Guest' }}</div>
                                <div class="entity-sub">{{ $itemsCount }} items • {{ $order->created_at->diffForHumans() }}</div>
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold" style="color: var(--dark); font-variant-numeric: tabular-nums;">{{ $currencySymbol }}{{ number_format($order->total, $currencyDecimals) }}</div>
                            <span class="status-badge {{ $tone }}">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span>
                        </div>
                    </a>
                @empty
                    <div class="ops-empty">No orders yet.</div>
                @endforelse
            </div>
        </div>
    </section>

    <!-- Popular Items -->
    <section class="ops-panel">
        <div class="ops-panel-head">
            <div>
                <h3 class="ops-panel-title">🔥 Popular Items</h3>
                <div class="ops-muted">Best-selling menu items by order volume</div>
            </div>
            @if(auth()->user()->hasRestaurantPermission('manage_menu'))
                <a href="{{ route('restaurant.menu.index') }}" class="ops-panel-link">
                    <span>Manage Menu</span>
                    <i class="fas fa-arrow-right"></i>
                </a>
            @endif
        </div>
        <div class="table-responsive">
            <table class="ops-table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Orders</th>
                        <th class="text-end">Price</th>
                        <th class="text-center" style="width: 70px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($popularItems as $item)
                        <tr>
                            <td>
                                <div class="entity-cell">
                                    <div class="entity-avatar"><i class="fas fa-utensils"></i></div>
                                    <div class="entity-main">
                                        <div class="entity-title">{{ $item->name }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>{{ number_format($item->total_orders ?? 0) }} orders</td>
                            <td class="text-end fw-bold" style="color: var(--dark); font-variant-numeric: tabular-nums;">
                                {{ $currencySymbol }}{{ number_format($item->price, $currencyDecimals) }}
                            </td>
                            <td class="text-center">
                                @if(auth()->user()->hasRestaurantPermission('manage_menu'))
                                    <a href="{{ route('restaurant.menu.edit', $item->id) }}" class="table-action-btn" title="Edit {{ $item->name }}">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4"><div class="ops-empty">No popular items yet.</div></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <!-- Store Revenue Split, Operations Summary, Payout & Store Health -->
    <section class="ops-grid-third">
        <div class="ops-panel">
            <div class="ops-panel-head">
                <h3 class="ops-panel-title">🧮 Store Revenue Split</h3>
                <span class="ops-muted">Per store</span>
            </div>
            <div class="service-list">
                @forelse($restaurantBreakdown as $row)
                    <div class="service-row">
                        <div class="entity-main flex-fill">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="entity-title">{{ $row['name'] }}</span>
                                <span class="badge bg-light text-muted py-0 px-1" style="font-size: 10px; border-radius: 4px;">{{ number_format($row['share'], 1) }}% share</span>
                            </div>
                            <div class="entity-sub">{{ $row['city'] ?: 'Location not set' }} • {{ number_format($row['orders']) }} delivered</div>
                            <div class="meter"><span style="width: {{ min(100, max(0, $row['share'])) }}%;"></span></div>
                        </div>
                        <div class="text-end ps-3">
                            <div class="fw-bold" style="color: var(--dark); font-variant-numeric: tabular-nums;">{{ $currencySymbol }}{{ number_format($row['revenue'], $currencyDecimals) }}</div>
                        </div>
                    </div>
                @empty
                    <div class="ops-empty">No delivered revenue yet.</div>
                @endforelse
            </div>
        </div>

        <div class="ops-panel">
            <div class="ops-panel-head">
                <h3 class="ops-panel-title">🛠️ Operations Summary</h3>
                <span class="ops-muted">Last 14 days</span>
            </div>
            <div class="compact-list">
                <div class="compact-row">
                    <span class="entity-title">Best Order Time</span>
                    <span class="status-badge primary">{{ $bestOrderTime['label'] }}</span>
                </div>
                <div class="compact-row">
                    <span class="entity-title">Success Rate</span>
                    <span class="status-badge success">{{ number_format($successRate, 1) }}%</span>
                </div>
                <div class="compact-row">
                    <span class="entity-title">Cancellation</span>
                    <span class="status-badge danger">{{ number_format($cancellationRate, 1) }}%</span>
                </div>
                <div class="compact-row">
                    <span class="entity-title">Avg Delivery</span>
                    <span class="status-badge info">{{ $avgDeliveryTime ? number_format($avgDeliveryTime) : 0 }} mins</span>
                </div>
            </div>
        </div>

        <div class="ops-panel">
            <div class="ops-panel-head">
                <h3 class="ops-panel-title">🏦 Payout & Store Health</h3>
                <span class="ops-muted">Health state</span>
            </div>
            <div class="compact-list">
                <div class="compact-row">
                    <span class="entity-title">Store Status</span>
                    <span class="status-badge {{ $activeRestaurantCount > 0 ? 'success' : 'danger' }}">{{ $activeRestaurantCount > 0 ? 'Online' : 'Offline' }}</span>
                </div>
                <div class="compact-row">
                    <span class="entity-title">Next Payout</span>
                    <span class="status-badge primary">{{ $payoutSummary['next_date']->format('d M Y') }}</span>
                </div>
                <div class="compact-row">
                    <span class="entity-title">Last Payout</span>
                    <span class="status-badge {{ $payoutSummary['last'] ? 'success' : 'warning' }}">
                        {{ $payoutSummary['last'] ? ucfirst($payoutSummary['last']->status) : 'None' }}
                    </span>
                </div>
                <div class="compact-row">
                    <span class="entity-title">Pending Queue</span>
                    <span class="status-badge {{ $payoutSummary['pending_count'] > 0 ? 'warning' : 'success' }}">{{ $payoutSummary['pending_count'] }} payouts</span>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    function updateLiveClock() {
        const clockEl = document.getElementById('dashboardLiveTime');
        if (clockEl) {
            clockEl.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        }
    }
    setInterval(updateLiveClock, 1000);

    const trendCanvas = document.getElementById('dashboardRevenueTrend');
    if (!trendCanvas || typeof Chart === 'undefined') {
        return;
    }

    const trend = @json($revenueTrend);
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const primaryColor = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim() || '#8B5CF6';
    const ctx = trendCanvas.getContext('2d');

    function hexToRgba(hex, alpha) {
        const clean = hex.replace('#', '');
        const bigint = parseInt(clean.length === 3
            ? clean.split('').map(c => c + c).join('')
            : clean, 16);
        const r = (bigint >> 16) & 255;
        const g = (bigint >> 8) & 255;
        const b = bigint & 255;
        return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + alpha + ')';
    }

    const revenueGradient = ctx.createLinearGradient(0, 0, 0, 280);
    revenueGradient.addColorStop(0, hexToRgba(primaryColor, 0.06));
    revenueGradient.addColorStop(1, hexToRgba(primaryColor, 0.06));

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: trend.labels,
            datasets: [{
                label: 'Revenue',
                data: trend.revenue,
                borderColor: primaryColor,
                backgroundColor: revenueGradient,
                fill: true,
                tension: 0.4,
                borderWidth: 2.5,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: primaryColor,
                pointBorderWidth: 2,
                pointRadius: 3,
                pointHoverRadius: 6,
                yAxisID: 'y'
            }, {
                label: 'Orders',
                data: trend.orders,
                borderColor: '#737373',
                backgroundColor: 'rgba(249, 115, 22, 0.08)',
                tension: 0.4,
                borderWidth: 2,
                pointRadius: 2,
                pointHoverRadius: 5,
                yAxisID: 'y1'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        boxWidth: 8,
                        color: isDark ? '#94a3b8' : '#64748b',
                        font: { family: 'Plus Jakarta Sans', weight: 600, size: 11 }
                    }
                },
                tooltip: {
                    backgroundColor: isDark ? 'rgba(15, 23, 42, 0.94)' : 'rgba(15, 23, 42, 0.95)',
                    titleColor: '#f8fafc',
                    bodyColor: '#cbd5e1',
                    padding: 10,
                    cornerRadius: 8,
                    borderColor: isDark ? 'rgba(255, 255, 255, 0.1)' : 'rgba(15, 23, 42, 0.2)',
                    borderWidth: 1,
                    callbacks: {
                        label: function (context) {
                            if (context.dataset.label === 'Revenue') {
                                return 'Revenue: ' + window.formatCurrency(context.parsed.y);
                            }
                            return 'Orders: ' + context.parsed.y;
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { color: isDark ? '#94a3b8' : '#64748b', font: { family: 'Plus Jakarta Sans', weight: 400, size: 12 }, maxTicksLimit: 7, autoSkip: true, maxRotation: 0 }
                },
                y: {
                    beginAtZero: true,
                    suggestedMax: 100,
                    position: 'left',
                    border: { display: false },
                    grid: { color: isDark ? 'rgba(255, 255, 255, 0.05)' : 'rgba(148, 163, 184, 0.12)' },
                    ticks: {
                        color: isDark ? '#94a3b8' : '#64748b',
                        font: { family: 'Plus Jakarta Sans', weight: 400, size: 12 }, maxTicksLimit: 7, autoSkip: true, maxRotation: 0,
                        callback: function (value) { return window.formatCurrency(value); }
                    }
                },
                y1: {
                    beginAtZero: true,
                    position: 'right',
                    border: { display: false },
                    grid: { drawOnChartArea: false },
                    ticks: { precision: 0, color: isDark ? '#94a3b8' : '#64748b', font: { family: 'Plus Jakarta Sans', weight: 400, size: 12 }, maxTicksLimit: 7, autoSkip: true, maxRotation: 0 }
                }
            }
        }
    });
});
</script>
@endsection
