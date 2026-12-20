<?php

namespace App\Modules\ServiceBooking\Services;

use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Outbox;

/**
 * Looks for bookings that have quietly got stuck and makes a person look at them, instead of letting a customer wait
 * in silence. Each finding is raised once (a booking already marked for attention is left alone).
 */
class OpsSweeper
{
    public function __construct(private BookingStateService $state)
    {
    }

    /** @return array{unassigned: int, not_set_off: int, reminded: int} */
    public function run(): array
    {
        return ['unassigned' => $this->unassigned(), 'not_set_off' => $this->notSetOff(), 'reminded' => $this->remindUnstaffed()];
    }

    /** Confirmed, nobody has taken it, and it has been that way too long. */
    private function unassigned(): int
    {
        $n = 0;
        $cutoff = now()->subMinutes(max(1, MarketplaceSettings::int('service_unassigned_escalation_minutes')));
        foreach (Booking::where('status', BookingStatus::Confirmed->value)->where('needs_ops', false)->where('confirmed_at', '<=', $cutoff)->whereDoesntHave('activeAssignment')->limit(200)->get() as $b) {
            $this->flag($b, 'No provider has taken this booking yet');
            $n++;
        }

        return $n;
    }

    /** A provider has the job but nobody has set off long after the start time. */
    private function notSetOff(): int
    {
        $n = 0;
        $late = now()->subMinutes(max(1, MarketplaceSettings::int('service_no_one_set_off_minutes')));
        foreach (Booking::whereIn('status', [BookingStatus::ProviderAssigned->value, BookingStatus::Accepted->value])->where('needs_ops', false)->where('scheduled_at', '<=', $late)->limit(200)->get() as $b) {
            $this->flag($b, 'Nobody has set off, and the job was due ' . $b->scheduled_at->diffForHumans());
            $n++;
        }

        return $n;
    }

    /** The provider has accepted but not chosen who will go, and the job is coming up. They are reminded once. */
    private function remindUnstaffed(): int
    {
        $n = 0;
        $horizon = now()->addHours(max(1, MarketplaceSettings::int('service_unstaffed_reminder_hours')));
        $due = Booking::where('status', BookingStatus::Accepted->value)->whereNull('technician_id')->where('scheduled_at', '>', now())->where('scheduled_at', '<=', $horizon)->limit(200)->get();
        foreach ($due as $b) {
            if (! empty(((array) $b->meta)['technician_reminded'])) {
                continue;
            }
            // only providers with technicians to choose from need a reminder (a one-person business is assigned automatically)
            if (! ServiceTechnician::where('provider_id', $b->provider_id)->where('status', 'active')->exists()) {
                continue;
            }
            $meta = (array) $b->meta;
            $meta['technician_reminded'] = true;
            $b->forceFill(['meta' => $meta])->save();
            Outbox::emit('TechnicianNeeded', 'service_booking', $b->id, ['scheduled_at' => $b->scheduled_at->toIso8601String()]);
            $n++;
        }

        return $n;
    }

    private function flag(Booking $b, string $reason): void
    {
        $b->forceFill(['needs_ops' => true, 'ops_reason' => mb_substr($reason, 0, 255)])->save();
        $this->state->note($b, 'Needs the operations team: ' . $reason);
        Outbox::emit('BookingNeedsAttention', 'service_booking', $b->id, ['reason' => $reason]);
    }
}
