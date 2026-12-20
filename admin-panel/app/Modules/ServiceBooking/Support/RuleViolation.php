<?php

namespace App\Modules\ServiceBooking\Support;

use RuntimeException;

/**
 * A business rule refused an action. Carries user-readable reasons and a machine-readable code; controllers turn it
 * into a 4xx JSON error / flash message. Codes used by the API: RULE_VIOLATION (default), SLOT_UNAVAILABLE,
 * PRICE_CHANGED, IDEMPOTENCY_KEY_REUSED, REQUEST_IN_PROGRESS, NOT_SERVICEABLE, PAYMENT_METHOD_NOT_ALLOWED, …
 */
class RuleViolation extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors, public readonly string $errorCode = 'RULE_VIOLATION')
    {
        parent::__construct(implode(' ', $errors));
    }

    public static function of(string ...$errors): self
    {
        return new self(array_values($errors));
    }

    public static function coded(string $code, string ...$errors): self
    {
        return new self(array_values($errors), $code);
    }

    /** The HTTP status an API should answer with for this code. */
    public function httpStatus(): int
    {
        return match ($this->errorCode) {
            'SLOT_UNAVAILABLE', 'PRICE_CHANGED', 'IDEMPOTENCY_KEY_REUSED', 'REQUEST_IN_PROGRESS', 'INVALID_STATE', 'OFFER_NO_LONGER_AVAILABLE' => 409,
            'NOT_YOUR_JOB' => 403,
            'TOO_EARLY' => 409,
            'ARRIVAL_CODE_LOCKED' => 429,
            default => 422,
        };
    }
}
