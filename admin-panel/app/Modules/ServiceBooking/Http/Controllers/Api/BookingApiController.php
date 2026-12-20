<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Models\Address;
use App\Modules\ServiceBooking\Enums\ListingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Modules\ServiceBooking\Finance\BookingPaymentService;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingEvidence;
use App\Modules\ServiceBooking\Services\BookingCompletionService;
use App\Modules\ServiceBooking\Services\EvidenceService;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Services\AvailabilityService;
use App\Modules\ServiceBooking\Services\BookingService;
use App\Modules\ServiceBooking\Services\PricingService;
use App\Modules\ServiceBooking\Support\BookingPresenter;
use App\Modules\ServiceBooking\Support\MarketplaceSettings;
use App\Modules\ServiceBooking\Support\Money;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customer booking API (/api/v1/service): availability, quote, create, list, detail, cancel, reschedule, and the public
 * provider directory. Bookings are scoped to the signed-in customer: someone else's booking is simply "not found".
 */
class BookingApiController extends MarketplaceApiController
{
    public function __construct(private BookingService $bookings, private AvailabilityService $availability, private PricingService $pricing)
    {
    }

    /** The shape of a booking choice shared by quote, availability and create. */
    private function choiceRules(): array
    {
        return [
            'service_id' => ['required', 'integer'],
            'provider_id' => ['nullable', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'hours' => ['nullable', 'numeric', 'min:0.25', 'max:24'],
            'addons' => ['nullable', 'array', 'max:20'],
            'addons.*.addon_id' => ['required', 'integer'],
            'addons.*.quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ];
    }

    // ───────────── availability and price ─────────────

    public function availability(Request $request): JsonResponse
    {
        $d = $this->check($request, $this->choiceRules() + ['date' => ['required', 'date'], 'address_id' => ['nullable', 'integer'], 'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180']]);

        return $this->guard(function () use ($request, $d) {
            $quote = $this->bookings->quote($d);
            $offering = ServiceOffering::visibleToCustomers()->findOrFail((int) $d['service_id']);
            $provider = ! empty($d['provider_id']) ? ServiceProvider::find((int) $d['provider_id']) : null;
            $address = null;
            if (! empty($d['address_id'])) {
                $a = Address::where('user_id', $request->user()->id)->find((int) $d['address_id']);
                $address = $a ? ['pincode' => $a->pincode, 'city' => $a->city, 'latitude' => $a->latitude, 'longitude' => $a->longitude] : null;
            } elseif (isset($d['lat'], $d['lng'])) {
                $address = ['latitude' => (float) $d['lat'], 'longitude' => (float) $d['lng']];
            }
            $day = Carbon::parse($d['date'], MarketplaceSettings::timezone())->startOfDay();
            $slots = $this->availability->slots($offering, $day, $quote['duration_minutes'], $provider, $address);
            $reason = null;
            if ($slots === []) {
                $reason = $address && ! $this->availability->isServiceable($address['latitude'] ?? null, $address['longitude'] ?? null, $address)
                    ? 'NOT_SERVICEABLE' : 'NO_SLOTS';
            }

            return $this->ok([
                'date' => $day->toDateString(),
                'duration_minutes' => $quote['duration_minutes'],
                'reason' => $reason,
                'slots' => array_map(fn ($s) => ['start' => $s['start']->toIso8601String(), 'end' => $s['end']->toIso8601String(), 'available_providers' => $s['providers']], $slots),
            ]);
        });
    }

    /**
     * Free times for moving an existing booking: same duration, same provider (if one is assigned). The booking's own
     * hold is ignored, so its current time shows as free and moving by a small step is possible.
     */
    public function bookingAvailability(Request $request, int $id): JsonResponse
    {
        $d = $this->check($request, ['date' => ['required', 'date']]);
        $b = $this->own($request, $id);
        $provider = $b->provider_id ? ServiceProvider::find($b->provider_id) : null;
        $day = Carbon::parse($d['date'], MarketplaceSettings::timezone())->startOfDay();
        $slots = $this->availability->slots($b->offering, $day, (int) $b->duration_minutes, $provider, (array) $b->address_snapshot, null, $b->id);

        return $this->ok([
            'date' => $day->toDateString(),
            'duration_minutes' => (int) $b->duration_minutes,
            'slots' => array_map(fn ($s) => ['start' => $s['start']->toIso8601String(), 'end' => $s['end']->toIso8601String(), 'available_providers' => $s['providers']], $slots),
        ]);
    }

    public function quote(Request $request): JsonResponse
    {
        $d = $this->check($request, $this->choiceRules());

        return $this->guard(fn () => $this->ok($this->bookings->quote($d, $request->user())));
    }

    // ───────────── bookings ─────────────

    public function store(Request $request): JsonResponse
    {
        $d = $this->check($request, $this->choiceRules() + [
            'address_id' => ['required', 'integer'],
            'scheduled_at' => ['required', 'date'],
            'payment_method' => ['nullable', 'in:cod,online'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'allow_fallback' => ['nullable', 'boolean'],
            'expected_total' => ['nullable', 'numeric', 'min:0'],
            'answers' => ['nullable', 'array', 'max:50'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.answer' => ['nullable'],
            'idempotency_key' => ['nullable', 'string', 'min:8', 'max:100'],
        ]);
        $key = $request->header('Idempotency-Key') ?: ($d['idempotency_key'] ?? null);
        if (! $key || strlen($key) < 8 || strlen($key) > 100) {
            return $this->fail('An idempotency key (8 to 100 characters) is required, so a retry can never book twice. Send it as the Idempotency-Key header or idempotency_key field.', 'IDEMPOTENCY_KEY_REQUIRED', 422);
        }
        unset($d['idempotency_key']);

        return $this->guard(function () use ($request, $d, $key) {
            $r = $this->bookings->createIdempotent($request->user(), $d, $key);
            $b = Booking::where('user_id', $request->user()->id)->findOrFail($r['body']['booking_id']);

            return response()->json([
                'success' => true,
                'message' => $r['replayed'] ? 'This booking was already created.' : 'Booking created.',
                'data' => BookingPresenter::forCustomer($b),
                'meta' => ['replayed' => $r['replayed']],
            ], $r['replayed'] ? 200 : 201);
        });
    }

    public function index(Request $request): JsonResponse
    {
        $v = $this->check($request, ['scope' => ['nullable', 'in:active,past,all'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50'], 'page' => ['nullable', 'integer', 'min:1']]);
        $scope = $v['scope'] ?? 'all';
        $active = ['pending_confirmation', 'confirmed', 'provider_assigned', 'accepted', 'on_the_way', 'arrived', 'in_progress', 'awaiting_customer_confirmation', 'disputed'];
        $p = Booking::where('user_id', $request->user()->id)->with(['offering:id,name,booking_type', 'provider:id,display_name,provider_type,photo', 'activeAssignment', 'technician:id,name,photo'])
            ->when($scope === 'active', fn ($q) => $q->whereIn('status', $active))
            ->when($scope === 'past', fn ($q) => $q->whereNotIn('status', $active))
            ->orderByDesc('scheduled_at')->paginate((int) ($v['per_page'] ?? 20));

        return $this->ok($p->getCollection()->map(fn ($b) => BookingPresenter::forCustomer($b, false))->values()->all(),
            ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->ok(BookingPresenter::forCustomer($this->own($request, $id)));
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $d = $this->check($request, ['reason' => ['nullable', 'string', 'max:500']]);
        $b = $this->own($request, $id);

        return $this->guard(fn () => $this->ok(BookingPresenter::forCustomer($this->bookings->cancel($b, 'customer', $request->user()->id, $d['reason'] ?? '')), 'Booking cancelled.'));
    }

    public function reschedule(Request $request, int $id): JsonResponse
    {
        $d = $this->check($request, ['scheduled_at' => ['required', 'date']]);
        $b = $this->own($request, $id);

        return $this->guard(fn () => $this->ok(BookingPresenter::forCustomer($this->bookings->reschedule($b, Carbon::parse($d['scheduled_at']), 'customer', $request->user()->id)), 'Booking rescheduled.'));
    }

    /** Where the technician is, while they are on their way to this customer's booking. Nobody else's. */
    public function tracking(Request $request, int $id): JsonResponse
    {
        $b = $this->own($request, $id);
        $t = app(\App\Modules\ServiceBooking\Services\TrackingService::class)->latestForCustomer($b);

        return $this->ok($t + [
            'status' => $b->status->value,
            'technician' => $t['live'] && $b->technician ? ['name' => $b->technician->name] : null,
            'destination' => $t['live'] && $b->latitude !== null ? ['lat' => (float) $b->latitude, 'lng' => (float) $b->longitude] : null,
        ]);
    }

    /** Which ways of paying are switched on, so the app only offers what will work. */
    public function paymentOptions(): JsonResponse
    {
        try {
            $gateway = app(\App\Modules\ServiceBooking\Finance\Gateways\GatewayFactory::class)->make()->name();
        } catch (RuleViolation) {
            $gateway = null;
        }

        return $this->ok(['cod' => MarketplaceSettings::bool('service_cod_enabled'), 'online' => $gateway !== null, 'gateway' => $gateway, 'currency' => \App\Support\Currency::descriptor()]);
    }

    /** Starts (or re-opens) the online payment for a booking that is waiting to be paid. */
    public function pay(Request $request, int $id): JsonResponse
    {
        $d = $this->check($request, ['gateway' => ['nullable', 'string', 'max:30']]);
        $b = $this->own($request, $id);

        return $this->guard(function () use ($b, $request, $d) {
            $p = app(BookingPaymentService::class)->start($b, $request->user(), $d['gateway'] ?? null);

            return $this->ok([
                'payment' => [
                    'id' => $p->uuid, 'gateway' => $p->gateway, 'order_id' => $p->gateway_order_id, 'amount' => Money::fromMinor((int) $p->amount_minor),
                    'currency' => $p->currency, 'expires_at' => $p->expires_at?->toIso8601String(), 'client' => $p->client_payload,
                ],
                'booking' => BookingPresenter::forCustomer($b->refresh()->load('evidence')),
            ], 'Payment started.');
        });
    }

    /** The app reports that the customer paid, with the gateway's proof; the booking is confirmed when it checks out. */
    public function verifyPayment(Request $request, int $id): JsonResponse
    {
        $this->check($request, ['order_id' => ['required_without:razorpay_order_id', 'nullable', 'string', 'max:120']]);
        $b = $this->own($request, $id);

        return $this->guard(fn () => $this->ok(BookingPresenter::forCustomer(app(BookingPaymentService::class)->verifyCheckout($b, $request->user(), $request->all())->load('evidence')), 'Payment received. We are finding your professional.'));
    }

    public function confirmCompletion(Request $request, int $id): JsonResponse
    {
        $b = $this->own($request, $id);

        return $this->guard(fn () => $this->ok(BookingPresenter::forCustomer(app(BookingCompletionService::class)->confirm($b, 'customer', $request->user()->id)->load('evidence')), 'Thank you. The booking is complete.'));
    }

    public function dispute(Request $request, int $id): JsonResponse
    {
        $d = $this->check($request, ['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $b = $this->own($request, $id);

        return $this->guard(fn () => $this->ok(BookingPresenter::forCustomer(app(BookingCompletionService::class)->dispute($b, $request->user(), $d['reason'])->load('evidence')), 'We have received your report. Our team will look into it.'));
    }

    public function reportNoShow(Request $request, int $id): JsonResponse
    {
        $d = $this->check($request, ['reason' => ['nullable', 'string', 'max:500']]);
        $b = $this->own($request, $id);

        return $this->guard(fn () => $this->ok(BookingPresenter::forCustomer(app(BookingCompletionService::class)->reportProviderNoShow($b, $request->user(), $d['reason'] ?? '')->load('evidence')), 'Reported. Our team will review it.'));
    }

    public function evidenceFile(Request $request, int $id, int $evidenceId)
    {
        $b = $this->own($request, $id);

        return app(EvidenceService::class)->stream(BookingEvidence::where('booking_id', $b->id)->findOrFail($evidenceId));
    }

    // ───────────── who can do it (public) ─────────────

    /** Do we work at this place? Used by the app before the customer picks a service (like "not serviceable" in delivery apps). */
    public function serviceability(Request $request): JsonResponse
    {
        $v = $this->check($request, ['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        $lat = (float) $v['lat'];
        $lng = (float) $v['lng'];
        $area = $this->availability->areaAt($lat, $lng);

        return $this->ok([
            'serviceable' => $this->availability->isServiceable($lat, $lng),
            'area' => $area ? ['id' => $area->id, 'name' => $area->name] : null,
        ]);
    }

    /** Providers that currently offer this service (approved account, approved active listing). */
    public function providers(Request $request, int $id): JsonResponse
    {
        $v = $this->check($request, ['pincode' => ['nullable', 'string', 'max:12'], 'city' => ['nullable', 'string', 'max:120']]);
        $offering = ServiceOffering::visibleToCustomers()->find($id);
        if (! $offering) {
            return $this->fail('Service not found.', 'SERVICE_NOT_FOUND', 404);
        }
        $address = ($v['pincode'] ?? null) || ($v['city'] ?? null) ? ['pincode' => $v['pincode'] ?? null, 'city' => $v['city'] ?? null] : null;
        $providers = $address ? $this->availability->eligibleProviders($offering, $address) : ServiceProvider::query()
            ->where('status', ProviderStatus::Approved->value)
            ->whereHas('listings', fn ($q) => $q->where('service_id', $id)->where('is_active', true)->where('approval_status', ListingStatus::Approved->value))->get();

        return $this->ok($providers->map(function (ServiceProvider $p) use ($id) {
            $l = $p->listings()->where('service_id', $id)->first();

            return $this->providerCard($p) + ['price' => (float) $l->provider_price];
        })->sortBy('price')->values()->all());
    }

    public function provider(int $id): JsonResponse
    {
        $p = ServiceProvider::where('status', ProviderStatus::Approved->value)->find($id);
        if (! $p) {
            return $this->fail('Provider not found.', 'PROVIDER_NOT_FOUND', 404);
        }

        return $this->ok($this->providerCard($p) + ['bio' => $p->bio, 'qualifications' => $p->qualifications]);
    }

    public function providerServices(int $id): JsonResponse
    {
        $p = ServiceProvider::where('status', ProviderStatus::Approved->value)->find($id);
        if (! $p) {
            return $this->fail('Provider not found.', 'PROVIDER_NOT_FOUND', 404);
        }

        return $this->ok($p->listings()->where('is_active', true)->where('approval_status', ListingStatus::Approved->value)
            ->with('offering:id,name,booking_type,publication_status,is_active')->get()
            ->filter(fn ($l) => $l->offering && $l->offering->publication_status === 'published' && $l->offering->is_active)
            ->map(fn ($l) => ['service_id' => $l->service_id, 'name' => $l->offering->name, 'booking_type' => $l->offering->booking_type, 'price' => (float) $l->provider_price])->values()->all());
    }

    // ───────────── helpers ─────────────

    private function own(Request $request, int $id): Booking
    {
        return Booking::where('user_id', $request->user()->id)->with(['items', 'answers', 'cancellation', 'activeAssignment', 'evidence', 'technician:id,name,photo'])->findOrFail($id);
    }

    private function providerCard(ServiceProvider $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->display_name, 'type' => $p->provider_type, 'photo' => $p->photo_url,
            'city' => $p->city, 'experience_years' => $p->experience_years,
            'rating' => $p->rating_avg !== null ? (float) $p->rating_avg : null,
            'rating_count' => (int) $p->rating_count,
        ];
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (RuleViolation $e) {
            return $this->fail($e->getMessage(), $e->errorCode, $e->httpStatus(), ['rules' => $e->errors]);
        }
    }

    private function ok(mixed $data, array|string $meta = [], string $message = 'Request completed successfully'): JsonResponse
    {
        // allow ok($data, 'message') as well as ok($data, [meta])
        if (is_string($meta)) {
            [$message, $meta] = [$meta, []];
        }

        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) $meta]);
    }

    private function fail(string $message, string $code, int $status, array $errors = []): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'code' => $code, 'errors' => (object) $errors], $status);
    }
}
