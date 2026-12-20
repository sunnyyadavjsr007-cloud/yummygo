<?php

namespace App\Modules\ServiceBooking\Enums;

use App\Modules\ServiceBooking\Enums\Concerns\HasTransitions;

/** Refund lifecycle. Tracked independently: cancelling a booking and refunding money are different events. */
enum RefundStatus: string
{
    use HasTransitions;

    case Pending = 'pending';
    case Approved = 'approved';
    case Processing = 'processing';
    case Processed = 'processed';
    case Failed = 'failed';
    case Rejected = 'rejected';

    public static function transitions(): array
    {
        return [
            'pending' => [self::Approved, self::Rejected],
            'approved' => [self::Processing],
            'processing' => [self::Processed, self::Failed],
            'failed' => [self::Processing],
            'processed' => [],
            'rejected' => [],
        ];
    }
}
