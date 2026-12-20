<?php

namespace App\Modules\ServiceBooking\Services;

use App\Modules\ServiceBooking\Models\ServiceArea;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderHoliday;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** A provider's weekly hours, time off and the areas it serves. */
class ProviderScheduleService
{
    /**
     * Replaces the weekly hours. Windows on the same day must not overlap.
     *
     * @param list<array{weekday:int,start_time:string,end_time:string,is_available?:bool}> $windows
     */
    public function setAvailability(ServiceProvider $provider, array $windows): void
    {
        $byDay = [];
        foreach ($windows as $i => $w) {
            $day = (int) $w['weekday'];
            $start = $this->minutes($w['start_time']);
            $end = $this->minutes($w['end_time']);
            if ($day < 0 || $day > 6) {
                throw RuleViolation::of('Weekday must be between 0 (Sunday) and 6 (Saturday).');
            }
            if ($end <= $start) {
                throw RuleViolation::of('Each working window must end after it starts.');
            }
            $byDay[$day][] = [$start, $end];
        }
        foreach ($byDay as $day => $list) {
            usort($list, fn ($a, $b) => $a[0] <=> $b[0]);
            for ($k = 1; $k < count($list); $k++) {
                if ($list[$k][0] < $list[$k - 1][1]) {
                    throw RuleViolation::of('Working windows on the same day overlap.');
                }
            }
        }

        DB::transaction(function () use ($provider, $windows) {
            $provider->availability()->delete();
            foreach ($windows as $w) {
                $provider->availability()->create([
                    'weekday' => (int) $w['weekday'], 'start_time' => $w['start_time'], 'end_time' => $w['end_time'],
                    'is_available' => (bool) ($w['is_available'] ?? true),
                ]);
            }
        });
    }

    public function addHoliday(ServiceProvider $provider, string $start, string $end, ?string $reason): ServiceProviderHoliday
    {
        $s = Carbon::parse($start);
        $e = Carbon::parse($end);
        if ($e->lte($s)) {
            throw RuleViolation::of('Time off must end after it starts.');
        }

        return $provider->holidays()->create(['start_at' => $s, 'end_at' => $e, 'reason' => $reason]);
    }

    /**
     * Replaces the served areas. Only active areas can be chosen.
     *
     * @param list<array{area_id:int,travel_radius_km?:int|null}> $areas
     */
    public function setAreas(ServiceProvider $provider, array $areas): void
    {
        $ids = collect($areas)->pluck('area_id')->map(fn ($v) => (int) $v)->unique();
        $valid = ServiceArea::where('is_active', true)->whereIn('id', $ids)->pluck('id');
        if ($valid->count() !== $ids->count()) {
            throw RuleViolation::of('One or more areas are not available.');
        }
        DB::transaction(function () use ($provider, $areas) {
            $provider->serviceAreas()->delete();
            foreach ($areas as $a) {
                $provider->serviceAreas()->create([
                    'area_id' => (int) $a['area_id'], 'travel_radius_km' => $a['travel_radius_km'] ?? null, 'is_active' => true,
                ]);
            }
        });
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $h * 60 + $m;
    }
}
