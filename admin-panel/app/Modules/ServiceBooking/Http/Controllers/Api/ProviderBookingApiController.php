<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Modules\ServiceBooking\Enums\OfferStatus;
use App\Modules\ServiceBooking\Http\Controllers\Api\Concerns\ResolvesProvider;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\DispatchOffer;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Services\DispatchService;
use App\Modules\ServiceBooking\Services\TechnicianAssignmentService;
use App\Modules\ServiceBooking\Support\BookingPresenter;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Provider side of bookings (/api/v1/provider): open offers, accept / reject, the provider's own bookings, and
 * handing a job back. Everything is scoped to the caller's own provider; offers and bookings of others are "not found".
 */
class ProviderBookingApiController extends MarketplaceApiController
{
    use ResolvesProvider;

    public function __construct(private DispatchService $dispatch, private TechnicianAssignmentService $assignments)
    {
    }

    public function offers(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'bookings');
        $offers = DispatchOffer::where('provider_id', $provider->id)->where('response_status', OfferStatus::Offered->value)->where('expires_at', '>', now())
            ->with('booking')->orderBy('expires_at')->get();

        return $this->ok($offers->map(fn ($o) => BookingPresenter::offerForProvider($o))->values()->all());
    }

    public function acceptOffer(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'bookings');
        $offer = DispatchOffer::where('provider_id', $provider->id)->findOrFail($id);

        return $this->guard(fn () => $this->ok(BookingPresenter::forProvider($this->dispatch->accept($offer, $request->user())), 'Job accepted. It is yours.'));
    }

    public function rejectOffer(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'bookings');
        $d = $this->check($request, ['reason' => ['nullable', 'string', 'max:255']]);
        $offer = DispatchOffer::where('provider_id', $provider->id)->findOrFail($id);

        return $this->guard(function () use ($offer, $request, $d) {
            $this->dispatch->reject($offer, $request->user(), $d['reason'] ?? null);

            return $this->ok(null, 'Declined.');
        });
    }

    public function bookings(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'bookings');
        $v = $this->check($request, ['scope' => ['nullable', 'in:upcoming,past,all'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $scope = $v['scope'] ?? 'all';
        $done = ['completed', 'closed', 'cancelled', 'rejected', 'expired', 'failed', 'no_show'];
        // a provider sees bookings they hold or have held (their assignment history), never anyone else's
        $ids = \App\Modules\ServiceBooking\Models\BookingAssignment::where('provider_id', $provider->id)->pluck('booking_id');
        $p = Booking::whereIn('id', $ids)->with(['offering:id,name,booking_type', 'customer:id,name,phone', 'items', 'answers', 'technician:id,name'])
            ->when($scope === 'upcoming', fn ($q) => $q->whereNotIn('status', $done)->where('provider_id', $provider->id))
            ->when($scope === 'past', fn ($q) => $q->where(fn ($w) => $w->whereIn('status', $done)->orWhere('provider_id', '!=', $provider->id)->orWhereNull('provider_id')))
            ->orderByDesc('scheduled_at')->paginate((int) ($v['per_page'] ?? 20));

        return $this->ok($p->getCollection()->map(fn ($b) => BookingPresenter::forProvider($b))->values()->all(),
            ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()]);
    }

    public function booking(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'bookings');

        return $this->ok(BookingPresenter::forProvider($this->heldBooking($provider->id, $id)));
    }

    /** The provider confirms a job an admin assigned to them. */
    public function acceptBooking(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'bookings');
        $b = $this->heldBooking($provider->id, $id);

        return $this->guard(fn () => $this->ok(BookingPresenter::forProvider($this->dispatch->acceptAssignment($b, $provider, $request->user())), 'Job accepted.'));
    }

    /** Hand the job back so it can be offered to someone else (until the provider is on the way). */
    public function requestReassignment(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'bookings');
        $d = $this->check($request, ['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $b = $this->heldBooking($provider->id, $id);

        return $this->guard(function () use ($b, $provider, $request, $d) {
            $this->dispatch->release($b, $provider, $request->user(), $d['reason']);

            return $this->ok(null, 'The job was handed back and will be offered to other providers.');
        });
    }

    /** Which of the provider's technicians could take this booking, and why not for the others. */
    public function technicianOptions(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'bookings');

        return $this->ok($this->assignments->options($this->heldBooking($provider->id, $id)));
    }

    /** Choose (or change) the technician who does the job. Changing needs a reason. */
    public function assignTechnician(Request $request, int $id): JsonResponse
    {
        [$provider, $role] = $this->context($request, 'bookings');
        $d = $this->check($request, ['technician_id' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:255']]);
        $b = $this->heldBooking($provider->id, $id);
        $tech = ServiceTechnician::where('provider_id', $provider->id)->findOrFail($d['technician_id']);   // another business's technician is "not found"

        return $this->guard(fn () => $this->ok(BookingPresenter::forProvider($this->assignments->assign($b, $tech, $request->user(), 'provider', $d['reason'] ?? null)), 'Technician assigned.'));
    }

    /** A booking this provider currently holds (the active assignment). */
    private function heldBooking(int $providerId, int $id): Booking
    {
        return Booking::where('provider_id', $providerId)->whereHas('activeAssignment', fn ($q) => $q->where('provider_id', $providerId))
            ->with(['offering:id,name,booking_type', 'customer:id,name,phone', 'items', 'answers', 'activeAssignment'])->findOrFail($id);
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (RuleViolation $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => $e->errorCode, 'errors' => (object) ['rules' => $e->errors]], $e->httpStatus());
        }
    }

    private function ok(mixed $data, array|string $meta = [], string $message = 'Request completed successfully'): JsonResponse
    {
        if (is_string($meta)) {
            [$message, $meta] = [$meta, []];
        }

        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) $meta]);
    }
}
