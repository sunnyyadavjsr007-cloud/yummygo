<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\Address;
use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingCancellation;
use App\Modules\ServiceBooking\Models\BookingReschedule;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Creating, confirming, cancelling and rescheduling bookings.
 *
 * Rules that hold here: the price is always recomputed on the server; the slot is claimed inside a locked
 * transaction; the policy, price and address are saved on the booking as snapshots; a repeated request with the same
 * idempotency key returns the first booking instead of making a second.
 */
class BookingService
{
    /** What the customer may cancel on their own; later stages need an admin. */
    private const CUSTOMER_CANCELLABLE = [BookingStatus::PendingConfirmation, BookingStatus::Confirmed, BookingStatus::ProviderAssigned, BookingStatus::Accepted, BookingStatus::OnTheWay];

    private const DEFAULT_POLICY = ['free_cancel_hours' => 24, 'late_cancel_fee_percent' => 0, 'reschedule_allowed' => true, 'reschedule_cutoff_hours' => 4];

    public function __construct(
        private PricingService $pricing,
        private AvailabilityService $availability,
        private BookingStateService $state,
        private DispatchService $dispatch,
        private IdempotencyService $idempotency,
    ) {
    }

    // ───────────── quote ─────────────

    /** Validates the choice and returns the itemised price. Nothing is saved. */
    public function quote(array $in, ?User $customer = null): array
    {
        $offering = $this->offering((int) ($in['service_id'] ?? 0));
        $provider = $this->chosenProvider($offering, $in['provider_id'] ?? null);

        return $this->priced($offering, $in, $provider, $customer)[0];
    }

    /**
     * The itemised price, with the discount code (if any) applied. The code is worked out on the price before the
     * discount, then the whole quote is priced again with that discount so tax follows the discounted amount.
     * @return array{0: array, 1: array|null} the quote and the coupon evaluation
     */
    private function priced(ServiceOffering $offering, array $in, ?ServiceProvider $provider, ?User $customer): array
    {
        $eval = null;
        $quote = $this->pricing->quote($offering, $in, $provider);
        if (trim((string) ($in['coupon_code'] ?? '')) !== '') {
            $eval = app(ServiceCouponService::class)->evaluate($in['coupon_code'], $customer, $offering, Money::toMinor($quote['subtotal']));
            $quote = $this->pricing->quote($offering, $in, $provider, $eval['discount_minor']);
            $quote['coupon'] = ['code' => $eval['coupon']->code, 'title' => $eval['coupon']->title, 'discount' => Money::fromMinor($eval['discount_minor'])];
        }

        return [$quote, $eval];
    }

    // ───────────── create ─────────────

    /** @return array{status:int,body:array,replayed:bool} */
    public function createIdempotent(User $customer, array $in, string $key): array
    {
        return $this->idempotency->run('booking.create', $key, $customer->id, $in, function () use ($customer, $in) {
            $booking = $this->create($customer, $in);

            return ['status' => 201, 'body' => ['booking_id' => $booking->id]];
        });
    }

    public function create(User $customer, array $in): Booking
    {
        $offering = $this->offering((int) ($in['service_id'] ?? 0));
        $provider = $this->chosenProvider($offering, $in['provider_id'] ?? null);
        $address = Address::where('user_id', $customer->id)->find((int) ($in['address_id'] ?? 0));
        if (! $address) {
            throw RuleViolation::coded('ADDRESS_NOT_FOUND', 'Choose one of your saved addresses.');
        }
        $addr = $this->addressSnapshot($address);

        [$quote, $couponEval] = $this->priced($offering, $in, $provider, $customer);
        if (isset($in['expected_total']) && abs((float) $in['expected_total'] - $quote['total']) > 0.009) {
            throw RuleViolation::coded('PRICE_CHANGED', 'The price has changed to ' . \App\Support\Currency::symbol() . number_format($quote['total'], \App\Models\AppSetting::currencyDecimals()) . '. Please review and confirm again.');
        }

        $start = Carbon::parse((string) ($in['scheduled_at'] ?? ''))->setTimezone(MarketplaceSettings::timezone());
        $end = $start->copy()->addMinutes($quote['duration_minutes']);
        $this->availability->validateStart($start);

        if ($provider) {
            if (! $this->availability->covers($provider, $offering, $addr)) {
                throw RuleViolation::coded('NOT_SERVICEABLE', 'This provider does not serve your address.');
            }
        } else {
            $eligible = $this->availability->eligibleProviders($offering, $addr);
            if ($eligible->isEmpty()) {
                throw RuleViolation::coded('NOT_SERVICEABLE', 'We do not have a provider for this service at your address yet.');
            }
            if (! $eligible->contains(fn ($p) => $this->availability->isFree($p, $start, $end))) {
                throw RuleViolation::coded('SLOT_UNAVAILABLE', 'That time is no longer available. Please choose another slot.');
            }
        }

        $method = $this->paymentMethod($in['payment_method'] ?? 'cod');
        $answers = $this->validatedAnswers($offering, (array) ($in['answers'] ?? []));
        $policy = $offering->policy ? $offering->policy->snapshot() : self::DEFAULT_POLICY;

        return DB::transaction(function () use ($customer, $offering, $provider, $address, $addr, $quote, $start, $end, $method, $answers, $policy, $in, $couponEval) {
            $booking = new Booking([
                'user_id' => $customer->id, 'service_catalog_item_id' => $offering->id, 'address_id' => $address->id,
                'address_text' => mb_substr(trim(($address->address ?? '') . ', ' . ($address->city ?? '')), 0, 500),
                'latitude' => $address->latitude, 'longitude' => $address->longitude,
                'notes' => isset($in['notes']) ? mb_substr((string) $in['notes'], 0, 1000) : null,
                'payment_method' => $method, 'booking_type' => $quote['booking_type'],
                'variant_id' => $quote['variant_id'], 'package_id' => $quote['package_id'],
                'scheduled_at' => $start, 'ends_at' => $end, 'duration_minutes' => $quote['duration_minutes'], 'hours' => $quote['hours'],
                'subtotal' => $quote['subtotal'], 'discount' => $quote['discount'], 'tax' => $quote['tax'], 'total' => $quote['total'],
                'advance_amount' => $quote['advance_amount'], 'tax_inclusive' => $quote['tax_inclusive'],
                'dispatch_mode' => $provider ? 'customer_selected' : 'auto', 'allow_fallback' => (bool) ($in['allow_fallback'] ?? true),
                'address_snapshot' => $addr, 'policy_snapshot' => $policy, 'pricing_snapshot' => $quote,
                'scheduled_date' => $start->toDateString(), 'slot_start' => $start->format('H:i:s'), 'slot_end' => $end->format('H:i:s'), 'amount' => $quote['total'],
            ]);
            $booking->forceFill(['meta' => $provider ? ['preferred_provider_id' => $provider->id] : []]);
            $booking->save();

            foreach ($quote['lines'] as $l) {
                $booking->items()->create([
                    'item_type' => $l['type'], 'item_id' => $l['item_id'], 'name_snapshot' => $l['name'], 'quantity' => $l['quantity'],
                    'unit_price' => $l['unit_price'], 'total' => $l['total'], 'snapshot' => $l['snapshot'] ?? null,
                ]);
            }
            foreach ($answers as $a) {
                $booking->answers()->create($a);
            }

            // customer chose a provider: hold that provider's time now (an unpaid online booking lapses if it is not paid in time)
            if ($provider) {
                $hold = $method === 'cod' ? null : now()->addMinutes(max(1, MarketplaceSettings::int('service_hold_minutes')));
                $this->availability->reserve($provider, $booking->id, $start, $end, $hold);
            }

            if ($couponEval) {
                app(ServiceCouponService::class)->redeem($booking, $couponEval);
            }
            $this->state->note($booking, 'Booking created', 'customer', $customer->id);
            Outbox::emit('BookingCreated', 'service_booking', $booking->id, ['customer_id' => $customer->id, 'service_id' => $offering->id, 'total' => $quote['total']]);

            // pay-after-service bookings are confirmed straight away; online ones wait for the verified payment
            if ($method === 'cod') {
                $this->confirm($booking, 'customer', $customer->id, 'Pay after service');
            } elseif (Money::toMinor($quote['total']) === 0) {
                // a code took the whole price off: there is nothing to wait for
                $this->confirm($booking, 'customer', $customer->id, 'Nothing to pay');
            }

            return $booking->refresh();
        });
    }

    /**
     * pending_confirmation -> confirmed, then provider search starts. The payment milestone calls this once a payment
     * is verified; pay-after-service bookings call it at creation.
     */
    public function confirm(Booking $booking, string $actorType = 'system', ?int $actorId = null, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($booking, $actorType, $actorId, $reason) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->state->transition($b, BookingStatus::Confirmed, $actorType, $actorId, $reason ?? 'Booking confirmed');
            // a confirmed booking's held slot no longer lapses
            $b->reservation()->update(['expires_at' => null]);
            Outbox::emit('BookingConfirmed', 'service_booking', $b->id, []);
            $this->dispatch->start($b->refresh());

            return $b->refresh();
        });
    }

    // ───────────── cancel ─────────────

    /**
     * Cancels the booking and records the fee from the policy saved on the booking. Cancelling is not refunding:
     * this stores what is owed back; the refund itself is tracked separately.
     */
    public function cancel(Booking $booking, string $actorType, ?int $actorId, string $reason): Booking
    {
        if (trim($reason) === '' && $actorType !== 'customer') {
            throw RuleViolation::of('A reason is required to cancel on behalf of someone else.');
        }

        $afterCommit = null;
        $result = DB::transaction(function () use ($booking, $actorType, $actorId, $reason, &$afterCommit) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($b->status->isTerminal() || in_array($b->status, [BookingStatus::Completed, BookingStatus::AwaitingCustomerConfirmation], true)) {
                throw RuleViolation::coded('INVALID_STATE', 'This booking can no longer be cancelled.');
            }
            if ($actorType === 'customer' && ! in_array($b->status, self::CUSTOMER_CANCELLABLE, true)) {
                throw RuleViolation::coded('INVALID_STATE', 'The job is already under way. Please contact support to cancel.');
            }

            $policy = (array) $b->policy_snapshot + self::DEFAULT_POLICY;
            $minutesLeft = now()->diffInMinutes($b->scheduled_at, false);
            $total = Money::toMinor($b->total);
            $late = $b->status !== BookingStatus::PendingConfirmation && $minutesLeft < ((int) $policy['free_cancel_hours']) * 60;
            // admin / provider side cancellations are never charged to the customer
            $fee = ($actorType === 'customer' && $late) ? min($total, Money::percent($total, $policy['late_cancel_fee_percent'])) : 0;
            $paid = $b->payment_status->isPaid() ? $total : 0;

            $providerId = $b->provider_id;
            $providerHadAccepted = in_array($b->status, [BookingStatus::Accepted, BookingStatus::OnTheWay, BookingStatus::Arrived], true);
            $cancellation = BookingCancellation::create([
                'booking_id' => $b->id, 'cancelled_by' => $actorId, 'actor_type' => $actorType, 'reason' => mb_substr($reason, 0, 500) ?: null,
                'cancellation_fee' => Money::fromMinor($fee), 'refund_amount' => Money::fromMinor(max(0, $paid - $fee)),
            ]);

            $this->dispatch->cancelOpenOffers($b, 'Booking cancelled');
            $this->dispatch->releaseAssignment($b, 'Booking cancelled');
            $this->state->transition($b, BookingStatus::Cancelled, $actorType, $actorId, $reason ?: 'Cancelled');
            Outbox::emit('BookingCancelled', 'service_booking', $b->id, ['by' => $actorType, 'fee' => Money::fromMinor($fee)]);

            // money goes back after the cancellation is saved: refunding talks to the payment gateway
            $afterCommit = fn () => app(\App\Modules\ServiceBooking\Finance\RefundService::class)->onBookingCancelled($b->refresh(), $cancellation, $providerId, $providerHadAccepted);

            return $b->refresh();
        });
        if ($afterCommit) {
            $afterCommit();
        }

        return $result->refresh();
    }

    // ───────────── reschedule ─────────────

    public function reschedule(Booking $booking, Carbon $newStart, string $actorType, ?int $actorId): Booking
    {
        $newStart = $newStart->copy()->setTimezone(MarketplaceSettings::timezone());

        return DB::transaction(function () use ($booking, $newStart, $actorType, $actorId) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (! in_array($b->status, [BookingStatus::PendingConfirmation, BookingStatus::Confirmed, BookingStatus::ProviderAssigned, BookingStatus::Accepted], true)) {
                throw RuleViolation::coded('INVALID_STATE', 'This booking can no longer be rescheduled.');
            }
            if ($actorType === 'customer') {
                $policy = (array) $b->policy_snapshot + self::DEFAULT_POLICY;
                if (! $policy['reschedule_allowed']) {
                    throw RuleViolation::of('This service cannot be rescheduled.');
                }
                if (now()->diffInMinutes($b->scheduled_at, false) < ((int) $policy['reschedule_cutoff_hours']) * 60) {
                    throw RuleViolation::of('It is too close to the appointment to reschedule. The cut-off is ' . (int) $policy['reschedule_cutoff_hours'] . ' hours before.');
                }
                $this->availability->validateStart($newStart);
            }
            $old = $b->scheduled_at->copy();
            $end = $newStart->copy()->addMinutes((int) $b->duration_minutes);

            $assignment = $b->activeAssignment;
            if ($assignment) {
                $provider = ServiceProvider::findOrFail($assignment->provider_id);
                // the same provider must be free at the new time (this booking's own hold is ignored); a refusal leaves everything as it was
                $this->availability->reserve($provider, $b->id, $newStart, $end, null);
            } elseif ($b->reservation) {
                $this->availability->reserve(ServiceProvider::findOrFail($b->reservation->provider_id), $b->id, $newStart, $end, $b->reservation->expires_at);
            } else {
                $eligible = $this->availability->eligibleProviders($b->offering, (array) $b->address_snapshot);
                if (! $eligible->contains(fn ($p) => $this->availability->isFree($p, $newStart, $end, $b->id))) {
                    throw RuleViolation::coded('SLOT_UNAVAILABLE', 'That time is not available. Please choose another slot.');
                }
            }

            $b->forceFill([
                'scheduled_at' => $newStart, 'ends_at' => $end,
                'scheduled_date' => $newStart->toDateString(), 'slot_start' => $newStart->format('H:i:s'), 'slot_end' => $end->format('H:i:s'),
            ])->save();
            BookingReschedule::create(['booking_id' => $b->id, 'old_start' => $old, 'new_start' => $newStart, 'requested_by' => $actorId, 'actor_type' => $actorType, 'status' => 'applied']);
            $this->state->note($b, 'Rescheduled from ' . $old->format('d M H:i') . ' to ' . $newStart->format('d M H:i'), $actorType, $actorId);
            Outbox::emit('BookingRescheduled', 'service_booking', $b->id, ['from' => $old->toIso8601String(), 'to' => $newStart->toIso8601String()]);

            app(TechnicianAssignmentService::class)->recheckAfterReschedule($b->refresh());

            // nobody has accepted yet: the offers were for the old time, so ask again for the new one
            if (! $assignment && $b->status === BookingStatus::Confirmed) {
                $this->dispatch->cancelOpenOffers($b, 'Booking rescheduled');
                $b->forceFill(['needs_ops' => false, 'ops_reason' => null])->save();
                $this->dispatch->start($b->refresh());
            }

            return $b->refresh();
        });
    }

    // ───────────── helpers ─────────────

    private function offering(int $id): ServiceOffering
    {
        $o = ServiceOffering::visibleToCustomers()->with('policy')->find($id);
        if (! $o) {
            throw RuleViolation::coded('SERVICE_NOT_AVAILABLE', 'This service is not available.');
        }

        return $o;
    }

    private function chosenProvider(ServiceOffering $offering, mixed $providerId): ?ServiceProvider
    {
        if (empty($providerId)) {
            return null;
        }
        $p = ServiceProvider::find((int) $providerId);
        if (! $p || ! $p->offersService($offering->id)) {
            throw RuleViolation::coded('PROVIDER_NOT_AVAILABLE', 'That provider does not offer this service.');
        }

        return $p;
    }

    private function paymentMethod(mixed $m): string
    {
        $m = in_array($m, ['cod', 'online'], true) ? $m : 'cod';
        if ($m === 'cod' && ! MarketplaceSettings::bool('service_cod_enabled')) {
            throw RuleViolation::coded('PAYMENT_METHOD_NOT_ALLOWED', 'Pay-after-service is not available. Please pay online.');
        }

        return $m;
    }

    private function addressSnapshot(Address $a): array
    {
        return [
            'id' => $a->id, 'name' => $a->name, 'address' => $a->address, 'city' => $a->city, 'state' => $a->state,
            'pincode' => $a->pincode, 'phone' => $a->phone, 'latitude' => $a->latitude, 'longitude' => $a->longitude,
        ];
    }

    /**
     * Checks the customer's answers against the service's questions (known ids only, required ones present, values of
     * the right type, choices from the allowed options) and returns rows to store with the question text saved.
     *
     * @return list<array{question_id:int,question_snapshot:string,answer:string}>
     */
    public function validatedAnswers(ServiceOffering $offering, array $given): array
    {
        $offering->loadMissing('questions.options');
        $byId = collect($given)->filter(fn ($a) => is_array($a) && isset($a['question_id']))->keyBy(fn ($a) => (int) $a['question_id']);
        $known = $offering->questions->keyBy('id');
        foreach ($byId->keys() as $qid) {
            if (! $known->has($qid)) {
                throw RuleViolation::of('One of the answers does not belong to this service.');
            }
        }

        $rows = [];
        foreach ($offering->questions as $q) {
            $raw = $byId->get($q->id)['answer'] ?? null;
            $empty = $raw === null || $raw === '' || $raw === [];
            if ($empty) {
                if ($q->is_required) {
                    throw RuleViolation::of('Please answer: ' . $q->question);
                }
                continue;
            }
            $allowed = $q->options->pluck('option_value')->all();
            $value = match ($q->question_type) {
                'number' => is_numeric($raw) ? (string) $raw : throw RuleViolation::of('Please enter a number for: ' . $q->question),
                'boolean' => in_array($raw, [true, false, 1, 0, '1', '0', 'true', 'false', 'yes', 'no'], true) ? (in_array($raw, [true, 1, '1', 'true', 'yes'], true) ? 'yes' : 'no') : throw RuleViolation::of('Please answer yes or no: ' . $q->question),
                'select' => in_array((string) $raw, $allowed, true) ? (string) $raw : throw RuleViolation::of('Choose one of the options for: ' . $q->question),
                'multiselect' => (function () use ($raw, $allowed, $q) {
                    $list = (array) $raw;
                    foreach ($list as $v) {
                        if (! in_array((string) $v, $allowed, true)) {
                            throw RuleViolation::of('Choose from the listed options for: ' . $q->question);
                        }
                    }

                    return implode(', ', array_map('strval', $list));
                })(),
                default => mb_substr(trim((string) $raw), 0, 1000),
            };
            $rows[] = ['question_id' => $q->id, 'question_snapshot' => mb_substr($q->question, 0, 255), 'answer' => $value];
        }

        return $rows;
    }
}
