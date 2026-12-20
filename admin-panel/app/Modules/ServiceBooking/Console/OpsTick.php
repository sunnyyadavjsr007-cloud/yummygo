<?php

namespace App\Modules\ServiceBooking\Console;

use App\Modules\ServiceBooking\Services\OpsSweeper;
use App\Modules\ServiceBooking\Services\TrackingService;

/** service:tick task: flag bookings that have quietly got stuck, remind providers, and delete old location points. */
class OpsTick
{
    public function handle(): void
    {
        foreach ([fn () => app(OpsSweeper::class)->run(), fn () => app(TrackingService::class)->purge()] as $step) {
            try {
                $step();
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
