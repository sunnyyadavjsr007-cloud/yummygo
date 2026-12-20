<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payout;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $selectedPeriod = in_array((int) $request->query('period', 30), [7, 30, 90], true)
            ? (int) $request->query('period', 30)
            : 30;

        $periodStart = now()->subDays($selectedPeriod - 1)->startOfDay();
        $prevPeriodStart = now()->subDays(($selectedPeriod * 2) - 1)->startOfDay();
        $prevPeriodEnd = $periodStart->copy()->subSecond();

        $deliveryMinutesExpression = $this->deliveryMinutesExpression();

        // Core Marketplace KPIs (preserved + HyperCom-aligned)
        $totalRevenue = (float) Order::where('status', 'delivered')->sum('total');
        $totalOrders = Order::count();
        $deliveredOrdersCount = Order::where('status', 'delivered')->count();
        $cancelledOrdersCount = Order::whereIn('status', ['cancelled', 'refunded'])->count();
        $activeOrdersCount = Order::whereNotIn('status', ['delivered', 'cancelled', 'refunded'])->count();
        $totalRestaurants = Restaurant::count();
        $activeRestaurants = Restaurant::where('is_open', true)->count();
        $totalUsers = User::whereHas('roles', function ($q) {
            $q->where('name', 'customer');
        })->count();
        $totalDrivers = User::role('delivery_partner')->count();
        $successRate = $totalOrders > 0 ? round(($deliveredOrdersCount / $totalOrders) * 100, 1) : 0;
        $cancellationRate = $totalOrders > 0 ? round(($cancelledOrdersCount / $totalOrders) * 100, 1) : 0;
        $avgDeliveryTime = (float) Order::whereNotNull('delivered_at')
            ->avg(DB::raw($deliveryMinutesExpression)) ?: 0;

        // Today Strip (matching HyperCom's 4 Today KPI tiles)
        $todayRevenue = (float) Order::where('status', 'delivered')
            ->whereDate('created_at', today())
            ->sum('total');
        $todayOrders = Order::whereDate('created_at', today())->count();
        $todayRefunded = Order::where('status', 'refunded')
            ->whereDate('created_at', today())
            ->count();
        $todayCancelled = Order::where('status', 'cancelled')
            ->whereDate('created_at', today())
            ->count();

        // Period-scoped Trends (Revenue, Orders, Net Commission)
        $periodRevenue = (float) Order::where('status', 'delivered')
            ->where('created_at', '>=', $periodStart)
            ->sum('total');
        $prevRevenue = (float) Order::where('status', 'delivered')
            ->whereBetween('created_at', [$prevPeriodStart, $prevPeriodEnd])
            ->sum('total');

        $periodOrders = Order::where('created_at', '>=', $periodStart)->count();
        $prevOrders = Order::whereBetween('created_at', [$prevPeriodStart, $prevPeriodEnd])->count();

        $totalCommission = (float) Order::where('status', 'delivered')
            ->selectRaw('COALESCE(SUM(COALESCE(admin_commission, 0) + COALESCE(platform_commission, 0)), 0) as total_comm')
            ->value('total_comm');
        $periodCommission = (float) Order::where('status', 'delivered')
            ->where('created_at', '>=', $periodStart)
            ->selectRaw('COALESCE(SUM(COALESCE(admin_commission, 0) + COALESCE(platform_commission, 0)), 0) as total_comm')
            ->value('total_comm');
        $prevCommission = (float) Order::where('status', 'delivered')
            ->whereBetween('created_at', [$prevPeriodStart, $prevPeriodEnd])
            ->selectRaw('COALESCE(SUM(COALESCE(admin_commission, 0) + COALESCE(platform_commission, 0)), 0) as total_comm')
            ->value('total_comm');

        $trends = [
            'revenue' => $this->trendMeta($periodRevenue, $prevRevenue),
            'orders' => $this->trendMeta($periodOrders, $prevOrders),
            'commission' => $this->trendMeta($periodCommission, $prevCommission),
        ];

        // Additional HyperCom-required KPI cards (Catalog Products, Pending Payouts, Low Stock)
        $catalogProductsCount = Schema::hasTable('menu_items') ? MenuItem::count() : 0;
        $lowStockCount = Schema::hasTable('menu_items')
            ? MenuItem::where('track_inventory', true)->where('stock_quantity', '<=', 5)->count()
            : 0;
        $pendingPayoutsAmount = Schema::hasTable('payouts')
            ? (float) Payout::where('status', 'pending')->sum('amount')
            : 0.0;
        $pendingPayoutsCount = Schema::hasTable('payouts')
            ? Payout::where('status', 'pending')->count()
            : 0;

        // Order Funnel (matching HyperCom right-side funnel panel)
        $orderFunnel = [
            [
                'stage' => 'Pending & Confirmed',
                'count' => Order::whereIn('status', ['pending', 'confirmed'])->where('created_at', '>=', $periodStart)->count(),
                'icon' => 'fa-clock',
                'color' => '#435ebe',
            ],
            [
                'stage' => 'Preparing & Ready',
                'count' => Order::whereIn('status', ['preparing', 'ready_for_pickup'])->where('created_at', '>=', $periodStart)->count(),
                'icon' => 'fa-fire-burner',
                'color' => '#f59e0b',
            ],
            [
                'stage' => 'Out for Delivery',
                'count' => Order::whereIn('status', ['reached_pickup', 'picked_up', 'on_the_way'])->where('created_at', '>=', $periodStart)->count(),
                'icon' => 'fa-motorcycle',
                'color' => '#0ea5e9',
            ],
            [
                'stage' => 'Delivered',
                'count' => Order::where('status', 'delivered')->where('created_at', '>=', $periodStart)->count(),
                'icon' => 'fa-circle-check',
                'color' => '#10b981',
            ],
        ];

        $serviceStats = collect(['food' => 'Food Delivery', 'grocery' => 'Hyperdash', 'parcel' => 'Parcel Delivery'])
            ->map(function (string $label, string $serviceType) {
                $orders = Order::query()->where('service_type', $serviceType);
                $stores = in_array($serviceType, ['food', 'grocery'], true)
                    ? Restaurant::query()->where('service_type', $serviceType)
                    : null;

                return [
                    'label' => $label,
                    'orders' => (clone $orders)->count(),
                    'active_orders' => (clone $orders)->whereNotIn('status', ['delivered', 'cancelled', 'refunded'])->count(),
                    'revenue' => (float) (clone $orders)->where('status', 'delivered')->sum('total'),
                    'stores' => $stores ? (clone $stores)->count() : null,
                    'active_stores' => $stores ? (clone $stores)->where('is_open', true)->count() : null,
                ];
            });

        $serviceLiveStats = collect(['food' => 'Food', 'grocery' => 'Hyperdash', 'parcel' => 'Parcel'])
            ->map(function (string $label, string $serviceType) {
                $orders = Order::query()->where('service_type', $serviceType);

                return [
                    'label' => $label,
                    'live' => (clone $orders)->whereNotIn('status', ['delivered', 'cancelled', 'refunded'])->count(),
                    'pickup' => (clone $orders)->whereIn('status', ['ready_for_pickup', 'reached_pickup', 'picked_up'])->count(),
                    'on_the_way' => (clone $orders)->where('status', 'on_the_way')->count(),
                    'delivered' => (clone $orders)->where('status', 'delivered')->count(),
                ];
            });

        // Daily revenue for chart (respects selectedPeriod)
        $dailyRevenue = Order::where('status', 'delivered')
            ->whereDate('created_at', '>=', $periodStart)
            ->select(DB::raw('DATE(created_at) as date'), DB::raw('SUM(total) as revenue'))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Recent orders
        $recentOrders = Order::with(['restaurant', 'customer'])
            ->latest()
            ->limit(10)
            ->get();

        // Top restaurants
        $topRestaurants = Restaurant::withCount('orders')
            ->withSum('orders as revenue', 'total')
            ->orderBy('revenue', 'desc')
            ->limit(5)
            ->get();

        $topDrivers = $this->topDrivers();

        return view('admin.dashboard', compact(
            'selectedPeriod',
            'totalRevenue', 'totalOrders', 'totalRestaurants', 'totalUsers',
            'dailyRevenue', 'recentOrders', 'topRestaurants', 'deliveredOrdersCount',
            'cancelledOrdersCount', 'activeOrdersCount', 'activeRestaurants',
            'totalDrivers', 'successRate', 'cancellationRate', 'avgDeliveryTime',
            'todayRevenue', 'todayOrders', 'todayRefunded', 'todayCancelled',
            'totalCommission', 'catalogProductsCount', 'lowStockCount',
            'pendingPayoutsAmount', 'pendingPayoutsCount', 'trends', 'orderFunnel',
            'topDrivers', 'serviceStats', 'serviceLiveStats'
        ));
    }

    private function trendMeta(float|int $current, float|int $previous): array
    {
        if ($previous <= 0) {
            return [
                'direction' => $current > 0 ? 'up' : 'flat',
                'percent' => $current > 0 ? 100 : 0,
            ];
        }
        $delta = (($current - $previous) / $previous) * 100;

        return [
            'direction' => $delta > 0.5 ? 'up' : ($delta < -0.5 ? 'down' : 'flat'),
            'percent' => round(abs($delta), 1),
        ];
    }

    private function deliveryMinutesExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? '((julianday(delivered_at) - julianday(created_at)) * 24 * 60)'
            : 'TIMESTAMPDIFF(MINUTE, created_at, delivered_at)';
    }

    private function topDrivers()
    {
        $driverStats = Order::query()
            ->join('model_has_roles', function ($join) {
                $join->on('orders.driver_id', '=', 'model_has_roles.model_id')
                    ->where('model_has_roles.model_type', User::class);
            })
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->where('roles.name', 'delivery_partner')
            ->where('orders.status', 'delivered')
            ->whereNotNull('orders.driver_id')
            ->select('orders.driver_id')
            ->selectRaw('COUNT(*) as delivered_orders_count')
            ->groupBy('orders.driver_id')
            ->orderByDesc('delivered_orders_count')
            ->limit(5)
            ->get();

        $driverIds = $driverStats->pluck('driver_id')->map(fn ($id) => (int) $id);
        $driversById = User::whereIn('id', $driverIds)->get()->keyBy('id');
        $ratingAverages = $driverIds->isEmpty()
            ? collect()
            : Order::query()
                ->whereIn('driver_id', $driverIds)
                ->select('driver_id')
                ->selectRaw('AVG(driver_rating) as driver_rating_average')
                ->groupBy('driver_id')
                ->pluck('driver_rating_average', 'driver_id');

        $topDrivers = $driverStats
            ->map(function ($stats) use ($driversById, $ratingAverages) {
                $driver = $driversById->get((int) $stats->driver_id);

                if (! $driver) {
                    return null;
                }

                $driver->setAttribute('delivered_orders_count', (int) $stats->delivered_orders_count);
                $driver->setAttribute('driver_rating_average', $ratingAverages->get($driver->id));

                return $driver;
            })
            ->filter()
            ->values();

        if ($topDrivers->count() >= 5) {
            return $topDrivers;
        }

        $fallbackDrivers = User::role('delivery_partner')
            ->whereNotIn('id', $topDrivers->pluck('id'))
            ->orderBy('name')
            ->limit(5 - $topDrivers->count())
            ->get()
            ->each(function (User $driver) {
                $driver->setAttribute('delivered_orders_count', 0);
                $driver->setAttribute('driver_rating_average', null);
            });

        return $topDrivers->concat($fallbackDrivers)->values();
    }
}
