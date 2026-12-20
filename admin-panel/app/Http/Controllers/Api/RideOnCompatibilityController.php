<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Banner;
use App\Models\RideBooking;
use App\Models\RideVehicleType;
use App\Models\Service;
use App\Services\RideAutoAssignDriverService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

class RideOnCompatibilityController extends Controller
{
    public function generateToken(Request $request)
    {
        $validated = $request->validate([
            'user_token' => ['required', 'string'],
        ]);

        abort_unless(PersonalAccessToken::findToken($validated['user_token'])?->tokenable, 401, 'Invalid user token.');

        return response()->json([
            'status' => 200,
            'message' => 'Token generated.',
            'data' => ['token' => $validated['user_token']],
            'error' => null,
        ]);
    }

    public function serviceTypes()
    {
        $services = Service::query()
            ->where('is_active', true)
            ->whereIn('slug', ['ride', 'parcel'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->display_label ?: $service->name,
                'status' => 'active',
            ])
            ->values();

        return $this->ok(['service_types' => $services], 'Service types loaded.');
    }

    public function getAllCategories()
    {
        return $this->ok(['itemTypes' => $this->vehicleTypes()], 'Vehicle categories loaded.');
    }

    public function itemTypesByService()
    {
        return $this->ok(['item_types' => $this->vehicleTypes()], 'Vehicle types loaded.');
    }

    public function getItemPrices(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_type_id' => ['required', 'integer', Rule::exists('ride_vehicle_types', 'id')->where('is_active', true)],
            'distance' => ['required', 'numeric', 'min:0'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $vehicle = RideVehicleType::findOrFail((int) $request->input('item_type_id'));
        $distance = (float) $request->input('distance');
        $durationMin = max(4, (int) ceil(($distance / 24) * 60));
        $fare = $this->calculateFare($vehicle, $distance, $durationMin);
        $commissionPercent = (float) AppSetting::getValue('commission_rate', 0);
        $commissionAmount = round(($fare * $commissionPercent) / 100, 2);

        return $this->ok([
            'distance' => round($distance, 2),
            'price_per_km' => $this->money($vehicle->per_km_fare),
            'price_before_discount' => $this->money($fare),
            'coupon_discount' => $this->money(0),
            'wallet_amount' => $this->money(0),
            'remaining_wallet_balance' => $this->money(0),
            'gross_price' => $this->money($fare),
            'admin_commission_percent' => $this->money($commissionPercent),
            'admin_commission_amount' => $this->money($commissionAmount),
            'coupon_code' => '',
            'pricing_type' => 'distance',
        ], 'Price calculated.');
    }

    public function bookItem(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'item_type_id' => ['required', 'integer', Rule::exists('ride_vehicle_types', 'id')->where('is_active', true)],
            'pickup_address' => ['required', 'string', 'max:500'],
            'pickup_latitude' => ['required', 'numeric'],
            'pickup_longitude' => ['required', 'numeric'],
            'dropoff_address' => ['required', 'string', 'max:500'],
            'dropoff_latitude' => ['required', 'numeric'],
            'dropoff_longitude' => ['required', 'numeric'],
            'estimated_distance_km' => ['nullable', 'numeric', 'min:0'],
            'estimated_duration_min' => ['nullable', 'integer', 'min:0'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'ride_date' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $vehicle = RideVehicleType::findOrFail((int) $request->input('item_type_id'));
        $distance = (float) ($request->input('estimated_distance_km') ?: $this->distanceKm(
            (float) $request->input('pickup_latitude'),
            (float) $request->input('pickup_longitude'),
            (float) $request->input('dropoff_latitude'),
            (float) $request->input('dropoff_longitude'),
        ));
        $durationMin = (int) ($request->input('estimated_duration_min') ?: max(4, ceil(($distance / 24) * 60)));
        $fare = (float) ($request->input('amount_to_pay') ?: $this->calculateFare($vehicle, $distance, $durationMin));
        $otp = (string) random_int(1000, 9999);
        $dropOtp = (string) random_int(1000, 9999);

        $booking = RideBooking::create([
            'user_id' => $request->user()->id,
            'driver_id' => $request->filled('driver_id') ? $request->input('driver_id') : null,
            'ride_vehicle_type_id' => $vehicle->id,
            'pickup_address' => $request->input('pickup_address'),
            'pickup_lat' => $request->input('pickup_latitude'),
            'pickup_lng' => $request->input('pickup_longitude'),
            'drop_address' => $request->input('dropoff_address'),
            'drop_lat' => $request->input('dropoff_latitude'),
            'drop_lng' => $request->input('dropoff_longitude'),
            'distance_km' => round($distance, 2),
            'duration_min' => $durationMin,
            'fare' => round($fare, 2),
            'payment_method' => $request->input('payment_method') ?: 'cash',
            'payment_status' => 'pending',
            'status' => $request->filled('ride_date') && strtotime((string) $request->input('ride_date')) > time() ? 'scheduled' : 'pending',
            'scheduled_at' => $request->filled('ride_date') ? $request->input('ride_date') : null,
            'meta' => [
                'rideon_payload' => $request->except(['token']),
                'pickup_otp' => $otp,
                'drop_otp' => $dropOtp,
            ],
        ]);

        app(RideAutoAssignDriverService::class)->autoAssign($booking);
        $booking->refresh();

        return $this->ok([
            'booking_id' => $booking->id,
            'pickup_otp' => $otp,
            'drop_otp' => $dropOtp,
            'status' => $booking->status,
            'driver_id' => $booking->driver_id,
            'payment_url' => '',
        ], 'Ride booked successfully.');
    }

    public function bookingStatus(Request $request)
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer'],
        ]);

        $booking = $this->customerBooking($request, (int) $validated['booking_id'])
            ->load(['vehicleType', 'driver', 'user']);
        $payload = $this->rideOnBooking($booking);
        $payload['status'] = $booking->status;
        $payload['booking_id'] = $booking->id;
        $payload['ride_id'] = (string) $booking->id;
        $payload['pickup_otp'] = $booking->meta['pickup_otp'] ?? '';
        $payload['drop_otp'] = $booking->meta['drop_otp'] ?? '';
        $payload['driver'] = $booking->driver ? [
            'id' => $booking->driver->id,
            'name' => $booking->driver->name,
            'phone' => $booking->driver->phone,
            'vehicle_type' => $booking->driver->vehicle_type,
            'vehicle_number' => $booking->driver->vehicle_number,
        ] : null;

        return $this->ok($payload, 'Ride status loaded.');
    }

    public function updateBookingStatusByUser(Request $request)
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer'],
            'status' => ['required', 'string', 'max:40'],
        ]);

        $booking = $this->customerBooking($request, (int) $validated['booking_id']);
        $status = strtolower($validated['status']);

        if (in_array($status, ['cancelled', 'canceled', 'rejected'], true)) {
            abort_unless(in_array($booking->status, ['pending', 'scheduled', 'accepted'], true), 422, 'This ride can no longer be cancelled.');
            $meta = $booking->meta ?? [];
            $meta['cancelled_by'] = 'customer';
            $booking->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'meta' => $meta,
            ]);
        }

        return $this->ok(['booking_id' => $booking->id, 'status' => $booking->fresh()->status], 'Ride status updated.');
    }

    public function updatePaymentStatusByUser(Request $request)
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer'],
            'payment_method' => ['required', 'string', 'max:40'],
        ]);

        $booking = $this->customerBooking($request, (int) $validated['booking_id']);
        $booking->update([
            'payment_method' => $validated['payment_method'],
            'payment_status' => $validated['payment_method'] === 'cash' ? $booking->payment_status : 'pending',
        ]);

        return $this->ok(['booking_id' => $booking->id, 'payment_method' => $booking->payment_method], 'Payment method updated.');
    }

    public function bookingRecord(Request $request)
    {
        $limit = max(1, min(50, (int) $request->input('limit', 20)));
        $offset = max(0, (int) $request->input('offset', 0));

        $bookings = RideBooking::query()
            ->where('user_id', $request->user()->id)
            ->with(['vehicleType', 'driver', 'user'])
            ->latest()
            ->skip($offset)
            ->take($limit)
            ->get()
            ->map(fn (RideBooking $booking) => $this->rideOnBooking($booking))
            ->values();

        return $this->ok([
            'Bookings' => $bookings,
            'offset' => $offset,
            'limit' => $limit,
        ], 'Booking history loaded.');
    }

    public function giveReviewByUser(Request $request)
    {
        $validated = $request->validate([
            'booking_id' => ['required', 'integer'],
            'rating' => ['required', 'numeric', 'min:1', 'max:5'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $booking = $this->customerBooking($request, (int) $validated['booking_id']);
        $meta = $booking->meta ?? [];
        $meta['review'] = [
            'rating' => (string) $validated['rating'],
            'message' => $validated['message'] ?? '',
            'created_at' => now()->toIso8601String(),
        ];
        $booking->update(['meta' => $meta]);

        return $this->ok(['booking_id' => $booking->id], 'Review saved.');
    }

    public function sliders()
    {
        $banners = Banner::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('start_date')->orWhere('start_date', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', now());
            })
            ->where(function ($query) {
                $query->whereNull('service_type')->orWhereIn('service_type', ['ride', 'parcel', 'all']);
            })
            ->orderBy('display_order')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (Banner $banner) => [
                'id' => $banner->id,
                'heading' => $banner->title,
                'image' => $this->assetUrl($banner->image),
                'url' => $banner->link ?? '',
            ])
            ->values();

        return response()->json(['status' => 200, 'message' => 'Sliders loaded.', 'data' => $banners]);
    }

    public function sos()
    {
        $numbers = collect(explode(',', (string) AppSetting::getValue('ride_sos_numbers', AppSetting::getValue('support_phone', ''))))
            ->map(fn ($number) => trim($number))
            ->filter()
            ->values()
            ->map(fn ($number, $index) => [
                'id' => $index + 1,
                'name' => 'Emergency Support',
                'sos_number' => $number,
                'status' => 'active',
                'created_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ]);

        return $this->ok(['sos' => $numbers], 'SOS loaded.');
    }

    public function getgeneralSettings()
    {
        return $this->ok([
            'metaData' => [
                'general_default_currency' => strtoupper((string) AppSetting::getValue('currency_code', 'INR')),
                'general_default_language' => (string) AppSetting::getValue('default_language', 'en'),
                'socialnetwork_google_login' => (string) AppSetting::getValue('google_login_enabled', '0'),
                'onlinepayment' => (string) AppSetting::getValue('payment_gateway_enabled', '0'),
                'general_default_phone_country' => (string) AppSetting::getValue('default_mobile_country_code', '+91'),
                'general_default_country_code' => (string) AppSetting::getValue('country_code', 'IN'),
                'firebase_update_interval' => (string) AppSetting::getValue('ride_firebase_update_interval', '10'),
                'location_accuracy_threshold' => (string) AppSetting::getValue('ride_location_accuracy_threshold', '3'),
                'background_location_interval' => (string) AppSetting::getValue('ride_background_location_interval', '15'),
                'driver_search_interval' => (string) AppSetting::getValue('ride_driver_search_interval', '60'),
                'use_google_after_pickup' => (string) AppSetting::getValue('ride_use_google_after_pickup', '1'),
                'use_google_before_pickup' => (string) AppSetting::getValue('ride_use_google_before_pickup', '1'),
                'minimum_hits_time' => (string) AppSetting::getValue('ride_minimum_hits_time', '10'),
                'use_google_source_destination' => (string) AppSetting::getValue('ride_use_google_source_destination', '1'),
                'title' => (string) AppSetting::getValue('app_name', config('app.name')),
                'item_setting_image' => $this->assetUrl((string) AppSetting::getValue('app_logo', '')),
                'last_active' => 'customer',
            ],
        ], 'Settings loaded.');
    }

    public function staticPage(Request $request)
    {
        $id = (string) $request->input('id', '');
        $page = match ($id) {
            '2' => ['About Us', AppSetting::getValue('about_us', AppSetting::getValue('site_description', ''))],
            '4', '26' => ['Help and Support', AppSetting::getValue('legal_contact_email', AppSetting::getValue('contact_email', ''))],
            '11' => ['Terms and Conditions', AppSetting::getValue('legal_terms', '')],
            '25' => ['Give us feedback', AppSetting::getValue('feedback_content', '')],
            default => ['Information', ''],
        };

        return $this->ok([
            'StaticPage' => [
                'id' => (int) ($id ?: 0),
                'name' => $page[0],
                'content' => $page[1],
                'status' => 'active',
                'created_at' => null,
                'updated_at' => null,
                'deleted_at' => null,
            ],
        ], 'Page loaded.');
    }

    private function ok(array $data, string $message): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'status' => 200,
            'message' => $message,
            'data' => $data,
            'error' => null,
        ]);
    }

    private function validationError($validator): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'status' => 422,
            'message' => 'Validation failed.',
            'data' => null,
            'error' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422);
    }

    private function vehicleTypes()
    {
        return RideVehicleType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (RideVehicleType $vehicle) => [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'description' => trim("Seats {$vehicle->capacity}"),
                'status' => 'active',
                'image' => null,
                'fare_per_km' => $this->money($vehicle->per_km_fare),
                'mode' => $vehicle->slug,
                'max_weight' => $vehicle->capacity,
            ])
            ->values();
    }

    private function rideOnBooking(RideBooking $booking): array
    {
        $meta = $booking->meta ?? [];
        $review = $meta['review'] ?? [];
        $vehicle = $booking->vehicleType;
        $customer = $booking->user;

        return [
            'id' => $booking->id,
            'token' => (string) $booking->id,
            'itemid' => (string) $booking->ride_vehicle_type_id,
            'userid' => (string) $booking->user_id,
            'host_id' => $booking->driver_id ? (string) $booking->driver_id : null,
            'ride_date' => $booking->scheduled_at?->toDateTimeString() ?? $booking->created_at?->toDateTimeString(),
            'status' => $booking->status,
            'base_price' => $this->money($booking->fare),
            'service_charge' => $this->money(0),
            'iva_tax' => $this->money(0),
            'coupon_discount' => 0,
            'discount_price' => 0,
            'amount_to_pay' => $this->money($booking->fare),
            'total' => $this->money($booking->fare),
            'admin_commission' => $this->money(0),
            'currency_code' => strtoupper((string) AppSetting::getValue('currency_code', 'INR')),
            'payment_method' => $booking->payment_method,
            'payment_status' => $booking->payment_status,
            'item_img' => null,
            'item_title' => $vehicle?->name ?? 'Ride',
            'rating' => $review['rating'] ?? null,
            'module' => 'ride',
            'cancelled_by' => $meta['cancelled_by'] ?? null,
            'created_at' => $booking->created_at?->toIso8601String(),
            'updated_at' => $booking->updated_at?->toIso8601String(),
            'user_name' => $customer?->name,
            'user_number' => $customer?->phone,
            'user_email' => $customer?->email,
            'user_phone_country' => AppSetting::getValue('default_mobile_country_code', '+91'),
            'review_status' => $review ? 'reviewed' : 'pending',
            'review_rating' => $review['rating'] ?? null,
            'review' => $review['message'] ?? null,
            'pickup_location' => [
                'latitude' => (string) $booking->pickup_lat,
                'longitude' => (string) $booking->pickup_lng,
                'address' => $booking->pickup_address,
            ],
            'dropoff_location' => [
                'latitude' => (string) $booking->drop_lat,
                'longitude' => (string) $booking->drop_lng,
                'address' => $booking->drop_address,
            ],
            'estimated_distance_km' => (string) $booking->distance_km,
            'estimated_duration_min' => (int) $booking->duration_min,
            'delivery_images' => [],
            'firebase_json' => json_encode([
                'rideId' => (string) $booking->id,
                'bookingId' => (string) $booking->id,
                'status' => $booking->status,
                'paymentStatus' => $booking->payment_status,
                'paymentMethod' => $booking->payment_method,
            ]),
        ];
    }

    private function customerBooking(Request $request, int $id): RideBooking
    {
        return RideBooking::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function calculateFare(RideVehicleType $vehicle, float $distanceKm, int $durationMin): float
    {
        return round(max(
            (float) $vehicle->minimum_fare,
            (float) $vehicle->base_fare + ($distanceKm * (float) $vehicle->per_km_fare) + ($durationMin * (float) $vehicle->per_minute_fare)
        ), 2);
    }

    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        $bounded = min(1, max(0, $a));

        return $earthRadius * 2 * atan2(sqrt($bounded), sqrt(1 - $bounded));
    }

    private function money($amount): string
    {
        return number_format((float) $amount, AppSetting::currencyDecimals(), '.', '');
    }

    private function assetUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
