<?php

namespace App\Modules\ServiceBooking\Console;

use App\Modules\ServiceBooking\Notifications\OutboxProcessor;
use Illuminate\Support\Facades\DB;

/** service:tick task: deliver booking events as notifications, rescue stuck ones, and tidy old finished events. */
class NotificationTick
{
    public function handle(): void
    {
        $processor = app(OutboxProcessor::class);
        $processor->recoverStuck();
        $processor->process();
        // finished events are kept for a month (for support questions), then removed
        DB::table('service_outbox_events')->where('status', 'done')->where('processed_at', '<', now()->subDays(30))->limit(1000)->delete();
    }
}
