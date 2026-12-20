<?php

namespace App\Modules\ServiceBooking\Finance;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\PaymentStatus;
use App\Modules\ServiceBooking\Finance\Gateways\GatewayException;
use App\Modules\ServiceBooking\Finance\Gateways\GatewayFactory;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServicePayment;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Paying for a booking online. The booking is confirmed (and provider search starts) only when a payment is VERIFIED,
 * either by the gateway's signed webhook or by the signed proof the app sends back. A payment that arrives after the
 * booking has already ended (or a second payment for the same booking) is sent straight back.
 */
class BookingPaymentService
{
    public function __construct(private GatewayFactory $gateways, private BookingService $bookings, private RefundService $refunds)
    {
    }

    /** Opens (or re-opens) a payment for a booking waiting to be paid. @throws RuleViolation */
    public function start(Booking $booking, User $user, ?string $gatewayName = null): ServicePayment
    {
        $gateway = $this->gateways->make($gatewayName);

        return DB::transaction(function () use ($booking, $user, $gateway) {
            $b = Booking::where('user_id', $user->id)->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertPayable($b);
            $amount = Money::toMinor($b->total);

            // tapping "Pay" twice must not open two payments
            $open = ServicePayment::where('booking_id', $b->id)->where('gateway', $gateway->name())->where('status', ServicePayment::PENDING)
                ->where('amount_minor', $amount)->where('expires_at', '>', now())->latest('id')->first();
            if ($open) {
                return $open;
            }

            $payment = ServicePayment::create([
                'booking_id' => $b->id, 'user_id' => $user->id, 'gateway' => $gateway->name(), 'amount_minor' => $amount, 'currency' => \App\Support\Currency::code(),
                'expires_at' => now()->addMinutes(max(1, MarketplaceSettings::int('service_hold_minutes'))),
            ]);
            try {
                $order = $gateway->createOrder($payment, $b);
            } catch (GatewayException $e) {
                Log::warning('Service payment order could not be created.', ['booking' => $b->id, 'error' => $e->getMessage()]);
                throw RuleViolation::coded('PAYMENT_UNAVAILABLE', 'We could not start the payment. Please try again in a moment.');
            }
            $payment->forceFill(['gateway_order_id' => $order['order_id'], 'client_payload' => $order['client']])->save();

            return $payment;
        });
    }

    /** The app reports back after the customer paid; the gateway's signature proves it. */
    public function verifyCheckout(Booking $booking, User $user, array $input): Booking
    {
        $orderId = (string) ($input['order_id'] ?? $input['razorpay_order_id'] ?? '');
        $payment = ServicePayment::where('booking_id', $booking->id)->where('user_id', $user->id)->where('gateway_order_id', $orderId)->first();
        if (! $payment) {
            throw RuleViolation::coded('PAYMENT_NOT_FOUND', 'We could not find that payment.');
        }
        try {
            $paymentId = $this->gateways->forPayment($payment->gateway)->verifyCheckout($payment, $input);
        } catch (GatewayException) {
            throw RuleViolation::coded('PAYMENT_NOT_VERIFIED', 'We could not confirm that payment. If money was taken it will be returned automatically.');
        }

        return $this->markPaid($payment, $paymentId, ['via' => 'app']);
    }

    /** @return array{processed: bool} */
    public function handleWebhook(string $gatewayName, Request $request): array
    {
        $event = $this->gateways->forPayment($gatewayName)->parseWebhook($request); // throws on a wrong signature

        switch ($event['type']) {
            case 'payment.paid':
                $payment = ServicePayment::where('gateway', $gatewayName)->where('gateway_order_id', $event['order_id'])->first();
                if (! $payment) {
                    return ['processed' => false];
                }
                if ($event['amount_minor'] !== null && (int) $event['amount_minor'] !== (int) $payment->amount_minor) {
                    throw new GatewayException('The amount paid does not match the amount asked for.');
                }
                $this->markPaid($payment, (string) $event['payment_id'], $event['payload'], $event['event_id']);

                return ['processed' => true];
            case 'payment.failed':
                ServicePayment::where('gateway', $gatewayName)->where('gateway_order_id', $event['order_id'])->where('status', ServicePayment::PENDING)
                    ->update(['status' => ServicePayment::FAILED, 'webhook_event_id' => $event['event_id']]);

                return ['processed' => true];
            case 'refund.processed':
            case 'refund.failed':
                return ['processed' => $this->refunds->onGatewayResult((string) $event['refund_id'], $event['type'] === 'refund.processed')];
            default:
                return ['processed' => false];
        }
    }

    public function markPaid(ServicePayment $payment, string $gatewayPaymentId, array $payload = [], ?string $eventId = null): Booking
    {
        $after = null;
        $booking = DB::transaction(function () use ($payment, $gatewayPaymentId, $payload, $eventId, &$after) {
            $p = ServicePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $b = Booking::whereKey($p->booking_id)->lockForUpdate()->firstOrFail();
            if ($p->status === ServicePayment::PAID) {
                return $b; // a retried webhook or a second report from the app
            }

            $p->forceFill(['status' => ServicePayment::PAID, 'gateway_payment_id' => $gatewayPaymentId ?: null, 'paid_at' => now(), 'webhook_event_id' => $eventId, 'gateway_payload' => $payload])->save();
            Ledger::credit("payment-{$p->id}", Ledger::ESCROW, (int) $p->amount_minor, 'payment', $b->id, null, "Paid via {$p->gateway}", 'payment', $p->id);

            $firstPayment = ! $b->payment_status->isPaid();
            if ($firstPayment) {
                $b->forceFill(['payment_status' => PaymentStatus::Captured])->save();
            }
            Outbox::emit('PaymentCaptured', 'service_booking', $b->id, ['payment_id' => $p->id, 'amount' => Money::fromMinor((int) $p->amount_minor)]);

            if ($firstPayment && $b->status === BookingStatus::PendingConfirmation) {
                $this->bookings->confirm($b, 'system', null, 'Payment received');
            } else {
                // the booking already ended (cancelled, lapsed), or it was already paid: the money goes straight back
                $reason = $firstPayment ? 'Payment arrived after the booking had ended' : 'Duplicate payment';
                $after = fn () => $this->refunds->request($b->refresh(), (int) $p->amount_minor, $reason, 'system', null, "late-{$p->id}");
            }

            return $b->refresh();
        });

        if ($after) {
            $after(); // outside the transaction: it talks to the gateway
        }

        return $booking;
    }

    /** Payments nobody completed in time are closed (a late success is still handled by markPaid). */
    public function expireStale(): int
    {
        return ServicePayment::where('status', ServicePayment::PENDING)->where('expires_at', '<', now())->update(['status' => ServicePayment::EXPIRED]);
    }

    private function assertPayable(Booking $b): void
    {
        if ($b->payment_method !== 'online') {
            throw RuleViolation::coded('INVALID_STATE', 'This booking is pay-after-service. Nothing to pay now.');
        }
        if ($b->status !== BookingStatus::PendingConfirmation || $b->payment_status->isPaid()) {
            throw RuleViolation::coded('INVALID_STATE', $b->payment_status->isPaid() ? 'This booking is already paid.' : 'This booking can no longer be paid for.');
        }
        if (Money::toMinor($b->total) <= 0) {
            throw RuleViolation::coded('INVALID_STATE', 'There is nothing to pay for this booking.');
        }
    }
}
