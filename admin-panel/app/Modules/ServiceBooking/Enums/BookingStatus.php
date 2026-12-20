<?php

namespace App\Modules\ServiceBooking\Enums;

use App\Modules\ServiceBooking\Enums\Concerns\HasTransitions;

/**
 * Booking lifecycle (blueprint section 9). Kept separate from payment, quotation, dispatch and refund states.
 * A completed booking never silently reopens: the only way back is the explicit `disputed` path.
 */
enum BookingStatus: string
{
    use HasTransitions;

    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case ProviderAssigned = 'provider_assigned';
    case Accepted = 'accepted';
    case OnTheWay = 'on_the_way';
    case Arrived = 'arrived';
    case InProgress = 'in_progress';
    case AwaitingCustomerConfirmation = 'awaiting_customer_confirmation';
    case Completed = 'completed';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Failed = 'failed';
    case NoShow = 'no_show';
    case Disputed = 'disputed';

    public static function transitions(): array
    {
        return [
            'pending_confirmation' => [self::Confirmed, self::Cancelled, self::Expired, self::Failed],
            'confirmed' => [self::ProviderAssigned, self::Cancelled, self::Expired, self::Rejected],
            // provider declined or timed out: back to dispatch (confirmed) so the next round can start
            'provider_assigned' => [self::Accepted, self::Confirmed, self::Cancelled, self::Rejected],
            'accepted' => [self::OnTheWay, self::Confirmed, self::Cancelled, self::NoShow],
            'on_the_way' => [self::Arrived, self::Cancelled, self::NoShow],
            // work may only start from "arrived" (after the arrival OTP is verified)
            'arrived' => [self::InProgress, self::Cancelled, self::NoShow],
            'in_progress' => [self::AwaitingCustomerConfirmation, self::Disputed, self::Cancelled],
            'awaiting_customer_confirmation' => [self::Completed, self::Disputed],
            'completed' => [self::Closed, self::Disputed],
            'disputed' => [self::Completed, self::Closed, self::Cancelled],
            'no_show' => [self::Disputed, self::Closed],
            'cancelled' => [],
            'rejected' => [],
            'expired' => [],
            'failed' => [],
            'closed' => [],
        ];
    }

    /** States in which a technician/provider may still be working or travelling (used by availability checks). */
    public function isActiveJob(): bool
    {
        return in_array($this, [self::ProviderAssigned, self::Accepted, self::OnTheWay, self::Arrived, self::InProgress], true);
    }

    /** States that still hold the customer's reserved time slot. */
    public function holdsSlot(): bool
    {
        return in_array($this, [
            self::PendingConfirmation, self::Confirmed, self::ProviderAssigned, self::Accepted,
            self::OnTheWay, self::Arrived, self::InProgress, self::AwaitingCustomerConfirmation,
        ], true);
    }
}
