<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\PrescriptionRequest;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPharmacyPagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        return $admin;
    }

    private function pharmacy(bool $verified = false): Restaurant
    {
        $owner = User::factory()->create();

        return Restaurant::create([
            'owner_id' => $owner->id,
            'name' => 'Wellness Pharmacy',
            'slug' => 'wellness-pharmacy',
            'address' => 'Main Road',
            'city' => 'Bengaluru',
            'state' => 'KA',
            'pincode' => '560001',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'phone' => '9999999999',
            'email' => 'wellness@example.com',
            'is_open' => true,
            'restaurant_type' => 'delivery_takeaway',
            'service_type' => 'pharmacy',
            'delivery_time' => 25,
            'order_lead_time' => 15,
            'pharmacy_verified_at' => $verified ? now() : null,
        ]);
    }

    public function test_admin_can_approve_and_revoke_a_pharmacy(): void
    {
        $store = $this->pharmacy();

        $this->actingAs($this->admin())->get(route('admin.pharmacy.pharmacies'))
            ->assertOk()->assertSee('Wellness Pharmacy')->assertSee('Awaiting approval');

        $this->post(route('admin.pharmacy.approve', $store), [
            'drug_license_number' => 'KA-123',
            'pharmacist_name' => 'Dr Rao',
        ])->assertRedirect();

        $store->refresh();
        $this->assertNotNull($store->pharmacy_verified_at);
        $this->assertSame('KA-123', $store->drug_license_number);
        $this->assertTrue($store->owner->hasRole('pharmacist'));

        $this->post(route('admin.pharmacy.revoke', $store))->assertRedirect();
        $this->assertNull($store->fresh()->pharmacy_verified_at);
    }

    public function test_approval_requires_licence_and_pharmacist(): void
    {
        $store = $this->pharmacy();

        $this->actingAs($this->admin())->post(route('admin.pharmacy.approve', $store), [])
            ->assertSessionHasErrors(['drug_license_number', 'pharmacist_name']);
        $this->assertNull($store->fresh()->pharmacy_verified_at);
    }

    public function test_admin_can_list_and_open_prescriptions(): void
    {
        $customer = User::factory()->create();
        $rx = PrescriptionRequest::create([
            'reference' => 'RX-TEST-1',
            'customer_id' => $customer->id,
            'patient_name' => 'Asha',
            'delivery_address' => 'Main Road',
            'delivery_lat' => 12.9716,
            'delivery_lng' => 77.5946,
            'routing' => 'broadcast',
            'status' => 'requested',
        ]);

        $this->actingAs($this->admin())->get(route('admin.pharmacy.prescriptions'))
            ->assertOk()->assertSee('RX-TEST-1');
        $this->get(route('admin.pharmacy.prescriptions', ['q' => 'nomatch']))
            ->assertOk()->assertDontSee('RX-TEST-1');
        $this->get(route('admin.pharmacy.prescriptions.show', $rx))
            ->assertOk()->assertSee('Asha');
    }

    public function test_admin_can_save_pharmacy_settings(): void
    {
        $this->actingAs($this->admin())->get(route('admin.pharmacy.settings'))->assertOk()->assertSee('Broadcast radius');

        $payload = [
            'pharmacy_broadcast_radius_km' => 7,
            'pharmacy_widen_radius_km' => 12,
            'pharmacy_sla_minutes' => 8,
            'pharmacy_request_ttl_minutes' => 120,
            'pharmacy_max_quote_validity_minutes' => 60,
            'pharmacy_cod_max_amount' => 5000,
            'pharmacy_max_files' => 4,
            'pharmacy_rx_retention_days' => 180,
            'pharmacy_rx_handover_photo_required' => 1,
        ];
        $this->post(route('admin.pharmacy.settings.update'), $payload)->assertRedirect();

        AppSetting::forgetMemo();
        $this->assertEquals(7, AppSetting::getValue('pharmacy_broadcast_radius_km'));
        $this->assertEquals('1', AppSetting::getValue('pharmacy_rx_handover_photo_required'));
    }

    public function test_non_admins_are_kept_out(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.pharmacy.pharmacies'))->assertRedirect();
    }
}
