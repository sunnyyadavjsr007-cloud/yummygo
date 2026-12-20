<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\OfferStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingAssignment;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\DispatchRound;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\SlotReservation;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finding a provider for a confirmed booking.
 *
 * Offers go out in controlled rounds (a few providers at a time, each with an answer window). The first provider to
 * accept wins: acceptance locks the booking row, so two simultaneous accepts cannot both succeed, and the database
 * allows only one active assignment per booking as a backstop. If nobody accepts after the configured number of
 * rounds the booking goes to the operations queue, where an admin can assign manually.
 */
class DispatchService
{
    public function __construct(private AvailabilityService $availability, private BookingStateService $state)
    {
    }

    // ───────────── starting and advancing ─────────────

    /** Starts looking for a provider for a confirmed booking (called when the booking is confirmed). */
    public function start(Booking $booking): void
    {
        if ($booking->status !== BookingStatus::Confirmed || $booking->activeAssignment()->exists()) {
            return;
        }
        $this->openNextRound($booking);
    }

    private function openNextRound(Booking $booking): void
    {
        $number = (int) $booking->rounds()->max('round_number') + 1;
        if ($number > max(1, MarketplaceSettings::int('service_dispatch_max_rounds'))) {
            $this->escalate($booking, 'No provider accepted after ' . ($number - 1) . ' rounds.');

            return;
        }

        $candidates = $this->candidates($booking, $number);
        if ($candidates->isEmpty()) {
            // nobody (new) to ask: mark any open round finished and send the booking to the operations queue
            $this->escalate($booking, $number === 1 ? 'No eligible provider is available for this slot.' : 'No more eligible providers to offer this job to.');

            return;
        }

        $now = now();
        $window = $now->copy()->addSeconds(max(30, MarketplaceSettings::int('service_offer_window_seconds')));
        $round = DispatchRound::create(['booking_id' => $booking->id, 'round_number' => $number, 'started_at' => $now, 'expires_at' => $window, 'status' => 'open']);
        foreach ($candidates as $p) {
            $offer = DispatchOffer::create(['round_id' => $round->id, 'booking_id' => $booking->id, 'provider_id' => $p->id, 'offered_at' => $now, 'expires_at' => $window]);
            Outbox::emit('DispatchOfferCreated', 'service_dispatch_offer', $offer->id, ['booking_id' => $booking->id, 'provider_id' => $p->id, 'expires_at' => $window->toIso8601String()]);
        }
        if ($booking->needs_ops) {
            $booking->forceFill(['needs_ops' => false, 'ops_reason' => null])->save();
        }
    }

    /** @return Collection<int,ServiceProvider> who to offer to in this round */
    private function candidates(Booking $booking, int $round): Collection
    {
        $offering = $booking->offering;
        $start = $booking->scheduled_at;
        $end = $booking->ends_at;
        $meta = (array) $booking->meta;
        $address = (array) $booking->address_snapshot;
        // skipped: providers who handed the job back, declined it, or let their offer lapse. An offer that was merely
        // withdrawn (someone else accepted, the booking was rescheduled) says nothing about the provider.
        $skip = collect($meta['excluded_providers'] ?? [])
            ->merge($booking->offers()->whereIn('response_status', [OfferStatus::Rejected->value, OfferStatus::Expired->value])->pluck('provider_id'))->unique();

        // the customer picked a provider: ask that one first
        $preferred = $meta['preferred_provider_id'] ?? null;
        if ($booking->dispatch_mode === 'customer_selected' && $preferred) {
            if ($round === 1) {
                $p = ServiceProvider::find($preferred);
                if ($p && ! $skip->contains($p->id) && $p->offersService($offering->id) && $this->availability->isFree($p, $start, $end, $booking->id)) {
                    return collect([$p]);
                }
            }
            if (! $booking->allow_fallback) {
                return collect();
            }
        }

        return $this->availability->eligibleProviders($offering, $address)
            ->reject(fn ($p) => $skip->contains($p->id))
            ->filter(fn ($p) => $this->availability->isFree($p, $start, $end, $booking->id))
            // fewest upcoming jobs first, so work spreads; id keeps the order stable
            ->sortBy(fn ($p) => [SlotReservation::where('provider_id', $p->id)->where('status', 'active')->where('slot_start', '>=', now())->count(), $p->id])
            ->take(max(1, MarketplaceSettings::int('service_dispatch_batch_size')))
            ->values();
    }

    private function escalate(Booking $booking, string $reason): void
    {
        $booking->rounds()->where('status', 'open')->update(['status' => 'exhausted']);
        $booking->forceFill(['needs_ops' => true, 'ops_reason' => mb_substr($reason, 0, 255)])->save();
        $this->state->note($booking, 'Needs the operations team: ' . $reason);
        Outbox::emit('BookingNeedsAttention', 'service_booking', $booking->id, ['reason' => $reason]);
    }

    /** After an offer was rejected or lapsed: if the round has no live offers left, move on. */
    private function advance(Booking $booking): void
    {
        $booking->refresh();
        if ($booking->status !== BookingStatus::Confirmed || $booking->activeAssignment()->exists()) {
            return;
        }
        $live = $booking->offers()->where('response_status', OfferStatus::Offered->value)->where('expires_at', '>', now())->exists();
        if (! $live) {
            $booking->rounds()->where('status', 'open')->update(['status' => 'exhausted']);
            $this->openNextRound($booking);
        }
    }

    // ───────────── provider answers an offer ─────────────

    /** First to accept wins. @throws RuleViolation OFFER_NO_LONGER_AVAILABLE / SLOT_UNAVAILABLE */
    public function accept(DispatchOffer $offer, ?User $actor = null): Booking
    {
        return DB::transaction(function () use ($offer, $actor) {
            $booking = Booking::whereKey($offer->booking_id)->lockForUpdate()->firstOrFail();
            $o = DispatchOffer::whereKey($offer->id)->lockForUpdate()->firstOrFail();

            $gone = fn (string $why) => RuleViolation::coded('OFFER_NO_LONGER_AVAILABLE', $why);
            if ($o->response_status !== OfferStatus::Offered) {
                throw $gone('This offer has already been answered.');
            }
            if ($o->expires_at->lt(now())) {
                throw $gone('This offer has expired.');
            }
            if ($booking->status !== BookingStatus::Confirmed || $booking->activeAssignment()->exists()) {
                throw $gone('Another provider has already taken this job.');
            }
            $provider = ServiceProvider::findOrFail($o->provider_id);
            if (! $provider->offersService($booking->service_catalog_item_id)) {
                throw RuleViolation::of('You can no longer take this service (check that your account and listing are approved).');
            }

            // claims the provider's time; refuses if they have since filled the slot
            $holdsAlready = SlotReservation::where('booking_id', $booking->id)->where('provider_id', $provider->id)->where('status', 'active')->exists();
            if ($holdsAlready) {
                SlotReservation::where('booking_id', $booking->id)->where('status', 'active')->update(['expires_at' => null]);
            } else {
                $this->availability->reserve($provider, $booking->id, $booking->scheduled_at, $booking->ends_at);
            }

            $this->assign($booking, $provider, $actor?->id, $booking->dispatch_mode === 'customer_selected' ? 'customer_choice' : 'offer', accepted: true);

            $o->forceFill(['response_status' => OfferStatus::Accepted, 'responded_at' => now()])->save();
            DispatchOffer::where('round_id', $o->round_id)->where('id', '!=', $o->id)->where('response_status', OfferStatus::Offered->value)
                ->update(['response_status' => OfferStatus::Cancelled->value, 'responded_at' => now(), 'response_reason' => 'Another provider accepted']);
            DispatchRound::whereKey($o->round_id)->update(['status' => 'accepted']);

            $this->state->transition($booking, BookingStatus::ProviderAssigned, 'provider', $actor?->id, 'Offer accepted');
            $this->state->transition($booking, BookingStatus::Accepted, 'provider', $actor?->id, 'Provider accepted');
            Outbox::emit('ProviderAccepted', 'service_booking', $booking->id, ['provider_id' => $provider->id]);
            app(TechnicianAssignmentService::class)->autoAssign($booking->refresh(), $actor);

            return $booking->refresh();
        });
    }

    public function reject(DispatchOffer $offer, ?User $actor = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($offer, $actor, $reason) {
            $booking = Booking::whereKey($offer->booking_id)->lockForUpdate()->firstOrFail();
            $o = DispatchOffer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if ($o->response_status !== OfferStatus::Offered) {
                throw RuleViolation::coded('OFFER_NO_LONGER_AVAILABLE', 'This offer has already been answered.');
            }
            $o->forceFill(['response_status' => OfferStatus::Rejected, 'responded_at' => now(), 'response_reason' => $reason ? mb_substr($reason, 0, 255) : null])->save();
            $this->state->note($booking, 'A provider declined the job' . ($reason ? ': ' . $reason : '') . '.', 'provider', $actor?->id);
            $this->advance($booking);
        });
    }

    // ───────────── assignment (offers, admin, customer choice) ─────────────

    /** Makes $provider the one active assignee of the booking (caller holds the booking lock). */
    private function assign(Booking $booking, ServiceProvider $provider, ?int $by, string $via, bool $accepted = false): BookingAssignment
    {
        try {
            $a = BookingAssignment::create([
                'booking_id' => $booking->id, 'provider_id' => $provider->id, 'assigned_by' => $by, 'assigned_via' => $via,
                'accepted_at' => $accepted ? now() : null, 'status' => 'active', 'is_active' => 1,
            ]);
        } catch (QueryException) {
            // the database allows only one active assignment per booking: someone else got there first
            throw RuleViolation::coded('OFFER_NO_LONGER_AVAILABLE', 'This booking already has a provider.');
        }
        $booking->forceFill(['provider_id' => $provider->id])->save();

        return $a;
    }

    /**
     * Admin: assign or reassign a provider by hand. Allowed until the provider is on the way. Needs a reason, is
     * audited, and by default respects the provider's hours and capacity (overriding those is explicit).
     */
    public function adminAssign(Booking $booking, ServiceProvider $provider, User $admin, string $reason, bool $overrideCapacity = false): Booking
    {
        if (trim($reason) === '') {
            throw RuleViolation::of('A reason is required to assign a provider.');
        }
        if (! $provider->canReceiveWork()) {
            throw RuleViolation::of('That provider is not approved to take work.');
        }
        if (! $provider->listings()->where('service_id', $booking->service_catalog_item_id)->where('is_active', true)->where('approval_status', 'approved')->exists()) {
            throw RuleViolation::of('That provider does not have an approved listing for this service.');
        }

        return DB::transaction(function () use ($booking, $provider, $admin, $reason, $overrideCapacity) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (! in_array($b->status, [BookingStatus::Confirmed, BookingStatus::ProviderAssigned, BookingStatus::Accepted], true)) {
                throw RuleViolation::coded('INVALID_STATE', 'A provider can only be assigned before the job is under way.');
            }
            $previous = $b->activeAssignment;
            $this->releaseAssignment($b, 'Reassigned by admin: ' . $reason);
            if ($b->status !== BookingStatus::Confirmed) {
                $this->state->transition($b, BookingStatus::Confirmed, 'admin', $admin->id, 'Reassigning');
            }
            $this->cancelOpenOffers($b, 'Assigned by admin');

            $this->availability->reserve($provider, $b->id, $b->scheduled_at, $b->ends_at, null, $overrideCapacity);
            $this->assign($b, $provider, $admin->id, 'admin');
            $b->forceFill(['needs_ops' => false, 'ops_reason' => null])->save();
            $this->state->transition($b, BookingStatus::ProviderAssigned, 'admin', $admin->id, 'Assigned by admin: ' . $reason);

            AdminAudit::record($previous ? 'booking.reassigned' : 'booking.assigned', 'service_booking', $b->id,
                $previous ? ['provider_id' => $previous->provider_id] : null, ['provider_id' => $provider->id, 'override_capacity' => $overrideCapacity], $reason, $admin->id);
            Outbox::emit('ProviderAssigned', 'service_booking', $b->id, ['provider_id' => $provider->id, 'by' => 'admin']);

            return $b->refresh();
        });
    }

    /** The assigned provider confirms a job that was assigned to them by an admin. */
    public function acceptAssignment(Booking $booking, ServiceProvider $provider, ?User $actor = null): Booking
    {
        return DB::transaction(function () use ($booking, $provider, $actor) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $a = $b->activeAssignment;
            if ($b->status !== BookingStatus::ProviderAssigned || ! $a || (int) $a->provider_id !== (int) $provider->id) {
                throw RuleViolation::coded('INVALID_STATE', 'There is nothing for you to accept on this booking.');
            }
            $a->forceFill(['accepted_at' => now()])->save();
            $this->state->transition($b, BookingStatus::Accepted, 'provider', $actor?->id, 'Provider accepted');
            Outbox::emit('ProviderAccepted', 'service_booking', $b->id, ['provider_id' => $provider->id]);
            app(TechnicianAssignmentService::class)->autoAssign($b->refresh(), $actor);

            return $b->refresh();
        });
    }

    /**
     * The provider can no longer do the job. The booking goes back to dispatch (that provider is not asked again). Until
     * the provider is on the way; after that only an admin can intervene.
     */
    public function release(Booking $booking, ServiceProvider $provider, ?User $actor, string $reason): Booking
    {
        if (trim($reason) === '') {
            throw RuleViolation::of('Please tell us why you cannot take this job.');
        }

        return DB::transaction(function () use ($booking, $provider, $actor, $reason) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $a = $b->activeAssignment;
            if (! in_array($b->status, [BookingStatus::ProviderAssigned, BookingStatus::Accepted], true) || ! $a || (int) $a->provider_id !== (int) $provider->id) {
                throw RuleViolation::coded('INVALID_STATE', 'This job cannot be handed back now.');
            }
            $this->releaseAssignment($b, 'Provider handed the job back: ' . $reason);
            $meta = (array) $b->meta;
            $meta['excluded_providers'] = array_values(array_unique(array_merge($meta['excluded_providers'] ?? [], [$provider->id])));
            $b->forceFill(['meta' => $meta])->save();
            $this->state->transition($b, BookingStatus::Confirmed, 'provider', $actor?->id, 'Provider handed the job back: ' . $reason);
            Outbox::emit('ProviderReleasedBooking', 'service_booking', $b->id, ['provider_id' => $provider->id]);
            $this->openNextRound($b->refresh());

            return $b->refresh();
        });
    }

    // ───────────── clean-up helpers (also used by cancellation) ─────────────

    public function releaseAssignment(Booking $booking, string $reason): void
    {
        $a = $booking->activeAssignment;
        if ($a) {
            $a->forceFill(['status' => 'released', 'is_active' => null, 'released_reason' => mb_substr($reason, 0, 255), 'released_at' => now()])->save();
        }
        $this->availability->release($booking->id);
        $booking->forceFill(['provider_id' => null, 'technician_id' => null])->save();
    }

    public function cancelOpenOffers(Booking $booking, string $why = 'Booking changed'): void
    {
        DispatchOffer::where('booking_id', $booking->id)->where('response_status', OfferStatus::Offered->value)
            ->update(['response_status' => OfferStatus::Cancelled->value, 'responded_at' => now(), 'response_reason' => $why]);
        DispatchRound::where('booking_id', $booking->id)->where('status', 'open')->update(['status' => 'cancelled']);
    }

    // ───────────── scheduled work (service:tick, every minute) ─────────────

    /** Expires unanswered offers, advances their rounds and lapses unpaid holds. @return array{offers:int,holds:int} */
    public function tick(): array
    {
        $offers = 0;
        $expired = DispatchOffer::where('response_status', OfferStatus::Offered->value)->where('expires_at', '<', now())->pluck('booking_id')->unique();
        foreach ($expired as $bookingId) {
            DB::transaction(function () use ($bookingId, &$offers) {
                $booking = Booking::whereKey($bookingId)->lockForUpdate()->first();
                if (! $booking) {
                    return;
                }
                $offers += DispatchOffer::where('booking_id', $bookingId)->where('response_status', OfferStatus::Offered->value)->where('expires_at', '<', now())
                    ->update(['response_status' => OfferStatus::Expired->value, 'responded_at' => now(), 'response_reason' => 'No answer in time']);
                $this->advance($booking);
            });
        }

        $holds = 0;
        $cutoff = now()->subMinutes(max(1, MarketplaceSettings::int('service_hold_minutes')));
        Booking::where('status', BookingStatus::PendingConfirmation->value)->where('created_at', '<', $cutoff)->pluck('id')->each(function ($id) use (&$holds) {
            DB::transaction(function () use ($id, &$holds) {
                $b = Booking::whereKey($id)->lockForUpdate()->first();
                if ($b && $b->status === BookingStatus::PendingConfirmation) {
                    $this->availability->release($b->id);
                    $this->state->transition($b, BookingStatus::Expired, 'system', null, 'Payment was not completed in time');
                    $holds++;
                }
            });
        });

        return ['offers' => $offers, 'holds' => $holds];
    }
}
