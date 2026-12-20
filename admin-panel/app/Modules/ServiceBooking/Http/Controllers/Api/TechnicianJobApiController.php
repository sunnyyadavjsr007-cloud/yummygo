<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\BookingEvidence;
use App\Modules\ServiceBooking\Services\BookingCompletionService;
use App\Modules\ServiceBooking\Services\EvidenceService;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Services\TechnicianJobService;
use App\Modules\ServiceBooking\Support\RuleViolation;
use App\Modules\ServiceBooking\Support\BookingPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The technician's own jobs (/api/v1/technician/jobs). A technician sees only the jobs given to THEM, and only once
 * the provider has accepted them; anyone else's job is simply "not found".
 */
class TechnicianJobApiController extends MarketplaceApiController
{
    /** Statuses a technician can see: from the provider's acceptance onwards. */
    private const VISIBLE = ['accepted', 'on_the_way', 'arrived', 'in_progress', 'awaiting_customer_confirmation', 'completed', 'closed', 'cancelled', 'no_show', 'disputed'];

    public function __construct(private TechnicianJobService $jobs)
    {
    }

    private const DONE = ['completed', 'closed', 'cancelled', 'no_show', 'disputed'];

    public function index(Request $request): JsonResponse
    {
        $tech = $this->technician($request);
        $v = $this->check($request, ['scope' => ['nullable', 'in:active,past,all'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $scope = $v['scope'] ?? 'active';

        $p = Booking::where('technician_id', $tech->id)->whereIn('status', self::VISIBLE)
            ->when($scope === 'active', fn ($q) => $q->whereNotIn('status', self::DONE)->orderBy('scheduled_at'))
            ->when($scope === 'past', fn ($q) => $q->whereIn('status', self::DONE)->orderByDesc('scheduled_at'))
            ->when($scope === 'all', fn ($q) => $q->orderByDesc('scheduled_at'))
            ->with(['offering:id,name,booking_type', 'customer:id,name,phone', 'items', 'answers', 'provider:id,display_name', 'evidence'])
            ->paginate((int) ($v['per_page'] ?? 20));

        return $this->ok($p->getCollection()->map(fn ($b) => BookingPresenter::forTechnician($b))->values()->all(),
            ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()]);
    }

    /** The phone reports where the technician is while travelling. Points sent too soon after the last are ignored. */
    public function location(Request $request, int $id): JsonResponse
    {
        [$tech, $job] = $this->mine($request, $id);
        $d = $this->check($request, ['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180'], 'accuracy' => ['nullable', 'integer', 'min:0', 'max:100000']]);

        try {
            $stored = app(\App\Modules\ServiceBooking\Services\TrackingService::class)->record($job, $tech, (float) $d['lat'], (float) $d['lng'], isset($d['accuracy']) ? (int) $d['accuracy'] : null);

            return response()->json(['success' => true, 'message' => $stored ? 'Location saved.' : 'Too soon after the last update.', 'data' => ['stored' => $stored], 'meta' => (object) []]);
        } catch (RuleViolation $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => $e->errorCode, 'errors' => (object) ['rules' => $e->errors]], $e->httpStatus());
        }
    }

    public function onTheWay(Request $request, int $id): JsonResponse
    {
        [$tech, $job] = $this->mine($request, $id);

        return $this->step(fn () => $this->jobs->onTheWay($job, $tech, $request->user()), 'You are on your way. The customer can see this.');
    }

    public function arrived(Request $request, int $id): JsonResponse
    {
        [$tech, $job] = $this->mine($request, $id);

        return $this->step(fn () => $this->jobs->arrived($job, $tech, $request->user()), 'Marked as arrived. Ask the customer for their code.');
    }

    public function start(Request $request, int $id): JsonResponse
    {
        [$tech, $job] = $this->mine($request, $id);
        $d = $this->check($request, ['code' => ['required', 'string', 'regex:/^[0-9]{4,8}$/']], ['code.regex' => 'Enter the digits of the code.']);

        return $this->step(fn () => $this->jobs->start($job, $tech, $request->user(), $d['code']), 'Code verified. The job has started.');
    }

    public function uploadEvidence(Request $request, int $id): JsonResponse
    {
        [$tech, $job] = $this->mine($request, $id);
        $d = $this->check($request, [
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'type' => ['required', 'in:before,after,issue'],
            'caption' => ['nullable', 'string', 'max:255'],
        ], ['photo.max' => 'The photo must be 5 MB or smaller.', 'photo.mimes' => 'Use a JPG, PNG or WebP photo.']);

        try {
            app(EvidenceService::class)->add($job, $tech, $request->user(), $request->file('photo'), $d['type'], $d['caption'] ?? null);

            return response()->json(['success' => true, 'message' => 'Photo added.', 'data' => BookingPresenter::forTechnician($job->refresh()->load('evidence')), 'meta' => (object) []], 201);
        } catch (RuleViolation $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => $e->errorCode, 'errors' => (object) ['rules' => $e->errors]], $e->httpStatus());
        }
    }

    public function evidenceFile(Request $request, int $id, int $evidenceId)
    {
        [, $job] = $this->mine($request, $id);

        return app(EvidenceService::class)->stream(BookingEvidence::where('booking_id', $job->id)->findOrFail($evidenceId));
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        [$tech, $job] = $this->mine($request, $id);
        $d = $this->check($request, ['summary' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->step(fn () => app(BookingCompletionService::class)->requestCompletion($job, $tech, $request->user(), $d['summary']), 'Finished. The customer has been asked to confirm.');
    }

    public function noShow(Request $request, int $id): JsonResponse
    {
        [$tech, $job] = $this->mine($request, $id);
        $d = $this->check($request, ['reason' => ['nullable', 'string', 'max:500']]);

        return $this->step(fn () => app(BookingCompletionService::class)->reportCustomerNoShow($job, $tech, $request->user(), $d['reason'] ?? ''), 'Reported. Our team will review it.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tech = $this->technician($request);
        $b = Booking::where('technician_id', $tech->id)->whereIn('status', self::VISIBLE)->findOrFail($id);

        return $this->ok(BookingPresenter::forTechnician($b));
    }

    /** @return array{0: ServiceTechnician, 1: Booking} the technician and one of THEIR jobs (a colleague's is "not found") */
    private function mine(Request $request, int $id): array
    {
        $tech = $this->technician($request);

        return [$tech, Booking::where('technician_id', $tech->id)->whereIn('status', self::VISIBLE)->findOrFail($id)];
    }

    private function step(callable $fn, string $message): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'message' => $message, 'data' => BookingPresenter::forTechnician($fn()), 'meta' => (object) []]);
        } catch (RuleViolation $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => $e->errorCode, 'errors' => (object) ['rules' => $e->errors]], $e->httpStatus());
        }
    }

    private function technician(Request $request): ServiceTechnician
    {
        $tech = ServiceTechnician::where('user_id', $request->user()->id)->first();
        if (! $tech) {
            abort(response()->json(['success' => false, 'message' => 'You are not set up as a technician yet.', 'code' => 'NO_TECHNICIAN', 'errors' => (object) []], 404));
        }
        if (! $tech->isActive()) {
            abort(response()->json(['success' => false, 'message' => 'Your technician account is not active. Contact your service provider.', 'code' => 'TECHNICIAN_INACTIVE', 'errors' => (object) []], 403));
        }

        return $tech;
    }

    private function ok(mixed $data, array $meta = []): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Request completed successfully', 'data' => $data, 'meta' => (object) $meta]);
    }
}
