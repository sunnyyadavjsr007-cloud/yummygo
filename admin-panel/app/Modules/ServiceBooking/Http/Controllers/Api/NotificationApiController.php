<?php

namespace App\Modules\ServiceBooking\Http\Controllers\Api;

use App\Modules\ServiceBooking\Models\ServiceNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A person's own notifications, for the customer, provider and technician apps alike (they all sign in as a user).
 * Everything is scoped to the signed-in user: someone else's notification is simply "not found".
 */
class NotificationApiController extends MarketplaceApiController
{
    public function index(Request $request): JsonResponse
    {
        $v = $this->check($request, ['per_page' => ['nullable', 'integer', 'min:1', 'max:50'], 'unread' => ['nullable', 'boolean']]);
        $q = ServiceNotification::where('user_id', $request->user()->id)->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'));
        $p = (clone $q)->orderByDesc('id')->paginate((int) ($v['per_page'] ?? 20));

        return response()->json([
            'success' => true, 'message' => 'Request completed successfully',
            'data' => $p->getCollection()->map(fn ($n) => $this->present($n))->values()->all(),
            'meta' => (object) ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'last_page' => $p->lastPage(), 'unread' => ServiceNotification::where('user_id', $request->user()->id)->whereNull('read_at')->count()],
        ]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $n = ServiceNotification::where('user_id', $request->user()->id)->findOrFail($id);
        $n->read_at ?? $n->forceFill(['read_at' => now()])->save();

        return response()->json(['success' => true, 'message' => 'Marked as read.', 'data' => $this->present($n->refresh()), 'meta' => (object) []]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $n = ServiceNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['success' => true, 'message' => 'All marked as read.', 'data' => ['marked' => $n], 'meta' => (object) []]);
    }

    private function present(ServiceNotification $n): array
    {
        return [
            'id' => $n->id, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body, 'booking_id' => $n->booking_id,
            'data' => $n->data ?: (object) [], 'read' => $n->read_at !== null, 'at' => $n->created_at?->toIso8601String(),
        ];
    }
}
