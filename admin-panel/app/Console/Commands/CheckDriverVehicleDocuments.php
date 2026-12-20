<?php

namespace App\Console\Commands;

use App\Helpers\FirebaseHelper;
use App\Models\AppSetting;
use App\Models\DriverVehicle;
use App\Services\DriverEligibility;
use App\Services\DriverVehicles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Daily: warn drivers whose vehicle documents are about to expire, and suspend a vehicle on the day one expires.
 * The eligibility check also refuses an expired vehicle on its own, so a missed run cannot let it work.
 */
class CheckDriverVehicleDocuments extends Command
{
    protected $signature = 'drivers:check-vehicle-documents';

    protected $description = 'Warn about expiring vehicle documents and suspend vehicles whose documents expired.';

    public static function warningDays(): int
    {
        return max(1, (int) AppSetting::getValue('driver_doc_warning_days', 15));
    }

    public function handle(DriverVehicles $vehicles): int
    {
        $eligibility = new DriverEligibility($vehicles);
        $warnAt = now()->addDays(self::warningDays())->toDateString();
        $today = now()->toDateString();
        $suspended = 0;
        $warned = 0;

        DriverVehicle::with(['driver', 'vehicleClass', 'documents.type'])->where('status', 'approved')->each(function (DriverVehicle $v) use ($vehicles, $eligibility, $warnAt, $today, &$suspended, &$warned) {
            $required = array_map('intval', $v->vehicleClass->document_type_ids ?? []);
            $expired = $v->documents->filter(fn ($d) => in_array($d->driver_document_type_id, $required, true) && $d->expiry_date && $d->expiry_date->toDateString() < $today);

            if ($expired->isNotEmpty()) {
                $first = $expired->first();
                $vehicles->suspend($v, ($first->type?->name ?? 'A document') . ' expired on ' . $first->expiry_date->format('d M Y'));
                $this->notify($v, 'Vehicle suspended', ($first->type?->name ?? 'A document') . ' has expired. Upload the renewed document under My vehicle to start working again.');
                $suspended++;

                return;
            }
            foreach ($v->documents as $d) {
                if (! in_array($d->driver_document_type_id, $required, true) || ! $d->expiry_date) {
                    continue;
                }
                $date = $d->expiry_date->toDateString();
                $milestone = $date === $today ? 'today' : ($date === $warnAt ? 'ahead' : null);
                if ($milestone && Cache::add("driver_doc_warn:{$d->id}:{$date}:{$milestone}", 1, now()->addDays(3))) {
                    $name = $d->type?->name ?? 'A document';
                    $this->notify($v, $milestone === 'today' ? 'Document expires today' : 'Document expiring soon', $milestone === 'today'
                        ? "{$name} expires today. Your vehicle will be suspended tomorrow unless you upload a renewed copy."
                        : "{$name} expires on " . $d->expiry_date->format('d M Y') . '. Upload a renewed copy under My vehicle to keep working.');
                    $warned++;
                }
            }
        });

        $this->info("Suspended {$suspended} vehicle(s), sent {$warned} warning(s).");

        return self::SUCCESS;
    }

    private function notify(DriverVehicle $v, string $title, string $body): void
    {
        try {
            $token = method_exists($v->driver, 'fcmTokenForApp') ? $v->driver->fcmTokenForApp('driver') : ($v->driver->fcm_token ?? null);
            $firebase = new FirebaseHelper();
            if ($token && $firebase->isConfigured()) {
                $firebase->sendToDevice($token, $title, $body, ['type' => 'vehicle_document']);
            }
        } catch (\Throwable) {
            // a notification problem must never stop the suspension
        }
    }
}
