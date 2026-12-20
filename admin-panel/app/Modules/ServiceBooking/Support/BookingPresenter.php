<?php

namespace App\Modules\ServiceBooking\Support;

use App\Modules\ServiceBooking\Enums\BookingStatus;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\DispatchOffer;

/** Turns a booking into the JSON each audience may see. Customers and providers never see each other's private data. */
final class BookingPresenter
{
    private const CUSTOMER_CANCELLABLE = ['pending_confirmation', 'confirmed', 'provider_assigned', 'accepted', 'on_the_way'];
    private const RESCHEDULABLE = ['pending_confirmation', 'confirmed', 'provider_assigned', 'accepted'];

    /** What the customer sees. */
    public static function forCustomer(Booking $b, bool $detail = true): array
    {
        $b->loadMissing(['offering:id,name,booking_type', 'provider:id,display_name,provider_type,photo']);
        $status = $b->status->value;
        $policy = (array) $b->policy_snapshot;

        $out = [
            'id' => $b->id,
            'uuid' => $b->uuid,
            'booking_number' => $b->booking_number,
            'status' => $status,
            'payment_status' => $b->payment_status->value,
            'service' => ['id' => $b->service_catalog_item_id, 'name' => $b->offering?->name, 'booking_type' => $b->booking_type],
            'scheduled_at' => $b->scheduled_at?->toIso8601String(),
            'ends_at' => $b->ends_at?->toIso8601String(),
            'total' => (float) $b->total,
            'payment_method' => $b->payment_method,
            // the provider is shown once one has actually been assigned
            'provider' => $b->provider && $b->activeAssignment ? ['id' => $b->provider->id, 'name' => $b->provider->display_name, 'type' => $b->provider->provider_type, 'photo' => $b->provider->photo_url] : null,
            'technician' => $b->technician_id && $b->technician && in_array($status, ['accepted', 'on_the_way', 'arrived', 'in_progress', 'awaiting_customer_confirmation', 'completed', 'closed'], true)
                ? ['id' => $b->technician->id, 'name' => $b->technician->name, 'photo' => $b->technician->photo] : null,
            'can_cancel' => in_array($status, self::CUSTOMER_CANCELLABLE, true),
            'can_reschedule' => in_array($status, self::RESCHEDULABLE, true) && ($policy['reschedule_allowed'] ?? true),
        ];
        if (! $detail) {
            return $out;
        }

        $codes = app(\App\Modules\ServiceBooking\Services\TechnicianJobService::class);

        return $out + [
            // shown to the customer only: they read it out to the technician on arrival
            'arrival_code' => $codes->codeForCustomer($b),
            'arrival_code_length' => $codes->codeLength(),
            'payment' => self::payment($b),
            'can_review' => app(\App\Modules\ServiceBooking\Services\ReviewService::class)->canReview($b),
            'review' => ($rv = \App\Modules\ServiceBooking\Models\ServiceReview::where('booking_id', $b->id)->first()) ? ['rating' => $rv->rating, 'technician_rating' => $rv->technician_rating, 'comment' => $rv->comment, 'reply' => $rv->provider_reply] : null,
            'completion_summary' => ((array) $b->meta)['completion_summary'] ?? null,
            'evidence' => self::evidence($b, '/api/v1/service/bookings/' . $b->id . '/evidence/'),
            'can_confirm_completion' => $b->status === BookingStatus::AwaitingCustomerConfirmation,
            'can_dispute' => $b->status === BookingStatus::AwaitingCustomerConfirmation
                || ($b->status === BookingStatus::Completed && $b->completed_at && \Carbon\Carbon::parse($b->completed_at)->gt(now()->subHours(max(1, \App\Modules\ServiceBooking\Support\MarketplaceSettings::int('service_dispute_window_hours'))))),
            'can_report_no_show' => in_array($b->status, [BookingStatus::Accepted, BookingStatus::OnTheWay], true) && self::waited($b),
            'address' => collect($b->address_snapshot)->only(['name', 'address', 'city', 'state', 'pincode'])->all(),
            'notes' => $b->notes,
            'pricing' => [
                'subtotal' => (float) $b->subtotal, 'discount' => (float) $b->discount, 'tax' => (float) $b->tax, 'total' => (float) $b->total,
                'tax_inclusive' => (bool) $b->tax_inclusive, 'advance_amount' => (float) $b->advance_amount,
            ],
            'items' => $b->items->map(fn ($i) => ['type' => $i->item_type, 'name' => $i->name_snapshot, 'quantity' => (float) $i->quantity, 'unit_price' => (float) $i->unit_price, 'total' => (float) $i->total])->values()->all(),
            'answers' => $b->answers->map(fn ($a) => ['question' => $a->question_snapshot, 'answer' => $a->answer])->values()->all(),
            'policy' => $policy ?: null,
            // the timeline shows what happened and when, not internal reasons
            'timeline' => $b->logs()->get()->filter(fn ($l) => $l->from_status !== $l->to_status)->map(fn ($l) => ['status' => $l->to_status, 'at' => $l->created_at->toIso8601String(), 'by' => $l->actor_type])->values()->all(),
            'cancellation' => $b->cancellation ? ['fee' => (float) $b->cancellation->cancellation_fee, 'refund_amount' => (float) $b->cancellation->refund_amount, 'by' => $b->cancellation->actor_type, 'reason' => $b->cancellation->actor_type === 'customer' ? $b->cancellation->reason : null] : null,
        ];
    }

    /** What a provider sees of an OFFER: enough to decide, but not the customer's exact address or contact details. */
    public static function offerForProvider(DispatchOffer $o): array
    {
        $b = $o->booking;
        $b->loadMissing('offering:id,name,booking_type');
        $addr = (array) $b->address_snapshot;

        return [
            'offer_id' => $o->id,
            'booking_id' => $b->id,
            'expires_at' => $o->expires_at->toIso8601String(),
            'service' => ['id' => $b->service_catalog_item_id, 'name' => $b->offering?->name, 'booking_type' => $b->booking_type],
            'scheduled_at' => $b->scheduled_at->toIso8601String(),
            'ends_at' => $b->ends_at->toIso8601String(),
            'area' => ['city' => $addr['city'] ?? null, 'pincode' => $addr['pincode'] ?? null],
            'total' => (float) $b->total,
            'notes' => $b->notes,
        ];
    }

    /** What the assigned provider sees of a booking they hold. The customer's contact details appear once they have accepted. */
    public static function forProvider(Booking $b): array
    {
        $b->loadMissing(['offering:id,name,booking_type', 'customer:id,name,phone']);
        $accepted = in_array($b->status, [BookingStatus::Accepted, BookingStatus::OnTheWay, BookingStatus::Arrived, BookingStatus::InProgress, BookingStatus::AwaitingCustomerConfirmation, BookingStatus::Completed, BookingStatus::Closed], true);
        $addr = (array) $b->address_snapshot;

        return [
            'id' => $b->id,
            'booking_number' => $b->booking_number,
            'status' => $b->status->value,
            'service' => ['id' => $b->service_catalog_item_id, 'name' => $b->offering?->name, 'booking_type' => $b->booking_type],
            'scheduled_at' => $b->scheduled_at?->toIso8601String(),
            'ends_at' => $b->ends_at?->toIso8601String(),
            'total' => (float) $b->total,
            'notes' => $b->notes,
            'items' => $b->items->map(fn ($i) => ['name' => $i->name_snapshot, 'quantity' => (float) $i->quantity, 'total' => (float) $i->total])->values()->all(),
            'answers' => $b->answers->map(fn ($a) => ['question' => $a->question_snapshot, 'answer' => $a->answer])->values()->all(),
            'address' => $accepted ? collect($addr)->only(['name', 'address', 'city', 'state', 'pincode', 'latitude', 'longitude'])->all() : ['city' => $addr['city'] ?? null, 'pincode' => $addr['pincode'] ?? null],
            'customer' => $accepted ? ['name' => $b->customer?->name, 'phone' => $b->customer?->phone] : null,
            'awaiting_acceptance' => $b->status === BookingStatus::ProviderAssigned,
            'technician' => $b->technician ? ['id' => $b->technician->id, 'name' => $b->technician->name] : null,
        ];
    }

    /** What the customer needs to know about paying: can they pay now, what was paid, what has gone back. */
    private static function payment(Booking $b): array
    {
        $paid = (int) \Illuminate\Support\Facades\DB::table('service_payments')->where('booking_id', $b->id)->where('status', 'paid')->sum('amount_minor');
        $refunds = \Illuminate\Support\Facades\DB::table('service_refunds')->where('booking_id', $b->id)->whereNotIn('status', ['rejected'])->get(['status', 'amount_minor']);
        $back = (int) $refunds->where('status', 'processed')->sum('amount_minor');
        $coming = (int) $refunds->where('status', '!=', 'processed')->sum('amount_minor');

        return [
            'method' => $b->payment_method,
            'status' => $b->payment_status->value,
            'can_pay' => $b->payment_method === 'online' && $b->status === BookingStatus::PendingConfirmation && ! $b->payment_status->isPaid(),
            'paid' => Money::fromMinor($paid),
            'refunded' => Money::fromMinor($back),
            'refund_in_progress' => Money::fromMinor($coming),
        ];
    }

    /** Photos on the job, with the (authenticated) address each one is fetched from. */
    private static function evidence(Booking $b, string $urlBase): array
    {
        return $b->evidence->map(fn ($e) => ['id' => $e->id, 'type' => $e->type, 'caption' => $e->caption, 'created_at' => $e->created_at?->toIso8601String(), 'url' => $urlBase . $e->id])->values()->all();
    }

    /** True once the agreed wait after the start time has passed (a no-show can then be reported). */
    private static function waited(Booking $b): bool
    {
        return $b->scheduled_at && now()->gte($b->scheduled_at->copy()->addMinutes(max(1, \App\Modules\ServiceBooking\Support\MarketplaceSettings::int('service_no_show_wait_minutes'))));
    }

    /** What the assigned technician sees: the job, the exact address and the customer's contact (they are on their way there). */
    public static function forTechnician(Booking $b): array
    {
        $b->loadMissing(['offering:id,name,booking_type', 'customer:id,name,phone', 'items', 'answers', 'provider:id,display_name']);
        $addr = (array) $b->address_snapshot;

        return [
            'id' => $b->id,
            'booking_number' => $b->booking_number,
            'status' => $b->status->value,
            'service' => ['id' => $b->service_catalog_item_id, 'name' => $b->offering?->name, 'booking_type' => $b->booking_type],
            'scheduled_at' => $b->scheduled_at?->toIso8601String(),
            'ends_at' => $b->ends_at?->toIso8601String(),
            'duration_minutes' => (int) $b->duration_minutes,
            'arrival_code_length' => app(\App\Modules\ServiceBooking\Services\TechnicianJobService::class)->codeLength(),
            'arrived_at' => $b->arrived_at ? \Carbon\Carbon::parse($b->arrived_at)->toIso8601String() : null,
            'started_at' => $b->started_at ? \Carbon\Carbon::parse($b->started_at)->toIso8601String() : null,
            'notes' => $b->notes,
            'evidence' => self::evidence($b, '/api/v1/technician/jobs/' . $b->id . '/evidence/'),
            'completion_summary' => ((array) $b->meta)['completion_summary'] ?? null,
            'can_complete' => $b->status === BookingStatus::InProgress,
            'requires_after_photo' => \App\Modules\ServiceBooking\Support\MarketplaceSettings::bool('service_completion_requires_photo'),
            'can_report_no_show' => $b->status === BookingStatus::Arrived && self::waited($b),
            'items' => $b->items->map(fn ($i) => ['name' => $i->name_snapshot, 'quantity' => (float) $i->quantity])->values()->all(),
            'answers' => $b->answers->map(fn ($a) => ['question' => $a->question_snapshot, 'answer' => $a->answer])->values()->all(),
            'address' => collect($addr)->only(['name', 'address', 'city', 'state', 'pincode', 'latitude', 'longitude'])->all(),
            'customer' => ['name' => $b->customer?->name, 'phone' => $b->customer?->phone],
            'provider' => ['id' => $b->provider_id, 'name' => $b->provider?->display_name],
            // cash jobs: what to collect (online payments arrive with M6)
            'collect_cash' => in_array($b->payment_method, ['cod', 'cash'], true) ? (float) $b->total : 0.0,
        ];
    }
}
