<?php

namespace Tests\Feature;

use App\Models\ParcelVehicleType;
use App\Models\RideBooking;
use App\Models\RideRentalPackage;
use App\Models\RideVehicleType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The Ride & Parcel admin panel: proper index, create/edit and show pages, and vehicle pictures. */
class RidePanelPagesTest extends TestCase
{
    use RefreshDatabase;

    private const P = '/admin/ride-panel';

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    public function test_every_list_renders_for_an_admin_and_redirects_everyone_else(): void
    {
        $admin = $this->admin();
        foreach (['', '/rides', '/rentals', '/parcels', '/ride-types', '/ride-types/new', '/parcel-types', '/parcel-types/new', '/packages', '/packages/new', '/vehicles'] as $page) {
            $r = $this->actingAs($admin)->get(self::P . $page);
            $this->assertContains($r->getStatusCode(), [200, 302], $page);
            if ($page !== '/vehicles') {
                $r->assertOk();
            }
        }
        $this->actingAs($admin)->get(self::P . '/vehicles')->assertRedirect(self::P . '/ride-types');
        $this->actingAs(User::factory()->create())->get(self::P . '/ride-types')->assertRedirect();
    }

    public function test_a_ride_type_can_be_created_with_a_picture_and_its_pages_work(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $img = UploadedFile::fake()->image('xl.png', 200, 200);

        $this->actingAs($admin)->post('/admin/ride-vehicle-types', [
            '_return' => 'panel', 'name' => 'Cab XL', 'base_fare' => 80, 'per_km_fare' => 18, 'capacity' => 6, 'is_active' => 1, 'image' => $img,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $t = RideVehicleType::where('name', 'Cab XL')->firstOrFail();
        $this->assertNotEmpty($t->image, 'the picture path is saved');
        $this->assertNotNull($t->image_url);

        $this->actingAs($admin)->get(self::P . '/ride-types')->assertOk()->assertSee('Cab XL');
        $this->actingAs($admin)->get(self::P . "/ride-types/{$t->id}")->assertOk()->assertSee('Cab XL')->assertSee('Rides booked');
        $this->actingAs($admin)->get(self::P . "/ride-types/{$t->id}/edit")->assertOk()->assertSee('Remove current image');

        // the customer app now receives the picture in the tier list
        $tiers = $this->getJson('/api/v1/rides/vehicle-tiers');
        if ($tiers->getStatusCode() === 200) {
            $this->assertSame($t->image_url, collect($tiers->json('data'))->firstWhere('id', $t->id)['image_url'] ?? null);
        }

        // replacing, then removing, the picture
        $old = $t->image;
        $this->actingAs($admin)->put("/admin/ride-vehicle-types/{$t->id}", [
            '_return' => 'panel', 'name' => 'Cab XL', 'base_fare' => 85, 'per_km_fare' => 18, 'is_active' => 1, 'image' => UploadedFile::fake()->image('new.png', 100, 100),
        ])->assertSessionHasNoErrors();
        $this->assertNotSame($old, $t->refresh()->image);
        $this->actingAs($admin)->put("/admin/ride-vehicle-types/{$t->id}", ['_return' => 'panel', 'name' => 'Cab XL', 'base_fare' => 85, 'per_km_fare' => 18, 'is_active' => 1, 'remove_image' => 1])->assertSessionHasNoErrors();
        $this->assertNull($t->refresh()->image);

        // a non-image upload is refused
        $this->actingAs($admin)->post('/admin/ride-vehicle-types', ['name' => 'Bad', 'base_fare' => 1, 'per_km_fare' => 1, 'image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('image');
    }

    public function test_a_ride_type_that_was_booked_is_kept_and_an_unused_one_can_go(): void
    {
        $admin = $this->admin();
        $used = RideVehicleType::create(['name' => 'Used', 'base_fare' => 50, 'per_km_fare' => 10, 'minimum_fare' => 50, 'is_active' => true]);
        $unused = RideVehicleType::create(['name' => 'Unused', 'base_fare' => 50, 'per_km_fare' => 10, 'minimum_fare' => 50, 'is_active' => true]);
        $customer = User::factory()->create();
        RideBooking::create(['user_id' => $customer->id, 'ride_vehicle_type_id' => $used->id, 'pickup_address' => 'A', 'drop_address' => 'B', 'fare' => 120, 'status' => 'pending', 'ride_number' => 'R1', 'start_pin' => '1234', 'booking_type' => 'ride', 'payment_method' => 'cash', 'payment_status' => 'pending']);

        $this->actingAs($admin)->delete("/admin/ride-vehicle-types/{$used->id}", ['_return' => 'panel'])->assertSessionHas('error');
        $this->assertNotNull(RideVehicleType::find($used->id));
        $this->actingAs($admin)->delete("/admin/ride-vehicle-types/{$unused->id}", ['_return' => 'panel'])->assertRedirect(self::P . '/ride-types');
        $this->assertNull(RideVehicleType::find($unused->id));
    }

    public function test_parcel_vehicles_take_a_picture_and_have_their_own_pages(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/parcel-vehicle-types', ['_return' => 'panel', 'name' => 'Cargo Van XL', 'max_weight_kg' => 500, 'base_fare' => 90, 'per_km_fare' => 16, 'image' => UploadedFile::fake()->image('t.jpg', 120, 120)])
            ->assertSessionHasNoErrors();
        $t = ParcelVehicleType::where('name', 'Cargo Van XL')->firstOrFail();
        $this->assertNotEmpty($t->image);
        $this->actingAs($admin)->get(self::P . '/parcel-types')->assertOk()->assertSee('Cargo Van XL');
        $this->actingAs($admin)->get(self::P . "/parcel-types/{$t->id}")->assertOk()->assertSee('Cargo Van XL');
        $this->actingAs($admin)->get(self::P . "/parcel-types/{$t->id}/edit")->assertOk()->assertSee('Remove current image');
        $this->actingAs($admin)->delete("/admin/parcel-vehicle-types/{$t->id}", ['_return' => 'panel'])->assertRedirect(self::P . '/parcel-types');
    }

    public function test_rental_packages_have_list_form_and_detail_pages(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(self::P . '/packages', ['name' => '4h / 40km', 'hours' => 4, 'km_included' => 40, 'price' => 899, 'is_active' => 1])->assertSessionHasNoErrors();
        $p = RideRentalPackage::where('name', '4h / 40km')->firstOrFail();
        $this->actingAs($admin)->get(self::P . '/packages?q=40km&status=active')->assertOk()->assertSee('4h / 40km');
        $this->actingAs($admin)->get(self::P . "/packages/{$p->id}")->assertOk()->assertSee('4 hours');
        $this->actingAs($admin)->get(self::P . "/packages/{$p->id}/edit")->assertOk()->assertSee('value="4h / 40km"', false);
        $this->actingAs($admin)->put(self::P . "/packages/{$p->id}", ['name' => '4h / 40km', 'hours' => 4, 'km_included' => 40, 'price' => 950])->assertRedirect(self::P . "/packages/{$p->id}");
        $this->assertSame('950.00', $p->refresh()->price);
        $this->actingAs($admin)->delete(self::P . "/packages/{$p->id}")->assertRedirect(self::P . '/packages');
    }

    public function test_a_ride_has_its_own_detail_page_where_a_driver_is_assigned(): void
    {
        $admin = $this->admin();
        $type = RideVehicleType::create(['name' => 'Cab', 'base_fare' => 50, 'per_km_fare' => 10, 'minimum_fare' => 50, 'is_active' => true]);
        $customer = User::factory()->create(['name' => 'Rider Rita']);
        $driver = User::factory()->create(['name' => 'Driver Dev', 'ride_service_enabled' => true, 'is_active' => true]);
        $b = RideBooking::create(['user_id' => $customer->id, 'ride_vehicle_type_id' => $type->id, 'pickup_address' => '12 MG Road', 'drop_address' => 'Airport', 'fare' => 320, 'status' => 'pending',
            'ride_number' => 'RD100', 'start_pin' => '4321', 'booking_type' => 'ride', 'payment_method' => 'cash', 'payment_status' => 'pending', 'distance_km' => 12.5]);

        $this->actingAs($admin)->get(self::P . '/rides')->assertOk()->assertSee('RD100')->assertSee('Rider Rita');
        $this->actingAs($admin)->get(self::P . '/rides?status=pending&q=RD1')->assertOk()->assertSee('RD100');
        $this->actingAs($admin)->get(self::P . "/rides/{$b->id}")->assertOk()->assertSee('12 MG Road')->assertSee('4321')->assertSee('Assign or update');

        $this->actingAs($admin)->patch(self::P . "/bookings/{$b->id}", ['status' => 'pending', 'driver_id' => $driver->id])->assertRedirect(self::P . "/rides/{$b->id}");
        $b->refresh();
        $this->assertSame('accepted', $b->status, 'assigning a driver to a waiting ride accepts it');
        $this->assertSame($driver->id, (int) $b->driver_id);
        $this->actingAs($admin)->get(self::P . "/rides/{$b->id}")->assertSee('Driver Dev');
    }

    public function test_a_parcel_has_its_own_detail_page_separate_from_the_order(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create(['name' => 'Sender Sam']);
        $vt = ParcelVehicleType::create(['name' => 'Detail Van', 'max_weight_kg' => 100, 'base_fare' => 60, 'per_km_fare' => 12, 'is_active' => true]);
        $orderId = \DB::table('orders')->insertGetId([
            'order_number' => 'PRC-1001', 'customer_id' => $customer->id, 'items' => '[]', 'subtotal' => 200, 'delivery_fee' => 20, 'tax' => 0, 'total' => 220, 'payment_method' => 'cash',
            'status' => 'confirmed', 'customer_address' => '{}', 'customer_phone' => '9999999999', 'customer_name' => 'Sender Sam', 'delivery_address' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $parcel = \App\Models\ParcelOrder::create(['order_id' => $orderId, 'parcel_vehicle_type_id' => $vt->id, 'package_type' => 'documents', 'weight_kg' => 2, 'sender_name' => 'Sender Sam', 'sender_phone' => '9000000001',
            'receiver_name' => 'Receiver Ria', 'receiver_phone' => '9000000002', 'pickup_address' => ['address' => 'Pickup Lane 1'], 'drop_address' => ['address' => 'Drop Street 9'], 'pickup_otp' => '1111', 'delivery_otp' => '2222', 'is_fragile' => true]);

        $this->actingAs($admin)->get(self::P . '/parcels')->assertOk()->assertSee('PRC-1001')->assertSee('Receiver Ria');
        $this->actingAs($admin)->get(self::P . '/parcels?q=Ria&status=confirmed')->assertOk()->assertSee('PRC-1001');
        $this->actingAs($admin)->get(self::P . '/parcels?q=nobody')->assertOk()->assertDontSee('PRC-1001');
        $this->actingAs($admin)->get(self::P . "/parcels/{$parcel->id}")->assertOk()
            ->assertSee('Pickup Lane 1')->assertSee('Drop Street 9')->assertSee('Detail Van')->assertSee('2222')->assertSee('Open order');
    }

    public function test_the_panels_use_the_main_admin_chrome_with_their_own_menu(): void
    {
        $admin = $this->admin();
        $html = $this->actingAs($admin)->get(self::P . '/rides')->assertOk()->getContent();
        $this->assertStringContainsString('class="sidebar" id="sidebar"', $html);          // the same sidebar as the main admin
        $this->assertStringContainsString('sidebar-nav-link', $html);
        $this->assertStringContainsString('Ride Bookings', $html);
        $this->assertStringContainsString('class="top-header"', $html);                    // the same top header
        $this->assertStringNotContainsString('pn-side', $html);                            // the old separate panel layout is gone
        $this->assertStringNotContainsString('Operations Center', $html);                  // not the main menu's brand block

        $svc = $this->actingAs($admin)->get('/admin/service-panel')->assertOk()->getContent();
        $this->assertStringContainsString('Service Booking', $svc);
        $this->assertStringContainsString('sidebar-section-title', $svc);
    }
}
