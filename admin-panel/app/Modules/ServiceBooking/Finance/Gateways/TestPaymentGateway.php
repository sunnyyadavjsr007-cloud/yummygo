<?php

namespace App\Modules\ServiceBooking\Finance\Gateways;

use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServicePayment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * A pretend gateway for development and automated tests: it moves no money and "proves" a payment with a shared test
 * secret. It refuses to run in production (see GatewayFactory), so it can never be used to mark a real booking as paid.
 */
class TestPaymentGateway implements PaymentGateway
{
    public const SECRET = 'test-gateway-secret';

    public static function sign(string $data): string
    {
        return hash_hmac('sha256', $data, self::SECRET);
    }

    public function name(): string
    {
        return 'test';
    }

    public function createOrder(ServicePayment $payment, Booking $booking): array
    {
        $orderId = 'test_order_' . Str::lower(Str::random(14));

        return ['order_id' => $orderId, 'client' => ['gateway' => 'test', 'order_id' => $orderId, 'amount_minor' => (int) $payment->amount_minor, 'currency' => $payment->currency]];
    }

    public function verifyCheckout(ServicePayment $payment, array $input): string
    {
        $paymentId = (string) ($input['payment_id'] ?? '');
        $signature = (string) ($input['signature'] ?? '');
        if ($paymentId === '' || ! hash_equals(self::sign($payment->gateway_order_id . '|' . $paymentId), $signature)) {
            throw new GatewayException('The payment proof does not match.');
        }

        return $paymentId;
    }

    public function parseWebhook(Request $request): array
    {
        if (! hash_equals(self::sign($request->getContent()), (string) $request->header('X-Test-Signature', ''))) {
            throw new GatewayException('Invalid webhook signature.');
        }
        $b = $request->json()->all();

        return [
            'event_id' => $b['event_id'] ?? null, 'type' => $b['type'] ?? 'ignored', 'order_id' => $b['order_id'] ?? null,
            'payment_id' => $b['payment_id'] ?? null, 'amount_minor' => isset($b['amount_minor']) ? (int) $b['amount_minor'] : null,
            'refund_id' => $b['refund_id'] ?? null, 'payload' => $b,
        ];
    }

    public function refund(ServicePayment $payment, int $amountMinor, string $idempotencyKey, string $reason): array
    {
        return ['refund_id' => 'test_refund_' . substr(sha1($idempotencyKey), 0, 14), 'processed' => true];
    }
}
