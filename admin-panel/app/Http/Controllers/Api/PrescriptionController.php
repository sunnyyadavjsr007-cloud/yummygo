<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PrescriptionFile;
use App\Models\PrescriptionQuote;
use App\Models\PrescriptionRequest;
use App\Services\PrescriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Customer side of the pharmacy prescription -> quotation flow.
 */
class PrescriptionController extends Controller
{
    public function __construct(private readonly PrescriptionService $prescriptions)
    {
    }

    /** Verified pharmacies near an address, for the "pick one pharmacy" option. */
    public function pharmacies(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $radius = (float) PrescriptionService::setting('pharmacy_broadcast_radius_km', 5);
        $pharmacies = $this->prescriptions->verifiedPharmacies()
            ->nearby((float) $validated['lat'], (float) $validated['lng'], $radius)
            ->get(['id', 'name', 'address', 'latitude', 'longitude', 'logo_image', 'is_open']);

        return response()->json(['success' => true, 'data' => $pharmacies]);
    }

    public function store(Request $request): JsonResponse
    {
        $maxFiles = (int) PrescriptionService::setting('pharmacy_max_files', 5);

        $validated = $request->validate([
            'patient_name' => 'required|string|max:120',
            'note' => 'nullable|string|max:1000',
            'typed_medicines' => 'nullable|array|max:30',
            'typed_medicines.*' => 'string|max:150',
            'allow_substitutes' => 'nullable|boolean',
            'delivery_address' => 'required|string|max:500',
            'delivery_lat' => 'required|numeric|between:-90,90',
            'delivery_lng' => 'required|numeric|between:-180,180',
            'customer_phone' => 'nullable|string|max:20',
            'restaurant_id' => 'nullable|integer|exists:restaurants,id',
            'files' => "nullable|array|max:{$maxFiles}",
            'files.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:8192',
        ]);

        if (empty($validated['files']) && empty($validated['typed_medicines'])) {
            return response()->json([
                'success' => false,
                'message' => 'Upload a prescription or list the medicines you need.',
            ], 422);
        }

        try {
            $rx = $this->prescriptions->createRequest($request->user(), $validated, $request->file('files', []));
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => $this->present($rx->fresh(['files', 'quotes.items', 'quotes.restaurant']))], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $requests = PrescriptionRequest::query()
            ->where('customer_id', $request->user()->id)
            ->withCount(['quotes as quotes_count' => fn ($query) => $query->where('status', 'sent')])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $requests->getCollection()->map(fn ($rx) => [
                'id' => $rx->id,
                'reference' => $rx->reference,
                'patient_name' => $rx->patient_name,
                'status' => $rx->status,
                'quotes_count' => $rx->quotes_count,
                'order_id' => $rx->order_id,
                'expires_at' => optional($rx->expires_at)->toIso8601String(),
                'created_at' => optional($rx->created_at)->toIso8601String(),
            ]),
            'meta' => ['current_page' => $requests->currentPage(), 'last_page' => $requests->lastPage()],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $rx = $this->ownedRequest($request, $id)->load(['files', 'quotes.items', 'quotes.restaurant', 'targets.restaurant', 'order']);

        return response()->json(['success' => true, 'data' => $this->present($rx)]);
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['pharmacy_id' => 'required|integer']);
        $rx = $this->ownedRequest($request, $id);

        return response()->json([
            'success' => true,
            'data' => $this->prescriptions->messages($rx, (int) $validated['pharmacy_id'], 'customer')
                ->map(fn ($m) => self::presentMessage($m, 'customer')),
        ]);
    }

    public function sendMessage(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'pharmacy_id' => 'required|integer',
            'body' => 'required|string|max:1000',
        ]);
        $rx = $this->ownedRequest($request, $id);

        try {
            $message = $this->prescriptions->postMessage($rx, (int) $validated['pharmacy_id'], $request->user(), 'customer', $validated['body']);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'data' => self::presentMessage($message, 'customer')], 201);
    }

    public static function presentMessage($message, string $viewerRole): array
    {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'mine' => $message->sender_role === $viewerRole,
            'sender_role' => $message->sender_role,
            'created_at' => optional($message->created_at)->toIso8601String(),
        ];
    }

    public function acceptQuote(Request $request, int $id, int $quoteId): JsonResponse
    {
        $validated = $request->validate([
            'payment_method' => 'required|in:cod,razorpay,stripe,cashfree',
            'items' => 'nullable|array',
            'items.*.id' => 'required|integer',
            'items.*.keep' => 'required|boolean',
        ]);

        $rx = $this->ownedRequest($request, $id);
        $quote = PrescriptionQuote::query()->where('prescription_request_id', $rx->id)->findOrFail($quoteId);

        $choices = collect($validated['items'] ?? [])->mapWithKeys(fn ($row) => [(int) $row['id'] => (bool) $row['keep']])->all();

        try {
            $order = $this->prescriptions->acceptQuote($request->user(), $quote, $choices, $validated['payment_method']);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'total' => (float) $order->total,
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                'requires_payment' => $order->payment_method !== 'cod',
            ],
        ]);
    }

    public function rejectQuote(Request $request, int $id, int $quoteId): JsonResponse
    {
        $rx = $this->ownedRequest($request, $id);
        $quote = PrescriptionQuote::query()->where('prescription_request_id', $rx->id)->findOrFail($quoteId);
        $this->prescriptions->rejectQuote($request->user(), $quote);

        return response()->json(['success' => true]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $this->prescriptions->cancel($request->user(), $this->ownedRequest($request, $id));
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }

    /** Signed, short-lived download. The signature is the authorisation. */
    public function file(PrescriptionFile $file)
    {
        abort_unless(Storage::disk(PrescriptionService::DISK)->exists($file->path), 404);

        return Storage::disk(PrescriptionService::DISK)->response($file->path);
    }

    private function ownedRequest(Request $request, int $id): PrescriptionRequest
    {
        return PrescriptionRequest::query()->where('customer_id', $request->user()->id)->findOrFail($id);
    }

    private function present(PrescriptionRequest $rx): array
    {
        return [
            'id' => $rx->id,
            'reference' => $rx->reference,
            'patient_name' => $rx->patient_name,
            'note' => $rx->note,
            'typed_medicines' => $rx->typed_medicines,
            'allow_substitutes' => $rx->allow_substitutes,
            'delivery_address' => $rx->delivery_address,
            'routing' => $rx->routing,
            'status' => $rx->status,
            'order_id' => $rx->order_id,
            // What became of the order, so a cancellation/refund is visible here too.
            'order' => $rx->relationLoaded('order') && $rx->order ? [
                'id' => $rx->order->id,
                'order_number' => $rx->order->order_number,
                'status' => $rx->order->status,
                'payment_method' => $rx->order->payment_method,
                'payment_status' => $rx->order->payment_status,
                'refund_status' => $rx->order->refund_status,
                'total' => (float) $rx->order->total,
            ] : null,
            'accepted_quote_id' => $rx->accepted_quote_id,
            'expires_at' => optional($rx->expires_at)->toIso8601String(),
            'files' => $rx->files->map(fn ($file) => self::fileLink($file)),
            // Pharmacies the customer can chat with (only ones that have looked at the request).
            'chat_pharmacies' => $rx->relationLoaded('targets')
                ? $rx->targets
                    ->whereIn('status', ['viewed', 'quoted'])
                    ->map(fn ($target) => ['id' => $target->restaurant_id, 'name' => optional($target->restaurant)->name])
                    ->values()
                : [],
            'quotes' => $rx->quotes
                ->whereIn('status', ['sent', 'accepted', 'expired'])
                ->map(fn ($quote) => [
                    'id' => $quote->id,
                    'status' => $quote->isActionable() || $quote->status !== 'sent' ? $quote->status : 'expired',
                    'pharmacy' => ['id' => $quote->restaurant_id, 'name' => optional($quote->restaurant)->name],
                    'subtotal' => $quote->subtotal,
                    'delivery_fee' => $quote->delivery_fee,
                    'discount' => $quote->discount,
                    'total' => $quote->total,
                    'eta_minutes' => $quote->eta_minutes,
                    'note' => $quote->note,
                    'valid_until' => optional($quote->valid_until)->toIso8601String(),
                    'available_count' => $quote->items->where('is_available', true)->count(),
                    'items_count' => $quote->items->count(),
                    'items' => $quote->items->map(fn ($item) => [
                        'id' => $item->id,
                        'name' => $item->name,
                        'quantity' => $item->quantity,
                        'unit_price' => $item->unit_price,
                        'mrp' => $item->mrp,
                        'is_available' => $item->is_available,
                        'is_substitute' => $item->is_substitute,
                        'substitute_for' => $item->substitute_for,
                        'is_rx_required' => $item->is_rx_required,
                    ]),
                ])->values(),
        ];
    }

    public static function fileLink(PrescriptionFile $file): array
    {
        return [
            'id' => $file->id,
            'mime' => $file->mime,
            'url' => URL::temporarySignedRoute('prescription.file', now()->addMinutes(15), ['file' => $file->id]),
        ];
    }
}
