<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceReview;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Outbox;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Ratings and reviews. Only the customer of a COMPLETED booking can review it, once, within a time limit. Ratings
 * shown on provider, technician and service cards are always worked out from published reviews, never typed in.
 */
class ReviewService
{
    public function canReview(Booking $b): bool
    {
        return in_array($b->status, [BookingStatus::Completed, BookingStatus::Closed], true)
            && $b->provider_id
            && ! ServiceReview::where('booking_id', $b->id)->exists()
            && $b->completed_at && \Carbon\Carbon::parse($b->completed_at)->gt(now()->subDays(max(1, MarketplaceSettings::int('service_review_window_days'))));
    }

    public function submit(Booking $booking, User $customer, int $rating, ?int $technicianRating = null, ?string $comment = null): ServiceReview
    {
        if ($rating < 1 || $rating > 5 || ($technicianRating !== null && ($technicianRating < 1 || $technicianRating > 5))) {
            throw RuleViolation::of('Choose a rating from 1 to 5 stars.');
        }

        return DB::transaction(function () use ($booking, $customer, $rating, $technicianRating, $comment) {
            $b = Booking::where('user_id', $customer->id)->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($existing = ServiceReview::where('booking_id', $b->id)->first()) {
                throw RuleViolation::coded('ALREADY_REVIEWED', 'You have already reviewed this booking.');
            }
            if (! in_array($b->status, [BookingStatus::Completed, BookingStatus::Closed], true) || ! $b->provider_id) {
                throw RuleViolation::coded('INVALID_STATE', 'You can review a booking once it is completed.');
            }
            $days = max(1, MarketplaceSettings::int('service_review_window_days'));
            if (! $b->completed_at || \Carbon\Carbon::parse($b->completed_at)->lte(now()->subDays($days))) {
                throw RuleViolation::coded('INVALID_STATE', "Reviews can be added within {$days} days of the job.");
            }

            $review = ServiceReview::create([
                'booking_id' => $b->id, 'user_id' => $customer->id, 'provider_id' => $b->provider_id, 'technician_id' => $b->technician_id,
                'service_id' => $b->service_catalog_item_id, 'rating' => $rating, 'technician_rating' => $b->technician_id ? $technicianRating : null,
                'comment' => $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, 1000) : null,
            ]);
            $this->recompute($review);
            Outbox::emit('ReviewSubmitted', 'service_booking', $b->id, ['review_id' => $review->id, 'rating' => $rating]);

            return $review;
        });
    }

    /** The provider answers a review. One reply, which they can edit. */
    public function reply(ServiceReview $review, ServiceProvider $provider, string $text): ServiceReview
    {
        if ((int) $review->provider_id !== (int) $provider->id) {
            throw RuleViolation::coded('NOT_YOUR_JOB', 'That is not a review of your work.');
        }
        $text = trim($text);
        if (mb_strlen($text) < 2) {
            throw RuleViolation::of('Write a short reply.');
        }
        $review->forceFill(['provider_reply' => mb_substr($text, 0, 500), 'replied_at' => now()])->save();

        return $review->refresh();
    }

    /** An admin hides or restores a review (abuse, personal details). Ratings follow. */
    public function moderate(ServiceReview $review, User $admin, string $status, string $note): ServiceReview
    {
        if (! in_array($status, ['published', 'hidden'], true) || ($status === 'hidden' && trim($note) === '')) {
            throw RuleViolation::of('A reason is required to hide a review.');
        }
        DB::transaction(function () use ($review, $admin, $status, $note) {
            $review->forceFill(['status' => $status, 'moderated_by' => $admin->id, 'moderation_note' => mb_substr($note, 0, 255)])->save();
            $this->recompute($review);
            AdminAudit::record('review.' . $status, 'service_review', $review->id, null, null, $note, $admin->id);
        });

        return $review->refresh();
    }

    /** Ratings on cards come only from published reviews. */
    public function recompute(ServiceReview $review): void
    {
        $published = fn () => ServiceReview::where('status', 'published');

        $p = $published()->where('provider_id', $review->provider_id);
        ServiceProvider::whereKey($review->provider_id)->update(['rating_avg' => $p->count() ? round((float) $p->avg('rating'), 2) : null, 'rating_count' => $p->count()]);

        if ($review->technician_id) {
            $t = $published()->where('technician_id', $review->technician_id)->whereNotNull('technician_rating');
            ServiceTechnician::whereKey($review->technician_id)->update(['rating' => $t->count() ? round((float) $t->avg('technician_rating'), 2) : null]);
        }

        $s = $published()->where('service_id', $review->service_id);
        DB::table('service_catalog_items')->where('id', $review->service_id)->update(['reviews_count' => $s->count()] + ($s->count() ? ['rating' => round((float) $s->avg('rating'), 2)] : []));
    }
}
