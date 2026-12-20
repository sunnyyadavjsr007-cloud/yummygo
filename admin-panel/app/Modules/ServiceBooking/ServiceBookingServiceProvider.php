<?php

namespace App\Modules\ServiceBooking;

use App\Modules\ServiceBooking\Console\CompletionTick;
use App\Modules\ServiceBooking\Console\DispatchTick;
use App\Modules\ServiceBooking\Console\FinanceTick;
use App\Modules\ServiceBooking\Console\NotificationTick;
use App\Modules\ServiceBooking\Console\OpsTick;
use App\Modules\ServiceBooking\Console\ReconcileCommand;
use App\Modules\ServiceBooking\Console\ServiceTick;
use Illuminate\Support\ServiceProvider;

/** Entry point of the Service Booking marketplace module (App\Modules\ServiceBooking). */
class ServiceBookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // push messages go through Firebase unless something else is bound (tests bind a fake)
        $this->app->bind(\App\Modules\ServiceBooking\Notifications\PushSender::class, \App\Modules\ServiceBooking\Notifications\FirebasePushSender::class);
    }

    public function boot(): void
    {
        // periodic marketplace work, run once a minute by `php artisan service:tick`
        if (! in_array(DispatchTick::class, ServiceTick::$tasks, true)) {
            ServiceTick::$tasks[] = DispatchTick::class;
        }

        if (! in_array(CompletionTick::class, ServiceTick::$tasks, true)) {
            ServiceTick::$tasks[] = CompletionTick::class;
        }

        if (! in_array(OpsTick::class, ServiceTick::$tasks, true)) {
            ServiceTick::$tasks[] = OpsTick::class;
        }
        if (! in_array(NotificationTick::class, ServiceTick::$tasks, true)) {
            ServiceTick::$tasks[] = NotificationTick::class;
        }
        if (! in_array(FinanceTick::class, ServiceTick::$tasks, true)) {
            ServiceTick::$tasks[] = FinanceTick::class;
        }

        $this->loadRoutesFrom(__DIR__ . '/routes/api.php');
        $this->loadRoutesFrom(__DIR__ . '/routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([ServiceTick::class, ReconcileCommand::class]);
        }
    }
}
