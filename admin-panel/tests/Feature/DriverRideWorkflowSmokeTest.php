<?php

namespace Tests\Feature;

use App\Models\DriverServiceRequest;
use App\Models\RideBooking;
use App\Models\RideVehicleType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The whole ride workflow end to end, the way the apps drive it: a driver asks for Ride and Parcel with the full form, an admin
 * approves, the driver goes online (no gig needed), a customer books, the nearest driver gets the ride, and the trip runs to
 * the end with the rider's PIN. Also the ways it must refuse.
 */
class DriverRideWorkflowSmokeTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\GivesDriversVehicles;

    private function driver(string $name): User
    {
        Role::findOrCreate('delivery_partner', 'web');
        $u = User::factory()->create(['name' => $name, 'is_active' => true]);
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

    private function formAnswers(): array
    {
        return ['vehicle_type' => 'Cab', 'vehicle_number' => 'MH12 AB 1234', 'licence_number' => 'MH1220210001234', 'licence_expiry' => now()->addYears(2)->toDateString(), 'city' => 'Pune', 'agree' => true];
    }

    private function photo(string $name): UploadedFile
    {
        return UploadedFile::fake()->image($name . '.jpg', 300, 200);
    }

    private function book(User $customer, RideVehicleType $type, array $over = [])
    {
        Sanctum::actingAs($customer);

        return $this->postJson('/api/rides', $over + [
            'vehicle_type_id' => $type->id, 'pickup_address' => '12 MG Road, Camp', 'pickup_lat' => 18.5204, 'pickup_lng' => 73.8567,
            'drop_address' => 'Pune Airport', 'drop_lat' => 18.5793, 'drop_lng' => 73.9089, 'payment_method' => 'cash',
        ]);
    }

    public function test_a_ride_from_request_to_payment(): void
    {
        Storage::fake('public');
        $type = RideVehicleType::where('is_active', true)->where('name', 'like', 'Cab%')->first()
            ?? RideVehicleType::create(['name' => 'Cab', 'base_fare' => 50, 'per_km_fare' => 14, 'minimum_fare' => 60, 'is_active' => true]);
        $this->assertNotNull($type);
        $admin = $this->admin();
        $asha = $this->driver('Asha Driver');
        $customer = User::factory()->create(['name' => 'Rita Rider']);

        // 1. before approval the driver is shut out of rides and cannot go online for them
        Sanctum::actingAs($asha);
        $this->getJson('/api/driver/rides')->assertStatus(403)->assertJsonPath('code', 'ACCESS_REQUIRED');
        $this->postJson('/api/driver/toggle-status', ['is_online' => true, 'service_mode' => 'ride'])->assertStatus(403)->assertJsonPath('code', 'ACCESS_REQUIRED');

        // 2. she asks, using the form the server gave her, with her documents
        $fields = $this->getJson('/api/driver/access/form?product=ride_parcel')->assertOk()->json('data.fields');
        $this->assertContains('licence_photo', array_column($fields, 'key'));
        $answers = $this->formAnswers();
        $answers['vehicle_type'] = collect($fields)->firstWhere('key', 'vehicle_type')['options'][0]['value'];
        $this->post('/api/driver/access/request', ['product' => 'ride_parcel', 'answers' => json_encode($answers), 'files' => ['licence_photo' => $this->photo('lic'), 'rc_photo' => $this->photo('rc')]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.products.ride_parcel.status', 'requested');
        $req = DriverServiceRequest::firstOrFail();

        // 3. an admin reviews it (sees the answers and photos) and approves
        $this->actingAs($admin)->get('/admin/driver-requests')->assertOk()->assertSee('Asha Driver');
        $this->actingAs($admin)->get("/admin/driver-requests/{$req->id}")->assertOk()->assertSee('MH1220210001234')->assertSee('Photo of the registration certificate');
        $this->actingAs($admin)->post("/admin/driver-requests/{$req->id}/approve", ['note' => 'Documents checked'])->assertSessionHas('success');
        $asha = $asha->fresh(); // a real request loads the driver again
        Sanctum::actingAs($asha);
        $this->getJson('/api/driver/access')->assertJsonPath('data.products.ride_parcel.status', 'enabled')->assertJsonPath('data.open', fn ($o) => in_array('ride_parcel', $o));

        // 4. she goes online for rides without booking a gig, and the phone reports where she is
        $this->postJson('/api/driver/toggle-status', ['is_online' => true, 'service_mode' => 'ride'])->assertOk()->assertJsonPath('data.is_online', true);
        $this->postJson('/api/driver/location', ['lat' => 18.5210, 'lng' => 73.8570])->assertOk();
        $this->assertTrue(Cache::get("driver_status_{$asha->id}")['is_online']);
        // a delivery online request still needs a gig, as before
        $this->postJson('/api/driver/toggle-status', ['is_online' => true, 'service_mode' => 'food'])->assertStatus(422);

        // 5. a customer books, and the nearest online ride driver gets it
        $res = $this->book($customer, $type)->assertStatus(201);
        $rideId = $res->json('id');
        $pin = $res->json('start_pin');
        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $pin);
        $ride = RideBooking::findOrFail($rideId);
        $this->assertSame($asha->id, (int) $ride->driver_id, 'assigned to the driver who is online, enabled and nearest');
        $this->assertSame('accepted', $ride->status);

        // 6. the driver sees it as hers; the rider's PIN is not shown to the driver
        Sanctum::actingAs($asha);
        $mine = collect($this->getJson('/api/driver/rides')->assertOk()->json('data'))->firstWhere('id', $rideId);
        $this->assertSame('accepted', $mine['status']);
        $this->assertSame($asha->id, $mine['driver']['id']);
        $this->assertNull($mine['start_pin'], 'the driver has to ask the rider for the PIN');
        $this->assertSame('12 MG Road, Camp', $mine['pickup_address']);

        // 7. arrive, a wrong PIN is refused, the right one starts the trip, then complete
        $this->postJson("/api/driver/rides/{$rideId}/status", ['status' => 'pick_up'])->assertOk()->assertJsonPath('data.status', 'pick_up');
        $this->postJson("/api/driver/rides/{$rideId}/status", ['status' => 'ongoing', 'pin' => '0000'])->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame('pick_up', $ride->refresh()->status, 'a wrong PIN changes nothing');
        $this->postJson("/api/driver/rides/{$rideId}/status", ['status' => 'ongoing', 'pin' => (string) $pin])->assertOk()->assertJsonPath('data.status', 'ongoing');
        $this->postJson("/api/driver/rides/{$rideId}/status", ['status' => 'completed'])->assertOk()->assertJsonPath('data.status', 'completed');
        $ride->refresh();
        $this->assertSame('completed', $ride->status);
        $this->assertSame('paid', $ride->payment_status, 'a cash ride is marked paid when completed');
        $this->assertNotNull($ride->completed_at);

        // 8. the customer sees the finished ride; the admin sees it with the driver on it
        Sanctum::actingAs($customer);
        $this->getJson("/api/rides/{$rideId}")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->actingAs($admin)->get("/admin/ride-panel/rides/{$rideId}")->assertOk()->assertSee('Asha Driver')->assertSee('Rita Rider')->assertSee('12 MG Road, Camp');
        $this->actingAs($admin)->get('/admin/ride-panel/rides?status=completed')->assertOk()->assertSee($ride->ride_number);
    }

    public function test_a_waiting_ride_is_picked_up_by_one_driver_only_and_other_drivers_are_kept_out(): void
    {
        $type = RideVehicleType::where('is_active', true)->first()
            ?? RideVehicleType::create(['name' => 'Cab', 'base_fare' => 50, 'per_km_fare' => 14, 'minimum_fare' => 60, 'is_active' => true]);
        $customer = User::factory()->create();
        $one = $this->driver('Driver One');
        $two = $this->driver('Driver Two');
        $outsider = $this->driver('Delivery Only');
        $one->forceFill(['ride_service_enabled' => true])->save();
        $two->forceFill(['ride_service_enabled' => true])->save();

        // nobody is online: the ride waits in the list
        $res = $this->book($customer, $type)->assertStatus(201);
        $rideId = $res->json('id');
        $this->assertNull(RideBooking::find($rideId)->driver_id);

        Sanctum::actingAs($outsider);
        $this->getJson('/api/driver/rides')->assertStatus(403);
        $this->postJson("/api/driver/rides/{$rideId}/accept")->assertStatus(403);

        Sanctum::actingAs($one);
        $open = collect($this->getJson('/api/driver/rides')->assertOk()->json('data'))->firstWhere('id', $rideId);
        $this->assertNotNull($open);
        $this->assertNull($open['driver']);
        $this->postJson("/api/driver/rides/{$rideId}/accept")->assertOk()->assertJsonPath('data.status', 'accepted');

        // the second driver is told it is gone and cannot move someone else's ride
        Sanctum::actingAs($two);
        $this->postJson("/api/driver/rides/{$rideId}/accept")->assertStatus(422);
        $this->postJson("/api/driver/rides/{$rideId}/status", ['status' => 'completed'])->assertStatus(403);
        $this->assertSame($one->id, (int) RideBooking::find($rideId)->driver_id);

        // the driver can cancel before starting, and it is recorded
        Sanctum::actingAs($one);
        $this->postJson("/api/driver/rides/{$rideId}/status", ['status' => 'cancelled'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertNotNull(RideBooking::find($rideId)->cancelled_at);
    }

    public function test_a_driver_who_is_offline_or_far_away_is_not_given_the_ride(): void
    {
        $type = RideVehicleType::where('is_active', true)->first()
            ?? RideVehicleType::create(['name' => 'Cab', 'base_fare' => 50, 'per_km_fare' => 14, 'minimum_fare' => 60, 'is_active' => true]);
        $customer = User::factory()->create();
        $d = $this->driver('Far Driver');
        $d->forceFill(['ride_service_enabled' => true])->save();
        Sanctum::actingAs($d);
        $this->postJson('/api/driver/toggle-status', ['is_online' => true, 'service_mode' => 'ride'])->assertOk();
        $this->postJson('/api/driver/location', ['lat' => 28.6139, 'lng' => 77.2090])->assertOk(); // Delhi, the ride is in Pune

        $rideId = $this->book($customer, $type)->assertStatus(201)->json('id');
        $this->assertNull(RideBooking::find($rideId)->driver_id, 'too far away to be picked automatically');

        Sanctum::actingAs($d);
        $this->postJson('/api/driver/toggle-status', ['is_online' => false])->assertOk();
        $rideId2 = $this->book($customer, $type)->assertStatus(201)->json('id');
        $this->assertNull(RideBooking::find($rideId2)->driver_id, 'an offline driver gets nothing');
    }
}
