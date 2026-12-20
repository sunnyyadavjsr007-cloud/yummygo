<?php

namespace App\Modules\ServiceBooking\Enums;

use App\Modules\ServiceBooking\Enums\Concerns\HasTransitions;

/**
 * Provider verification/account state. Approval of the provider is separate from approval of each service listing.
 * Only APPROVED providers can receive offers or assignments.
 */
enum ProviderStatus: string
{
    use HasTransitions;

    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Inactive = 'inactive';

    public static function transitions(): array
    {
        return [
            'draft' => [self::Submitted],
            'submitted' => [self::UnderReview, self::Rejected],
            'under_review' => [self::Approved, self::Rejected],
            'approved' => [self::Suspended, self::Inactive],
            'rejected' => [self::Submitted],
            'suspended' => [self::Approved, self::Inactive],
            'inactive' => [self::Approved],
        ];
    }

    public function canReceiveWork(): bool
    {
        return $this === self::Approved;
    }
}
