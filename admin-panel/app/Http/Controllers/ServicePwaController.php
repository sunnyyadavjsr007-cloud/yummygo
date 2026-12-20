<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Banner;
use App\Models\DeliveryArea;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\ParcelOrder;
use App\Models\Restaurant;
use App\Models\Wallet;
use App\Support\GatewayRegistry;
use App\Support\PhoneNumber;
use App\Services\HomeSectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ServicePwaController extends Controller
{
    private const PARCEL_DRAFT_SESSION_KEY = 'pwa_parcel_booking_draft';

    public function grocery(Request $request, HomeSectionService $homeSectionService)
    {
        $stores = Restaurant::query()
            ->where('is_verified', true)
            ->where('service_type', 'grocery')
            ->withCount(['menuItems as approved_items_count' => function ($query) {
                $query->where('is_available', true)
                    ->where(function ($statusQuery) {
                        $statusQuery->whereNull('approval_status')
                            ->orWhere('approval_status', 'approved');
                    });
            }])
            ->when($request->filled('q'), function ($query) use ($request) {
                $search = $request->string('q')->toString();
                $query->where(function ($builder) use ($search) {
                    $builder->where('name', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhereHas('menuItems', function ($itemQuery) use ($search) {
                            $itemQuery->where('is_available', true)
                                ->where(function ($statusQuery) {
                                    $statusQuery->whereNull('approval_status')
                                        ->orWhere('approval_status', 'approved');
                                })
                                ->where(function ($matchQuery) use ($search) {
                                    $matchQuery->where('name', 'like', "%{$search}%")
                                        ->orWhereHas('category', fn ($categoryQuery) => $categoryQuery->where('name', 'like', "%{$search}%"));
                                });
                        });
                });
            })
            ->orderByDesc('is_open')
            ->orderByDesc('rating')
            ->paginate(12);

        $banners = $this->banners('grocery');
        $categories = MenuItem::query()
            ->select('categories.id', 'categories.name', DB::raw('COUNT(menu_items.id) as items_count'))
            ->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->join('restaurants', 'restaurants.id', '=', 'menu_items.restaurant_id')
            ->where('restaurants.service_type', 'grocery')
            ->where('restaurants.is_verified', true)
            ->where('menu_items.is_available', true)
            ->where(function ($query) {
                $query->whereNull('menu_items.approval_status')
                    ->orWhere('menu_items.approval_status', 'approved');
            })
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('categories.name')
            ->limit(12)
            ->get();

        $deals = MenuItem::query()
            ->with(['restaurant:id,name,service_type,is_verified'])
            ->whereHas('restaurant', fn ($query) => $query->where('service_type', 'grocery')->where('is_verified', true))
            ->where('is_available', true)
            ->where(function ($query) {
                $query->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->whereNotNull('discounted_price')
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get();

        $homeSections = $homeSectionService->publicSections(
            $request->filled('lat') ? (float) $request->input('lat') : null,
            $request->filled('lng') ? (float) $request->input('lng') : null,
            100,
            false,
            'grocery',
            'web'
        );

        return view('services.grocery.index', compact('stores', 'banners', 'categories', 'deals', 'homeSections'));
    }

    public function groceryCategories()
    {
        $categories = MenuItem::query()
            ->select('categories.id', 'categories.name', DB::raw('COUNT(menu_items.id) as items_count'))
            ->join('categories', 'categories.id', '=', 'menu_items.category_id')
            ->join('restaurants', 'restaurants.id', '=', 'menu_items.restaurant_id')
            ->where('restaurants.service_type', 'grocery')
            ->where('restaurants.is_verified', true)
            ->where('menu_items.is_available', true)
            ->where(function ($query) {
                $query->whereNull('menu_items.approval_status')
                    ->orWhere('menu_items.approval_status', 'approved');
            })
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('categories.name')
            ->get();

        return view('services.grocery.categories', compact('categories'));
    }

    public function groceryStore(Restaurant $store)
    {
        abort_unless($store->service_type === 'grocery' && $store->is_verified, 404);

        $store->load(['categories.menuItems' => function ($query) {
            $query->where('is_available', true)
                ->where(function ($statusQuery) {
                    $statusQuery->whereNull('approval_status')
                        ->orWhere('approval_status', 'approved');
                })
                ->orderByDesc('is_bestseller')
                ->orderBy('name');
        }]);

        $promos = $store->promos()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('start_date')->orWhere('start_date', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', now());
            })
            ->get();

        return view('services.grocery.store', compact('store', 'promos'));
    }

    public function parcel(Request $request)
    {
        $banners = $this->banners('parcel');
        $bookings = Auth::check()
            ? Order::query()
                ->where('customer_id', Auth::id())
                ->where('service_type', 'parcel')
                ->with('parcelOrder')
                ->latest()
                ->limit(5)
                ->get()
            : collect();

        return view('services.parcel.index', [
            'banners' => $banners,
            'bookings' => $bookings,
            'parcelEnabled' => (string) AppSetting::getValue('parcel_delivery_enabled', '1') !== '0',
            'pricing' => $this->parcelPricing(new Request(['weight_kg' => 2, 'delivery_option' => 'standard'])),
        ]);
    }

    public function parcelCreate()
    {
        abort_unless(Auth::check(), 403);

        return view('services.parcel.address', [
            'addresses' => Auth::user()->addresses()->orderByDesc('is_default')->latest()->get(),
            'parcelEnabled' => (string) AppSetting::getValue('parcel_delivery_enabled', '1') !== '0',
            'draft' => $this->parcelDraft(),
        ]);
    }

    public function parcelPickupStore(Request $request)
    {
        abort_unless(Auth::check(), 403);
        abort_if((string) AppSetting::getValue('parcel_delivery_enabled', '1') === '0', 503, 'Parcel delivery is currently unavailable.');

        $validated = $request->validate([
            'pickup_address' => 'required|string|max:1000',
            'pickup_landmark' => 'nullable|string|max:160',
            'pickup_city' => 'nullable|string|max:120',
            'pickup_lat' => 'nullable|numeric',
            'pickup_lng' => 'nullable|numeric',
        ]);

        $this->updateParcelDraft($validated);

        return redirect()->route('pwa.parcel.drop');
    }

    public function parcelDrop()
    {
        abort_unless(Auth::check(), 403);

        $draft = $this->parcelDraft();
        if (! $this->parcelDraftHas($draft, ['pickup_address'])) {
            return redirect()->route('pwa.parcel.create')->with('error', 'Add pickup address first.');
        }

        return view('services.parcel.drop', [
            'parcelEnabled' => (string) AppSetting::getValue('parcel_delivery_enabled', '1') !== '0',
            'draft' => $draft,
        ]);
    }

    public function parcelDropStore(Request $request)
    {
        abort_unless(Auth::check(), 403);
        abort_if((string) AppSetting::getValue('parcel_delivery_enabled', '1') === '0', 503, 'Parcel delivery is currently unavailable.');

        $draft = $this->parcelDraft();
        if (! $this->parcelDraftHas($draft, ['pickup_address'])) {
            return redirect()->route('pwa.parcel.create')->with('error', 'Add pickup address first.');
        }

        $validated = $request->validate([
            'drop_address' => 'required|string|max:1000',
            'drop_landmark' => 'nullable|string|max:160',
            'drop_city' => 'nullable|string|max:120',
            'drop_lat' => 'nullable|numeric',
            'drop_lng' => 'nullable|numeric',
            'receiver_name' => 'required|string|max:120',
            'receiver_phone' => 'required|string|max:30',
        ]);

        $this->updateParcelDraft($validated);

        return redirect()->route('pwa.parcel.details');
    }

    public function parcelDetails()
    {
        abort_unless(Auth::check(), 403);

        $draft = $this->parcelDraft();
        if (! $this->parcelDraftHas($draft, ['pickup_address', 'drop_address'])) {
            return redirect()->route('pwa.parcel.create')->with('error', 'Add pickup and drop addresses first.');
        }

        return view('services.parcel.details', [
            'parcelEnabled' => (string) AppSetting::getValue('parcel_delivery_enabled', '1') !== '0',
            'draft' => $draft,
        ]);
    }

    public function parcelDetailsStore(Request $request)
    {
        abort_unless(Auth::check(), 403);
        abort_if((string) AppSetting::getValue('parcel_delivery_enabled', '1') === '0', 503, 'Parcel delivery is currently unavailable.');

        $draft = $this->parcelDraft();
        if (! $this->parcelDraftHas($draft, ['pickup_address', 'drop_address'])) {
            return redirect()->route('pwa.parcel.create')->with('error', 'Add pickup and drop addresses first.');
        }

        $validated = $request->validate([
            'package_type' => 'required|string|max:80',
            'weight_band' => 'required|in:0-2,2-5,5-10,10-20',
            'weight_kg' => 'required|numeric|min:0.1|max:20',
            'length_cm' => 'nullable|numeric|min:0',
            'width_cm' => 'nullable|numeric|min:0',
            'height_cm' => 'nullable|numeric|min:0',
            'content' => 'required|string|max:255',
            'is_fragile' => 'nullable|boolean',
            'insurance_requested' => 'nullable|boolean',
            'package_value' => 'nullable|numeric|min:0',
            'special_instruction' => 'nullable|string|max:1000',
        ]);

        $draft = $this->updateParcelDraft($validated + [
            'is_fragile' => $request->boolean('is_fragile'),
            'insurance_requested' => $request->boolean('insurance_requested'),
            'delivery_option' => $draft['delivery_option'] ?? 'standard',
        ]);
        $areaError = $this->parcelAreaError($this->addressPayload($draft, 'pickup'), $this->addressPayload($draft, 'drop'));
        if ($areaError) {
            return back()->withInput()->with('error', $areaError);
        }

        return redirect()->route('pwa.parcel.payment');
    }

    public function parcelPayment()
    {
        abort_unless(Auth::check(), 403);

        $draft = $this->parcelDraft();
        if (! $this->parcelDraftHas($draft, [
            'package_type',
            'weight_kg',
            'content',
            'delivery_option',
            'pickup_address',
            'drop_address',
            'receiver_name',
            'receiver_phone',
        ])) {
            return redirect()->route('pwa.parcel.details')->with('error', 'Complete parcel details first.');
        }

        return view('services.parcel.fare', [
            'parcelEnabled' => (string) AppSetting::getValue('parcel_delivery_enabled', '1') !== '0',
            'draft' => $draft,
            'pricing' => $this->parcelPricing(new Request($draft)),
            'paymentMethods' => $this->parcelPaymentMethods(),
        ]);
    }

    public function parcelStore(Request $request)
    {
        abort_unless(Auth::check(), 403);
        abort_if((string) AppSetting::getValue('parcel_delivery_enabled', '1') === '0', 503, 'Parcel delivery is currently unavailable.');

        $draft = $this->parcelDraft();
        if (! $this->parcelDraftHas($draft, [
            'package_type',
            'weight_kg',
            'content',
            'delivery_option',
            'pickup_address',
            'drop_address',
            'receiver_name',
            'receiver_phone',
        ])) {
            return redirect()->route('pwa.parcel.create')->with('error', 'Complete pickup and drop details first.');
        }

        $payload = array_merge($draft, $request->only(['payment_method', 'notes']));

        $validated = validator($payload, [
            'package_type' => 'required|string|max:80',
            'weight_kg' => 'required|numeric|min:0.1',
            'length_cm' => 'nullable|numeric|min:0',
            'width_cm' => 'nullable|numeric|min:0',
            'height_cm' => 'nullable|numeric|min:0',
            'content' => 'required|string|max:255',
            'delivery_option' => 'required|in:standard,express,same_day',
            'weight_band' => 'nullable|in:0-2,2-5,5-10,10-20',
            'is_fragile' => 'nullable|boolean',
            'insurance_requested' => 'nullable|boolean',
            'package_value' => 'nullable|numeric|min:0',
            'special_instruction' => 'nullable|string|max:1000',
            'pickup_address' => 'required|string|max:1000',
            'pickup_city' => 'nullable|string|max:120',
            'pickup_lat' => 'nullable|numeric',
            'pickup_lng' => 'nullable|numeric',
            'drop_address' => 'required|string|max:1000',
            'drop_city' => 'nullable|string|max:120',
            'drop_lat' => 'nullable|numeric',
            'drop_lng' => 'nullable|numeric',
            'receiver_name' => 'required|string|max:120',
            'receiver_phone' => 'required|string|max:30',
            'payment_method' => 'required|in:cod,wallet,razorpay,stripe,cashfree',
            'notes' => 'nullable|string|max:1000',
        ])->validate();

        $pricing = $this->parcelPricing(new Request($validated));
        $pickup = $this->addressPayload($validated, 'pickup');
        $drop = $this->addressPayload($validated, 'drop');
        $areaError = $this->parcelAreaError($pickup, $drop);
        if ($areaError) {
            return redirect()->route('pwa.parcel.create')->with('error', $areaError);
        }
        $paymentMethod = $validated['payment_method'];
        $paymentError = $this->paymentMethodError($paymentMethod);
        if ($paymentError) {
            return back()->withInput()->with('error', $paymentError);
        }

        DB::beginTransaction();
        try {
            $order = Order::create([
                'service_type' => 'parcel',
                'customer_id' => Auth::id(),
                'restaurant_id' => null,
                'order_type' => 'delivery',
                'items' => [[
                    'name' => $validated['content'],
                    'quantity' => 1,
                    'package_type' => $validated['package_type'],
                    'weight_kg' => (float) $validated['weight_kg'],
                    'total' => $pricing['total'],
                ]],
                'subtotal' => $pricing['subtotal'],
                'delivery_fee' => $pricing['delivery_fee'],
                'platform_fee' => $pricing['platform_fee'],
                'tax' => $pricing['tax'],
                'discount' => 0,
                'total' => $pricing['total'],
                'payment_method' => $paymentMethod,
                'delivery_payment_mode' => in_array($paymentMethod, ['cod', 'cash'], true) ? 'cod' : 'online',
                'payment_status' => $paymentMethod === 'wallet' ? 'success' : 'pending',
                'status' => $paymentMethod === 'wallet' || in_array($paymentMethod, ['cod', 'cash'], true) ? 'pending' : 'payment_pending',
                'customer_name' => Auth::user()->name,
                'customer_phone' => PhoneNumber::normalize((string) Auth::user()->phone),
                'customer_address' => $pickup,
                'delivery_address' => $drop['address'],
                'delivery_lat' => $drop['latitude'],
                'delivery_lng' => $drop['longitude'],
                'delivery_otp' => random_int(1000, 9999),
                'special_instructions' => $this->parcelDriverInstruction($validated),
            ]);

            ParcelOrder::create([
                'order_id' => $order->id,
                'package_type' => $validated['package_type'],
                'weight_kg' => (float) $validated['weight_kg'],
                'length_cm' => $validated['length_cm'] ?? null,
                'width_cm' => $validated['width_cm'] ?? null,
                'height_cm' => $validated['height_cm'] ?? null,
                'content' => $validated['content'],
                'delivery_option' => $validated['delivery_option'],
                'pickup_address' => $pickup,
                'drop_address' => $drop,
                'sender_name' => Auth::user()->name,
                'sender_phone' => PhoneNumber::normalize((string) Auth::user()->phone),
                'receiver_name' => $validated['receiver_name'],
                'receiver_phone' => PhoneNumber::normalize($validated['receiver_phone']),
                'pickup_otp' => random_int(1000, 9999),
                'delivery_otp' => $order->delivery_otp,
                'pricing_breakdown' => $pricing,
            ]);

            if ($paymentMethod === 'wallet') {
                $wallet = Wallet::where('user_id', Auth::id())->lockForUpdate()->first();
                abort_if(! $wallet || $wallet->balance < $pricing['total'], 422, 'Insufficient wallet balance.');
                $wallet->decrement('balance', $pricing['total']);
            }

            DB::commit();

            session()->forget(self::PARCEL_DRAFT_SESSION_KEY);

            return redirect()->route('pwa.parcel.searching', $order)->with('success', 'Parcel booked successfully.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Failed to book parcel: ' . $e->getMessage());
        }
    }

    public function parcelBookings(Request $request)
    {
        abort_unless(Auth::check(), 403);

        $tab = $request->input('tab', 'all');
        $bookings = Order::query()
            ->where('customer_id', Auth::id())
            ->where('service_type', 'parcel')
            ->when($tab === 'ongoing', fn ($query) => $query->whereNotIn('status', ['delivered', 'cancelled']))
            ->when($tab === 'completed', fn ($query) => $query->where('status', 'delivered'))
            ->when($tab === 'cancelled', fn ($query) => $query->where('status', 'cancelled'))
            ->with('parcelOrder')
            ->latest()
            ->paginate(20);

        return view('services.parcel.bookings', compact('bookings'));
    }

    public function parcelTrack(Order $order)
    {
        abort_unless(Auth::check() && (int) $order->customer_id === (int) Auth::id(), 403);
        abort_unless($order->service_type === 'parcel', 404);

        return view('services.parcel.track', [
            'order' => $order->load(['parcelOrder', 'driver']),
        ]);
    }

    public function parcelSearching(Order $order)
    {
        abort_unless(Auth::check() && (int) $order->customer_id === (int) Auth::id(), 403);
        abort_unless($order->service_type === 'parcel', 404);

        return view('services.parcel.searching', [
            'order' => $order->load('parcelOrder'),
        ]);
    }

    public function parcelOrderDetails(Order $order)
    {
        abort_unless(Auth::check() && (int) $order->customer_id === (int) Auth::id(), 403);
        abort_unless($order->service_type === 'parcel', 404);

        return view('services.parcel.order-details', [
            'order' => $order->load(['parcelOrder', 'driver']),
        ]);
    }

    public function parcelSuccess(Order $order)
    {
        abort_unless(Auth::check() && (int) $order->customer_id === (int) Auth::id(), 403);
        abort_unless($order->service_type === 'parcel', 404);

        return view('services.parcel.success', [
            'order' => $order->load('parcelOrder'),
        ]);
    }

    public function parcelCancel(Order $order)
    {
        abort_unless(Auth::check() && (int) $order->customer_id === (int) Auth::id(), 403);
        abort_unless($order->service_type === 'parcel', 404);

        if (! in_array($order->status, ['pending', 'assigned'], true)) {
            return back()->with('error', 'This parcel booking can no longer be cancelled.');
        }

        $order->forceFill(['status' => 'cancelled'])->save();

        return redirect()->route('pwa.parcel.bookings')->with('success', 'Parcel booking cancelled.');
    }

    public function parcelHelp()
    {
        $questions = collect(json_decode((string) AppSetting::getValue('parcel_help_questions', '[]'), true) ?: [])
            ->filter(fn ($question) => ($question['is_active'] ?? true))
            ->values();

        return view('services.parcel.help', compact('questions'));
    }

    public function parcelRate()
    {
        $hasRoute = request()->filled(['pickup_lat', 'pickup_lng', 'drop_lat', 'drop_lng']);

        return view('services.parcel.rate', [
            'pricing' => $hasRoute ? $this->parcelPricing(request()) : null,
            'hasRoute' => $hasRoute,
        ]);
    }

    public function parcelBulk()
    {
        return view('services.parcel.bulk');
    }

    private function banners(string $serviceType)
    {
        return Banner::query()
            ->where('is_active', true)
            ->where(function ($query) use ($serviceType) {
                $query->whereNull('service_type')->orWhere('service_type', $serviceType);
            })
            ->where(function ($query) {
                $query->whereNull('start_date')->orWhere('start_date', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', now());
            })
            ->orderBy('display_order')
            ->get();
    }

    private function parcelPricing(Request $request): array
    {
        $maxWeight = max(0.1, (float) AppSetting::getValue('parcel_max_weight_kg', 30));
        $weight = min($maxWeight, max(0.1, (float) $request->input('weight_kg', 2)));
        $option = $request->input('delivery_option', 'standard');
        $base = (float) AppSetting::getValue('parcel_base_fare', 0);
        $weightCharge = round($weight * (float) AppSetting::getValue('parcel_weight_rate_per_kg', 0), 2);
        $distanceKm = $this->parcelDistanceKm($request);
        $distanceCharge = $this->parcelDistanceCharge($distanceKm);
        $optionCharge = match ($option) {
            'express' => (float) AppSetting::getValue('parcel_express_fee', 0),
            'same_day' => (float) AppSetting::getValue('parcel_same_day_fee', 0),
            default => (float) AppSetting::getValue('parcel_standard_fee', 0),
        };
        $fragileCharge = $request->boolean('is_fragile') ? (float) AppSetting::getValue('parcel_fragile_fee', 0) : 0.0;
        $insurance = $request->boolean('insurance_requested') ? (float) AppSetting::getValue('parcel_insurance_fee', 0) : 0.0;
        $platformFee = (float) AppSetting::getValue('parcel_platform_fee', 0);
        $subtotal = $base + $weightCharge + $distanceCharge + $optionCharge + $fragileCharge + $insurance;
        $tax = round($subtotal * ((float) AppSetting::getValue('parcel_tax_rate', 0) / 100), 2);

        return [
            'base_fare' => $base,
            'billable_weight_kg' => $weight,
            'weight_charge' => $weightCharge,
            'distance_km' => $distanceKm,
            'distance_charge' => $distanceCharge,
            'delivery_option_charge' => $optionCharge,
            'fragile_charge' => $fragileCharge,
            'insurance' => $insurance,
            'subtotal' => round($subtotal, 2),
            'breakdown' => $this->pricingBreakdown([
                'Base Fare' => $base,
                'Weight Charge' => $weightCharge,
                'Distance Charge' => $distanceCharge,
                'Delivery Option Charge' => $optionCharge,
                'Fragile Handling' => $fragileCharge,
                'Insurance' => $insurance,
                'Platform Fee' => $platformFee,
                'Tax' => $tax,
            ]),
            'delivery_fee' => round($optionCharge + $weightCharge + $distanceCharge, 2),
            'platform_fee' => $platformFee,
            'tax' => $tax,
            'total' => round($subtotal + $platformFee + $tax, 2),
        ];
    }

    private function pricingBreakdown(array $charges): array
    {
        $rows = [];
        foreach ($charges as $label => $amount) {
            $amount = round((float) $amount, 2);
            if ($amount > 0) {
                $rows[] = [
                    'label' => $label,
                    'amount' => $amount,
                ];
            }
        }

        return $rows;
    }

    private function parcelDistanceKm(Request $request): ?float
    {
        foreach (['pickup_lat', 'pickup_lng', 'drop_lat', 'drop_lng'] as $key) {
            if (! is_numeric($request->input($key))) {
                return null;
            }
        }

        $lat1 = (float) $request->input('pickup_lat');
        $lng1 = (float) $request->input('pickup_lng');
        $lat2 = (float) $request->input('drop_lat');
        $lng2 = (float) $request->input('drop_lng');
        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);
        $angle = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lngDelta / 2) ** 2;

        return round(6371 * 2 * atan2(sqrt($angle), sqrt(1 - $angle)), 2);
    }

    private function parcelDistanceCharge(?float $distanceKm): float
    {
        if ($distanceKm === null || $distanceKm <= 0) {
            return 0.0;
        }

        $parcelRate = (float) AppSetting::getValue('parcel_distance_rate_per_km', 0);
        if ($parcelRate > 0) {
            return round($distanceKm * $parcelRate, 2);
        }

        return 0.0;
    }

    private function parcelPaymentMethods(): array
    {
        $methods = [];

        if (filter_var(AppSetting::getValue('cod_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            $methods['cod'] = ['Cash on Delivery', 'Pay with cash when the parcel is delivered'];
        }

        $methods['wallet'] = ['Wallet', 'Use your existing wallet balance'];

        if (filter_var(AppSetting::getValue('payment_gateway_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            $customerGateways = GatewayRegistry::customerSelectablePaymentProviders();
            $enabledGateways = collect(json_decode((string) AppSetting::getValue('enabled_payment_gateways', '[]'), true) ?: [])
                ->map(fn ($gateway) => strtolower((string) $gateway))
                ->filter(fn ($gateway) => array_key_exists($gateway, $customerGateways))
                ->unique()
                ->values();

            if ($enabledGateways->isEmpty()) {
                $fallbackGateway = strtolower((string) AppSetting::getValue('payment_gateway_provider', 'razorpay'));
                if (array_key_exists($fallbackGateway, $customerGateways)) {
                    $enabledGateways->push($fallbackGateway);
                }
            }

            foreach ($enabledGateways as $gateway) {
                $methods[$gateway] = [$customerGateways[$gateway], 'Pay securely with '.$customerGateways[$gateway]];
            }
        }

        return $methods;
    }

    private function paymentMethodError(string $paymentMethod): ?string
    {
        if (! array_key_exists($paymentMethod, $this->parcelPaymentMethods())) {
            return 'This payment method is disabled by admin settings.';
        }

        return null;
    }

    private function parcelDriverInstruction(array $data): ?string
    {
        $instructions = [];

        if (! empty($data['is_fragile'])) {
            $instructions[] = 'Fragile parcel: handle with extra care during pickup and delivery.';
        }

        foreach (['special_instruction', 'notes'] as $key) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value !== '') {
                $instructions[] = $value;
            }
        }

        return $instructions ? implode("\n", array_unique($instructions)) : null;
    }


    private function addressPayload(array $data, string $prefix): array
    {
        return [
            'address' => $data["{$prefix}_address"] ?? null,
            'city' => $data["{$prefix}_city"] ?? null,
            'latitude' => $data["{$prefix}_lat"] ?? null,
            'longitude' => $data["{$prefix}_lng"] ?? null,
        ];
    }

    private function parcelAreaError(array $pickup, array $drop): ?string
    {
        foreach (['Pickup' => $pickup, 'Drop' => $drop] as $label => $address) {
            if (! is_numeric($address['latitude'] ?? null) || ! is_numeric($address['longitude'] ?? null)) {
                return "{$label} address needs a map-selected location before booking.";
            }

            $inside = DeliveryArea::query()
                ->active()
                ->get()
                ->contains(fn (DeliveryArea $area) => $area->containsPoint((float) $address['latitude'], (float) $address['longitude']));

            if (! $inside) {
                return "{$label} address is outside the active delivery service area.";
            }
        }

        return null;
    }

    private function parcelDraft(): array
    {
        return session(self::PARCEL_DRAFT_SESSION_KEY, []);
    }

    private function updateParcelDraft(array $data): array
    {
        $draft = array_merge($this->parcelDraft(), $data);
        session([self::PARCEL_DRAFT_SESSION_KEY => $draft]);

        return $draft;
    }

    private function parcelDraftHas(array $draft, array $keys): bool
    {
        foreach ($keys as $key) {
            if (! filled($draft[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }
}
