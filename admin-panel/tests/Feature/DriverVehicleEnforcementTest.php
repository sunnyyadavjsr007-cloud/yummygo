<?php

namespace Tests\Feature;

use App\Models\DriverVehicle;
use App\Models\DriverVehicleClass;
use App\Models\DriverVehicleDocument;
use App\Models\Order;
use App\Models\ParcelOrder;
use App\Models\ParcelVehicleType;
use App\Models\RideBooking;
use App\Models\RideVehicleType;
use App\Models\User;
use App\Services\AutoAssignDriverService;
use App\Services\DriverAccess;
use App\Services\DriverEligibility;
use App\Services\DriverVehicles;
use App\Services\RideAutoAssignDriverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Step 4: one vehicle decides what a driver may do, and an expired document switches it off. */
class DriverVehicleEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private RideVehicleType $bikeRide;
    private RideVehicleType $cabRide;
    private ParcelVehicleType $twoWheeler;
    private ParcelVehicleType $car;

    protected function setUp(): void
    {
        parent::setUp();
        RideVehicleType::query()->delete();
        ParcelVehicleType::query()->delete();
        $this->bikeRide = RideVehicleType::create(['name' => 'Bike', 'base_fare' => 20, 'per_km_fare' => 6, 'minimum_fare' => 20, 'is_active' => true]);
        $this->cabRide = RideVehicleType::create(['name' => 'Cab', 'base_fare' => 50, 'per_km_fare' => 12, 'minimum_fare' => 50, 'is_active' => true]);
        $this->twoWheeler = ParcelVehicleType::create(['name' => '2 Wheeler', 'slug' => 'tw', 'min_weight_kg' => 0, 'max_weight_kg' => 20, 'base_fare' => 30, 'per_km_fare' => 5, 'is_active' => true]);
        $this->car = ParcelVehicleType::create(['name' => 'Car', 'slug' => 'car-p', 'min_weight_kg' => 5, 'max_weight_kg' => 100, 'base_fare' => 60, 'per_km_fare' => 9, 'is_active' => true]);
        DriverVehicleClass::where('slug', 'motorbike-scooter')->update(['allows_delivery' => true, 'ride_vehicle_type_ids' => [$this->bikeRide->id], 'parcel_vehicle_type_ids' => [$this->twoWheeler->id], 'document_type_ids' => []]);
        DriverVehicleClass::where('slug', 'cab')->update(['allows_delivery' => false, 'ride_vehicle_type_ids' => [$this->cabRide->id], 'parcel_vehicle_type_ids' => [$this->car->id], 'document_type_ids' => []]);
    }

    private function driver(string $classSlug, string $status = 'approved'): User
    {
        Role::findOrCreate('delivery_partner', 'web');
        $u = User::factory()->create(['is_active' => true, 'ride_service_enabled' => true]);
        $u->assignRole('delivery_partner');
        DriverVehicle::create(['driver_id' => $u->id, 'driver_vehicle_class_id' => DriverVehicleClass::where('slug', $classSlug)->firstOrFail()->id, 'vehicle_number' => 'MH12 X 1', 'status' => $status]);

        return $u;
    }

    private function ride(RideVehicleType $tier): RideBooking
    {
        return RideBooking::create([
            'user_id' => User::factory()->create()->id, 'ride_vehicle_type_id' => $tier->id, 'pickup_address' => 'A', 'pickup_lat' => 18.52, 'pickup_lng' => 73.85, 'drop_address' => 'B', 'drop_lat' => 18.6, 'drop_lng' => 73.9,
            'fare' => 100, 'payment_method' => 'cash', 'payment_status' => 'pending', 'status' => 'pending', 'ride_number' => 'R' . uniqid(), 'booking_type' => 'ride',
        ]);
    }

    private function online(User $u): void
    {
        Cache::put("driver_status_{$u->id}", ['is_online' => true, 'service_mode' => 'ride'], now()->addDay());
        Cache::put("driver_location_{$u->id}", ['lat' => 18.521, 'lng' => 73.851, 'updated_at' => now()->toIso8601String()], now()->addDay());
    }

    public function test_the_eligibility_check_follows_the_class(): void
    {
        $e = new DriverEligibility();
        $bike = $this->driver('motorbike-scooter');
        $cab = $this->driver('cab');

        $this->assertNull($e->deliveryFailure($bike));
        $this->assertSame('delivery_not_allowed', $e->deliveryFailure($cab), 'a Cab cannot do delivery');
        $this->assertNull($e->rideFailure($bike, $this->bikeRide->id));
        $this->assertSame('ride_tier_not_allowed', $e->rideFailure($bike, $this->cabRide->id), 'a Bike never takes a Cab ride');
        $this->assertSame('ride_tier_not_allowed', $e->rideFailure($cab, $this->bikeRide->id));
        $this->assertNull($e->parcelFailure($bike, $this->twoWheeler->id, 12));
        $this->assertSame('parcel_type_not_allowed', $e->parcelFailure($bike, $this->car->id, 12));
        $this->assertSame('parcel_overweight', $e->parcelFailure($bike, $this->twoWheeler->id, 30));
        $this->assertNull($e->parcelFailure($cab, $this->car->id, 40), 'admin ticked Car for the Cab class, so it may carry it');

        $this->assertSame('vehicle_missing', $e->deliveryFailure(User::factory()->create()), 'no vehicle, no work');
        $this->assertSame('vehicle_waiting', $e->deliveryFailure($this->driverWithPendingOnly()));
        $this->assertStringContainsString('cannot be used for food and grocery delivery', $e->message('delivery_not_allowed', $cab));
    }

    private function driverWithPendingOnly(): User
    {
        $u = $this->driver('motorbike-scooter', 'pending');

        return $u;
    }

    public function test_ride_dispatch_and_accept_are_strict_by_tier(): void
    {
        $bikeDriver = $this->driver('motorbike-scooter');
        $cabDriver = $this->driver('cab');
        $this->online($bikeDriver);
        $this->online($cabDriver);

        $cabRide = $this->ride($this->cabRide);
        $picked = app(RideAutoAssignDriverService::class)->findNearestEligibleDriver($cabRide);
        $this->assertSame($cabDriver->id, $picked?->id, 'only the Cab driver is offered a Cab ride');
        $this->assertSame($bikeDriver->id, app(RideAutoAssignDriverService::class)->findNearestEligibleDriver($this->ride($this->bikeRide))?->id);

        // a Bike driver cannot see or accept the Cab ride by hand either
        Sanctum::actingAs($bikeDriver);
        $ids = collect($this->getJson('/api/driver/rides')->assertOk()->json('data'))->pluck('id');
        $this->assertNotContains($cabRide->id, $ids->all());
        $this->postJson("/api/driver/rides/{$cabRide->id}/accept")->assertStatus(422)->assertJsonPath('code', 'ride_tier_not_allowed');
        Sanctum::actingAs($cabDriver);
        $this->postJson("/api/driver/rides/{$cabRide->id}/accept")->assertOk();
    }

    public function test_a_cab_cannot_go_online_for_delivery_but_a_bike_can_and_the_message_says_why(): void
    {
        $access = app(DriverAccess::class);
        $cab = $this->driver('cab');
        $bike = $this->driver('motorbike-scooter');

        $this->assertSame('delivery_not_allowed', $access->vehicleRefusal($cab, 'delivery'));
        $this->assertNull($access->vehicleRefusal($bike, 'delivery'));
        $this->assertNull($access->vehicleRefusal($cab, 'ride_parcel'));

        Sanctum::actingAs($cab);
        $this->postJson('/api/driver/toggle-status', ['is_online' => true, 'service_mode' => 'food'])->assertStatus(403)->assertJsonPath('code', 'VEHICLE_BLOCKED')->assertJsonPath('reason', 'delivery_not_allowed');
        $summary = $this->getJson('/api/driver/access')->assertOk()->json('data.products');
        $this->assertTrue($summary['delivery']['vehicle_blocked']);
        $this->assertFalse($summary['ride_parcel']['vehicle_blocked']);
        Sanctum::actingAs($bike);
        $this->assertNotSame(403, $this->postJson('/api/driver/toggle-status', ['is_online' => true, 'service_mode' => 'food'])->getStatusCode());
    }

    public function test_food_and_parcel_assignment_follow_the_vehicle(): void
    {
        $assign = app(AutoAssignDriverService::class);
        $bike = $this->driver('motorbike-scooter');
        $cab = $this->driver('cab');
        \App\Models\DriverServiceMode::create(['driver_id' => $bike->id, 'service_type' => 'parcel', 'is_active' => true]);
        \App\Models\DriverServiceMode::create(['driver_id' => $cab->id, 'service_type' => 'parcel', 'is_active' => true]);

        $order = $this->parcelOrder($this->twoWheeler->id, 8);
        $this->assertTrue($assign->driverCanTakeOrder($bike, $order));
        $this->assertFalse($assign->driverCanTakeOrder($cab, $order), 'the Cab class does not carry a 2 Wheeler parcel');
        $heavy = $this->parcelOrder($this->twoWheeler->id, 35);
        $this->assertFalse($assign->driverCanTakeOrder($bike, $heavy), 'over the maximum of the type');
        $carParcel = $this->parcelOrder($this->car->id, 40);
        $this->assertTrue($assign->driverCanTakeOrder($cab, $carParcel));
        $this->assertFalse($assign->driverCanTakeOrder($bike, $carParcel));
        $light = $this->parcelOrder($this->car->id, 2);
        $this->assertFalse($assign->driverCanTakeOrder($cab, $light), 'under the type minimum of 5 kg, a smaller vehicle is the right one');
    }

    private function parcelOrder(int $typeId, float $kg): Order
    {
        $order = Order::create([
            'service_type' => 'parcel', 'customer_id' => User::factory()->create()->id, 'restaurant_id' => null, 'order_type' => 'delivery',
            'items' => [['name' => 'Box', 'quantity' => 1]], 'subtotal' => 100, 'delivery_fee' => 100, 'tax' => 0, 'discount' => 0, 'total' => 100,
            'payment_method' => 'cod', 'delivery_payment_mode' => 'cod', 'payment_status' => 'pending', 'status' => 'pending',
            'customer_name' => 'S', 'customer_phone' => '9999999999', 'customer_address' => ['address' => 'A'], 'delivery_address' => 'B', 'delivery_otp' => 1234,
        ]);
        ParcelOrder::create(['order_id' => $order->id, 'parcel_vehicle_type_id' => $typeId, 'package_type' => 'Box', 'weight_kg' => $kg, 'declared_weight_kg' => $kg, 'weight_verification_status' => 'pending',
            'pickup_address' => ['address' => 'A'], 'drop_address' => ['address' => 'B'], 'sender_name' => 'S', 'sender_phone' => '9999999999', 'receiver_name' => 'R', 'receiver_phone' => '8888888888', 'pickup_otp' => 1111]);

        return $order;
    }

    public function test_the_daily_job_warns_then_suspends_on_the_expiry_day_and_takes_the_driver_offline(): void
    {
        $doc = \App\Models\DriverDocumentType::where('slug', 'insurance')->firstOrFail();
        DriverVehicleClass::where('slug', 'motorbike-scooter')->update(['document_type_ids' => [$doc->id]]);
        $driver = $this->driver('motorbike-scooter');
        $v = DriverVehicle::where('driver_id', $driver->id)->firstOrFail();
        $d = DriverVehicleDocument::create(['driver_vehicle_id' => $v->id, 'driver_document_type_id' => $doc->id, 'file' => 'x.jpg', 'status' => 'approved', 'expiry_date' => now()->addDays(15)]);
        $this->online($driver);

        $this->artisan('drivers:check-vehicle-documents')->expectsOutputToContain('sent 1 warning')->assertSuccessful();
        $this->assertSame('approved', $v->fresh()->status);

        // the last day: still working, warned again; the next morning: suspended and offline
        $d->update(['expiry_date' => now()->toDateString()]);
        $this->artisan('drivers:check-vehicle-documents')->assertSuccessful();
        $this->assertSame('approved', $v->fresh()->status);
        $d->update(['expiry_date' => now()->subDay()->toDateString()]);
        $this->artisan('drivers:check-vehicle-documents')->expectsOutputToContain('Suspended 1 vehicle')->assertSuccessful();

        $v->refresh();
        $this->assertSame('suspended', $v->status);
        $this->assertStringContainsString('Insurance expired', $v->status_reason);
        $this->assertFalse((bool) Cache::get("driver_status_{$driver->id}")['is_online']);
        $this->assertSame('vehicle_suspended', (new DriverEligibility())->deliveryFailure($driver));
    }

    public function test_an_expired_document_blocks_work_even_if_the_daily_job_never_ran(): void
    {
        $doc = \App\Models\DriverDocumentType::where('slug', 'insurance')->firstOrFail();
        DriverVehicleClass::where('slug', 'motorbike-scooter')->update(['document_type_ids' => [$doc->id]]);
        $driver = $this->driver('motorbike-scooter');
        $v = DriverVehicle::where('driver_id', $driver->id)->firstOrFail();
        DriverVehicleDocument::create(['driver_vehicle_id' => $v->id, 'driver_document_type_id' => $doc->id, 'file' => 'x.jpg', 'status' => 'approved', 'expiry_date' => now()->subDay()]);

        $this->assertSame('approved', $v->fresh()->status, 'the job has not run');
        $this->assertSame('vehicle_suspended', (new DriverEligibility())->deliveryFailure($driver));
        $this->assertSame('vehicle_suspended', (new DriverEligibility())->rideFailure($driver, $this->bikeRide->id));
    }

    public function test_approving_a_service_request_gives_the_driver_an_approved_vehicle_from_it(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        Role::findOrCreate('delivery_partner', 'web');
        $d = User::factory()->create(['is_active' => true]);
        $d->assignRole('delivery_partner');
        $access = app(DriverAccess::class);

        $req = $access->request($d, 'ride_parcel', ['vehicle_type' => 'Cab', 'vehicle_number' => 'MH12 ZZ 9', 'answers' => ['vehicle_type' => 'Cab', 'vehicle_number' => 'MH12 ZZ 9']]);
        $this->assertNull(app(DriverVehicles::class)->current($d));
        $access->approve($req, $admin);

        $v = app(DriverVehicles::class)->current($d);
        $this->assertSame('cab', $v->vehicleClass->slug);
        $this->assertSame('MH12 ZZ 9', $v->vehicle_number);
        $this->assertNull((new DriverEligibility())->rideFailure($d->fresh(), $this->cabRide->id));
        $this->assertSame('delivery_not_allowed', (new DriverEligibility())->deliveryFailure($d->fresh()));
    }
}
