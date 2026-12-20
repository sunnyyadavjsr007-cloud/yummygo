<?php

namespace App\Modules\ServiceBooking\Notifications;

use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingAssignment;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Support\Money;

/**
 * Turns a booking event into the messages people should get. Pure wording and "who": it sends nothing itself.
 * Each message is [user_id, type, title, body, data, booking_id]. Events that nobody needs to hear about return [].
 * Secrets never appear here: the arrival code is shown inside the app, not in a push message.
 */
class EventMessages
{
    /** @return list<array{0:int,1:string,2:string,3:?string,4:array,5:?int}> */
    public function for(string $type, ?string $aggregateType, ?int $aggregateId, array $p): array
    {
        return match ($type) {
            'BookingConfirmed' => $this->toCustomer($aggregateId, 'booking.confirmed', 'Booking confirmed', fn ($b, $svc) => "We are finding a professional for your {$svc}."),
            'ProviderAccepted' => $this->toCustomer($aggregateId, 'booking.accepted', 'Professional confirmed', fn ($b, $svc) => ($b->provider?->display_name ?? 'A professional') . " will do your {$svc}."),
            'TechnicianAssigned' => $this->technicianAssigned($aggregateId, $p),
            'TechnicianOnTheWay' => $this->toCustomer($aggregateId, 'booking.on_the_way', 'Your technician is on the way', fn () => 'Open the app to see your arrival code.'),
            'TechnicianArrived' => $this->toCustomer($aggregateId, 'booking.arrived', 'Your technician has arrived', fn () => 'Share your arrival code so the work can start.'),
            'ServiceStarted' => $this->toCustomer($aggregateId, 'booking.started', 'Work has started', fn ($b, $svc) => "Your {$svc} is under way."),
            'ServiceCompletionRequested' => $this->toCustomer($aggregateId, 'booking.completion_requested', 'Please confirm the work', fn ($b) => 'Your technician says the work is done. Check it and confirm, or report a problem.'),
            'BookingCompleted' => $this->completed($aggregateId),
            'BookingCancelled' => $this->cancelled($aggregateId, $p),
            'BookingRescheduled' => $this->rescheduled($aggregateId, $p),
            'DispatchOfferCreated' => $this->offer((int) ($p['booking_id'] ?? 0), (int) ($p['provider_id'] ?? 0)),
            'ProviderAssigned' => $this->assignedByAdmin($aggregateId, (int) ($p['provider_id'] ?? 0)),
            'PaymentCaptured' => $this->toCustomer($aggregateId, 'payment.received', 'Payment received', fn () => 'Thank you. Your payment of ' . \App\Support\Currency::symbol() . number_format((float) ($p['amount'] ?? 0), \App\Models\AppSetting::currencyDecimals()) . ' was received.'),
            'RefundProcessed' => $this->toCustomer($aggregateId, 'refund.processed', 'Refund sent', fn () => \App\Support\Currency::symbol() . number_format((float) ($p['amount'] ?? 0), \App\Models\AppSetting::currencyDecimals()) . ' is on its way back to you. Banks can take a few days to show it.'),
            'TechnicianNeeded' => $this->unstaffed($aggregateId),
            'ReviewSubmitted' => $this->reviewed($aggregateId, (int) ($p['rating'] ?? 0)),
            'PayoutPaid' => $this->payout((int) $aggregateId, (float) ($p['amount'] ?? 0)),
            default => [],
        };
    }

    private function toCustomer(?int $bookingId, string $type, string $title, callable $body): array
    {
        $b = $this->booking($bookingId);

        return $b ? [[(int) $b->user_id, $type, $title, $body($b, $b->offering?->name ?? 'booking'), [], $b->id]] : [];
    }

    private function technicianAssigned(?int $bookingId, array $p): array
    {
        $b = $this->booking($bookingId);
        $tech = ServiceTechnician::find((int) ($p['technician_id'] ?? 0));
        if (! $b || ! $tech) {
            return [];
        }
        $out = [];
        if ($tech->user_id) {
            $out[] = [(int) $tech->user_id, 'job.assigned', 'New job assigned', ($b->offering?->name ?? 'A job') . ' on ' . $b->scheduled_at->format('D d M, h:i A') . '.', ['booking_id' => $b->id], $b->id];
        }
        // the customer hears who is coming once the provider has accepted
        if (in_array($b->status->value, ['accepted', 'on_the_way', 'arrived', 'in_progress'], true)) {
            $out[] = [(int) $b->user_id, 'booking.technician', 'Technician assigned', "{$tech->name} will do your " . ($b->offering?->name ?? 'booking') . '.', [], $b->id];
        }

        return $out;
    }

    private function completed(?int $bookingId): array
    {
        $b = $this->booking($bookingId);
        if (! $b) {
            return [];
        }
        $out = [[(int) $b->user_id, 'booking.completed', 'Booking completed', 'Thank you! Tell us how it went.', [], $b->id]];
        foreach ($this->providerPeople($b->provider_id, false) as $uid) {
            $out[] = [$uid, 'job.completed', 'Job completed', ($b->offering?->name ?? 'A job') . " ({$b->booking_number}) is complete.", [], $b->id];
        }

        return $out;
    }

    private function cancelled(?int $bookingId, array $p): array
    {
        $b = $this->booking($bookingId);
        if (! $b) {
            return [];
        }
        $svc = $b->offering?->name ?? 'booking';
        // who hears depends on who cancelled: the customer cancelling tells the provider; anyone else tells the customer
        if (($p['by'] ?? '') === 'customer') {
            $assignment = BookingAssignment::where('booking_id', $b->id)->latest('id')->first();

            return $assignment ? array_map(fn ($uid) => [$uid, 'job.cancelled', 'Booking cancelled', "The customer cancelled {$b->booking_number} ({$svc}).", [], $b->id], $this->providerPeople($assignment->provider_id, false)) : [];
        }

        return [[(int) $b->user_id, 'booking.cancelled', 'Your booking was cancelled', "{$svc} ({$b->booking_number}) was cancelled. Anything you paid will be refunded.", [], $b->id]];
    }

    private function rescheduled(?int $bookingId, array $p): array
    {
        $b = $this->booking($bookingId);
        if (! $b || ! $b->provider_id) {
            return [];
        }
        $when = isset($p['to']) ? \Carbon\Carbon::parse($p['to'])->format('D d M, h:i A') : $b->scheduled_at->format('D d M, h:i A');
        $people = $this->providerPeople($b->provider_id, false);
        if ($b->technician_id && ($uid = ServiceTechnician::whereKey($b->technician_id)->value('user_id'))) {
            $people[] = (int) $uid;
        }

        return array_map(fn ($uid) => [$uid, 'job.rescheduled', 'Booking rescheduled', "{$b->booking_number} is now on {$when}.", [], $b->id], array_values(array_unique($people)));
    }

    private function offer(int $bookingId, int $providerId): array
    {
        $b = $this->booking($bookingId);
        if (! $b || ! $providerId) {
            return [];
        }

        return array_map(fn ($uid) => [$uid, 'offer.new', 'New job request', ($b->offering?->name ?? 'A job') . ' on ' . $b->scheduled_at->format('D d M, h:i A') . '. Answer quickly: the first provider to accept gets it.', ['booking_id' => $b->id], $b->id], $this->providerPeople($providerId, true));
    }

    private function assignedByAdmin(?int $bookingId, int $providerId): array
    {
        $b = $this->booking($bookingId);

        return ($b && $providerId) ? array_map(fn ($uid) => [$uid, 'job.assigned_to_provider', 'A job was assigned to you', ($b->offering?->name ?? 'A job') . " ({$b->booking_number}). Please accept it.", [], $b->id], $this->providerPeople($providerId, true)) : [];
    }

    private function unstaffed(?int $bookingId): array
    {
        $b = $this->booking($bookingId);
        if (! $b || $b->technician_id || $b->status->value !== 'accepted') {
            return [];   // sorted out since: no need to nag
        }

        return array_map(fn ($uid) => [$uid, 'job.needs_technician', 'Choose a technician', ($b->offering?->name ?? 'A job') . ' on ' . $b->scheduled_at->format('D d M, h:i A') . " ({$b->booking_number}) has nobody assigned yet.", ['booking_id' => $b->id], $b->id], $this->providerPeople($b->provider_id, true));
    }

    private function reviewed(?int $bookingId, int $rating): array
    {
        $b = $this->booking($bookingId);

        return $b ? array_map(fn ($uid) => [$uid, 'review.new', 'New ' . $rating . '-star review', ($b->offering?->name ?? 'A job') . " ({$b->booking_number}). Open Reviews to read it and reply.", [], $b->id], $this->providerPeople($b->provider_id, false)) : [];
    }

    private function payout(int $providerId, float $amount): array
    {
        return array_map(fn ($uid) => [$uid, 'payout.paid', 'Payout sent', \App\Support\Currency::symbol() . number_format($amount, \App\Models\AppSetting::currencyDecimals()) . ' was sent to your bank account.', [], null], $this->providerPeople($providerId, false));
    }

    private function booking(?int $id): ?Booking
    {
        return $id ? Booking::with(['offering:id,name', 'provider:id,display_name'])->find($id) : null;
    }

    /** The owner, plus (when $dispatchers) the managers and dispatchers who answer job requests. @return list<int> */
    private function providerPeople(?int $providerId, bool $dispatchers): array
    {
        $p = $providerId ? ServiceProvider::find($providerId) : null;
        if (! $p) {
            return [];
        }
        $ids = [(int) $p->user_id];
        if ($dispatchers) {
            $ids = array_merge($ids, $p->staff()->where('status', 'active')->whereIn('staff_role', ['manager', 'dispatcher'])->pluck('user_id')->map(fn ($i) => (int) $i)->all());
        }

        return array_values(array_unique($ids));
    }
}
