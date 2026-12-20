<?php

namespace Tests\Feature;

use App\Models\DriverServiceMode;
use App\Models\DriverServiceRequest;
use App\Models\ParcelVehicleType;
use App\Models\User;
use App\Services\DriverAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Which services a driver is enabled for, asking for more, and the admin queue that approves it. */
class DriverAccessTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\GivesDriversVehicles;

    private function driver(array $over = []): User
    {
        Role::findOrCreate('delivery_partner', 'web');
        $u = User::factory()->create($over + ['is_active' => true]);
        $u->assignRole('delivery_partner');
        $this->giveVehicle($u);

        return $u;
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    private function svc(): DriverAccess
    {
        return app(DriverAccess::class);
    }

    public function test_existing_drivers_keep_working_in_delivery_and_have_no_ride_access(): void
    {
        $d = $this->driver();
        $this->assertTrue($this->svc()->can($d, 'delivery'), 'a driver with no modes has always been a food and grocery driver');
        $this->assertFalse($this->svc()->can($d, 'ride_parcel'));
        Sanctum::actingAs($d);
        $this->getJson('/api/driver/access')->assertOk()->assertJsonPath('data.open', ['delivery'])->assertJsonPath('data.products.ride_parcel.status', 'none');
        $this->getJson('/api/driver/entitlements')->assertOk()->assertJsonPath('data.products.delivery.entitled', true); // older app builds
    }

    public function test_access_follows_the_settings_the_platform_already_has(): void
    {
        $rideOnly = $this->driver();
        DriverServiceMode::create(['driver_id' => $rideOnly->id, 'service_type' => 'parcel', 'is_active' => true]);
        $this->assertTrue($this->svc()->can($rideOnly, 'ride_parcel'), 'parcel mode counts');
        $this->assertFalse($this->svc()->can($rideOnly, 'delivery'), 'a driver set to parcel only is not a food driver');

        $rider = $this->driver(['ride_service_enabled' => true]);
        $this->assertTrue($this->svc()->can($rider, 'ride_parcel'));
        $this->assertTrue($this->svc()->can($rider, 'delivery'));

        $food = $this->driver();
        DriverServiceMode::create(['driver_id' => $food->id, 'service_type' => 'grocery', 'is_active' => true]);
        $this->assertTrue($this->svc()->can($food, 'delivery'));
    }

    public function test_rides_and_going_online_are_closed_to_drivers_without_the_service(): void
    {
        $d = $this->driver();
        Sanctum::actingAs($d);
        $this->getJson('/api/driver/rides')->assertStatus(403)->assertJsonPath('code', 'ACCESS_REQUIRED');
        $this->postJson('/api/driver/toggle-status', ['is_online' => true, 'service_mode' => 'parcel'])->assertStatus(403)->assertJsonPath('code', 'ACCESS_REQUIRED')->assertJsonPath('product', 'ride_parcel');
        $this->assertNotSame(403, $this->postJson('/api/driver/toggle-status', ['is_online' => true, 'service_mode' => 'food'])->getStatusCode(), 'delivery is unchanged');
        $this->postJson('/api/driver/toggle-status', ['is_online' => false])->assertOk();

        $d->forceFill(['ride_service_enabled' => true])->save();
        $this->getJson('/api/driver/rides')->assertOk();
    }

    public function test_a_driver_asks_once_and_the_status_follows_the_decision(): void
    {
        $d = $this->driver();
        Sanctum::actingAs($d);
        $this->postJson('/api/driver/access/request', ['product' => 'bogus'])->assertStatus(422);
        $this->postJson('/api/driver/access/request', ['product' => 'delivery'])->assertStatus(409)->assertJsonPath('code', 'ALREADY_ENABLED');

        $this->postJson('/api/driver/access/request', ['product' => 'ride_parcel', 'message' => 'I drive a cab', 'vehicle_type' => 'Sedan', 'vehicle_number' => 'MH12 AB 1234'])
            ->assertOk()->assertJsonPath('data.products.ride_parcel.status', 'requested');
        $req = DriverServiceRequest::firstOrFail();
        $this->assertSame('I drive a cab', $req->message);
        $this->postJson('/api/driver/access/request', ['product' => 'ride_parcel'])->assertStatus(409)->assertJsonPath('code', 'ALREADY_REQUESTED');
        $this->assertSame(1, DriverServiceRequest::count());

        $admin = $this->admin();
        $this->svc()->reject($req, $admin, 'Please add your licence');
        $this->getJson('/api/driver/access')->assertJsonPath('data.products.ride_parcel.status', 'rejected')->assertJsonPath('data.products.ride_parcel.note', 'Please add your licence');
        // after a decline the driver can ask again
        $this->postJson('/api/driver/access/request', ['product' => 'ride_parcel'])->assertOk();
        $this->assertSame(2, DriverServiceRequest::count());
    }

    public function test_approving_switches_the_service_on_and_a_request_is_decided_once(): void
    {
        $admin = $this->admin();
        $d = $this->driver();
        $type = ParcelVehicleType::create(['name' => 'Bike Box', 'max_weight_kg' => 10, 'base_fare' => 30, 'per_km_fare' => 8, 'is_active' => true]);
        $req = $this->svc()->request($d, 'ride_parcel', ['vehicle_type' => 'Sedan', 'vehicle_number' => 'MH12']);

        $this->svc()->approve($req, $admin, 'Welcome', [$type->id]);
        $d->refresh();
        $this->assertTrue((bool) $d->ride_service_enabled);
        $this->assertTrue($this->svc()->can($d, 'ride_parcel'));
        $this->assertDatabaseHas('driver_service_modes', ['driver_id' => $d->id, 'service_type' => 'parcel', 'is_active' => 1]);
        $this->assertDatabaseHas('driver_parcel_vehicle_types', ['driver_id' => $d->id, 'parcel_vehicle_type_id' => $type->id]);
        $this->assertSame('Sedan', $d->vehicle_type);
        $this->assertSame('approved', $req->refresh()->status);

        $this->expectException(\App\Services\DriverAccessException::class);
        $this->svc()->reject($req, $admin, 'too late');
    }

    public function test_approving_delivery_adds_food_and_grocery_and_keeps_other_modes(): void
    {
        $admin = $this->admin();
        $d = $this->driver();
        DriverServiceMode::create(['driver_id' => $d->id, 'service_type' => 'parcel', 'is_active' => true]);
        $this->assertFalse($this->svc()->can($d, 'delivery'));
        $req = $this->svc()->request($d, 'delivery');
        $this->svc()->approve($req, $admin);
        $this->assertTrue($this->svc()->can($d, 'delivery'));
        $this->assertDatabaseHas('driver_service_modes', ['driver_id' => $d->id, 'service_type' => 'parcel', 'is_active' => 1]);
        $this->assertTrue($this->svc()->can($d, 'ride_parcel'));
    }

    public function test_admin_queue_pages_approve_and_decline(): void
    {
        $admin = $this->admin();
        $a = $this->driver(['name' => 'Asha Driver', 'phone' => '9000011111']);
        $b = $this->driver(['name' => 'Bala Driver']);
        $ra = $this->svc()->request($a, 'ride_parcel', ['message' => 'Cab owner']);
        $rb = $this->svc()->request($b, 'ride_parcel');
        $this->actingAs($admin);

        $this->get('/admin/driver-requests')->assertOk()->assertSee('Asha Driver')->assertSee('Bala Driver');
        $this->get('/admin/driver-requests?q=asha&product=ride_parcel')->assertOk()->assertSee('Asha Driver')->assertDontSee('Bala Driver');
        $this->get('/admin/driver-requests?status=approved')->assertOk()->assertDontSee('Asha Driver');
        $this->get("/admin/driver-requests/{$ra->id}")->assertOk()->assertSee('Cab owner')->assertSee('Approve');

        $this->post("/admin/driver-requests/{$rb->id}/reject", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/driver-requests/{$rb->id}/reject", ['reason' => 'Documents missing'])->assertSessionHas('success');
        $this->assertSame('rejected', $rb->refresh()->status);
        $this->post("/admin/driver-requests/{$rb->id}/approve")->assertSessionHas('error');

        $this->post("/admin/driver-requests/{$ra->id}/approve", ['note' => 'ok'])->assertSessionHas('success');
        $this->assertTrue($this->svc()->can($a->refresh(), 'ride_parcel'));
        $this->get("/admin/driver-requests/{$ra->id}")->assertOk()->assertSee('Approved');

        // the sidebar shows how many are waiting, and nobody else may open the queue
        $this->get('/admin/dashboard')->assertOk();
        $this->actingAs($a)->get('/admin/driver-requests')->assertRedirect();
    }

    private function validAnswers(): array
    {
        return ['vehicle_type' => 'Cab', 'vehicle_number' => 'MH12 AB 1234', 'vehicle_model' => 'Swift Dzire', 'vehicle_year' => 2021, 'licence_number' => 'MH1220210001234',
            'licence_expiry' => now()->addYears(3)->toDateString(), 'experience_years' => 4, 'city' => 'Pune', 'emergency_contact' => '9000012345', 'message' => 'Full time', 'agree' => true];
    }

    public function test_the_app_gets_the_form_for_a_service_with_the_admins_own_choices(): void
    {
        \App\Models\RideVehicleType::create(['name' => 'Cab', 'base_fare' => 50, 'per_km_fare' => 10, 'minimum_fare' => 50, 'is_active' => true]);
        \App\Models\RideVehicleType::create(['name' => 'Hidden Tier', 'base_fare' => 50, 'per_km_fare' => 10, 'minimum_fare' => 50, 'is_active' => false]);
        ParcelVehicleType::create(['name' => 'Mini Van', 'max_weight_kg' => 300, 'base_fare' => 60, 'per_km_fare' => 12, 'is_active' => true]);
        Sanctum::actingAs($this->driver());

        $this->getJson('/api/driver/access/form')->assertStatus(422);
        $ride = collect($this->getJson('/api/driver/access/form?product=ride_parcel')->assertOk()->json('data.fields'));
        $offered = collect($ride->firstWhere('key', 'vehicle_type')['options'])->pluck('value')->all();
        $this->assertContains('Cab', $offered);
        $this->assertNotContains('Hidden Tier', $offered, 'only active ride vehicles are offered');
        $this->assertContains('Mini Van', collect($ride->firstWhere('key', 'parcel_vehicle_type_ids')['options'])->pluck('label')->all());
        $this->assertSame(['photo'], collect($ride->whereIn('key', ['licence_photo', 'rc_photo'])->pluck('type')->unique()->all())->all());
        $this->assertTrue($ride->firstWhere('key', 'agree')['required']);

        $delivery = collect($this->getJson('/api/driver/access/form?product=delivery')->assertOk()->json('data.fields'));
        $this->assertNull($delivery->firstWhere('key', 'rc_photo'), 'delivery asks for less');
        $this->assertNotNull($delivery->firstWhere('key', 'licence_photo'));
    }

    public function test_a_filled_form_is_checked_stored_with_its_photos_and_shown_to_the_admin(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \App\Models\RideVehicleType::create(['name' => 'Cab', 'base_fare' => 50, 'per_km_fare' => 10, 'minimum_fare' => 50, 'is_active' => true]);
        $type = ParcelVehicleType::create(['name' => 'Mini Van', 'max_weight_kg' => 300, 'base_fare' => 60, 'per_km_fare' => 12, 'is_active' => true]);
        $d = $this->driver(['name' => 'Form Driver']);
        Sanctum::actingAs($d);
        $photo = fn (string $n) => \Illuminate\Http\UploadedFile::fake()->image($n . '.jpg', 300, 200);
        $send = fn (array $answers, array $files) => $this->post('/api/driver/access/request', ['product' => 'ride_parcel', 'answers' => json_encode($answers), 'files' => $files], ['Accept' => 'application/json']);

        // missing answers and photos are reported by question
        $r = $send(['vehicle_type' => 'Cab'], [])->assertStatus(422);
        $this->assertArrayHasKey('answers.vehicle_number', $r->json('errors'));
        $this->assertArrayHasKey('files.licence_photo', $r->json('errors'));
        $this->assertArrayHasKey('answers.agree', $r->json('errors'));
        $this->assertSame(0, DriverServiceRequest::count());
        // an option that is not on the list, an expired licence and a file that is not a photo are refused
        $bad = $this->validAnswers();
        $bad['vehicle_type'] = 'Spaceship';
        $bad['licence_expiry'] = now()->subDay()->toDateString();
        $r = $send($bad, ['licence_photo' => \Illuminate\Http\UploadedFile::fake()->create('l.pdf', 10, 'application/pdf'), 'rc_photo' => $photo('rc')])->assertStatus(422);
        $this->assertArrayHasKey('answers.vehicle_type', $r->json('errors'));
        $this->assertArrayHasKey('answers.licence_expiry', $r->json('errors'));
        $this->assertArrayHasKey('files.licence_photo', $r->json('errors'));

        $good = $this->validAnswers() + ['parcel_vehicle_type_ids' => [(string) $type->id]];
        $send($good, ['licence_photo' => $photo('lic'), 'rc_photo' => $photo('rc'), 'vehicle_photo' => $photo('veh')])->assertOk()->assertJsonPath('data.products.ride_parcel.status', 'requested');
        $req = DriverServiceRequest::firstOrFail();
        $this->assertSame('Cab', $req->vehicle_type);
        $this->assertSame('MH12 AB 1234', $req->vehicle_number);
        $this->assertSame('Pune', $req->answers['city']);
        $this->assertSame([(string) $type->id], $req->answers['parcel_vehicle_type_ids']);
        $this->assertEqualsCanonicalizing(['licence_photo', 'rc_photo', 'vehicle_photo'], array_keys($req->documents));
        $this->assertTrue(collect($req->documents)->every(fn ($path) => \Illuminate\Support\Facades\Storage::disk('public')->exists($path)), 'the photos are stored');

        // a second request is refused and leaves no stray files behind
        $files = count(\Illuminate\Support\Facades\Storage::disk('public')->allFiles());
        $send($good, ['licence_photo' => $photo('lic2'), 'rc_photo' => $photo('rc2')])->assertStatus(409)->assertJsonPath('code', 'ALREADY_REQUESTED');
        $this->assertSame($files, count(\Illuminate\Support\Facades\Storage::disk('public')->allFiles()));

        // the admin sees every answer and photo, with the parcel vehicle already ticked, and approving fills in the driver
        $admin = $this->admin();
        $this->actingAs($admin)->get("/admin/driver-requests/{$req->id}")->assertOk()
            ->assertSee('MH1220210001234')->assertSee('Swift Dzire')->assertSee('Mini Van')->assertSee('Pune')->assertSee('Photo of the registration certificate')
            ->assertSee('value="' . $type->id . '" checked', false);
        $this->actingAs($admin)->post("/admin/driver-requests/{$req->id}/approve", ['parcel_vehicle_type_ids' => [$type->id]])->assertSessionHas('success');
        $d->refresh();
        $this->assertSame('MH1220210001234', $d->license_number);
        $this->assertSame('Cab', $d->vehicle_type);
        $this->assertTrue($this->svc()->can($d, 'ride_parcel'));
    }

    public function test_the_delivery_form_needs_less_and_older_app_builds_still_work(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $admin = $this->admin();
        $d = $this->driver();
        DriverServiceMode::create(['driver_id' => $d->id, 'service_type' => 'parcel', 'is_active' => true]);
        Sanctum::actingAs($d);
        $this->post('/api/driver/access/request', ['product' => 'delivery', 'answers' => json_encode(['vehicle_type' => 'Bicycle', 'licence_number' => 'x', 'city' => 'Pune', 'agree' => true]), 'files' => []], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post('/api/driver/access/request', ['product' => 'delivery', 'answers' => json_encode(['vehicle_type' => 'Bicycle', 'licence_number' => 'DL123', 'city' => 'Pune', 'agree' => true]),
            'files' => ['licence_photo' => \Illuminate\Http\UploadedFile::fake()->image('l.png')]], ['Accept' => 'application/json'])->assertOk();

        // the older build sent a message and vehicle at the top level, with no form
        $other = $this->driver();
        DriverServiceMode::create(['driver_id' => $other->id, 'service_type' => 'parcel', 'is_active' => true]);
        Sanctum::actingAs($other);
        $this->postJson('/api/driver/access/request', ['product' => 'delivery', 'message' => 'hi', 'vehicle_type' => 'Bike', 'vehicle_number' => 'MH1'])->assertOk();
        $this->assertSame('Bike', DriverServiceRequest::where('driver_id', $other->id)->value('vehicle_type'));
    }
}
