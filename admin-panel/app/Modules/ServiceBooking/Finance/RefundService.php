<?php

namespace App\Modules\ServiceBooking\Finance;

use App\Modules\ServiceBooking\Enums\PaymentStatus;
use App\Modules\ServiceBooking\Enums\RefundStatus;
use App\Modules\ServiceBooking\Finance\Gateways\GatewayFactory;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingCancellation;
use App\Modules\ServiceBooking\Models\ServicePayment;
use App\Modules\ServiceBooking\Models\ServiceRefund;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Money going back to customers. Cancelling a booking only RECORDS what is owed; this turns it into a refund, sends it
 * to the gateway, and keeps the books right. Refunds can never add up to more than was paid, each automatic cause
 * creates one refund only, and a failed refund is retried (then left for an admin).
 */
class RefundService
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private GatewayFactory $gateways, private SettlementService $settlement)
    {
    }

    /**
     * Asks for a refund of up to $amountMinor (never more than what is still refundable). Returns null when nothing is
     * refundable, for example a pay-after-service booking.
     */
    public function request(Booking $booking, int $amountMinor, string $reason, string $by = 'system', ?int $byId = null, ?string $dedupeKey = null): ?ServiceRefund
    {
        $refund = DB::transaction(function () use ($booking, $amountMinor, $reason, $by, $byId, $dedupeKey) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($dedupeKey && ($existing = ServiceRefund::where('dedupe_key', $dedupeKey)->first())) {
                return $existing; // this cause was already handled
            }

            // refund against the payment with the most money still refundable
            $best = null;
            $bestLeft = 0;
            foreach (ServicePayment::where('booking_id', $b->id)->where('status', ServicePayment::PAID)->get() as $p) {
                $left = (int) $p->amount_minor - (int) ServiceRefund::where('payment_id', $p->id)->whereNotIn('status', [RefundStatus::Rejected->value])->sum('amount_minor');
                if ($left > $bestLeft) {
                    [$best, $bestLeft] = [$p, $left];
                }
            }
            $amount = min($amountMinor, $bestLeft);
            if (! $best || $amount <= 0) {
                return null;
            }

            $r = new ServiceRefund(['booking_id' => $b->id, 'payment_id' => $best->id, 'amount_minor' => $amount, 'reason' => mb_substr($reason, 0, 255), 'initiated_by' => $by, 'initiated_by_id' => $byId, 'dedupe_key' => $dedupeKey]);
            $r->forceFill(['status' => RefundStatus::Approved]); // system and admin refunds are decided already
            $r->save();
            Outbox::emit('RefundRequested', 'service_booking', $b->id, ['refund_id' => $r->id, 'amount' => Money::fromMinor($amount)]);

            return $r;
        });

        if ($refund && $refund->status === RefundStatus::Approved) {
            $this->process($refund); // outside the transaction: it talks to the gateway
        }

        return $refund;
    }

    public function process(ServiceRefund $refund): ServiceRefund
    {
        $r = DB::transaction(function () use ($refund) {
            $locked = ServiceRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [RefundStatus::Approved, RefundStatus::Failed], true)) {
                return null;
            }
            $locked->forceFill(['status' => RefundStatus::Processing, 'attempts' => $locked->attempts + 1, 'failure_reason' => null])->save();

            return $locked;
        });
        if (! $r) {
            return $refund->refresh();
        }

        $payment = ServicePayment::findOrFail($r->payment_id);
        try {
            $result = $this->gateways->forPayment($payment->gateway)->refund($payment, (int) $r->amount_minor, "refund-{$r->id}", (string) $r->reason);
        } catch (Throwable $e) {
            Log::warning('Service refund failed.', ['refund' => $r->id, 'error' => $e->getMessage()]);
            $r->forceFill(['status' => RefundStatus::Failed, 'failure_reason' => mb_substr($e->getMessage(), 0, 250)])->save();

            return $r;
        }

        $r->forceFill(['gateway_refund_id' => $result['refund_id']])->save();
        if ($result['processed']) {
            $this->markProcessed($r);
        }

        return $r->refresh();
    }

    /** The gateway tells us (by webhook) how a refund ended. @return bool whether it was ours */
    public function onGatewayResult(string $gatewayRefundId, bool $ok): bool
    {
        $r = ServiceRefund::where('gateway_refund_id', $gatewayRefundId)->first();
        if (! $r) {
            return false;
        }
        if ($ok) {
            $this->markProcessed($r);
        } elseif ($r->status === RefundStatus::Processing) {
            $r->forceFill(['status' => RefundStatus::Failed, 'failure_reason' => 'The gateway could not complete the refund.'])->save();
        }

        return true;
    }

    /** Retries refunds that were approved but never sent, or failed (up to a limit). @return int how many were tried */
    public function processDue(): int
    {
        $n = 0;
        $due = ServiceRefund::whereIn('status', [RefundStatus::Approved->value, RefundStatus::Failed->value])->where('attempts', '<', self::MAX_ATTEMPTS)
            ->where('updated_at', '<', now()->subMinutes(5))->orderBy('id')->limit(50)->get();
        foreach ($due as $r) {
            $this->process($r);
            $n++;
        }

        return $n;
    }

    /** Called when a booking is cancelled: refunds what the cancellation row says is owed back, and books the fee. */
    public function onBookingCancelled(Booking $booking, BookingCancellation $cancellation, ?int $providerId, bool $providerHadAccepted): void
    {
        $refundMinor = Money::toMinor($cancellation->refund_amount);
        if ($refundMinor > 0) {
            $this->request($booking, $refundMinor, 'Booking cancelled', 'system', null, "cancel-{$booking->id}");
        }
        $feeMinor = Money::toMinor($cancellation->cancellation_fee);
        if ($feeMinor > 0 && $booking->payment_status->isPaid()) {
            $this->settlement->onCancellationFee($booking, $feeMinor, $providerId, $providerHadAccepted);
        }
    }

    private function markProcessed(ServiceRefund $refund): void
    {
        DB::transaction(function () use ($refund) {
            $r = ServiceRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($r->status === RefundStatus::Processed) {
                return;
            }
            $b = Booking::whereKey($r->booking_id)->lockForUpdate()->firstOrFail();
            $r->forceFill(['status' => RefundStatus::Processed, 'processed_at' => now(), 'failure_reason' => null])->save();
            Ledger::debit("refund-{$r->id}", Ledger::ESCROW, (int) $r->amount_minor, 'refund', $b->id, null, $r->reason, 'refund', $r->id);

            $paid = (int) ServicePayment::where('booking_id', $b->id)->where('status', ServicePayment::PAID)->sum('amount_minor');
            $back = (int) ServiceRefund::where('booking_id', $b->id)->where('status', RefundStatus::Processed->value)->sum('amount_minor');
            $b->forceFill(['payment_status' => $back >= $paid ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded])->save();

            $this->settlement->onRefund($b, $r);
            Outbox::emit('RefundProcessed', 'service_booking', $b->id, ['refund_id' => $r->id, 'amount' => Money::fromMinor((int) $r->amount_minor)]);
        });
    }
}
