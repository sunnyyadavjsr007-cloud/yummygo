<?php

namespace App\Modules\ServiceBooking\Support;

use RuntimeException;

/** Thrown when code tries to move a booking/payment/quotation/refund/offer/provider to a state it may not reach. */
class InvalidTransition extends RuntimeException
{
    public function __construct(public readonly string $machine, public readonly string $from, public readonly string $to)
    {
        parent::__construct(sprintf('%s: cannot move from "%s" to "%s".', class_basename($machine), $from, $to));
    }
}
