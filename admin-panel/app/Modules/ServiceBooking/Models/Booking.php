<?php

namespace App\Modules\ServiceBooking\Models;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Enums\BookingType;
use App\Modules\ServiceBooking\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A marketplace booking. Backed by the existing `service_bookings` table (the legacy flow keeps working: its rows have
 * engine = 'legacy' and are hidden from this model by a global scope). The status and payment status are enums with
 * explicit transition tables; they are NOT mass-assignable, they only change through BookingStateService.
 */
class Booking extends Model
{
    protected $table = 'service_bookings';

    public const ENGINE = 'marketplace';

    protected $fillable = [
        'user_id', 'service_catalog_item_id', 'address_id', 'address_text', 'latitude', 'longitude', 'notes', 'payment_method',
        'booking_type', 'variant_id', 'package_id', 'scheduled_at', 'ends_at', 'duration_minutes', 'hours',
        'subtotal', 'discount', 'tax', 'total', 'advance_amount', 'tax_inclusive', 'dispatch_mode', 'allow_fallback',
        'address_snapshot', 'policy_snapshot', 'pricing_snapshot',
        // legacy NOT NULL columns, derived from scheduled_at so the old panel can still list these rows
        'scheduled_date', 'slot_start', 'slot_end', 'amount',
    ];

    protected $casts = [
        'status' => BookingStatus::class,
        'payment_status' => PaymentStatus::class,
        'scheduled_at' => 'datetime', 'ends_at' => 'datetime', 'confirmed_at' => 'datetime', 'closed_at' => 'datetime',
        'hours' => 'decimal:2', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2',
        'advance_amount' => 'decimal:2', 'tax_inclusive' => 'boolean', 'allow_fallback' => 'boolean', 'needs_ops' => 'boolean',
        'address_snapshot' => 'array', 'policy_snapshot' => 'array', 'pricing_snapshot' => 'array', 'meta' => 'array',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('marketplace', fn ($q) => $q->where('service_bookings.engine', self::ENGINE));
        static::creating(function (self $b) {
            $b->engine = self::ENGINE;
            $b->uuid ??= (string) Str::uuid();
            $b->booking_number ??= self::nextNumber();
            $b->status ??= BookingStatus::PendingConfirmation;
            $b->payment_status ??= PaymentStatus::Pending;
        });
    }

    public static function nextNumber(): string
    {
        do {
            $n = 'SM' . now()->format('ymd') . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (DB::table('service_bookings')->where('booking_number', $n)->exists());

        return $n;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ServiceOffering::class, 'service_catalog_item_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(BookingEvidence::class, 'booking_id')->orderBy('id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(BookingIssue::class, 'booking_id')->orderByDesc('id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(ServiceTechnician::class, 'technician_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookingItem::class, 'booking_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(BookingAnswer::class, 'booking_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(BookingStatusLog::class, 'booking_id')->orderBy('id');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(DispatchRound::class, 'booking_id')->orderBy('round_number');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(DispatchOffer::class, 'booking_id')->orderBy('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(BookingAssignment::class, 'booking_id')->orderBy('id');
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(BookingAssignment::class, 'booking_id')->where('is_active', 1);
    }

    public function reservation(): HasOne
    {
        return $this->hasOne(SlotReservation::class, 'booking_id')->where('status', 'active');
    }

    public function cancellation(): HasOne
    {
        return $this->hasOne(BookingCancellation::class, 'booking_id');
    }

    public function type(): BookingType
    {
        return BookingType::tryFrom((string) $this->booking_type) ?? BookingType::Fixed;
    }
}
