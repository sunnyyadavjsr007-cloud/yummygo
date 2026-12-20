<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Models\SlotReservation;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who does the job. After a provider has accepted a booking, the provider hands it to one of their technicians.
 * A technician belongs to the booking's provider, is active, has the skill, works at that time and is not already
 * on another job (with the travel buffer between jobs). Changing the technician needs a reason and is logged.
 */
class TechnicianAssignmentService
{
    public function __construct(private BookingStateService $state, private TechnicianService $technicians)
    {
    }

    public function assign(Booking $booking, ServiceTechnician $tech, ?User $actor, string $actorType = 'provider', ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($booking, $tech, $actor, $actorType, $reason) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (! in_array($b->status, [BookingStatus::ProviderAssigned, BookingStatus::Accepted], true) || ! $b->provider_id) {
                throw RuleViolation::coded('INVALID_STATE', 'A technician can only be chosen before the job is under way.');
            }
            if ((int) $tech->provider_id !== (int) $b->provider_id) {
                throw RuleViolation::of('That technician does not work for the provider on this booking.');
            }
            $previousId = $b->technician_id;
            if ($previousId && (int) $previousId === (int) $tech->id) {
                return $b; // already theirs: repeating is harmless
            }
            if ($previousId && trim((string) $reason) === '') {
                throw RuleViolation::of('A reason is required to change the technician.');
            }
            $this->assertCanTake($tech, $b);

            $b->forceFill(['technician_id' => $tech->id])->save();
            $b->activeAssignment?->forceFill(['technician_id' => $tech->id])->save();
            SlotReservation::where('booking_id', $b->id)->where('status', 'active')->update(['technician_id' => $tech->id]);

            $this->state->note($b, $previousId
                ? "Technician changed to {$tech->name}" . ($reason ? ": $reason" : '') . '.'
                : "Technician {$tech->name} assigned.", $actorType, $actor?->id);
            Outbox::emit('TechnicianAssigned', 'service_booking', $b->id, ['technician_id' => $tech->id, 'previous_technician_id' => $previousId]);

            return $b->refresh();
        });
    }

    /**
     * A one-person business has nobody to choose between: when the provider's only active technician is the owner,
     * the job goes to them as soon as it is accepted. Never fails the acceptance.
     */
    public function autoAssign(Booking $booking, ?User $actor = null): void
    {
        try {
            $active = ServiceTechnician::where('provider_id', $booking->provider_id)->where('status', 'active')->get();
            if ($active->count() === 1 && $active->first()->user_id === $booking->provider?->user_id) {
                $this->assign($booking, $active->first(), $actor, 'system');
            }
        } catch (RuleViolation) {
            // the provider can choose by hand
        }
    }

    /**
     * The booking moved to a new time: the technician stays only if they can still do it, otherwise the provider must
     * choose again (a one-person business is re-assigned automatically).
     */
    public function recheckAfterReschedule(Booking $b): void
    {
        $tech = $b->technician_id ? ServiceTechnician::find($b->technician_id) : null;
        if (! $tech) {
            return;
        }
        try {
            $this->assertCanTake($tech, $b);
        } catch (RuleViolation $e) {
            $b->forceFill(['technician_id' => null])->save();
            $b->activeAssignment?->forceFill(['technician_id' => null])->save();
            SlotReservation::where('booking_id', $b->id)->where('status', 'active')->update(['technician_id' => null]);
            $this->state->note($b, "The technician must be chosen again for the new time ({$e->getMessage()})", 'system');
            $this->autoAssign($b->refresh());
        }
    }

    /** Active technicians of the provider who could take this booking, with the reason when one cannot. */
    public function options(Booking $booking): array
    {
        return $this->optionsFor(collect([$booking]))[$booking->id] ?? [];
    }

    /**
     * The same answer for many bookings at once (a portal page lists them all): technicians and their jobs are loaded
     * once and compared in memory, so the cost does not grow with the number of bookings.
     * @param \Illuminate\Support\Collection<int, Booking> $bookings
     * @return array<int, list<array{id:int,name:string,can_take:bool,reason:?string,selected:bool}>> keyed by booking id
     */
    public function optionsFor(\Illuminate\Support\Collection $bookings): array
    {
        $out = [];
        foreach ($bookings->groupBy('provider_id') as $providerId => $group) {
            $techs = ServiceTechnician::where('provider_id', $providerId)->where('status', 'active')->with(['services:id', 'availability'])->orderBy('name')->get();
            $jobs = $techs->isEmpty() ? collect() : $this->liveJobs($techs->pluck('id')->all(), $group);
            foreach ($group as $b) {
                $out[$b->id] = $techs->map(function ($t) use ($b, $jobs) {
                    $why = $this->reasonNot($t, $b, $jobs);

                    return ['id' => $t->id, 'name' => $t->name, 'can_take' => $why === null, 'reason' => $why, 'selected' => (int) $b->technician_id === (int) $t->id];
                })->values()->all();
            }
        }

        return $out;
    }

    private function assertCanTake(ServiceTechnician $tech, Booking $b): void
    {
        $tech->loadMissing(['services:id', 'availability']);
        $why = $this->reasonNot($tech, $b, $this->liveJobs([$tech->id], collect([$b])));
        if ($why !== null) {
            throw RuleViolation::of($why);
        }
    }

    /** Why this technician cannot take this booking, or null when they can. Works on data already loaded. */
    private function reasonNot(ServiceTechnician $tech, Booking $b, \Illuminate\Support\Collection $liveJobs): ?string
    {
        if (! $tech->isActive()) {
            return "{$tech->name} is not active.";
        }
        if (! $tech->services->contains('id', (int) $b->service_catalog_item_id)) {
            return "{$tech->name} is not set up for this service.";
        }
        $start = Carbon::parse($b->scheduled_at);
        $end = Carbon::parse($b->ends_at);
        if (! $this->withinHours($tech, $start, $end)) {
            return "{$tech->name} does not work at that time.";
        }
        $buffer = MarketplaceSettings::int('service_travel_buffer_minutes');
        $clash = $liveJobs->contains(fn ($j) => (int) $j->technician_id === (int) $tech->id && (int) $j->id !== (int) $b->id
            && Carbon::parse($j->scheduled_at)->lt($end->copy()->addMinutes($buffer)) && Carbon::parse($j->ends_at)->gt($start->copy()->subMinutes($buffer)));

        return $clash ? "{$tech->name} already has another job at that time." : null;
    }

    private function withinHours(ServiceTechnician $tech, Carbon $start, Carbon $end): bool
    {
        // a technician with no hours set follows the provider's hours (which the booking already respected)
        if ($tech->availability->isEmpty()) {
            return true;
        }
        $day = $start->copy()->startOfDay();
        foreach ($tech->availability->where('weekday', $start->dayOfWeek)->where('is_available', true) as $w) {
            if ($start->gte($day->copy()->setTimeFromTimeString($w->start_time)) && $end->lte($day->copy()->setTimeFromTimeString($w->end_time))) {
                return true;
            }
        }

        return false;
    }

    /** The live jobs of these technicians around the times of these bookings (one query, whatever the number of bookings). */
    private function liveJobs(array $technicianIds, \Illuminate\Support\Collection $bookings): \Illuminate\Support\Collection
    {
        $buffer = MarketplaceSettings::int('service_travel_buffer_minutes');
        $from = Carbon::parse($bookings->min('scheduled_at'))->subMinutes($buffer);
        $to = Carbon::parse($bookings->max('ends_at'))->addMinutes($buffer);

        return Booking::whereIn('technician_id', $technicianIds)
            ->whereIn('status', array_map(fn (BookingStatus $s) => $s->value, [
                BookingStatus::ProviderAssigned, BookingStatus::Accepted, BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress, BookingStatus::AwaitingCustomerConfirmation,
            ]))
            ->where('scheduled_at', '<', $to)->where('ends_at', '>', $from)->get(['id', 'technician_id', 'scheduled_at', 'ends_at']);
    }
}
