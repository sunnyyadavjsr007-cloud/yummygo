<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RideBooking;
use App\Models\RideRentalPackage;
use App\Models\RideVehicleType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Services\RideAutoAssignDriverService;

class RideController extends Controller
{
    public function vehicleTypes()
    {
        $types = RideVehicleType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();


        return response()->json(['success' => true, 'data' => $types]);
    }

    /** GET /rides/vehicle-tiers */
    public function tiers()
    {
        $tiers = RideVehicleType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->map(fn (RideVehicleType $t) => $this->tierPayload($t))
            ->values();

        return response()->json(['success' => true, 'data' => $tiers]);
    }

    /** GET /rides/rental-packages */
    public function rentalPackages()
    {
        $packages = RideRentalPackage::query()
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('hours')
            ->get()
            ->map(fn (RideRentalPackage $p) => $this->packagePayload($p))
            ->values();

        return response()->json(['success' => true, 'data' => $packages]);
    }

    public function estimate(Request $request)
    {
        $request->merge(['vehicle_type_id' => $request->input('vehicle_type_id', $request->input('vehicle_tier_id'))]);

        $validator = Validator::make($request->all(), [
            'vehicle_type_id' => ['nullable', 'integer', Rule::exists('ride_vehicle_types', 'id')->where('is_active', true)],
            'pickup_lat' => ['required', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['required', 'numeric', 'between:-180,180'],
            'drop_lat' => ['required', 'numeric', 'between:-90,90'],
            'drop_lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $distanceKm = $this->distanceKm(
            (float) $request->input('pickup_lat'), (float) $request->input('pickup_lng'),
            (float) $request->input('drop_lat'), (float) $request->input('drop_lng'),
        );
        $durationMin = max(4, (int) ceil(($distanceKm / 24) * 60));

        $fares = RideVehicleType::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn (RideVehicleType $t) => [
                'vehicle_tier_id' => $t->id,
                'name' => $t->name,
                'total' => $this->fareFor($t, $distanceKm, $durationMin),
                'surge_multiplier' => (float) $t->surge_multiplier,
                'eta_mins' => (int) $t->eta_mins,
                'image_url' => $t->image_url,
            ])->values();

        $payload = [
            'success' => true,
            'distance_km' => round($distanceKm, 2),
            'duration_mins' => $durationMin,
            'fares' => $fares,
        ];
        if ($request->filled('vehicle_type_id')) {
            $payload['data'] = $this->pricePayload($request);
        }

        return response()->json($payload);
    }

    public function index(Request $request)
    {
        $bookings = RideBooking::query()
            ->where('user_id', $request->user()->id)
            ->with(['vehicleType', 'driver'])
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (RideBooking $booking) => $this->bookingPayload($booking));

        return response()->json(['success' => true, 'data' => $bookings]);
    }

    public function store(Request $request)
    {
        $request->merge(['vehicle_type_id' => $request->input('vehicle_type_id', $request->input('vehicle_tier_id'))]);

        $validator = Validator::make($request->all(), [
            'vehicle_type_id' => ['required', 'integer', Rule::exists('ride_vehicle_types', 'id')->where('is_active', true)],
            'pickup_address' => ['required', 'string', 'max:500'],
            'pickup_lat' => ['required', 'numeric'],
            'pickup_lng' => ['required', 'numeric'],
            'drop_address' => ['required', 'string', 'max:500'],
            'drop_lat' => ['required', 'numeric'],
            'drop_lng' => ['required', 'numeric'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $pricing = $this->pricePayload($request);
        $vehicle = $this->vehicleFor($request);

        $booking = RideBooking::create([
            'user_id' => $request->user()->id,
            'ride_vehicle_type_id' => $vehicle?->id,
            'pickup_address' => $request->input('pickup_address'),
            'pickup_lat' => $request->input('pickup_lat'),
            'pickup_lng' => $request->input('pickup_lng'),
            'drop_address' => $request->input('drop_address'),
            'drop_lat' => $request->input('drop_lat'),
            'drop_lng' => $request->input('drop_lng'),
            'distance_km' => $pricing['distance_km'],
            'duration_min' => $pricing['duration_min'],
            'fare' => $pricing['fare'],
            'payment_method' => $request->input('payment_method', 'cash'),
            'payment_status' => 'pending',
            'status' => $request->filled('scheduled_at') ? 'scheduled' : 'pending',
            'scheduled_at' => $request->input('scheduled_at'),
            'booking_type' => 'ride',
            'surge_multiplier' => $pricing['surge_multiplier'],
            'ride_number' => $this->newRideNumber(),
            'start_pin' => $this->newPin(),
            'meta' => ['pricing' => $pricing],
        ]);

        app(RideAutoAssignDriverService::class)->autoAssign($booking);
        $booking->refresh();

        $data = $this->bookingPayload($booking->load(['vehicleType', 'driver']));

        return response()->json([
            'success' => true,
            'message' => 'Ride booked successfully.',
            'id' => $booking->id,
            'ride_number' => $booking->ride_number,
            'status' => $this->publicStatus($booking->status),
            'start_pin' => $booking->start_pin,
            'driver' => $data['driver'],
            'data' => $data,
        ], 201);
    }

    /** POST /rides/rentals */
    public function storeRental(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'rental_package_id' => ['required', 'integer', Rule::exists('ride_rental_packages', 'id')->where('is_active', true)],
            'vehicle_type_id' => ['nullable', 'integer', Rule::exists('ride_vehicle_types', 'id')->where('is_active', true)],
            'pickup_address' => ['required', 'string', 'max:500'],
            'pickup_lat' => ['required', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['required', 'numeric', 'between:-180,180'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $package = RideRentalPackage::findOrFail((int) $request->input('rental_package_id'));
        $vehicleId = $request->input('vehicle_type_id') ?: $package->ride_vehicle_type_id
            ?: RideVehicleType::where('is_active', true)->orderBy('sort_order')->value('id');

        $booking = RideBooking::create([
            'user_id' => $request->user()->id,
            'ride_vehicle_type_id' => $vehicleId,
            'pickup_address' => $request->input('pickup_address'),
            'pickup_lat' => $request->input('pickup_lat'),
            'pickup_lng' => $request->input('pickup_lng'),
            'drop_address' => 'Hourly rental · ' . $package->name,
            'distance_km' => $package->km_included,
            'duration_min' => $package->hours * 60,
            'fare' => $package->price,
            'payment_method' => $request->input('payment_method', 'cash'),
            'payment_status' => 'pending',
            'status' => $request->filled('scheduled_at') ? 'scheduled' : 'pending',
            'scheduled_at' => $request->input('scheduled_at'),
            'booking_type' => 'rental',
            'ride_rental_package_id' => $package->id,
            'ride_number' => $this->newRideNumber(),
            'start_pin' => $this->newPin(),
            'meta' => ['rental' => $this->packagePayload($package)],
        ]);

        app(RideAutoAssignDriverService::class)->autoAssign($booking);
        $booking->refresh();
        $data = $this->bookingPayload($booking->load(['vehicleType', 'driver']));

        return response()->json([
            'success' => true,
            'message' => 'Rental booked successfully.',
            'id' => $booking->id,
            'ride_number' => $booking->ride_number,
            'status' => $this->publicStatus($booking->status),
            'start_pin' => $booking->start_pin,
            'driver' => $data['driver'],
            'data' => $data,
        ], 201);
    }

    /** GET /rides/{id}/track */
    public function track(Request $request, RideBooking $rideBooking)
    {
        $this->authorizeCustomerRide($request, $rideBooking);
        $rideBooking->load(['vehicleType', 'driver']);
        $driver = $rideBooking->driver;

        $eta = null;
        $driverLoc = null;
        if ($driver && $driver->latitude !== null && $driver->longitude !== null) {
            $driverLoc = ['lat' => (float) $driver->latitude, 'lng' => (float) $driver->longitude];
            $target = in_array($rideBooking->status, ['ongoing'], true)
                ? [(float) $rideBooking->drop_lat, (float) $rideBooking->drop_lng]
                : [(float) $rideBooking->pickup_lat, (float) $rideBooking->pickup_lng];
            if ($target[0] || $target[1]) {
                $km = $this->distanceKm($driverLoc['lat'], $driverLoc['lng'], $target[0], $target[1]);
                $eta = max(1, (int) ceil(($km / 24) * 60));
            }
        }

        return response()->json([
            'success' => true,
            'id' => $rideBooking->id,
            'ride_number' => $rideBooking->ride_number,
            'status' => $this->publicStatus($rideBooking->status),
            'raw_status' => $rideBooking->status,
            'start_pin' => in_array($rideBooking->status, ['ongoing', 'completed', 'cancelled'], true) ? null : $rideBooking->start_pin,
            'eta_mins' => $eta,
            'driver_location' => $driverLoc,
            'pickup' => ['lat' => (float) $rideBooking->pickup_lat, 'lng' => (float) $rideBooking->pickup_lng, 'address' => $rideBooking->pickup_address],
            'drop' => ['lat' => (float) $rideBooking->drop_lat, 'lng' => (float) $rideBooking->drop_lng, 'address' => $rideBooking->drop_address],
            'driver' => $this->bookingPayload($rideBooking)['driver'],
            'fare' => (float) $rideBooking->fare,
            'vehicle_name' => $rideBooking->vehicleType?->name ?? 'Ride',
            'distance_km' => (float) $rideBooking->distance_km,
            'duration_min' => $rideBooking->duration_min,
            'payment_method' => $rideBooking->payment_method,
            'completed_at' => $rideBooking->completed_at?->toIso8601String(),
            'rating' => $rideBooking->customer_rating,
            'tracking_steps' => $this->trackingSteps($rideBooking->status),
        ]);
    }

    /** POST /rides/{id}/rate - customer rates the driver after a completed trip. */
    public function rate(Request $request, RideBooking $rideBooking)
    {
        $this->authorizeCustomerRide($request, $rideBooking);

        if ($rideBooking->status !== 'completed') {
            return response()->json(['success' => false, 'message' => 'You can rate a ride once it is completed.'], 422);
        }
        if ($rideBooking->customer_rating) {
            return response()->json(['success' => false, 'message' => 'You have already rated this ride.'], 422);
        }

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'feedback' => ['nullable', 'string', 'max:500'],
        ]);

        $rideBooking->update([
            'customer_rating' => $data['rating'],
            'customer_feedback' => $data['feedback'] ?? null,
            'rated_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Thanks for rating your ride.', 'rating' => $rideBooking->customer_rating]);
    }

    /**
     * GET /rides/nearby-vehicles?lat=&lng= - real, online, ride-enabled drivers around a point, for the map.
     * Positions are rounded (~100 m) and carry no driver identity.
     */
    public function nearbyVehicles(Request $request)
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'between:0.5,15'],
        ]);
        $radius = (float) ($data['radius_km'] ?? 5);
        $assign = app(RideAutoAssignDriverService::class);

        $vehicles = \App\Models\User::role('delivery_partner')
            ->where('is_active', true)
            ->where('ride_service_enabled', true)
            ->get()
            ->filter(fn ($d) => $assign->driverIsOnline($d))
            ->map(function ($d) use ($assign, $data, $radius) {
                $loc = $assign->driverLocation($d);
                if (! $loc) {
                    return null;
                }
                $km = $this->distanceKm((float) $data['lat'], (float) $data['lng'], $loc['lat'], $loc['lng']);
                if ($km > $radius) {
                    return null;
                }
                $type = strtolower((string) $d->vehicle_type);
                $kind = str_contains($type, 'bike') || str_contains($type, 'two') ? 'bike'
                    : (str_contains($type, 'auto') || str_contains($type, 'rickshaw') ? 'auto' : 'cab');

                return ['type' => $kind, 'lat' => round($loc['lat'], 3), 'lng' => round($loc['lng'], 3), 'distance_km' => round($km, 1)];
            })
            ->filter()
            ->sortBy('distance_km')
            ->take(25)
            ->values();

        return response()->json(['success' => true, 'data' => $vehicles]);
    }

    public function show(Request $request, RideBooking $rideBooking)
    {
        $this->authorizeCustomerRide($request, $rideBooking);

        return response()->json([
            'success' => true,
            'data' => $this->bookingPayload($rideBooking->load(['vehicleType', 'driver'])),
        ]);
    }

    public function cancel(Request $request, RideBooking $rideBooking)
    {
        $this->authorizeCustomerRide($request, $rideBooking);

        if (! in_array($rideBooking->status, ['pending', 'scheduled', 'accepted'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This ride can no longer be cancelled from the app.',
            ], 422);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:250'],
        ]);

        $meta = $rideBooking->meta ?? [];
        $meta['cancelled_by'] = 'customer';
        $meta['cancel_reason'] = $validated['reason'] ?? null;
        $meta['cancelled_at'] = now()->toIso8601String();

        $rideBooking->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancel_reason' => $validated['reason'] ?? null,
            'meta' => $meta,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ride cancelled successfully.',
            'data' => $this->bookingPayload($rideBooking->fresh(['vehicleType', 'driver'])),
        ]);
    }

    public function driverIndex(Request $request)
    {
        $this->authorizeDriver($request);

        // open requests are only the tiers this driver's vehicle may take
        $tiers = (new \App\Services\DriverEligibility())->allowedRideTierIds($request->user());
        $bookings = RideBooking::query()
            ->with(['vehicleType', 'driver', 'user'])
            ->where(function ($query) use ($request, $tiers) {
                $query->where('driver_id', $request->user()->id)
                    ->orWhere(function ($pending) use ($tiers) {
                        $pending->whereNull('driver_id')
                            ->whereIn('status', ['pending', 'scheduled'])
                            ->where(fn ($t) => $t->whereNull('ride_vehicle_type_id')->orWhereIn('ride_vehicle_type_id', $tiers ?: [0]));
                    });
            })
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (RideBooking $booking) => $this->bookingPayload($booking, false));

        return response()->json(['success' => true, 'data' => $bookings]);
    }

    public function driverAccept(Request $request, RideBooking $rideBooking)
    {
        $this->authorizeDriver($request);

        if ($rideBooking->driver_id && (int) $rideBooking->driver_id !== (int) $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'This ride is already assigned to another driver.',
            ], 422);
        }

        if (! in_array($rideBooking->status, ['pending', 'scheduled', 'accepted'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This ride cannot be accepted now.',
            ], 422);
        }

        $elig = new \App\Services\DriverEligibility();
        if ($code = $elig->rideFailure($request->user(), $rideBooking->ride_vehicle_type_id ? (int) $rideBooking->ride_vehicle_type_id : null)) {
            return response()->json(['success' => false, 'code' => $code, 'message' => $elig->message($code, $request->user())], 422);
        }

        if (app(\App\Services\RideEarnings::class)->blockedByCashDue((int) $request->user()->id)) {
            return response()->json([
                'success' => false,
                'code' => 'cash_due_limit',
                'message' => 'You owe more cash commission than the limit allows. Settle it with admin to take new rides.',
            ], 422);
        }

        $rideBooking->update([
            'driver_id' => $request->user()->id,
            'status' => 'accepted',
            'accepted_at' => $rideBooking->accepted_at ?: now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ride accepted.',
            'data' => $this->bookingPayload($rideBooking->fresh(['vehicleType', 'driver']), false),
        ]);
    }

    public function driverUpdateStatus(Request $request, RideBooking $rideBooking)
    {
        $this->authorizeDriver($request);
        abort_unless((int) $rideBooking->driver_id === (int) $request->user()->id, 403, 'Ride is not assigned to you.');

        $validated = $request->validate([
            'status' => ['required', 'in:pick_up,ongoing,completed,cancelled'],
            'pin' => ['nullable', 'string', 'max:6'],
        ]);

        // The rider's start PIN proves the right passenger is in the vehicle.
        if ($validated['status'] === 'ongoing' && $rideBooking->start_pin
            && ! hash_equals((string) $rideBooking->start_pin, (string) ($validated['pin'] ?? ''))) {
            return response()->json(['success' => false, 'message' => 'Incorrect start PIN. Ask the rider for the 4-digit PIN.'], 422);
        }

        $updates = ['status' => $validated['status']];
        if ($validated['status'] === 'completed') {
            $updates['completed_at'] = $rideBooking->completed_at ?: now();
            if ($rideBooking->payment_method === 'cash') {
                $updates['payment_status'] = 'paid';
            }
        }
        if ($validated['status'] === 'cancelled') {
            $updates['cancelled_at'] = $rideBooking->cancelled_at ?: now();
        }

        $rideBooking->update($updates);
        if ($validated['status'] === 'completed') {
            app(\App\Services\RideEarnings::class)->settle($rideBooking->fresh());
        }

        return response()->json([
            'success' => true,
            'message' => 'Ride status updated.',
            'data' => $this->bookingPayload($rideBooking->fresh(['vehicleType', 'driver']), false),
        ]);
    }

    private function pricePayload(Request $request): array
    {
        $vehicle = $this->vehicleFor($request);
        abort_unless($vehicle, 422, 'Ride vehicle type is not active.');

        $baseFare = (float) $vehicle->base_fare;
        $perKmFare = (float) $vehicle->per_km_fare;
        $perMinuteFare = (float) $vehicle->per_minute_fare;
        $minimumFare = (float) $vehicle->minimum_fare;
        $distanceKm = $this->distanceKm(
            (float) $request->input('pickup_lat'),
            (float) $request->input('pickup_lng'),
            (float) $request->input('drop_lat'),
            (float) $request->input('drop_lng'),
        );
        $durationMin = max(4, (int) ceil(($distanceKm / 24) * 60));
        $fare = $this->fareFor($vehicle, $distanceKm, $durationMin);

        return [
            'vehicle_type_id' => $vehicle->id,
            'vehicle_name' => $vehicle->name,
            'distance_km' => round($distanceKm, 2),
            'duration_min' => $durationMin,
            'duration_mins' => $durationMin,
            'surge_multiplier' => (float) $vehicle->surge_multiplier,
            'fare' => $fare,
            'currency' => 'INR',
        ];
    }

    private function fareFor(RideVehicleType $v, float $distanceKm, int $durationMin): float
    {
        $raw = (float) $v->base_fare + ($distanceKm * (float) $v->per_km_fare) + ($durationMin * (float) $v->per_minute_fare);
        $fare = max((float) $v->minimum_fare, $raw) * max(1.0, (float) $v->surge_multiplier);

        // Whole rupees, like every ride app: the price shown is the price charged.
        return (float) round($fare);
    }

    private function tierPayload(RideVehicleType $t): array
    {
        return [
            'id' => $t->id,
            'name' => $t->name,
            'slug' => $t->slug,
            'base_fare' => (float) $t->base_fare,
            'per_km_rate' => (float) $t->per_km_fare,
            'per_min_rate' => (float) $t->per_minute_fare,
            'minimum_fare' => (float) $t->minimum_fare,
            'capacity' => (int) $t->capacity,
            'eta_mins' => (int) $t->eta_mins,
            'surge_multiplier' => (float) $t->surge_multiplier,
            'icon' => $t->icon,
            'image_url' => $t->image_url,
        ];
    }

    private function packagePayload(RideRentalPackage $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'hours' => (int) $p->hours,
            'km_included' => (int) $p->km_included,
            'price' => (float) $p->price,
            'extra_km_fare' => (float) $p->extra_km_fare,
            'extra_hour_fare' => (float) $p->extra_hour_fare,
            'vehicle_type_id' => $p->ride_vehicle_type_id,
        ];
    }

    private function newRideNumber(): string
    {
        do {
            $n = 'RD' . now()->format('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        } while (RideBooking::where('ride_number', $n)->exists());

        return $n;
    }

    private function newPin(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** Maps internal statuses to the customer-facing lifecycle. */
    private function publicStatus(string $status): string
    {
        return match ($status) {
            'pending', 'scheduled' => 'searching',
            'accepted' => 'driver_assigned',
            'pick_up' => 'arriving',
            'ongoing' => 'in_progress',
            default => $status,
        };
    }

    private function bookingPayload(RideBooking $booking, bool $showPin = true): array
    {
        $driver = $booking->driver;
        $customer = $booking->user;
        $vehicle = $booking->vehicleType;
        $status = (string) $booking->status;

        return [
            'id' => $booking->id,
            'booking_id' => $booking->id,
            'ride_number' => $booking->ride_number,
            'booking_type' => $booking->booking_type ?? 'ride',
            'start_pin' => $showPin && in_array($status, ['pending', 'scheduled', 'accepted', 'pick_up'], true) ? $booking->start_pin : null,
            'public_status' => $this->publicStatus($status),
            'surge_multiplier' => (float) ($booking->surge_multiplier ?? 1),
            'vehicle_name' => $vehicle?->name ?? 'Ride',
            'vehicle_type' => $vehicle,
            'pickup_address' => $booking->pickup_address,
            'pickup_lat' => $booking->pickup_lat,
            'pickup_lng' => $booking->pickup_lng,
            'drop_address' => $booking->drop_address,
            'drop_lat' => $booking->drop_lat,
            'drop_lng' => $booking->drop_lng,
            'distance_km' => (float) $booking->distance_km,
            'duration_min' => $booking->duration_min,
            'fare' => (float) $booking->fare,
            'payment_method' => $booking->payment_method,
            'payment_status' => $booking->payment_status,
            'status' => $status,
            'status_label' => ucwords(str_replace('_', ' ', $status)),
            'can_cancel' => in_array($status, ['pending', 'scheduled', 'accepted'], true),
            'scheduled_at' => $booking->scheduled_at?->toIso8601String(),
            'accepted_at' => $booking->accepted_at?->toIso8601String(),
            'completed_at' => $booking->completed_at?->toIso8601String(),
            'cancelled_at' => $booking->cancelled_at?->toIso8601String(),
            'driver' => $driver ? [
                'id' => $driver->id,
                'name' => $driver->name,
                'phone' => $driver->phone,
                'vehicle_type' => $driver->vehicle_type,
                'vehicle_number' => $driver->vehicle_number,
            ] : null,
            'customer' => $customer ? [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
            ] : null,
            'tracking_steps' => $this->trackingSteps($status),
            'created_at' => $booking->created_at?->toIso8601String(),
        ];
    }

    private function vehicleFor(Request $request): ?RideVehicleType
    {
        return RideVehicleType::query()
            ->where('is_active', true)
            ->whereKey((int) $request->input('vehicle_type_id'))
            ->first();
    }

    private function authorizeCustomerRide(Request $request, RideBooking $booking): void
    {
        abort_unless((int) $booking->user_id === (int) $request->user()->id, 403, 'Ride booking not found.');
    }

    private function authorizeDriver(Request $request): void
    {
        abort_unless(
            $request->user()?->hasRole('delivery_partner') || $request->user()?->hasRole('driver'),
            403,
            'Driver access required.'
        );
    }

    private function trackingSteps(string $status): array
    {
        if (in_array($status, ['cancelled', 'canceled'], true)) {
            return [['key' => 'cancelled', 'label' => 'Ride cancelled', 'active' => true]];
        }

        $steps = [
            'pending' => $status === 'scheduled' ? 'Ride scheduled' : 'Finding driver',
            'accepted' => 'Driver assigned',
            'pick_up' => 'Driver arriving',
            'ongoing' => 'On trip',
            'completed' => 'Completed',
        ];

        return collect($steps)->map(fn ($label, $key) => [
            'key' => $key,
            'label' => $label,
            'active' => $this->statusRank($status) >= $this->statusRank($key),
        ])->values()->all();
    }

    private function statusRank(string $status): int
    {
        $rank = array_search($status, ['pending', 'scheduled', 'accepted', 'pick_up', 'ongoing', 'completed'], true);

        return $rank === false ? 0 : $rank;
    }

    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        $a = min(1, max(0, $a));

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
