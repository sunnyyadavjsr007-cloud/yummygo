<?php

namespace App\Services;

use App\Helpers\FirebaseHelper;
use App\Models\AppSetting;
use App\Models\Order;
use App\Models\PrescriptionEvent;
use App\Models\PrescriptionFile;
use App\Models\PrescriptionMessage;
use App\Models\PrescriptionQuote;
use App\Models\PrescriptionRequest;
use App\Models\PrescriptionRequestTarget;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Prescription -> quotation -> order workflow for pharmacy stores.
 *
 * A pharmacy is a Restaurant row with service_type = 'pharmacy' and a
 * pharmacy_verified_at timestamp (admin-approved drug licence).
 */
class PrescriptionService
{
    public const DISK = 'local'; // private disk, files are only served through signed URLs

    public function __construct(protected ?FirebaseHelper $firebase = null)
    {
        $this->firebase ??= new FirebaseHelper();
    }

    public static function setting(string $key, mixed $default): mixed
    {
        $value = AppSetting::getValue($key, $default);

        return ($value === null || $value === '') ? $default : $value;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function createRequest(User $customer, array $data, array $files): PrescriptionRequest
    {
        $routing = ! empty($data['restaurant_id']) ? 'single' : 'broadcast';
        $radius = (float) self::setting('pharmacy_broadcast_radius_km', 5);

        if ($routing === 'single') {
            $pharmacy = $this->verifiedPharmacies()->whereKey($data['restaurant_id'])->first();
            if (! $pharmacy) {
                throw new \RuntimeException('This pharmacy is not available for prescription orders.');
            }
            $targets = collect([$pharmacy]);
        } else {
            $targets = $this->verifiedPharmacies()
                ->nearby((float) $data['delivery_lat'], (float) $data['delivery_lng'], $radius)
                ->get();
            if ($targets->isEmpty()) {
                throw new \RuntimeException('No verified pharmacy delivers to your location yet.');
            }
        }

        return DB::transaction(function () use ($customer, $data, $files, $routing, $radius, $targets) {
            $request = PrescriptionRequest::create([
                'reference' => 'RX' . now()->format('ymd') . strtoupper(Str::random(5)),
                'customer_id' => $customer->id,
                'patient_name' => $data['patient_name'],
                'note' => $data['note'] ?? null,
                'typed_medicines' => $data['typed_medicines'] ?? null,
                'allow_substitutes' => (bool) ($data['allow_substitutes'] ?? true),
                'delivery_address' => $data['delivery_address'],
                'delivery_lat' => $data['delivery_lat'],
                'delivery_lng' => $data['delivery_lng'],
                'customer_phone' => $data['customer_phone'] ?? $customer->phone,
                'routing' => $routing,
                'radius_km' => $routing === 'broadcast' ? $radius : null,
                'status' => 'requested',
                'expires_at' => now()->addMinutes((int) self::setting('pharmacy_request_ttl_minutes', 180)),
            ]);

            foreach ($files as $file) {
                $request->files()->create([
                    'path' => $file->store('prescriptions/' . now()->format('Y/m'), self::DISK),
                    'mime' => $file->getClientMimeType(),
                    'size' => $file->getSize(),
                ]);
            }

            $this->log($request, $customer, 'created', ['targets' => $targets->pluck('id')]);
            $this->addTargets($request, $targets);

            return $request;
        });
    }

    /**
     * Create targets for [$pharmacies] (skipping ones already targeted) and alert them.
     *
     * @param  Collection<int, Restaurant>  $pharmacies
     */
    protected function addTargets(PrescriptionRequest $request, Collection $pharmacies): int
    {
        $existing = $request->targets()->pluck('restaurant_id')->all();
        $added = 0;

        foreach ($pharmacies->reject(fn ($pharmacy) => in_array($pharmacy->id, $existing, true)) as $pharmacy) {
            $target = $request->targets()->create(['restaurant_id' => $pharmacy->id]);
            $added++;
            DB::afterCommit(fn () => $this->pushToPharmacy(
                $pharmacy,
                'New prescription request',
                "{$request->patient_name} - tap to review and quote.",
                $request,
                $target->id,
            ));
        }

        return $added;
    }

    /**
     * Scheduled SLA check: a broadcast request nobody has quoted within the SLA
     * window is widened to a larger radius once, and the customer is told.
     */
    public function escalateUnquoted(): int
    {
        $sla = (int) self::setting('pharmacy_sla_minutes', 10);
        if ($sla <= 0) {
            return 0;
        }

        $widened = (float) self::setting('pharmacy_widen_radius_km', 10);
        $count = 0;

        PrescriptionRequest::query()
            ->where('status', 'requested')
            ->where('routing', 'broadcast')
            ->whereNull('escalated_at')
            ->where('created_at', '<=', now()->subMinutes($sla))
            ->where('expires_at', '>', now())
            ->get()
            ->each(function (PrescriptionRequest $request) use ($widened, &$count) {
                $request->update(['escalated_at' => now(), 'radius_km' => max((float) $request->radius_km, $widened)]);

                $nearby = $this->verifiedPharmacies()
                    ->nearby($request->delivery_lat, $request->delivery_lng, $widened)
                    ->get();
                $added = $this->addTargets($request, $nearby);

                $this->log($request, null, 'escalated', ['radius_km' => $widened, 'added' => $added]);
                $this->pushToCustomer(
                    $request,
                    'Still looking for pharmacies',
                    $added > 0
                        ? "We widened the search and sent your prescription to {$added} more pharmacies."
                        : 'No quote yet. We will keep your request open and notify you when one arrives.',
                );
                $count++;
            });

        return $count;
    }

    // ---- Chat (one thread per request + pharmacy) ----

    public function messages(PrescriptionRequest $request, int $restaurantId, string $viewerRole)
    {
        $this->assertThread($request, $restaurantId);

        PrescriptionMessage::query()
            ->where('prescription_request_id', $request->id)
            ->where('restaurant_id', $restaurantId)
            ->where('sender_role', '!=', $viewerRole)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return PrescriptionMessage::query()
            ->where('prescription_request_id', $request->id)
            ->where('restaurant_id', $restaurantId)
            ->orderBy('id')
            ->limit(200)
            ->get();
    }

    public function postMessage(PrescriptionRequest $request, int $restaurantId, User $sender, string $role, string $body): PrescriptionMessage
    {
        $this->assertThread($request, $restaurantId);

        if (! in_array($request->status, [...PrescriptionRequest::OPEN_STATUSES, 'accepted'], true)) {
            throw new \RuntimeException('This conversation is closed.');
        }

        $message = PrescriptionMessage::create([
            'prescription_request_id' => $request->id,
            'restaurant_id' => $restaurantId,
            'sender_id' => $sender->id,
            'sender_role' => $role,
            'body' => $body,
        ]);

        if ($role === 'customer') {
            $target = $request->targets()->where('restaurant_id', $restaurantId)->first();
            $this->pushToPharmacy(Restaurant::find($restaurantId), 'Message from customer', $body, $request, $target?->id, 'message');
        } else {
            $this->pushToCustomer($request, 'Message from pharmacy', $body, 'message', $restaurantId);
        }

        return $message;
    }

    protected function assertThread(PrescriptionRequest $request, int $restaurantId): void
    {
        if (! $request->targets()->where('restaurant_id', $restaurantId)->exists()) {
            abort(404);
        }
    }

    public function verifiedPharmacies()
    {
        return Restaurant::query()
            ->where('service_type', 'pharmacy')
            ->whereNotNull('pharmacy_verified_at');
    }

    public function pharmacyForUser(User $user): ?Restaurant
    {
        return $this->verifiedPharmacies()->where('owner_id', $user->id)->first();
    }

    public function markViewed(PrescriptionRequestTarget $target): void
    {
        if ($target->status === 'sent') {
            $target->update(['status' => 'viewed', 'viewed_at' => now()]);
        }
    }

    public function verifyRx(PrescriptionRequestTarget $target, User $pharmacist, bool $approved, ?string $reason = null): void
    {
        $this->assertOpen($target->request);

        $target->update([
            'rx_status' => $approved ? 'verified' : 'rejected',
            'verified_by' => $pharmacist->id,
            'verified_at' => now(),
            'rx_reject_reason' => $approved ? null : $reason,
        ]);

        $this->log($target->request, $pharmacist, $approved ? 'rx_verified' : 'rx_rejected', [
            'restaurant_id' => $target->restaurant_id,
            'reason' => $reason,
        ]);

        if (! $approved) {
            $this->pushToCustomer($target->request, 'Prescription needs attention', $reason ?: 'The pharmacist could not verify your prescription.');
        }
    }

    public function decline(PrescriptionRequestTarget $target, User $pharmacist, ?string $reason): void
    {
        $target->update(['status' => 'declined', 'decline_reason' => $reason]);
        $this->log($target->request, $pharmacist, 'declined', ['restaurant_id' => $target->restaurant_id, 'reason' => $reason]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function submitQuote(PrescriptionRequestTarget $target, User $pharmacist, array $items, array $meta): PrescriptionQuote
    {
        $request = $target->request;
        $this->assertOpen($request);

        if (in_array($target->status, ['declined'], true)) {
            throw new \RuntimeException('You declined this request.');
        }

        $needsRx = collect($items)->contains(fn ($item) => ! empty($item['is_rx_required']));
        if ($needsRx) {
            if ($request->files()->doesntExist()) {
                throw new \RuntimeException('Prescription-only medicines need an uploaded prescription.');
            }
            if ($target->rx_status !== 'verified') {
                throw new \RuntimeException('Verify the prescription before quoting prescription-only medicines.');
            }
        }

        $maxValidity = (int) self::setting('pharmacy_max_quote_validity_minutes', 120);
        $validity = min(max((int) ($meta['valid_minutes'] ?? 60), 5), $maxValidity);

        return DB::transaction(function () use ($target, $pharmacist, $items, $meta, $request, $validity) {
            $previous = PrescriptionQuote::query()
                ->where('prescription_request_id', $request->id)
                ->where('restaurant_id', $target->restaurant_id)
                ->where('status', 'sent');
            $version = (int) (clone $previous)->max('version') + 1;
            $previous->update(['status' => 'superseded']);

            $subtotal = collect($items)
                ->filter(fn ($item) => $item['is_available'] ?? true)
                ->sum(fn ($item) => (int) $item['quantity'] * (float) $item['unit_price']);
            $deliveryFee = (float) ($meta['delivery_fee'] ?? 0);
            $discount = min((float) ($meta['discount'] ?? 0), $subtotal);

            $quote = PrescriptionQuote::create([
                'prescription_request_id' => $request->id,
                'restaurant_id' => $target->restaurant_id,
                'created_by' => $pharmacist->id,
                'subtotal' => round($subtotal, 2),
                'delivery_fee' => round($deliveryFee, 2),
                'discount' => round($discount, 2),
                'total' => round($subtotal + $deliveryFee - $discount, 2),
                'eta_minutes' => $meta['eta_minutes'] ?? null,
                'note' => $meta['note'] ?? null,
                'valid_until' => now()->addMinutes($validity),
                'status' => 'sent',
                'version' => $version,
            ]);

            foreach ($items as $item) {
                $quote->items()->create([
                    'menu_item_id' => $item['menu_item_id'] ?? null,
                    'name' => $item['name'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'] ?? 0,
                    'mrp' => $item['mrp'] ?? null,
                    'is_available' => $item['is_available'] ?? true,
                    'is_substitute' => $item['is_substitute'] ?? false,
                    'substitute_for' => $item['substitute_for'] ?? null,
                    'is_rx_required' => $item['is_rx_required'] ?? false,
                ]);
            }

            $target->update(['status' => 'quoted']);
            $request->update(['status' => 'quoted']);
            $this->log($request, $pharmacist, 'quoted', ['quote_id' => $quote->id, 'total' => $quote->total]);
            $this->pushToCustomer($request, 'New quote received', ($target->restaurant->name ?? 'A pharmacy') . ' quoted ' . number_format($quote->total, \App\Models\AppSetting::currencyDecimals()) . '.');

            return $quote;
        });
    }

    /**
     * Customer accepts a quote (optionally dropping lines) and an order is created.
     *
     * @param  array<int, bool>  $choices  quote_item_id => keep
     */
    public function acceptQuote(User $customer, PrescriptionQuote $quote, array $choices, string $paymentMethod): Order
    {
        return DB::transaction(function () use ($customer, $quote, $choices, $paymentMethod) {
            $quote = PrescriptionQuote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $request = PrescriptionRequest::query()->whereKey($quote->prescription_request_id)->lockForUpdate()->firstOrFail();

            abort_unless((int) $request->customer_id === (int) $customer->id, 403);

            if (! $request->isOpen() || ! $quote->isActionable()) {
                throw new \RuntimeException('This quote has expired. Ask the pharmacy to re-quote.');
            }

            $target = $request->targets()->where('restaurant_id', $quote->restaurant_id)->firstOrFail();

            $lines = $quote->items()->get()->each(function ($line) use ($choices, $request) {
                $keep = $choices[$line->id] ?? true;
                if ($line->is_substitute && ! $request->allow_substitutes) {
                    $keep = false;
                }
                $line->accepted = $line->is_available && $keep;
            });

            $kept = $lines->filter(fn ($line) => $line->accepted);
            if ($kept->isEmpty()) {
                throw new \RuntimeException('Select at least one medicine to order.');
            }

            if ($kept->contains(fn ($line) => $line->is_rx_required) && $target->rx_status !== 'verified') {
                throw new \RuntimeException('Prescription has not been verified by the pharmacist.');
            }

            $subtotal = round($kept->sum(fn ($line) => $line->quantity * $line->unit_price), 2);
            // Pro-rate the pharmacy discount if lines were dropped.
            $discount = $quote->subtotal > 0 ? round($quote->discount * ($subtotal / $quote->subtotal), 2) : 0;
            $total = round($subtotal + $quote->delivery_fee - $discount, 2);

            $codMax = (float) self::setting('pharmacy_cod_max_amount', 0);
            if ($paymentMethod === 'cod' && $codMax > 0 && $total > $codMax) {
                throw new \RuntimeException('Cash on delivery is limited to ' . number_format($codMax, \App\Models\AppSetting::currencyDecimals()) . '. Please pay online.');
            }

            $order = Order::create([
                'order_number' => $this->orderNumber(),
                'service_type' => 'pharmacy',
                'customer_id' => $customer->id,
                'restaurant_id' => $quote->restaurant_id,
                'order_type' => 'delivery',
                'items' => $kept->map(fn ($line) => [
                    'name' => $line->name,
                    'quantity' => $line->quantity,
                    'price' => $line->unit_price,
                    'menu_item_id' => $line->menu_item_id,
                    'is_substitute' => $line->is_substitute,
                    'is_rx_required' => $line->is_rx_required,
                ])->values()->all(),
                'subtotal' => $subtotal,
                'delivery_fee' => $quote->delivery_fee,
                'discount' => $discount,
                'tax' => 0,
                'total' => $total,
                'payment_method' => $paymentMethod,
                'delivery_payment_mode' => $paymentMethod === 'cod' ? 'cod' : 'online',
                'payment_status' => 'pending',
                'status' => $paymentMethod === 'cod' ? 'confirmed' : 'pending',
                'confirmed_at' => $paymentMethod === 'cod' ? now() : null,
                'customer_name' => $request->patient_name,
                'customer_phone' => $request->customer_phone,
                'customer_address' => $request->delivery_address,
                'delivery_address' => $request->delivery_address,
                'delivery_lat' => $request->delivery_lat,
                'delivery_lng' => $request->delivery_lng,
                'delivery_otp' => random_int(1000, 9999),
                'special_instructions' => 'Prescription order ' . $request->reference,
            ]);

            $kept->each->save();
            $lines->reject(fn ($line) => $line->accepted)->each->save();

            $quote->update(['status' => 'accepted']);
            $request->quotes()->where('id', '!=', $quote->id)->whereIn('status', ['sent'])->update(['status' => 'rejected']);
            $request->targets()->where('restaurant_id', '!=', $quote->restaurant_id)->update(['status' => 'declined', 'decline_reason' => 'Customer chose another pharmacy']);
            $request->update(['status' => 'accepted', 'accepted_quote_id' => $quote->id, 'order_id' => $order->id]);

            $this->log($request, $customer, 'accepted', ['quote_id' => $quote->id, 'order_id' => $order->id, 'total' => $total]);

            DB::afterCommit(function () use ($quote, $request, $target) {
                $this->pushToPharmacy($quote->restaurant, 'Quote accepted', "Prescription {$request->reference} is now an order.", $request, $target->id);
            });

            return $order;
        });
    }

    public function rejectQuote(User $customer, PrescriptionQuote $quote): void
    {
        abort_unless((int) $quote->request->customer_id === (int) $customer->id, 403);
        if ($quote->status === 'sent') {
            $quote->update(['status' => 'rejected']);
            $this->log($quote->request, $customer, 'quote_rejected', ['quote_id' => $quote->id]);
        }
    }

    public function cancel(User $customer, PrescriptionRequest $request): void
    {
        abort_unless((int) $request->customer_id === (int) $customer->id, 403);
        if (! in_array($request->status, PrescriptionRequest::OPEN_STATUSES, true)) {
            throw new \RuntimeException('This request can no longer be cancelled.');
        }

        $request->quotes()->where('status', 'sent')->update(['status' => 'rejected']);
        $request->update(['status' => 'cancelled']);
        $this->log($request, $customer, 'cancelled');
    }

    /** Scheduled: expire stale requests and quotes. */
    public function expireStale(): int
    {
        PrescriptionQuote::query()->where('status', 'sent')->where('valid_until', '<', now())->update(['status' => 'expired']);

        return PrescriptionRequest::query()
            ->whereIn('status', PrescriptionRequest::OPEN_STATUSES)
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);
    }

    /**
     * The prescription behind an order, when that order contains prescription-only
     * medicines (so the handover needs extra proof). Null for ordinary orders.
     */
    public function rxRequestForHandover(Order $order): ?PrescriptionRequest
    {
        if ($order->service_type !== 'pharmacy') {
            return null;
        }

        $hasRxLine = collect($order->items ?? [])->contains(fn ($line) => ! empty($line['is_rx_required']));

        return $hasRxLine ? PrescriptionRequest::query()->where('order_id', $order->id)->first() : null;
    }

    public function handoverPhotoRequired(): bool
    {
        return filter_var(self::setting('pharmacy_rx_handover_photo_required', false), FILTER_VALIDATE_BOOLEAN);
    }

    /** Store the driver's proof-of-handover photo privately and log it against the prescription. */
    public function recordHandoverProof(PrescriptionRequest $request, User $driver, UploadedFile $photo): void
    {
        $path = $photo->store('prescriptions/handover/' . now()->format('Y/m'), self::DISK);
        $this->log($request, $driver, 'handover_proof', ['path' => $path, 'order_id' => $request->order_id]);
    }

    /** Scheduled: delete prescription images after the retention window (days; 0 = keep forever). */
    public function purgeOldFiles(): int
    {
        $days = (int) self::setting('pharmacy_rx_retention_days', 90);
        if ($days <= 0) {
            return 0;
        }

        $count = 0;
        PrescriptionFile::query()
            ->whereHas('request', fn ($query) => $query->whereNotIn('status', PrescriptionRequest::OPEN_STATUSES)->where('updated_at', '<', now()->subDays($days)))
            ->each(function (PrescriptionFile $file) use (&$count) {
                \Storage::disk(self::DISK)->delete($file->path);
                $this->log($file->request, null, 'file_purged', ['file_id' => $file->id]);
                $file->delete();
                $count++;
            });

        return $count;
    }

    protected function assertOpen(PrescriptionRequest $request): void
    {
        if (! $request->isOpen()) {
            throw new \RuntimeException('This prescription request is closed.');
        }
    }

    protected function log(PrescriptionRequest $request, ?User $actor, string $event, array $meta = []): void
    {
        PrescriptionEvent::create([
            'prescription_request_id' => $request->id,
            'actor_id' => $actor?->id,
            'event' => $event,
            'meta' => $meta ?: null,
        ]);
    }

    protected function orderNumber(): string
    {
        do {
            $number = 'ORD' . now()->format('Ymd') . random_int(1000, 9999);
        } while (Order::where('order_number', $number)->exists());

        return $number;
    }

    protected function pushToCustomer(PrescriptionRequest $request, string $title, string $body, string $kind = 'status', ?int $restaurantId = null): void
    {
        $this->push($request->customer?->fcmTokenForApp('customer'), $title, $body, $request, 'customer', [
            'kind' => $kind,
            'restaurant_id' => (string) ($restaurantId ?? ''),
            'deep_link' => '/prescriptions/' . $request->id,
        ]);
    }

    protected function pushToPharmacy(?Restaurant $pharmacy, string $title, string $body, PrescriptionRequest $request, ?int $targetId = null, string $kind = 'request'): void
    {
        $this->push($pharmacy?->owner?->fcmTokenForApp('restaurant'), $title, $body, $request, 'pharmacist', [
            'kind' => $kind,
            'target_id' => (string) ($targetId ?? ''),
            'deep_link' => '/pharmacy/prescriptions' . ($targetId ? "/{$targetId}" : ''),
        ]);
    }

    protected function push(?string $token, string $title, string $body, PrescriptionRequest $request, string $role, array $extra = []): void
    {
        if (blank($token)) {
            return;
        }

        try {
            $this->firebase->sendToDevice($token, $title, $body, [
                'type' => 'prescription',
                'role' => $role,
                'prescription_id' => (string) $request->id,
                'reference' => $request->reference,
                'status' => $request->status,
                'notification_title' => $title,
                'notification_body' => $body,
                ...$extra,
            ]);
        } catch (\Throwable $exception) {
            \Log::warning('Prescription push failed.', ['message' => $exception->getMessage()]);
        }
    }
}
