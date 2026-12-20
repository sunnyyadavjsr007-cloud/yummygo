<?php

namespace App\Payments;

use Exception;

class PaymentGatewayException extends Exception
{
    public function __construct(
        string $message,
        public readonly ?string $gatewayCode = null,
        public readonly array $context = [],
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
