<?php

namespace App\Modules\ServiceBooking\Enums\Concerns;

use App\Modules\ServiceBooking\Support\InvalidTransition;

/**
 * Shared behaviour of the marketplace state machines (booking, payment, quotation, refund, offer, provider).
 * Every enum lists, per state, the states it may move to. Anything else is refused: no arbitrary status updates.
 */
trait HasTransitions
{
    /** @return array<string, list<self>> value => allowed next states */
    abstract public static function transitions(): array;

    /** @return list<self> */
    public function allowedNext(): array
    {
        return static::transitions()[$this->value] ?? [];
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedNext() === [];
    }

    /** @throws InvalidTransition */
    public function assertCanTransitionTo(self $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw new InvalidTransition(static::class, $this->value, $next->value);
        }
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
