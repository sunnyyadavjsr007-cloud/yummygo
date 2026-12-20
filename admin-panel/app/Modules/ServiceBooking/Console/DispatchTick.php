<?php

namespace App\Modules\ServiceBooking\Console;

use App\Modules\ServiceBooking\Services\DispatchService;

/** service:tick task: expire unanswered offers, move their bookings to the next round, lapse unpaid holds. */
class DispatchTick
{
    public function handle(): void
    {
        app(DispatchService::class)->tick();
    }
}
