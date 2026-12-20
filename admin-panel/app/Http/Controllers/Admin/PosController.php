<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Category;
use App\Models\CommissionSetting;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\TaxSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(Request $request): View
    {
        $serviceType = $request->input('service_type', 'all');
        $storeId = $request->integer('store_id') ?: null;
        $mode = $request->input('mode', 'terminal');

        $storesQuery = Restaurant::query()
            ->when(in_array($serviceType, ['food', 'grocery'], true), fn ($query) => $query->where('service_type', $serviceType))
            ->orderBy('name');

        $stores = (clone $storesQuery)->get(['id', 'name', 'service_type', 'is_open', 'address', 'latitude', 'longitude']);
        $activeStore = $storeId ? Restaurant::find($storeId) : $stores->first();

        // Orders base query for analytics
        $orders = Order::query()
            ->with(['restaurant', 'customer'])
            ->where('order_processing_type', 'pos')
            ->when(in_array($serviceType, ['food', 'grocery'], true), fn ($query) => $query->where('service_type', $serviceType))
            ->when($storeId, fn ($query) => $query->where('restaurant_id', $storeId));

        $summaryBase = clone $orders;
        $todayBase = (clone $orders)->whereDate('created_at', today());

        $summary = [
            'total_orders' => (clone $summaryBase)->count(),
            'total_revenue' => (float) (clone $summaryBase)->sum('total'),
            'today_orders' => (clone $todayBase)->count(),
            'today_revenue' => (float) (clone $todayBase)->sum('total'),
            'cash_revenue' => (float) (clone $summaryBase)->whereIn('payment_method', ['cash', 'cod'])->sum('total'),
            'online_revenue' => (float) (clone $summaryBase)->whereNotIn('payment_method', ['cash', 'cod'])->sum('total'),
        ];

        $dailySales = (clone $orders)
            ->whereDate('created_at', '>=', now()->subDays(13))
            ->selectRaw('DATE(created_at) as date, COUNT(*) as orders_count, SUM(total) as revenue')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $topStores = Restaurant::query()
            ->withCount(['orders as pos_orders_count' => fn ($query) => $query->where('order_processing_type', 'pos')])
            ->withSum(['orders as pos_revenue' => fn ($query) => $query->where('order_processing_type', 'pos')], 'total')
            ->when(in_array($serviceType, ['food', 'grocery'], true), fn ($query) => $query->where('service_type', $serviceType))
            ->orderByDesc('pos_revenue')
            ->limit(8)
            ->get();

        $recentOrders = (clone $orders)->latest()->limit(25)->get();

        // Load catalog for active store in terminal mode
        $products = collect();
        $categories = collect();
        if ($activeStore) {
            $products = MenuItem::query()
                ->with(['category', 'brand'])
                ->where('restaurant_id', $activeStore->id)
                ->where('is_available', true)
                ->where(function ($query) {
                    $query->whereNull('approval_status')->orWhere('approval_status', 'approved');
                })
                ->orderBy('name')
                ->get();

            $categories = Category::query()
                ->where('restaurant_id', $activeStore->id)
                ->where('is_active', true)
                ->orderBy('display_order')
                ->orderBy('name')
                ->get();
        }

        // Receipt order if requested
        $receiptOrder = null;
        if ($request->filled('receipt')) {
            $receiptOrder = Order::query()
                ->where('order_processing_type', 'pos')
                ->with(['orderItems.menuItem', 'restaurant'])
                ->find($request->integer('receipt'));
        }

        return view('admin.pos.index', compact(
            'serviceType',
            'storeId',
            'mode',
            'summary',
            'dailySales',
            'topStores',
            'recentOrders',
            'stores',
            'activeStore',
            'products',
            'categories',
            'receiptOrder'
        ));
    }

    public function storeProducts(Restaurant $restaurant): JsonResponse
    {
        $products = MenuItem::query()
            ->with(['category', 'brand'])
            ->where('restaurant_id', $restaurant->id)
            ->where('is_available', true)
            ->where(function ($query) {
                $query->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->orderBy('name')
            ->get()
            ->map(fn ($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'category_id' => $product->category_id,
                'category' => $product->category?->name ?: 'Uncategorised',
                'price' => (float) $product->final_price,
                'track_inventory' => (bool) $product->track_inventory,
                'stock_quantity' => (int) ($product->stock_quantity ?? 0),
                'image_url' => $product->image_url,
            ]);

        $categories = Category::query()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('display_order')
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'restaurant' => [
                'id' => $restaurant->id,
                'name' => $restaurant->name,
                'address' => $restaurant->address,
                'is_open' => (bool) $restaurant->is_open,
                'service_type' => $restaurant->service_type,
            ],
            'products' => $products,
            'categories' => $categories,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'restaurant_id' => 'required|integer|exists:restaurants,id',
            'customer_name' => 'nullable|string|max:120',
            'customer_phone' => 'nullable|string|max:40',
            'payment_method' => 'required|in:cash,card,upi,wallet,split',
            'discount_amount' => 'nullable|numeric|min:0|max:999999',
            'paid_cash' => 'nullable|numeric|min:0|max:999999',
            'paid_card' => 'nullable|numeric|min:0|max:999999',
            'paid_upi' => 'nullable|numeric|min:0|max:999999',
            'paid_wallet' => 'nullable|numeric|min:0|max:999999',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|exists:menu_items,id',
            'items.*.quantity' => 'required|integer|min:0|max:999',
        ]);

        $restaurant = Restaurant::findOrFail($validated['restaurant_id']);

        if (! $restaurant->is_open) {
            return back()->withErrors(['pos' => 'Store is marked as closed. Set store to open or select an active store to process POS orders.'])->withInput();
        }

        $order = DB::transaction(function () use ($validated, $restaurant) {
            $selected = collect($validated['items'])
                ->filter(fn ($item) => (int) ($item['quantity'] ?? 0) > 0)
                ->values();

            if ($selected->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Select at least one product.']);
            }

            $subtotal = 0.0;
            $orderItems = [];

            foreach ($selected as $item) {
                $menuItem = MenuItem::whereKey($item['id'])->lockForUpdate()->firstOrFail();
                if ((int) $menuItem->restaurant_id !== (int) $restaurant->id) {
                    throw ValidationException::withMessages(['items' => 'Invalid product for this store.']);
                }

                if (! $menuItem->is_available || ($menuItem->approval_status && $menuItem->approval_status !== 'approved')) {
                    throw ValidationException::withMessages(['items' => "{$menuItem->name} is not available."]);
                }

                if (! $menuItem->hasInventoryAvailable((int) $item['quantity'])) {
                    throw ValidationException::withMessages(['items' => "{$menuItem->name} has only " . (int) ($menuItem->stock_quantity ?? 0) . ' left.']);
                }

                $unitPrice = (float) $menuItem->final_price;
                $lineTotal = $unitPrice * (int) $item['quantity'];
                $subtotal += $lineTotal;
                $orderItems[] = [
                    'id' => $menuItem->id,
                    'name' => $menuItem->name,
                    'price' => $unitPrice,
                    'quantity' => (int) $item['quantity'],
                    'selected_variant' => null,
                    'selected_add_ons' => [],
                    'total' => $lineTotal,
                    'category_tax_rate' => (float) ($menuItem->category?->tax_rate ?? 0),
                    'category_commission_rate' => (float) ($menuItem->category?->commission_rate ?? 0),
                ];
            }

            $discount = min((float) ($validated['discount_amount'] ?? 0), $subtotal);
            $taxableSubtotal = max(0, round($subtotal - $discount, 2));
            $tax = round((float) TaxSetting::calculateTax($taxableSubtotal, 0), 2);
            $posCommission = CommissionSetting::calculate(CommissionSetting::POS, $taxableSubtotal, 0);
            $total = round($taxableSubtotal + $tax, 2);
            $customerName = $validated['customer_name'] ?: 'Walk-in Customer';
            $customerPhone = $validated['customer_phone'] ?: (auth()->user()->phone ?: '0000000000');
            $paymentBreakdown = collect([
                'cash' => round((float) ($validated['paid_cash'] ?? 0), 2),
                'card' => round((float) ($validated['paid_card'] ?? 0), 2),
                'upi' => round((float) ($validated['paid_upi'] ?? 0), 2),
                'wallet' => round((float) ($validated['paid_wallet'] ?? 0), 2),
            ])->filter(fn ($amount) => $amount > 0);

            if ($validated['payment_method'] === 'split') {
                if (abs($paymentBreakdown->sum() - $total) >= 0.05) {
                    throw ValidationException::withMessages(['payment_method' => 'Split payment total must match the bill total.']);
                }
            }

            if ($validated['payment_method'] !== 'split') {
                $paymentBreakdown = collect([$validated['payment_method'] => $total]);
            }

            $paymentNote = $paymentBreakdown
                ->map(fn ($amount, $method) => strtoupper((string) $method).': '.number_format((float) $amount, AppSetting::currencyDecimals(), '.', ''))
                ->implode(', ');
            $notes = trim((string) ($validated['notes'] ?? ''));
            $specialInstructions = trim('Created from Admin POS terminal. Payment: '.$paymentNote.($notes !== '' ? '. Note: '.$notes : ''));

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'service_type' => in_array($restaurant->service_type, ['food', 'grocery'], true) ? $restaurant->service_type : 'food',
                'customer_id' => auth()->id(),
                'restaurant_id' => $restaurant->id,
                'order_type' => 'takeaway',
                'order_processing_type' => 'pos',
                'items' => $orderItems,
                'subtotal' => $subtotal,
                'delivery_fee' => 0,
                'platform_fee' => 0,
                'tax' => $tax,
                'discount' => $discount,
                'total' => $total,
                'payment_method' => $validated['payment_method'],
                'delivery_payment_mode' => in_array($validated['payment_method'], ['cash'], true) ? 'cod' : 'online',
                'payment_status' => 'success',
                'status' => 'delivered',
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'customer_address' => [
                    'name' => $customerName,
                    'address' => 'POS sale at ' . $restaurant->name,
                    'phone' => $customerPhone,
                    'latitude' => $restaurant->latitude,
                    'longitude' => $restaurant->longitude,
                ],
                'delivery_address' => 'POS sale at ' . $restaurant->name,
                'delivery_lat' => $restaurant->latitude,
                'delivery_lng' => $restaurant->longitude,
                'restaurant_earning' => max(0, $taxableSubtotal - $posCommission),
                'platform_commission' => $posCommission,
                'restaurant_commission_type' => CommissionSetting::getCalculationType(CommissionSetting::POS),
                'restaurant_commission_value' => CommissionSetting::getRate(CommissionSetting::POS),
                'delivered_at' => now(),
                'confirmed_at' => now(),
                'ready_at' => now(),
                'special_instructions' => $specialInstructions,
            ]);

            foreach ($orderItems as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'menu_item_id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['price'],
                    'total_price' => $item['total'],
                    'selected_variant' => null,
                    'selected_add_ons' => [],
                ]);
                MenuItem::whereKey($item['id'])->lockForUpdate()->first()?->consumeInventory((int) $item['quantity']);
            }

            return $order;
        });

        return redirect()
            ->route('admin.pos.index', ['receipt' => $order->id, 'store_id' => $restaurant->id, 'mode' => 'terminal'])
            ->with('success', "POS order #{$order->order_number} created successfully.");
    }
}

