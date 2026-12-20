<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The admin order queue: pick orders, move them to their next step together. */
class AdminOrderBulkStatusTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    private function order(string $status, array $extra = []): Order
    {
        $owner = User::factory()->create();
        $store = Restaurant::create([
            'owner_id' => $owner->id, 'name' => 'Store ' . uniqid(), 'slug' => 'store-' . uniqid(), 'description' => 'x', 'address' => 'a', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001',
            'phone' => '+919900000000', 'email' => uniqid() . '@example.com', 'cuisine' => ['x'], 'restaurant_type' => 'delivery', 'service_type' => 'food', 'delivery_time' => 30,
            'commission_rate' => 10, 'open_time' => '09:00:00', 'close_time' => '22:00:00', 'latitude' => 18.5, 'longitude' => 73.8, 'delivery_radius' => 10, 'is_open' => true, 'is_verified' => true,
        ]);
        $customer = User::factory()->create();

        return Order::forceCreate($extra + [
            'order_number' => 'T' . random_int(100000, 999999), 'customer_id' => $customer->id, 'restaurant_id' => $store->id, 'order_type' => 'delivery',
            'items' => json_encode([['name' => 'Paneer Burger', 'quantity' => 1, 'price' => 100]]), 'subtotal' => 100, 'delivery_fee' => 0, 'platform_fee' => 0, 'tax' => 0, 'discount' => 0, 'total' => 100,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => $status, 'customer_name' => 'Karn', 'customer_phone' => '9999999999',
            'customer_address' => json_encode(['address' => 'Main Road']), 'delivery_address' => 'Main Road', 'service_type' => 'food',
        ]);
    }

    public function test_the_queue_page_shows_the_four_steps_and_marks_a_late_order(): void
    {
        $fresh = $this->order('pending', ['created_at' => now()->subMinutes(3)]);
        $late = $this->order('pending', ['created_at' => now()->subHours(3)]);

        $page = $this->actingAs($this->admin())->get('/admin/orders')->assertOk();
        $page->assertSee('Progress')->assertSee('oq-steps', false)->assertSee('late');
        $page->assertSee($fresh->order_number)->assertSee($late->order_number);
    }

    public function test_the_order_details_page_lists_every_step_and_the_items(): void
    {
        $order = $this->order('confirmed');

        $this->actingAs($this->admin())->get("/admin/orders/{$order->id}")->assertOk()
            ->assertSee('ot-steps', false)->assertSee('ot-items', false)->assertSee('Total payable');
    }

    public function test_several_orders_move_to_their_next_step_in_one_call(): void
    {
        $admin = $this->admin();
        $a = $this->order('pending');
        $b = $this->order('pending');

        $this->actingAs($admin)->postJson('/admin/orders/bulk-status', ['order_ids' => [$a->id, $b->id], 'status' => 'confirmed'])
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('updated_count', 2);
        $this->assertSame('confirmed', $a->fresh()->status);
        $this->assertSame('confirmed', $b->fresh()->status);

        $this->actingAs($admin)->postJson('/admin/orders/bulk-status', ['order_ids' => [$a->id, $b->id], 'status' => 'preparing'])->assertOk()->assertJsonPath('updated_count', 2);
        $this->assertSame('preparing', $a->fresh()->status);
    }

    public function test_a_push_that_cannot_be_sent_does_not_fail_the_update(): void
    {
        $this->mock(\App\Services\OrderStatusPushService::class, fn ($m) => $m->shouldReceive('notifyParticipants')->andThrow(new \RuntimeException('no device token')));
        $order = $this->order('pending');

        $this->actingAs($this->admin())->postJson('/admin/orders/bulk-status', ['order_ids' => [$order->id], 'status' => 'confirmed'])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_an_order_that_cannot_make_that_move_is_reported_not_changed(): void
    {
        $delivered = $this->order('delivered');
        $pending = $this->order('pending');

        $res = $this->actingAs($this->admin())->postJson('/admin/orders/bulk-status', ['order_ids' => [$delivered->id, $pending->id], 'status' => 'confirmed'])->assertOk();
        $res->assertJsonPath('updated_count', 1);
        $this->assertSame('delivered', $delivered->fresh()->status);
        $this->assertSame('confirmed', $pending->fresh()->status);
        $this->assertContains($delivered->order_number, $res->json('failed_orders'));

        $this->actingAs($this->admin())->postJson('/admin/orders/bulk-status', ['order_ids' => [$pending->id], 'status' => 'delivered'])->assertStatus(422);
        $this->actingAs($this->admin())->postJson('/admin/orders/bulk-status', ['order_ids' => [], 'status' => 'confirmed'])->assertStatus(422);
    }
}
