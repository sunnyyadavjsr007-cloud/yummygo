<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Events\OrderStatusUpdatedEvent;
use App\Models\Order;
use App\Models\DriverGig;
use App\Models\AppSetting;
use App\Models\Restaurant;
use App\Models\ParcelVehicleType;
use App\Models\User;
use App\Services\AutoAssignDriverService;
use App\Services\DriverCashCollectionService;
use App\Services\DriverAccess;
use App\Services\GoogleMapsEtaService;
use App\Services\MediaStorage;
use App\Services\OrderPaymentService;
use App\Services\OrderStatusPushService;
use App\Services\SmsService;
use App\Support\GatewayRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DriverController extends Controller
{
    private const DRIVER_VISIBLE_STATUSES = [
        'pending',
        'payment_pending',
        'confirmed',
        'preparing',
        'ready_for_pickup',
        'reached_pickup',
        'picked_up',
        'on_the_way',
        'delivered',
    ];

    private const DRIVER_ACCEPTABLE_STATUSES = [
        'pending',
        'payment_pending',
        'confirmed',
        'preparing',
        'ready_for_pickup',
    ];

    private function payoutProviderAccountAttributes(Request $request): array
    {
        $provider = AppSetting::getValue('payout_gateway_provider', 'razorpay');
        $gatewayAccountId = $request->gateway_account_id;

        return [
            'gateway_account_id' => $gatewayAccountId,
            'mollie_organization_id' => $provider === 'mollie' ? $gatewayAccountId : null,
            'mercadopago_collector_id' => $provider === 'mercadopago' ? $gatewayAccountId : null,
        ];
    }

    public function updateLocation(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);
        
        $driverId = auth()->id();
        
        Cache::put("driver_location_{$driverId}", [
            'lat' => $request->lat,
            'lng' => $request->lng,
            'updated_at' => now()
        ], 300); // Cache for 5 minutes
        
        return response()->json([
            'success' => true,
            'message' => 'Location updated'
        ]);
    }
    
    public function getAssignedOrders(Request $request)
    {
        $driverId = auth()->id();
        $serviceMode = $this->requestedServiceMode($request, $driverId);

        $orders = Order::query()
            ->where(function ($query) use ($driverId, $serviceMode) {
                $query->where(function ($assigned) use ($driverId, $serviceMode) {
                    $assigned->where('driver_id', $driverId)
                        ->whereIn('status', self::DRIVER_VISIBLE_STATUSES)
                        ->when($serviceMode !== 'all', fn ($modeQuery) => $modeQuery->where('service_type', $serviceMode));
                });

                if (in_array($serviceMode, ['all', 'parcel'], true)) {
                    $query->orWhere(function ($openParcel) use ($driverId) {
                        $this->openParcelRequestScope($openParcel, $driverId);
                    });
                }
            })
            ->with(['restaurant', 'customer:id,name,phone,email', 'branch', 'parcelOrder.vehicleType', 'driver:id,name,phone,latitude,longitude'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($order) => $this->formatOrderForApi($order));
            
        return response()->json([
            'success' => true,
            'data' => $orders
        ]);
    }

    public function getOrderDetails($orderId)
    {
        $driverId = auth()->id();

        $order = Order::query()
            ->where(function ($query) use ($driverId) {
                $query->where('driver_id', $driverId)
                    ->orWhere(function ($openParcel) use ($driverId) {
                        $this->openParcelRequestScope($openParcel, $driverId);
                    });
            })
            ->with(['restaurant', 'customer:id,name,phone,email', 'branch', 'parcelOrder.vehicleType', 'driver:id,name,phone,latitude,longitude'])
            ->findOrFail($orderId);

        return response()->json([
            'success' => true,
            'data' => $this->formatOrderForApi($order),
        ]);
    }
    
    public function updateOrderStatus(Request $request, $orderId)
    {
        $request->validate([
            'status' => 'required|in:reached_pickup,picked_up,on_the_way',
        ]);
        
        $order = Order::where('driver_id', auth()->id())
            ->whereNotNull('driver_accepted_at')
            ->whereIn('status', ['ready_for_pickup', 'reached_pickup', 'picked_up', 'on_the_way'])
            ->with('parcelOrder')
            ->findOrFail($orderId);

        if ($order->service_type === 'parcel' && $request->status === 'picked_up') {
            $verificationStatus = $order->parcelOrder?->weight_verification_status ?? 'pending';
            if (! in_array($verificationStatus, ['matched', 'adjusted'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Verify parcel weight before pickup completion.',
                    'data' => ['weight_verification_status' => $verificationStatus],
                ], 422);
            }
        }
            
        $order->status = $request->status;

        if ($request->status === 'reached_pickup') {
            $order->reached_at = now();
        }

        $otpJustGenerated = false;
        if (in_array($request->status, ['picked_up', 'on_the_way'], true) && !$order->delivery_otp) {
            $order->delivery_otp = random_int(1000, 9999);
            $otpJustGenerated = true;
        }

        $order->save();

        if ($otpJustGenerated) {
            try {
                app(SmsService::class)->sendDeliveryOtp($order->fresh());
            } catch (\Throwable $e) {
                \Log::warning('Delivery OTP SMS failed.', ['order_id' => $order->id, 'message' => $e->getMessage()]);
            }
        }

        $statusMessage = match ($order->status) {
            'reached_pickup' => "Your order #{$order->order_number} driver has reached the store.",
            'picked_up' => "Your order #{$order->order_number} has been picked up.",
            'on_the_way' => "Your order #{$order->order_number} is on the way.",
            default => "Your order #{$order->order_number} status changed to {$order->status}.",
        };
        app(OrderStatusPushService::class)->notifyParticipants($order, $statusMessage);
        
        return response()->json([
            'success' => true,
            'message' => 'Order status updated',
            'data' => $order->makeHidden('delivery_otp')
        ]);
    }
    
    public function getMyGigs(Request $request)
    {
        $driverId = auth()->id();
        $query = DriverGig::with('area');

        if ($request->date) {
            $query->whereDate('date', $request->date);
        } else {
            $query->whereDate('date', '>=', today());
        }

        if ($request->filled('status')) {
            $statuses = collect(explode(',', $request->status))
                ->map(fn ($status) => trim($status))
                ->filter()
                ->values()
                ->all();

            if (!empty($statuses)) {
                $query->whereIn('status', $statuses);
            }
        }

        $query->where(function ($gigQuery) use ($driverId) {
            $gigQuery->where('driver_id', $driverId)
                ->orWhere(function ($availableQuery) {
                    $availableQuery->where('status', 'available')
                        ->whereNull('driver_id');
                });
        });
        
        $gigs = $query->orderBy('date')->orderBy('start_time')->get();
        
        return response()->json([
            'success' => true,
            'data' => $gigs
        ]);
    }
    
    public function bookGig($gigId)
    {
        $gig = DriverGig::where('id', $gigId)
            ->where('status', 'available')
            ->whereNull('driver_id')
            ->first();
            
        if (!$gig) {
            return response()->json([
                'success' => false,
                'message' => 'Gig not available'
            ], 400);
        }

        $driverId = auth()->id();
        $hasConflict = DriverGig::where('driver_id', $driverId)
            ->whereDate('date', $gig->date)
            ->whereIn('status', ['booked', 'completed'])
            ->where(function ($query) use ($gig) {
                $query->whereBetween('start_time', [$gig->start_time, $gig->end_time])
                    ->orWhereBetween('end_time', [$gig->start_time, $gig->end_time])
                    ->orWhere(function ($inner) use ($gig) {
                        $inner->where('start_time', '<=', $gig->start_time)
                            ->where('end_time', '>=', $gig->end_time);
                    });
            })
            ->exists();

        if ($hasConflict) {
            return response()->json([
                'success' => false,
                'message' => 'You already have another gig booked for this time range.',
            ], 422);
        }
        
        $gig->update([
            'driver_id' => $driverId,
            'status' => 'booked',
            'booked_at' => now(),
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'Gig booked successfully'
        ]);
    }
    
    public function getEarnings(Request $request)
    {
        $driverId = auth()->id();
        $period = $request->get('period', 'week');
        $startDate = $period === 'month'
            ? now()->startOfMonth()
            : now()->startOfWeek();

        $query = Order::where('driver_id', $driverId)
            ->where('status', 'delivered');

        if ($request->month) {
            $query->whereMonth('delivered_at', $request->month);
        } elseif ($period) {
            $query->where('delivered_at', '>=', $startDate);
        }

        if ($request->year) {
            $query->whereYear('delivered_at', $request->year);
        }

        $totalEarnings = (float) (clone $query)->sum(DB::raw('COALESCE(driver_earning, delivery_fee)'));
        $totalOrders = (clone $query)->count();
        $orders = $query->latest()->limit(20)->get();

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'total_earnings' => $totalEarnings,
                    'total_deliveries' => $totalOrders,
                    'avg_per_delivery' => $totalOrders > 0 ? round($totalEarnings / $totalOrders, 2) : 0,
                    'pending_amount' => $totalEarnings,
                    'withdrawn_amount' => 0,
                    'daily_earnings' => $this->dailyEarnings($driverId, $startDate),
                ],
                'transactions' => $orders->map(fn ($order) => [
                    'type' => 'credit',
                    'description' => 'Delivery earning',
                    'order_number' => $order->order_number,
                    'amount' => (float) ($order->driver_earning ?? $order->delivery_fee ?? 0),
                    'created_at' => $order->delivered_at?->toIso8601String() ?? $order->created_at->toIso8601String(),
                ]),
            ]
        ]);
    }

    public function acceptOrder(AutoAssignDriverService $autoAssignService, $orderId)
    {
        $kind = Order::query()->whereKey($orderId)->value('service_type');
        if ($refusal = $this->planRefusal(auth()->user(), $kind === 'parcel' ? 'parcel' : 'food')) {
            return $refusal;
        }

        $result = DB::transaction(function () use ($autoAssignService, $orderId) {
            $driverId = auth()->id();
            $order = Order::query()
                ->where(function ($query) use ($driverId) {
                    $query->where(function ($assigned) use ($driverId) {
                        $assigned->where('driver_id', $driverId)
                            ->whereIn('status', self::DRIVER_ACCEPTABLE_STATUSES);
                    })->orWhere(function ($openParcel) use ($driverId) {
                        $this->openParcelRequestScope($openParcel, $driverId);
                    });
                })
                ->lockForUpdate()
                ->find($orderId);

            if (! $order) {
                return ['status' => 404];
            }

            $driver = auth()->user();
            if (!$autoAssignService->driverMeetsMinimumWalletBalance($driver, $order)) {
                return [
                    'status' => 422,
                    'message' => 'Recharge your wallet to accept COD orders. Minimum required balance is Rs ' . number_format((float) AppSetting::getValue('driver_minimum_wallet_balance', 0), AppSetting::currencyDecimals()) . '.',
                    'data' => [
                        'minimum_wallet_balance' => (float) AppSetting::getValue('driver_minimum_wallet_balance', 0),
                    ],
                ];
            }

            if (!$autoAssignService->driverCanTakeOrder($driver, $order, $order->id)) {
                return [
                    'status' => 422,
                    'message' => 'Your active order limit is full and this order is not on your current delivery route.',
                ];
            }

            if ($order->service_type === 'parcel' && ! $order->driver_id) {
                $order->driver_id = $driverId;
                $order->driver_assigned_at = now();
                $order->driver_assignment_attempts = (int) ($order->driver_assignment_attempts ?? 0) + 1;
                $order->driver_earning = $order->driver_earning ?? $order->delivery_fee;

            }

            if ($order->service_type === 'parcel' && in_array($order->status, ['pending', 'payment_pending', 'confirmed'], true)) {
                $order->status = 'ready_for_pickup';
                $order->confirmed_at = $order->confirmed_at ?: now();
                $order->ready_at = $order->ready_at ?: now();
            }

            if (!$order->driver_accepted_at) {
                $order->driver_accepted_at = now();
            }

            $order->save();

            return [
                'status' => 200,
                'order' => $order->fresh(['restaurant', 'customer:id,name,phone,email', 'branch', 'parcelOrder.vehicleType', 'driver:id,name,phone,latitude,longitude'])->makeHidden('delivery_otp'),
            ];
        });

        if (($result['status'] ?? 500) === 404) {
            return response()->json([
                'success' => false,
                'message' => 'This delivery is no longer available. Please refresh your assigned orders.',
            ], 404);
        }

        if (($result['status'] ?? 500) === 422) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
                'data' => $result['data'] ?? null,
            ], 422);
        }

        $order = $result['order'];
        if ($order->restaurant_id) {
            broadcast(new OrderStatusUpdatedEvent($order, $order->restaurant_id));
        }

        return response()->json([
            'success' => true,
            'message' => 'Delivery accepted',
            'data' => $this->formatOrderForApi($order),
        ]);
    }

    public function rejectOrder(Request $request, AutoAssignDriverService $autoAssignService, $orderId)
    {
        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $driverId = auth()->id();
        $order = Order::query()
            ->where(function ($query) use ($driverId) {
                $query->where(function ($assigned) use ($driverId) {
                    $assigned->where('driver_id', $driverId)
                        ->whereIn('status', self::DRIVER_ACCEPTABLE_STATUSES);
                })->orWhere(function ($openParcel) use ($driverId) {
                    $this->openParcelRequestScope($openParcel, $driverId);
                });
            })
            ->find($orderId);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'This delivery is no longer available. Please refresh your assigned orders.',
            ], 404);
        }

        if ($order->service_type === 'parcel' && ! $order->driver_id) {
            $rejectedDriverIds = $order->rejected_driver_ids ?? [];
            if (!is_array($rejectedDriverIds)) {
                $rejectedDriverIds = [];
            }
            $rejectedDriverIds[] = (int) $driverId;
            $order->rejected_driver_ids = array_values(array_unique(array_filter($rejectedDriverIds)));
            $order->save();
        } else {
            $autoAssignService->reassignOnCancellation($order->id, $driverId);
        }

        if ($order->restaurant_id) {
            broadcast(new OrderStatusUpdatedEvent($order->fresh(), $order->restaurant_id));
        }

        return response()->json([
            'success' => true,
            'message' => 'Delivery rejected. Searching for the next nearest driver.',
        ]);
    }

    public function profile(Request $request)
    {
        $user = $request->user()->load('roles', 'branch', 'driverServiceModes', 'activeParcelVehicleTypes');
        $availableServiceModes = $this->availableServiceModesFor($user);
        $cachedStatus = Cache::get("driver_status_{$user->id}", []);
        $activeServiceMode = $this->normalizeServiceMode($cachedStatus['service_mode'] ?? null, $availableServiceModes);
        $cashCollectionSummary = app(DriverCashCollectionService::class)->summaryForDriver(
            $user,
            $user?->branch_id ? (int) $user->branch_id : null
        );
        $ratingSummary = $this->driverRatingSummary($user->id);
        $paymentGateway = AppSetting::getValue('payment_gateway_provider', 'razorpay');
        $payoutGateway = AppSetting::getValue('payout_gateway_provider', $paymentGateway);
        $ownerRestaurant = $user->owner_restaurant_id
            ? Restaurant::select('id', 'name', 'service_type', 'phone', 'address', 'branch_id')->find($user->owner_restaurant_id)
            : null;
        $driverOwnerType = $user->driver_owner_type ?: ($ownerRestaurant ? 'restaurant' : 'platform');
        $driverType = $user->driver_type ?: $driverOwnerType;

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'branch_id' => $user->branch_id,
                'branch' => $user->branch ? [
                    'id' => $user->branch->id,
                    'name' => $user->branch->name,
                    'code' => $user->branch->code,
                    'city' => $user->branch->city,
                    'state' => $user->branch->state,
                    'status' => $user->branch->status,
                ] : null,
                'driver_type' => $driverType,
                'driver_owner_type' => $driverOwnerType,
                'owner_restaurant_id' => $user->owner_restaurant_id,
                'owner_restaurant' => $ownerRestaurant ? [
                    'id' => $ownerRestaurant->id,
                    'name' => $ownerRestaurant->name,
                    'service_type' => $ownerRestaurant->service_type,
                    'phone' => $ownerRestaurant->phone,
                    'address' => $ownerRestaurant->address,
                    'branch_id' => $ownerRestaurant->branch_id,
                ] : null,
                'driver_status' => $user->driver_status ?? ($user->is_active ? 'active' : 'inactive'),
                'driver_delivery_radius_km' => $user->driver_delivery_radius_km,
                'working_hours' => $user->working_hours,
                'emergency_contact' => $user->emergency_contact,
                'document_status' => $user->document_status ?? 'pending',
                'roles' => $user->roles,
                'vehicle_type' => $user->vehicle_type,
                'vehicle_number' => $user->vehicle_number,
                'license_number' => $user->license_number,
                'account_holder_name' => $user->account_holder_name ?? null,
                'bank_name' => $user->bank_name ?? null,
                'account_number' => $user->account_number ?? null,
                'ifsc_code' => $user->ifsc_code ?? null,
                'routing_code' => $user->routing_code ?? $user->ifsc_code ?? null,
                'upi_id' => $user->upi_id ?? null,
                'stripe_account_id' => $user->stripe_account_id ?? null,
                'gateway_account_id' => $user->gateway_account_id ?? null,
                'mollie_organization_id' => $user->mollie_organization_id ?? null,
                'mercadopago_collector_id' => $user->mercadopago_collector_id ?? null,
                'payment_gateway_provider' => $paymentGateway,
                'payout_gateway_provider' => $payoutGateway,
                'country_code' => GatewayRegistry::resolveCountryCode(
                    AppSetting::getValue('country_code'),
                    $payoutGateway
                ),
                'rating' => $ratingSummary['visible_rating'],
                'total_ratings' => $ratingSummary['total_ratings'],
                'minimum_ratings_required' => 3,
                'available_service_modes' => $availableServiceModes,
                'active_service_mode' => $activeServiceMode,
                'parcel_vehicle_types' => $this->parcelVehicleTypesPayload($user),
                'parcel_cash_to_deposit' => $cashCollectionSummary['outstanding'] ?? 0,
            ],
        ]);
    }

    public function updateProfile(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20|unique:users,phone,' . $request->user()->id,
            'vehicle_type' => 'nullable|string|max:100',
            'vehicle_number' => 'nullable|string|max:100',
            'license_number' => 'nullable|string|max:100',
            'account_holder_name' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:50',
            'ifsc_code' => 'nullable|string|max:20',
            'routing_code' => 'nullable|string|max:32',
            'upi_id' => 'nullable|string|max:255',
            'stripe_account_id' => 'nullable|string|max:255',
            'gateway_account_id' => 'nullable|string|max:255',
        ]);

        $request->user()->update($request->only([
            'name',
            'phone',
            'vehicle_type',
            'vehicle_number',
            'license_number',
            'account_holder_name',
            'bank_name',
            'account_number',
            'upi_id',
            'stripe_account_id',
        ]));
        $request->user()->update($this->payoutProviderAccountAttributes($request));
        $request->user()->update([
            'ifsc_code' => $request->routing_code ?: $request->ifsc_code,
            'routing_code' => $request->routing_code ?: $request->ifsc_code,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully',
            'data' => $request->user()->fresh()->load('roles', 'branch'),
        ]);
    }

    public function status()
    {
        $driverId = auth()->id();
        $status = Cache::get("driver_status_{$driverId}", ['is_online' => false]);
        $activeGig = $this->activeBookedGig($driverId);

        return response()->json([
            'success' => true,
            'data' => [
                'is_online' => (bool)($status['is_online'] ?? false),
                'online_started_at' => $status['online_started_at'] ?? null,
                'can_go_online' => (bool) $activeGig,
                'active_gig' => $activeGig,
                'entitlements' => app(DriverAccess::class)->summary(auth()->user()),
                'available_service_modes' => $this->availableServiceModesFor(auth()->user()),
                'active_service_mode' => $this->normalizeServiceMode($status['service_mode'] ?? null, $this->availableServiceModesFor(auth()->user())),
            ]
        ]);
    }

    public function toggleStatus(Request $request)
    {
        $request->validate([
            'is_online' => 'required|boolean',
        ]);

        $driverId = auth()->id();
        $activeGig = $this->activeBookedGig($driverId);

        if ($request->boolean('is_online') && ($refusal = $this->planRefusal($request->user(), $request->input('service_mode')))) {
            return $refusal;
        }

        // Gigs are delivery slots in a zone. A driver going online for rides or parcels does not need one.
        $needsGig = app(DriverAccess::class)->productForMode($request->input('service_mode')) === 'delivery';

        if ($request->boolean('is_online') && $needsGig && !$activeGig) {
            return response()->json([
                'success' => false,
                'message' => 'Book a gig for today before going online.',
                'data' => [
                    'is_online' => false,
                    'can_go_online' => false,
                ],
            ], 422);
        }

        $previousStatus = Cache::get("driver_status_{$driverId}", []);
        $availableServiceModes = $this->availableServiceModesFor($request->user());
        $serviceMode = $this->normalizeServiceMode($request->input('service_mode', $previousStatus['service_mode'] ?? null), $availableServiceModes);
        $isOnline = (bool) $request->is_online;
        $status = [
            'is_online' => $isOnline,
            'online_started_at' => $isOnline
                ? ($previousStatus['online_started_at'] ?? now()->toIso8601String())
                : null,
            'service_mode' => $serviceMode,
        ];
        Cache::put("driver_status_{$driverId}", $status, now()->addDays(7));

        return response()->json([
            'success' => true,
            'data' => array_merge($status, [
                'can_go_online' => (bool) $activeGig || ! $needsGig,
                'active_gig' => $activeGig,
            ]),
            'message' => 'Driver status updated successfully.'
        ]);
    }

    public function stats()
    {
        $driverId = auth()->id();
        $today = today();

        $deliveredToday = Order::where('driver_id', $driverId)
            ->where('status', 'delivered')
            ->whereDate('delivered_at', $today);

        $weekEarnings = Order::where('driver_id', $driverId)
            ->where('status', 'delivered')
            ->whereBetween('delivered_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->sum(DB::raw('COALESCE(driver_earning, delivery_fee)'));

        $monthEarnings = Order::where('driver_id', $driverId)
            ->where('status', 'delivered')
            ->whereBetween('delivered_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum(DB::raw('COALESCE(driver_earning, delivery_fee)'));

        $recentDeliveries = Order::where('driver_id', $driverId)
            ->where('status', 'delivered')
            ->latest('delivered_at')
            ->limit(5)
            ->get();

        $runningOrders = Order::where('driver_id', $driverId)
            ->whereIn('status', ['confirmed', 'preparing', 'ready_for_pickup', 'picked_up', 'on_the_way'])
            ->with(['restaurant', 'branch'])
            ->latest('driver_assigned_at')
            ->limit(5)
            ->get()
            ->map(fn ($order) => $this->formatOrderForApi($order));
        $ratingSummary = $this->driverRatingSummary($driverId);
        $driver = auth()->user();
        $cashCollectionSummary = app(DriverCashCollectionService::class)->summaryForDriver(
            $driver,
            $driver?->branch_id ? (int) $driver->branch_id : null
        );

        return response()->json([
            'success' => true,
            'data' => [
                'today_earnings' => (clone $deliveredToday)->sum(DB::raw('COALESCE(driver_earning, delivery_fee)')),
                'today_deliveries' => (clone $deliveredToday)->count(),
                'week_earnings' => $weekEarnings,
                'month_earnings' => $monthEarnings,
                'rating' => $ratingSummary['visible_rating'],
                'total_ratings' => $ratingSummary['total_ratings'],
                'minimum_ratings_required' => 3,
                'active_gig' => $this->activeBookedGig($driverId),
                'running_orders' => $runningOrders,
                'recent_deliveries' => $recentDeliveries,
                'cash_collection_summary' => $cashCollectionSummary,
            ],
        ]);
    }

    public function verifyParcelWeight(Request $request, $orderId)
    {
        $validated = $request->validate([
            'actual_weight_kg' => 'required|numeric|min:0.1|max:500',
            'proof_image' => 'nullable|image|max:5120',
        ]);

        $order = Order::where('driver_id', auth()->id())
            ->where('service_type', 'parcel')
            ->whereIn('status', ['ready_for_pickup', 'reached_pickup'])
            ->with(['parcelOrder.vehicleType', 'restaurant', 'customer:id,name,phone,email', 'branch', 'driver:id,name,phone,latitude,longitude'])
            ->findOrFail($orderId);

        $parcel = $order->parcelOrder;
        if (! $parcel) {
            return response()->json(['success' => false, 'message' => 'This order has no parcel details. Contact support.'], 422);
        }
        if (! $parcel->vehicleType) {
            // An order that lost its vehicle type (for example when the type was removed) is put on the smallest type that carries it.
            $fallback = ParcelVehicleType::bestFor((float) ($parcel->declared_weight_kg ?? $parcel->weight_kg ?? 0));
            if (! $fallback) {
                return response()->json(['success' => false, 'message' => 'No parcel vehicle types are set up yet. Ask the admin to add one.'], 422);
            }
            $parcel->update(['parcel_vehicle_type_id' => $fallback->id]);
            $parcel->load('vehicleType');
        }

        $elig = new \App\Services\DriverEligibility();
        if ($code = $elig->parcelFailure(auth()->user(), (int) $parcel->parcel_vehicle_type_id, 0.0)) {
            return response()->json(['success' => false, 'code' => $code, 'message' => $elig->message($code, auth()->user())], 422);
        }

        $actualWeight = round((float) $validated['actual_weight_kg'], 2);
        $declaredWeight = round((float) ($parcel->declared_weight_kg ?? $parcel->weight_kg ?? 0), 2);
        $maxWeight = round((float) ($parcel->vehicleType->max_weight_kg ?? 0), 2);
        $proofPath = $parcel->weight_proof_image;

        if ($request->hasFile('proof_image')) {
            $proofPath = MediaStorage::store($request->file('proof_image'), 'parcel-weight-proofs');
        }

        if ($maxWeight > 0 && $actualWeight > $maxWeight) {
            $parcel->update([
                'actual_weight_kg' => $actualWeight,
                'weight_verified_by' => auth()->id(),
                'weight_verified_at' => now(),
                'weight_verification_status' => 'overweight',
                'weight_adjustment_amount' => 0,
                'weight_proof_image' => $proofPath,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Vehicle not suitable for this parcel weight.',
                'data' => ['vehicle_suitable' => false, 'verification_status' => 'overweight', 'max_weight_kg' => $maxWeight, 'actual_weight_kg' => $actualWeight],
            ], 422);
        }

        $status = 'matched';
        $adjustment = 0.0;
        $paymentActionRequired = false;

        // A little over the declared weight is free (the type's tolerance), and each type can set its own rate per extra kg.
        $tolerance = max(0.0, (float) ($parcel->vehicleType->weight_tolerance_percent ?? 0));
        if ($actualWeight > round($declaredWeight * (1 + $tolerance / 100), 2)) {
            $status = 'adjusted';
            $typeRate = $parcel->vehicleType->extra_weight_rate;
            $weightRate = $typeRate !== null ? (float) $typeRate : (float) AppSetting::getValue('parcel_weight_rate_per_kg', 0);
            $taxRate = max(0.0, (float) AppSetting::getValue('parcel_tax_rate', 0));
            $extraWeightCharge = round(($actualWeight - $declaredWeight) * $weightRate, 2);
            $extraTax = round($extraWeightCharge * ($taxRate / 100), 2);
            $adjustment = round($extraWeightCharge + $extraTax, 2);
            $paymentActionRequired = $adjustment > 0 && ! in_array($order->delivery_payment_mode, ['cod', 'cash'], true) && ! in_array($order->payment_method, ['cod', 'cash'], true);

            if ($adjustment > 0) {
                $order->subtotal = round((float) ($order->subtotal ?? 0) + $extraWeightCharge, 2);
                $order->delivery_fee = round((float) ($order->delivery_fee ?? 0) + $extraWeightCharge, 2);
                $order->tax = round((float) ($order->tax ?? 0) + $extraTax, 2);
                $order->total = round((float) ($order->total ?? 0) + $adjustment, 2);
                if ($paymentActionRequired) {
                    $order->payment_status = 'pending_adjustment';
                }
                $order->save();
            }
        }

        $breakdown = is_array($parcel->pricing_breakdown) ? $parcel->pricing_breakdown : [];
        $breakdown['actual_weight_kg'] = $actualWeight;
        $breakdown['weight_adjustment_amount'] = $adjustment;
        $breakdown['total'] = (float) ($order->total ?? 0);

        $parcel->update([
            'actual_weight_kg' => $actualWeight,
            'weight_verified_by' => auth()->id(),
            'weight_verified_at' => now(),
            'weight_verification_status' => $status,
            'weight_adjustment_amount' => $adjustment,
            'weight_proof_image' => $proofPath,
            'pricing_breakdown' => $breakdown,
        ]);

        $fresh = $order->fresh(['parcelOrder.vehicleType', 'restaurant', 'customer:id,name,phone,email', 'branch', 'driver:id,name,phone,latitude,longitude']);

        return response()->json([
            'success' => true,
            'message' => 'Parcel weight verified.',
            'data' => [
                'order' => $this->formatOrderForApi($fresh),
                'vehicle_suitable' => true,
                'verification_status' => $status,
                'weight_adjustment_amount' => $adjustment,
                'payment_action_required' => $paymentActionRequired,
            ],
        ]);
    }

    public function cashCollectionSummary(Request $request, DriverCashCollectionService $cashCollections)
    {
        $driver = $request->user();
        $branchId = $driver->branch_id ? (int) $driver->branch_id : null;
        $orders = $cashCollections->outstandingOrdersForDriver($driver, $branchId);
        $recentCollections = $cashCollections->batchQuery(['driver_id' => $driver->id], $branchId)
            ->limit(20)
            ->get()
            ->map(fn ($batch) => [
                'id' => $batch->id,
                'collection_number' => $batch->collection_number,
                'expected_amount' => (float) $batch->expected_amount,
                'received_amount' => (float) $batch->received_amount,
                'difference_amount' => (float) $batch->difference_amount,
                'status' => $batch->status,
                'payment_mode' => $batch->payment_mode,
                'reference' => $batch->reference,
                'collected_at' => $batch->collected_at?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => $cashCollections->summaryForDriver($driver, $branchId),
                'pending_orders' => $orders->map(fn (Order $order) => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'service_type' => $order->service_type ?? 'food',
                    'total' => (float) ($order->total ?? 0),
                    'cash_collected_amount' => (float) ($order->cash_collected_amount ?? 0),
                    'cod_deposited_amount' => (float) ($order->cod_deposited_amount ?? 0),
                    'cod_outstanding_amount' => (float) ($order->cod_outstanding_amount ?? 0),
                    'cod_reconciliation_status' => $order->cod_reconciliation_status ?? 'pending',
                    'cash_collected_at' => $order->cash_collected_at?->toIso8601String(),
                    'cod_deposited_at' => $order->cod_deposited_at?->toIso8601String(),
                ])->values(),
                'recent_collections' => $recentCollections,
            ],
        ]);
    }
    private function activeBookedGig(int $driverId): ?DriverGig
    {
        return DriverGig::with('area')
            ->where('driver_id', $driverId)
            ->where('status', 'booked')
            ->whereDate('date', today())
            ->orderBy('start_time')
            ->first();
    }

    private function dailyEarnings(int $driverId, Carbon $startDate)
    {
        return Order::where('driver_id', $driverId)
            ->where('status', 'delivered')
            ->where('delivered_at', '>=', $startDate)
            ->selectRaw('DATE(delivered_at) as date, SUM(COALESCE(driver_earning, delivery_fee)) as amount')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => [
                'date' => $row->date,
                'amount' => (float) $row->amount,
            ]);
    }

    private function driverRatingSummary(int $driverId): array
    {
        $query = Order::where('driver_id', $driverId)
            ->where('status', 'delivered')
            ->whereNotNull('driver_rating');

        $totalRatings = (clone $query)->count();
        $averageRating = $totalRatings > 0
            ? round((float) (clone $query)->avg('driver_rating'), 1)
            : 0.0;

        return [
            'rating' => $averageRating,
            'visible_rating' => $totalRatings >= 3 ? $averageRating : null,
            'total_ratings' => $totalRatings,
        ];
    }

    private function formatOrderForApi(Order $order): array
    {
        $items = is_string($order->items)
            ? json_decode($order->items, true)
            : $order->items;
        $routeBatch = $this->routeBatchSummary($order);
        $parcel = $order->relationLoaded('parcelOrder') ? $order->parcelOrder : null;
        $parcelPickup = is_array($parcel?->pickup_address) ? $parcel->pickup_address : [];
        $pickupLat = $order->restaurant?->latitude ?? ($parcelPickup['latitude'] ?? null);
        $pickupLng = $order->restaurant?->longitude ?? ($parcelPickup['longitude'] ?? null);
        $eta = app(GoogleMapsEtaService::class)->estimateDelivery(
            $pickupLat !== null ? (float) $pickupLat : null,
            $pickupLng !== null ? (float) $pickupLng : null,
            $order->delivery_lat !== null ? (float) $order->delivery_lat : null,
            $order->delivery_lng !== null ? (float) $order->delivery_lng : null,
            (int) ($order->preparation_time_minutes ?? $order->restaurant?->order_lead_time ?? 20),
            $order->driver?->latitude !== null ? (float) $order->driver->latitude : null,
            $order->driver?->longitude !== null ? (float) $order->driver->longitude : null,
        );

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'restaurant_id' => $order->restaurant_id,
            'service_type' => $order->service_type ?? 'food',
            'customer_id' => $order->customer_id,
            'driver_id' => $order->driver_id,
            'branch_id' => $order->branch_id,
            'branch' => $order->branch ? [
                'id' => $order->branch->id,
                'name' => $order->branch->name,
                'code' => $order->branch->code,
                'city' => $order->branch->city,
                'state' => $order->branch->state,
                'status' => $order->branch->status,
            ] : null,
            'customer_name' => $order->customer_name ?? $order->customer?->name ?? 'Guest',
            'customer_phone' => $order->customer_phone ?? $order->customer?->phone ?? '',
            'pickup_address' => $parcelPickup['address'] ?? $order->restaurant?->address ?? '',
            'pickup_lat' => isset($parcelPickup['latitude']) ? (float) $parcelPickup['latitude'] : ($order->restaurant?->latitude !== null ? (float) $order->restaurant->latitude : null),
            'pickup_lng' => isset($parcelPickup['longitude']) ? (float) $parcelPickup['longitude'] : ($order->restaurant?->longitude !== null ? (float) $order->restaurant->longitude : null),
            'delivery_address' => $order->delivery_address ?? '',
            'delivery_lat' => $order->delivery_lat !== null ? (float) $order->delivery_lat : null,
            'delivery_lng' => $order->delivery_lng !== null ? (float) $order->delivery_lng : null,
            'special_instructions' => $order->special_instructions,
            'items' => $items ?? [],
            'parcel' => $parcel,
            'parcel_weight_verification' => $parcel ? [
                'declared_weight_kg' => $parcel->declared_weight_kg !== null ? (float) $parcel->declared_weight_kg : (float) ($parcel->weight_kg ?? 0),
                'actual_weight_kg' => $parcel->actual_weight_kg !== null ? (float) $parcel->actual_weight_kg : null,
                'status' => $parcel->weight_verification_status ?? 'pending',
                'weight_adjustment_amount' => (float) ($parcel->weight_adjustment_amount ?? 0),
                'proof_image' => $parcel->weight_proof_image,
                'vehicle_type' => $parcel->vehicleType,
            ] : null,
            'requires_weight_verification' => $order->service_type === 'parcel' && $parcel && ! in_array($parcel->weight_verification_status ?? 'pending', ['matched', 'adjusted'], true),
            'subtotal' => (float) ($order->subtotal ?? 0),
            'delivery_fee' => (float) ($order->delivery_fee ?? 0),
            'tax' => (float) ($order->tax ?? 0),
            'discount' => (float) ($order->discount ?? 0),
            'total' => (float) ($order->total ?? 0),
            'status' => $order->status ?? 'pending',
            'driver_assignment_attempts' => (int) ($order->driver_assignment_attempts ?? 0),
            'driver_assigned_at' => $order->driver_assigned_at ? $order->driver_assigned_at->toIso8601String() : null,
            'driver_accepted_at' => $order->driver_accepted_at ? $order->driver_accepted_at->toIso8601String() : null,
            'route_batch_id' => $order->route_batch_id,
            'route_batch' => $routeBatch,
            'reached_at' => $order->reached_at ? $order->reached_at->toIso8601String() : null,
            'payment_method' => $order->payment_method ?? 'cod',
            'payment_status' => $order->payment_status ?? 'pending',
            'delivery_payment_mode' => $order->delivery_payment_mode,
            'cash_collected_amount' => $order->cash_collected_amount !== null ? (float) $order->cash_collected_amount : null,
            'cash_collected_at' => $order->cash_collected_at ? $order->cash_collected_at->toIso8601String() : null,
            'cod_deposited_amount' => $order->cod_deposited_amount !== null ? (float) $order->cod_deposited_amount : 0,
            'cod_deposited_at' => $order->cod_deposited_at ? $order->cod_deposited_at->toIso8601String() : null,
            'cod_reconciliation_status' => $order->cod_reconciliation_status ?? 'pending',
            'cod_outstanding_amount' => max(0, (float) ($order->cash_collected_amount ?? 0) - (float) ($order->cod_deposited_amount ?? 0)),
            'online_payment_verified_at' => $order->online_payment_verified_at ? $order->online_payment_verified_at->toIso8601String() : null,
            'payment_source' => $order->payment_source,
            'payment_gateway' => $order->payment_gateway,
            'payment_link_id' => $order->payment_link_id,
            'paid_at' => $order->paid_at ? $order->paid_at->toIso8601String() : null,
            'payment_summary' => app(OrderPaymentService::class)->statusPayload($order),
            'active_payment_attempt' => app(OrderPaymentService::class)->statusPayload($order)['active_attempt'] ?? null,
            'cancellation_reason' => $order->cancellation_reason,
            'refund_status' => $order->refund_status,
            'refund_amount' => $order->refund_amount !== null ? (float) $order->refund_amount : null,
            'created_at' => $order->created_at ? $order->created_at->toIso8601String() : Carbon::now()->toIso8601String(),
            'delivered_at' => $order->delivered_at ? $order->delivered_at->toIso8601String() : null,
            'cancelled_at' => $order->cancelled_at ? $order->cancelled_at->toIso8601String() : null,
            'restaurant' => $order->relationLoaded('restaurant') && $order->restaurant ? [
                'id' => $order->restaurant->id,
                'name' => $order->restaurant->name,
                'slug' => $order->restaurant->slug,
                'email' => $order->restaurant->email,
                'phone' => $order->restaurant->phone,
                'address' => $order->restaurant->address,
                'city' => $order->restaurant->city,
                'state' => $order->restaurant->state,
                'pincode' => $order->restaurant->pincode,
                'latitude' => $order->restaurant->latitude !== null ? (float) $order->restaurant->latitude : 0,
                'longitude' => $order->restaurant->longitude !== null ? (float) $order->restaurant->longitude : 0,
                'delivery_radius' => (float) ($order->restaurant->delivery_radius ?? 10),
                'min_order_amount' => (float) ($order->restaurant->min_order_amount ?? 0),
                'delivery_fee' => (float) ($order->restaurant->delivery_fee ?? 0),
                'delivery_time' => (int) ($order->restaurant->delivery_time ?? 30),
                'cuisine' => $order->restaurant->cuisine ?? [],
                'logo_image' => $order->restaurant->logo_image,
                'banner_image' => $order->restaurant->banner_image,
                'rating' => (int) ($order->restaurant->total_ratings ?? $order->restaurant->review_count ?? 0) >= 3
                    ? (float) ($order->restaurant->rating ?? 0)
                    : null,
                'review_count' => (int) ($order->restaurant->total_ratings ?? $order->restaurant->review_count ?? 0),
                'total_ratings' => (int) ($order->restaurant->total_ratings ?? $order->restaurant->review_count ?? 0),
                'is_open' => (bool) $order->restaurant->is_open,
                'is_verified' => (bool) ($order->restaurant->is_verified ?? false),
                'is_featured' => (bool) ($order->restaurant->is_featured ?? false),
                'restaurant_type' => $order->restaurant->restaurant_type,
                'dining_charge' => $order->restaurant->dining_charge !== null ? (float) $order->restaurant->dining_charge : null,
                'weekly_timings' => $order->restaurant->weekly_timings,
                'created_at' => $order->restaurant->created_at ? $order->restaurant->created_at->toIso8601String() : Carbon::now()->toIso8601String(),
            ] : null,
            'driver' => $order->relationLoaded('driver') && $order->driver ? [
                'id' => $order->driver->id,
                'name' => $order->driver->name,
                'phone' => $order->driver->phone,
            ] : null,
            'otp_verified' => (bool) $order->otp_verified,
            'eta' => $eta,
            'estimated_delivery_minutes' => $eta['eta_minutes'] ?? null,
            'estimated_delivery_label' => $eta['eta_range'] ?? null,
        ];
    }

    private function routeBatchSummary(Order $order): ?array
    {
        if (blank($order->route_batch_id) || ! $order->driver_id) {
            return null;
        }

        $batchOrders = Order::with('restaurant:id,name')
            ->where('driver_id', $order->driver_id)
            ->where('route_batch_id', $order->route_batch_id)
            ->orderBy('created_at')
            ->get();

        if ($batchOrders->count() < 2) {
            return null;
        }

        return [
            'id' => $order->route_batch_id,
            'orders_count' => $batchOrders->count(),
            'order_ids' => $batchOrders->pluck('id')->values()->all(),
            'order_numbers' => $batchOrders->pluck('order_number')->values()->all(),
            'active_order_ids' => $batchOrders
                ->whereNotIn('status', ['delivered', 'cancelled'])
                ->pluck('id')
                ->values()
                ->all(),
            'restaurants' => $batchOrders
                ->map(fn (Order $batchOrder) => $batchOrder->restaurant?->name)
                ->filter()
                ->unique()
                ->values()
                ->all(),
        ];
    }

    /**
     * A 403 the app understands when the driver is not enabled for what they are about to do, otherwise null. With no mode
     * given (or "all") being enabled for any service is enough.
     */
    private function planRefusal(?User $driver, ?string $mode): ?\Illuminate\Http\JsonResponse
    {
        if (! $driver) {
            return null;
        }
        $entitlements = app(DriverAccess::class);
        $blocked = function (string $product) use ($entitlements, $driver) {
            $code = $entitlements->vehicleRefusal($driver, $product);

            return response()->json(['success' => false, 'code' => 'VEHICLE_BLOCKED', 'reason' => $code, 'product' => $product, 'message' => (new \App\Services\DriverEligibility())->message($code, $driver), 'data' => $entitlements->summary($driver)], 403);
        };
        if (! $mode || $mode === 'all') {
            $open = $entitlements->summary($driver)['open'];
            if ($open) {
                // working in any service the vehicle allows is enough
                foreach ($open as $p) {
                    if ($entitlements->vehicleRefusal($driver, $p) === null) {
                        return null;
                    }
                }

                return $blocked($open[0]);
            }
            $product = 'delivery';
        } else {
            $product = $entitlements->productForMode($mode);
            if ($entitlements->can($driver, $product)) {
                return $entitlements->vehicleRefusal($driver, $product) === null ? null : $blocked($product);
            }
        }

        return response()->json([
            'success' => false, 'code' => 'ACCESS_REQUIRED', 'product' => $product,
            'message' => 'Your account is not enabled for ' . (DriverAccess::PRODUCTS[$product] ?? $product) . ' yet. Ask for access in the app.',
            'data' => $entitlements->summary($driver),
        ], 403);
    }

    private function requestedServiceMode(Request $request, int $driverId): string
    {
        $driver = User::with('driverServiceModes')->find($driverId);
        return $this->normalizeServiceMode($request->input('service_mode'), $this->availableServiceModesFor($driver));
    }

    private function availableServiceModesFor(?User $driver): array
    {
        if (! $driver) {
            return ['food', 'grocery'];
        }
        $modes = $driver->relationLoaded('driverServiceModes') ? $driver->driverServiceModes : $driver->driverServiceModes()->get();
        $active = $modes->where('is_active', true)->pluck('service_type')->filter()->values()->all();
        return ! empty($active) ? $active : ['food', 'grocery'];
    }

    private function normalizeServiceMode(?string $mode, array $availableModes): string
    {
        $availableModes = array_values(array_unique(array_filter($availableModes)));
        if (count($availableModes) > 1 && ($mode === null || $mode === 'all')) {
            return 'all';
        }
        if ($mode && in_array($mode, $availableModes, true)) {
            return $mode;
        }
        return $availableModes[0] ?? 'food';
    }

    private function parcelVehicleTypesPayload(?User $driver): array
    {
        if (! $driver) {
            return [];
        }
        $types = $driver->relationLoaded('activeParcelVehicleTypes') ? $driver->activeParcelVehicleTypes : $driver->activeParcelVehicleTypes()->get();
        return $types->map(fn (ParcelVehicleType $type) => [
            'id' => $type->id,
            'name' => $type->name,
            'slug' => $type->slug,
            'icon' => $type->icon,
            'image' => $type->image,
            'image_url' => $type->image_url,
            'max_weight_kg' => (float) $type->max_weight_kg,
        ])->values()->all();
    }

    private function openParcelRequestScope($query, int $driverId): void
    {
        $driver = User::with(['driverServiceModes', 'activeParcelVehicleTypes'])->find($driverId);
        $status = Cache::get("driver_status_{$driverId}", ['is_online' => false]);
        $vehicleTypeIds = $driver ? (new \App\Services\DriverEligibility())->allowedParcelTypeIds($driver) : [];

        if (! $driver || ! $driver->is_active || ! ($status['is_online'] ?? false) || ! in_array('parcel', $this->availableServiceModesFor($driver), true) || empty($vehicleTypeIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->where('service_type', 'parcel')
            ->whereNull('driver_id')
            ->visibleToRestaurant()
            ->whereIn('status', ['pending', 'payment_pending'])
            ->when($driver->branch_id, function ($branchQuery) use ($driver) {
                $branchQuery->where(function ($scope) use ($driver) {
                    $scope->where('branch_id', $driver->branch_id)->orWhereNull('branch_id');
                });
            })
            ->whereHas('parcelOrder', function ($parcelQuery) use ($vehicleTypeIds) {
                $parcelQuery->whereIn('parcel_vehicle_type_id', $vehicleTypeIds)
                    ->whereRaw('COALESCE(actual_weight_kg, declared_weight_kg, weight_kg, 0) <= COALESCE((select max_weight_kg from parcel_vehicle_types where parcel_vehicle_types.id = parcel_orders.parcel_vehicle_type_id), 0)');
            })
            ->where(function ($rejected) use ($driverId) {
                $rejected->whereNull('rejected_driver_ids')
                    ->orWhereJsonDoesntContain('rejected_driver_ids', (int) $driverId);
            });
    }

}
