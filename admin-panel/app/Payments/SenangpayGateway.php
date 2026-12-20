<?php

namespace App\Payments;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class SenangpayGateway implements PaymentGatewayContract
{
    public function createCustomerPayment(Order $order, PaymentAttempt $attempt): array
    {
        $merchantId = $this->merchantId();
        $secretKey = $this->secretKey();

        $orderId = 'SP-' . $order->id . '-' . $attempt->id . '-' . time();
        $amount = number_format((float) $attempt->amount, 2, '.', '');
        $detail = Str::limit('Order #' . $order->order_number, 95, '');
        $hash = hash_hmac('sha256', $secretKey . $detail . $amount . $orderId, $secretKey);

        $paymentUrl = 'https://app.senangpay.my/payment/' . $merchantId . '?' . http_build_query([
            'detail' => $detail,
            'amount' => $amount,
            'order_id' => $orderId,
            'hash' => $hash,
            'name' => $order->customer_name ?: 'Customer',
            'email' => $order->customer?->email ?: '',
            'phone' => $order->customer_phone ?: '',
        ]);

        return [
            'gateway_reference' => $orderId,
            'payment_link_id' => $orderId,
            'payment_link' => $paymentUrl,
            'qr_reference' => $paymentUrl,
            'payload' => ['order_id' => $orderId],
            'response' => [
                'order_id' => $orderId,
                'payment_url' => $paymentUrl,
            ],
        ];
    }

    public function createPaymentLink(Order $order, PaymentAttempt $attempt): array
    {
        return $this->createCustomerPayment($order, $attempt);
    }

    public function verifyWebhook(Request $request): array
    {
        $orderId = $request->input('order_id');
        $statusId = $request->input('status_id');

        if (! $orderId) {
            throw new RuntimeException('SenangPay callback is missing order_id.');
        }

        $merchantId = $this->merchantId();
        $secretKey = $this->secretKey();
        $hash = md5($merchantId . $secretKey . $orderId);

        $response = Http::get('https://app.senangpay.my/apiv1/query_transaction_status', [
            'merchant_id' => $merchantId,
            'transaction_reference' => $orderId,
            'hash' => $hash,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to verify SenangPay payment.');
        }

        $payload = $response->json();
        $status = (string) data_get($payload, 'data.status', $statusId);

        return [
            'event_id' => $orderId,
            'event' => 'payment.status',
            'gateway_reference' => $orderId,
            'payment_link_id' => $orderId,
            'transaction_id' => data_get($payload, 'data.transaction_id', $orderId),
            'payment_attempt_id' => null,
            'status' => $status === '1' ? 'success' : ($status === '2' ? 'pending' : 'failed'),
            'amount' => null,
            'payload' => $payload,
        ];
    }

    public function closePaymentAttempt(PaymentAttempt $attempt): void
    {
    }

    private function merchantId(): string
    {
        $value = AppSetting::getValue('senangpay_merchant_id');
        if (! $value) {
            throw new RuntimeException('SenangPay is not configured.');
        }

        return (string) $value;
    }

    private function secretKey(): string
    {
        $value = AppSetting::getValue('senangpay_secret_key');
        if (! $value) {
            throw new RuntimeException('SenangPay is not configured.');
        }

        return (string) $value;
    }
}
