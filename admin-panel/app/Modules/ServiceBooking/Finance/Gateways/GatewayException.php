<?php

namespace App\Modules\ServiceBooking\Finance\Gateways;

use RuntimeException;

/** A gateway refused, could not be reached, or sent something that does not verify. The message is safe to log, not to show. */
class GatewayException extends RuntimeException
{
}
