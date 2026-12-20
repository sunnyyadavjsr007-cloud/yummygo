@extends('layouts.admin')

@section('title', 'Dashboard')
@section('header', 'Dashboard')
@section('subtitle', 'Real-time marketplace overview • Updated ' . now()->format('d M Y, h:i A'))

@php
    $dashEmoji = ["Today's Orders" => "📦", "Today's Revenue" => "💰", "Today's Refunds" => "↩️", "Today's Cancelled" => "❌", "Total Revenue" => "💰", "Total Orders" => "🧾", "Net Commission" => "🏦", "Average Order Value" => "📊", "Active Customers" => "👥", "Active Merchants" => "🏪", "Catalog Products" => "🛒", "Fulfillment Rate" => "✅", "Pending Payouts" => "⏳", "Low Stock Items" => "📉"];
    $currencySymbol = App\Models\AppSetting::getValue('currency_symbol', html_entity_decode('&#8377;', ENT_QUOTES, 'UTF-8'));
    $currencyDecimals = App\Models\AppSetting::currencyDecimals();
    $selectedPeriod = $selectedPeriod ?? 30;
    $avgOrderValue = $deliveredOrdersCount > 0 ? $totalRevenue / $deliveredOrdersCount : 0;
    $revenueByDate = $dailyRevenue->keyBy('date');
    $trendLabels = [];
    $trendRevenue = [];

    for ($day = now()->subDays($selectedPeriod - 1)->startOfDay(); $day->lte(now()->startOfDay()); $day->addDay()) {
        $key = $day->toDateString();
        $trendLabels[] = $day->format('d M');
        $trendRevenue[] = round((float) ($revenueByDate->get($key)->revenue ?? 0), $currencyDecimals);
    }

    $periodLabel = $selectedPeriod === 7 ? 'Last 7 days' : ($selectedPeriod === 90 ? 'Last 3 months' : 'Last 30 days');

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

    $adminName = auth()->user()->name ?? 'Administrator';

    $todayTiles = [
        ['label' => "Today's Orders", 'value' => number_format($todayOrders ?? 0), 'icon' => 'fa-box', 'tone' => 'blue'],
        ['label' => "Today's Revenue", 'value' => $currencySymbol . number_format($todayRevenue ?? 0, $currencyDecimals), 'icon' => 'fa-indian-rupee-sign', 'tone' => 'green'],
        ['label' => "Today's Refunds", 'value' => number_format($todayRefunded ?? 0), 'icon' => 'fa-rotate-left', 'tone' => 'amber'],
        ['label' => "Today's Cancelled", 'value' => number_format($todayCancelled ?? 0), 'icon' => 'fa-xmark', 'tone' => 'red'],
    ];

    $dashboardKpis = [
        [
            'label' => 'Total Revenue',
            'value' => $currencySymbol . number_format($totalRevenue ?? 0, $currencyDecimals),
            'sub' => number_format($deliveredOrdersCount ?? 0) . ' delivered orders',
            'trend' => $trends['revenue'] ?? null,
            'icon' => 'fa-wallet',
            'tone' => 'blue',
        ],
        [
            'label' => 'Total Orders',
            'value' => number_format($totalOrders ?? 0),
            'sub' => number_format($activeOrdersCount ?? 0) . ' live right now',
            'trend' => $trends['orders'] ?? null,
            'icon' => 'fa-bag-shopping',
            'tone' => 'green',
        ],
        [
            'label' => 'Net Commission',
            'value' => $currencySymbol . number_format($totalCommission ?? 0, $currencyDecimals),
            'sub' => 'Platform & admin fee',
            'trend' => $trends['commission'] ?? null,
            'icon' => 'fa-coins',
            'tone' => 'cyan',
        ],
        [
            'label' => 'Average Order Value',
            'value' => $currencySymbol . number_format($avgOrderValue, $currencyDecimals),
            'sub' => 'Avg dispatch ' . number_format($avgDeliveryTime ?? 0, 0) . ' mins',
            'icon' => 'fa-chart-column',
            'tone' => 'violet',
        ],
        [
            'label' => 'Active Customers',
            'value' => number_format($totalUsers ?? 0),
            'sub' => 'Verified customer base',
            'icon' => 'fa-users',
            'tone' => 'purple',
        ],
        [
            'label' => 'Active Merchants',
            'value' => number_format($activeRestaurants ?? 0) . ' / ' . number_format($totalRestaurants ?? 0),
            'sub' => 'Open stores & outlets',
            'icon' => 'fa-store',
            'tone' => 'teal',
        ],
        [
            'label' => 'Catalog Products',
            'value' => number_format($catalogProductsCount ?? 0),
            'sub' => 'Listed menu & SKUs',
            'icon' => 'fa-boxes-stacked',
            'tone' => 'pink',
        ],
        [
            'label' => 'Fulfillment Rate',
            'value' => number_format($successRate ?? 0, 1) . '%',
            'sub' => number_format($cancellationRate ?? 0, 1) . '% cancel rate',
            'icon' => 'fa-shield-halved',
            'tone' => 'amber',
        ],
        [
            'label' => 'Pending Payouts',
            'value' => $currencySymbol . number_format($pendingPayoutsAmount ?? 0, $currencyDecimals),
            'sub' => number_format($pendingPayoutsCount ?? 0) . ' awaiting settlement',
            'icon' => 'fa-money-bill-transfer',
            'tone' => 'orange',
        ],
        [
            'label' => 'Low Stock Items',
            'value' => number_format($lowStockCount ?? 0),
            'sub' => number_format($totalDrivers ?? 0) . ' delivery partners',
            'icon' => 'fa-triangle-exclamation',
            'tone' => 'red',
        ],
    ];

    $funnelMax = max(1, (int) collect($orderFunnel ?? [])->max('count'));
@endphp

@section('styles')
<style>
    .ops-dashboard {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .ops-chart {
        height: 280px;
        position: relative;
    }

    .chart-type-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 7px;
        border: 1px solid var(--admin-border);
        background: #ffffff;
        color: var(--admin-muted);
        font-size: 11.5px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .chart-type-pill.active {
        background: var(--admin-accent);
        color: #ffffff;
        border-color: var(--admin-accent);
    }

    .service-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 18px;
        border-bottom: 1px solid var(--admin-border);
    }

    .service-row:last-child { border-bottom: 0; }

    .meter {
        height: 6px;
        border-radius: 999px;
        background: #edf0f5;
        overflow: hidden;
        margin-top: 6px;
    }

    .meter > span {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: var(--admin-accent);
    }

    .compact-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 11px 18px;
        border-bottom: 1px solid var(--admin-border);
    }

    .compact-row:last-child { border-bottom: 0; }

    .entity-cell {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .entity-avatar {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        background: var(--admin-accent-soft);
        color: var(--admin-accent);
        font-weight: 800;
        overflow: hidden;
        font-size: 12.5px;
    }

    .entity-avatar img { width: 100%; height: 100%; object-fit: cover; }

    .entity-title {
        color: var(--admin-ink);
        font-weight: 700;
        font-size: 13px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .entity-sub {
        color: var(--admin-muted);
        font-size: 11.5px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .rank-badge {
        width: 24px;
        height: 24px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 800;
        background: #eef2ff;
        color: var(--primary);
        flex-shrink: 0;
    }

    .copy-order-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 8px;
        border-radius: 6px;
        background: var(--admin-accent-soft);
        color: var(--admin-accent);
        font-weight: 700;
        font-size: 11.5px;
        border: 1px solid #cbd5f2;
        cursor: pointer;
    }

    .copy-order-chip:hover {
        background: var(--admin-accent);
        color: #ffffff;
    }

    .status-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }
    .status-badge::before { content: ""; width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
    .status-badge.success { background: #e8f8f1; color: #059669; }
    .status-badge.danger { background: #fff0f0; color: #dc4c55; }
    .status-badge.warning { background: #fff4e4; color: #d48a2c; }
    .status-badge.info { background: #eaf2ff; color: #3b82f6; }
    .status-badge.primary { background: #ebf3ff; color: var(--primary); }

    .ops-empty { padding: 28px 16px; color: var(--admin-muted); text-align: center; font-size: 12.5px; }
</style>
@endsection

@section('content')
<div class="ops-dashboard">
    <!-- HyperCom-style Welcome Intro & Period Selector -->
    <section class="dashboard-intro">
        <div>
            <span class="dashboard-eyebrow">{{ now()->format('l, j F Y') }} · <span id="dashboardLiveTime">{{ now()->format('h:i A') }}</span></span>
            <h1 class="dashboard-title">👋 Welcome back, {{ $adminName }}</h1>
            <p class="dashboard-description">{{ number_format($totalRestaurants) }} stores, {{ number_format($totalDrivers) }} delivery partners, {{ number_format($activeOrdersCount) }} live orders</p>
        </div>
        <div class="dashboard-intro-actions">
            <form method="GET" action="{{ route('admin.dashboard') }}" class="dashboard-period-filter">
                <select name="period" class="form-select form-select-sm" aria-label="Dashboard date range" onchange="this.form.submit()">
                    <option value="7" @selected($selectedPeriod === 7)>Last 7 days</option>
                    <option value="30" @selected($selectedPeriod === 30)>Last 30 days</option>
                    <option value="90" @selected($selectedPeriod === 90)>Last 3 months</option>
                </select>
            </form>
            <a href="{{ route('admin.pos.index') }}" class="btn btn-outline-secondary btn-sm">POS Order</a>
            <a href="{{ route('admin.home-layouts.index') }}" class="btn btn-outline-primary btn-sm">Home Builder</a>
            <a href="{{ route('admin.reports.index') }}" class="btn btn-primary btn-sm">View reports</a>
        </div>
    </section>

    <!-- 4-Card Today Strip (Matching HyperCom) -->
    <div class="dashboard-today-grid">
        @foreach ($todayTiles as $tile)
            <article class="dashboard-today-card">
                <span class="dashboard-today-copy">
                    <span class="dashboard-today-label">{{ ($dashEmoji[$tile['label']] ?? '') . ' ' }}{{ $tile['label'] }}</span>
                    <strong>{{ $tile['value'] }}</strong>
                </span>
            </article>
        @endforeach
    </div>

    <!-- Revenue Chart (8 cols) + Order Funnel (4 cols) matching HyperCom -->
    <div class="row g-3">
        <div class="col-12 col-xl-8">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap">
                    <div>
                        <h3 class="card-title mb-0" style="font-size: 15px;">📈 Revenue and orders</h3>
                        <div class="entity-sub mt-1">{{ $periodLabel }} · delivered orders</div>
                    </div>
                    <div class="d-flex align-items-center gap-1" id="chartTypeToggle">
                        <button type="button" class="chart-type-pill active" data-type="line" onclick="setChartType('line')">Area</button>
                        <button type="button" class="chart-type-pill" data-type="bar" onclick="setChartType('bar')">Bar</button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="ops-chart">
                        <canvas id="adminRevenueChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card h-100">
                <div class="card-header">
                    <h3 class="card-title mb-0" style="font-size: 15px;">🔽 Order Funnel</h3>
                    <div class="entity-sub mt-1">{{ $periodLabel }}</div>
                </div>
                <div class="card-body dashboard-status-list">
                    @foreach ($orderFunnel ?? [] as $row)
                        <div class="dashboard-status-row">
                            <span class="dashboard-status-icon" style="--status-color: {{ $row['color'] }};">
                                <i class="fas {{ $row['icon'] }}"></i>
                            </span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex justify-content-between gap-2">
                                    <span class="text-truncate fw-semibold">{{ $row['stage'] }}</span>
                                    <strong>{{ number_format($row['count']) }}</strong>
                                </div>
                                <div class="dashboard-status-track">
                                    <span style="width: {{ min(100, ($row['count'] / $funnelMax) * 100) }}%; --status-color: {{ $row['color'] }};"></span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- 10-Card HyperCom Executive KPI Grid -->
    <section class="dashboard-kpi-grid dashboard-kpi-lead">
        @foreach (collect($dashboardKpis)->take(4) as $metric)
            <article class="card dashboard-kpi-card h-100">
                <div class="card-body">
                    <div>
                        <div class="dashboard-kpi-label">{{ ($dashEmoji[$metric['label']] ?? '') . ' ' }}{{ $metric['label'] }}</div>
                        <div class="dashboard-kpi-value">{{ $metric['value'] }}</div>
                        @if (!empty($metric['sub']))
                            <div class="dashboard-kpi-sub">{{ $metric['sub'] }}</div>
                        @endif
                        @if (!empty($metric['trend']) && ($metric['trend']['direction'] ?? 'flat') !== 'flat')
                            <div class="dashboard-kpi-sub dashboard-kpi-change {{ $metric['trend']['direction'] === 'down' ? 'is-down' : 'is-up' }}">{{ $metric['trend']['direction'] === 'down' ? '−' : '+' }}{{ $metric['trend']['percent'] }}% vs previous period</div>
                        @endif
                    </div>
                </div>
            </article>
        @endforeach
    </section>

    <div class="card">
        <div class="card-header"><h3 class="card-title mb-0">🌍 Marketplace at a glance</h3></div>
        <div class="card-body dashboard-glance">
            @foreach (collect($dashboardKpis)->slice(4) as $metric)
                <div class="dashboard-glance-row">
                    <div>
                        <div class="dashboard-kpi-label">{{ ($dashEmoji[$metric['label']] ?? '') . ' ' }}{{ $metric['label'] }}</div>
                        @if (!empty($metric['sub']))<div class="dashboard-kpi-sub">{{ $metric['sub'] }}</div>@endif
                    </div>
                    <div class="dashboard-glance-value">{{ $metric['value'] }}</div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Service Channels + Top Stores -->
    <div class="row g-3">
        <div class="col-12 col-xl-5">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div>
                        <h3 class="card-title mb-0" style="font-size: 15px;">🛵 Service Channels</h3>
                        <div class="entity-sub mt-1">Revenue share across verticals</div>
                    </div>
                    <a href="{{ route('admin.fleet.dashboard') }}" class="btn btn-sm btn-outline-primary">Live Fleet</a>
                </div>
                <div class="card-body p-0">
                    @foreach($serviceStats as $stats)
                        @php $share = $totalRevenue > 0 ? min(100, ((float) $stats['revenue'] / max($totalRevenue, 1)) * 100) : 0; @endphp
                        <div class="service-row">
                            <div class="flex-fill min-w-0">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="entity-title">{{ $stats['label'] }}</span>
                                    <span class="entity-sub fw-semibold">{{ number_format($share, 1) }}%</span>
                                </div>
                                <div class="entity-sub">{{ number_format($stats['orders']) }} orders @if(!is_null($stats['stores'])) • {{ number_format($stats['active_stores']) }}/{{ number_format($stats['stores']) }} open @endif</div>
                                <div class="meter"><span style="width: {{ $share }}%;"></span></div>
                            </div>
                            <div class="text-end ps-3">
                                <div class="fw-bold" style="color: var(--admin-ink);">{{ $currencySymbol }}{{ number_format($stats['revenue'], $currencyDecimals) }}</div>
                                <div class="entity-sub">{{ number_format($stats['active_orders']) }} live</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-7">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div>
                        <h3 class="card-title mb-0" style="font-size: 15px;">🏆 Top Stores by Revenue</h3>
                        <div class="entity-sub mt-1">Best-performing merchants</div>
                    </div>
                    <a href="{{ route('admin.restaurants.index') }}" class="btn btn-sm btn-outline-primary">Manage Stores</a>
                </div>
                <div class="card-body p-0">
                    @forelse($topRestaurants as $restaurant)
                        <div class="compact-row">
                            <div class="d-flex align-items-center gap-2 min-w-0 flex-fill">
                                <span class="rank-badge">{{ $loop->iteration }}</span>
                                <div class="entity-cell">
                                    <div class="entity-avatar">
                                        @if(!empty($restaurant->logo_image))
                                            <img src="{{ \App\Services\MediaStorage::url($restaurant->logo_image) }}" alt="{{ $restaurant->name }}">
                                        @else
                                            {{ strtoupper(substr($restaurant->name, 0, 1)) }}
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <div class="entity-title">{{ $restaurant->name }}</div>
                                        <div class="entity-sub">{{ number_format($restaurant->orders_count) }} orders</div>
                                    </div>
                                </div>
                            </div>
                            <div class="fw-bold text-end" style="color: var(--admin-ink);">
                                {{ $currencySymbol }}{{ number_format($restaurant->revenue ?? 0, $currencyDecimals) }}
                            </div>
                        </div>
                    @empty
                        <div class="ops-empty">No store revenue data recorded yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Orders Table -->
    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <div>
                <h3 class="card-title mb-0" style="font-size: 15px;">🕒 Recent orders</h3>
                <div class="entity-sub mt-1">Latest checkout and counter sales</div>
            </div>
            <a href="{{ route('admin.orders.index') }}" class="btn btn-sm btn-outline-primary">View all orders</a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Store</th>
                        <th>Customer</th>
                        <th>Status</th>
                        <th class="text-end">Total</th>
                        <th class="text-center" style="width: 72px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentOrders as $order)
                        @php $tone = $statusTone[$order->status] ?? 'primary'; @endphp
                        <tr>
                            <td>
                                <button type="button" class="copy-order-chip" onclick="copyOrderNumber(this, '{{ $order->order_number ?? $order->id }}')" title="Copy Order ID">
                                    <span>#{{ $order->order_number ?? $order->id }}</span></button>
                                <div class="entity-sub mt-1">{{ $order->created_at->diffForHumans() }}</div>
                            </td>
                            <td>
                                <div class="entity-title">{{ $order->restaurant->name ?? 'Store unavailable' }}</div>
                                <div class="entity-sub">{{ ucfirst($order->service_type ?? 'food') }}</div>
                            </td>
                            <td>
                                <div class="entity-title">{{ $order->customer_name ?? $order->customer?->name ?? 'Guest Customer' }}</div>
                                <div class="entity-sub">{{ $order->customer?->phone ?? 'Counter sale' }}</div>
                            </td>
                            <td>
                                <span class="status-badge {{ $tone }}">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span>
                            </td>
                            <td class="text-end fw-bold" style="color: var(--admin-ink);">
                                {{ $currencySymbol }}{{ number_format($order->total, $currencyDecimals) }}
                            </td>
                            <td class="text-center">
                                <a href="{{ route('admin.orders.show', $order->id) }}" class="btn btn-sm btn-outline-secondary" title="View Order">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6"><div class="ops-empty">No orders found in recent activity.</div></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bottom Tier: Top Delivery Fleet + Live Channel Telemetry -->
    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h3 class="card-title mb-0" style="font-size: 15px;">🚴 Top Delivery Fleet</h3>
                    <a href="{{ route('admin.drivers.index') }}" class="btn btn-sm btn-outline-primary">Manage Fleet</a>
                </div>
                <div class="card-body p-0">
                    @forelse($topDrivers as $driver)
                        <div class="compact-row">
                            <div class="d-flex align-items-center gap-2 min-w-0 flex-fill">
                                <span class="rank-badge">{{ $loop->iteration }}</span>
                                <div class="entity-cell">
                                    <div class="entity-avatar">
                                        @if(!empty($driver->profile_photo_url))
                                            <img src="{{ $driver->profile_photo_url }}" alt="{{ $driver->name }}">
                                        @else
                                            {{ strtoupper(substr($driver->name, 0, 1)) }}
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <div class="entity-title">{{ $driver->name }}</div>
                                        <div class="entity-sub">{{ number_format($driver->delivered_orders_count) }} {{ $driver->delivered_orders_count === 1 ? 'delivery' : 'deliveries' }}</div>
                                    </div>
                                </div>
                            </div>
                            <div class="fw-bold text-warning text-end">
                                {{ number_format($driver->driver_rating_average ?? 0, 1) }} <i class="fas fa-star" style="font-size: 11px;"></i>
                            </div>
                        </div>
                    @empty
                        <div class="ops-empty">No delivery performance data recorded yet.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="card h-100">
                <div class="card-header">
                    <h3 class="card-title mb-0" style="font-size: 15px;">⚡ Live orders</h3>
                </div>
                <div class="card-body p-0">
                    <div class="compact-row">
                        <span class="entity-title">Successfully Delivered</span>
                        <span class="status-badge success">{{ number_format($deliveredOrdersCount) }}</span>
                    </div>
                    <div class="compact-row">
                        <span class="entity-title">Active / In Transit</span>
                        <span class="status-badge info">{{ number_format($activeOrdersCount) }}</span>
                    </div>
                    <div class="compact-row">
                        <span class="entity-title">Cancelled / Refunded</span>
                        <span class="status-badge danger">{{ number_format($cancelledOrdersCount) }}</span>
                    </div>
                    @foreach($serviceLiveStats as $stats)
                        <div class="compact-row">
                            <span class="entity-title">{{ $stats['label'] }} Active</span>
                            <span class="status-badge primary">{{ number_format($stats['live']) }} live</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
let adminChartInstance = null;

function copyOrderNumber(btn, text) {
    navigator.clipboard.writeText(text).then(() => {
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = 'fas fa-check text-success';
            setTimeout(() => { icon.className = 'fas fa-copy'; }, 1800);
        }
    });
}

function updateLiveClock() {
    const clockEl = document.getElementById('dashboardLiveTime');
    if (clockEl) {
        clockEl.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }
}
setInterval(updateLiveClock, 1000);

function setChartType(type) {
    if (!adminChartInstance) return;
    try { localStorage.setItem('admin-chart-type', type); } catch (e) {}
    document.querySelectorAll('.chart-type-pill').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.type === type);
    });

    const primaryColor = @json($primaryColor ?? '#435ebe');
    const ctx = adminChartInstance.ctx;
    const tint = (a) => `color-mix(in srgb, ${primaryColor} ${Math.round(a * 100)}%, transparent)`;

    if (type === 'line') {
        adminChartInstance.config.type = 'line';
        adminChartInstance.data.datasets[0] = {
            label: 'Delivered Revenue',
            data: @json($trendRevenue),
            borderColor: primaryColor,
            borderWidth: 2,
            backgroundColor: tint(0.06),
            fill: true,
            tension: 0.3,
            pointRadius: 0,
            pointHoverRadius: 4,
            pointHoverBackgroundColor: primaryColor
        };
    } else {
        adminChartInstance.config.type = 'bar';
        adminChartInstance.data.datasets[0] = {
            label: 'Delivered Revenue',
            data: @json($trendRevenue),
            backgroundColor: tint(0.8),
            hoverBackgroundColor: primaryColor,
            borderRadius: 4,
            maxBarThickness: 20
        };
    }
    adminChartInstance.update();
}

document.addEventListener('DOMContentLoaded', function () {
    const canvas = document.getElementById('adminRevenueChart');
    if (!canvas || typeof Chart === 'undefined') return;

    const currencySymbol = @json($currencySymbol);
    const currencyDecimals = @json($currencyDecimals);
    const ctx = canvas.getContext('2d');
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const primaryColor = @json($primaryColor ?? '#435ebe');

    let preferredType = 'line';
    try { preferredType = localStorage.getItem('admin-chart-type') || 'line'; } catch (e) {}
    document.querySelectorAll('.chart-type-pill').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.type === preferredType);
    });

    const tint = (a) => `color-mix(in srgb, ${primaryColor} ${Math.round(a * 100)}%, transparent)`;
    const peak = Math.max(0, ...@json($trendRevenue));

    adminChartInstance = new Chart(ctx, {
        type: preferredType,
        data: {
            labels: @json($trendLabels),
            datasets: [{
                label: 'Delivered Revenue',
                data: @json($trendRevenue),
                borderColor: primaryColor,
                borderWidth: 2,
                backgroundColor: preferredType === 'line' ? tint(0.06) : tint(0.8),
                fill: preferredType === 'line',
                tension: 0.3,
                pointRadius: 0,
                pointHoverRadius: 4,
                pointHoverBackgroundColor: primaryColor,
                borderRadius: 4,
                maxBarThickness: 20
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#171717',
                    titleColor: '#fafafa',
                    bodyColor: '#d4d4d4',
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: false,
                    callbacks: {
                        label: function (context) {
                            return 'Revenue: ' + currencySymbol + Number(context.raw || 0).toLocaleString(undefined, {
                                minimumFractionDigits: currencyDecimals,
                                maximumFractionDigits: currencyDecimals
                            });
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: { color: isDark ? '#9a9ab5' : '#737373', font: { family: 'Instrument Sans', weight: 400, size: 12 }, maxRotation: 0, autoSkip: true, maxTicksLimit: 8 }
                },
                y: {
                    beginAtZero: true,
                    suggestedMax: peak > 0 ? undefined : 100,
                    border: { display: false },
                    grid: { color: isDark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(23, 23, 23, 0.06)' },
                    ticks: {
                        color: isDark ? '#9a9ab5' : '#737373',
                        maxTicksLimit: 5,
                        font: { family: 'Instrument Sans', weight: 400, size: 12 },
                        callback: function (value) { return currencySymbol + Number(value).toLocaleString(); }
                    }
                }
            }
        }
    });
});
</script>
@endsection
