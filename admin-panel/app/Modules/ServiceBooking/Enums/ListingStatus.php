<?php

namespace App\Modules\ServiceBooking\Enums;

use App\Modules\ServiceBooking\Enums\Concerns\HasTransitions;

/**
 * Approval of ONE provider's offer of ONE service (price included). Separate from the provider's own approval:
 * a provider can be approved while a particular listing is still pending, rejected or suspended.
 * Changing the price of an approved listing sends it back to pending.
 */
enum ListingStatus: string
{
    use HasTransitions;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public static function transitions(): array
    {
        return [
            'pending' => [self::Approved, self::Rejected],
            'approved' => [self::Pending, self::Suspended],
            'rejected' => [self::Pending],
            'suspended' => [self::Approved, self::Pending],
        ];
    }
}
