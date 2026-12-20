<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A discount code for service bookings. The code is always kept in capitals. */
class ServiceCoupon extends Model
{
    protected $table = 'service_coupons';

    protected $fillable = [
        'code', 'title', 'description', 'discount_type', 'value', 'max_discount_minor', 'min_order_minor', 'starts_at', 'ends_at',
        'usage_limit', 'per_user_limit', 'first_booking_only', 'funded_by', 'service_ids', 'is_active',
    ];

    protected $casts = [
        'value' => 'float', 'max_discount_minor' => 'integer', 'min_order_minor' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
        'usage_limit' => 'integer', 'per_user_limit' => 'integer', 'first_booking_only' => 'boolean', 'service_ids' => 'array', 'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(fn (self $c) => $c->code = strtoupper(trim((string) $c->code)));
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class, 'coupon_id');
    }

    public function usedCount(): int
    {
        return $this->redemptions()->where('status', 'reserved')->count();
    }
}
