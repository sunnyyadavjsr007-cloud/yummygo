<?php

namespace App\Modules\ServiceBooking\Enums;

use App\Modules\ServiceBooking\Enums\Concerns\HasTransitions;

/** Quotation lifecycle. An accepted quotation is never overwritten: a change is a new revision. */
enum QuotationStatus: string
{
    use HasTransitions;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case CustomerAccepted = 'customer_accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Revised = 'revised';
    case Withdrawn = 'withdrawn';

    public static function transitions(): array
    {
        return [
            'draft' => [self::Submitted, self::Withdrawn],
            'submitted' => [self::CustomerAccepted, self::Rejected, self::Expired, self::Revised, self::Withdrawn],
            'customer_accepted' => [],
            'rejected' => [],
            'expired' => [],
            'revised' => [],
            'withdrawn' => [],
        ];
    }

    /** Only an accepted quotation authorises extra work. */
    public function authorisesWork(): bool
    {
        return $this === self::CustomerAccepted;
    }
}
