<?php

namespace App\Modules\ServiceBooking\Enums;

use App\Modules\ServiceBooking\Enums\Concerns\HasTransitions;

/** Payment state of a booking. Separate from the booking state: a cancelled booking can still be captured, etc. */
enum PaymentStatus: string
{
    use HasTransitions;

    case Pending = 'pending';
    case Authorized = 'authorized';
    case Captured = 'captured';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    public static function transitions(): array
    {
        return [
            'pending' => [self::Authorized, self::Captured, self::Failed, self::Cancelled],
            'authorized' => [self::Captured, self::Cancelled, self::Failed],
            'captured' => [self::PartiallyRefunded, self::Refunded],
            'partially_refunded' => [self::PartiallyRefunded, self::Refunded],
            'failed' => [self::Pending],
            'cancelled' => [],
            'refunded' => [],
        ];
    }

    public function isPaid(): bool
    {
        return in_array($this, [self::Captured, self::PartiallyRefunded], true);
    }
}
