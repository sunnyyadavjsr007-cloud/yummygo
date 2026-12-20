<?php

namespace App\Modules\ServiceBooking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One use of a coupon on one booking. "Reserved" counts as used; "released" means the booking never went ahead. */
class CouponRedemption extends Model
{
    protected $table = 'service_coupon_redemptions';

    protected $guarded = [];

    protected $casts = ['discount_minor' => 'integer'];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(ServiceCoupon::class, 'coupon_id');
    }
}
