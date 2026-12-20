<?php

namespace App\Modules\ServiceBooking\Enums;

/** How a service is priced and booked (blueprint section 4). */
enum BookingType: string
{
    case Fixed = 'fixed';
    case Hourly = 'hourly';
    /** Inspection visit first, then the provider submits a quotation the customer must approve. */
    case Quotation = 'quotation';
    case Package = 'package';

    public function needsQuotation(): bool
    {
        return $this === self::Quotation;
    }
}
