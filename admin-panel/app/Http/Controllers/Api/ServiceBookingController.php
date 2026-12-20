<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\ServiceBooking;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCategory;
use App\Models\ServiceProfessional;
use App\Models\ServiceSlotTemplate;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Customer API for the "services" vertical — mirrors the contract in customerv2/MISSING_WORKFLOWS.md. */
class ServiceBookingController extends Controller
{
    private const MAX_ADVANCE_DAYS = 30;

    public function categories(): JsonResponse
    {
        $cats = ServiceCategory::active()
            ->withCount(['items as items_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('sort_order')->get()
            ->map(fn (ServiceCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'icon' => $c->icon,
                'image' => $c->image_url,
                'card_color' => $c->card_color,
                'description' => $c->description,
                'services_count' => (int) $c->items_count,
            ])->values();

        return response()->json(['success' => true, 'data' => $cats]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $items = ServiceCatalogItem::active()
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->when($request->filled('category_id'), fn ($q) => $q->where('service_category_id', (int) $request->input('category_id')))
            ->when($request->boolean('popular'), fn ($q) => $q->where('is_popular', true))
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%' . $request->input('q') . '%'))
            ->orderByDesc('is_popular')->orderBy('sort_order')->orderBy('name')
            ->limit(min(100, max(1, (int) $request->input('limit', 50))))
            ->get()
            ->map(fn (ServiceCatalogItem $i) => self::itemPayload($i))->values();

        return response()->json(['success' => true, 'data' => $items]);
    }

    public static function itemPayload(ServiceCatalogItem $i): array
    {
        return [
            'id' => $i->id,
            'category_id' => $i->service_category_id,
            'name' => $i->name,
            'description' => $i->description,
            'duration_mins' => (int) $i->duration_mins,
            'price' => (float) $i->price,
            'mrp' => (float) ($i->mrp ?: $i->price),
            'rating' => (float) $i->rating,
            'warranty_days' => (int) $i->warranty_days,
            'inclusions' => (array) $i->inclusions,
            'image' => $i->image_url,
            'is_popular' => (bool) $i->is_popular,
        ];
    }

    public function slots(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'service_id' => ['required', 'integer', 'exists:service_catalog_items,id'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $v->errors()], 422);
        }

        $date = Carbon::createFromFormat('Y-m-d', $request->input('date'))->startOfDay();
        if ($date->lt(now()->startOfDay()) || $date->gt(now()->addDays(self::MAX_ADVANCE_DAYS)->endOfDay())) {
            return response()->json(['success' => false, 'message' => 'Pick a date within the next ' . self::MAX_ADVANCE_DAYS . ' days.'], 422);
        }

        return response()->json([
            'success' => true,
            'date' => $date->toDateString(),
            'data' => $this->slotAvailability($date),
        ]);
    }

    /** @return array<int,array<string,mixed>> */
    private function slotAvailability(Carbon $date): array
    {
        $booked = ServiceBooking::query()
            ->whereDate('scheduled_date', $date->toDateString())
            ->where('status', '!=', 'cancelled')
            ->select('slot_start', DB::raw('count(*) as c'))
            ->groupBy('slot_start')->pluck('c', 'slot_start')
            ->mapWithKeys(fn ($c, $k) => [substr((string) $k, 0, 5) => (int) $c]);

        return ServiceSlotTemplate::where('is_active', true)->orderBy('start_time')->get()
            ->map(function (ServiceSlotTemplate $s) use ($booked, $date) {
                $used = (int) ($booked[substr($s->start_time, 0, 5)] ?? 0);
                $remaining = max(0, $s->capacity - $used);
                $start = Carbon::parse($date->toDateString() . ' ' . $s->start_time);
                $past = $start->lte(now()->addMinutes(30));

                return [
                    'id' => $s->id,
                    'label' => $s->label,
                    'start' => substr($s->start_time, 0, 5),
                    'end' => substr($s->end_time, 0, 5),
                    'remaining' => $remaining,
                    'available' => $remaining > 0 && ! $past,
                ];
            })->values()->all();
    }

    public function store(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'service_id' => ['required', 'integer', 'exists:service_catalog_items,id'],
            'address_id' => ['nullable', 'integer'],
            'address_text' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'date' => ['required', 'date_format:Y-m-d'],
            'slot_id' => ['nullable', 'integer', 'exists:service_slot_templates,id'],
            'time_slot' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', 'in:cash,wallet,online'],
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $v->errors()], 422);
        }

        $item = ServiceCatalogItem::active()->whereHas('category', fn ($q) => $q->where('is_active', true))->find($request->input('service_id'));
        if (! $item) {
            return response()->json(['success' => false, 'message' => 'This service is not available.'], 422);
        }

        $slot = $this->resolveSlot($request);
        if (! $slot) {
            return response()->json(['success' => false, 'message' => 'Select a valid time slot.'], 422);
        }

        $date = Carbon::createFromFormat('Y-m-d', $request->input('date'))->startOfDay();
        if ($date->lt(now()->startOfDay()) || $date->gt(now()->addDays(self::MAX_ADVANCE_DAYS)->endOfDay())) {
            return response()->json(['success' => false, 'message' => 'Pick a date within the next ' . self::MAX_ADVANCE_DAYS . ' days.'], 422);
        }
        if (Carbon::parse($date->toDateString() . ' ' . $slot->start_time)->lte(now()->addMinutes(30))) {
            return response()->json(['success' => false, 'message' => 'That slot is no longer available.'], 422);
        }

        [$addressText, $lat, $lng, $addressId] = $this->resolveAddress($request);
        if (! $addressText) {
            return response()->json(['success' => false, 'message' => 'Provide a service address.'], 422);
        }

        $booking = DB::transaction(function () use ($request, $item, $slot, $date, $addressText, $lat, $lng, $addressId) {
            // Re-count inside the transaction so concurrent requests cannot oversell a slot.
            $used = ServiceBooking::whereDate('scheduled_date', $date->toDateString())
                ->where('slot_start', 'like', substr($slot->start_time, 0, 5) . '%')->where('status', '!=', 'cancelled')->lockForUpdate()->count();
            if ($used >= $slot->capacity) {
                return null;
            }

            $pro = $this->pickProfessional($item, $date->toDateString(), $slot->start_time);

            return ServiceBooking::create([
                'booking_number' => ServiceBooking::nextNumber(),
                'user_id' => $request->user()->id,
                'service_catalog_item_id' => $item->id,
                'service_professional_id' => $pro?->id,
                'address_id' => $addressId,
                'address_text' => $addressText,
                'latitude' => $lat,
                'longitude' => $lng,
                'scheduled_date' => $date->toDateString(),
                'slot_start' => $slot->start_time,
                'slot_end' => $slot->end_time,
                'notes' => $request->input('notes'),
                'amount' => $item->price,
                'payment_method' => $request->input('payment_method', 'cash'),
                'payment_status' => 'pending',
                'status' => $pro ? 'pro_assigned' : 'confirmed',
                'assigned_at' => $pro ? now() : null,
                'start_pin' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                'meta' => ['service_name' => $item->name, 'duration_mins' => $item->duration_mins],
            ]);
        });

        if (! $booking) {
            return response()->json(['success' => false, 'message' => 'That slot just filled up. Please choose another.'], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Booking confirmed.',
            'id' => $booking->id,
            'booking_number' => $booking->booking_number,
            'status' => $booking->status,
            'start_pin' => $booking->start_pin,
            'professional' => $this->proPayload($booking->professional),
            'data' => $this->bookingPayload($booking->load(['item', 'professional'])),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = ServiceBooking::with(['item', 'professional'])
            ->where('user_id', $request->user()->id)
            ->latest('id')->limit(50)->get()
            ->map(fn (ServiceBooking $b) => $this->bookingPayload($b))->values();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function show(Request $request, ServiceBooking $booking): JsonResponse
    {
        $this->own($request, $booking);

        return response()->json(['success' => true, 'data' => $this->bookingPayload($booking->load(['item', 'professional']))]);
    }

    public function track(Request $request, ServiceBooking $booking): JsonResponse
    {
        $this->own($request, $booking);
        $booking->load(['item', 'professional']);

        return response()->json([
            'success' => true,
            'id' => $booking->id,
            'booking_number' => $booking->booking_number,
            'status' => $booking->status,
            'start_pin' => in_array($booking->status, ['confirmed', 'pro_assigned', 'arrived'], true) ? $booking->start_pin : null,
            'professional' => $this->proPayload($booking->professional),
            'steps' => $this->steps($booking->status),
            'scheduled_date' => $booking->scheduled_date?->toDateString(),
            'slot' => substr($booking->slot_start, 0, 5) . ' - ' . substr($booking->slot_end, 0, 5),
        ]);
    }

    public function cancel(Request $request, ServiceBooking $booking): JsonResponse
    {
        $this->own($request, $booking);
        if (! in_array($booking->status, ['confirmed', 'pro_assigned'], true)) {
            return response()->json(['success' => false, 'message' => 'This booking can no longer be cancelled.'], 422);
        }
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:250']])['reason'] ?? null;
        $booking->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason]);

        return response()->json(['success' => true, 'message' => 'Booking cancelled.', 'data' => $this->bookingPayload($booking->fresh(['item', 'professional']))]);
    }

    // ─────────── helpers ───────────
    private function own(Request $request, ServiceBooking $booking): void
    {
        abort_unless((int) $booking->user_id === (int) $request->user()->id, 404, 'Booking not found.');
    }

    private function resolveSlot(Request $request): ?ServiceSlotTemplate
    {
        $q = ServiceSlotTemplate::where('is_active', true);
        if ($request->filled('slot_id')) {
            return $q->find((int) $request->input('slot_id'));
        }
        $ts = trim((string) $request->input('time_slot', ''));
        if ($ts === '') {
            return null;
        }
        if (ctype_digit($ts)) {
            return $q->find((int) $ts);
        }

        return $q->get()->first(fn ($s) => substr($s->start_time, 0, 5) === substr($ts, 0, 5) || $s->label === $ts);
    }

    /** @return array{0:?string,1:?float,2:?float,3:?int} */
    private function resolveAddress(Request $request): array
    {
        if ($request->filled('address_id')) {
            $a = Address::where('user_id', $request->user()->id)->find((int) $request->input('address_id'));
            if ($a) {
                $text = trim(implode(', ', array_filter([$a->address, $a->city, $a->state, $a->pincode])));

                return [$text, $a->latitude !== null ? (float) $a->latitude : null, $a->longitude !== null ? (float) $a->longitude : null, $a->id];
            }
        }
        $text = trim((string) $request->input('address_text', ''));

        return [$text ?: null, $request->filled('latitude') ? (float) $request->input('latitude') : null, $request->filled('longitude') ? (float) $request->input('longitude') : null, null];
    }

    private function pickProfessional(ServiceCatalogItem $item, string $date, string $slotStart): ?ServiceProfessional
    {
        $busy = ServiceBooking::whereDate('scheduled_date', $date)
            ->where('slot_start', 'like', substr($slotStart, 0, 5) . '%')->where('status', '!=', 'cancelled')
            ->whereNotNull('service_professional_id')->pluck('service_professional_id')->all();

        return ServiceProfessional::where('is_active', true)
            ->whereNotIn('id', $busy)
            ->orderBy('jobs_completed')
            ->get()
            ->first(fn (ServiceProfessional $p) => $p->handlesCategory($item->service_category_id));
    }

    private function proPayload(?ServiceProfessional $p): ?array
    {
        return $p ? ['id' => $p->id, 'name' => $p->name, 'phone' => $p->phone, 'photo' => $p->photo_url, 'rating' => (float) $p->rating, 'jobs_completed' => (int) $p->jobs_completed] : null;
    }

    private function bookingPayload(ServiceBooking $b): array
    {
        return [
            'id' => $b->id,
            'booking_number' => $b->booking_number,
            'status' => $b->status,
            'status_label' => ucwords(str_replace('_', ' ', $b->status)),
            'service' => $b->item ? self::itemPayload($b->item) : ['name' => $b->meta['service_name'] ?? 'Service'],
            'scheduled_date' => $b->scheduled_date?->toDateString(),
            'slot_start' => substr($b->slot_start, 0, 5),
            'slot_end' => substr($b->slot_end, 0, 5),
            'address' => $b->address_text,
            'notes' => $b->notes,
            'amount' => (float) $b->amount,
            'payment_method' => $b->payment_method,
            'payment_status' => $b->payment_status,
            'start_pin' => in_array($b->status, ['confirmed', 'pro_assigned', 'arrived'], true) ? $b->start_pin : null,
            'can_cancel' => in_array($b->status, ['confirmed', 'pro_assigned'], true),
            'professional' => $this->proPayload($b->professional),
            'created_at' => $b->created_at?->toIso8601String(),
        ];
    }

    private function steps(string $status): array
    {
        $order = ['confirmed' => 'Booking confirmed', 'pro_assigned' => 'Professional assigned', 'arrived' => 'Professional arrived', 'in_progress' => 'Service in progress', 'completed' => 'Completed'];
        $rank = array_search($status, array_keys($order), true);

        return collect($order)->map(fn ($label, $key) => [
            'key' => $key,
            'label' => $label,
            'active' => $rank !== false && array_search($key, array_keys($order), true) <= $rank,
        ])->values()->all();
    }
}
