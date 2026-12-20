<?php

namespace App\Modules\ServiceBooking\Console;

use App\Modules\ServiceBooking\Services\BookingCompletionService;

/** service:tick task: confirm finished work that the customer has not answered within the configured time. */
class CompletionTick
{
    public function handle(): void
    {
        app(BookingCompletionService::class)->autoConfirmDue();
    }
}
