<?php

namespace App\Modules\ServiceBooking\Services;

use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingStatusLog;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;

/**
 * The only way a booking's status changes. Every move goes through BookingStatus' transition table, is written to the
 * booking timeline (who, when, why) and emits an outbox event. Callers run it inside their own transaction.
 */
class BookingStateService
{
    public function transition(Booking $booking, BookingStatus $to, string $actorType = 'system', ?int $actorId = null, ?string $reason = null): Booking
    {
        $from = $booking->status;
        if (! $from->canTransitionTo($to)) {
            throw RuleViolation::coded('INVALID_STATE', "A booking that is \"{$from->value}\" cannot be moved to \"{$to->value}\".");
        }

        $booking->forceFill(['status' => $to]);
        if ($to === BookingStatus::Confirmed && ! $booking->confirmed_at) {
            $booking->confirmed_at = now();
        }
        if (in_array($to, [BookingStatus::Cancelled, BookingStatus::Closed, BookingStatus::Expired, BookingStatus::Failed, BookingStatus::Rejected], true)) {
            $booking->closed_at = now();
        }
        $booking->save();

        if (in_array($to, [BookingStatus::Cancelled, BookingStatus::Expired, BookingStatus::Failed, BookingStatus::Rejected], true)) {
            app(ServiceCouponService::class)->release($booking);
        }
        $this->log($booking, $from->value, $to->value, $actorType, $actorId, $reason);
        Outbox::emit('BookingStatusChanged', 'service_booking', $booking->id, ['from' => $from->value, 'to' => $to->value, 'actor' => $actorType]);

        return $booking;
    }

    /** A timeline entry that is not a status change (for example a reschedule or a reassignment). */
    public function note(Booking $booking, string $message, string $actorType = 'system', ?int $actorId = null): void
    {
        $this->log($booking, $booking->status->value, $booking->status->value, $actorType, $actorId, $message);
    }

    private function log(Booking $booking, ?string $from, string $to, string $actorType, ?int $actorId, ?string $reason): void
    {
        BookingStatusLog::create([
            'booking_id' => $booking->id, 'from_status' => $from, 'to_status' => $to,
            'changed_by' => $actorId, 'actor_type' => $actorType, 'reason' => $reason ? mb_substr($reason, 0, 500) : null,
        ]);
    }
}
