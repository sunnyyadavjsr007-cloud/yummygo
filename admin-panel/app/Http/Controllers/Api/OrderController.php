<?php

// app/Http/Controllers/Api/OrderController.php

namespace App\Http\Controllers\Api;

use App\Events\NewOrderEvent;
use App\Helpers\FirebaseHelper;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\AppSetting;
use App\Models\AssistantSession;
use App\Models\DeliveryChargeSetting;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderCancellationLimit;
use App\Models\OrderItem;
use App\Models\PaymentAttempt;
use App\Models\RefundPolicy;
use App\Models\Restaurant;
use App\Models\RestaurantStaff;
use App\Models\Review;
use App\Models\TaxSetting;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Notifications\AppDatabaseNotification;
use App\Services\GoogleMapsEtaService;
use App\Services\DeliveryAreaResolver;
use App\Services\AssistantUsageService;
use App\Services\MediaStorage;
use App\Services\OrderReleaseService;
use App\Services\OrderPaymentService;
use App\Services\OrderStatusPushService;
use App\Services\PrinterService;
use App\Services\PromotionEngineService;
use App\Services\RefundService;
use App\Services\SaverPassService;
use App\Services\ScratchCardService;
use App\Support\GatewayRegistry;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    protected $refundService;

    public function __construct(RefundService $refundService)
    {
        $this->refundService = $refundService;
    }

    /**
     * Base (pre variant/add-on) unit price for a menu item, dropping to the
     * customer's locked Saver Pass price when the item is covered by an active
     * pass.
     */
    private function saverPassBasePrice(MenuItem $menuItem, ?\App\Models\SaverPass $pass): float
    {
        $locked = app(SaverPassService::class)->lockedUnitPrice($pass, $menuItem);

        return $locked ?? (float) $menuItem->getFinalPriceAttribute();
    }

    /**
     * Geofence for delivery orders: the drop-off point must sit inside an active delivery area (when any are defined)
     * and within the store's own delivery radius. Returns an error response, or null when delivery is possible.
     */
    /** A saved address carries its pinned coordinates; use them for fees, geofencing and the order record. */
    private function hydrateDeliveryCoordinates(Request $request): void
    {
        if ($request->filled('delivery_lat') && $request->filled('delivery_lng')) {
            return;
        }
        if (! $request->filled('delivery_address_id')) {
            return;
        }
        $address = Address::where('user_id', auth()->id())->find($request->input('delivery_address_id'));
        if ($address && $address->latitude !== null && $address->longitude !== null) {
            $request->merge(['delivery_lat' => (float) $address->latitude, 'delivery_lng' => (float) $address->longitude]);
        }
    }

    private function deliveryLocationError(Request $request, Restaurant $restaurant, string $orderType): ?\Illuminate\Http\JsonResponse
    {
        if ($orderType !== 'delivery') {
            return null;
        }

        $lat = $request->filled('delivery_lat') ? (float) $request->input('delivery_lat') : null;
        $lng = $request->filled('delivery_lng') ? (float) $request->input('delivery_lng') : null;
        if (($lat === null || $lng === null) && $request->filled('delivery_address_id')) {
            $address = Address::find($request->input('delivery_address_id'));
            if ($address && $address->latitude !== null && $address->longitude !== null) {
                $lat = (float) $address->latitude;
                $lng = (float) $address->longitude;
            }
        }

        $areasDefined = \App\Models\DeliveryArea::active()->exists();
        if ($lat === null || $lng === null) {
            return response()->json(['success' => false, 'message' => 'Please pin your exact delivery location on the map.'], 422);
        }

        $notServed = response()->json(['success' => false, 'message' => "We don't deliver to this location yet."], 422);

        if ($areasDefined) {
            $inside = \App\Models\DeliveryArea::active()->get()->contains(fn ($area) => $area->containsPoint($lat, $lng));
            if (! $inside) {
                return $notServed;
            }
        }

        $radius = (float) ($restaurant->delivery_radius ?: 0);
        if ($radius > 0 && $restaurant->latitude !== null && $restaurant->longitude !== null) {
            $dLat = deg2rad((float) $restaurant->latitude - $lat);
            $dLng = deg2rad($lng - (float) $restaurant->longitude);
            $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad((float) $restaurant->latitude)) * sin($dLng / 2) ** 2;
            $km = 6371.0 * 2 * atan2(sqrt($h), sqrt(max(0.0, 1 - $h)));
            if ($km > $radius) {
                return response()->json(['success' => false, 'message' => 'This store does not deliver to your location.'], 422);
            }
        }

        return null;
    }

    public function store(Request $request)
    {
        $this->hydrateDeliveryCoordinates($request);
        $validator = Validator::make($request->all(), [
            'restaurant_id' => 'required|exists:restaurants,id',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:menu_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.selected_variant' => 'nullable|array',
            'items.*.selected_add_ons' => 'nullable|array',
            'order_type' => 'nullable|in:delivery,takeaway',
            'delivery_address_id' => 'nullable|exists:addresses,id',
            'delivery_address' => 'nullable|string',
            'delivery_lat' => 'nullable|numeric',
            'delivery_lng' => 'nullable|numeric',
            'payment_method' => [
                'required',
                Rule::in(array_merge(['cod', 'card', 'upi', 'wallet'], array_keys(GatewayRegistry::customerSelectablePaymentProviders()))),
            ],
            'customer_name' => 'nullable|string',
            'customer_phone' => 'nullable|string',
            'coupon_code' => 'nullable|string',
            'special_instructions' => 'nullable|string|max:1000',
            'scheduled_time' => 'nullable|date|after:now',
            'assistant_session_uuid' => 'nullable|uuid',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->payment_method === 'cod'
            && ! filter_var(AppSetting::getValue('cod_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            return response()->json([
                'success' => false,
                'message' => 'Cash on Delivery is currently unavailable. Please choose an online payment method or Wallet.',
            ], 422);
        }

        if (! in_array($request->payment_method, ['cod', 'wallet'], true)
            && ! is_array($request->attributes->get('confirmed_online_payment'))) {
            return response()->json([
                'success' => false,
                'message' => 'Complete the online payment to place this order.',
            ], 422);
        }

        DB::beginTransaction();

        try {
            $restaurant = Restaurant::find($request->restaurant_id);
            if (! $restaurant) {
                return response()->json([
                    'success' => false,
                    'message' => 'Store not found.',
                ], 404);
            }
            if (! $restaurant->isOpenNow()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Store is currently closed. Orders cannot be placed until it reopens.',
                ], 400);
            }

            $orderType = strtolower($request->input('order_type', 'delivery'));
            if (! $restaurant->acceptsService($orderType)) {
                return response()->json([
                    'success' => false,
                    'message' => $orderType === 'takeaway'
                        ? 'This store is not accepting takeaway orders.'
                        : 'This store is not accepting delivery orders.',
                ], 400);
            }

            if ($geoError = $this->deliveryLocationError($request, $restaurant, $orderType)) {
                return $geoError;
            }

            if ($orderType === 'delivery' && ! $request->delivery_address_id && ! $request->filled('delivery_address')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select or enter a delivery address.',
                ], 422);
            }

            $subtotal = 0;
            $orderItems = [];
            $saverPass = app(SaverPassService::class)->activePass((int) auth()->id());
            $requestedQuantityByItemId = collect($request->items)
                ->groupBy('id')
                ->map(fn ($rows) => (int) collect($rows)->sum('quantity'));

            foreach ($request->items as $item) {
                $menuItem = MenuItem::whereKey($item['id'])->lockForUpdate()->first();
                if (! $menuItem || (int) $menuItem->restaurant_id !== (int) $restaurant->id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'One or more items do not belong to this store.',
                    ], 422);
                }
                if (! $menuItem->is_orderable_now) {
                    return response()->json([
                        'success' => false,
                        'message' => "{$menuItem->name} is not available right now.",
                    ], 422);
                }
                if (! $menuItem->hasInventoryAvailable((int) $requestedQuantityByItemId[$item['id']])) {
                    return response()->json([
                        'success' => false,
                        'message' => "{$menuItem->name} has only " . (int) ($menuItem->stock_quantity ?? 0) . ' left in stock.',
                    ], 422);
                }
                $variant = $this->resolveSelectedOption($menuItem->variants ?? [], $item['selected_variant'] ?? null);
                $addOns = $this->resolveSelectedAddOns($menuItem->add_ons ?? [], $item['selected_add_ons'] ?? []);
                $listPrice = (float) $menuItem->getFinalPriceAttribute();
                $basePrice = $this->saverPassBasePrice($menuItem, $saverPass);
                $unitPrice = $basePrice
                    + ($variant['price'] ?? 0)
                    + collect($addOns)->sum(fn ($addOn) => (float) ($addOn['price'] ?? 0));
                $itemTotal = $unitPrice * $item['quantity'];
                $subtotal += $itemTotal;
                $saverPassLocked = $basePrice < $listPrice;

                $orderItems[] = [
                    'id' => $menuItem->id,
                    'menu_item_id' => $menuItem->id,
                    'name' => $menuItem->name,
                    'image_url' => $menuItem->image_url ?? MediaStorage::url($menuItem->image),
                    'category_id' => $menuItem->category_id,
                    'category_name' => $menuItem->category?->name,
                    'brand_id' => $menuItem->brand_id ?? null,
                    'variant_id' => $variant['id'] ?? null,
                    'addon_ids' => collect($addOns)->pluck('id')->filter()->values()->all(),
                    'tags' => (array) ($menuItem->tags ?? []),
                    'food_type' => $menuItem->food_type ?? ($menuItem->is_veg ? 'veg' : 'non_veg'),
                    'price' => $unitPrice,
                    'quantity' => $item['quantity'],
                    'selected_variant' => $variant,
                    'selected_add_ons' => $addOns,
                    'promotion_id' => $item['promotion_id'] ?? null,
                    'promotion_title' => $item['promotion_title'] ?? null,
                    'promotion_group_key' => $item['promotion_group_key'] ?? null,
                    'promotion_group_size' => $item['promotion_group_size'] ?? null,
                    'promotion_deal_price' => $item['promotion_deal_price'] ?? null,
                    'promotion_original_price' => $item['promotion_original_price'] ?? null,
                    'line_type' => ! empty($item['promotion_id']) ? 'promotion_item' : 'paid',
                    'saver_pass_applied' => $saverPassLocked,
                    'list_price' => $saverPassLocked ? round($listPrice + ($variant['price'] ?? 0) + collect($addOns)->sum(fn ($a) => (float) ($a['price'] ?? 0)), 2) : null,
                    'total' => $itemTotal,
                    'category_tax_rate' => (float) ($menuItem->category?->tax_rate ?? 0),
                    'category_commission_rate' => (float) ($menuItem->category?->commission_rate ?? 0),
                ];
            }

            $deliveryFee = $this->calculateDeliveryFee(
                $request->restaurant_id,
                $request->delivery_lat,
                $request->delivery_lng,
                $subtotal,
                $orderType
            );
            $platformFee = DeliveryChargeSetting::getPlatformFee();
            $tax = round((float) TaxSetting::calculateTax($subtotal, $deliveryFee), 2);
            $total = $subtotal + $deliveryFee + $platformFee + $tax;
            $discount = 0;
            $promo = null;

            $deliveryAddress = $request->delivery_address;
            $deliveryLat = $request->delivery_lat;
            $deliveryLng = $request->delivery_lng;
            $address = null;

            if ($request->delivery_address_id) {
                $address = Address::where('user_id', auth()->id())->find($request->delivery_address_id);
                if (! $address) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Delivery address not found.',
                    ], 422);
                }
                $deliveryAddress = trim("{$address->address}, {$address->city}, {$address->pincode}");
                $deliveryLat = $address->latitude ?? $deliveryLat;
                $deliveryLng = $address->longitude ?? $deliveryLng;
            }

            try {
                $pricing = $this->buildPricingSummary(
                    $restaurant,
                    $subtotal,
                    $deliveryLat,
                    $deliveryLng,
                    $request->coupon_code,
                    $orderType,
                    $orderItems,
                    $request->payment_method
                );
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 400);
            }

            $deliveryFee = $pricing['payable_delivery_fee'] ?? $pricing['delivery_fee'];
            $originalDeliveryFee = $pricing['original_delivery_fee'] ?? $pricing['delivery_fee'];
            $deliveryDiscount = $pricing['delivery_discount'] ?? max(0, $originalDeliveryFee - $deliveryFee);
            $tax = $pricing['tax'];
            $platformFee = $pricing['platform_fee'];
            $subtotal = $pricing['subtotal'] ?? $subtotal;
            $discount = $pricing['order_discount'] ?? $pricing['discount'];
            $total = $pricing['total'];
            $promo = $pricing['promo'];
            $orderItems = $this->applyRewardLinesToOrderItems($orderItems, $pricing['reward_lines'] ?? []);
            $assistantSession = $this->assistantSession($request);
            $aiAssistantFee = app(AssistantUsageService::class)->orderFee($assistantSession);
            $total = round($total + $aiAssistantFee, 2);

            $customerName = $request->customer_name ?: auth()->user()->name;
            $customerPhone = $request->customer_phone ?: auth()->user()->phone;
            if (preg_match('/[A-Za-z]/', (string) $customerPhone)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Enter a valid mobile number for the selected country code.',
                ], 422);
            }
            $customerPhone = PhoneNumber::normalize(
                $customerPhone,
                AppSetting::getValue('default_mobile_country_code', '+91')
            );
            if ($customerPhone === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Enter a valid mobile number for the selected country code.',
                ], 422);
            }

            if ($orderType === 'takeaway') {
                $deliveryAddress = 'Takeaway from ' . $restaurant->name;
                $deliveryLat = $restaurant->latitude;
                $deliveryLng = $restaurant->longitude;
            }

            $customerAddress = [
                'name' => $customerName,
                'address' => $deliveryAddress,
                'city' => $address ? $address->city : null,
                'state' => $address ? $address->state : null,
                'pincode' => $address ? $address->pincode : null,
                'phone' => $customerPhone,
                'latitude' => $deliveryLat,
                'longitude' => $deliveryLng,
            ];

            $confirmedOnlinePayment = $request->attributes->get('confirmed_online_payment');
            $confirmedOnlinePayment = is_array($confirmedOnlinePayment) ? $confirmedOnlinePayment : null;
            $order = Order::create([
                'service_type' => in_array($restaurant->service_type, ['food', 'grocery'], true)
                    ? $restaurant->service_type
                    : 'food',
                'customer_id' => auth()->id(),
                'assistant_session_id' => $assistantSession?->id,
                'restaurant_id' => $request->restaurant_id,
                'order_type' => $orderType,
                'items' => $orderItems,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'original_delivery_fee' => $originalDeliveryFee,
                'delivery_discount' => $deliveryDiscount,
                'delivery_subsidy_source' => $pricing['delivery_subsidy_source'] ?? null,
                'admin_delivery_subsidy' => $pricing['admin_delivery_subsidy'] ?? 0,
                'restaurant_delivery_subsidy' => $pricing['restaurant_delivery_subsidy'] ?? 0,
                'platform_fee' => $platformFee,
                'is_ai_assisted' => $assistantSession !== null,
                'ai_assistant_fee' => $aiAssistantFee,
                'tax' => $tax,
                'discount' => $discount,
                'total' => $total,
                'payment_method' => $request->payment_method,
                'delivery_payment_mode' => $request->payment_method === 'cod'
                    ? 'cod'
                    : 'online',
                'payment_status' => 'pending',
                'status' => 'pending',
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'customer_address' => $customerAddress,
                'delivery_address' => $deliveryAddress,
                'delivery_lat' => $deliveryLat,
                'delivery_lng' => $deliveryLng,
                'scheduled_time' => $request->filled('scheduled_time')
                    ? $request->date('scheduled_time')
                    : null,
                'order_number' => $this->generateOrderNumber(),
                'delivery_otp' => random_int(1000, 9999),
                'special_instructions' => $request->input('special_instructions'),
            ]);

            if ($request->payment_method === 'wallet') {
                $wallet = Wallet::where('user_id', auth()->id())->lockForUpdate()->first();
                if (! $wallet || $wallet->balance < $total) {
                    throw new \Exception('Insufficient wallet balance.');
                }

                $wallet->decrement('balance', $total);
                $wallet->refresh();

                WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'user_id' => auth()->id(),
                    'type' => 'debit',
                    'amount' => $total,
                    'balance_after' => $wallet->balance,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'description' => "Order #{$order->order_number}",
                ]);

                $order->update(['payment_status' => 'success']);
            }

            if ($confirmedOnlinePayment) {
                $confirmedAttempt = PaymentAttempt::create([
                    'order_id' => $order->id,
                    'gateway' => $confirmedOnlinePayment['payment_method'],
                    'source' => PaymentAttempt::SOURCE_CUSTOMER_APP,
                    'status' => PaymentAttempt::STATUS_SUCCESS,
                    'amount' => $total,
                    'currency' => strtoupper(AppSetting::getValue('currency_code', 'INR') ?: 'INR'),
                    'transaction_id' => $confirmedOnlinePayment['payment_id'],
                    'gateway_reference' => $confirmedOnlinePayment['gateway_reference'] ?? null,
                    'payment_link_id' => $confirmedOnlinePayment['gateway_reference'] ?? null,
                    'created_by' => auth()->id(),
                    'gateway_payload' => $confirmedOnlinePayment['payload'] ?? null,
                    'paid_at' => now(),
                    'idempotency_key' => 'checkout_paid_' . $confirmedOnlinePayment['payment_id'],
                ]);
                $order->increment('payment_attempts_count');

                app(OrderPaymentService::class)->markOrderPaid($order, $confirmedAttempt, [
                    'payment_method' => $confirmedOnlinePayment['payment_method'],
                    'payment_source' => PaymentAttempt::SOURCE_CUSTOMER_APP,
                    'payment_gateway' => $confirmedOnlinePayment['payment_method'],
                    'online_payment_verified_at' => now(),
                ]);
            }
            foreach ($orderItems as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'menu_item_id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['price'],
                    'total_price' => $item['total'],
                    'selected_variant' => $item['selected_variant'],
                    'selected_add_ons' => $item['selected_add_ons'],
                    'special_instructions' => $item['special_instructions'] ?? null,
                ]);
                MenuItem::whereKey($item['id'])->lockForUpdate()->first()?->consumeInventory((int) $item['quantity']);
            }

            app(PromotionEngineService::class)->recordUsage(
                $order,
                $pricing['promotion_result'] ?? [],
                $pricing['promotion_context'] ?? []
            );

            DB::commit();

            if ($order->payment_status === 'success') {
                app(OrderStatusPushService::class)->notifyCustomer(
                    $order->fresh(['customer', 'restaurant']),
                    "Payment confirmed. Your order #{$order->order_number} has been placed successfully."
                );
            }

            $releasedToRestaurant = app(OrderReleaseService::class)->releaseToRestaurant($order);

            $scratchCardService = app(ScratchCardService::class);
            $issuedScratchCards = [];
            if ($releasedToRestaurant) {
                try {
                    $releasedOrder = $order->fresh(['customer']);
                    $issuedScratchCards = $scratchCardService->issueForRecordedUsage($releasedOrder, 'payment_success');
                } catch (\Throwable $e) {
                    Log::warning('Order scratch card issuance failed after release.', [
                        'order_id' => $order->id,
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Order placed successfully',
                'data' => [
                    'order' => $order,
                    'order_number' => $order->order_number,
                    'total' => $total,
                    'platform_fee' => $platformFee,
                    'ai_assistant_fee' => $aiAssistantFee,
                    'scratch_cards' => collect($issuedScratchCards)
                        ->map(fn ($card) => $scratchCardService->payload($card))
                        ->values(),
                    'refund_policy' => $this->getRefundPolicySummary(),
                ],
            ], 201);
        } catch (\Exception $e) {
            DB::rollback();

            return $this->genericServerError($e, 'Failed to place order');
        } finally {
            // Several validation branches above return directly instead of
            // throwing, bypassing the catch{} rollback. This is the backstop
            // so no early return can ever leave the transaction open - see
            // F15 in project-review/FINDINGS.md.
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }

    public function show($id)
    {
        $order = Order::with(['restaurant', 'driver', 'parcelOrder'])
            ->where('customer_id', auth()->id())
            ->findOrFail($id);

        if (($order->order_type ?? 'delivery') !== 'takeaway' &&
            ! $order->delivery_otp &&
            ! in_array($order->status, ['delivered', 'cancelled'])) {
            $order->generateDeliveryOtp();
        }

        $this->attachRefundPresentation($order);

        return response()->json([
            'success' => true,
            'data' => $order
                ? $this->appendEtaToOrderPayload($order)
                : null,
        ]);
    }

    public function summary(Request $request)
    {
        $this->hydrateDeliveryCoordinates($request);
        $validator = Validator::make($request->all(), [
            'restaurant_id' => 'required|exists:restaurants,id',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:menu_items,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.selected_variant' => 'nullable|array',
            'items.*.selected_add_ons' => 'nullable|array',
            'order_type' => 'nullable|in:delivery,takeaway',
            'delivery_address_id' => 'nullable|exists:addresses,id',
            'delivery_lat' => 'nullable|numeric',
            'delivery_lng' => 'nullable|numeric',
            'coupon_code' => 'nullable|string',
            'assistant_session_uuid' => 'nullable|uuid',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $restaurant = Restaurant::find($request->restaurant_id);
        if (! $restaurant) {
            return response()->json([
                'success' => false,
                'message' => 'Store not found.',
            ], 404);
        }

        $orderType = strtolower($request->input('order_type', 'delivery'));
        if (! $restaurant->acceptsService($orderType)) {
            return response()->json([
                'success' => false,
                'message' => $orderType === 'takeaway'
                    ? 'This store is not accepting takeaway orders.'
                    : 'This store is not accepting delivery orders.',
            ], 400);
        }

        if ($geoError = $this->deliveryLocationError($request, $restaurant, $orderType)) {
            return $geoError;
        }

        $subtotal = 0;
        $summaryItems = [];
        $saverPass = app(SaverPassService::class)->activePass((int) auth()->id());
        foreach ($request->items as $item) {
            $menuItem = MenuItem::with('category')->find($item['id']);
            if (! $menuItem || (int) $menuItem->restaurant_id !== (int) $restaurant->id || ! $menuItem->is_orderable_now) {
                return response()->json([
                    'success' => false,
                    'message' => 'One or more items are not available right now.',
                ], 422);
            }
            if (! $menuItem->hasInventoryAvailable((int) $item['quantity'])) {
                return response()->json([
                    'success' => false,
                    'message' => "{$menuItem->name} has only " . (int) ($menuItem->stock_quantity ?? 0) . ' left in stock.',
                ], 422);
            }
            $variant = $this->resolveSelectedOption($menuItem->variants ?? [], $item['selected_variant'] ?? null);
            $addOns = $this->resolveSelectedAddOns($menuItem->add_ons ?? [], $item['selected_add_ons'] ?? []);
            $unitPrice = $this->saverPassBasePrice($menuItem, $saverPass)
                + ($variant['price'] ?? 0)
                + collect($addOns)->sum(fn ($addOn) => (float) ($addOn['price'] ?? 0));
            $itemTotal = $unitPrice * $item['quantity'];

            $subtotal += $itemTotal;
            $summaryItems[] = [
                'id' => $menuItem->id,
                'menu_item_id' => $menuItem->id,
                'name' => $menuItem->name,
                'image_url' => $menuItem->image_url ?? MediaStorage::url($menuItem->image),
                'category_id' => $menuItem->category_id,
                'category_name' => $menuItem->category?->name,
                'brand_id' => $menuItem->brand_id ?? null,
                'variant_id' => $variant['id'] ?? null,
                'addon_ids' => collect($addOns)->pluck('id')->filter()->values()->all(),
                'tags' => (array) ($menuItem->tags ?? []),
                'food_type' => $menuItem->food_type ?? ($menuItem->is_veg ? 'veg' : 'non_veg'),
                'price' => $unitPrice,
                'quantity' => $item['quantity'],
                'selected_variant' => $variant,
                'selected_add_ons' => $addOns,
                'promotion_id' => $item['promotion_id'] ?? null,
                'promotion_title' => $item['promotion_title'] ?? null,
                'promotion_group_key' => $item['promotion_group_key'] ?? null,
                'promotion_group_size' => $item['promotion_group_size'] ?? null,
                'promotion_deal_price' => $item['promotion_deal_price'] ?? null,
                'promotion_original_price' => $item['promotion_original_price'] ?? null,
                'line_type' => ! empty($item['promotion_id']) ? 'promotion_item' : 'paid',
                'total' => $itemTotal,
                'category_tax_rate' => (float) ($menuItem->category?->tax_rate ?? 0),
                'category_commission_rate' => (float) ($menuItem->category?->commission_rate ?? 0),
            ];
        }

        $deliveryLat = $request->delivery_lat;
        $deliveryLng = $request->delivery_lng;

        if ($request->delivery_address_id) {
            $address = Address::where('user_id', auth()->id())->find($request->delivery_address_id);
            if (! $address) {
                return response()->json([
                    'success' => false,
                    'message' => 'Delivery address not found.',
                ], 422);
            }
            $deliveryLat = $address->latitude ?? $deliveryLat;
            $deliveryLng = $address->longitude ?? $deliveryLng;
        }

        try {
            $pricing = $this->buildPricingSummary(
                $restaurant,
                $subtotal,
                $deliveryLat,
                $deliveryLng,
                $request->coupon_code,
                $orderType,
                $summaryItems,
                $request->input('payment_method')
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }

        unset($pricing['promo']);
        $assistantSession = $this->assistantSession($request);
        $aiAssistantFee = app(AssistantUsageService::class)->orderFee($assistantSession);
        $pricing['ai_assistant_fee'] = $aiAssistantFee;
        $pricing['is_ai_assisted'] = $assistantSession !== null;
        $pricing['total'] = round((float) $pricing['total'] + $aiAssistantFee, 2);
        $freeDeliveryThreshold = $orderType === 'delivery'
            ? DeliveryChargeSetting::getFreeDeliveryThreshold(
                $restaurant->id,
                $deliveryLat,
                $deliveryLng
            )
            : null;
        $freeDeliveryRemaining = $freeDeliveryThreshold !== null
            ? max(0, (float) $freeDeliveryThreshold - (float) $subtotal)
            : null;
        $deliveryDistanceKm = null;
        if ($orderType !== 'takeaway' &&
            $deliveryLat !== null &&
            $deliveryLng !== null &&
            $restaurant->latitude !== null &&
            $restaurant->longitude !== null) {
            $deliveryDistanceKm = $this->calculateDistance(
                (float) $restaurant->latitude,
                (float) $restaurant->longitude,
                (float) $deliveryLat,
                (float) $deliveryLng
            );
        }

        return response()->json([
            'success' => true,
            'data' => array_merge([
                'subtotal' => round($subtotal, 2),
                'delivery_distance_km' => $deliveryDistanceKm,
                'free_delivery_threshold' => $freeDeliveryThreshold !== null
                    ? round((float) $freeDeliveryThreshold, 2)
                    : null,
                'free_delivery_remaining' => $freeDeliveryRemaining !== null
                    ? round($freeDeliveryRemaining, 2)
                    : null,
                'free_delivery_eligible' => $freeDeliveryThreshold !== null,
                'free_delivery_achieved' => $freeDeliveryThreshold !== null
                    && $freeDeliveryRemaining <= 0,
            ], $pricing, [
                'eta' => app(GoogleMapsEtaService::class)->estimateDelivery(
                    $restaurant->latitude !== null ? (float) $restaurant->latitude : null,
                    $restaurant->longitude !== null ? (float) $restaurant->longitude : null,
                    $deliveryLat !== null ? (float) $deliveryLat : null,
                    $deliveryLng !== null ? (float) $deliveryLng : null,
                    (int) ($restaurant->order_lead_time ?? 20)
                ),
            ]),
        ]);
    }

    public function submitFeedback(Request $request, $id)
    {
        $order = Order::with('restaurant')
            ->where('customer_id', auth()->id())
            ->findOrFail($id);

        if ($order->status !== 'delivered') {
            return response()->json([
                'success' => false,
                'message' => 'Feedback can be submitted only after delivery.',
            ], 422);
        }

        $validated = $request->validate([
            'restaurant_rating' => 'required|integer|min:1|max:5',
            'driver_rating' => 'nullable|integer|min:1|max:5',
            'item_rating' => 'nullable|integer|min:1|max:5',
            'service_rating' => 'nullable|integer|min:1|max:5',
            'restaurant_feedback' => 'nullable|string|max:1000',
            'driver_feedback' => 'nullable|string|max:1000',
            'item_feedback' => 'nullable|string|max:1000',
            'service_feedback' => 'nullable|string|max:1000',
        ]);

        DB::beginTransaction();

        try {
            $order->update([
                'restaurant_rating' => $validated['restaurant_rating'],
                'driver_rating' => $validated['driver_rating'] ?? null,
                'item_rating' => $validated['item_rating'] ?? null,
                'service_rating' => $validated['service_rating'] ?? null,
                'restaurant_feedback' => $validated['restaurant_feedback'] ?? null,
                'driver_feedback' => $validated['driver_feedback'] ?? null,
                'item_feedback' => $validated['item_feedback'] ?? null,
                'service_feedback' => $validated['service_feedback'] ?? null,
                'feedback_submitted_at' => now(),
            ]);

            Review::updateOrCreate(
                [
                    'user_id' => auth()->id(),
                    'order_id' => $order->id,
                    'restaurant_id' => $order->restaurant_id,
                ],
                [
                    'rating' => $validated['restaurant_rating'],
                    'comment' => $validated['restaurant_feedback'] ?? null,
                    'is_verified' => true,
                    'status' => 'approved',
                ]
            );

            $ratingSummary = Review::where('restaurant_id', $order->restaurant_id)
                ->where('status', 'approved')
                ->where('is_verified', true)
                ->selectRaw('AVG(rating) as average_rating, COUNT(*) as total_reviews')
                ->first();

            if ($order->restaurant && $ratingSummary) {
                $totalReviews = (int) $ratingSummary->total_reviews;
                $order->restaurant->update([
                    'rating' => $totalReviews >= 3
                        ? round((float) $ratingSummary->average_rating, 1)
                        : 0,
                    'total_ratings' => $totalReviews,
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Thanks for your feedback!',
                'data' => $order->fresh(['restaurant', 'driver']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->genericServerError($e, 'Failed to submit feedback');
        }
    }

    public function cancel(Request $request, $id)
    {
        $order = Order::where('customer_id', auth()->id())
            ->findOrFail($id);

        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $canInstantCancel = $order->isCancellable();
        $canForceCancel = in_array($order->status, ['confirmed', 'preparing', 'ready_for_pickup'], true);

        if (! OrderCancellationLimit::isWithinWindow($order, 'customer', 15)) {
            $minutes = OrderCancellationLimit::windowMinutesFor('customer', 15);

            return response()->json([
                'success' => false,
                'message' => "Customer cancellation window expired. Orders can only be cancelled within {$minutes} minutes of placement.",
            ], 422);
        }

        if (! $canInstantCancel && ! $canForceCancel) {
            return response()->json([
                'success' => false,
                'message' => 'This order can no longer be cancelled. Please contact support for further help.',
            ], 400);
        }

        DB::beginTransaction();

        try {
            if ($canForceCancel && $order->payment_status === 'success') {
                $refundResult = $this->refundService->processRefund($order, $request->reason);

                if (! $refundResult['success']) {
                    throw new \Exception('Refund processing failed: ' . $refundResult['message']);
                }

                $message = 'Order cancelled. Refund has been initiated as per the active refund policy.';
            } elseif ($canForceCancel) {
                $order->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancellation_reason' => $request->reason,
                    'refund_status' => 'pending',
                    'refund_reason' => $request->reason,
                ]);
                $message = 'Order cancelled. Refund, if applicable, will be handled as per the active refund policy.';
            } elseif ($order->payment_status === 'success') {
                $refundResult = $this->refundService->processRefund($order, $request->reason);

                if (! $refundResult['success']) {
                    throw new \Exception('Refund processing failed: ' . $refundResult['message']);
                }

                $message = 'Order cancelled and refund processed successfully!';
            } else {
                $order->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancellation_reason' => $request->reason,
                ]);
                $message = 'Order cancelled successfully!';
            }

            $this->releaseInventory($order);

            DB::commit();

            $order = $order->fresh(['customer', 'restaurant', 'driver']);
            app(OrderStatusPushService::class)->notifyParticipants(
                $order,
                "Your order #{$order->order_number} has been cancelled.",
                ['customer', 'restaurant', 'driver'],
                'customer'
            );

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'refund_amount' => $order->refund_amount ?? 0,
                    'refund_status' => $order->refund_status ?? null,
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollback();

            return $this->genericServerError($e, 'Failed to cancel order');
        }
    }

    /**
     * Restore stock consumed at order creation. Only meaningful for orders
     * that were never fulfilled - callers must not invoke this after items
     * have already been prepared/delivered.
     */
    private function releaseInventory(Order $order): void
    {
        OrderItem::where('order_id', $order->id)
            ->get()
            ->each(function (OrderItem $item) {
                MenuItem::whereKey($item->menu_item_id)->lockForUpdate()->first()?->restoreInventory((int) $item->quantity);
            });
    }

    /**
     * A generic public message plus a correlation ID for an unexpected
     * failure - never the raw exception message, which can carry SQL,
     * paths, or other internals. The real detail goes to the log under the
     * same reference. See F18 in project-review/FINDINGS.md.
     */
    private function genericServerError(\Throwable $e, string $context): \Illuminate\Http\JsonResponse
    {
        $reference = (string) Str::uuid();
        Log::error("{$context} [{$reference}]: " . $e->getMessage(), ['reference' => $reference]);

        return response()->json([
            'success' => false,
            'message' => "{$context}. Please try again, or contact support with reference {$reference}.",
            'reference' => $reference,
        ], 500);
    }

    public function myOrders(Request $request)
    {
        $validated = $request->validate([
            'service_type' => 'nullable|in:food,grocery,parcel',
        ]);

        $orders = Order::where('customer_id', auth()->id())
            ->with(['restaurant', 'driver', 'parcelOrder'])
            ->when(!empty($validated['service_type']), function ($query) use ($validated) {
                $query->where('service_type', $validated['service_type']);
            })
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $orders->getCollection()->transform(
            fn (Order $order) => $this->appendEtaToOrderPayload($order)
        );

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }

    public function track($id)
    {
        $order = Order::with(['restaurant:id,name,address,latitude,longitude'])
            ->where('customer_id', auth()->id())
            ->select(
                'id',
                'order_number',
                'status',
                'order_type',
                'restaurant_id',
                'driver_id',
                'delivery_lat',
                'delivery_lng',
                'created_at'
            )
            ->findOrFail($id);

        $isTakeaway = ($order->order_type ?? 'delivery') === 'takeaway';
        $driverLocation = null;
        if (! $isTakeaway && $order->driver_id && in_array($order->status, ['picked_up', 'on_the_way'])) {
            $driverLocation = cache("driver_location_{$order->driver_id}");
        }

        $pickupLocation = null;
        if ($isTakeaway && $order->restaurant) {
            $pickupLocation = [
                'name' => $order->restaurant->name,
                'address' => $order->restaurant->address,
                'latitude' => $order->restaurant->latitude,
                'longitude' => $order->restaurant->longitude,
            ];
        }

        $eta = $isTakeaway ? null : $this->etaPayloadForOrder($order);

        return response()->json([
            'success' => true,
            'data' => [
                'order' => $order,
                'driver_location' => $driverLocation,
                'is_takeaway' => $isTakeaway,
                'pickup_location' => $pickupLocation,
                'status_text' => $this->getStatusText($order->status, $isTakeaway),
                'estimated_delivery_time' => $isTakeaway ? null : $this->getEstimatedDeliveryTime($order),
                'estimated_delivery_label' => $eta['eta_range'] ?? null,
                'estimated_delivery_minutes' => $eta['eta_minutes'] ?? null,
                'delivery_distance_km' => $eta['travel_distance_km'] ?? null,
                'eta' => $eta,
                'estimated_pickup_time' => $isTakeaway ? $this->getEstimatedPickupTime($order) : null,
            ],
        ]);
    }

    public function getRefundPolicy()
    {
        $policy = RefundPolicy::getActivePolicy();

        if (! $policy) {
            return response()->json([
                'success' => false,
                'message' => 'Refund policy not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'title' => $policy->title,
                'content' => $policy->content,
                'refund_window_hours' => $policy->refund_window_hours,
                'cancellation_refund_rules' => $policy->cancellation_refund_rules,
            ],
        ]);
    }

    public function requestRefund(Request $request, $id)
    {
        $order = Order::where('customer_id', auth()->id())
            ->where('status', '!=', 'cancelled')
            ->whereNull('refund_status')
            ->findOrFail($id);

        $request->validate([
            'reason' => 'required|string|max:500',
            'refund_amount' => 'nullable|numeric|min:0.01|max:' . $order->total,
        ]);

        $policy = RefundPolicy::getActivePolicy();
        $orderAge = now()->diffInHours($order->created_at);

        if ($orderAge > $policy->refund_window_hours) {
            return response()->json([
                'success' => false,
                'message' => "Refund can only be requested within {$policy->refund_window_hours} hours of order placement",
            ], 400);
        }

        $order->update([
            'refund_reason' => $request->reason,
            'refund_status' => 'pending',
            'refund_amount' => $request->refund_amount ?? $order->refund_amount,
        ]);

        // Notify admin about refund request
        $this->notifyAdminRefundRequest($order);

        return response()->json([
            'success' => true,
            'message' => 'Refund request submitted successfully. Admin will review and process it shortly.',
        ]);
    }

    private function generateOrderNumber()
    {
        $prefix = 'ORD';
        $date = now()->format('Ymd');
        $random = random_int(1000, 9999);
        $orderNumber = $prefix . $date . $random;

        while (Order::where('order_number', $orderNumber)->exists()) {
            $random = random_int(1000, 9999);
            $orderNumber = $prefix . $date . $random;
        }

        return $orderNumber;
    }

    private function assistantSession(Request $request): ?AssistantSession
    {
        if (! $request->filled('assistant_session_uuid') || ! $request->user()) {
            return null;
        }

        return AssistantSession::where('uuid', $request->input('assistant_session_uuid'))
            ->where('user_id', $request->user()->id)
            ->first();
    }

    private function calculateDeliveryFee($restaurantId, $lat, $lng, $subtotal = 0, string $orderType = 'delivery')
    {
        if ($orderType === 'takeaway') {
            return 0.0;
        }

        $restaurant = Restaurant::find($restaurantId);

        if (! $restaurant) {
            return (float) DeliveryChargeSetting::getDeliveryCharge();
        }

        $distance = null;
        if ($lat !== null && $lng !== null && $restaurant->latitude && $restaurant->longitude) {
            $distance = $this->calculateDistance(
                $restaurant->latitude,
                $restaurant->longitude,
                $lat,
                $lng
            );
        }

        $freeDeliveryThreshold = DeliveryChargeSetting::getFreeDeliveryThreshold(
            $restaurantId,
            $lat,
            $lng
        );
        if ($freeDeliveryThreshold !== null && (float) $subtotal >= (float) $freeDeliveryThreshold) {
            return 0.0;
        }

        return round((float) DeliveryChargeSetting::getDeliveryCharge($distance), 2);
    }

    private function calculateChargeableDeliveryFee($restaurantId, $lat, $lng, string $orderType = 'delivery'): float
    {
        if ($orderType === 'takeaway') {
            return 0.0;
        }

        $restaurant = Restaurant::find($restaurantId);
        if (! $restaurant) {
            return round((float) DeliveryChargeSetting::getDeliveryCharge(), 2);
        }

        $distance = null;
        if ($lat !== null && $lng !== null && $restaurant->latitude && $restaurant->longitude) {
            $distance = $this->calculateDistance(
                $restaurant->latitude,
                $restaurant->longitude,
                $lat,
                $lng
            );
        }

        return round((float) DeliveryChargeSetting::getDeliveryCharge($distance), 2);
    }

    private function buildPricingSummary(
        Restaurant $restaurant,
        float $subtotal,
        $deliveryLat = null,
        $deliveryLng = null,
        ?string $couponCode = null,
        string $orderType = 'delivery',
        array $items = [],
        ?string $paymentMethod = null
    ): array {
        $originalDeliveryFee = round(
            $this->calculateChargeableDeliveryFee($restaurant->id, $deliveryLat, $deliveryLng, $orderType),
            2
        );
        $platformFee = round(max(0, (float) DeliveryChargeSetting::getPlatformFee()), 2);

        $activeTaxes = TaxSetting::getActiveTaxes();
        if ($restaurant->service_type === 'grocery') {
            $taxBreakdown = collect($items)->map(function ($row) {
                $rate = (float) ($row['category_tax_rate'] ?? 0);
                $base = (float) ($row['total'] ?? (((float) ($row['price'] ?? 0)) * max(1, (int) ($row['quantity'] ?? 1))));
                $name = trim((string) ($row['category_name'] ?? '')) ?: 'Category tax';

                return [
                    'name' => $name,
                    'type' => 'category_tax',
                    'calculation_type' => 'percentage',
                    'rate' => $rate,
                    'taxable_amount' => $base,
                    'amount' => round($base * $rate / 100, 2),
                ];
            })->filter(fn ($row) => $row['amount'] > 0)->values()->all();
            $tax = round((float) collect($taxBreakdown)->sum('amount'), 2);
            $taxRate = 0.0;
            $taxLabel = 'Category taxes';
        } elseif ($activeTaxes->isEmpty()) {
            $tax = 0.0;
            $taxRate = 0.0;
            $taxLabel = 'Taxes & charges';
            $taxBreakdown = [];
        } else {
            $taxRate = (float) $activeTaxes->sum('rate');
            $taxBreakdown = TaxSetting::calculateBreakdown($subtotal, $originalDeliveryFee);
            $tax = round((float) collect($taxBreakdown)->sum('amount'), 2);
            $taxLabel = 'Taxes & charges';
        }
        $baseTax = $tax;
        $baseTaxBreakdown = $taxBreakdown;

        $discount = 0.0;
        $promo = null;

        $deliveryDistanceKm = null;
        if ($orderType !== 'takeaway'
            && $deliveryLat !== null
            && $deliveryLng !== null
            && $restaurant->latitude !== null
            && $restaurant->longitude !== null) {
            $deliveryDistanceKm = $this->calculateDistance(
                (float) $restaurant->latitude,
                (float) $restaurant->longitude,
                (float) $deliveryLat,
                (float) $deliveryLng
            );
        }
        $deliveryArea = app(DeliveryAreaResolver::class)->resolve(
            $deliveryLat !== null ? (float) $deliveryLat : null,
            $deliveryLng !== null ? (float) $deliveryLng : null
        );

        $promotionContext = [
            'user_id' => auth()->id(),
            'restaurant_id' => $restaurant->id,
            'zone_id' => $deliveryArea?->id,
            'subtotal' => $subtotal,
            'delivery_fee' => $originalDeliveryFee,
            'platform_fee' => $platformFee,
            'packaging_fee' => 0,
            'tax' => $tax,
            'distance_km' => $deliveryDistanceKm,
            'coupon_code' => $couponCode,
            'order_type' => $orderType,
            'payment_method' => $paymentMethod,
            'items' => $items,
        ];
        $promotionResult = app(PromotionEngineService::class)->calculate($promotionContext);

        if ($couponCode && ! collect($promotionResult['discount_lines'] ?? [])->contains(fn (array $line) => ! empty($line['coupon_code']))) {
            $reason = collect($promotionResult['invalid_reasons'] ?? [])
                ->first(fn (array $reason) => strtoupper((string) ($reason['coupon_code'] ?? '')) === strtoupper($couponCode));

            throw new \InvalidArgumentException($reason['reason'] ?? 'Invalid or expired coupon code');
        }

        $itemSubtotalFloor = $this->promotionItemSubtotalFloor($items, $subtotal);
        $embeddedDiscount = $this->embeddedSubtotalDiscount($promotionResult, $subtotal, $itemSubtotalFloor);
        $billableSubtotal = max(0, round($subtotal - $embeddedDiscount, AppSetting::currencyDecimals()));

        $thresholdDeliveryDiscount = $this->thresholdDeliveryDiscount(
            $restaurant->id,
            $deliveryLat,
            $deliveryLng,
            $billableSubtotal,
            $originalDeliveryFee,
            $orderType
        );
        $promotionDeliveryDiscount = min(
            $originalDeliveryFee,
            round((float) ($promotionResult['delivery_discount'] ?? 0), AppSetting::currencyDecimals())
        );
        $deliveryDiscount = min($originalDeliveryFee, max($thresholdDeliveryDiscount, $promotionDeliveryDiscount));
        $payableDeliveryFee = max(0, round($originalDeliveryFee - $deliveryDiscount, AppSetting::currencyDecimals()));
        $deliverySubsidy = $this->deliverySubsidyBreakdown(
            $deliveryDiscount
        );

        $orderDiscount = round(
            max(0, (float) ($promotionResult['discount'] ?? 0) - $embeddedDiscount - $promotionDeliveryDiscount),
            AppSetting::currencyDecimals()
        );
        $displayDiscount = round($orderDiscount + $deliveryDiscount, AppSetting::currencyDecimals());

        if ($restaurant->service_type !== 'grocery' && $activeTaxes->isNotEmpty()) {
            // Free-delivery coupons subsidize only the customer delivery line.
            // Platform fee and taxable charge bases remain chargeable; item-level
            // promotions may lower the item subtotal base, but delivery tax is
            // still based on the original chargeable delivery fee.
            $taxableSubtotal = $embeddedDiscount > 0 ? $billableSubtotal : $subtotal;
            $taxBreakdown = TaxSetting::calculateBreakdown($taxableSubtotal, $originalDeliveryFee);
            $tax = round((float) collect($taxBreakdown)->sum('amount'), 2);
            if ($tax <= 0 && $baseTax > 0 && $embeddedDiscount <= 0) {
                $tax = $baseTax;
                $taxBreakdown = $baseTaxBreakdown;
            }
        }
        $promo = $promotionResult['promo'] ?? null;
        $total = max(0, round($billableSubtotal + $payableDeliveryFee + $platformFee + $tax - $orderDiscount, 2));

        return [
            'delivery_fee' => round($originalDeliveryFee, 2),
            'payable_delivery_fee' => round($payableDeliveryFee, 2),
            'customer_delivery_fee' => round($payableDeliveryFee, 2),
            'original_delivery_fee' => round($originalDeliveryFee, 2),
            'delivery_discount' => round($deliveryDiscount, 2),
            'delivery_subsidy_source' => $deliverySubsidy['source'],
            'admin_delivery_subsidy' => round($deliverySubsidy['admin'], 2),
            'restaurant_delivery_subsidy' => round($deliverySubsidy['restaurant'], 2),
            'order_type' => $orderType,
            'subtotal' => round($billableSubtotal, 2),
            'original_subtotal' => round($subtotal, 2),
            'embedded_item_discount' => round($embeddedDiscount, 2),
            'platform_fee' => $platformFee,
            'tax' => $tax,
            'tax_rate' => $taxRate,
            'tax_label' => $taxLabel,
            'tax_breakdown' => $taxBreakdown,
            'discount' => $displayDiscount,
            'order_discount' => $orderDiscount,
            'promotion_discount' => round((float) ($promotionResult['promotion_discount'] ?? 0), 2),
            'item_discount' => round((float) ($promotionResult['item_discount'] ?? 0), 2),
            'coupon_discount' => round((float) ($promotionResult['coupon_discount'] ?? 0), 2),
            'cashback_earned' => round((float) ($promotionResult['cashback_earned'] ?? 0), 2),
            'reward_points_earned' => (int) ($promotionResult['reward_points_earned'] ?? 0),
            'gift_voucher_amount' => round((float) ($promotionResult['gift_voucher_amount'] ?? 0), 2),
            'reward_lines' => $promotionResult['reward_lines'] ?? [],
            'promotion_progress' => $promotionResult['promotion_progress'] ?? [],
            'reward_actions' => $promotionResult['reward_actions'] ?? [],
            'reward_candidates' => $promotionResult['reward_candidates'] ?? [],
            'applied_promotions' => $promotionResult['applied_promotions'] ?? [],
            'eligible_promotions' => $promotionResult['eligible_promotions'] ?? [],
            'invalid_reasons' => $promotionResult['invalid_reasons'] ?? [],
            'discount_lines' => $promotionResult['discount_lines'] ?? [],
            'total' => $total,
            'promo' => $promo,
            'promotion_result' => $promotionResult,
            'promotion_context' => $promotionContext,
        ];
    }

    private function promotionItemSubtotalFloor(array $items, float $subtotal): float
    {
        $floor = 0.0;
        $grouped = [];

        foreach ($items as $index => $item) {
            $dealPrice = isset($item['promotion_deal_price'])
                ? (float) $item['promotion_deal_price']
                : 0.0;
            $promotionId = $item['promotion_id'] ?? null;
            if ($dealPrice <= 0 || empty($promotionId)) {
                $floor += ((float) ($item['price'] ?? 0)) * max(1, (int) ($item['quantity'] ?? 1));
                continue;
            }

            $groupKey = trim((string) ($item['promotion_group_key'] ?? ''));
            $key = implode(':', [
                (string) $promotionId,
                $groupKey !== '' ? $groupKey : 'group',
                number_format($dealPrice, 2, '.', ''),
            ]);

            $grouped[$key]['deal_price'] = $dealPrice;
            $groupSize = isset($item['promotion_group_size'])
                ? (int) $item['promotion_group_size']
                : 0;
            if ($groupSize > 0) {
                $grouped[$key]['expected_size'] = max((int) ($grouped[$key]['expected_size'] ?? 0), $groupSize);
            }
            $grouped[$key]['lines'][] = [
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'price' => (float) ($item['price'] ?? 0),
            ];
        }

        foreach ($grouped as $group) {
            $lines = $group['lines'] ?? [];
            $expectedSize = (int) ($group['expected_size'] ?? 0);
            if ($expectedSize <= 0) {
                $expectedSize = count($lines) > 1 ? count($lines) : 2;
            }

            if (count($lines) < $expectedSize) {
                foreach ($lines as $line) {
                    $floor += ((float) ($line['price'] ?? 0)) * max(1, (int) ($line['quantity'] ?? 1));
                }
                continue;
            }

            $sets = min(array_map(fn (array $line) => max(1, (int) ($line['quantity'] ?? 1)), $lines));
            $sets = max(1, (int) $sets);
            $floor += ((float) $group['deal_price']) * $sets;

            foreach ($lines as $line) {
                $extraQuantity = max(1, (int) ($line['quantity'] ?? 1)) - $sets;
                if ($extraQuantity > 0) {
                    $floor += ((float) ($line['price'] ?? 0)) * $extraQuantity;
                }
            }
        }

        return round($floor, AppSetting::currencyDecimals());
    }

    private function embeddedSubtotalDiscount(array $promotionResult, float $subtotal, float $itemSubtotalFloor): float
    {
        $floorDiscount = $itemSubtotalFloor > 0 && $itemSubtotalFloor < $subtotal
            ? $subtotal - $itemSubtotalFloor
            : 0.0;

        $lineDiscount = collect($promotionResult['discount_lines'] ?? [])
            ->filter(fn (array $line) => $this->shouldEmbedPromotionLineInSubtotal($line))
            ->sum(fn (array $line) => (float) ($line['discount_amount'] ?? 0));

        return round(min($subtotal, max($floorDiscount, (float) $lineDiscount)), AppSetting::currencyDecimals());
    }

    private function shouldEmbedPromotionLineInSubtotal(array $line): bool
    {
        $type = strtolower(str_replace('-', '_', (string) ($line['type'] ?? '')));

        return ($line['bucket'] ?? null) === 'item_discount'
            && in_array($type, [
                'bogo',
                'buy_1_get_1',
                'buy_2_get_1',
                'buy_3_get_1',
                'buy_3_get_2',
                'buy_x_get_y',
                'buy_x_get_x',
                'free_quantity',
                'combo_deal',
                'meal_deal',
            ], true);
    }

    private function thresholdDeliveryDiscount(
        int $restaurantId,
        $deliveryLat,
        $deliveryLng,
        float $subtotal,
        float $originalDeliveryFee,
        string $orderType
    ): float {
        if ($orderType === 'takeaway' || $originalDeliveryFee <= 0) {
            return 0.0;
        }

        $threshold = DeliveryChargeSetting::getFreeDeliveryThreshold(
            $restaurantId,
            $deliveryLat,
            $deliveryLng
        );

        if ($threshold === null || $subtotal < (float) $threshold) {
            return 0.0;
        }

        return round($originalDeliveryFee, AppSetting::currencyDecimals());
    }

    private function deliverySubsidyBreakdown(float $deliveryDiscount): array
    {
        if ($deliveryDiscount <= 0) {
            return ['source' => null, 'admin' => 0.0, 'restaurant' => 0.0];
        }

        $setting = DeliveryChargeSetting::first();

        return $this->splitDeliverySubsidy(
            $deliveryDiscount,
            (float) ($setting?->admin_contribution_percent ?? 100),
            (float) ($setting?->restaurant_contribution_percent ?? 0),
            'shared'
        );
    }

    private function splitDeliverySubsidy(
        float $amount,
        float $adminPercent,
        float $restaurantPercent,
        string $source
    ): array {
        $totalPercent = $adminPercent + $restaurantPercent;
        if ($totalPercent <= 0) {
            return ['source' => 'admin', 'admin' => round($amount, 2), 'restaurant' => 0.0];
        }

        $admin = round($amount * ($adminPercent / $totalPercent), 2);
        $restaurant = round(max(0, $amount - $admin), 2);

        return [
            'source' => $source,
            'admin' => $admin,
            'restaurant' => $restaurant,
        ];
    }

    private function rewardOrderItems(array $rewardLines): array
    {
        return collect($rewardLines)
            ->filter(fn (array $line) => (! empty($line['menu_item_id']) || ! empty($line['item_id'])) && ! ($line['included_in_cart'] ?? false))
            ->map(function (array $line) {
                $quantity = $this->rewardLineQuantityForOrder($line);

                return [
                    'id' => (int) ($line['menu_item_id'] ?? $line['item_id']),
                    'menu_item_id' => (int) ($line['menu_item_id'] ?? $line['item_id']),
                    'name' => $line['name'] ?? $line['title'] ?? 'Promotion reward',
                    'category_id' => $line['category_id'] ?? null,
                    'brand_id' => null,
                    'variant_id' => $line['variant_id'] ?? null,
                    'addon_ids' => (array) ($line['addon_ids'] ?? []),
                    'tags' => ['promotion_reward'],
                    'food_type' => null,
                    'price' => 0,
                    'quantity' => $quantity,
                    'selected_variant' => [
                        'name' => 'Promotion reward',
                        'price' => 0,
                        'custom_fields' => [
                            'line_type' => 'promotion_reward',
                            'promotion_id' => (string) ($line['promotion_id'] ?? ''),
                            'promotion_title' => (string) ($line['title'] ?? 'Promotion'),
                        ],
                    ],
                    'selected_add_ons' => [],
                    'total' => 0,
                    'line_type' => 'promotion_reward',
                    'promotion_id' => $line['promotion_id'] ?? null,
                    'promotion_title' => $line['title'] ?? 'Promotion',
                    'special_instructions' => 'Promotion reward: ' . ($line['title'] ?? 'Promotion'),
                ];
            })
            ->values()
            ->all();
    }

    private function applyRewardLinesToOrderItems(array $orderItems, iterable $rewardLines): array
    {
        $items = array_values($orderItems);

        foreach ($rewardLines as $line) {
            if (! is_array($line)) {
                continue;
            }

            $menuItemId = (int) ($line['menu_item_id'] ?? $line['item_id'] ?? 0);
            if ($menuItemId <= 0) {
                continue;
            }

            $quantity = $this->rewardLineQuantityForOrder($line);
            $matchedIndex = null;

            foreach ($items as $index => $item) {
                $itemId = (int) ($item['menu_item_id'] ?? $item['id'] ?? 0);
                $isRewardLine = ($item['line_type'] ?? null) === 'promotion_reward'
                    || in_array('promotion_reward', (array) ($item['tags'] ?? []), true);

                if ($itemId === $menuItemId && ! $isRewardLine) {
                    $matchedIndex = $index;
                    break;
                }
            }

            if ($matchedIndex === null) {
                $items = array_merge($items, $this->rewardOrderItems([$line]));
                continue;
            }

            if (! ($line['included_in_cart'] ?? false)) {
                $items[$matchedIndex]['quantity'] = max(1, (int) ($items[$matchedIndex]['quantity'] ?? 1)) + $quantity;
            }

            $items[$matchedIndex] = $this->annotatePromotionFreeQuantity($items[$matchedIndex], $line, $quantity);
        }

        return array_values($items);
    }

    private function annotatePromotionFreeQuantity(array $item, array $line, int $freeQuantity): array
    {
        $selectedVariant = is_array($item['selected_variant'] ?? null)
            ? $item['selected_variant']
            : [];
        $customFields = is_array($selectedVariant['custom_fields'] ?? null)
            ? $selectedVariant['custom_fields']
            : [];

        $currentFreeQuantity = (int) ($item['promotion_free_quantity']
            ?? ($customFields['promotion_free_quantity'] ?? 0));
        $freeQuantity = $currentFreeQuantity + max(1, $freeQuantity);
        $totalQuantity = max(1, (int) ($item['quantity'] ?? 1));
        $paidQuantity = max(0, $totalQuantity - $freeQuantity);
        $promotionTitle = (string) ($line['title'] ?? $line['promotion_title'] ?? 'Promotion');

        $customFields = array_merge($customFields, [
            'promotion_line_type' => 'buy_get_free',
            'promotion_id' => (string) ($line['promotion_id'] ?? ''),
            'promotion_title' => $promotionTitle,
            'promotion_free_quantity' => (string) $freeQuantity,
            'promotion_paid_quantity' => (string) $paidQuantity,
        ]);

        $selectedVariant['custom_fields'] = $customFields;
        if (empty($selectedVariant['name'])) {
            $selectedVariant['name'] = 'Promotion info';
            $selectedVariant['price'] = 0;
        }

        $tags = array_values(array_unique(array_merge((array) ($item['tags'] ?? []), ['promotion_free_units'])));
        $promotionNote = 'Promotion: '.$promotionTitle.' includes '.$freeQuantity.' free item'.($freeQuantity === 1 ? '' : 's');

        return array_merge($item, [
            'selected_variant' => $selectedVariant,
            'tags' => $tags,
            'promotion_line_type' => 'buy_get_free',
            'promotion_id' => $line['promotion_id'] ?? null,
            'promotion_title' => $promotionTitle,
            'promotion_free_quantity' => $freeQuantity,
            'promotion_paid_quantity' => $paidQuantity,
            'special_instructions' => trim((string) ($item['special_instructions'] ?? '')) !== ''
                ? trim((string) $item['special_instructions']).' | '.$promotionNote
                : $promotionNote,
        ]);
    }

    private function rewardLineQuantityForOrder(array $line): int
    {
        return max(1, (int) ($line['quantity'] ?? 1));
    }

    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $theta = $lon1 - $lon2;
        $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
        $dist = acos($dist);
        $dist = rad2deg($dist);
        $miles = $dist * 60 * 1.1515;
        $kilometers = $miles * 1.609344;

        return round($kilometers, 2);
    }

    private function getStatusText($status, bool $isTakeaway = false)
    {
        if ($isTakeaway) {
            $takeawayStatuses = [
                'pending' => 'Order Placed',
                'confirmed' => 'Store Confirmed',
                'preparing' => 'Preparing Your Food',
                'ready_for_pickup' => 'Ready to Collect',
                'picked_up' => 'Picked Up',
                'delivered' => 'Picked Up',
                'cancelled' => 'Cancelled',
            ];

            return $takeawayStatuses[$status] ?? $status;
        }

        $statuses = [
            'pending' => 'Order Placed',
            'confirmed' => 'Order Confirmed',
            'preparing' => 'Preparing Your Food',
            'ready_for_pickup' => 'Ready for Pickup',
            'picked_up' => 'Picked Up by Driver',
            'on_the_way' => 'On The Way',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
        ];

        return $statuses[$status] ?? $status;
    }

    private function getEstimatedDeliveryTime($order)
    {
        $eta = $this->etaPayloadForOrder($order);
        $minutes = $eta['eta_minutes'] ?? null;

        return $minutes ? $order->created_at->copy()->addMinutes($minutes) : null;
    }

    private function getEstimatedPickupTime($order)
    {
        $prepTime = (int) ($order->preparation_time_minutes
            ?? $order->restaurant?->order_lead_time
            ?? 20);

        return $order->created_at->addMinutes($prepTime);
    }

    private function getEstimatedDeliveryLabel($order): ?string
    {
        $eta = $this->etaPayloadForOrder($order);

        return $eta['eta_range'] ?? null;
    }

    private function getRefundPolicySummary()
    {
        $policy = RefundPolicy::getActivePolicy();

        if (! $policy) {
            return null;
        }

        return [
            'refund_window' => $policy->refund_window_hours . ' hours',
            'cancellation_rules' => $policy->cancellation_refund_rules ?? [],
        ];
    }

    private function notifyAdminRefundRequest($order)
    {
        Log::warning('Refund request submitted', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'customer_id' => $order->customer_id,
            'refund_amount' => $order->refund_amount,
            'refund_reason' => $order->refund_reason,
        ]);
    }

    private function attachRefundPresentation(Order $order): void
    {
        if (! $order->refund_status && ! $order->refund_amount) {
            return;
        }

        $refundTransaction = Transaction::where('order_id', $order->id)
            ->where('type', 'refund')
            ->latest('id')
            ->first();

        $mode = strtolower((string) ($refundTransaction->payment_method ?? ''));
        if (! $mode && $order->refund_status) {
            $mode = $order->payment_method === 'cod' ? 'manual' : $order->payment_method;
        }

        $labels = [
            'wallet' => 'Customer wallet',
            'razorpay' => 'Razorpay',
            'stripe' => 'Stripe',
            'cashfree' => 'Cashfree',
            'paystack' => 'Paystack',
            'mollie' => 'Mollie',
            'mercadopago' => 'Mercado Pago',
            'cod' => 'Cash/manual adjustment',
            'manual' => 'Manual adjustment',
        ];

        $order->setAttribute('refund_mode', $mode ?: null);
        $order->setAttribute('refund_mode_label', $mode ? ($labels[$mode] ?? ucfirst($mode)) : null);
        $order->setAttribute('refund_transaction_id', $refundTransaction->transaction_id ?? $order->refund_transaction_id ?? null);
    }

    private function resolveSelectedOption(array $options, ?array $selected): ?array
    {
        if (! $selected || empty($selected['name'])) {
            return null;
        }

        return collect($options)
            ->filter(fn ($option) => filter_var($option['is_available'] ?? true, FILTER_VALIDATE_BOOLEAN))
            ->firstWhere('name', $selected['name']);
    }

    private function resolveSelectedAddOns(array $options, array $selected): array
    {
        $names = collect($selected)->pluck('name')->filter()->all();

        return collect($options)
            ->filter(fn ($option) => filter_var($option['is_available'] ?? true, FILTER_VALIDATE_BOOLEAN))
            ->filter(fn ($option) => in_array($option['name'] ?? null, $names, true))
            ->values()
            ->all();
    }

    private function appendEtaToOrderPayload(Order $order): array
    {
        $payload = $order->toArray();
        $eta = $this->etaPayloadForOrder($order);

        $payload['eta'] = $eta;
        $payload['delivery_distance_km'] = $eta['travel_distance_km'] ?? null;
        $payload['estimated_delivery_label'] = $eta['eta_range'] ?? null;
        $payload['estimated_delivery_minutes'] = $eta['eta_minutes'] ?? null;
        $payload['payment_summary'] = app(OrderPaymentService::class)->statusPayload($order);
        $payload['active_payment_attempt'] = $payload['payment_summary']['active_attempt'] ?? null;

        if (isset($payload['restaurant']) && is_array($payload['restaurant'])) {
            if (($eta['eta_minutes'] ?? null) !== null) {
                $payload['restaurant']['delivery_time'] = $eta['eta_minutes'];
            }
            $payload['restaurant']['logo_image'] = $this->resolveStorageUrl(
                $payload['restaurant']['logo_image'] ?? $payload['restaurant']['logo'] ?? null
            );
            $payload['restaurant']['logo'] = $payload['restaurant']['logo_image'];
            $payload['restaurant']['banner_image'] = $this->resolveStorageUrl(
                $payload['restaurant']['banner_image'] ?? $payload['restaurant']['image'] ?? null
            );
            $payload['restaurant']['eta_minutes'] = $eta['eta_minutes'];
            $payload['restaurant']['eta_range'] = $eta['eta_range'];
            $payload['restaurant']['travel_minutes'] = $eta['traffic_travel_minutes'];
            $payload['restaurant']['travel_distance_km'] = $eta['travel_distance_km'];
            $payload['restaurant']['preparation_minutes'] = $eta['preparation_minutes'];
        }

        return $payload;
    }

    private function resolveStorageUrl(?string $path): ?string
    {
        $value = trim((string) $path);
        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        $normalized = ltrim($value, '/');
        if (str_starts_with($normalized, 'storage/')) {
            return asset($normalized);
        }

        return MediaStorage::url($normalized);
    }

    private function etaPayloadForOrder(Order $order): array
    {
        return app(GoogleMapsEtaService::class)->estimateDelivery(
            $order->restaurant?->latitude !== null ? (float) $order->restaurant->latitude : null,
            $order->restaurant?->longitude !== null ? (float) $order->restaurant->longitude : null,
            $order->delivery_lat !== null ? (float) $order->delivery_lat : null,
            $order->delivery_lng !== null ? (float) $order->delivery_lng : null,
            (int) ($order->preparation_time_minutes ?? $order->restaurant?->order_lead_time ?? 20),
            $order->driver?->latitude !== null ? (float) $order->driver->latitude : null,
            $order->driver?->longitude !== null ? (float) $order->driver->longitude : null,
        );
    }
}

