<?php

namespace Tests\Feature;

use App\Models\DeliveryArea;
use App\Models\DriverVehicleClass;
use App\Models\PartnerApplication;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The public "become a partner" page: it shows the right choices and its submissions reach the admin as normal applications. */
class PartnerWebRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        Service::syncCoreServices();
        DeliveryArea::create(['name' => 'Pune', 'area_type' => 'circle', 'latitude' => 18.52, 'longitude' => 73.85, 'radius_km' => 40, 'is_active' => true]);
    }

    public function test_the_page_offers_the_enabled_store_services_and_the_ride_choice(): void
    {
        $this->get('/partner/register')->assertOk()
            ->assertSee('Become a partner')
            ->assertSee('Food Delivery')
            ->assertSee('Quick Commerce')
            ->assertSee('Cab &amp; Parcel', false);

        Service::where('slug', 'food')->update(['is_active' => false]);
        Service::where('slug', 'parcel')->update(['is_active' => false]);
        $this->get('/partner/register')->assertOk()->assertDontSee('Food Delivery')->assertDontSee('Cab &amp; Parcel', false);
    }

    public function test_a_store_applies_through_the_same_checks_as_the_app(): void
    {
        $base = [
            'partner_type' => 'restaurant', 'service_type' => 'food', 'business_name' => 'Spice Hub', 'business_email' => 'spice@example.com',
            'business_phone' => '98 7654 3210', 'cuisine' => 'Biryani', 'address' => '1 FC Road', 'city' => 'Pune', 'latitude' => 18.52, 'longitude' => 73.85,
            'contact_name' => 'Ravi', 'contact_email' => 'ravi@example.com', 'contact_phone' => '9123456780', 'owner_name' => 'Ravi K', 'opening_time' => '09:00',
            'closing_time' => '22:00', 'terms' => '1',
        ];

        $this->postJson('/partner/register-submit', $base)->assertStatus(422)->assertJsonValidationErrors('fssai_license');

        $res = $this->post('/partner/register-submit', $base + ['fssai_license' => UploadedFile::fake()->image('fssai.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(201)->assertJsonPath('success', true);

        $app = PartnerApplication::where('application_number', $res->json('data.application_number'))->firstOrFail();
        $this->assertSame('pending', $app->status);
        $this->assertSame('food', $app->service_type);
        $this->assertSame('9876543210', $app->business_phone);
        $this->assertSame('Ravi K', $app->onboarding_meta['owner_name']);
        $this->assertNotNull($app->area_id, 'the delivery zone comes from the pinned location');
    }

    public function test_a_driver_chooses_a_service_then_the_vehicle_and_its_documents_without_the_apps_otp(): void
    {
        $class = DriverVehicleClass::where('name', 'Motorbike / Scooter')->firstOrFail();
        $docs = ['documents' => [], 'document_numbers' => [], 'document_expiry' => []];
        foreach ($class->documentTypes() as $d) {
            $docs['documents'][$d->id] = UploadedFile::fake()->image($d->slug . '.jpg');
            if ($d->has_number) {
                $docs['document_numbers'][$d->id] = 'NO-' . $d->id;
            }
            if ($d->needs_expiry) {
                $docs['document_expiry'][$d->id] = now()->addYear()->toDateString();
            }
        }
        $data = [
            'partner_type' => 'driver', 'service_product' => 'delivery', 'vehicle_class_id' => $class->id, 'full_name' => 'Asha Driver',
            'email' => 'asha@example.com', 'phone' => '9876543210', 'city' => 'Pune', 'address' => '12 MG Road', 'latitude' => 18.52, 'longitude' => 73.85,
            'vehicle_number' => 'MH12 AB 1234', 'terms' => '1',
        ];

        $incomplete = $data; unset($incomplete['vehicle_number']);
        $this->post('/partner/register-submit', $incomplete + $docs, ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('vehicle_number');

        $res = $this->post('/partner/register-submit', $data + $docs, ['Accept' => 'application/json'])->assertStatus(201);
        $app = PartnerApplication::where('application_number', $res->json('data.application_number'))->firstOrFail();
        $this->assertSame('driver', $app->partner_type);
        $this->assertSame($class->id, $app->onboarding_meta['service']['class_id']);
        $this->assertSame('delivery', $app->onboarding_meta['service']['product']);

        $this->postJson('/api/partner-applications', $data + ['email' => 'x@example.com', 'phone' => '9000000001'])->assertStatus(422);
    }
}
