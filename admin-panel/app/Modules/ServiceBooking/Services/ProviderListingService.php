<?php

namespace App\Modules\ServiceBooking\Services;

use App\Modules\ServiceBooking\Enums\BookingType;
use App\Modules\ServiceBooking\Enums\ListingStatus;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Support\AdminAudit;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Support\Collection;

/**
 * A provider's offers of catalog services, each with its own price and its own approval (separate from the provider's).
 * An offer counts for customers only when the provider is approved AND the listing is approved AND it is switched on.
 */
class ProviderListingService
{
    /** Published, active services the provider has not listed yet. */
    public function listable(ServiceProvider $provider): Collection
    {
        $taken = $provider->listings()->pluck('service_id');

        return ServiceOffering::visibleToCustomers()->whereNotIn('id', $taken)->orderBy('name')->get(['id', 'name', 'booking_type', 'price', 'min_price', 'max_price', 'inspection_fee']);
    }

    public function create(ServiceProvider $provider, int $serviceId, float $price): ServiceProviderService
    {
        $offering = ServiceOffering::visibleToCustomers()->find($serviceId);
        if (! $offering) {
            throw RuleViolation::of('This service is not available for listing.');
        }
        if ($provider->listings()->where('service_id', $serviceId)->exists()) {
            throw RuleViolation::of('You already offer this service.');
        }
        $this->checkPrice($offering, $price);

        return ServiceProviderService::create([
            'provider_id' => $provider->id, 'service_id' => $serviceId, 'provider_price' => $price,
            'approval_status' => ListingStatus::Pending, 'is_active' => true,
        ]);
    }

    /**
     * Changing the price of an approved listing sends it back for approval: customers never see an unreviewed price.
     * Switching it on/off needs no review.
     */
    public function update(ServiceProviderService $listing, ?float $price, ?bool $active): ServiceProviderService
    {
        if ($price !== null && abs($price - (float) $listing->provider_price) > 0.001) {
            $this->checkPrice($listing->offering, $price);
            $listing->provider_price = $price;
            if ($listing->approval_status !== ListingStatus::Pending) {
                $listing->approval_status = ListingStatus::Pending; // approved/rejected/suspended -> pending is allowed by the table
                $listing->rejection_reason = null;
            }
        }
        if ($active !== null) {
            $listing->is_active = $active;
        }
        $listing->save();

        return $listing->refresh();
    }

    public function remove(ServiceProviderService $listing): void
    {
        // Open bookings on a listing arrive with the booking milestone; this is where that check will live.
        $listing->delete();
    }

    // ───────────── admin ─────────────

    public function approve(ServiceProviderService $listing): ServiceProviderService
    {
        return $this->decide($listing, ListingStatus::Approved, 'listing.approved');
    }

    public function reject(ServiceProviderService $listing, string $reason): ServiceProviderService
    {
        return $this->decide($listing, ListingStatus::Rejected, 'listing.rejected', $reason);
    }

    public function suspend(ServiceProviderService $listing, string $reason): ServiceProviderService
    {
        return $this->decide($listing, ListingStatus::Suspended, 'listing.suspended', $reason);
    }

    private function decide(ServiceProviderService $listing, ListingStatus $to, string $action, ?string $reason = null): ServiceProviderService
    {
        $needsReason = in_array($to, [ListingStatus::Rejected, ListingStatus::Suspended], true);
        if ($needsReason && trim((string) $reason) === '') {
            throw RuleViolation::of('A reason is required for this decision.');
        }
        $from = $listing->approval_status;
        if (! $from->canTransitionTo($to)) {
            throw RuleViolation::of("A listing that is \"{$from->value}\" cannot be moved to \"{$to->value}\".");
        }
        $listing->update([
            'approval_status' => $to, 'rejection_reason' => $needsReason ? $reason : null,
            'reviewed_by' => auth()->id(), 'reviewed_at' => now(),
        ]);
        AdminAudit::record($action, 'service_provider_service', $listing->id, ['status' => $from->value, 'price' => (string) $listing->provider_price], ['status' => $to->value, 'provider_id' => $listing->provider_id, 'service_id' => $listing->service_id], $reason);

        return $listing->refresh();
    }

    private function checkPrice(ServiceOffering $offering, float $price): void
    {
        $quotation = $offering->type() === BookingType::Quotation; // for these the price is the inspection fee: free is allowed
        if ($price < 0 || (! $quotation && $price <= 0)) {
            throw RuleViolation::of($quotation ? 'The inspection fee cannot be negative.' : 'Enter a price greater than zero.');
        }
        if ($offering->min_price !== null && $price < (float) $offering->min_price) {
            throw RuleViolation::of('The price is below the minimum allowed for this service (' . \App\Support\Currency::symbol() . number_format((float) $offering->min_price, \App\Models\AppSetting::currencyDecimals()) . ').');
        }
        if ($offering->max_price !== null && $price > (float) $offering->max_price) {
            throw RuleViolation::of('The price is above the maximum allowed for this service (' . \App\Support\Currency::symbol() . number_format((float) $offering->max_price, \App\Models\AppSetting::currencyDecimals()) . ').');
        }
    }
}
