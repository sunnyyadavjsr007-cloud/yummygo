<?php

namespace App\Modules\ServiceBooking\Finance\Gateways;

use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServicePayment;
use Illuminate\Http\Request;

/** What the marketplace needs from a payment gateway. Amounts are whole paise. */
interface PaymentGateway
{
    public function name(): string;

    /**
     * Opens a payment with the gateway.
     * @return array{order_id: string, client: array<string, mixed>} what the app needs to show the payment sheet (never secrets)
     */
    public function createOrder(ServicePayment $payment, Booking $booking): array;

    /**
     * Checks the proof of payment the app sends back after the customer paid.
     * @param array<string, mixed> $input
     * @return string the gateway's payment id
     * @throws GatewayException when the proof is missing or does not match
     */
    public function verifyCheckout(ServicePayment $payment, array $input): string;

    /**
     * Reads a webhook, checking its signature first.
     * @return array{event_id: ?string, type: string, order_id: ?string, payment_id: ?string, amount_minor: ?int, refund_id: ?string, payload: array<string, mixed>}
     *         type is one of payment.paid, payment.failed, refund.processed, refund.failed or ignored
     * @throws GatewayException when the signature is wrong
     */
    public function parseWebhook(Request $request): array;

    /**
     * Sends money back. @return array{refund_id: string, processed: bool} processed=false means the gateway will confirm later
     * @throws GatewayException
     */
    public function refund(ServicePayment $payment, int $amountMinor, string $idempotencyKey, string $reason): array;
}
