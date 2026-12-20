<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operations health of the marketplace: is the scheduler ticking, is the queue being worked, is the cache usable.
 * Dispatch rounds, slot expiry and event delivery depend on these, so a silent outage must be visible here.
 */
class HealthController extends Controller
{
    public function index()
    {
        return view('panels.service.health', ['checks' => $this->checks()]);
    }

    /** @return list<array{label:string,status:string,detail:string,fix:?string}> status: ok|warn|bad */
    public function checks(): array
    {
        $out = [];

        // 1. scheduler heartbeat (service:tick runs every minute)
        $tick = AppSetting::getValue('service_marketplace_last_tick');
        $age = $tick ? Carbon::parse($tick)->diffInSeconds(now(), true) : null;
        $out[] = match (true) {
            $age === null => $this->row('Marketplace scheduler', 'bad', 'Never ran.', 'Add the cron line: * * * * * php artisan service:tick'),
            $age <= 180 => $this->row('Marketplace scheduler', 'ok', 'Last tick ' . (int) $age . 's ago.', null),
            default => $this->row('Marketplace scheduler', 'bad', 'Last tick ' . Carbon::parse($tick)->diffForHumans() . '.', 'Check the cron entry for service:tick.'),
        };

        // 2. queue
        $conn = (string) config('queue.default');
        $pending = null;
        $oldest = null;
        if ($conn === 'database' && Schema::hasTable('jobs')) {
            $pending = (int) DB::table('jobs')->where('queue', 'service')->count();
            $oldest = DB::table('jobs')->where('queue', 'service')->min('available_at');
        }
        $failed = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
        $stuck = $oldest !== null && (time() - (int) $oldest) > 300;
        $out[] = $this->row(
            'Queue (' . $conn . ')',
            $conn === 'sync' ? 'warn' : ($stuck ? 'bad' : 'ok'),
            $conn === 'sync'
                ? 'Jobs run inline (no background worker).'
                : ($pending === null ? 'Depth unknown for this driver.' : $pending . ' waiting on the "service" queue' . ($stuck ? ', the oldest for over 5 minutes' : '') . '.'),
            $stuck ? 'Start a worker: php artisan queue:work --queue=service --stop-when-empty (every minute via cron).' : null,
        );
        $out[] = $this->row('Failed jobs', $failed === 0 ? 'ok' : 'warn', $failed . ' failed job(s).', $failed ? 'Inspect with php artisan queue:failed.' : null);

        // 3. cache / redis
        $cache = (string) config('cache.default');
        $redis = extension_loaded('redis');
        $out[] = $this->row(
            'Cache',
            $cache === 'redis' && ! $redis ? 'bad' : 'ok',
            $cache . ($redis ? ' (Redis extension loaded)' : ' (Redis extension not loaded; slot correctness uses database locks)'),
            null,
        );

        // 4. the money books and stuck work (the same checks as `php artisan service:reconcile`)
        foreach (app(\App\Modules\ServiceBooking\Finance\Reconciliation::class)->run() as $check) {
            $out[] = $check;
        }

        return $out;
    }

    private function row(string $label, string $status, string $detail, ?string $fix): array
    {
        return compact('label', 'status', 'detail', 'fix');
    }
}
