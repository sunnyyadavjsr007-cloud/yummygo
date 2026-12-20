<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\CouponRedemption;
use App\Modules\ServiceBooking\Models\ServiceCoupon;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Discount codes. The server decides everything: whether the code is valid for this customer and service, and how
 * much it takes off. The app can only send a code. A code is "used" from the moment a booking holds it and is given
 * back if that booking never happens (cancelled, lapsed, rejected).
 */
class ServiceCouponService
{
    /**
     * @return array{coupon: ServiceCoupon, discount_minor: int, funded_by: string}|null null when no code was given
     * @throws RuleViolation COUPON_INVALID with a reason the customer can act on
     */
    public function evaluate(?string $code, ?User $user, ServiceOffering $offering, int $subtotalMinor): ?array
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }
        $bad = fn (string $why) => RuleViolation::coded('COUPON_INVALID', $why);

        if (! $user) {
            throw $bad('Sign in to use a code.');
        }
        $c = ServiceCoupon::where('code', $code)->first();
        if (! $c) {
            throw $bad('That code is not valid.');
        }
        if (! $c->is_active) {
            throw $bad('That code is no longer active.');
        }
        if ($c->starts_at && $c->starts_at->isFuture()) {
            throw $bad('That code is not active yet.');
        }
        if ($c->ends_at && $c->ends_at->isPast()) {
            throw $bad('That code has expired.');
        }
        if (! empty($c->service_ids) && ! in_array($offering->id, array_map('intval', $c->service_ids), true)) {
            throw $bad('That code does not apply to this service.');
        }
        if ($subtotalMinor < (int) $c->min_order_minor) {
            throw $bad('Spend at least ' . \App\Support\Currency::symbol() . number_format(Money::fromMinor((int) $c->min_order_minor), \App\Models\AppSetting::currencyDecimals()) . ' to use that code.');
        }
        if ($c->usage_limit !== null && $c->usedCount() >= $c->usage_limit) {
            throw $bad('That code has been fully used.');
        }
        if ($c->redemptions()->where('user_id', $user->id)->where('status', 'reserved')->count() >= max(1, (int) $c->per_user_limit)) {
            throw $bad('You have already used that code.');
        }
        if ($c->first_booking_only && Booking::where('user_id', $user->id)->whereNotIn('status', ['cancelled', 'expired', 'failed', 'rejected'])->exists()) {
            throw $bad('That code is for your first booking only.');
        }

        $discount = $c->discount_type === 'percent' ? Money::percent($subtotalMinor, $c->value) : Money::toMinor($c->value);
        if ($c->max_discount_minor !== null) {
            $discount = min($discount, (int) $c->max_discount_minor);
        }
        $discount = min($discount, $subtotalMinor);
        if ($discount <= 0) {
            throw $bad('That code does not give a discount on this booking.');
        }

        return ['coupon' => $c, 'discount_minor' => $discount, 'funded_by' => $c->funded_by === 'provider' ? 'provider' : 'platform'];
    }

    /** Holds the code for a booking (inside the booking's transaction). The limits are checked again under a lock. */
    public function redeem(Booking $booking, array $evaluation): void
    {
        /** @var ServiceCoupon $c */
        $c = ServiceCoupon::whereKey($evaluation['coupon']->id)->lockForUpdate()->firstOrFail();
        if ($c->usage_limit !== null && $c->usedCount() >= $c->usage_limit) {
            throw RuleViolation::coded('COUPON_INVALID', 'That code has been fully used.');
        }
        if ($c->redemptions()->where('user_id', $booking->user_id)->where('status', 'reserved')->count() >= max(1, (int) $c->per_user_limit)) {
            throw RuleViolation::coded('COUPON_INVALID', 'You have already used that code.');
        }
        CouponRedemption::create(['coupon_id' => $c->id, 'user_id' => $booking->user_id, 'booking_id' => $booking->id, 'discount_minor' => $evaluation['discount_minor'], 'status' => 'reserved']);
        $meta = (array) $booking->meta;
        $meta['coupon'] = ['code' => $c->code, 'title' => $c->title, 'funded_by' => $evaluation['funded_by'], 'discount_minor' => $evaluation['discount_minor']];
        $booking->forceFill(['meta' => $meta])->save();
    }

    /** The booking never happened: the customer can use the code again. */
    public function release(Booking $booking): void
    {
        CouponRedemption::where('booking_id', $booking->id)->where('status', 'reserved')->update(['status' => 'released']);
    }
}
