<?php

namespace App\Modules\ServiceBooking\Console;

use App\Modules\ServiceBooking\Finance\Reconciliation;
use Illuminate\Console\Command;

/**
 * `php artisan service:reconcile` checks that the money books agree with the facts. Run it nightly; it exits with an
 * error code when something is wrong so a monitor or cron mail can raise the alarm.
 */
class ReconcileCommand extends Command
{
    protected $signature = 'service:reconcile {--json : Print the result as JSON}';

    protected $description = 'Check the service marketplace money books and flag anything that does not add up.';

    public function handle(Reconciliation $reconciliation): int
    {
        $checks = $reconciliation->run();
        if ($this->option('json')) {
            $this->line(json_encode($checks, JSON_PRETTY_PRINT));
        } else {
            foreach ($checks as $c) {
                $mark = ['ok' => 'OK  ', 'warn' => 'WARN', 'bad' => 'FAIL'][$c['status']];
                $this->line("[{$mark}] {$c['label']}: {$c['detail']}" . ($c['fix'] && $c['status'] !== 'ok' ? "\n        -> {$c['fix']}" : ''));
            }
        }

        return $reconciliation->worst($checks) === 'bad' ? self::FAILURE : self::SUCCESS;
    }
}
