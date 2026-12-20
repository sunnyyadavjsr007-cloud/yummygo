<?php

namespace App\Payments;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SslcommerzGateway implements PaymentGatewayContract
{
    public function createCustomerPayment(Order $order, PaymentAttempt $attempt): array
    {
        $tranId = 'SSLC_' . $order->id . '_' . $attempt->id . '_' . time();

        $response = Http::asForm()->post($this->baseUrl() . '/gwprocess/v4/api.php', [
            'store_id' => $this->storeId(),
            'store_passwd' => $this->storePassword(),
            'total_amount' => round((float) $attempt->amount, 2),
            'currency' => $attempt->currency,
            'tran_id' => $tranId,
            'success_url' => route('webhooks.order-payments', ['gateway' => 'sslcommerz']),
            'fail_url' => route('webhooks.order-payments', ['gateway' => 'sslcommerz']),
            'cancel_url' => route('webhooks.order-payments', ['gateway' => 'sslcommerz']),
            'cus_name' => $order->customer_name ?: 'Customer',
            'cus_email' => $order->customer?->email ?: 'customer' . $order->customer_id . '@example.com',
            'cus_add1' => $order->delivery_address ?: 'N/A',
            'cus_phone' => $order->customer_phone ?: '01700000000',
            'shipping_method' => 'NO',
            'product_name' => 'Order #' . $order->order_number,
            'product_category' => 'General',
            'product_profile' => 'general',
            'value_a' => (string) $attempt->id,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to create SSLCommerz order.');
        }

        $payload = $response->json();
        if (strtoupper((string) ($payload['status'] ?? '')) !== 'SUCCESS' || empty($payload['GatewayPageURL'])) {
            throw new RuntimeException('SSLCommerz did not return a payment gateway URL: ' . ($payload['failedreason'] ?? 'unknown error'));
        }

        return [
            'gateway_reference' => $tranId,
            'payment_link_id' => $tranId,
            'payment_link' => $payload['GatewayPageURL'],
            'qr_reference' => $payload['GatewayPageURL'],
            'payload' => $payload,
            'response' => [
                'tran_id' => $tranId,
                'payment_url' => $payload['GatewayPageURL'],
            ],
        ];
    }

    public function createPaymentLink(Order $order, PaymentAttempt $attempt): array
    {
        return $this->createCustomerPayment($order, $attempt);
    }

    public function verifyWebhook(Request $request): array
    {
        $valId = $request->input('val_id');
        $tranId = $request->input('tran_id');
        $attemptId = $request->input('value_a');

        if (! $valId) {
            throw new RuntimeException('SSLCommerz callback is missing val_id.');
        }

        $response = Http::get($this->baseUrl() . '/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => $this->storeId(),
            'store_passwd' => $this->storePassword(),
            'format' => 'json',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to verify SSLCommerz payment.');
        }

        $payload = $response->json();
        $status = strtoupper((string) ($payload['status'] ?? ''));

        return [
            'event_id' => $valId,
            'event' => 'payment.' . strtolower($status ?: 'unknown'),
            'gateway_reference' => $payload['tran_id'] ?? $tranId,
            'payment_link_id' => $payload['tran_id'] ?? $tranId,
            'transaction_id' => $payload['bank_tran_id'] ?? $payload['tran_id'] ?? $tranId,
            'payment_attempt_id' => $attemptId,
            'status' => in_array($status, ['VALID', 'VALIDATED'], true) ? 'success' : 'failed',
            'amount' => isset($payload['amount']) ? (float) $payload['amount'] : null,
            'payload' => $payload,
        ];
    }

    public function closePaymentAttempt(PaymentAttempt $attempt): void
    {
    }

    private function storeId(): string
    {
        $value = AppSetting::getValue('sslcommerz_store_id');
        if (! $value) {
            throw new RuntimeException('SSLCommerz is not configured.');
        }

        return (string) $value;
    }

    private function storePassword(): string
    {
        $value = AppSetting::getValue('sslcommerz_store_password');
        if (! $value) {
            throw new RuntimeException('SSLCommerz is not configured.');
        }

        return (string) $value;
    }

    private function baseUrl(): string
    {
        return AppSetting::getValue('sslcommerz_mode', 'test') === 'live'
            ? 'https://securepay.sslcommerz.com'
            : 'https://sandbox.sslcommerz.com';
    }
}
