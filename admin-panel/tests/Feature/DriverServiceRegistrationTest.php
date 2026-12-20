<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\DriverVehicle;
use App\Models\DriverVehicleClass;
use App\Models\ParcelVehicleType;
use App\Models\PartnerApplication;
use App\Models\RideVehicleType;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** A driver first chooses Food & Quick Delivery or Cab & Parcel, and the form follows: vehicles and documents come from admin. */
class DriverServiceRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\DeliveryArea::create(['name' => 'Pune', 'area_type' => 'circle', 'latitude' => 18.52, 'longitude' => 73.85, 'radius_km' => 40, 'is_active' => true]);
    }

    private function form(string $product)
    {
        return $this->getJson('/api/partner-applications/driver-form?product=' . $product);
    }

    private function docs(DriverVehicleClass $c, ?string $expiry = null): array
    {
        $out = ['documents' => [], 'document_numbers' => [], 'document_expiry' => []];
        foreach ($c->documentTypes() as $d) {
            $out['documents'][$d->id] = UploadedFile::fake()->image($d->slug . '.jpg');
            if ($d->has_number) {
                $out['document_numbers'][$d->id] = 'NO-' . $d->id;
            }
            if ($d->needs_expiry) {
                $out['document_expiry'][$d->id] = $expiry ?? now()->addYear()->toDateString();
            }
        }

        return $out;
    }

    private function apply(DriverVehicleClass $class, string $product, array $over = [], ?string $expiry = null)
    {
        $raw = '9876543210';
        $token = str_repeat('t', 30) . uniqid();
        Cache::put('verified_phone:signup:' . sha1($token), PhoneNumber::normalize($raw, AppSetting::getValue('default_mobile_country_code', '+91')), 600);

        return $this->post('/api/partner-applications', $over + [
            'partner_type' => 'driver', 'service_product' => $product, 'vehicle_class_id' => $class->id, 'verified_phone_token' => $token,
            'full_name' => 'Asha Driver', 'email' => 'asha@example.com', 'phone' => $raw, 'city' => 'Pune', 'address' => '12 MG Road', 'latitude' => 18.52, 'longitude' => 73.85,
            'vehicle_number' => 'MH12 AB 1234', 'vehicle_model' => 'Splendor', 'terms' => '1',
        ] + $this->docs($class, $expiry), ['Accept' => 'application/json']);
    }

    public function test_the_form_lists_only_the_vehicles_that_fit_the_chosen_service_with_their_documents(): void
    {
        $delivery = collect($this->form('delivery')->assertOk()->json('data.classes'));
        $names = $delivery->pluck('name')->all();
        $this->assertContains('Bicycle', $names);
        $this->assertContains('Motorbike / Scooter', $names);
        $this->assertNotContains('Cab', $names, 'a Cab cannot deliver');
        $this->assertNotContains('Auto', $names);

        $ride = collect($this->form('ride_parcel')->assertOk()->json('data.classes'));
        $this->assertContains('Cab', $ride->pluck('name')->all());
        $this->assertContains('Auto', $ride->pluck('name')->all());
        $this->assertNotContains('Bicycle', $ride->pluck('name')->all(), 'a bicycle takes neither rides nor parcels');

        $bike = $delivery->firstWhere('name', 'Motorbike / Scooter');
        $this->assertContains('Driving licence', collect($bike['documents'])->pluck('name')->all());
        $this->assertTrue(collect($bike['documents'])->firstWhere('slug', 'driving-licence')['needs_expiry']);
        $this->assertTrue($bike['allows']['delivery']);

        $this->form('bogus')->assertStatus(422);
        $this->getJson('/api/partner-applications/driver-form')->assertStatus(422);
    }

    public function test_an_application_needs_the_documents_of_the_chosen_vehicle_and_nothing_else(): void
    {
        Storage::fake('public');
        $bicycle = DriverVehicleClass::where('slug', 'bicycle')->firstOrFail();
        $bike = DriverVehicleClass::where('slug', 'motorbike-scooter')->firstOrFail();

        // a bicycle asks for an ID and a photo, not a licence, RC or insurance, and needs no vehicle number
        $this->apply($bicycle, 'delivery', ['vehicle_number' => ''])->assertStatus(201);
        $this->assertSame(1, PartnerApplication::count());

        // a motorbike must send every document it needs, with numbers and a future expiry
        $r = $this->post('/api/partner-applications', ['partner_type' => 'driver', 'service_product' => 'delivery', 'vehicle_class_id' => $bike->id], ['Accept' => 'application/json'])->assertStatus(422);
        $keys = array_keys($r->json('errors'));
        $this->assertTrue(collect($keys)->contains(fn ($k) => str_starts_with($k, 'documents.')), 'missing documents are named');
        $this->apply($bike, 'delivery', ['email' => 'b@example.com', 'phone' => '9876500001'], now()->subDay()->toDateString())->assertStatus(422); // expired licence
    }

    public function test_a_vehicle_that_does_not_fit_the_service_is_refused(): void
    {
        $cab = DriverVehicleClass::where('slug', 'cab')->firstOrFail();
        $r = $this->apply($cab, 'delivery')->assertStatus(422);
        $this->assertArrayHasKey('vehicle_class_id', $r->json('errors'));
        $this->assertSame(0, PartnerApplication::count());
    }

    public function test_approving_gives_the_chosen_service_and_an_approved_vehicle_with_its_documents(): void
    {
        Storage::fake('public');
        Mail::fake();
        Role::findOrCreate('delivery_partner', 'web');
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $ride = RideVehicleType::create(['name' => 'Cab Reg', 'base_fare' => 50, 'per_km_fare' => 10, 'minimum_fare' => 50, 'is_active' => true]);
        $parcel = ParcelVehicleType::create(['name' => 'Cab Parcel', 'slug' => 'cab-parcel', 'min_weight_kg' => 0, 'max_weight_kg' => 60, 'base_fare' => 50, 'per_km_fare' => 8, 'is_active' => true]);
        $cab = DriverVehicleClass::where('slug', 'cab')->firstOrFail();
        $cab->update(['ride_vehicle_type_ids' => [$ride->id], 'parcel_vehicle_type_ids' => [$parcel->id]]);

        $this->apply($cab, 'ride_parcel')->assertStatus(201);
        $app = PartnerApplication::firstOrFail();
        $this->assertSame('Cab', $app->vehicle_type);
        $this->assertSame($cab->id, $app->onboarding_meta['service']['class_id']);

        $this->actingAs($admin)->get("/admin/partner-applications/{$app->id}")->assertOk()->assertSee('Cab & Parcel')->assertSee('View document');
        $this->actingAs($admin)->post("/admin/partner-applications/{$app->id}/approve", ['admin_notes' => 'ok'])->assertRedirect();

        $driver = User::where('email', 'asha@example.com')->firstOrFail();
        $v = DriverVehicle::where('driver_id', $driver->id)->firstOrFail();
        $this->assertSame('approved', $v->status);
        $this->assertSame('cab', $v->vehicleClass->slug);
        $this->assertSame('MH12 AB 1234', $v->vehicle_number);
        $this->assertSame($cab->documentTypes()->count(), $v->documents()->where('status', 'approved')->count());
        $this->assertTrue((bool) $driver->ride_service_enabled);
        $this->assertDatabaseHas('driver_service_modes', ['driver_id' => $driver->id, 'service_type' => 'parcel', 'is_active' => 1]);
        $this->assertDatabaseHas('driver_parcel_vehicle_types', ['driver_id' => $driver->id, 'parcel_vehicle_type_id' => $parcel->id]);
    }

    public function test_a_delivery_application_switches_on_food_and_grocery_only(): void
    {
        Storage::fake('public');
        Mail::fake();
        Role::findOrCreate('delivery_partner', 'web');
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $bike = DriverVehicleClass::where('slug', 'motorbike-scooter')->firstOrFail();

        $this->apply($bike, 'delivery')->assertStatus(201);
        $app = PartnerApplication::firstOrFail();
        $this->actingAs($admin)->post("/admin/partner-applications/{$app->id}/approve", [])->assertRedirect();

        $driver = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertDatabaseHas('driver_service_modes', ['driver_id' => $driver->id, 'service_type' => 'food', 'is_active' => 1]);
        $this->assertDatabaseHas('driver_service_modes', ['driver_id' => $driver->id, 'service_type' => 'grocery', 'is_active' => 1]);
        $this->assertFalse((bool) $driver->ride_service_enabled);
        $this->assertNull((new \App\Services\DriverEligibility())->deliveryFailure($driver->fresh()), 'the new driver can deliver straight away');
    }
}
