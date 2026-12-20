<?php

namespace App\Modules\ServiceBooking\Services;

use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Live location of the technician, only while they are travelling to or waiting at the job. The technician's phone
 * sends points; the customer of that booking can read the latest one. Nothing else is ever shared, and the points are
 * deleted after a short while.
 */
class TrackingService
{
    private const LIVE = [BookingStatus::OnTheWay, BookingStatus::Arrived];

    /** @return bool true when the point was stored, false when it came too soon after the last one (and was ignored) */
    public function record(Booking $booking, ServiceTechnician $tech, float $lat, float $lng, ?int $accuracyMeters = null, ?Carbon $at = null): bool
    {
        if ((int) $booking->technician_id !== (int) $tech->id) {
            throw RuleViolation::coded('NOT_YOUR_JOB', 'This job is not assigned to you.');
        }
        if (! in_array($booking->status, self::LIVE, true)) {
            throw RuleViolation::coded('INVALID_STATE', 'Your location is shared only while you are on your way to the job.');
        }
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw RuleViolation::of('That location is not valid.');
        }

        $last = DB::table('service_job_locations')->where('booking_id', $booking->id)->orderByDesc('id')->first();
        $min = max(1, MarketplaceSettings::int('service_tracking_min_interval_seconds'));
        if ($last && Carbon::parse($last->created_at)->diffInSeconds(now(), true) < $min) {
            return false;
        }

        // a phone clock that is far off must not put points in the future or the distant past
        $recorded = $at && $at->between(now()->subMinutes(10), now()->addMinute()) ? $at : now();
        DB::table('service_job_locations')->insert([
            'booking_id' => $booking->id, 'technician_id' => $tech->id, 'lat' => round($lat, 7), 'lng' => round($lng, 7),
            'accuracy_m' => $accuracyMeters !== null ? max(0, min(100000, $accuracyMeters)) : null, 'recorded_at' => $recorded, 'created_at' => now(),
        ]);

        return true;
    }

    /**
     * What the customer may see: the technician's latest point while they are travelling. A point older than a few
     * minutes is reported as stale so the app can say "location not updating" instead of showing an old pin as live.
     * @return array{live: bool, location: ?array{lat: float, lng: float, accuracy_m: ?int, at: string, stale: bool}}
     */
    public function latestForCustomer(Booking $booking): array
    {
        if (! in_array($booking->status, self::LIVE, true)) {
            return ['live' => false, 'location' => null];
        }
        $p = DB::table('service_job_locations')->where('booking_id', $booking->id)->orderByDesc('id')->first();
        if (! $p) {
            return ['live' => true, 'location' => null];
        }
        $staleAfter = max(1, MarketplaceSettings::int('service_tracking_stale_minutes'));

        return ['live' => true, 'location' => [
            'lat' => (float) $p->lat, 'lng' => (float) $p->lng, 'accuracy_m' => $p->accuracy_m !== null ? (int) $p->accuracy_m : null,
            'at' => Carbon::parse($p->recorded_at)->toIso8601String(), 'stale' => Carbon::parse($p->recorded_at)->diffInMinutes(now(), true) >= $staleAfter,
        ]];
    }

    /** Old points are personal data nobody needs. @return int how many were removed */
    public function purge(): int
    {
        return DB::table('service_job_locations')->where('recorded_at', '<', now()->subDays(max(1, MarketplaceSettings::int('service_location_retention_days'))))->limit(5000)->delete();
    }
}
