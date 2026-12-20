<?php

namespace App\Modules\ServiceBooking\Services;

use App\Modules\ServiceBooking\Enums\ListingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\SlotReservation;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who can take a job where and when. "Online" is never enough: a provider is shown as available only when it is
 * approved, offers the service (approved + active listing), covers the address, is inside its working hours and
 * outside time off, and still has capacity (counted from slot reservations, inside a locked transaction on booking).
 */
class AvailabilityService
{
    // ───────────── eligibility and coverage ─────────────

    /**
     * Providers that can take this service at this address, ignoring time.
     *
     * @param array{pincode?:?string,city?:?string}|null $address
     * @return Collection<int,ServiceProvider>
     */
    public function eligibleProviders(ServiceOffering $offering, ?array $address): Collection
    {
        return ServiceProvider::query()
            ->where('status', ProviderStatus::Approved->value)
            ->whereHas('listings', fn ($q) => $q->where('service_id', $offering->id)->where('is_active', true)->where('approval_status', ListingStatus::Approved->value))
            ->get()
            ->filter(fn (ServiceProvider $p) => $this->covers($p, $offering, $address))
            ->values();
    }

    /**
     * Coverage: if the platform has no service areas defined at all, location is not enforced (nothing to enforce yet).
     * Once areas exist, the provider must serve an area matching the address, and if the service itself is limited to
     * some areas the address must match one of those too.
     */
    public function covers(ServiceProvider $provider, ServiceOffering $offering, ?array $address): bool
    {
        if (! ServiceArea::where('is_active', true)->exists()) {
            return true;
        }
        if (! $address) {
            return false;
        }
        $serviceLimited = $offering->areas()->wherePivot('is_active', true)->get();
        if ($serviceLimited->isNotEmpty() && ! $serviceLimited->contains(fn ($a) => $this->areaMatches($a, $address))) {
            return false;
        }

        return $provider->serviceAreas()->where('is_active', true)->with('area')->get()
            ->contains(fn ($sa) => $sa->area && $sa->area->is_active && $this->areaMatches($sa->area, $address));
    }

    /**
     * Is this place served at all? True when no areas exist yet (nothing to enforce), otherwise when at least one active
     * area contains the coordinates (or matches the address text, for older areas).
     */
    public function isServiceable(?float $lat, ?float $lng, ?array $address = null): bool
    {
        $areas = ServiceArea::where('is_active', true)->get();
        if ($areas->isEmpty()) {
            return true;
        }
        $probe = ($address ?? []) + ['latitude' => $lat, 'longitude' => $lng];

        return $areas->contains(fn (ServiceArea $a) => $this->areaMatches($a, $probe));
    }

    /** The active area that contains the point (the smallest circle / first polygon), for showing "Serving: <name>". */
    public function areaAt(?float $lat, ?float $lng): ?ServiceArea
    {
        if ($lat === null || $lng === null) {
            return null;
        }

        return ServiceArea::where('is_active', true)->get()
            ->filter(fn (ServiceArea $a) => $a->isGeofence() && $a->containsPoint($lat, $lng))
            ->sortBy(fn (ServiceArea $a) => $a->area_type === 'circle' ? (float) $a->radius_km : PHP_FLOAT_MAX)
            ->first();
    }

    public function areaMatches(ServiceArea $area, array $address): bool
    {
        if ($area->isGeofence()) {
            $lat = $address['latitude'] ?? $address['lat'] ?? null;
            $lng = $address['longitude'] ?? $address['lng'] ?? null;

            return is_numeric($lat) && is_numeric($lng) && $area->containsPoint((float) $lat, (float) $lng);
        }
        $pin = trim((string) ($address['pincode'] ?? ''));
        $city = mb_strtolower(trim((string) ($address['city'] ?? '')));
        if ($area->postal_code && $pin !== '' && $area->postal_code === $pin) {
            return true;
        }

        return $area->area_type === 'city' && $city !== '' && mb_strtolower($area->name) === $city;
    }

    // ───────────── time ─────────────

    /** The earliest and latest instants a booking may start, from the marketplace settings. */
    public function bookableRange(?Carbon $now = null): array
    {
        $now ??= now();

        return [
            $now->copy()->addMinutes(MarketplaceSettings::int('service_min_lead_minutes')),
            $now->copy()->addDays(MarketplaceSettings::int('service_max_advance_days'))->endOfDay(),
        ];
    }

    /** Is the start time inside the bookable range and on the slot grid (for example :00 / :30)? */
    public function validateStart(Carbon $start, ?Carbon $now = null): void
    {
        [$earliest, $latest] = $this->bookableRange($now);
        if ($start->lt($earliest)) {
            throw RuleViolation::coded('SLOT_UNAVAILABLE', 'That time is too soon. Bookings need at least ' . MarketplaceSettings::int('service_min_lead_minutes') . ' minutes of notice.');
        }
        if ($start->gt($latest)) {
            throw RuleViolation::coded('SLOT_UNAVAILABLE', 'That date is too far ahead. You can book up to ' . MarketplaceSettings::int('service_max_advance_days') . ' days in advance.');
        }
        $step = max(5, MarketplaceSettings::int('service_slot_step_minutes'));
        if (($start->hour * 60 + $start->minute) % $step !== 0 || $start->second !== 0) {
            throw RuleViolation::coded('SLOT_UNAVAILABLE', 'Choose one of the offered start times.');
        }
    }

    /**
     * Free start times on one day. With a provider: that provider's free slots. Without: slots where at least one
     * eligible provider is free (the marketplace can dispatch it).
     *
     * @return list<array{start:Carbon,end:Carbon,providers:int}>
     */
    public function slots(ServiceOffering $offering, Carbon $day, int $durationMinutes, ?ServiceProvider $provider, ?array $address, ?Carbon $now = null, ?int $ignoreBookingId = null): array
    {
        $now ??= now();
        $pool = $provider ? collect([$provider])->filter(fn ($p) => $p->offersService($offering->id) && $this->covers($p, $offering, $address)) : $this->eligibleProviders($offering, $address);
        if ($pool->isEmpty()) {
            return [];
        }
        [$earliest, $latest] = $this->bookableRange($now);
        $step = max(5, MarketplaceSettings::int('service_slot_step_minutes'));
        $out = [];

        // candidate starts: the union of every provider's working windows that day, on the slot grid
        $candidates = [];
        foreach ($pool as $p) {
            foreach ($this->windowsFor($p, $day) as [$ws, $we]) {
                for ($t = $ws->copy(); $t->copy()->addMinutes($durationMinutes)->lte($we); $t->addMinutes($step)) {
                    if (($t->hour * 60 + $t->minute) % $step === 0) {
                        $candidates[$t->format('Y-m-d H:i')] = $t->copy();
                    }
                }
            }
        }
        ksort($candidates);

        foreach ($candidates as $start) {
            if ($start->lt($earliest) || $start->gt($latest)) {
                continue;
            }
            $end = $start->copy()->addMinutes($durationMinutes);
            $free = $pool->filter(fn ($p) => $this->isFree($p, $start, $end, $ignoreBookingId))->count();
            if ($free > 0) {
                $out[] = ['start' => $start, 'end' => $end, 'providers' => $free];
            }
        }

        return $out;
    }

    /** True when the provider works then (hours, no time off) and has capacity. */
    public function isFree(ServiceProvider $p, Carbon $start, Carbon $end, ?int $ignoreBookingId = null): bool
    {
        return $this->withinHours($p, $start, $end) && ! $this->onTimeOff($p, $start, $end) && $this->hasCapacity($p, $start, $end, $ignoreBookingId);
    }

    /** @return list<array{0:Carbon,1:Carbon}> the provider's working windows on a calendar day */
    public function windowsFor(ServiceProvider $p, Carbon $day): array
    {
        return $p->availability()->where('weekday', $day->dayOfWeek)->where('is_available', true)->get()
            ->map(fn ($w) => [
                $day->copy()->setTimeFromTimeString($w->start_time),
                $day->copy()->setTimeFromTimeString($w->end_time),
            ])->all();
    }

    public function withinHours(ServiceProvider $p, Carbon $start, Carbon $end): bool
    {
        foreach ($this->windowsFor($p, $start->copy()->startOfDay()) as [$ws, $we]) {
            if ($start->gte($ws) && $end->lte($we)) {
                return true;
            }
        }

        return false;
    }

    public function onTimeOff(ServiceProvider $p, Carbon $start, Carbon $end): bool
    {
        return $p->holidays()->where('start_at', '<', $end)->where('end_at', '>', $start)->exists();
    }

    /** Active, un-lapsed reservations overlapping this job (including its travel buffer) against the provider's capacity. */
    public function hasCapacity(ServiceProvider $p, Carbon $start, Carbon $end, ?int $ignoreBookingId = null): bool
    {
        // A stored reservation already includes the travel buffer AFTER its job, so the new job conflicts when it starts
        // before that buffer ends, or when its own job + buffer runs into the next one.
        $from = $start;
        $to = $end->copy()->addMinutes(MarketplaceSettings::int('service_travel_buffer_minutes'));

        $overlapping = SlotReservation::where('provider_id', $p->id)->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->when($ignoreBookingId, fn ($q) => $q->where('booking_id', '!=', $ignoreBookingId))
            ->where('slot_start', '<', $to)->where('slot_end', '>', $from)
            ->count();

        return $overlapping < max(1, (int) $p->max_concurrent_jobs);
    }

    // ───────────── reservation (the only place capacity is claimed) ─────────────

    /**
     * Holds the provider's time for a booking. The provider row is locked inside the transaction, so two requests for
     * the last free slot are serialised: the second sees the first's reservation and is refused. (Correctness lives in
     * the database; no cache or Redis lock is involved.) Re-reserving the same booking replaces its old reservation.
     */
    public function reserve(ServiceProvider $provider, int $bookingId, Carbon $start, Carbon $end, ?Carbon $holdUntil = null, bool $overrideCapacity = false): SlotReservation
    {
        return DB::transaction(function () use ($provider, $bookingId, $start, $end, $holdUntil, $overrideCapacity) {
            ServiceProvider::whereKey($provider->id)->lockForUpdate()->first();

            if (! $overrideCapacity) {
                if (! $this->withinHours($provider, $start, $end) || $this->onTimeOff($provider, $start, $end) || ! $this->hasCapacity($provider, $start, $end, $bookingId)) {
                    throw RuleViolation::coded('SLOT_UNAVAILABLE', 'That time is no longer available. Please choose another slot.');
                }
            }
            SlotReservation::where('booking_id', $bookingId)->where('status', 'active')->update(['status' => 'released']);

            // the stored window includes the travel buffer after the job, so the next job cannot start inside it
            return SlotReservation::create([
                'provider_id' => $provider->id, 'booking_id' => $bookingId, 'slot_start' => $start,
                'slot_end' => $end->copy()->addMinutes(MarketplaceSettings::int('service_travel_buffer_minutes')),
                'expires_at' => $holdUntil, 'status' => 'active',
            ]);
        });
    }

    public function release(int $bookingId): void
    {
        SlotReservation::where('booking_id', $bookingId)->where('status', 'active')->update(['status' => 'released']);
    }
}
