<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_restaurant_menu_returns_clean_not_found_response(): void
    {
        $this->getJson('/api/restaurants/128/menu')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'This store is no longer available.')
            ->assertJsonPath('data.restaurant', null)
            ->assertJsonPath('data.menu_items', [])
            ->assertJsonPath('data.categories', []);
    }

    public function test_existing_restaurant_menu_still_loads_items(): void
    {
        $restaurant = Restaurant::create([
            'owner_id' => User::factory()->create()->id,
            'name' => 'Menu Test Store',
            'slug' => 'menu-test-store',
            'address' => 'Main Road',
            'city' => 'Bengaluru',
            'state' => 'KA',
            'pincode' => '560001',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'phone' => '9999999999',
            'email' => 'menu-test-store@example.com',
            'is_open' => true,
            'restaurant_type' => 'delivery_takeaway',
            'delivery_time' => 25,
            'order_lead_time' => 15,
            'weekly_timings' => collect(Restaurant::getDefaultWeeklyTimings())
                ->map(fn (array $timing) => array_merge($timing, [
                    'is_open' => true,
                    'open_time' => '00:00',
                    'close_time' => '23:59',
                ]))
                ->all(),
        ]);

        MenuItem::create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Paneer Burger',
            'description' => 'Paneer Burger',
            'price' => 149,
            'is_veg' => true,
            'food_type' => 'veg',
            'is_available' => true,
            'preparation_time' => 12,
        ]);

        $this->getJson("/api/restaurants/{$restaurant->id}/menu")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.restaurant.id', $restaurant->id)
            ->assertJsonPath('data.menu_items.0.name', 'Paneer Burger');
    }
}
