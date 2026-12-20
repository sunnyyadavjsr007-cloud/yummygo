<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Modules\ServiceBooking\Http\Controllers\Api\Concerns\ResolvesProvider;
use App\Modules\ServiceBooking\Models\Booking;
use App\Modules\ServiceBooking\Models\ServiceOffering;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceReview;
use App\Modules\ServiceBooking\Services\ReviewService;
use App\Modules\ServiceBooking\Support\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reviews: the customer writes one for a completed booking; anyone can read the published ones for a provider or
 * service (with the reviewer shown as "Anita K."); the provider reads their own and replies.
 */
class ReviewApiController extends MarketplaceApiController
{
    use ResolvesProvider;

    public function __construct(private ReviewService $reviews)
    {
    }

    public function store(Request $request, int $id): JsonResponse
    {
        $d = $this->check($request, [
            'rating' => ['required', 'integer', 'between:1,5'], 'technician_rating' => ['nullable', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $booking = Booking::where('user_id', $request->user()->id)->findOrFail($id);

        return $this->guard(fn () => $this->ok($this->present($this->reviews->submit($booking, $request->user(), (int) $d['rating'], isset($d['technician_rating']) ? (int) $d['technician_rating'] : null, $d['comment'] ?? null)), [], 'Thank you for your review.', 201));
    }

    public function forProvider(Request $request, int $id): JsonResponse
    {
        ServiceProvider::findOrFail($id);

        return $this->list(ServiceReview::where('provider_id', $id), $request);
    }

    public function forService(Request $request, int $id): JsonResponse
    {
        ServiceOffering::visibleToCustomers()->findOrFail($id);

        return $this->list(ServiceReview::where('service_id', $id), $request);
    }

    /** The provider's own reviews, including hidden ones (so they know what was removed). */
    public function mine(Request $request): JsonResponse
    {
        [$provider] = $this->context($request, 'view');
        $p = ServiceReview::where('provider_id', $provider->id)->with('customer:id,name')->orderByDesc('id')->paginate(20);

        return $this->ok($p->getCollection()->map(fn ($r) => $this->present($r) + ['status' => $r->status])->values()->all(), ['page' => $p->currentPage(), 'total' => $p->total(), 'last_page' => $p->lastPage(), 'average' => $provider->rating_avg, 'count' => $provider->rating_count]);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        [$provider] = $this->context($request, 'view');
        $d = $this->check($request, ['reply' => ['required', 'string', 'min:2', 'max:500']]);
        $review = ServiceReview::where('provider_id', $provider->id)->findOrFail($id);

        return $this->guard(fn () => $this->ok($this->present($this->reviews->reply($review, $provider, $d['reply'])), [], 'Reply saved.'));
    }

    private function list($query, Request $request): JsonResponse
    {
        $v = $this->check($request, ['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $q = $query->where('status', 'published');
        $p = (clone $q)->with('customer:id,name')->orderByDesc('id')->paginate((int) ($v['per_page'] ?? 20));
        $count = (clone $q)->count();

        return $this->ok($p->getCollection()->map(fn ($r) => $this->present($r))->values()->all(), [
            'page' => $p->currentPage(), 'total' => $p->total(), 'last_page' => $p->lastPage(),
            'average' => $count ? round((float) (clone $q)->avg('rating'), 2) : null, 'count' => $count,
            'distribution' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [(string) $s => (clone $q)->where('rating', $s)->count()])->all(),
        ]);
    }

    private function present(ServiceReview $r): array
    {
        $r->loadMissing('customer:id,name');

        return [
            'id' => $r->id, 'rating' => $r->rating, 'technician_rating' => $r->technician_rating, 'comment' => $r->comment, 'by' => $r->displayName(),
            'reply' => $r->provider_reply, 'replied_at' => $r->replied_at?->toIso8601String(), 'at' => $r->created_at?->toIso8601String(),
        ];
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (RuleViolation $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'code' => $e->errorCode, 'errors' => (object) ['rules' => $e->errors]], $e->httpStatus());
        }
    }

    private function ok(mixed $data, array $meta = [], string $message = 'Request completed successfully', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) $meta], $status);
    }
}
