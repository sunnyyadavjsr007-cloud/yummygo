<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\PrescriptionQuote;
use App\Models\PrescriptionRequest;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrescriptionFlowTest extends TestCase
{
    use RefreshDatabase;

    private const LAT = 12.9716;
    private const LNG = 77.5946;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Role::findOrCreate('pharmacist', 'web');
    }

    private function pharmacy(string $slug, bool $verified = true, float $lat = self::LAT): array
    {
        $owner = User::factory()->create();
        $owner->assignRole('pharmacist');

        $restaurant = Restaurant::create([
            'owner_id' => $owner->id,
            'name' => "Pharmacy {$slug}",
            'slug' => $slug,
            'address' => 'Main Road',
            'city' => 'Bengaluru',
            'state' => 'KA',
            'pincode' => '560001',
            'latitude' => $lat,
            'longitude' => self::LNG,
            'phone' => '9999999999',
            'email' => "{$slug}@example.com",
            'is_open' => true,
            'restaurant_type' => 'delivery_takeaway',
            'service_type' => 'pharmacy',
            'delivery_time' => 25,
            'order_lead_time' => 15,
            'pharmacy_verified_at' => $verified ? now() : null,
        ]);

        return [$owner, $restaurant];
    }

    private function upload(User $customer, array $extra = [])
    {
        Sanctum::actingAs($customer);

        return $this->postJson('/api/prescriptions', array_merge([
            'patient_name' => 'Asha',
            'delivery_address' => '12 MG Road',
            'delivery_lat' => self::LAT,
            'delivery_lng' => self::LNG,
            'allow_substitutes' => true,
            'files' => [UploadedFile::fake()->image('rx.jpg')],
        ], $extra));
    }

    private function target(PrescriptionRequest $rx, Restaurant $restaurant)
    {
        return $rx->targets()->where('restaurant_id', $restaurant->id)->firstOrFail();
    }

    public function test_broadcast_quote_partial_accept_creates_cod_order(): void
    {
        [$ownerA, $pharmA] = $this->pharmacy('a');
        [$ownerB] = $this->pharmacy('b');
        [, $far] = $this->pharmacy('far', true, self::LAT + 1.0); // ~110 km away
        $customer = User::factory()->create();

        $response = $this->upload($customer)->assertCreated();
        $rx = PrescriptionRequest::findOrFail($response->json('data.id'));

        $this->assertSame(2, $rx->targets()->count(), 'broadcast reaches only in-radius verified pharmacies');
        $this->assertNull($rx->targets()->where('restaurant_id', $far->id)->first());
        $this->assertStringContainsString('signature=', (string) $response->json('data.files.0.url'));

        // Pharmacist A opens it, verifies the Rx and quotes 3 lines (1 unavailable, 1 substitute).
        Sanctum::actingAs($ownerA);
        $targetId = $this->target($rx, $pharmA)->id;
        $this->getJson("/api/pharmacy/prescriptions/{$targetId}")->assertOk()->assertJsonPath('data.status', 'viewed');
        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/verify", ['approved' => true])->assertOk();

        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/quote", [
            'items' => [
                ['name' => 'Amoxicillin 500', 'quantity' => 2, 'unit_price' => 50, 'is_rx_required' => true],
                ['name' => 'Cetirizine', 'quantity' => 1, 'is_available' => false, 'unit_price' => 0],
                ['name' => 'Crocin 650', 'quantity' => 1, 'unit_price' => 30, 'is_substitute' => true, 'substitute_for' => 'Dolo 650'],
            ],
            'delivery_fee' => 20,
            'discount' => 13,
            'eta_minutes' => 40,
        ])->assertCreated()->assertJsonPath('data.total', 137);

        // Customer sees the quote and drops the substitute line.
        Sanctum::actingAs($customer);
        $quote = PrescriptionQuote::firstOrFail();
        $detail = $this->getJson("/api/prescriptions/{$rx->id}")->assertOk();
        $detail->assertJsonPath('data.status', 'quoted')->assertJsonPath('data.quotes.0.available_count', 2);

        $substituteId = $quote->items()->where('is_substitute', true)->value('id');
        $accept = $this->postJson("/api/prescriptions/{$rx->id}/quotes/{$quote->id}/accept", [
            'payment_method' => 'cod',
            'items' => [['id' => $substituteId, 'keep' => false]],
        ])->assertOk();

        // 2 x 50 = 100 subtotal; discount pro-rated 13 * (100/130) = 10; + 20 delivery.
        $accept->assertJsonPath('data.total', 110)->assertJsonPath('data.requires_payment', false);

        $order = \App\Models\Order::findOrFail($accept->json('data.order_id'));
        $this->assertSame('pharmacy', $order->service_type);
        $this->assertSame($pharmA->id, (int) $order->restaurant_id);
        $this->assertSame('confirmed', $order->status);
        $this->assertCount(1, $order->items);

        $rx->refresh();
        $this->assertSame('accepted', $rx->status);
        $this->assertSame($order->id, (int) $rx->order_id);
        // The competing pharmacy's request is closed out.
        $this->assertSame('declined', $rx->targets()->where('restaurant_id', '!=', $pharmA->id)->first()->status);

        // Accepting twice is refused.
        $this->postJson("/api/prescriptions/{$rx->id}/quotes/{$quote->id}/accept", ['payment_method' => 'cod'])
            ->assertStatus(422);
    }

    public function test_rx_only_lines_cannot_be_quoted_before_verification(): void
    {
        [$owner, $pharm] = $this->pharmacy('a');
        $rx = PrescriptionRequest::findOrFail($this->upload(User::factory()->create())->json('data.id'));
        $targetId = $this->target($rx, $pharm)->id;

        Sanctum::actingAs($owner);
        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/quote", [
            'items' => [['name' => 'Alprazolam', 'quantity' => 1, 'unit_price' => 20, 'is_rx_required' => true]],
        ])->assertStatus(422);

        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/verify", ['approved' => false, 'reason' => 'Unreadable'])->assertOk();
        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/quote", [
            'items' => [['name' => 'Alprazolam', 'quantity' => 1, 'unit_price' => 20, 'is_rx_required' => true]],
        ])->assertStatus(422);

        // OTC-only quote is still fine without verification.
        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/quote", [
            'items' => [['name' => 'ORS sachet', 'quantity' => 1, 'unit_price' => 10]],
        ])->assertCreated();
    }

    public function test_catalog_rx_flag_overrides_client_flag(): void
    {
        [$owner, $pharm] = $this->pharmacy('a');
        $item = MenuItem::create([
            'restaurant_id' => $pharm->id, 'name' => 'Tramadol', 'description' => 'x', 'price' => 40,
            'is_veg' => true, 'food_type' => 'veg', 'is_available' => true, 'is_rx_required' => true,
        ]);
        $rx = PrescriptionRequest::findOrFail($this->upload(User::factory()->create())->json('data.id'));
        $targetId = $this->target($rx, $pharm)->id;

        Sanctum::actingAs($owner);
        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/quote", [
            'items' => [['name' => 'Tramadol', 'menu_item_id' => $item->id, 'quantity' => 1, 'unit_price' => 40, 'is_rx_required' => false]],
        ])->assertStatus(422);
    }

    public function test_no_verified_pharmacy_in_range_is_rejected(): void
    {
        $this->pharmacy('unverified', false);

        $this->upload(User::factory()->create())
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_upload_requires_prescription_or_typed_medicines(): void
    {
        $this->pharmacy('a');

        $this->upload(User::factory()->create(), ['files' => []])->assertStatus(422);
        $this->upload(User::factory()->create(), ['files' => [], 'typed_medicines' => ['Paracetamol']])->assertCreated();
    }

    public function test_single_pharmacy_routing_targets_only_that_pharmacy(): void
    {
        [, $a] = $this->pharmacy('a');
        $this->pharmacy('b');

        $rx = PrescriptionRequest::findOrFail(
            $this->upload(User::factory()->create(), ['restaurant_id' => $a->id])->json('data.id')
        );

        $this->assertSame('single', $rx->routing);
        $this->assertSame([$a->id], $rx->targets()->pluck('restaurant_id')->all());
    }

    public function test_other_customers_and_non_pharmacists_are_blocked(): void
    {
        [$owner, $pharm] = $this->pharmacy('a');
        $customer = User::factory()->create();
        $rx = PrescriptionRequest::findOrFail($this->upload($customer)->json('data.id'));
        $targetId = $this->target($rx, $pharm)->id;

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/prescriptions/{$rx->id}")->assertNotFound();
        $this->getJson("/api/pharmacy/prescriptions/{$targetId}")->assertForbidden();

        // A different pharmacist cannot open this pharmacy's target.
        [$otherOwner] = $this->pharmacy('c');
        Sanctum::actingAs($otherOwner);
        $this->getJson("/api/pharmacy/prescriptions/{$targetId}")->assertNotFound();
    }

    public function test_expired_quote_cannot_be_accepted_and_cod_cap_is_enforced(): void
    {
        [$owner, $pharm] = $this->pharmacy('a');
        $customer = User::factory()->create();
        $rx = PrescriptionRequest::findOrFail($this->upload($customer)->json('data.id'));
        $targetId = $this->target($rx, $pharm)->id;

        Sanctum::actingAs($owner);
        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/quote", [
            'items' => [['name' => 'ORS sachet', 'quantity' => 1, 'unit_price' => 500]],
        ])->assertCreated();
        $quote = PrescriptionQuote::firstOrFail();

        \App\Models\AppSetting::setValue('pharmacy_cod_max_amount', 100);
        Sanctum::actingAs($customer);
        $this->postJson("/api/prescriptions/{$rx->id}/quotes/{$quote->id}/accept", ['payment_method' => 'cod'])
            ->assertStatus(422);

        $quote->update(['valid_until' => now()->subMinute()]);
        $this->postJson("/api/prescriptions/{$rx->id}/quotes/{$quote->id}/accept", ['payment_method' => 'razorpay'])
            ->assertStatus(422);

        app(\App\Services\PrescriptionService::class)->expireStale();
        $this->assertSame('expired', $quote->fresh()->status);
    }

    public function test_pharmacy_approve_command_enables_and_revokes_a_store(): void
    {
        [$owner, $store] = $this->pharmacy('a', false);
        $owner->removeRole('pharmacist');
        $store->update(['service_type' => 'grocery']);

        $this->artisan('pharmacy:approve', ['restaurant' => $store->id])->assertFailed();

        $this->artisan('pharmacy:approve', ['restaurant' => $store->id, '--license' => 'KA-123', '--pharmacist' => 'Dr Rao'])
            ->assertSuccessful();
        $store->refresh();
        $this->assertSame('pharmacy', $store->service_type);
        $this->assertNotNull($store->pharmacy_verified_at);
        $this->assertTrue($owner->fresh()->hasRole('pharmacist'));

        $this->artisan('pharmacy:approve', ['restaurant' => $store->id, '--revoke' => true])->assertSuccessful();
        $this->assertNull($store->fresh()->pharmacy_verified_at);
    }

    public function test_unquoted_broadcast_is_widened_once_after_the_sla(): void
    {
        [, $near] = $this->pharmacy('near');
        [, $mid] = $this->pharmacy('mid', true, self::LAT + 0.07); // ~7.8 km: outside 5 km, inside 10 km
        $customer = User::factory()->create();

        $rx = PrescriptionRequest::findOrFail($this->upload($customer)->json('data.id'));
        $this->assertSame([$near->id], $rx->targets()->pluck('restaurant_id')->all());

        $service = app(\App\Services\PrescriptionService::class);

        // Not due yet.
        $this->assertSame(0, $service->escalateUnquoted());

        $rx->forceFill(['created_at' => now()->subMinutes(11)])->save();
        $this->assertSame(1, $service->escalateUnquoted());
        $this->assertEqualsCanonicalizing([$near->id, $mid->id], $rx->targets()->pluck('restaurant_id')->all());
        $this->assertNotNull($rx->fresh()->escalated_at);
        $this->assertTrue($rx->events()->where('event', 'escalated')->exists());

        // Only ever escalates once.
        $this->assertSame(0, $service->escalateUnquoted());
    }

    public function test_quoted_or_single_requests_are_not_widened(): void
    {
        [, $a] = $this->pharmacy('a');
        $this->pharmacy('mid', true, self::LAT + 0.07);
        $customer = User::factory()->create();

        $single = PrescriptionRequest::findOrFail($this->upload($customer, ['restaurant_id' => $a->id])->json('data.id'));
        $single->forceFill(['created_at' => now()->subHour()])->save();

        $quoted = PrescriptionRequest::findOrFail($this->upload($customer)->json('data.id'));
        $quoted->forceFill(['created_at' => now()->subHour(), 'status' => 'quoted'])->save();

        $this->assertSame(0, app(\App\Services\PrescriptionService::class)->escalateUnquoted());
    }

    public function test_chat_is_private_per_pharmacy(): void
    {
        [$ownerA, $a] = $this->pharmacy('a');
        [$ownerB, $b] = $this->pharmacy('b');
        $customer = User::factory()->create();
        $rx = PrescriptionRequest::findOrFail($this->upload($customer)->json('data.id'));
        $targetA = $this->target($rx, $a)->id;
        $targetB = $this->target($rx, $b)->id;

        Sanctum::actingAs($customer);
        $this->postJson("/api/prescriptions/{$rx->id}/messages", ['pharmacy_id' => $a->id, 'body' => 'Is the dose 5mg?'])
            ->assertCreated()->assertJsonPath('data.mine', true);

        // Pharmacist A sees it and replies; pharmacist B sees nothing.
        Sanctum::actingAs($ownerA);
        $this->getJson("/api/pharmacy/prescriptions/{$targetA}/messages")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.mine', false);
        $this->postJson("/api/pharmacy/prescriptions/{$targetA}/messages", ['body' => 'Yes, 5mg.'])->assertCreated();

        Sanctum::actingAs($ownerB);
        $this->getJson("/api/pharmacy/prescriptions/{$targetB}/messages")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/pharmacy/prescriptions/{$targetA}/messages")->assertNotFound();

        // Customer reads both sides of the A thread, and cannot open a thread with a non-target.
        Sanctum::actingAs($customer);
        $this->getJson("/api/prescriptions/{$rx->id}/messages?pharmacy_id={$a->id}")->assertOk()->assertJsonCount(2, 'data');
        [, $outsider] = $this->pharmacy('outsider', true, self::LAT + 1.0);
        $this->getJson("/api/prescriptions/{$rx->id}/messages?pharmacy_id={$outsider->id}")->assertNotFound();

        // Another customer cannot use this request at all.
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/prescriptions/{$rx->id}/messages", ['pharmacy_id' => $a->id, 'body' => 'hi'])->assertNotFound();

        // Messages stop once the request is closed.
        $rx->update(['status' => 'cancelled']);
        Sanctum::actingAs($customer);
        $this->postJson("/api/prescriptions/{$rx->id}/messages", ['pharmacy_id' => $a->id, 'body' => 'late'])->assertStatus(422);
    }

    public function test_customer_detail_lists_only_pharmacies_that_looked_at_the_request(): void
    {
        [$ownerA, $a] = $this->pharmacy('a');
        $this->pharmacy('b');
        $customer = User::factory()->create();
        $rx = PrescriptionRequest::findOrFail($this->upload($customer)->json('data.id'));

        Sanctum::actingAs($customer);
        $this->getJson("/api/prescriptions/{$rx->id}")->assertJsonCount(0, 'data.chat_pharmacies');

        Sanctum::actingAs($ownerA);
        $this->getJson('/api/pharmacy/prescriptions/' . $this->target($rx, $a)->id)->assertOk();

        Sanctum::actingAs($customer);
        $this->getJson("/api/prescriptions/{$rx->id}")
            ->assertJsonCount(1, 'data.chat_pharmacies')
            ->assertJsonPath('data.chat_pharmacies.0.id', $a->id);
    }

    public function test_pharmacist_catalog_search_is_scoped_to_their_own_store(): void
    {
        [$ownerA, $a] = $this->pharmacy('a');
        [, $b] = $this->pharmacy('b');
        $make = fn ($store, $name, $extra = []) => MenuItem::create(array_merge([
            'restaurant_id' => $store->id, 'name' => $name, 'description' => 'x', 'price' => 100,
            'is_veg' => true, 'food_type' => 'veg', 'is_available' => true,
        ], $extra));
        $make($a, 'Paracetamol 500', ['price' => 30, 'discounted_price' => 25]);
        $make($a, 'Paracetamol Rx', ['is_rx_required' => true]);
        $make($a, 'Out of stock Paracetamol', ['is_available' => false]);
        $make($a, 'Cough syrup');
        $make($b, 'Paracetamol at B');

        Sanctum::actingAs($ownerA);
        $response = $this->getJson('/api/pharmacy/prescriptions/catalog?q=parac')->assertOk();
        $names = collect($response->json('data'))->pluck('name')->all();

        $this->assertEqualsCanonicalizing(['Paracetamol 500', 'Paracetamol Rx', 'Out of stock Paracetamol'], $names);
        $first = collect($response->json('data'))->firstWhere('name', 'Paracetamol 500');
        $this->assertEquals(30, $first['mrp']);
        $this->assertEquals(25, $first['unit_price']);
        $this->assertTrue(collect($response->json('data'))->firstWhere('name', 'Paracetamol Rx')['is_rx_required']);
        $this->assertFalse(collect($response->json('data'))->firstWhere('name', 'Out of stock Paracetamol')['in_stock']);

        // Wildcards are treated literally and short queries are rejected.
        $this->getJson('/api/pharmacy/prescriptions/catalog?q=%25%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/pharmacy/prescriptions/catalog?q=p')->assertStatus(422);

        // Not a pharmacist -> no access.
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/pharmacy/prescriptions/catalog?q=parac')->assertForbidden();
    }

    /** Build an accepted, out-for-delivery Rx order and return [customer, driver, order, request]. */
    private function rxOrderOnTheWay(bool $rxLine, string $slug = 'a'): array
    {
        Role::findOrCreate('delivery_partner', 'web');
        [$owner, $pharm] = $this->pharmacy($slug);
        $customer = User::factory()->create();
        $rx = PrescriptionRequest::findOrFail($this->upload($customer)->json('data.id'));
        $targetId = $this->target($rx, $pharm)->id;

        Sanctum::actingAs($owner);
        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/verify", ['approved' => true])->assertOk();
        $this->postJson("/api/pharmacy/prescriptions/{$targetId}/quote", [
            'items' => [['name' => 'Amoxicillin', 'quantity' => 1, 'unit_price' => 80, 'is_rx_required' => $rxLine]],
        ])->assertCreated();

        Sanctum::actingAs($customer);
        $quote = PrescriptionQuote::query()->latest('id')->firstOrFail();
        $orderId = $this->postJson("/api/prescriptions/{$rx->id}/quotes/{$quote->id}/accept", ['payment_method' => 'cod'])
            ->assertOk()->json('data.order_id');

        $driver = User::factory()->create();
        $driver->assignRole('delivery_partner');
        $order = \App\Models\Order::findOrFail($orderId);
        $order->forceFill(['driver_id' => $driver->id, 'status' => 'on_the_way', 'delivery_otp' => '1234'])->save();

        return [$customer, $driver, $order, $rx];
    }

    public function test_rx_delivery_needs_a_handover_photo_when_enabled(): void
    {
        [, $driver, $order, $rx] = $this->rxOrderOnTheWay(true);
        \App\Models\AppSetting::setValue('pharmacy_rx_handover_photo_required', 'true');

        Sanctum::actingAs($driver);
        $payload = ['otp' => '1234', 'payment_mode' => 'cash', 'cash_collected' => true];

        // Without a photo: refused, and the order is untouched (OTP can be reused).
        $this->postJson("/api/delivery/verify-otp/{$order->id}", $payload)
            ->assertStatus(422)->assertJsonPath('code', 'handover_photo_required');
        $this->assertSame('on_the_way', $order->fresh()->status);

        // With a photo: delivered and the proof is logged against the prescription.
        $this->post("/api/delivery/verify-otp/{$order->id}", array_merge($payload, [
            'cash_collected' => '1',
            'handover_photo' => UploadedFile::fake()->image('handover.jpg'),
        ]), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertTrue($rx->events()->where('event', 'handover_proof')->exists());
    }

    public function test_handover_photo_is_optional_by_default_and_not_asked_for_otc_orders(): void
    {
        // Setting off (default): an Rx order still completes with just the OTP.
        [, $driver, $order] = $this->rxOrderOnTheWay(true);
        Sanctum::actingAs($driver);
        $this->postJson("/api/delivery/verify-otp/{$order->id}", ['otp' => '1234', 'payment_mode' => 'cash', 'cash_collected' => true])
            ->assertOk();

        // Setting on, but the order has no prescription-only line: no photo needed.
        \App\Models\AppSetting::setValue('pharmacy_rx_handover_photo_required', 'true');
        [, $driver2, $otcOrder] = $this->rxOrderOnTheWay(false, 'b');
        Sanctum::actingAs($driver2);
        $this->postJson("/api/delivery/verify-otp/{$otcOrder->id}", ['otp' => '1234', 'payment_mode' => 'cash', 'cash_collected' => true])
            ->assertOk();
    }

    public function test_customer_detail_shows_what_happened_to_the_order(): void
    {
        [$customer, , $order, $rx] = $this->rxOrderOnTheWay(false);
        $order->forceFill(['status' => 'cancelled', 'payment_status' => 'success', 'refund_status' => 'processed'])->save();

        Sanctum::actingAs($customer);
        $this->getJson("/api/prescriptions/{$rx->id}")
            ->assertOk()
            ->assertJsonPath('data.order.status', 'cancelled')
            ->assertJsonPath('data.order.refund_status', 'processed');
    }

    public function test_pharmacy_owner_can_mark_a_catalog_item_prescription_only(): void
    {
        Role::findOrCreate('restaurant_owner', 'web');
        [$owner, $pharm] = $this->pharmacy('a');
        $owner->assignRole('restaurant_owner');
        $item = MenuItem::create([
            'restaurant_id' => $pharm->id, 'name' => 'Tramadol', 'description' => 'x', 'price' => 40,
            'is_veg' => true, 'food_type' => 'veg', 'is_available' => true,
        ]);

        Sanctum::actingAs($owner);
        $this->postJson("/api/restaurant/menu/{$item->id}", ['is_rx_required' => true])->assertOk();
        $this->assertTrue((bool) $item->fresh()->is_rx_required);

        // The flag comes back in the API and drives the pharmacist quote rules.
        $this->getJson('/api/pharmacy/prescriptions/catalog?q=tram')->assertOk()
            ->assertJsonPath('data.0.is_rx_required', true);

        $this->postJson("/api/restaurant/menu/{$item->id}", ['is_rx_required' => false])->assertOk();
        $this->assertFalse((bool) $item->fresh()->is_rx_required);
    }
}
