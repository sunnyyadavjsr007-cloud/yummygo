<?php

namespace App\Payments;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BkashGateway implements PaymentGatewayContract
{
    public function createCustomerPayment(Order $order, PaymentAttempt $attempt): array
    {
        $token = $this->grantToken();

        $response = Http::withHeaders([
            'Authorization' => $token,
            'X-App-Key' => $this->appKey(),
        ])->acceptJson()->asJson()->post($this->baseUrl() . '/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => (string) $order->customer_id,
            'callbackURL' => route('webhooks.order-payments', ['gateway' => 'bkash']),
            'amount' => number_format((float) $attempt->amount, 2, '.', ''),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $order->order_number . '-' . $attempt->id . '-' . time(),
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to create bKash payment.');
        }

        $payload = $response->json();
        if (empty($payload['bkashURL']) || empty($payload['paymentID'])) {
            throw new RuntimeException('bKash did not return a payment URL: ' . ($payload['statusMessage'] ?? 'unknown error'));
        }

        return [
            'gateway_reference' => $payload['paymentID'],
            'payment_link_id' => $payload['paymentID'],
            'payment_link' => $payload['bkashURL'],
            'qr_reference' => $payload['bkashURL'],
            'payload' => $payload,
            'response' => [
                'payment_id' => $payload['paymentID'],
                'payment_url' => $payload['bkashURL'],
            ],
        ];
    }

    public function createPaymentLink(Order $order, PaymentAttempt $attempt): array
    {
        return $this->createCustomerPayment($order, $attempt);
    }

    public function verifyWebhook(Request $request): array
    {
        $paymentId = $request->input('paymentID');
        if (! $paymentId) {
            throw new RuntimeException('bKash callback is missing paymentID.');
        }

        $token = $this->grantToken();

        // bKash payments must be explicitly executed after the user approves them.
        $response = Http::withHeaders([
            'Authorization' => $token,
            'X-App-Key' => $this->appKey(),
        ])->acceptJson()->asJson()->post($this->baseUrl() . '/tokenized/checkout/execute', [
            'paymentID' => $paymentId,
        ]);

        $payload = $response->successful() ? $response->json() : [];
        $status = $payload['transactionStatus'] ?? null;

        if ($status !== 'Completed') {
            $statusResponse = Http::withHeaders([
                'Authorization' => $token,
                'X-App-Key' => $this->appKey(),
            ])->acceptJson()->asJson()->post($this->baseUrl() . '/tokenized/checkout/payment/status', [
                'paymentID' => $paymentId,
            ]);
            if ($statusResponse->successful()) {
                $payload = $statusResponse->json();
                $status = $payload['transactionStatus'] ?? $status;
            }
        }

        return [
            'event_id' => $payload['trxID'] ?? $paymentId,
            'event' => 'payment.' . strtolower((string) ($status ?: 'unknown')),
            'gateway_reference' => $paymentId,
            'payment_link_id' => $paymentId,
            'transaction_id' => $payload['trxID'] ?? $paymentId,
            'payment_attempt_id' => null,
            'status' => $status === 'Completed' ? 'success' : 'failed',
            'amount' => isset($payload['amount']) ? (float) $payload['amount'] : null,
            'payload' => $payload,
        ];
    }

    public function closePaymentAttempt(PaymentAttempt $attempt): void
    {
    }

    private function grantToken(): string
    {
        $username = AppSetting::getValue('bkash_username');
        $password = AppSetting::getValue('bkash_password');

        if (! $username || ! $password || ! $this->appKey() || ! $this->appSecret()) {
            throw new RuntimeException('bKash is not configured.');
        }

        $response = Http::withHeaders([
            'username' => $username,
            'password' => $password,
        ])->acceptJson()->asJson()->post($this->baseUrl() . '/tokenized/checkout/token/grant', [
            'app_key' => $this->appKey(),
            'app_secret' => $this->appSecret(),
        ]);

        if (! $response->successful() || ! $response->json('id_token')) {
            throw new RuntimeException('Unable to authenticate with bKash: ' . $response->body());
        }

        return $response->json('id_token');
    }

    private function appKey(): string
    {
        return (string) AppSetting::getValue('bkash_app_key');
    }

    private function appSecret(): string
    {
        return (string) AppSetting::getValue('bkash_app_secret');
    }

    private function baseUrl(): string
    {
        return AppSetting::getValue('bkash_mode', 'test') === 'live'
            ? 'https://tokenized.pay.bka.sh/v1.2.0-beta'
            : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';
    }
}
