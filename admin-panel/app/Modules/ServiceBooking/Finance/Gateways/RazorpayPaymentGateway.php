<?php

namespace App\Modules\ServiceBooking\Finance\Gateways;

use App\Models\AppSetting;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServicePayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Razorpay for service bookings. It uses the same keys the rest of the platform already stores (Settings > Payment
 * gateways), but its own payment and refund records, so food orders and service bookings never mix.
 */
class RazorpayPaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'razorpay';
    }

    public function createOrder(ServicePayment $payment, Booking $booking): array
    {
        $response = Http::withBasicAuth($this->key(), $this->secret())->acceptJson()->asJson()->timeout(20)
            ->post('https://api.razorpay.com/v1/orders', [
                'amount' => $payment->amount_minor,
                'currency' => $payment->currency,
                'receipt' => 'svc_' . $booking->booking_number . '_' . $payment->id,
                'payment_capture' => 1,
                'notes' => ['booking' => (string) $booking->booking_number, 'payment' => (string) $payment->uuid],
            ]);
        if (! $response->successful() || empty($response->json('id'))) {
            throw new GatewayException('Razorpay did not create the order (HTTP ' . $response->status() . ').');
        }

        $orderId = (string) $response->json('id');

        return ['order_id' => $orderId, 'client' => [
            'gateway' => 'razorpay', 'key' => $this->key(), 'order_id' => $orderId,
            'amount_minor' => (int) $payment->amount_minor, 'currency' => $payment->currency,
        ]];
    }

    public function verifyCheckout(ServicePayment $payment, array $input): string
    {
        $paymentId = (string) ($input['razorpay_payment_id'] ?? $input['payment_id'] ?? '');
        $signature = (string) ($input['razorpay_signature'] ?? $input['signature'] ?? '');
        $expected = hash_hmac('sha256', $payment->gateway_order_id . '|' . $paymentId, $this->secret());
        if ($paymentId === '' || $signature === '' || ! hash_equals($expected, $signature)) {
            throw new GatewayException('The payment proof does not match.');
        }

        return $paymentId;
    }

    public function parseWebhook(Request $request): array
    {
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $expected = hash_hmac('sha256', $request->getContent(), $this->webhookSecret());
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new GatewayException('Invalid webhook signature.');
        }

        $body = $request->json()->all();
        $event = (string) ($body['event'] ?? '');
        $payment = $body['payload']['payment']['entity'] ?? [];
        $refund = $body['payload']['refund']['entity'] ?? [];
        $type = match ($event) {
            'payment.captured', 'order.paid' => 'payment.paid',
            'payment.failed' => 'payment.failed',
            'refund.processed' => 'refund.processed',
            'refund.failed' => 'refund.failed',
            default => 'ignored',
        };

        return [
            'event_id' => $request->header('X-Razorpay-Event-Id') ?: ($body['id'] ?? null),
            'type' => $type,
            'order_id' => $payment['order_id'] ?? null,
            'payment_id' => $refund['payment_id'] ?? $payment['id'] ?? null,
            'amount_minor' => isset($refund['amount']) ? (int) $refund['amount'] : (isset($payment['amount']) ? (int) $payment['amount'] : null),
            'refund_id' => $refund['id'] ?? null,
            'payload' => $body,
        ];
    }

    public function refund(ServicePayment $payment, int $amountMinor, string $idempotencyKey, string $reason): array
    {
        $response = Http::withBasicAuth($this->key(), $this->secret())->acceptJson()->asJson()->timeout(20)
            ->withHeaders(['X-Refund-Idempotency' => $idempotencyKey])
            ->post("https://api.razorpay.com/v1/payments/{$payment->gateway_payment_id}/refund", [
                'amount' => $amountMinor, 'speed' => 'normal', 'receipt' => $idempotencyKey,
                'notes' => ['reason' => mb_substr($reason, 0, 200)],
            ]);
        if (! $response->successful() || empty($response->json('id'))) {
            throw new GatewayException('Razorpay refused the refund (HTTP ' . $response->status() . ').');
        }

        return ['refund_id' => (string) $response->json('id'), 'processed' => $response->json('status') === 'processed'];
    }

    private function key(): string
    {
        $key = AppSetting::getValue('razorpay_key', config('services.razorpay.key'));
        if (! $key || ! $this->secret()) {
            throw new GatewayException('Razorpay is not configured.');
        }

        return (string) $key;
    }

    private function secret(): string
    {
        return (string) AppSetting::getValue('razorpay_secret', config('services.razorpay.secret'));
    }

    private function webhookSecret(): string
    {
        $secret = AppSetting::getValue('razorpay_webhook_secret', config('services.razorpay.webhook_secret'));
        if (! $secret) {
            throw new GatewayException('Razorpay webhook secret is not configured.');
        }

        return (string) $secret;
    }
}
