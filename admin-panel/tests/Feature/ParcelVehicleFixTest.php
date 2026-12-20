<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\ParcelOrder;
use App\Models\ParcelVehicleType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** A parcel always has a vehicle type to be weighed against, and the type cannot be deleted from under its orders. */
class ParcelVehicleFixTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\GivesDriversVehicles;

    protected function setUp(): void
    {
        parent::setUp();
        ParcelVehicleType::query()->delete(); // the migrations seed starter types; these tests set up their own
    }

    private function type(string $name, float $max): ParcelVehicleType
    {
        return ParcelVehicleType::create(['name' => $name, 'max_weight_kg' => $max, 'base_fare' => 40, 'per_km_fare' => 6, 'is_active' => true]);
    }

    private function parcel(User $driver, ?int $typeId, float $declared): Order
    {
        $order = Order::create([
            'service_type' => 'parcel', 'customer_id' => User::factory()->create()->id, 'restaurant_id' => null, 'order_type' => 'delivery',
            'items' => [['name' => 'Box', 'quantity' => 1]], 'subtotal' => 100, 'delivery_fee' => 100, 'tax' => 0, 'discount' => 0, 'total' => 100,
            'payment_method' => 'cod', 'delivery_payment_mode' => 'cod', 'payment_status' => 'pending', 'status' => 'ready_for_pickup', 'driver_id' => $driver->id,
            'customer_name' => 'Sender', 'customer_phone' => '9999999999', 'customer_address' => ['address' => 'A'], 'delivery_address' => 'B', 'delivery_otp' => 1234,
        ]);
        ParcelOrder::create(['order_id' => $order->id, 'parcel_vehicle_type_id' => $typeId, 'package_type' => 'Box', 'weight_kg' => $declared, 'declared_weight_kg' => $declared, 'weight_verification_status' => 'pending',
            'pickup_address' => ['address' => 'A'], 'drop_address' => ['address' => 'B'], 'sender_name' => 'Sender', 'sender_phone' => '9999999999', 'receiver_name' => 'Rec', 'receiver_phone' => '8888888888', 'pickup_otp' => 1111]);

        return $order;
    }

    private function driver(): User
    {
        Role::findOrCreate('delivery_partner', 'web');
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('delivery_partner');
        $this->giveVehicle($u);

        return $u;
    }

    public function test_the_smallest_active_type_that_carries_the_weight_is_chosen(): void
    {
        $this->assertNull(ParcelVehicleType::bestFor(5), 'no types yet');
        $bike = $this->type('2 Wheeler', 20);
        $van = $this->type('Mini Van', 300);
        ParcelVehicleType::create(['name' => 'Off', 'slug' => 'off', 'max_weight_kg' => 30, 'base_fare' => 1, 'per_km_fare' => 1, 'is_active' => false]);

        $this->assertSame($bike->id, ParcelVehicleType::bestFor(5)->id);
        $this->assertSame($bike->id, ParcelVehicleType::bestFor(20)->id);
        $this->assertSame($van->id, ParcelVehicleType::bestFor(21)->id);
        $this->assertSame($van->id, ParcelVehicleType::bestFor(900)->id, 'heavier than everything: the biggest type, which then refuses at pickup');
    }

    public function test_an_order_without_a_vehicle_type_is_put_on_the_right_one_at_pickup(): void
    {
        $bike = $this->type('2 Wheeler', 20);
        $this->type('Mini Van', 300);
        $driver = $this->driver();
        $order = $this->parcel($driver, null, 4);
        Sanctum::actingAs($driver);

        $this->postJson("/api/driver/orders/{$order->id}/parcel/verify-weight", ['actual_weight_kg' => 4])->assertOk();
        $this->assertSame($bike->id, (int) $order->parcelOrder->fresh()->parcel_vehicle_type_id);
    }

    public function test_with_no_types_at_all_the_driver_gets_a_clear_message(): void
    {
        $driver = $this->driver();
        $order = $this->parcel($driver, null, 4);
        Sanctum::actingAs($driver);

        $this->postJson("/api/driver/orders/{$order->id}/parcel/verify-weight", ['actual_weight_kg' => 4])
            ->assertStatus(422)->assertJsonPath('message', 'No parcel vehicle types are set up yet. Ask the admin to add one.');
    }

    public function test_over_the_types_maximum_is_still_blocked_at_pickup(): void
    {
        $bike = $this->type('2 Wheeler', 20);
        $driver = $this->driver();
        $order = $this->parcel($driver, $bike->id, 10);
        Sanctum::actingAs($driver);

        $this->postJson("/api/driver/orders/{$order->id}/parcel/verify-weight", ['actual_weight_kg' => 35])
            ->assertStatus(422)->assertJsonPath('data.vehicle_suitable', false);
    }

    public function test_a_type_with_parcels_or_drivers_cannot_be_deleted_but_an_unused_one_can(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $used = $this->type('Used', 20);
        $free = $this->type('Free', 50);
        $this->parcel($this->driver(), $used->id, 3);

        $this->actingAs($admin)->delete("/admin/parcel-vehicle-types/{$used->id}")->assertSessionHas('error');
        $this->assertNotNull(ParcelVehicleType::find($used->id));
        $this->actingAs($admin)->delete("/admin/parcel-vehicle-types/{$free->id}")->assertSessionHas('success');
        $this->assertNull(ParcelVehicleType::find($free->id));
    }
}
