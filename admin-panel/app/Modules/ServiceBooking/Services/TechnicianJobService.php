<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingArrivalCode;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The technician's steps on a job: set off, arrive, start (with the customer's arrival code). Each step is one
 * status change through BookingStateService, only the assigned technician may take it, and repeating a step that already
 * happened simply returns the job as it is (a retry after a weak connection must not fail).
 */
class TechnicianJobService
{
    public function __construct(private BookingStateService $state)
    {
    }

    public function onTheWay(Booking $booking, ServiceTechnician $tech, User $actor): Booking
    {
        return DB::transaction(function () use ($booking, $tech, $actor) {
            $b = $this->mine($booking, $tech);
            if (in_array($b->status, [BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress], true)) {
                return $b; // already on the way (or further)
            }
            if ($b->status !== BookingStatus::Accepted) {
                throw RuleViolation::coded('INVALID_STATE', 'You can set off only for a job that is ready to start.');
            }
            $window = MarketplaceSettings::int('service_on_the_way_window_minutes');
            $opens = $b->scheduled_at->copy()->subMinutes($window);
            if (now()->lt($opens)) {
                throw RuleViolation::coded('TOO_EARLY', 'It is too early to set off. You can start travelling from ' . $opens->format('h:i A') . ' on ' . $opens->format('d M') . '.');
            }

            $this->state->transition($b, BookingStatus::OnTheWay, 'technician', $actor->id, 'Technician is on the way');
            $this->issueCode($b);
            Outbox::emit('TechnicianOnTheWay', 'service_booking', $b->id, ['technician_id' => $tech->id]);

            return $b->refresh();
        });
    }

    public function arrived(Booking $booking, ServiceTechnician $tech, User $actor): Booking
    {
        return DB::transaction(function () use ($booking, $tech, $actor) {
            $b = $this->mine($booking, $tech);
            if (in_array($b->status, [BookingStatus::Arrived, BookingStatus::InProgress], true)) {
                return $b;
            }
            if ($b->status !== BookingStatus::OnTheWay) {
                throw RuleViolation::coded('INVALID_STATE', 'Set off first, then mark that you have arrived.');
            }
            $this->state->transition($b, BookingStatus::Arrived, 'technician', $actor->id, 'Technician arrived');
            $b->forceFill(['arrived_at' => now()])->save();
            Outbox::emit('TechnicianArrived', 'service_booking', $b->id, ['technician_id' => $tech->id]);

            return $b->refresh();
        });
    }

    /** Work starts only when the customer's arrival code is entered correctly. */
    public function start(Booking $booking, ServiceTechnician $tech, User $actor, string $code): Booking
    {
        // wrong attempts must persist even though the request is refused, so they are counted outside the failing path
        $b = $this->mine($booking, $tech);
        if ($b->status === BookingStatus::InProgress) {
            return $b;
        }
        if ($b->status !== BookingStatus::Arrived) {
            throw RuleViolation::coded('INVALID_STATE', 'Mark that you have arrived before starting the job.');
        }
        $this->checkCode($b, trim($code));

        return DB::transaction(function () use ($b, $tech, $actor) {
            $fresh = Booking::whereKey($b->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === BookingStatus::InProgress) {
                return $fresh;
            }
            $this->state->transition($fresh, BookingStatus::InProgress, 'technician', $actor->id, 'Work started (arrival code verified)');
            $fresh->forceFill(['started_at' => now()])->save();
            Outbox::emit('ServiceStarted', 'service_booking', $fresh->id, ['technician_id' => $tech->id]);

            return $fresh->refresh();
        });
    }

    /** What the customer's app shows while the technician is coming (null once work has started). */
    public function codeForCustomer(Booking $b): ?string
    {
        if (! in_array($b->status, [BookingStatus::OnTheWay, BookingStatus::Arrived], true)) {
            return null;
        }
        $row = BookingArrivalCode::where('booking_id', $b->id)->first();

        return $row ? Crypt::decryptString($row->code_encrypted) : null;
    }

    public function codeLength(): int
    {
        return max(4, min(8, MarketplaceSettings::int('service_arrival_code_length')));
    }

    // ───────────── internals ─────────────

    private function mine(Booking $booking, ServiceTechnician $tech): Booking
    {
        $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
        if ((int) $b->technician_id !== (int) $tech->id) {
            throw RuleViolation::coded('NOT_YOUR_JOB', 'This job is not assigned to you.');
        }

        return $b;
    }

    private function issueCode(Booking $b): void
    {
        $len = $this->codeLength();
        $code = str_pad((string) random_int(0, (10 ** $len) - 1), $len, '0', STR_PAD_LEFT);
        BookingArrivalCode::updateOrCreate(['booking_id' => $b->id], [
            'code_encrypted' => Crypt::encryptString($code),
            'expires_at' => $b->ends_at->copy()->addHours(6),
            'attempts' => 0, 'locked_until' => null, 'verified_at' => null,
        ]);
    }

    private function checkCode(Booking $b, string $entered): void
    {
        $max = max(1, MarketplaceSettings::int('service_arrival_code_max_attempts'));
        $lockMinutes = max(1, MarketplaceSettings::int('service_arrival_code_lock_minutes'));

        // counted under a row lock, and saved before the refusal, so parallel guesses cannot beat the limit
        $outcome = DB::transaction(function () use ($b, $entered, $max, $lockMinutes) {
            $row = BookingArrivalCode::where('booking_id', $b->id)->lockForUpdate()->first();
            if (! $row) {
                return ['error', 'There is no arrival code for this job. Ask the customer to check the app.'];
            }
            if ($row->locked_until && $row->locked_until->isFuture()) {
                return ['locked', $row->locked_until->diffInMinutes(now()) + 1];
            }
            if ($row->expires_at->isPast()) {
                return ['error', 'The arrival code has expired. Contact your service provider.'];
            }
            if (hash_equals(Crypt::decryptString($row->code_encrypted), $entered)) {
                $row->forceFill(['verified_at' => now(), 'attempts' => 0, 'locked_until' => null])->save();

                return ['ok', null];
            }
            $attempts = $row->attempts + 1;
            if ($attempts >= $max) {
                $row->forceFill(['attempts' => 0, 'locked_until' => now()->addMinutes($lockMinutes)])->save();

                return ['locked', $lockMinutes];
            }
            $row->forceFill(['attempts' => $attempts])->save();

            return ['wrong', $max - $attempts];
        });

        match ($outcome[0]) {
            'ok' => null,
            'locked' => throw RuleViolation::coded('ARRIVAL_CODE_LOCKED', "Too many wrong codes. Try again in {$outcome[1]} minute(s)."),
            'wrong' => throw RuleViolation::coded('ARRIVAL_CODE_WRONG', "That code is not right. {$outcome[1]} attempt(s) left."),
            default => throw RuleViolation::coded('ARRIVAL_CODE_INVALID', $outcome[1]),
        };
    }
}
