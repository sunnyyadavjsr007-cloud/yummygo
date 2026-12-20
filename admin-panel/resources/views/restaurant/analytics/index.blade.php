@extends('layouts.restaurant')
@php
    $currencySymbol = App\Models\AppSetting::sanitizedCurrencySymbol();
    $currencyDecimals = App\Models\AppSetting::currencyDecimals();
    $salesLabels = $salesData->pluck('date')->map(fn($date) => \Carbon\Carbon::parse($date)->format('d M'));
    $statusColors = ['pending'=>'#f59e0b','confirmed'=>'#3b82f6','preparing'=>'#8b5cf6','ready'=>'#06b6d4','out_for_delivery'=>'#f97316','delivered'=>'#10b981','cancelled'=>'#ef4444'];
@endphp

@section('title', 'Analytics & Reports')

@section('styles')
<style>
    .ops-dashboard { display: flex; flex-direction: column; gap: 18px; }

    /* KPI Grid (mirrors the dashboard's ops-card system) */
    .ops-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; }
    .ops-card {
        border: 1px solid var(--glass-border-light);
        border-radius: var(--radius-md);
        background: var(--glass-bg-light);
        backdrop-filter: blur(16px) saturate(180%);
        -webkit-backdrop-filter: blur(16px) saturate(180%);
        box-shadow: var(--shadow-card), inset 0 1px 1px 0 rgba(255, 255, 255, 0.9);
        padding: 14px;
        min-height: 110px;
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
    .ops-icon {
        width: 32px; height: 32px; border-radius: var(--radius-sm);
        display: inline-flex; align-items: center; justify-content: center;
        color: var(--tone, var(--primary));
        background: color-mix(in srgb, var(--tone, var(--primary)) 12%, transparent);
        font-size: 13.5px;
    }
    .ops-label { margin-top: 10px; color: var(--gray); font-size: 11.5px; font-weight: 600; }
    .ops-value {
        margin-top: 2px; color: var(--dark); font-size: 19px; line-height: 1.15;
        font-weight: 800; font-variant-numeric: tabular-nums; letter-spacing: -0.02em;
    }

    /* Chart & list panels */
    .ops-grid-main { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(320px, .85fr); gap: 14px; }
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
    .ops-muted { color: var(--gray); font-size: 11.5px; font-weight: 500; margin-top: 2px; }
    .ops-chart { height: 280px; padding: 12px 16px 16px; position: relative; }

    /* Ranked list (Popular Items) */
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
        width: 40px; height: 40px; border-radius: var(--radius-sm);
        display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
        background: rgba(241, 245, 249, 0.85); border: 1px solid var(--border-light);
        color: var(--dark); font-weight: 800; overflow: hidden; font-size: 12px;
    }
    .entity-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .entity-main { min-width: 0; }
    .entity-title { color: var(--dark); font-weight: 600; font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .entity-sub { margin-top: 1px; color: var(--gray); font-size: 11px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    .rank-badge {
        width: 20px; height: 20px; border-radius: var(--radius-full);
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 10px; font-weight: 800; flex-shrink: 0;
    }
    .rank-badge.rank-1 { background: linear-gradient(135deg, #F59E0B, #D97706); color: #fff; box-shadow: 0 2px 6px rgba(245, 158, 11, 0.4); }
    .rank-badge.rank-2 { background: linear-gradient(135deg, #94A3B8, #64748B); color: #fff; box-shadow: 0 2px 6px rgba(100, 116, 139, 0.3); }
    .rank-badge.rank-3 { background: linear-gradient(135deg, #B45309, #92400E); color: #fff; box-shadow: 0 2px 6px rgba(180, 83, 9, 0.3); }
    .rank-badge.rank-default { background: rgba(241, 245, 249, 0.85); color: var(--gray); border: 1px solid var(--border-light); }
    [data-theme="dark"] .rank-badge.rank-default { background: rgba(30, 41, 59, 0.7); border-color: rgba(255, 255, 255, 0.08); }

    .ops-empty { padding: 30px 16px; color: var(--gray); text-align: center; font-weight: 500; font-size: 12.5px; }

    @media (max-width: 1500px) {
        .ops-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .ops-grid-main { grid-template-columns: 1fr; }
    }
    @media (max-width: 768px) {
        .ops-kpis { grid-template-columns: 1fr; }
        .ops-chart { height: 240px; padding: 10px; }
    }
</style>
@endsection

@section('content')
<div class="ops-dashboard">
    <section class="ff-page-hero">
        <div class="ff-hero-kicker">
            <i class="fas fa-chart-pie"></i>
            Analytics &amp; Reports
        </div>
        <form action="{{ route('restaurant.analytics.export') }}" method="GET">
            <input type="hidden" name="start_date" value="{{ $startDate instanceof \Carbon\Carbon ? $startDate->format('Y-m-d') : $startDate }}">
            <input type="hidden" name="end_date" value="{{ $endDate instanceof \Carbon\Carbon ? $endDate->format('Y-m-d') : $endDate }}">
            <button class="btn btn-primary"><i class="fas fa-file-excel me-1"></i>Export Report</button>
        </form>
    </section>

    <section class="ff-card ff-filter-card">
        <form action="{{ route('restaurant.analytics.index') }}" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label fw-bold">From</label>
                <input type="date" name="start_date" class="form-control" value="{{ $startDate instanceof \Carbon\Carbon ? $startDate->format('Y-m-d') : $startDate }}">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold">To</label>
                <input type="date" name="end_date" class="form-control" value="{{ $endDate instanceof \Carbon\Carbon ? $endDate->format('Y-m-d') : $endDate }}">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button class="btn btn-primary flex-grow-1"><i class="fas fa-chart-line me-1"></i>Refresh Insights</button>
                <a href="{{ route('restaurant.analytics.index') }}" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </section>

    <section class="ops-kpis">
        @foreach([
            ['Revenue', $currencySymbol.number_format($summary['total_revenue'] ?? 0,$currencyDecimals),'fa-indian-rupee-sign','#10b981'],
            ['Orders', number_format($summary['total_orders'] ?? 0),'fa-bag-shopping','#3b82f6'],
            ['Average Order', $currencySymbol.number_format($summary['avg_order_value'] ?? 0,$currencyDecimals),'fa-receipt','#8b5cf6'],
            ['Customers', number_format($summary['total_customers'] ?? 0),'fa-users','#f59e0b'],
            ['Cancellation', number_format($summary['cancellation_rate'] ?? 0,1).'%','fa-arrow-trend-down','#ef4444'],
        ] as [$label,$value,$icon,$tone])
            <div class="ops-card" style="--tone:{{ $tone }};">
                <div class="ops-icon"><i class="fas {{ $icon }}"></i></div>
                <div>
                    <div class="ops-label">{{ $label }}</div>
                    <div class="ops-value">{{ $value }}</div>
                </div>
            </div>
        @endforeach
    </section>

    <section class="ops-grid-main">
        <div class="ops-panel">
            <div class="ops-panel-head">
                <div>
                    <h3 class="ops-panel-title">Revenue and Order Trend</h3>
                    <div class="ops-muted">Daily performance across the selected period</div>
                </div>
            </div>
            <div class="ops-chart">
                <canvas id="salesChart"></canvas>
            </div>
        </div>
        <div class="ops-panel">
            <div class="ops-panel-head">
                <div>
                    <h3 class="ops-panel-title">Order Health</h3>
                    <div class="ops-muted">Status mix for selected dates</div>
                </div>
            </div>
            <div class="ops-chart">
                <canvas id="statusChart"></canvas>
            </div>
        </div>
    </section>

    <section class="ops-grid-main">
        <div class="ops-panel">
            <div class="ops-panel-head">
                <div>
                    <h3 class="ops-panel-title">Peak Order Hours</h3>
                    <div class="ops-muted">Orders by hour</div>
                </div>
            </div>
            <div class="ops-chart">
                <canvas id="hourlyChart"></canvas>
            </div>
        </div>
        <div class="ops-panel">
            <div class="ops-panel-head">
                <div>
                    <h3 class="ops-panel-title">Popular Items</h3>
                    <div class="ops-muted">Ranked by total orders</div>
                </div>
                <i class="fas fa-trophy text-warning"></i>
            </div>
            <div class="compact-list">
                @forelse($topItems->take(7) as $index => $item)
                    @php($itemImage = $item->image ? App\Services\MediaStorage::url($item->image) : null)
                    <div class="compact-row">
                        <div class="entity-cell">
                            <span class="rank-badge {{ $index === 0 ? 'rank-1' : ($index === 1 ? 'rank-2' : ($index === 2 ? 'rank-3' : 'rank-default')) }}">{{ $index + 1 }}</span>
                            <div class="entity-avatar">
                                @if($itemImage)
                                    <img src="{{ $itemImage }}" alt="{{ $item->name }}">
                                @else
                                    <i class="fas fa-box"></i>
                                @endif
                            </div>
                            <div class="entity-main">
                                <div class="entity-title">{{ $item->name }}</div>
                                <div class="entity-sub">{{ number_format($item->total_orders ?? 0) }} orders</div>
                            </div>
                        </div>
                        <div class="fw-bold" style="color: var(--dark);">{{ $currencySymbol }}{{ number_format($item->final_price,$currencyDecimals) }}</div>
                    </div>
                @empty
                    <div class="ops-empty">No item sales yet.</div>
                @endforelse
            </div>
        </div>
    </section>
</div>
@endsection

@section('scripts')
<script>
const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
const tickColor = isDark ? '#94a3b8' : '#64748b';
const gridColor = isDark ? 'rgba(255, 255, 255, 0.05)' : 'rgba(148, 163, 184, 0.16)';
const common = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { labels: { usePointStyle: true, boxWidth: 8, color: tickColor, font: { family: 'Plus Jakarta Sans', weight: 600, size: 11 } } } },
    scales: {
        x: { grid: { display: false }, ticks: { color: tickColor, font: { family: 'Plus Jakarta Sans', weight: 600, size: 10.5 } } },
        y: { beginAtZero: true, grid: { color: gridColor }, ticks: { color: tickColor, font: { family: 'Plus Jakarta Sans', weight: 600, size: 10.5 } } }
    }
};
new Chart(document.getElementById('salesChart'), {
    type: 'line',
    data: {
        labels: @json($salesLabels),
        datasets: [
            { label: 'Revenue', data: @json($salesData->pluck('revenue')), borderColor: '#7c3aed', backgroundColor: 'rgba(124, 58, 237, .10)', fill: true, tension: .38, pointRadius: 2, yAxisID: 'y' },
            { label: 'Orders', data: @json($salesData->pluck('orders')), borderColor: '#3b82f6', backgroundColor: 'transparent', tension: .38, pointRadius: 2, yAxisID: 'y1' }
        ]
    },
    options: { ...common, interaction: { mode: 'index', intersect: false }, scales: { ...common.scales, y: { ...common.scales.y, ticks: { ...common.scales.y.ticks, callback: v => '{{ $currencySymbol }}' + v } }, y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { color: tickColor } } } }
});
const statuses = @json($statusBreakdown);
const statusColors = @json($statusColors);
new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: { labels: statuses.map(x => String(x.status).replaceAll('_', ' ')), datasets: [{ data: statuses.map(x => x.count), backgroundColor: statuses.map(x => statusColors[x.status] || '#94a3b8'), borderWidth: 0, hoverOffset: 5 }] },
    options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, color: tickColor } } } }
});
const hours = @json($hourlyData);
new Chart(document.getElementById('hourlyChart'), {
    type: 'bar',
    data: { labels: hours.map(x => String(x.hour).padStart(2, '0') + ':00'), datasets: [{ label: 'Orders', data: hours.map(x => x.orders), backgroundColor: 'rgba(124, 58, 237, .78)', borderRadius: 7, borderSkipped: false }] },
    options: common
});
</script>
@endsection
