<?php

namespace App\Payments;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Payments\Concerns\ResolvesGatewayConnectedAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MollieGateway implements PaymentGatewayContract
{
    use ResolvesGatewayConnectedAccount;

    public function createCustomerPayment(Order $order, PaymentAttempt $attempt): array
    {
        $connected = $this->connectedSellerAccount($order, 'mollie');

        $payload = [
            'amount' => [
                'currency' => $attempt->currency,
                'value' => number_format((float) $attempt->amount, 2, '.', ''),
            ],
            'description' => 'Order #' . $order->order_number,
            'redirectUrl' => route('webhooks.order-payments', ['gateway' => 'mollie']) . '?attempt=' . $attempt->id,
            'webhookUrl' => route('webhooks.order-payments', ['gateway' => 'mollie']),
            'metadata' => [
                'order_id' => (string) $order->id,
                'order_number' => (string) $order->order_number,
                'payment_attempt_id' => (string) $attempt->id,
            ],
        ];

        // Mollie Connect: when the seller has linked their own Mollie account, create the
        // payment on their profile directly (using their access token) and take the
        // platform's commission as an application fee, instead of collecting the full
        // amount on the platform's own account for later manual payout.
        $token = $this->apiKey();
        if ($connected) {
            $token = $connected->access_token;
            $fee = $this->platformCommissionFee($order);
            if ($fee > 0) {
                $payload['applicationFee'] = [
                    'amount' => [
                        'currency' => $attempt->currency,
                        'value' => number_format($fee, 2, '.', ''),
                    ],
                    'description' => 'Platform commission for order #' . $order->order_number,
                ];
            }
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->asJson()
            ->post('https://api.mollie.com/v2/payments', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to create Mollie payment.');
        }

        $payload = $response->json();
        $checkoutUrl = data_get($payload, '_links.checkout.href');

        return [
            'gateway_reference' => $payload['id'] ?? null,
            'payment_link_id' => $payload['id'] ?? null,
            'payment_link' => $checkoutUrl,
            'qr_reference' => $checkoutUrl,
            'payload' => $payload,
            'response' => [
                'payment_id' => $payload['id'] ?? null,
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
        // Mollie webhooks only ever carry the payment id — always re-fetch the payment
        // from Mollie's API rather than trusting anything in the webhook body itself.
        $paymentId = (string) $request->input('id');
        if ($paymentId === '') {
            throw new RuntimeException('Mollie webhook is missing a payment id.');
        }

        $response = Http::withToken($this->apiKey())
            ->acceptJson()
            ->get('https://api.mollie.com/v2/payments/' . $paymentId);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to verify Mollie payment.');
        }

        $payment = $response->json();
        $status = (string) ($payment['status'] ?? 'unknown');

        return [
            'event_id' => $paymentId,
            'event' => 'payment.' . $status,
            'gateway_reference' => $paymentId,
            'payment_link_id' => $paymentId,
            'transaction_id' => $paymentId,
            'payment_attempt_id' => data_get($payment, 'metadata.payment_attempt_id'),
            'status' => $status === 'paid' ? 'success' : (in_array($status, ['open', 'pending', 'authorized'], true) ? 'pending' : 'failed'),
            'amount' => isset($payment['amount']['value']) ? (float) $payment['amount']['value'] : null,
            'payload' => $payment,
        ];
    }

    public function closePaymentAttempt(PaymentAttempt $attempt): void
    {
    }

    private function apiKey(): string
    {
        $value = AppSetting::getValue('mollie_key');
        if (! $value) {
            throw new RuntimeException('Mollie is not configured.');
        }

        return (string) $value;
    }
}
