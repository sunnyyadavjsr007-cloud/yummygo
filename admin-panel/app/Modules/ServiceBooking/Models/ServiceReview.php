<?php

namespace App\Modules\ServiceBooking\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's rating of one completed booking. Published unless an admin hides it; a provider can reply once. */
class ServiceReview extends Model
{
    protected $table = 'service_reviews';

    protected $fillable = ['booking_id', 'user_id', 'provider_id', 'technician_id', 'service_id', 'rating', 'technician_rating', 'comment'];

    protected $casts = ['rating' => 'integer', 'technician_rating' => 'integer', 'replied_at' => 'datetime'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /** "Anita K.": enough to feel real, not enough to identify someone. */
    public function displayName(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->customer?->name)) ?: [];
        $first = $parts[0] ?? '';
        $last = count($parts) > 1 ? ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : '';

        return $first !== '' ? $first . $last : 'A customer';
    }
}
