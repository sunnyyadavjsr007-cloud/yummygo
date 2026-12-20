<?php

namespace App\Payments;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Payments\Concerns\ResolvesGatewayConnectedAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MercadoPagoGateway implements PaymentGatewayContract
{
    use ResolvesGatewayConnectedAccount;

    public function createCustomerPayment(Order $order, PaymentAttempt $attempt): array
    {
        $mode = AppSetting::getValue('mercadopago_mode', 'test');
        $connected = $this->connectedSellerAccount($order, 'mercadopago');

        $payload = [
            'items' => [[
                'title' => 'Order #' . $order->order_number,
                'quantity' => 1,
                'currency_id' => $attempt->currency,
                'unit_price' => round((float) $attempt->amount, 2),
            ]],
            'external_reference' => $attempt->id . ':' . $order->id,
            'back_urls' => [
                'success' => route('webhooks.order-payments', ['gateway' => 'mercadopago']),
                'failure' => route('webhooks.order-payments', ['gateway' => 'mercadopago']),
                'pending' => route('webhooks.order-payments', ['gateway' => 'mercadopago']),
            ],
            'auto_return' => 'approved',
            'notification_url' => route('webhooks.order-payments', ['gateway' => 'mercadopago']),
        ];

        // Mercado Pago Split Payments: when the seller has linked their own account, create
        // the preference on their profile (using their access token) with the platform's
        // commission taken via marketplace_fee, instead of collecting the full amount on
        // the platform's own account for later manual payout.
        $token = $this->accessToken();
        if ($connected) {
            $token = $connected->access_token;
            $fee = $this->platformCommissionFee($order);
            if ($fee > 0) {
                $payload['marketplace_fee'] = round($fee, 2);
            }
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->asJson()
            ->post('https://api.mercadopago.com/checkout/preferences', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to create Mercado Pago payment.');
        }

        $payload = $response->json();
        $checkoutUrl = $mode === 'live'
            ? ($payload['init_point'] ?? null)
            : ($payload['sandbox_init_point'] ?? $payload['init_point'] ?? null);

        return [
            'gateway_reference' => $payload['id'] ?? null,
            'payment_link_id' => $payload['id'] ?? null,
            'payment_link' => $checkoutUrl,
            'qr_reference' => $checkoutUrl,
            'payload' => $payload,
            'response' => [
                'preference_id' => $payload['id'] ?? null,
                'payment_url' => $checkoutUrl,
            ],
        ];
    }

    public function createPaymentLink(Order $order, PaymentAttempt $attempt): array
    {
        return $this->createCustomerPayment($order, $attempt);
    }

    public function verifyWebhook(Request $request): array
    {
        // Mercado Pago IPN notifications only carry a payment id/topic — always re-fetch
        // the payment from the API rather than trusting the notification body.
        // NOTE: payments created on a connected seller's profile (split payments) may not
        // be visible to the platform's own access token — verify this against Mercado
        // Pago's sandbox before relying on split payments in production; a fallback lookup
        // using the order's seller's connected token may be needed here.
        $paymentId = (string) ($request->input('data.id') ?? $request->query('id') ?? $request->query('data_id') ?? '');
        if ($paymentId === '') {
            throw new RuntimeException('Mercado Pago webhook is missing a payment id.');
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->get('https://api.mercadopago.com/v1/payments/' . $paymentId);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to verify Mercado Pago payment.');
        }

        $payment = $response->json();
        $status = (string) ($payment['status'] ?? 'unknown');
        $externalReference = (string) ($payment['external_reference'] ?? '');
        $attemptId = str_contains($externalReference, ':') ? explode(':', $externalReference)[0] : null;

        return [
            'event_id' => $paymentId,
            'event' => 'payment.' . $status,
            'gateway_reference' => $paymentId,
            'payment_link_id' => (string) ($payment['order']['id'] ?? $paymentId),
            'transaction_id' => $paymentId,
            'payment_attempt_id' => $attemptId,
            'status' => in_array($status, ['approved', 'authorized'], true) ? 'success' : (in_array($status, ['pending', 'in_process'], true) ? 'pending' : 'failed'),
            'amount' => isset($payment['transaction_amount']) ? (float) $payment['transaction_amount'] : null,
            'payload' => $payment,
        ];
    }

    public function closePaymentAttempt(PaymentAttempt $attempt): void
    {
    }

    private function accessToken(): string
    {
        $value = AppSetting::getValue('mercadopago_access_token');
        if (! $value) {
            throw new RuntimeException('Mercado Pago is not configured.');
        }

        return (string) $value;
    }
}
