<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\DeliveryArea;
use App\Models\Order;
use App\Models\ParcelOrder;
use App\Models\ParcelVehicleType;
use App\Models\PromoCode;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\GatewayRegistry;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ParcelController extends Controller
{
    public function vehicleTypes()
    {
        $vehicleTypes = ParcelVehicleType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $vehicleTypes,
        ]);
    }

    public function estimate(Request $request)
    {
        if (! $this->parcelDeliveryEnabled()) {
            return response()->json([
                'success' => false,
                'message' => 'Parcel delivery is currently unavailable.',
            ], 503);
        }

        $validator = $this->validator($request, false);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $pricing = $this->pricing($request);

        return response()->json([
            'success' => true,
            'data' => $pricing,
        ]);
    }

    public function store(Request $request)
    {
        if (! $this->parcelDeliveryEnabled()) {
            return response()->json([
                'success' => false,
                'message' => 'Parcel delivery is currently unavailable.',
            ], 503);
        }

        $validator = $this->validator($request, true);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $chosen = ParcelVehicleType::query()->where('is_active', true)->find($request->input('vehicle_type_id'));
        if (! $chosen) {
            return response()->json(['success' => false, 'message' => 'Choose a vehicle that is available for parcels.', 'errors' => ['vehicle_type_id' => ['This vehicle is not available.']]], 422);
        }
        if ((float) $request->input('weight_kg') > (float) $chosen->max_weight_kg) {
            $max = rtrim(rtrim(number_format((float) $chosen->max_weight_kg, 2, '.', ''), '0'), '.');

            return response()->json(['success' => false, 'message' => "{$chosen->name} carries up to {$max} kg. Choose a larger vehicle.", 'errors' => ['weight_kg' => ["Over the {$max} kg limit of {$chosen->name}."]]], 422);
        }

        if ((float) $request->input('weight_kg') < (float) $chosen->min_weight_kg) {
            $min = rtrim(rtrim(number_format((float) $chosen->min_weight_kg, 2, '.', ''), '0'), '.');

            return response()->json(['success' => false, 'message' => "{$chosen->name} is for parcels of {$min} kg or more. Choose a smaller vehicle.", 'errors' => ['weight_kg' => ["Under the {$min} kg minimum of {$chosen->name}."]]], 422);
        }

        $pricing = $this->pricing($request);
        $pickup = $this->addressPayload($request, 'pickup');
        $drop = $this->addressPayload($request, 'drop');
        $areaError = $this->parcelAreaError($pickup, $drop);
        if ($areaError) {
            return response()->json([
                'success' => false,
                'message' => $areaError,
            ], 422);
        }
        $paymentMethod = $request->input('payment_method', 'cod');
        $isWallet = $paymentMethod === 'wallet';
        $isCashOnDelivery = $paymentMethod === 'cod';
        $paymentError = $this->paymentMethodError($paymentMethod);
        if ($paymentError) {
            return response()->json([
                'success' => false,
                'message' => $paymentError,
            ], 422);
        }
        $senderPhone = PhoneNumber::normalize((string) $request->input('sender_phone', $request->user()->phone));
        $receiverPhone = PhoneNumber::normalize((string) $request->input('receiver_phone', ''));

        DB::beginTransaction();

        try {
            $order = Order::create([
                'service_type' => 'parcel',
                'customer_id' => $request->user()->id,
                'restaurant_id' => null,
                'order_type' => 'delivery',
                'items' => [[
                    'name' => $request->input('content', 'Parcel'),
                    'quantity' => 1,
                    'package_type' => $request->input('package_type', 'Box'),
                    'weight_kg' => (float) $request->input('weight_kg', 0),
                    'total' => $pricing['total'],
                ]],
                'subtotal' => $pricing['subtotal'],
                'delivery_fee' => $pricing['delivery_fee'],
                'platform_fee' => $pricing['platform_fee'],
                'tax' => $pricing['tax'],
                'discount' => $pricing['discount'],
                'total' => $pricing['total'],
                'payment_method' => $paymentMethod,
                'delivery_payment_mode' => $isCashOnDelivery ? 'cod' : 'online',
                'payment_status' => $isWallet ? 'success' : 'pending',
                'status' => $isWallet || $isCashOnDelivery ? 'pending' : 'payment_pending',
                'customer_name' => $request->input('sender_name', $request->user()->name),
                'customer_phone' => $senderPhone,
                'customer_address' => $pickup,
                'delivery_address' => $drop['address'],
                'delivery_lat' => $drop['latitude'],
                'delivery_lng' => $drop['longitude'],
                'scheduled_time' => $request->filled('scheduled_time') ? $request->date('scheduled_time') : null,
                'delivery_otp' => random_int(1000, 9999),
                'special_instructions' => $this->parcelDriverInstruction($request),
            ]);

            ParcelOrder::create([
                'order_id' => $order->id,
                'parcel_vehicle_type_id' => $request->input('vehicle_type_id'),
                'package_type' => $request->input('package_type', 'Box'),
                'weight_kg' => (float) $request->input('weight_kg', 0),
                'declared_weight_kg' => (float) $request->input('weight_kg', 0),
                'weight_verification_status' => 'pending',
                'length_cm' => $request->input('length_cm'),
                'width_cm' => $request->input('width_cm'),
                'height_cm' => $request->input('height_cm'),
                'content' => $request->input('content'),
                'is_fragile' => $request->boolean('is_fragile'),
                'insurance_requested' => $request->boolean('insurance_requested'),
                'delivery_option' => $request->input('delivery_option', 'standard'),
                'pickup_address' => $pickup,
                'drop_address' => $drop,
                'sender_name' => $request->input('sender_name', $request->user()->name),
                'sender_phone' => $senderPhone,
                'receiver_name' => $request->input('receiver_name'),
                'receiver_phone' => $receiverPhone,
                'gst_number' => $request->input('gst_number'),
                'pickup_otp' => random_int(1000, 9999),
                'delivery_otp' => $order->delivery_otp,
                'pricing_breakdown' => $pricing,
                'coupon_code' => $pricing['coupon_code'],
            ]);

            if ($pricing['coupon_code']) {
                PromoCode::where('code', $pricing['coupon_code'])->increment('used_count');
            }

            if ($paymentMethod === 'wallet') {
                $wallet = Wallet::where('user_id', $request->user()->id)->lockForUpdate()->first();
                if (! $wallet || $wallet->balance < $pricing['total']) {
                    throw new \RuntimeException('Insufficient wallet balance.');
                }

                $wallet->decrement('balance', $pricing['total']);
                $wallet->refresh();

                WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'user_id' => $request->user()->id,
                    'type' => 'debit',
                    'amount' => $pricing['total'],
                    'balance_after' => $wallet->balance,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'description' => "Parcel booking #{$order->order_number}",
                ]);

                $order->update(['payment_status' => 'success']);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Parcel booked successfully',
                'data' => $this->payload($order->fresh(['parcelOrder.vehicleType', 'driver'])),
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to book parcel: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function index(Request $request)
    {
        $orders = Order::query()
            ->where('customer_id', $request->user()->id)
            ->where('service_type', 'parcel')
            ->with(['parcelOrder.vehicleType', 'driver'])
            ->latest()
            ->paginate(20);

        $orders->getCollection()->transform(fn (Order $order) => $this->payload($order));

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }

    public function show(Request $request, Order $order)
    {
        abort_unless((int) $order->customer_id === (int) $request->user()->id, 403);
        abort_unless($order->service_type === 'parcel', 404);

        return response()->json([
            'success' => true,
            'data' => $this->payload($order->load(['parcelOrder.vehicleType', 'driver'])),
        ]);
    }

    public function track(Request $request, Order $order)
    {
        abort_unless((int) $order->customer_id === (int) $request->user()->id, 403);
        abort_unless($order->service_type === 'parcel', 404);

        $order->load(['parcelOrder.vehicleType', 'driver']);

        return response()->json([
            'success' => true,
            'data' => [
                'order' => $this->payload($order),
                'driver_location' => $order->driver_id ? cache("driver_location_{$order->driver_id}") : null,
                'status_text' => $this->statusText($order->status),
            ],
        ]);
    }

    public function verifyPickup(Request $request, Order $order)
    {
        $this->authorizeParcelHandoff($request, $order);

        $validated = $request->validate([
            'otp' => ['required', 'digits:4'],
        ]);

        $parcel = $order->load('parcelOrder')->parcelOrder;
        abort_unless($parcel, 404);

        if ($parcel->pickup_verified_at) {
            return response()->json([
                'success' => true,
                'message' => 'Pickup already verified.',
                'data' => $this->payload($order->fresh(['parcelOrder.vehicleType', 'driver']), false),
            ]);
        }

        if (! in_array($order->status, ['ready_for_pickup', 'reached_pickup'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This parcel is not ready for pickup verification in its current state.',
            ], 422);
        }

        if (! in_array($parcel->weight_verification_status, ['matched', 'adjusted'], true)) {
            return response()->json([
                'success' => false,
                'message' => $parcel->weight_verification_status === 'overweight'
                    ? 'This parcel is overweight for the assigned vehicle and cannot be picked up.'
                    : 'Parcel weight must be verified before pickup.',
            ], 422);
        }

        if ((string) $parcel->pickup_otp !== (string) $validated['otp']) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid pickup OTP.',
            ], 422);
        }

        $parcel->update(['pickup_verified_at' => now()]);
        $order->update([
            'status' => 'picked_up',
            'otp_verified' => true,
            'otp_verified_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pickup verified successfully.',
            'data' => $this->payload($order->fresh(['parcelOrder.vehicleType', 'driver']), false),
        ]);
    }

    public function verifyDelivery(Request $request, Order $order)
    {
        $this->authorizeParcelHandoff($request, $order);

        $validated = $request->validate([
            'otp' => ['required', 'digits:4'],
        ]);

        $parcel = $order->load('parcelOrder')->parcelOrder;
        abort_unless($parcel, 404);

        if ($order->status === 'delivered' && $parcel->delivery_verified_at) {
            return response()->json([
                'success' => true,
                'message' => 'Delivery already verified.',
                'data' => $this->payload($order->fresh(['parcelOrder.vehicleType', 'driver']), false),
            ]);
        }

        if (! $parcel->pickup_verified_at) {
            return response()->json([
                'success' => false,
                'message' => 'Pickup must be verified before delivery can be completed.',
            ], 422);
        }

        if (! in_array($order->status, ['picked_up', 'on_the_way'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This parcel is not in a deliverable state.',
            ], 422);
        }

        if ($order->payment_status === 'pending_adjustment') {
            return response()->json([
                'success' => false,
                'message' => 'The customer has an unpaid weight adjustment for this order. Delivery cannot be completed until payment is received.',
            ], 422);
        }

        if (in_array($order->payment_method, ['razorpay', 'stripe', 'cashfree'], true) && $order->payment_status !== 'success') {
            return response()->json([
                'success' => false,
                'message' => 'Online payment is not completed yet. Delivery cannot be completed until payment is received.',
            ], 422);
        }

        if ((string) $parcel->delivery_otp !== (string) $validated['otp']) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid delivery OTP.',
            ], 422);
        }

        $parcel->update(['delivery_verified_at' => now()]);
        $order->update([
            'status' => 'delivered',
            'delivered_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Delivery verified successfully.',
            'data' => $this->payload($order->fresh(['parcelOrder.vehicleType', 'driver']), false),
        ]);
    }

    private function validator(Request $request, bool $requirePayment)
    {
        return Validator::make($request->all(), [
            'vehicle_type_id' => ($requirePayment ? 'required' : 'nullable') . '|integer|exists:parcel_vehicle_types,id',
            'package_type' => 'required|string|max:64',
            'weight_kg' => 'required|numeric|min:0.1|max:500',
            'length_cm' => 'nullable|numeric|min:1|max:1000',
            'width_cm' => 'nullable|numeric|min:1|max:1000',
            'height_cm' => 'nullable|numeric|min:1|max:1000',
            'content' => ($requirePayment ? 'required' : 'nullable') . '|string|max:255',
            'is_fragile' => 'nullable|boolean',
            'insurance_requested' => 'nullable|boolean',
            'delivery_option' => 'required|in:standard,express,same_day',
            'pickup_address' => 'required|string|max:1000',
            'pickup_city' => 'nullable|string|max:120',
            'pickup_lat' => 'nullable|numeric',
            'pickup_lng' => 'nullable|numeric',
            'drop_address' => 'required|string|max:1000',
            'drop_city' => 'nullable|string|max:120',
            'drop_lat' => 'nullable|numeric',
            'drop_lng' => 'nullable|numeric',
            'sender_name' => 'nullable|string|max:120',
            'sender_phone' => 'nullable|string|max:30',
            'receiver_name' => ($requirePayment ? 'required' : 'nullable') . '|string|max:120',
            'receiver_phone' => ($requirePayment ? 'required' : 'nullable') . '|string|max:30',
            'gst_number' => 'nullable|string|max:20',
            'coupon_code' => 'nullable|string|max:40',
            'payment_method' => ($requirePayment ? 'required' : 'nullable') . '|in:cod,wallet,razorpay,stripe,cashfree',
            'scheduled_time' => 'nullable|date|after:now',
            'notes' => 'nullable|string|max:1000',
        ]);
    }

    private function pricing(Request $request): array
    {
        $maxWeight = max(0.1, (float) AppSetting::getValue('parcel_max_weight_kg', 30));
        $weight = min($maxWeight, max(0.1, (float) $request->input('weight_kg', 1)));
        $option = $request->input('delivery_option', 'standard');
        $distanceKm = $this->parcelDistanceKm($request);

        $vehicleType = $request->filled('vehicle_type_id')
            ? ParcelVehicleType::find($request->input('vehicle_type_id'))
            : null;

        if ($vehicleType) {
            $base = (float) $vehicleType->base_fare;
            $distanceCharge = $distanceKm !== null
                ? round($distanceKm * (float) $vehicleType->per_km_fare, 2)
                : 0.0;
        } else {
            $base = (float) AppSetting::getValue('parcel_base_fare', 0);
            $distanceCharge = $this->parcelDistanceCharge($distanceKm);
        }

        $weightRate = (float) AppSetting::getValue('parcel_weight_rate_per_kg', 0);
        $weightCharge = round($weight * $weightRate, 2);
        $optionCharge = match ($option) {
            'express' => (float) AppSetting::getValue('parcel_express_fee', 0),
            'same_day' => (float) AppSetting::getValue('parcel_same_day_fee', 0),
            default => (float) AppSetting::getValue('parcel_standard_fee', 0),
        };
        $fragileCharge = $request->boolean('is_fragile') ? (float) AppSetting::getValue('parcel_fragile_fee', 0) : 0.0;
        $insurance = $request->boolean('insurance_requested') ? (float) AppSetting::getValue('parcel_insurance_fee', 0) : 0.0;
        $platformFee = (float) AppSetting::getValue('parcel_platform_fee', 0);
        $subtotal = $base + $weightCharge + $distanceCharge + $optionCharge + $fragileCharge + $insurance;
        $taxRate = max(0.0, (float) AppSetting::getValue('parcel_tax_rate', 0));
        $tax = round($subtotal * ($taxRate / 100), 2);
        $grossTotal = round($subtotal + $platformFee + $tax, 2);

        [$discount, $couponMessage, $appliedCouponCode] = $this->applyCoupon($request, $subtotal);
        $total = max(0.0, round($grossTotal - $discount, 2));

        return [
            'vehicle_type_id' => $vehicleType?->id,
            'vehicle_type_name' => $vehicleType?->name,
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
            'taxes' => $tax > 0 ? [[
                'label' => 'Tax',
                'rate' => $taxRate,
                'amount' => $tax,
            ]] : [],
            'delivery_fee' => round($optionCharge + $weightCharge + $distanceCharge, 2),
            'platform_fee' => $platformFee,
            'tax' => $tax,
            'trip_fare' => round($subtotal, 2),
            'gross_total' => $grossTotal,
            'coupon_code' => $appliedCouponCode,
            'coupon_message' => $couponMessage,
            'discount' => $discount,
            'net_fare' => $total,
            'total' => $total,
            'free_loading_minutes' => (int) AppSetting::getValue('parcel_free_loading_minutes', 0),
            'overtime_rate_per_minute' => (float) AppSetting::getValue('parcel_overtime_rate_per_minute', 0),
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

    /**
     * @return array{0: float, 1: ?string, 2: ?string}
     */
    private function applyCoupon(Request $request, float $subtotal): array
    {
        $code = trim((string) $request->input('coupon_code', ''));
        if ($code === '') {
            return [0.0, null, null];
        }

        $promo = PromoCode::where('code', $code)->first();
        if (! $promo) {
            return [0.0, 'Coupon code not found.', null];
        }

        if (! $promo->isValid()) {
            return [0.0, 'This coupon is no longer valid.', null];
        }

        if ($request->user() && ! $promo->isEligibleForUser($request->user()->id)) {
            return [0.0, 'You are not eligible for this coupon.', null];
        }

        if ($promo->min_order_amount && $subtotal < (float) $promo->min_order_amount) {
            return [0.0, 'Minimum order amount for this coupon is ' . $promo->min_order_amount . '.', null];
        }

        $discount = $promo->calculateDiscount($subtotal);
        if ($discount <= 0) {
            return [0.0, 'This coupon does not apply to this booking.', null];
        }

        return [round($discount, 2), null, $promo->code];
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

    private function paymentMethodError(string $paymentMethod): ?string
    {
        if ($paymentMethod === 'cod') {
            return filter_var(AppSetting::getValue('cod_enabled', '1'), FILTER_VALIDATE_BOOLEAN)
                ? null
                : 'Cash on Delivery is disabled by admin settings.';
        }

        if ($paymentMethod === 'wallet') {
            return null;
        }

        $customerGateways = GatewayRegistry::customerSelectablePaymentProviders();
        if (! array_key_exists($paymentMethod, $customerGateways)) {
            return 'This payment method is not supported.';
        }

        if (! filter_var(AppSetting::getValue('payment_gateway_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            return 'Online payments are disabled by admin settings.';
        }

        $enabledGateways = collect(json_decode((string) AppSetting::getValue('enabled_payment_gateways', '[]'), true) ?: [])
            ->map(fn ($gateway) => strtolower((string) $gateway))
            ->filter(fn ($gateway) => array_key_exists($gateway, $customerGateways))
            ->values();

        if ($enabledGateways->isEmpty()) {
            $fallbackGateway = strtolower((string) AppSetting::getValue('payment_gateway_provider', 'razorpay'));
            if (array_key_exists($fallbackGateway, $customerGateways)) {
                $enabledGateways->push($fallbackGateway);
            }
        }

        return $enabledGateways->contains($paymentMethod)
            ? null
            : GatewayRegistry::providerLabel($paymentMethod).' is disabled by admin settings.';
    }

    private function parcelDriverInstruction(Request $request): ?string
    {
        $instructions = [];

        if ($request->boolean('is_fragile')) {
            $instructions[] = 'Fragile parcel: handle with extra care during pickup and delivery.';
        }

        foreach (['special_instruction', 'notes'] as $key) {
            $value = trim((string) $request->input($key, ''));
            if ($value !== '') {
                $instructions[] = $value;
            }
        }

        return $instructions ? implode("\n", array_unique($instructions)) : null;
    }

    private function parcelDeliveryEnabled(): bool
    {
        return (string) AppSetting::getValue('parcel_delivery_enabled', '1') !== '0';
    }

    private function addressPayload(Request $request, string $prefix): array
    {
        return [
            'address' => $request->input("{$prefix}_address"),
            'city' => $request->input("{$prefix}_city"),
            'latitude' => $request->input("{$prefix}_lat"),
            'longitude' => $request->input("{$prefix}_lng"),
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

    private function payload(Order $order, bool $includeParcelOtps = true): array
    {
        $parcel = $order->parcelOrder;
        if ($parcel && ! $includeParcelOtps) {
            $parcel = (clone $parcel)->makeHidden(['pickup_otp', 'delivery_otp']);
        }

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'service_type' => 'parcel',
            'status' => $order->status,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'subtotal' => (float) $order->subtotal,
            'delivery_fee' => (float) $order->delivery_fee,
            'platform_fee' => (float) $order->platform_fee,
            'tax' => (float) $order->tax,
            'total' => (float) $order->total,
            'created_at' => optional($order->created_at)->toIso8601String(),
            'scheduled_time' => optional($order->scheduled_time)->toIso8601String(),
            'driver' => $order->driver ? [
                'id' => $order->driver->id,
                'name' => $order->driver->name,
                'phone' => $order->driver->phone,
                'rating' => $order->driver_rating,
            ] : null,
            'parcel' => $parcel,
        ];
    }

    /**
     * Only the assigned driver or an admin may execute a handoff action
     * (verifyPickup/verifyDelivery). The customer can read their own parcel's
     * status/OTP through index/show/track, but must not be able to supply
     * that same OTP back to complete their own handoff.
     */
    private function authorizeParcelHandoff(Request $request, Order $order): void
    {
        abort_unless($order->service_type === 'parcel', 404);

        $user = $request->user();
        $isAssignedDriver = (int) $order->driver_id === (int) $user->id;
        $isAdmin = method_exists($user, 'hasRole') && $user->hasRole('admin');

        abort_unless($isAssignedDriver || $isAdmin, 403, 'Only the assigned driver can complete this handoff step.');
    }

    private function statusText(string $status): string
    {
        return match ($status) {
            'pending' => 'Parcel booking is pending confirmation.',
            'confirmed', 'preparing', 'ready_for_pickup' => 'Driver is being assigned for pickup.',
            'reached_pickup' => 'Driver has reached pickup location.',
            'picked_up', 'on_the_way' => 'Parcel is in transit.',
            'delivered' => 'Parcel delivered successfully.',
            'cancelled' => 'Parcel booking has been cancelled.',
            default => 'Parcel status updated.',
        };
    }
}
