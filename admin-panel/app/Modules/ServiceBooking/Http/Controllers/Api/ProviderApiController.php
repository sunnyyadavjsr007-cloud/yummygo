<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Modules\ServiceBooking\Enums\DocumentType;
use App\Modules\ServiceBooking\Http\Controllers\Api\Concerns\ResolvesProvider;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderService;
use App\Modules\ServiceBooking\Models\ServiceProviderStaff;
use App\Modules\ServiceBooking\Services\ProviderListingService;
use App\Modules\ServiceBooking\Services\ProviderOnboardingService;
use App\Modules\ServiceBooking\Services\ProviderScheduleService;
use App\Modules\ServiceBooking\Services\ProviderStaffService;
use App\Modules\ServiceBooking\Support\ProviderRules;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Provider API: /api/v1/provider/*  (Sanctum token of the provider's or staff member's own account).
 * Every call resolves the caller to THEIR provider only; staff are limited by their team role.
 */
class ProviderApiController extends MarketplaceApiController
{
    use ResolvesProvider;

    public function __construct(
        private ProviderOnboardingService $onboarding,
        private ProviderListingService $listings,
        private ProviderScheduleService $schedule,
        private ProviderStaffService $staff,
    ) {
    }

    // ───────────── account ─────────────

    public function register(Request $request): JsonResponse
    {
        $d = $this->check($request, ProviderRules::register() + [
            'registration_number' => ['nullable', 'string', 'max:60'],
            'pan_number' => ProviderRules::business()['pan_number'],
            'gst_number' => ProviderRules::business()['gst_number'],
            'business_address' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->guard(fn () => $this->ok($this->profilePayload($this->onboarding->register($request->user(), $d)), 'Provider profile created. Complete your details and submit for verification.', 201));
    }

    public function profile(Request $request): JsonResponse
    {
        [$provider, $role] = $this->context($request, 'view');

        return $this->ok($this->profilePayload($provider) + ['team_role' => $role]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'profile');
        $d = $this->check($request, ProviderRules::profile(false));

        return $this->ok($this->profilePayload($this->onboarding->updateProfile($provider, array_filter($d, fn ($v) => $v !== null))), 'Profile updated.');
    }

    public function saveBusiness(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'profile');
        $d = $this->check($request, ProviderRules::business());

        return $this->guard(function () use ($provider, $d) {
            $this->onboarding->saveBusiness($provider, $d);

            return $this->ok($this->profilePayload($provider->refresh()), 'Business details saved.');
        });
    }

    public function saveBank(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'bank');
        $this->onboarding->saveBank($provider, $this->check($request, ProviderRules::bank()));

        return $this->ok($this->profilePayload($provider->refresh()), 'Bank details saved. They will be verified before your first payout.');
    }

    public function uploadDocument(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'documents');
        $d = $this->check($request, ProviderRules::document());
        $this->onboarding->addDocument($provider, DocumentType::from($d['document_type']), $request->file('file'), $d['document_number'] ?? null);

        return $this->ok($this->verificationPayload($provider->refresh()), 'Document uploaded. It will be reviewed by our team.', 201);
    }

    public function submit(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'submit');

        return $this->guard(fn () => $this->ok($this->verificationPayload($this->onboarding->submit($provider)), 'Submitted for verification.'));
    }

    public function verification(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'view');

        return $this->ok($this->verificationPayload($provider));
    }

    public function dashboard(Request $request): JsonResponse
    {
        [$provider, $role] = $this->context($request, 'view');
        $listings = $provider->listings()->get();

        return $this->ok([
            'status' => $provider->status->value,
            'can_receive_work' => $provider->canReceiveWork(),
            'team_role' => $role,
            'listings' => [
                'total' => $listings->count(),
                'approved' => $listings->where('approval_status.value', 'approved')->count(),
                'pending' => $listings->where('approval_status.value', 'pending')->count(),
            ],
            'service_areas' => $provider->serviceAreas()->count(),
            'weekly_windows' => $provider->availability()->count(),
            'staff' => $provider->staff()->count(),
            'next_steps' => $provider->status->value === 'draft' ? $provider->submitErrors() : [],
        ]);
    }

    // ───────────── listings ─────────────

    public function listings(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'view');

        return $this->ok($provider->listings()->with('offering:id,name,booking_type,min_price,max_price')->get()->map(fn ($l) => $this->listingPayload($l))->values()->all());
    }

    public function listable(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'view');

        return $this->ok($this->listings->listable($provider)->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->name, 'booking_type' => $s->booking_type,
            'min_price' => $s->min_price !== null ? (float) $s->min_price : null, 'max_price' => $s->max_price !== null ? (float) $s->max_price : null,
        ])->values()->all());
    }

    public function storeListing(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'services');
        $d = $this->check($request, ProviderRules::listing(true));

        return $this->guard(fn () => $this->ok($this->listingPayload($this->listings->create($provider, (int) $d['service_id'], (float) $d['provider_price'])->load('offering')), 'Service added. It goes live after approval.', 201));
    }

    public function updateListing(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'services');
        $listing = $this->ownListing($provider, $id);
        $d = $this->check($request, ProviderRules::listing(false));

        return $this->guard(fn () => $this->ok($this->listingPayload($this->listings->update(
            $listing,
            isset($d['provider_price']) ? (float) $d['provider_price'] : null,
            array_key_exists('is_active', $d) ? (bool) $d['is_active'] : null,
        )->load('offering')), 'Service updated.'));
    }

    public function destroyListing(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'services');
        $this->listings->remove($this->ownListing($provider, $id));

        return $this->ok(null, 'Service removed.');
    }

    // ───────────── availability, time off, areas ─────────────

    public function availability(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'view');

        return $this->ok([
            'windows' => $provider->availability()->get(['weekday', 'start_time', 'end_time', 'is_available'])->map(fn ($w) => [
                'weekday' => $w->weekday, 'start_time' => substr($w->start_time, 0, 5), 'end_time' => substr($w->end_time, 0, 5), 'is_available' => (bool) $w->is_available,
            ])->values()->all(),
            'holidays' => $provider->holidays()->get()->map(fn ($h) => ['id' => $h->id, 'start_at' => $h->start_at->toIso8601String(), 'end_at' => $h->end_at->toIso8601String(), 'reason' => $h->reason])->values()->all(),
        ]);
    }

    public function setAvailability(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'availability');
        $d = $this->check($request, ProviderRules::availability());

        return $this->guard(function () use ($provider, $d) {
            $this->schedule->setAvailability($provider, $d['windows']);

            return $this->ok(null, 'Working hours saved.');
        });
    }

    public function addHoliday(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'availability');
        $d = $this->check($request, ProviderRules::holiday());

        return $this->guard(function () use ($provider, $d) {
            $h = $this->schedule->addHoliday($provider, $d['start_at'], $d['end_at'], $d['reason'] ?? null);

            return $this->ok(['id' => $h->id], 'Time off added.', 201);
        });
    }

    public function removeHoliday(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'availability');
        abort_unless($provider->holidays()->whereKey($id)->delete(), 404);

        return $this->ok(null, 'Time off removed.');
    }

    public function areas(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'view');

        return $this->ok($provider->serviceAreas()->with('area.city')->get()->map(fn ($a) => [
            'area_id' => $a->area_id, 'name' => $a->area?->name, 'city' => $a->area?->city?->name, 'travel_radius_km' => $a->travel_radius_km,
        ])->values()->all());
    }

    public function setAreas(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'areas');
        $d = $this->check($request, ProviderRules::areas());

        return $this->guard(function () use ($provider, $d) {
            $this->schedule->setAreas($provider, $d['areas']);

            return $this->ok(null, 'Service areas saved.');
        });
    }

    // ───────────── staff ─────────────

    public function staff(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'staff');

        return $this->ok($provider->staff()->with('user:id,name,email,phone')->get()->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->user?->name, 'email' => $s->user?->email, 'phone' => $s->user?->phone, 'role' => $s->staff_role, 'status' => $s->status,
        ])->values()->all());
    }

    public function addStaff(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'staff');
        $d = $this->check($request, ProviderRules::staff());

        return $this->guard(fn () => $this->ok(['id' => $this->staff->add($provider, $d['identifier'], $d['staff_role'])->id], 'Team member added.', 201));
    }

    public function removeStaff(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'staff');
        $member = ServiceProviderStaff::where('provider_id', $provider->id)->findOrFail($id);
        $this->staff->remove($member);

        return $this->ok(null, 'Team member removed.');
    }

    // ───────────── helpers ─────────────

    private function ownListing(ServiceProvider $provider, int $id): ServiceProviderService
    {
        return $provider->listings()->with('offering')->findOrFail($id); // another provider's listing is simply "not found"
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (RuleViolation $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => 'RULE_VIOLATION', 'errors' => ['rules' => $e->errors]], 422);
        }
    }

    private function profilePayload(ServiceProvider $p): array
    {
        $p->loadMissing(['business', 'bank']);

        return [
            'id' => $p->id, 'uuid' => $p->uuid, 'type' => $p->provider_type, 'status' => $p->status->value, 'status_reason' => $p->status_reason,
            'display_name' => $p->display_name, 'owner_name' => $p->owner_name, 'bio' => $p->bio, 'phone' => $p->phone, 'email' => $p->email,
            'address' => ['line' => $p->address_line, 'city' => $p->city, 'state' => $p->state, 'postal_code' => $p->postal_code],
            'experience_years' => $p->experience_years, 'qualifications' => $p->qualifications,
            'business' => $p->business ? $p->business->only(['legal_name', 'registration_number', 'gst_number', 'pan_number', 'business_address']) : null,
            'bank' => $p->bank ? ['account_holder' => $p->bank->account_holder, 'account_number' => $p->bank->maskedNumber(), 'ifsc' => $p->bank->ifsc, 'bank_name' => $p->bank->bank_name, 'status' => $p->bank->status, 'rejection_reason' => $p->bank->rejection_reason] : null,
        ];
    }

    private function verificationPayload(ServiceProvider $p): array
    {
        return [
            'status' => $p->status->value,
            'status_reason' => $p->status_reason,
            'documents' => $p->documents()->get()->map(fn ($d) => [
                'type' => $d->document_type, 'label' => $d->type()?->label(), 'number' => $d->maskedNumber(), 'status' => $d->status, 'rejection_reason' => $d->rejection_reason,
            ])->values()->all(),
            'required' => collect(DocumentType::requiredFor($p->provider_type))->map(fn (DocumentType $t) => ['type' => $t->value, 'label' => $t->label()])->values()->all(),
            'missing_to_submit' => $p->submitErrors(),
        ];
    }

    private function listingPayload(ServiceProviderService $l): array
    {
        return [
            'id' => $l->id, 'service_id' => $l->service_id, 'name' => $l->offering?->name, 'booking_type' => $l->offering?->booking_type,
            'price' => (float) $l->provider_price, 'status' => $l->approval_status->value, 'is_active' => (bool) $l->is_active,
            'rejection_reason' => $l->rejection_reason,
        ];
    }

    private function ok(mixed $data, string $message = 'Request completed successfully', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) []], $status);
    }
}
