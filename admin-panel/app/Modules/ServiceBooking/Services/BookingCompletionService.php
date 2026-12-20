<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingIssue;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The end of a job, and what can go wrong with it:
 *  - the technician asks to finish (photo of the finished work, short summary);
 *  - the customer confirms (or it confirms itself after a while), or disputes it;
 *  - either side can report a no-show once the agreed wait has passed;
 *  - an admin resolves every dispute and no-show, with a note.
 * Every move goes through BookingStateService, so it is logged and emits an outbox event (payments in M6 listen for it).
 */
class BookingCompletionService
{
    public function __construct(private BookingStateService $state, private EvidenceService $evidence, private DispatchService $dispatch)
    {
    }

    // ───────────── technician finishes ─────────────

    public function requestCompletion(Booking $booking, ServiceTechnician $tech, User $actor, string $summary): Booking
    {
        return DB::transaction(function () use ($booking, $tech, $actor, $summary) {
            $b = $this->lock($booking);
            if ((int) $b->technician_id !== (int) $tech->id) {
                throw RuleViolation::coded('NOT_YOUR_JOB', 'This job is not assigned to you.');
            }
            if (in_array($b->status, [BookingStatus::AwaitingCustomerConfirmation, BookingStatus::Completed], true)) {
                return $b; // already finished: a retry changes nothing
            }
            if ($b->status !== BookingStatus::InProgress) {
                throw RuleViolation::coded('INVALID_STATE', 'Start the job before finishing it.');
            }
            if (trim($summary) === '') {
                throw RuleViolation::of('Write a short note of the work you did.');
            }
            if (MarketplaceSettings::bool('service_completion_requires_photo') && ! $this->evidence->hasAfterPhoto($b)) {
                throw RuleViolation::coded('PHOTO_REQUIRED', 'Add a photo of the finished work first.');
            }

            $meta = (array) $b->meta;
            $meta['completion_summary'] = mb_substr(trim($summary), 0, 1000);
            $meta['completion_requested_at'] = now()->toIso8601String();
            $b->forceFill(['meta' => $meta])->save();
            $this->state->transition($b, BookingStatus::AwaitingCustomerConfirmation, 'technician', $actor->id, 'Technician finished the work');
            Outbox::emit('ServiceCompletionRequested', 'service_booking', $b->id, ['technician_id' => $tech->id]);

            return $b->refresh();
        });
    }

    // ───────────── customer confirms or disputes ─────────────

    public function confirm(Booking $booking, string $actorType = 'customer', ?int $actorId = null): Booking
    {
        return DB::transaction(function () use ($booking, $actorType, $actorId) {
            $b = $this->lock($booking);
            if ($b->status === BookingStatus::Completed) {
                return $b;
            }
            if ($b->status !== BookingStatus::AwaitingCustomerConfirmation) {
                throw RuleViolation::coded('INVALID_STATE', 'There is nothing to confirm on this booking yet.');
            }
            $this->complete($b, $actorType, $actorId, $actorType === 'system' ? 'Confirmed automatically (no answer from the customer)' : 'Customer confirmed the work');

            return $b->refresh();
        });
    }

    public function dispute(Booking $booking, User $customer, string $reason): Booking
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw RuleViolation::of('Please tell us what went wrong (at least a few words).');
        }

        return DB::transaction(function () use ($booking, $customer, $reason) {
            $b = $this->lock($booking);
            if ((int) $b->user_id !== (int) $customer->id) {
                throw RuleViolation::coded('NOT_YOUR_JOB', 'This is not your booking.');
            }
            if ($b->status === BookingStatus::Disputed) {
                return $b; // already raised
            }
            $window = max(1, MarketplaceSettings::int('service_dispute_window_hours'));
            $open = $b->status === BookingStatus::AwaitingCustomerConfirmation
                || ($b->status === BookingStatus::Completed && $b->completed_at && Carbon::parse($b->completed_at)->gt(now()->subHours($window)));
            if (! $open) {
                throw RuleViolation::coded('INVALID_STATE', $b->status === BookingStatus::Completed
                    ? "The {$window}-hour window to report a problem has passed. Please contact support."
                    : 'You can report a problem once the work has been finished.');
            }

            $this->state->transition($b, BookingStatus::Disputed, 'customer', $customer->id, 'Customer reported a problem: ' . mb_substr(trim($reason), 0, 300));
            $this->raise($b, 'dispute', 'customer', $customer->id, $reason, 'Customer dispute');

            return $b->refresh();
        });
    }

    // ───────────── no-shows ─────────────

    /** The technician is at the door and the customer is not there (after the agreed wait). */
    public function reportCustomerNoShow(Booking $booking, ServiceTechnician $tech, User $actor, string $reason): Booking
    {
        return DB::transaction(function () use ($booking, $tech, $actor, $reason) {
            $b = $this->lock($booking);
            if ((int) $b->technician_id !== (int) $tech->id) {
                throw RuleViolation::coded('NOT_YOUR_JOB', 'This job is not assigned to you.');
            }
            if ($b->status === BookingStatus::NoShow) {
                return $b;
            }
            if ($b->status !== BookingStatus::Arrived) {
                throw RuleViolation::coded('INVALID_STATE', 'You can report a no-show only after marking that you have arrived.');
            }
            $this->assertWaited($b);
            $this->state->transition($b, BookingStatus::NoShow, 'technician', $actor->id, 'Customer not available: ' . mb_substr(trim($reason), 0, 300));
            $this->raise($b, 'customer_no_show', 'technician', $actor->id, $reason ?: 'Customer not available', 'Customer no-show reported');

            return $b->refresh();
        });
    }

    /** Nobody came (after the agreed wait past the start time). */
    public function reportProviderNoShow(Booking $booking, User $customer, string $reason): Booking
    {
        return DB::transaction(function () use ($booking, $customer, $reason) {
            $b = $this->lock($booking);
            if ((int) $b->user_id !== (int) $customer->id) {
                throw RuleViolation::coded('NOT_YOUR_JOB', 'This is not your booking.');
            }
            if ($b->status === BookingStatus::NoShow) {
                return $b;
            }
            if (! in_array($b->status, [BookingStatus::Accepted, BookingStatus::OnTheWay], true)) {
                throw RuleViolation::coded('INVALID_STATE', 'A no-show can be reported only while you are waiting for the professional.');
            }
            $this->assertWaited($b);
            $this->state->transition($b, BookingStatus::NoShow, 'customer', $customer->id, 'Professional did not arrive: ' . mb_substr(trim($reason), 0, 300));
            $this->raise($b, 'provider_no_show', 'customer', $customer->id, $reason ?: 'Professional did not arrive', 'Provider no-show reported');
            $this->dispatch->releaseAssignment($b, 'Provider did not arrive');
            $b->forceFill(['technician_id' => null])->save();

            return $b->refresh();
        });
    }

    // ───────────── admin ─────────────

    /** @param 'complete'|'cancel'|'close' $outcome */
    public function resolve(BookingIssue $issue, User $admin, string $outcome, string $note): BookingIssue
    {
        if (trim($note) === '') {
            throw RuleViolation::of('A note is required to resolve this.');
        }
        $target = ['complete' => BookingStatus::Completed, 'cancel' => BookingStatus::Cancelled, 'close' => BookingStatus::Closed][$outcome] ?? null;
        if (! $target) {
            throw RuleViolation::of('Choose how to resolve it.');
        }

        $refundAfter = null;
        $resolved = DB::transaction(function () use ($issue, $admin, $outcome, $note, $target, &$refundAfter) {
            $i = BookingIssue::whereKey($issue->id)->lockForUpdate()->firstOrFail();
            if (! $i->isOpen()) {
                throw RuleViolation::coded('INVALID_STATE', 'This has already been resolved.');
            }
            $b = $this->lock(Booking::findOrFail($i->booking_id));
            if (! $b->status->canTransitionTo($target)) {
                throw RuleViolation::coded('INVALID_STATE', "A booking that is \"{$b->status->value}\" cannot be resolved as \"{$outcome}\".");
            }
            if ($target === BookingStatus::Completed) {
                $this->complete($b, 'admin', $admin->id, 'Resolved by admin: ' . $note);
            } else {
                $this->state->transition($b, $target, 'admin', $admin->id, 'Resolved by admin: ' . $note);
                $this->dispatch->releaseAssignment($b, 'Resolved by admin');
            }
            $b->forceFill(['needs_ops' => false, 'ops_reason' => null])->save();
            $i->forceFill(['status' => 'resolved', 'resolution' => $outcome, 'resolution_note' => mb_substr($note, 0, 1000), 'resolved_by' => $admin->id, 'resolved_at' => now()])->save();
            AdminAudit::record('booking.issue_resolved', 'service_booking', $b->id, ['issue' => $i->type], ['outcome' => $outcome], $note, $admin->id);

            // the customer gets everything back when the provider did not come, or when a disputed booking is cancelled
            if (($i->type === 'provider_no_show' && in_array($outcome, ['close', 'cancel'], true)) || ($i->type === 'dispute' && $outcome === 'cancel')) {
                $refundAfter = fn () => app(\App\Modules\ServiceBooking\Finance\RefundService::class)->request($b->refresh(), PHP_INT_MAX, 'Resolved in the customer\'s favour: ' . mb_substr($note, 0, 150), 'admin', $admin->id, 'resolve-' . $i->id);
            }

            return $i->refresh();
        });
        if ($refundAfter) {
            $refundAfter();
        }

        return $resolved;
    }

    // ───────────── scheduled ─────────────

    /** Confirms finished work the customer never answered. @return int how many */
    public function autoConfirmDue(): int
    {
        $hours = max(1, MarketplaceSettings::int('service_auto_confirm_hours'));
        $count = 0;
        foreach (Booking::where('status', BookingStatus::AwaitingCustomerConfirmation->value)->get() as $b) {
            $asked = ((array) $b->meta)['completion_requested_at'] ?? null;
            if ($asked && Carbon::parse($asked)->lte(now()->subHours($hours))) {
                try {
                    $this->confirm($b, 'system');
                    $count++;
                } catch (RuleViolation) {
                    // moved on in the meantime (disputed, resolved): leave it
                }
            }
        }

        return $count;
    }

    // ───────────── internals ─────────────

    private function lock(Booking $b): Booking
    {
        return Booking::whereKey($b->id)->lockForUpdate()->firstOrFail();
    }

    private function complete(Booking $b, string $actorType, ?int $actorId, string $why): void
    {
        $this->state->transition($b, BookingStatus::Completed, $actorType, $actorId, $why);
        $b->forceFill(['completed_at' => now()])->save();
        // the work is done: the provider's time is free again, and the technician has one more job to their name
        app(AvailabilityService::class)->release($b->id);
        if ($b->technician_id) {
            ServiceTechnician::whereKey($b->technician_id)->increment('jobs_completed');
        }
        Outbox::emit('BookingCompleted', 'service_booking', $b->id, ['by' => $actorType, 'provider_id' => $b->provider_id, 'technician_id' => $b->technician_id]);
        app(\App\Modules\ServiceBooking\Finance\SettlementService::class)->onCompleted($b->refresh());
    }

    private function raise(Booking $b, string $type, string $by, ?int $byId, string $reason, string $opsReason): void
    {
        BookingIssue::create(['booking_id' => $b->id, 'type' => $type, 'raised_by_type' => $by, 'raised_by' => $byId, 'reason' => mb_substr(trim($reason), 0, 1000), 'status' => 'open']);
        $b->forceFill(['needs_ops' => true, 'ops_reason' => $opsReason])->save();
        Outbox::emit('BookingIssueRaised', 'service_booking', $b->id, ['type' => $type]);
    }

    private function assertWaited(Booking $b): void
    {
        $wait = max(1, MarketplaceSettings::int('service_no_show_wait_minutes'));
        $earliest = $b->scheduled_at->copy()->addMinutes($wait);
        if (now()->lt($earliest)) {
            throw RuleViolation::coded('TOO_EARLY', "A no-show can be reported {$wait} minutes after the start time (from " . $earliest->format('h:i A') . ').');
        }
    }
}
