<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PrescriptionRequestTarget;
use App\Services\PrescriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pharmacist side: inbox, Rx verification, quoting.
 * Routes are behind role:pharmacist.
 */
class PharmacistPrescriptionController extends Controller
{
    public function __construct(private readonly PrescriptionService $prescriptions)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $pharmacy = $this->pharmacy($request);

        $targets = PrescriptionRequestTarget::query()
            ->with('request')
            ->where('restaurant_id', $pharmacy->id)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->whereHas('request', fn ($query) => $query->whereIn('status', ['requested', 'quoted', 'accepted']))
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $targets->getCollection()->map(fn ($target) => [
                'id' => $target->id,
                'reference' => $target->request->reference,
                'patient_name' => $target->request->patient_name,
                'status' => $target->status,
                'rx_status' => $target->rx_status,
                'request_status' => $target->request->status,
                'expires_at' => optional($target->request->expires_at)->toIso8601String(),
                'created_at' => optional($target->created_at)->toIso8601String(),
            ]),
            'meta' => ['current_page' => $targets->currentPage(), 'last_page' => $targets->lastPage()],
        ]);
    }

    /** Search this pharmacy's own catalog to fill quote lines (price, MRP and Rx flag come from the item). */
    public function catalog(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => 'required|string|min:2|max:80']);
        $term = str_replace(['%', '_'], ['\%', '\_'], trim($validated['q']));

        $items = \App\Models\MenuItem::query()
            ->where('restaurant_id', $this->pharmacy($request)->id)
            ->where(function ($query) {
                $query->whereNull('approval_status')->orWhere('approval_status', 'approved');
            })
            ->where(function ($query) use ($term) {
                $query->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
            })
            ->orderByDesc('is_available')
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'sku', 'price', 'discounted_price', 'is_available', 'is_rx_required', 'track_inventory', 'stock_quantity']);

        return response()->json([
            'success' => true,
            'data' => $items->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'mrp' => (float) $item->price,
                'unit_price' => (float) ((float) $item->discounted_price > 0 ? $item->discounted_price : $item->price),
                'is_rx_required' => (bool) $item->is_rx_required,
                'in_stock' => (bool) $item->is_available && (! $item->track_inventory || (int) $item->stock_quantity > 0),
            ])->values(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $target = $this->target($request, $id)->load(['request.files']);
        $this->prescriptions->markViewed($target);
        $rx = $target->request;

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $target->id,
                'reference' => $rx->reference,
                'patient_name' => $rx->patient_name,
                'note' => $rx->note,
                'typed_medicines' => $rx->typed_medicines,
                'allow_substitutes' => $rx->allow_substitutes,
                'delivery_address' => $rx->delivery_address,
                'request_status' => $rx->status,
                'status' => $target->status,
                'rx_status' => $target->rx_status,
                'rx_reject_reason' => $target->rx_reject_reason,
                'expires_at' => optional($rx->expires_at)->toIso8601String(),
                'files' => $rx->files->map(fn ($file) => PrescriptionController::fileLink($file)),
                'quote' => $rx->quotes()->where('restaurant_id', $target->restaurant_id)->latest('version')->with('items')->first(),
            ],
        ]);
    }

    public function verify(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'approved' => 'required|boolean',
            'reason' => 'required_if:approved,false|nullable|string|max:255',
        ]);

        try {
            $this->prescriptions->verifyRx($this->target($request, $id), $request->user(), (bool) $validated['approved'], $validated['reason'] ?? null);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }

    public function quote(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:60',
            'items.*.name' => 'required|string|max:150',
            'items.*.menu_item_id' => 'nullable|integer|exists:menu_items,id',
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'items.*.unit_price' => 'required_unless:items.*.is_available,false|numeric|min:0',
            'items.*.mrp' => 'nullable|numeric|min:0',
            'items.*.is_available' => 'nullable|boolean',
            'items.*.is_substitute' => 'nullable|boolean',
            'items.*.substitute_for' => 'nullable|string|max:150',
            'items.*.is_rx_required' => 'nullable|boolean',
            'delivery_fee' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'eta_minutes' => 'nullable|integer|min:5|max:1440',
            'valid_minutes' => 'nullable|integer|min:5',
            'note' => 'nullable|string|max:500',
        ]);

        $target = $this->target($request, $id);
        $pharmacyId = $target->restaurant_id;

        // A catalog item flagged Rx-only is always treated as Rx-only, whatever the client sends.
        $items = collect($validated['items'])->map(function ($item) use ($pharmacyId) {
            if (! empty($item['menu_item_id'])) {
                $menuItem = \App\Models\MenuItem::query()->where('restaurant_id', $pharmacyId)->find($item['menu_item_id']);
                $item['menu_item_id'] = $menuItem?->id;
                $item['is_rx_required'] = (bool) ($menuItem?->is_rx_required ?? false) || ! empty($item['is_rx_required']);
            }

            return $item;
        })->all();

        try {
            $quote = $this->prescriptions->submitQuote($target, $request->user(), $items, $validated);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $quote->load('items')], 201);
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        $target = $this->target($request, $id);

        return response()->json([
            'success' => true,
            'data' => $this->prescriptions->messages($target->request, $target->restaurant_id, 'pharmacist')
                ->map(fn ($m) => PrescriptionController::presentMessage($m, 'pharmacist')),
        ]);
    }

    public function sendMessage(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['body' => 'required|string|max:1000']);
        $target = $this->target($request, $id);

        try {
            $message = $this->prescriptions->postMessage($target->request, $target->restaurant_id, $request->user(), 'pharmacist', $validated['body']);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => PrescriptionController::presentMessage($message, 'pharmacist')], 201);
    }

    public function decline(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['reason' => 'nullable|string|max:255']);
        $this->prescriptions->decline($this->target($request, $id), $request->user(), $validated['reason'] ?? null);

        return response()->json(['success' => true]);
    }

    private function pharmacy(Request $request)
    {
        $pharmacy = $this->prescriptions->pharmacyForUser($request->user());
        abort_unless($pharmacy, 403, 'Your pharmacy is not verified yet.');

        return $pharmacy;
    }

    private function target(Request $request, int $id): PrescriptionRequestTarget
    {
        return PrescriptionRequestTarget::query()
            ->with('request', 'restaurant')
            ->where('restaurant_id', $this->pharmacy($request)->id)
            ->findOrFail($id);
    }
}
