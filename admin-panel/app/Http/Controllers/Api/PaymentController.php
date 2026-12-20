<?php

namespace App\Http\Controllers\Api;

use App\Events\NewOrderEvent;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Transaction;
use App\Services\OrderReleaseService;
use App\Services\OrderStatusPushService;
use App\Support\PhoneNumber;
use App\Support\GatewayRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Stripe\PaymentIntent;
use Stripe\Stripe;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function createPayment(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'payment_method' => 'required|in:razorpay,stripe,cashfree,card,upi',
            'gateway' => 'nullable|in:razorpay,stripe,cashfree',
            'payment_gateway' => 'nullable|in:razorpay,stripe,cashfree',
            'payment_gateway_provider' => 'nullable|in:razorpay,stripe,cashfree',
        ]);

        $order = Order::where('customer_id', auth()->id())
            ->where('payment_status', 'pending')
            ->findOrFail($request->order_id);

        $paymentMethod = $this->resolveCustomerPaymentMethod($request, $request->payment_method);

        $unavailable = $this->gatewayUnavailableResponse($paymentMethod);
        if ($unavailable) {
            return $unavailable;
        }

        if ($paymentMethod === 'razorpay') {
            $key = AppSetting::getValue('razorpay_key', config('services.razorpay.key'));
            $secret = AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));

            if (! $key || ! $secret) {
                return response()->json([
                    'success' => false,
                    'message' => 'Razorpay is not configured.',
                ], 503);
            }

            $orderData = [
                'receipt' => 'order_' . $order->order_number,
                'amount' => (int) round($order->total * 100),
                'currency' => strtoupper(AppSetting::getValue('currency_code', 'INR') ?: 'INR'),
                'payment_capture' => 1,
            ];

            $razorpayOrder = Http::withBasicAuth($key, $secret)
                ->acceptJson()
                ->asJson()
                ->post('https://api.razorpay.com/v1/orders', $orderData);

            if (! $razorpayOrder->successful()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to create Razorpay order.',
                ], 502);
            }

            $razorpayOrder = $razorpayOrder->json();
            $customerName = trim((string) ($request->input('customer_name') ?: $order->customer_name ?: $order->customer?->name ?: 'Customer'));
            $customerEmail = trim((string) ($request->input('customer_email') ?: $order->customer?->email ?: ''));
            $customerPhone = $this->cashfreeCustomerPhone($request->input('customer_phone') ?: $order->customer_phone ?: $order->customer?->phone);
            return response()->json([
                'success' => true,
                'data' => [
                    'payment_method' => 'razorpay',
                    'order_id' => $razorpayOrder['id'],
                    'amount' => $razorpayOrder['amount'],
                    'currency' => $razorpayOrder['currency'],
                    'key' => $key,
                    'customer_name' => $customerName,
                    'customer_email' => $customerEmail,
                    'customer_phone' => $customerPhone,
                    'phone' => $customerPhone,
                    'contact' => $customerPhone,
                    'prefill' => [
                        'name' => $customerName,
                        'email' => $customerEmail,
                        'contact' => $customerPhone,
                    ],
                    'readonly' => [
                        'contact' => true,
                    ],
                ],
            ]);
        }

        if ($paymentMethod === 'stripe') {
            $stripeSecret = AppSetting::getValue('stripe_secret', config('services.stripe.secret'));
            $stripeKey = AppSetting::getValue('stripe_key', config('services.stripe.key'));

            if (! $stripeSecret || ! $stripeKey) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stripe is not configured.',
                ], 503);
            }

            Stripe::setApiKey($stripeSecret);

            $currency = strtolower(AppSetting::getValue('currency_code', 'INR') ?: 'INR');
            $paymentIntent = PaymentIntent::create([
                'amount' => (int) round($order->total * 100),
                'currency' => $currency,
                'metadata' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                ],
            ]);

            return response()->json([
                'success' => true,
                'data' => [
                    'payment_method' => 'stripe',
                    'client_secret' => $paymentIntent->client_secret,
                    'publishable_key' => $stripeKey,
                ],
            ]);
        }

        if ($paymentMethod === 'cashfree') {
            $clientId = AppSetting::getValue('cashfree_client_id', AppSetting::getValue('cashfree_key', config('services.cashfree.client_id')));
            $clientSecret = AppSetting::getValue('cashfree_client_secret', AppSetting::getValue('cashfree_secret', config('services.cashfree.client_secret')));
            $apiVersion = config('services.cashfree.api_version', '2022-09-01');

            if (! $clientId || ! $clientSecret) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cashfree is not configured.',
                ], 503);
            }

            try {
                $cashfreeOrder = Http::withHeaders([
                    'x-api-version' => $apiVersion,
                    'x-client-id' => $clientId,
                    'x-client-secret' => $clientSecret,
                ])->post($this->cashfreeBaseUrl() . '/pg/orders', [
                    'order_id' => 'ORDER_' . $order->id . '_' . time(),
                    'order_amount' => round($order->total, 2),
                    'order_currency' => strtoupper(AppSetting::getValue('currency_code', 'INR') ?: 'INR'),
                    'order_note' => 'Payment to ' . AppSetting::getValue('app_name', config('app.name')),
                    'order_tags' => [
                        'app_name' => AppSetting::getValue('app_name', config('app.name')),
                    ],
                    'customer_details' => [
                        'customer_id' => 'CUST_' . $order->customer_id,
                        'customer_email' => $order->customer->email ?? '',
                        'customer_phone' => $order->customer_phone,
                    ],
                ]);

                if ($cashfreeOrder->failed()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unable to create Cashfree order: ' . $cashfreeOrder->body(),
                    ], 502);
                }

                $cashfreeOrderData = $cashfreeOrder->json();

                return response()->json([
                    'success' => true,
                    'data' => [
                        'payment_method' => 'cashfree',
                        'order_id' => $cashfreeOrderData['order_id'] ?? null,
                        'payment_session_id' => $cashfreeOrderData['payment_session_id'] ?? null,
                        'order_token' => $cashfreeOrderData['order_token'] ?? null,
                        'environment' => AppSetting::getValue('cashfree_mode', 'test') === 'test' ? 'sandbox' : 'production',
                    ],
                ]);
            } catch (\Exception $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cashfree error: ' . $e->getMessage(),
                ], 502);
            }
        }

        return response()->json([
            'success' => false,
            'message' => ucfirst($paymentMethod) . ' payments are not available in this app build.',
        ], 400);
    }

    public function cancelPayment(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'reason' => 'nullable|string|max:255',
        ]);

        $order = Order::where('customer_id', auth()->id())
            ->where('payment_status', 'pending')
            ->findOrFail($request->order_id);

        $order->update([
            'payment_status' => 'failed',
            'status' => 'cancelled',
            'cancellation_reason' => $request->input('reason', 'Payment cancelled before completion'),
            'cancelled_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Payment cancelled and order closed.',
        ]);
    }

    public function verifyPayment(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'payment_id' => 'required|string',
            'payment_method' => 'required|in:razorpay,stripe,cashfree,card,upi',
            'gateway' => 'nullable|in:razorpay,stripe,cashfree',
            'payment_gateway' => 'nullable|in:razorpay,stripe,cashfree',
            'payment_gateway_provider' => 'nullable|in:razorpay,stripe,cashfree',
            'razorpay_order_id' => 'required_if:payment_method,razorpay|string',
            'razorpay_signature' => 'required_if:payment_method,razorpay|string',
            'stripe_payment_intent_id' => 'required_if:payment_method,stripe|string',
        ]);

        $order = Order::where('customer_id', auth()->id())
            ->findOrFail($request->order_id);

        if ($order->payment_status === 'success') {
            return response()->json([
                'success' => true,
                'message' => 'Payment already verified successfully',
            ]);
        }

        $paymentMethod = $this->resolveCustomerPaymentMethod($request, $request->payment_method);

        if ($paymentMethod === 'razorpay') {
            $secret = AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));
            if (! $secret) {
                return response()->json([
                    'success' => false,
                    'message' => 'Razorpay is not configured.',
                ], 503);
            }

            $payload = $request->razorpay_order_id . '|' . $request->payment_id;
            $expectedSignature = hash_hmac('sha256', $payload, $secret);
            if (! $request->razorpay_signature || ! hash_equals($expectedSignature, $request->razorpay_signature)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment signature verification failed.',
                ], 422);
            }
        }

        if ($paymentMethod === 'stripe') {
            $stripeSecret = AppSetting::getValue('stripe_secret', config('services.stripe.secret'));
            if (! $stripeSecret) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stripe is not configured.',
                ], 503);
            }

            Stripe::setApiKey($stripeSecret);

            try {
                $paymentIntent = PaymentIntent::retrieve($request->stripe_payment_intent_id);

                // Verify the payment intent status
                if ($paymentIntent->status !== 'succeeded') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Payment was not successful. Status: ' . $paymentIntent->status,
                    ], 422);
                }

                // Verify the amount matches
                if ($paymentIntent->amount !== (int) round($order->total * 100)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Payment amount does not match order total.',
                    ], 422);
                }
            } catch (\Exception $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to verify Stripe payment: ' . $e->getMessage(),
                ], 422);
            }
        }

        if ($paymentMethod === 'cashfree') {
            $clientId = AppSetting::getValue('cashfree_client_id', AppSetting::getValue('cashfree_key', config('services.cashfree.client_id')));
            $clientSecret = AppSetting::getValue('cashfree_client_secret', AppSetting::getValue('cashfree_secret', config('services.cashfree.client_secret')));
            $apiVersion = config('services.cashfree.api_version', '2022-09-01');

            if (! $clientId || ! $clientSecret) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cashfree is not configured.',
                ], 503);
            }

            $expectedPrefix = 'ORDER_' . $order->id . '_';
            if (! str_starts_with($request->payment_id, $expectedPrefix)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cashfree order does not match this checkout.',
                ], 422);
            }

            try {
                $response = null;
                $cashfreeOrder = [];
                for ($attempt = 0; $attempt < 4; $attempt++) {
                    $response = Http::withHeaders([
                        'x-api-version' => $apiVersion,
                        'x-client-id' => $clientId,
                        'x-client-secret' => $clientSecret,
                    ])->get($this->cashfreeBaseUrl() . '/pg/orders/' . $request->payment_id);

                    if ($response->successful()) {
                        $cashfreeOrder = $response->json();
                        if (strtoupper((string) ($cashfreeOrder['order_status'] ?? '')) === 'PAID') {
                            break;
                        }
                    }

                    if ($attempt < 3) {
                        usleep(750000);
                    }
                }

                if (! $response || $response->failed()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unable to verify Cashfree payment.',
                    ], 422);
                }

                $cashfreeStatus = strtoupper((string) ($cashfreeOrder['order_status'] ?? 'UNKNOWN'));
                if ($cashfreeStatus !== 'PAID') {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cashfree payment is not confirmed yet. Status: ' . $cashfreeStatus . '.',
                    ], 422);
                }

                $paymentsResponse = Http::withHeaders([
                    'x-api-version' => $apiVersion,
                    'x-client-id' => $clientId,
                    'x-client-secret' => $clientSecret,
                ])->get($this->cashfreeBaseUrl() . '/pg/orders/' . $request->payment_id . '/payments');
                $payments = $paymentsResponse->successful() ? $paymentsResponse->json() : [];
                if (isset($payments['payments'])) {
                    $payments = $payments['payments'];
                }
                $successfulPayment = collect($payments)->first(
                    fn ($payment) => strtoupper((string) ($payment['payment_status'] ?? '')) === 'SUCCESS'
                );

                $reportedAmount = $successfulPayment['payment_amount']
                    ?? $cashfreeOrder['order_amount']
                    ?? null;
                if ($reportedAmount === null) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cashfree did not return the paid amount for verification.',
                    ], 422);
                }

                $paidMinor = (int) round(((float) $reportedAmount) * 100);
                $expectedMinor = (int) round(((float) $order->total) * 100);
                if ($paidMinor !== $expectedMinor) {
                    \Log::warning('Cashfree paid amount mismatch', [
                        'order_id' => $order->id,
                        'cashfree_order_id' => $request->payment_id,
                        'paid_amount' => $reportedAmount,
                        'expected_amount' => $order->total,
                    ]);
                }

                if ($successfulPayment) {
                    $request->merge(['payment_id' => $successfulPayment['cf_payment_id'] ?? $request->payment_id]);
                }
            } catch (\Exception $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cashfree verification error: ' . $e->getMessage(),
                ], 422);
            }
        }

        $order->update([
            'payment_status' => 'success',
            'payment_id' => $request->payment_id,
            'payment_method' => $paymentMethod,
            'online_payment_verified_at' => now(),
        ]);

        Transaction::firstOrCreate(
            [
                'order_id' => $order->id,
                'transaction_id' => $request->payment_id,
            ],
            [
                'user_id' => auth()->id(),
                'amount' => $order->total,
                'type' => 'payment',
                'status' => 'success',
                'payment_method' => $paymentMethod,
            ]
        );

        $order = $order->fresh(['customer', 'restaurant.owner', 'driver']);
        app(OrderReleaseService::class)->releaseToRestaurant($order);

        $statusPush = app(OrderStatusPushService::class);
        $statusPush->notifyCustomer(
            $order,
            "Payment confirmed. Your order #{$order->order_number} has been placed successfully."
        );

        return response()->json([
            'success' => true,
            'message' => 'Payment verified successfully',
        ]);
    }

    public function createCheckoutPayment(Request $request)
    {
        $this->validateCheckoutPaymentRequest($request);

        $paymentMethod = strtolower((string) $request->payment_method);
        if (! in_array($paymentMethod, ['razorpay', 'stripe', 'cashfree'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Choose Razorpay, Cashfree, or Stripe for online payment.',
            ], 422);
        }

        $unavailable = $this->gatewayUnavailableResponse($paymentMethod);
        if ($unavailable) {
            return $unavailable;
        }

        $summaryResponse = app(OrderController::class)->summary($request);
        $summaryPayload = $summaryResponse->getData(true);
        if ($summaryResponse->getStatusCode() >= 400 || ($summaryPayload['success'] ?? false) !== true) {
            return $summaryResponse;
        }

        $summary = $summaryPayload['data'] ?? [];
        $amount = round((float) ($summary['total'] ?? 0), 2);
        if ($amount <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'This checkout does not require an online payment.',
            ], 422);
        }

        $currency = strtoupper(AppSetting::getValue('currency_code', 'INR') ?: 'INR');
        $token = (string) Str::uuid();
        $orderPayload = $request->only([
            'restaurant_id',
            'items',
            'order_type',
            'delivery_address_id',
            'delivery_address',
            'delivery_lat',
            'delivery_lng',
            'customer_name',
            'customer_phone',
            'coupon_code',
            'special_instructions',
            'scheduled_time',
        ]);
        $orderPayload['payment_method'] = $paymentMethod;

        if ($paymentMethod === 'razorpay') {
            $created = $this->createRazorpayCheckoutPayment($token, $amount, $currency, $request);
        } elseif ($paymentMethod === 'cashfree') {
            $created = $this->createCashfreeCheckoutPayment($token, $amount, $currency, $request);
        } else {
            $created = $this->createStripeCheckoutPayment($token, $amount, $currency);
        }

        Cache::put($this->checkoutPaymentCacheKey($token), [
            'user_id' => $request->user()->id,
            'payment_method' => $paymentMethod,
            'amount' => $amount,
            'currency' => $currency,
            'gateway_reference' => $created['gateway_reference'],
            'order_payload' => $orderPayload,
            'summary' => $summary,
            'created_at' => now()->toIso8601String(),
        ], now()->addMinutes(20));

        return response()->json([
            'success' => true,
            'data' => array_merge($created['client'], [
                'checkout_payment_token' => $token,
                'gateway' => $paymentMethod,
                'amount' => $amount,
                'amount_minor' => (int) round($amount * 100),
                'currency' => $currency,
            ]),
        ]);
    }

    public function verifyCheckoutPayment(Request $request)
    {
        $validated = $request->validate([
            'checkout_payment_token' => 'required|string',
            'payment_method' => 'required|in:razorpay,stripe,cashfree',
            'payment_id' => 'required|string',
            'razorpay_order_id' => 'required_if:payment_method,razorpay|string',
            'razorpay_signature' => 'required_if:payment_method,razorpay|string',
            'stripe_payment_intent_id' => 'required_if:payment_method,stripe|string',
        ]);

        $token = $validated['checkout_payment_token'];
        $cacheKey = $this->checkoutPaymentCacheKey($token);
        $checkout = Cache::get($cacheKey);
        if (! is_array($checkout)) {
            return response()->json([
                'success' => false,
                'message' => 'Payment session expired. Please try again.',
            ], 422);
        }

        $paymentMethod = strtolower((string) $validated['payment_method']);
        if ((int) ($checkout['user_id'] ?? 0) !== (int) $request->user()->id
            || ($checkout['payment_method'] ?? null) !== $paymentMethod) {
            return response()->json([
                'success' => false,
                'message' => 'Payment session does not match this checkout.',
            ], 403);
        }

        $lockKey = $this->checkoutPaymentCacheKey($token) . ':lock';
        if (! Cache::add($lockKey, '1', now()->addSeconds(60))) {
            return response()->json([
                'success' => false,
                'message' => 'Payment verification is already in progress.',
            ], 409);
        }

        try {
            $verification = match ($paymentMethod) {
                'razorpay' => $this->verifyRazorpayCheckoutPayment($request, $checkout),
                'cashfree' => $this->verifyCashfreeCheckoutPayment($request, $checkout),
                'stripe' => $this->verifyStripeCheckoutPayment($request, $checkout),
            };

            $response = $this->createOrderFromVerifiedCheckout(
                $request,
                $checkout,
                $paymentMethod,
                $verification
            );

            if ($response->getStatusCode() < 400) {
                Cache::forget($cacheKey);
            }

            return $response;
        } finally {
            Cache::forget($lockKey);
        }
    }

    private function resolveCustomerPaymentMethod(Request $request, ?string $requestedMethod = null): string
    {
        $requestedMethod = strtolower(trim((string) ($requestedMethod ?? $request->input('payment_method'))));
        if (! in_array($requestedMethod, ['card', 'upi'], true)) {
            return $requestedMethod;
        }

        $selectedGateway = strtolower(trim((string) (
            $request->input('gateway')
            ?: $request->input('payment_gateway')
            ?: $request->input('payment_gateway_provider')
        )));

        if ($selectedGateway !== '' && in_array($selectedGateway, $this->customerSelectablePaymentGatewayKeys(), true)) {
            return $selectedGateway;
        }

        $configured = AppSetting::getValue('payment_gateway_provider', 'razorpay');

        return $this->availableCustomerPaymentGateway($configured) ?? strtolower((string) $configured);
    }
    private function gatewayUnavailableResponse(string $paymentMethod)
    {
        if (GatewayRegistry::isCustomerPaymentGatewayEnabled($paymentMethod)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => GatewayRegistry::customerPaymentGatewayUnavailableMessage($paymentMethod),
        ], 422);
    }

    private function isCustomerPaymentGatewayEnabled(?string $gateway): bool
    {
        if (method_exists(GatewayRegistry::class, 'isCustomerPaymentGatewayEnabled')) {
            return GatewayRegistry::isCustomerPaymentGatewayEnabled($gateway);
        }

        $gateway = strtolower(trim((string) $gateway));

        return $gateway !== ''
            && filter_var(AppSetting::getValue('payment_gateway_enabled', '1'), FILTER_VALIDATE_BOOLEAN)
            && in_array($gateway, $this->enabledCustomerPaymentGatewayKeys(), true);
    }

    private function customerPaymentGatewayUnavailableMessage(?string $gateway = null): string
    {
        if (method_exists(GatewayRegistry::class, 'customerPaymentGatewayUnavailableMessage')) {
            return GatewayRegistry::customerPaymentGatewayUnavailableMessage($gateway);
        }

        if (! filter_var(AppSetting::getValue('payment_gateway_enabled', '1'), FILTER_VALIDATE_BOOLEAN)) {
            return 'Online payment is not available right now.';
        }

        return $this->paymentProviderLabel($gateway) . ' is not enabled for customer payments right now.';
    }
    private function availableCustomerPaymentGateway(?string $preferred = null): ?string
    {
        if (method_exists(GatewayRegistry::class, 'availableCustomerPaymentGateway')) {
            return GatewayRegistry::availableCustomerPaymentGateway($preferred);
        }

        $enabled = $this->enabledCustomerPaymentGatewayKeys();
        $preferred = strtolower(trim((string) $preferred));

        if ($preferred !== '' && in_array($preferred, $enabled, true)) {
            return $preferred;
        }

        return $enabled[0] ?? null;
    }

    private function enabledCustomerPaymentGatewayKeys(): array
    {
        $enabled = json_decode((string) AppSetting::getValue('enabled_payment_gateways', '[]'), true);
        $supported = $this->customerSelectablePaymentGatewayKeys();

        if (! is_array($enabled) || $enabled === []) {
            return $supported;
        }

        return array_values(array_filter(
            array_map(fn ($value) => strtolower(trim((string) $value)), $enabled),
            fn ($value) => in_array($value, $supported, true)
        ));
    }

    private function customerSelectablePaymentGatewayKeys(): array
    {
        if (method_exists(GatewayRegistry::class, 'customerSelectablePaymentProviders')) {
            return array_keys(GatewayRegistry::customerSelectablePaymentProviders());
        }

        return ['razorpay', 'stripe', 'cashfree'];
    }

    private function paymentProviderLabel(?string $gateway): string
    {
        if (method_exists(GatewayRegistry::class, 'providerLabel')) {
            return GatewayRegistry::providerLabel($gateway);
        }

        $labels = [
            'razorpay' => 'Razorpay',
            'stripe' => 'Stripe',
            'cashfree' => 'Cashfree',
        ];
        $normalized = strtolower(trim((string) $gateway));

        return $labels[$normalized] ?? ucfirst($normalized ?: 'gateway');
    }
    private function validateCheckoutPaymentRequest(Request $request): void
    {
        $request->validate([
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
            'payment_method' => 'required|in:razorpay,stripe,cashfree',
            'customer_name' => 'nullable|string',
            'customer_phone' => 'nullable|string',
            'coupon_code' => 'nullable|string',
            'special_instructions' => 'nullable|string|max:1000',
            'scheduled_time' => 'nullable|date|after:now',
        ]);
    }

    private function createRazorpayCheckoutPayment(string $token, float $amount, string $currency, Request $request): array
    {
        $key = AppSetting::getValue('razorpay_key', config('services.razorpay.key'));
        $secret = AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));
        if (! $key || ! $secret) {
            abort(503, 'Razorpay is not configured.');
        }

        $response = Http::withBasicAuth($key, $secret)
            ->acceptJson()
            ->asJson()
            ->post('https://api.razorpay.com/v1/orders', [
                'receipt' => substr('checkout_' . str_replace('-', '', $token), 0, 40),
                'amount' => (int) round($amount * 100),
                'currency' => $currency,
                'payment_capture' => 1,
                'notes' => [
                    'checkout_payment_token' => $token,
                    'user_id' => (string) $request->user()->id,
                    'source' => PaymentAttempt::SOURCE_CUSTOMER_APP,
                ],
            ]);

        if (! $response->successful()) {
            abort(502, 'Unable to create Razorpay payment.');
        }

        $payload = $response->json() ?: [];
        $customerName = trim((string) ($request->input('customer_name') ?: $request->user()->name ?: 'Customer'));
        $customerEmail = trim((string) ($request->input('customer_email') ?: $request->input('email') ?: $request->user()->email ?: ''));
        $customerPhone = $this->cashfreeCustomerPhone($request->input('customer_phone') ?: $request->input('phone') ?: $request->input('contact') ?: $request->user()->phone);
        return [
            'gateway_reference' => $payload['id'] ?? null,
            'client' => [
                'order_id' => $payload['id'] ?? null,
                'amount' => $payload['amount'] ?? (int) round($amount * 100),
                'amount_minor' => $payload['amount'] ?? (int) round($amount * 100),
                'currency' => $payload['currency'] ?? $currency,
                'key' => $key,
                'customer_name' => $customerName,
                'customer_email' => $customerEmail,
                'customer_phone' => $customerPhone,
                'phone' => $customerPhone,
                'contact' => $customerPhone,
                'prefill' => [
                    'name' => $customerName,
                    'email' => $customerEmail,
                    'contact' => $customerPhone,
                ],
                'readonly' => [
                    'contact' => true,
                ],
            ],
        ];
    }

    private function createCashfreeCheckoutPayment(string $token, float $amount, string $currency, Request $request): array
    {
        $clientId = AppSetting::getValue('cashfree_client_id', AppSetting::getValue('cashfree_key', config('services.cashfree.client_id')));
        $clientSecret = AppSetting::getValue('cashfree_client_secret', AppSetting::getValue('cashfree_secret', config('services.cashfree.client_secret')));
        $apiVersion = config('services.cashfree.api_version', '2026-01-01');
        if (! $clientId || ! $clientSecret) {
            abort(503, 'Cashfree is not configured.');
        }

        $cashfreeOrderId = 'CHK_' . $request->user()->id . '_' . time() . '_' . Str::random(8);
        $customerPhone = $this->cashfreeCustomerPhone($request->input('customer_phone') ?: $request->user()->phone);
        $customerEmail = trim((string) ($request->user()->email ?? ''));
        $customerName = trim((string) ($request->input('customer_name') ?: $request->user()->name ?: 'Customer'));
        $customerDetails = [
            'customer_id' => 'CUST_' . $request->user()->id,
            'customer_phone' => $customerPhone,
        ];
        if ($customerEmail !== '' && filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            $customerDetails['customer_email'] = $customerEmail;
        }
        if ($customerName !== '') {
            $customerDetails['customer_name'] = $customerName;
        }

        $requestPayload = [
            'order_id' => $cashfreeOrderId,
            'order_amount' => $amount,
            'order_currency' => $currency,
            'order_note' => 'Checkout payment for ' . AppSetting::getValue('app_name', config('app.name')),
            'order_expiry_time' => now()->addMinutes(20)->toIso8601String(),
            'order_tags' => [
                'checkout_payment_token' => $token,
                'user_id' => (string) $request->user()->id,
                'source' => PaymentAttempt::SOURCE_CUSTOMER_APP,
            ],
            'customer_details' => $customerDetails,
        ];

        $response = Http::withHeaders([
            'x-api-version' => $apiVersion,
            'x-client-id' => $clientId,
            'x-client-secret' => $clientSecret,
            'x-idempotency-key' => $token,
        ])->acceptJson()->asJson()->post($this->cashfreeBaseUrl() . '/pg/orders', $requestPayload);

        if (! $response->successful()) {
            Log::warning('Cashfree checkout order creation failed.', [
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
                'request' => array_merge($requestPayload, [
                    'customer_details' => array_merge($customerDetails, [
                        'customer_phone' => '***' . substr($customerPhone, -4),
                    ]),
                ]),
            ]);

            $body = $response->json() ?: [];
            $message = $body['message']
                ?? $body['error_description']
                ?? $body['error']['message']
                ?? $body['error']['description']
                ?? 'Unable to create Cashfree payment.';
            abort(502, 'Unable to create Cashfree payment: ' . $message);
        }

        $payload = $response->json() ?: [];
        if (empty($payload['payment_session_id'])) {
            Log::warning('Cashfree checkout order response missing payment_session_id.', [
                'cashfree_order_id' => $cashfreeOrderId,
                'response' => $payload,
            ]);
            abort(502, 'Cashfree did not return a payment session.');
        }

        return [
            'gateway_reference' => $payload['order_id'] ?? $cashfreeOrderId,
            'client' => [
                'order_id' => $payload['order_id'] ?? $cashfreeOrderId,
                'payment_session_id' => $payload['payment_session_id'] ?? null,
                'paymentSessionId' => $payload['payment_session_id'] ?? null,
                'payment_session_token' => $payload['payment_session_id'] ?? null,
                'order_token' => $payload['order_token'] ?? null,
                'payment_url' => $payload['payment_link'] ?? null,
                'environment' => AppSetting::getValue('cashfree_mode', 'test') === 'test' ? 'sandbox' : 'production',
            ],
        ];
    }

    private function createStripeCheckoutPayment(string $token, float $amount, string $currency): array
    {
        $stripeSecret = AppSetting::getValue('stripe_secret', config('services.stripe.secret'));
        $stripeKey = AppSetting::getValue('stripe_key', config('services.stripe.key'));
        if (! $stripeSecret || ! $stripeKey) {
            abort(503, 'Stripe is not configured.');
        }

        Stripe::setApiKey($stripeSecret);
        $intent = PaymentIntent::create([
            'amount' => (int) round($amount * 100),
            'currency' => strtolower($currency),
            'automatic_payment_methods' => [
                'enabled' => true,
            ],
            'metadata' => [
                'checkout_payment_token' => $token,
            ],
        ]);

        return [
            'gateway_reference' => $intent->id,
            'client' => [
                'client_secret' => $intent->client_secret,
                'publishable_key' => $stripeKey,
            ],
        ];
    }

    private function verifyRazorpayCheckoutPayment(Request $request, array $checkout): array
    {
        if ($request->razorpay_order_id !== ($checkout['gateway_reference'] ?? null)) {
            abort(422, 'Razorpay order does not match this checkout.');
        }

        $secret = AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));
        if (! $secret) {
            abort(503, 'Razorpay is not configured.');
        }

        $expected = hash_hmac('sha256', $request->razorpay_order_id . '|' . $request->payment_id, $secret);
        if (! hash_equals($expected, (string) $request->razorpay_signature)) {
            abort(422, 'Payment signature verification failed.');
        }

        return [
            'payment_id' => $request->payment_id,
            'gateway_reference' => $request->razorpay_order_id,
            'payload' => [
                'razorpay_order_id' => $request->razorpay_order_id,
                'razorpay_signature' => $request->razorpay_signature,
            ],
        ];
    }

    private function verifyCashfreeCheckoutPayment(Request $request, array $checkout): array
    {
        $cashfreeOrderId = (string) $request->payment_id;
        if ($cashfreeOrderId !== (string) ($checkout['gateway_reference'] ?? '')) {
            abort(422, 'Cashfree order does not match this checkout.');
        }

        $clientId = AppSetting::getValue('cashfree_client_id', AppSetting::getValue('cashfree_key', config('services.cashfree.client_id')));
        $clientSecret = AppSetting::getValue('cashfree_client_secret', AppSetting::getValue('cashfree_secret', config('services.cashfree.client_secret')));
        $apiVersion = config('services.cashfree.api_version', '2026-01-01');
        if (! $clientId || ! $clientSecret) {
            abort(503, 'Cashfree is not configured.');
        }

        $headers = [
            'x-api-version' => $apiVersion,
            'x-client-id' => $clientId,
            'x-client-secret' => $clientSecret,
        ];
        $orderResponse = Http::withHeaders($headers)->get($this->cashfreeBaseUrl() . '/pg/orders/' . $cashfreeOrderId);
        if (! $orderResponse->successful()) {
            abort(422, 'Unable to verify Cashfree payment.');
        }

        $cashfreeOrder = $orderResponse->json() ?: [];
        if (strtoupper((string) ($cashfreeOrder['order_status'] ?? '')) !== 'PAID') {
            abort(422, 'Cashfree payment is not confirmed yet.');
        }

        $paymentsResponse = Http::withHeaders($headers)->get($this->cashfreeBaseUrl() . '/pg/orders/' . $cashfreeOrderId . '/payments');
        $payments = $paymentsResponse->successful() ? ($paymentsResponse->json() ?: []) : [];
        if (isset($payments['payments'])) {
            $payments = $payments['payments'];
        }
        $successfulPayment = collect($payments)->first(
            fn ($payment) => strtoupper((string) ($payment['payment_status'] ?? '')) === 'SUCCESS'
        );

        $reportedAmount = $successfulPayment['payment_amount'] ?? $cashfreeOrder['order_amount'] ?? null;
        if ($reportedAmount === null || round((float) $reportedAmount, 2) !== round((float) ($checkout['amount'] ?? 0), 2)) {
            abort(422, 'Cashfree paid amount does not match checkout total.');
        }

        return [
            'payment_id' => $successfulPayment['cf_payment_id'] ?? $cashfreeOrderId,
            'gateway_reference' => $cashfreeOrderId,
            'payload' => [
                'order' => $cashfreeOrder,
                'payment' => $successfulPayment,
            ],
        ];
    }

    private function verifyStripeCheckoutPayment(Request $request, array $checkout): array
    {
        if ($request->stripe_payment_intent_id !== ($checkout['gateway_reference'] ?? null)) {
            abort(422, 'Stripe payment does not match this checkout.');
        }

        $stripeSecret = AppSetting::getValue('stripe_secret', config('services.stripe.secret'));
        if (! $stripeSecret) {
            abort(503, 'Stripe is not configured.');
        }

        Stripe::setApiKey($stripeSecret);
        $paymentIntent = PaymentIntent::retrieve($request->stripe_payment_intent_id);
        if ($paymentIntent->status !== 'succeeded') {
            abort(422, 'Payment was not successful. Status: ' . $paymentIntent->status);
        }
        if ((int) $paymentIntent->amount !== (int) round(((float) ($checkout['amount'] ?? 0)) * 100)) {
            abort(422, 'Payment amount does not match checkout total.');
        }

        return [
            'payment_id' => $request->stripe_payment_intent_id,
            'gateway_reference' => $request->stripe_payment_intent_id,
            'payload' => [
                'stripe_payment_intent_id' => $request->stripe_payment_intent_id,
            ],
        ];
    }

    private function createOrderFromVerifiedCheckout(Request $request, array $checkout, string $paymentMethod, array $verification)
    {
        $payload = $checkout['order_payload'] ?? [];
        if (! is_array($payload)) {
            abort(422, 'Payment session is missing checkout details.');
        }

        $payload['payment_method'] = $paymentMethod;
        $orderRequest = Request::create('/api/v1/orders', 'POST', $payload);
        $orderRequest->setUserResolver(fn () => $request->user());
        $orderRequest->attributes->set('confirmed_online_payment', [
            'payment_method' => $paymentMethod,
            'payment_id' => $verification['payment_id'],
            'gateway_reference' => $verification['gateway_reference'] ?? null,
            'payload' => $verification['payload'] ?? [],
        ]);

        return app(OrderController::class)->store($orderRequest);
    }

    private function checkoutPaymentCacheKey(string $token): string
    {
        return 'checkout_payment:' . $token;
    }

    private function cashfreeCustomerPhone(?string $phone): string
    {
        $normalized = PhoneNumber::normalize(
            $phone,
            AppSetting::getValue('default_mobile_country_code', '+91')
        );
        $digits = preg_replace('/\D/', '', $normalized) ?: '';

        if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
            $digits = substr($digits, -10);
        }

        if (strlen($digits) !== 10) {
            abort(422, 'Enter a valid 10 digit mobile number for Cashfree payments.');
        }

        return $digits;
    }

    private function cashfreeBaseUrl(): string
    {
        return AppSetting::getValue('cashfree_mode', 'test') === 'test'
            ? 'https://sandbox.cashfree.com'
            : 'https://api.cashfree.com';
    }
}


