<?php

namespace App\Modules\ServiceBooking\Console;

use App\Models\AppSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * The marketplace's own scheduler entry point: `* * * * * php artisan service:tick`.
 *
 * It exists on purpose instead of enabling Laravel's global `schedule:run` on a site where that scheduler has never
 * run (it would start auto-cancelling orders and generating payouts). Later milestones register their periodic work
 * here (slot-reservation expiry, dispatch rounds, outbox delivery, settlement eligibility); each task is isolated so
 * one failure cannot stop the others.
 */
class ServiceTick extends Command
{
    protected $signature = 'service:tick';

    protected $description = 'Run the service marketplace\'s periodic work and record a heartbeat.';

    /** @var list<class-string> Task classes with a `handle(): void` method, added by later milestones. */
    public static array $tasks = [];

    public function handle(): int
    {
        $failed = 0;
        foreach (self::$tasks as $task) {
            try {
                app($task)->handle();
            } catch (\Throwable $e) {
                $failed++;
                report($e);
            }
        }

        AppSetting::setValue('service_marketplace_last_tick', now()->toIso8601String());
        Cache::forget('app_settings');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
