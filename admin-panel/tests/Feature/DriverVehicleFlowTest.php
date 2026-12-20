<?php

namespace Tests\Feature;

use App\Models\DriverServiceMode;
use App\Models\DriverVehicle;
use App\Models\DriverVehicleClass;
use App\Models\DriverVehicleDocument;
use App\Models\User;
use App\Services\DriverVehicles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Step 3: one vehicle per driver, registered with documents, reviewed by admin, and today's drivers carried over. */
class DriverVehicleFlowTest extends TestCase
{
    use RefreshDatabase;

    private const P = '/admin/ride-panel';

    private function driver(array $over = []): User
    {
        Role::findOrCreate('delivery_partner', 'web');
        $u = User::factory()->create(['is_active' => true] + $over);
        $u->assignRole('delivery_partner');

        return $u;
    }

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    private function docsFor(DriverVehicleClass $c, string $expiry = null): array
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

    public function test_existing_drivers_are_carried_over_approved_and_conflicts_are_flagged_not_removed(): void
    {
        $bike = $this->driver(['vehicle_type' => 'Bike', 'vehicle_number' => 'MH12 AA 1111']);                       // a delivery driver on a bike: fine
        $cab = $this->driver(['vehicle_type' => 'Cab', 'vehicle_number' => 'MH12 BB 2222']);                         // a cab that also delivers: conflict
        $none = $this->driver();                                                                                       // nothing recorded: becomes a bike delivery driver
        DriverServiceMode::create(['driver_id' => $cab->id, 'service_type' => 'food', 'is_active' => true]);

        $result = (new DriverVehicles())->carryOver();
        $this->assertSame(3, $result['created']);
        $this->assertSame(1, $result['flagged']);

        $v = fn (User $u) => DriverVehicle::where('driver_id', $u->id)->firstOrFail();
        $this->assertSame('motorbike-scooter', $v($bike)->vehicleClass->slug);
        $this->assertSame('approved', $v($bike)->status);
        $this->assertTrue($v($bike)->is_legacy);
        $this->assertFalse($v($bike)->needs_review);
        $this->assertSame('cab', $v($cab)->vehicleClass->slug);
        $this->assertSame('approved', $v($cab)->status, 'nobody is switched off');
        $this->assertTrue($v($cab)->needs_review);
        $this->assertStringContainsString('cannot deliver', $v($cab)->review_note);
        $this->assertSame('motorbike-scooter', $v($none)->vehicleClass->slug);

        $this->assertSame(0, (new DriverVehicles())->carryOver()['created'], 'running it again changes nothing');
    }

    public function test_a_driver_registers_a_vehicle_and_is_told_what_is_missing(): void
    {
        Storage::fake('public');
        $driver = $this->driver();
        Sanctum::actingAs($driver);
        $cab = DriverVehicleClass::where('slug', 'cab')->firstOrFail();

        $shown = $this->getJson('/api/driver/vehicle')->assertOk();
        $this->assertNull($shown->json('data.current'));
        $cabInfo = collect($shown->json('data.classes'))->firstWhere('id', $cab->id);
        $this->assertFalse($cabInfo['allows']['delivery'], 'the app can say a Cab cannot deliver');
        $this->assertNotEmpty($cabInfo['documents']);

        // nothing sent: every missing piece is named
        $this->postJson('/api/driver/vehicle', ['class_id' => $cab->id, 'vehicle_number' => 'MH12 CC 3333'])->assertStatus(422);
        // an expired licence is refused
        $this->post('/api/driver/vehicle', ['class_id' => $cab->id, 'vehicle_number' => 'MH12 CC 3333'] + $this->docsFor($cab, now()->subDay()->toDateString()), ['Accept' => 'application/json'])->assertStatus(422);

        $this->post('/api/driver/vehicle', ['class_id' => $cab->id, 'vehicle_number' => 'mh12 cc 3333', 'make' => 'Maruti', 'model' => 'Dzire', 'year' => 2020] + $this->docsFor($cab), ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.vehicle_number', 'MH12 CC 3333');
        $v = DriverVehicle::where('driver_id', $driver->id)->firstOrFail();
        $this->assertSame($cab->documentTypes()->count(), $v->documents()->count());
        $this->assertTrue($v->documents->every(fn ($d) => Storage::disk('public')->exists($d->file)));
        $this->assertSame('pending', $this->getJson('/api/driver/vehicle')->json('data.submission.status'));
    }

    public function test_admin_reviews_each_document_and_only_then_approves_the_vehicle(): void
    {
        Storage::fake('public');
        $driver = $this->driver();
        Sanctum::actingAs($driver);
        $bikeClass = DriverVehicleClass::where('slug', 'motorbike-scooter')->firstOrFail();
        $this->post('/api/driver/vehicle', ['class_id' => $bikeClass->id, 'vehicle_number' => 'MH12 DD 4444'] + $this->docsFor($bikeClass), ['Accept' => 'application/json'])->assertOk();
        $v = DriverVehicle::where('driver_id', $driver->id)->firstOrFail();
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->get(self::P . '/driver-vehicles')->assertOk()->assertSee($driver->name);
        $this->get(self::P . "/driver-vehicles/{$v->id}")->assertOk()->assertSee('What this vehicle allows');

        // approving before the documents are approved is refused, with the names of what is missing
        $this->post(self::P . "/driver-vehicles/{$v->id}/approve")->assertSessionHas('error');
        $this->assertSame('pending', $v->fresh()->status);

        $docs = $v->documents()->get();
        $first = $docs->first();
        $this->post(self::P . "/driver-vehicle-documents/{$first->id}/reject", [])->assertSessionHasErrors('reason');
        $this->post(self::P . "/driver-vehicle-documents/{$first->id}/reject", ['reason' => 'Photo is blurred'])->assertRedirect();
        $this->assertSame('rejected', $first->fresh()->status);

        // the driver sees the reason and sends the document again, which goes back to waiting
        Sanctum::actingAs($driver);
        $this->assertSame('Photo is blurred', collect($this->getJson('/api/driver/vehicle')->json('data.submission.documents'))->firstWhere('id', $first->driver_document_type_id)['reason']);
        $send = ['document' => UploadedFile::fake()->image('again.jpg'), 'number' => 'NEW-1', 'expiry' => now()->addYear()->toDateString()];
        $this->post("/api/driver/vehicle/documents/{$first->driver_document_type_id}", $send, ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('pending', $first->fresh()->status);

        $this->actingAs($admin);
        foreach ($v->documents()->get() as $d) {
            $this->post(self::P . "/driver-vehicle-documents/{$d->id}/approve")->assertRedirect();
        }
        $this->post(self::P . "/driver-vehicles/{$v->id}/approve")->assertSessionHas('success');
        $this->assertSame('approved', $v->fresh()->status);
        $this->assertSame('Motorbike / Scooter', $driver->fresh()->vehicle_type);

        // the driver now has a working vehicle that allows delivery
        Sanctum::actingAs($driver);
        $this->assertTrue($this->getJson('/api/driver/vehicle')->json('data.current.allows.delivery'));
    }

    public function test_a_replacement_works_beside_the_old_vehicle_until_approved_then_replaces_it(): void
    {
        Storage::fake('public');
        $driver = $this->driver(['vehicle_type' => 'Bike']);
        (new DriverVehicles())->carryOver();
        $old = DriverVehicle::where('driver_id', $driver->id)->firstOrFail();
        Sanctum::actingAs($driver);
        $cab = DriverVehicleClass::where('slug', 'cab')->firstOrFail();
        $this->post('/api/driver/vehicle', ['class_id' => $cab->id, 'vehicle_number' => 'MH12 EE 5555'] + $this->docsFor($cab), ['Accept' => 'application/json'])->assertOk();
        $new = DriverVehicle::where('driver_id', $driver->id)->where('status', 'pending')->firstOrFail();

        $this->assertSame('approved', $old->fresh()->status, 'the old vehicle keeps working');
        $this->assertSame($old->id, app(DriverVehicles::class)->current($driver)->id);

        $admin = $this->admin();
        foreach ($new->documents as $d) {
            app(DriverVehicles::class)->approveDocument($d, $admin);
        }
        $this->actingAs($admin)->post(self::P . "/driver-vehicles/{$new->id}/approve")->assertSessionHas('success');
        $this->assertSame('replaced', $old->fresh()->status);
        $this->assertSame($new->id, app(DriverVehicles::class)->current($driver)->id);
    }

    public function test_suspend_reinstate_and_the_expired_document_guard(): void
    {
        $driver = $this->driver(['vehicle_type' => 'Bike']);
        (new DriverVehicles())->carryOver();
        $v = DriverVehicle::where('driver_id', $driver->id)->firstOrFail();
        $type = $v->vehicleClass->documentTypes()->firstWhere('needs_expiry', true);
        DriverVehicleDocument::updateOrCreate(['driver_vehicle_id' => $v->id, 'driver_document_type_id' => $type->id], ['file' => 'x.jpg', 'status' => 'approved', 'expiry_date' => now()->subDay()]);
        $this->actingAs($this->admin());

        $this->post(self::P . "/driver-vehicles/{$v->id}/suspend", [])->assertSessionHasErrors('reason');
        $this->post(self::P . "/driver-vehicles/{$v->id}/suspend", ['reason' => 'Insurance expired'])->assertSessionHas('success');
        $this->assertSame('suspended', $v->fresh()->status);
        $this->assertSame($v->id, app(DriverVehicles::class)->current($driver)->id, 'a suspended vehicle is still the current one');

        $this->post(self::P . "/driver-vehicles/{$v->id}/reinstate")->assertSessionHas('error');   // a document is still expired
        DriverVehicleDocument::where('driver_vehicle_id', $v->id)->update(['expiry_date' => now()->addMonths(6)]);
        $this->post(self::P . "/driver-vehicles/{$v->id}/reinstate")->assertSessionHas('success');
        $this->assertSame('approved', $v->fresh()->status);
    }
}
