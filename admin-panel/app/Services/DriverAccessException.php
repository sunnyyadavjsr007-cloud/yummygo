<?php

namespace App\Services;

use RuntimeException;

/** A refusal the driver or admin can act on, with a code the app can switch on. */
class DriverAccessException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'REFUSED', public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
