<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\RideBooking;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RideAutoAssignDriverService
{
    public function autoAssign(RideBooking $booking): ?User
    {
        $booking->refresh();

        if (! $this->enabled()) {
            return null;
        }

        if ($booking->driver_id || ! in_array($booking->status, ['pending'], true)) {
            return $booking->driver_id ? User::find($booking->driver_id) : null;
        }

        if (! $booking->pickup_lat || ! $booking->pickup_lng) {
            return null;
        }

        $driver = $this->findNearestEligibleDriver($booking);
        if (! $driver) {
            $this->markAssignmentAttempt($booking, 'no_eligible_driver');
            return null;
        }

        $meta = $booking->meta ?? [];
        $meta['auto_assignment'] = [
            'assigned_driver_id' => $driver->id,
            'assigned_at' => now()->toIso8601String(),
            'radius_km' => $this->radiusForDriver($driver),
            'source' => 'ride_auto_assignment',
        ];

        $booking->update([
            'driver_id' => $driver->id,
            'status' => 'accepted',
            'accepted_at' => $booking->accepted_at ?: now(),
            'meta' => $meta,
        ]);

        $this->notifyDriver($driver, $booking->fresh(['user', 'vehicleType']));

        return $driver;
    }

    public function findNearestEligibleDriver(RideBooking $booking): ?User
    {
        $pickupLat = (float) $booking->pickup_lat;
        $pickupLng = (float) $booking->pickup_lng;
        $nearestDriver = null;
        $nearestDistance = PHP_FLOAT_MAX;

        User::role('delivery_partner')
            ->where('is_active', true)
            ->where('ride_service_enabled', true)
            ->get()
            ->each(function (User $driver) use ($booking, $pickupLat, $pickupLng, &$nearestDriver, &$nearestDistance) {
                if (! $this->driverIsOnline($driver)) {
                    return;
                }

                // strict: a Bike driver is never offered a Cab booking
                if ((new \App\Services\DriverEligibility())->rideFailure($driver, $booking->ride_vehicle_type_id ? (int) $booking->ride_vehicle_type_id : null) !== null) {
                    return;
                }

                if (! $this->driverHasCapacity($driver, $booking)) {
                    return;
                }

                $location = $this->driverLocation($driver);
                if (! $location) {
                    return;
                }

                $distance = $this->calculateDistance(
                    $pickupLat,
                    $pickupLng,
                    $location['lat'],
                    $location['lng'],
                );

                if ($distance > $this->radiusForDriver($driver)) {
                    return;
                }

                if ($distance < $nearestDistance) {
                    $nearestDistance = $distance;
                    $nearestDriver = $driver;
                }
            });

        return $nearestDriver;
    }

    public function driverHasCapacity(User $driver, ?RideBooking $excludingBooking = null): bool
    {
        $maxActive = (int) AppSetting::getValue('ride_max_active_bookings_per_driver', 1);
        $maxActive = max(1, $maxActive);

        $activeCount = RideBooking::query()
            ->where('driver_id', $driver->id)
            ->whereIn('status', ['accepted', 'pick_up', 'ongoing'])
            ->when($excludingBooking?->id, fn ($query, $id) => $query->whereKeyNot($id))
            ->count();

        return $activeCount < $maxActive;
    }

    public function radiusForDriver(User $driver): float
    {
        $driverRadius = (float) ($driver->driver_ride_radius_km ?? 0);
        if ($driverRadius > 0) {
            return $driverRadius;
        }

        return max(0.1, (float) AppSetting::getValue('ride_auto_assignment_radius_km', 8));
    }

    public function calculateDistance($lat1, $lon1, $lat2, $lon2): float
    {
        if ($lat1 === null || $lon1 === null || $lat2 === null || $lon2 === null) {
            return PHP_FLOAT_MAX;
        }

        $theta = $lon1 - $lon2;
        $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
        $dist = max(-1, min(1, $dist));
        $dist = acos($dist);
        $dist = rad2deg($dist);

        return $dist * 60 * 1.1515 * 1.609344;
    }

    private function enabled(): bool
    {
        return filter_var(AppSetting::getValue('ride_auto_assignment_enabled', '1'), FILTER_VALIDATE_BOOLEAN);
    }

    public function driverIsOnline(User $driver): bool
    {
        $status = Cache::get("driver_status_{$driver->id}");
        if (is_array($status) && array_key_exists('is_online', $status)) {
            return (bool) $status['is_online'];
        }

        return in_array((string) $driver->driver_status, ['online', 'available', 'active'], true);
    }

    public function driverLocation(User $driver): ?array
    {
        $cached = Cache::get("driver_location_{$driver->id}");
        $lat = $cached['lat'] ?? $driver->latitude;
        $lng = $cached['lng'] ?? $driver->longitude;

        if ($lat === null || $lng === null || $lat === '' || $lng === '') {
            return null;
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lng];
    }

    private function markAssignmentAttempt(RideBooking $booking, string $reason): void
    {
        $meta = $booking->meta ?? [];
        $meta['auto_assignment_attempts'] = (int) ($meta['auto_assignment_attempts'] ?? 0) + 1;
        $meta['last_auto_assignment_reason'] = $reason;
        $meta['last_auto_assignment_at'] = now()->toIso8601String();
        $booking->update(['meta' => $meta]);
    }

    private function notifyDriver(User $driver, RideBooking $booking): void
    {
        $token = method_exists($driver, 'fcmTokenForApp')
            ? $driver->fcmTokenForApp('driver')
            : $driver->fcm_token;

        if (! $token) {
            return;
        }

        Log::info('Ride auto-assigned to driver.', [
            'ride_booking_id' => $booking->id,
            'driver_id' => $driver->id,
        ]);
    }
}
