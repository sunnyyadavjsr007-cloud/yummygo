<?php

namespace Tests\Feature;

use App\Models\DriverDocumentType;
use App\Models\DriverVehicleClass;
use App\Models\ParcelVehicleType;
use App\Models\RideVehicleType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Step 2: vehicle classes, driver documents and the Porter-style parcel type settings. */
class DriverVehicleSetupTest extends TestCase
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

    public function test_starting_classes_and_documents_exist_with_the_rules_you_asked_for(): void
    {
        $bike = DriverVehicleClass::where('slug', 'motorbike-scooter')->firstOrFail();
        $cab = DriverVehicleClass::where('slug', 'cab')->firstOrFail();
        $this->assertTrue($bike->allows_delivery);
        $this->assertFalse($cab->allows_delivery, 'a Cab cannot do delivery');
        $this->assertSame([], $cab->parcel_vehicle_type_ids, 'a Cab carries no parcels until admin ticks a type');
        $this->assertNotEmpty($bike->documentTypes());
        $this->assertTrue(DriverDocumentType::where('slug', 'driving-licence')->firstOrFail()->needs_expiry);
    }

    public function test_the_pages_render_and_a_class_is_created_edited_and_removed(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        foreach (['/vehicle-classes', '/vehicle-classes/new', '/document-types', '/document-types/new'] as $page) {
            $this->get(self::P . $page)->assertOk();
        }

        $ride = RideVehicleType::create(['name' => 'Cab XL', 'base_fare' => 50, 'per_km_fare' => 10, 'minimum_fare' => 50, 'is_active' => true]);
        $parcel = ParcelVehicleType::create(['name' => 'Car', 'slug' => 'car-x', 'min_weight_kg' => 5, 'max_weight_kg' => 100, 'base_fare' => 50, 'per_km_fare' => 9, 'is_active' => true]);
        $doc = DriverDocumentType::where('slug', 'rc')->firstOrFail();

        $this->post(self::P . '/vehicle-classes', ['name' => 'Car', 'allows_delivery' => 0, 'ride_vehicle_type_ids' => [$ride->id], 'parcel_vehicle_type_ids' => [$parcel->id], 'document_type_ids' => [$doc->id], 'is_active' => 1])->assertRedirect();
        $class = DriverVehicleClass::where('slug', 'car')->firstOrFail();
        $this->assertFalse($class->allows_delivery);
        $this->assertTrue($class->allowsRide($ride->id));
        $this->assertTrue($class->allowsParcel($parcel->id));
        $this->get(self::P . "/vehicle-classes/{$class->id}")->assertOk()->assertSee('Car')->assertSee('5 to 100 kg');
        $this->get(self::P . "/vehicle-classes/{$class->id}/edit")->assertOk();

        $this->put(self::P . "/vehicle-classes/{$class->id}", ['name' => 'Car', 'allows_delivery' => 1, 'is_active' => 1])->assertRedirect();
        $class->refresh();
        $this->assertTrue($class->allows_delivery);
        $this->assertSame([], $class->ride_vehicle_type_ids);

        $this->post(self::P . '/vehicle-classes', ['name' => 'Car'])->assertSessionHasErrors('name'); // names are unique
        $this->delete(self::P . "/vehicle-classes/{$class->id}")->assertRedirect();
        $this->assertNull(DriverVehicleClass::find($class->id));
    }

    public function test_removing_a_document_takes_it_off_every_class(): void
    {
        $this->actingAs($this->admin());
        $doc = DriverDocumentType::where('slug', 'insurance')->firstOrFail();
        $this->assertTrue(collect(DriverVehicleClass::where('slug', 'cab')->first()->document_type_ids)->contains($doc->id));

        $this->post(self::P . '/document-types', ['name' => 'Pollution certificate', 'needs_expiry' => 1, 'is_active' => 1])->assertRedirect();
        $this->assertTrue(DriverDocumentType::where('slug', 'pollution-certificate')->firstOrFail()->needs_expiry);

        $this->delete(self::P . "/document-types/{$doc->id}")->assertRedirect();
        $this->assertFalse(collect(DriverVehicleClass::where('slug', 'cab')->first()->document_type_ids)->contains($doc->id));
    }

    public function test_the_parcel_type_keeps_its_weight_range_rates_and_waiting_settings(): void
    {
        $this->actingAs($this->admin());
        $this->get(self::P . '/parcel-types/new')->assertOk()->assertSee('Min weight')->assertSee('Extra weight')->assertSee('Waiting and loading');

        $this->post('/admin/parcel-vehicle-types', [
            'name' => 'Cargo Van', '_return' => 'panel', 'min_weight_kg' => 20, 'max_weight_kg' => 200, 'base_fare' => 120, 'per_km_fare' => 14,
            'extra_weight_rate' => 3.5, 'weight_tolerance_percent' => 5, 'free_waiting_minutes' => 10, 'waiting_charge_per_min' => 2,
            'loading_help_available' => 1, 'loading_help_charge' => 80, 'max_length_cm' => 200,
        ])->assertRedirect();
        $t = ParcelVehicleType::where('name', 'Cargo Van')->firstOrFail();
        $this->assertEquals([20.0, 200.0, 3.5, 5.0, 10, 2.0, true, 80.0, 200.0], [(float) $t->min_weight_kg, (float) $t->max_weight_kg, (float) $t->extra_weight_rate, (float) $t->weight_tolerance_percent, (int) $t->free_waiting_minutes, (float) $t->waiting_charge_per_min, $t->loading_help_available, (float) $t->loading_help_charge, (float) $t->max_length_cm]);
        $this->get(self::P . "/parcel-types/{$t->id}")->assertOk()->assertSee('20 to 200 kg')->assertSee('tolerance');

        // a minimum that is not below the maximum is refused; without loading help the charge is dropped
        $this->post('/admin/parcel-vehicle-types', ['name' => 'Bad', 'min_weight_kg' => 50, 'max_weight_kg' => 40, 'base_fare' => 1, 'per_km_fare' => 1])->assertSessionHasErrors('min_weight_kg');
        $this->put("/admin/parcel-vehicle-types/{$t->id}", ['name' => 'Cargo Van', 'max_weight_kg' => 200, 'base_fare' => 120, 'per_km_fare' => 14, 'loading_help_charge' => 99])->assertRedirect();
        $t->refresh();
        $this->assertEquals(0.0, (float) $t->loading_help_charge);
        $this->assertEquals(0.0, (float) $t->min_weight_kg);
    }

    public function test_the_sidebar_lists_the_new_screens(): void
    {
        $this->actingAs($this->admin())->get(self::P . '/rides')->assertOk()->assertSee('Vehicle Classes')->assertSee('Driver Documents');
    }
}
