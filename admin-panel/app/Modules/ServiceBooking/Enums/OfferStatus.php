<?php

namespace App\Modules\ServiceBooking\Enums;

use App\Modules\ServiceBooking\Enums\Concerns\HasTransitions;

/** A dispatch offer sent to one provider in one round. Offers are separate from confirmed bookings. */
enum OfferStatus: string
{
    use HasTransitions;

    case Offered = 'offered';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public static function transitions(): array
    {
        return [
            'offered' => [self::Accepted, self::Rejected, self::Expired, self::Cancelled],
            'accepted' => [],
            'rejected' => [],
            'expired' => [],
            'cancelled' => [],
        ];
    }
}
