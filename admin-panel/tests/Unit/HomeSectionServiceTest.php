<?php

namespace Tests\Unit;

use App\Models\AppSetting;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\HomeSection;
use App\Models\MasterMenuItem;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\HomeSectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeSectionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resolves_runtime_order_with_built_in_and_dynamic_sections(): void
    {
        $section = HomeSection::create([
            'title' => 'Featured Picks',
            'section_type' => 'restaurant_grid',
            'data_source' => 'auto',
            'configuration' => ['limit' => 6, 'restaurant_scope' => 'featured'],
            'display_order' => 1,
            'is_active' => true,
        ]);
        $token = 'home_section:'.$section->id;

        AppSetting::create(['key' => 'homepage_section_order', 'value' => json_encode(['restaurant_discovery', $token, 'categories']), 'type' => 'string']);

        $resolved = app(HomeSectionService::class)->adminSections();

        // Any section not named in homepage_section_order (built-in or a
        // later admin-created dynamic one) is deliberately appended after
        // the explicit order rather than dropped - see
        // HomeSectionService::sanitizeRuntimeOrder(). Only the explicitly
        // ordered prefix is asserted here.
        $this->assertSame(
            ['restaurant_discovery', $token, 'categories'],
            array_slice($resolved->pluck('token')->all(), 0, 3)
        );
    }

    public function test_it_builds_public_sections_with_real_items_only(): void
    {
        Cuisine::create([
            'name' => 'Indian',
            'slug' => 'indian',
            'icon' => 'fas fa-pepper-hot',
            'is_active' => true,
            'display_order' => 1,
            'popular' => true,
        ]);

        Restaurant::create([
            'owner_id' => User::factory()->create()->id,
            'name' => 'Spice Route',
            'slug' => 'spice-route',
            'address' => 'Main Street',
            'city' => 'Kolkata',
            'state' => 'WB',
            'pincode' => '700001',
            'latitude' => 22.5726,
            'longitude' => 88.3639,
            'phone' => '9999999999',
            'email' => 'spice@example.com',
            'cuisine' => ['Indian'],
            'is_open' => true,
            'is_pure_veg' => false,
            'min_order_amount' => 199,
            'delivery_fee' => 20,
            'delivery_time' => 30,
            'rating' => 4.7,
            'total_ratings' => 10,
            'is_featured' => true,
            'is_verified' => true,
        ]);

        $section = HomeSection::create([
            'title' => 'Editor Picks',
            'section_type' => 'restaurant_grid',
            'data_source' => 'auto',
            'configuration' => ['limit' => 6, 'restaurant_scope' => 'featured'],
            'display_order' => 1,
            'is_active' => true,
        ]);

        $sections = app(HomeSectionService::class)->publicSections();

        $this->assertTrue($sections->pluck('token')->contains('categories'));
        $this->assertTrue($sections->pluck('token')->contains('home_section:'.$section->id));
        $this->assertSame('restaurant_grid', $sections->firstWhere('token', 'home_section:'.$section->id)['type']);
    }

    public function test_food_sections_do_not_include_popular_by_subcategory_builtin(): void
    {
        $tokens = app(HomeSectionService::class)->adminSections('food')->pluck('token')->all();

        // Seed-migration-created home sections (home_section:N) and other
        // built-ins are legitimately appended between these two - see the
        // prefix-only assertion note in
        // test_it_resolves_runtime_order_with_built_in_and_dynamic_sections
        // above. Only the invariants specific to this test are checked:
        // subcategory_products is grocery-only, categories leads, and
        // restaurant_discovery (an afterDynamic builtin) trails.
        $this->assertFalse(in_array('subcategory_products', $tokens, true));
        $this->assertSame('categories', $tokens[0] ?? null);
        $this->assertSame('restaurant_discovery', end($tokens) ?: null);
    }

    public function test_grocery_sections_include_reorderable_category_builtin(): void
    {
        $sections = app(HomeSectionService::class)->adminSections('grocery');
        $tokens = $sections->pluck('token')->all();

        $this->assertContains('categories', $tokens);
        $this->assertContains('subcategory_products', $tokens);
        $this->assertLessThan(
            array_search('subcategory_products', $tokens, true),
            array_search('categories', $tokens, true)
        );
    }

    public function test_grocery_built_in_sections_can_be_reordered_with_dynamic_sections(): void
    {
        $section = HomeSection::create([
            'title' => 'Fresh Picks',
            'service_type' => 'grocery',
            'section_type' => 'popular_dishes',
            'data_source' => 'auto',
            'configuration' => ['limit' => 8, 'content_target' => 'products'],
            'display_order' => 1,
            'is_active' => true,
        ]);
        $token = 'home_section:'.$section->id;
        $service = app(HomeSectionService::class);

        $service->adminSections('grocery');
        $service->reorder([$token, 'subcategory_products', 'categories']);

        $this->assertSame(
            [$token, 'subcategory_products', 'categories'],
            array_slice($service->adminSections('grocery')->pluck('token')->all(), 0, 3)
        );
    }

    public function test_grocery_shop_by_subcategory_builtin_resolves_without_customer_location(): void
    {
        $parent = GlobalMenuCategory::create([
            'service_type' => 'grocery',
            'name' => 'Staples',
            'slug' => 'staples',
            'is_active' => true,
            'display_order' => 1,
        ]);
        $subcategory = GlobalMenuCategory::create([
            'parent_id' => $parent->id,
            'service_type' => 'grocery',
            'name' => 'Atta',
            'slug' => 'atta',
            'is_active' => true,
            'display_order' => 1,
        ]);
        $master = MasterMenuItem::create([
            'name' => 'Aashirvaad Atta',
            'service_type' => 'grocery',
            'global_category_id' => $parent->id,
            'global_subcategory_id' => $subcategory->id,
            'category_name' => 'Staples',
            'subcategory_name' => 'Atta',
            'food_type' => 'veg',
            'is_active' => true,
        ]);
        $restaurant = Restaurant::create([
            'owner_id' => User::factory()->create()->id,
            'name' => 'DailyMart Hyperdash',
            'slug' => 'dailymart-hyperdash',
            'address' => 'Main Street',
            'city' => 'Phaltan',
            'state' => 'MH',
            'pincode' => '415523',
            'latitude' => 17.9889288,
            'longitude' => 74.4360492,
            'phone' => '9999999999',
            'email' => 'dailymart@example.com',
            'service_type' => 'grocery',
            'is_open' => true,
            'is_verified' => true,
            'delivery_time' => 20,
        ]);
        MenuItem::create([
            'restaurant_id' => $restaurant->id,
            'master_menu_item_id' => $master->id,
            'name' => 'Aashirvaad Atta 5kg',
            'description' => 'Whole wheat atta',
            'price' => 266,
            'is_veg' => true,
            'food_type' => 'veg',
            'is_available' => true,
            'preparation_time' => 5,
        ]);

        $sections = app(HomeSectionService::class)->publicSections(null, null, 15, false, 'grocery', 'web');
        $section = $sections->firstWhere('token', 'subcategory_products');

        $this->assertSame('subcategory_product_sections', $section['type']);
        $this->assertTrue($section['enabled']);
        $this->assertSame('Atta', $section['items'][0]['title']);
        $this->assertSame('Aashirvaad Atta 5kg', $section['items'][0]['products'][0]['name']);
        $this->assertSame($restaurant->id, $section['items'][0]['products'][0]['restaurant_id']);
    }

    public function test_grocery_shop_by_subcategory_resolves_product_shelves_not_stores(): void
    {
        $parent = GlobalMenuCategory::create([
            'service_type' => 'grocery',
            'name' => 'Staples',
            'slug' => 'staples',
            'is_active' => true,
            'display_order' => 1,
        ]);
        $subcategory = GlobalMenuCategory::create([
            'parent_id' => $parent->id,
            'service_type' => 'grocery',
            'name' => 'Atta',
            'slug' => 'atta',
            'is_active' => true,
            'display_order' => 1,
        ]);
        $master = MasterMenuItem::create([
            'name' => 'Aashirvaad Atta',
            'service_type' => 'grocery',
            'global_category_id' => $parent->id,
            'global_subcategory_id' => $subcategory->id,
            'category_name' => 'Staples',
            'subcategory_name' => 'Atta',
            'food_type' => 'veg',
            'is_active' => true,
        ]);
        $restaurant = Restaurant::create([
            'owner_id' => User::factory()->create()->id,
            'name' => 'DailyMart Hyperdash',
            'slug' => 'dailymart-hyperdash',
            'address' => 'Main Street',
            'city' => 'Phaltan',
            'state' => 'MH',
            'pincode' => '415523',
            'latitude' => 17.9889288,
            'longitude' => 74.4360492,
            'phone' => '9999999999',
            'email' => 'dailymart@example.com',
            'service_type' => 'grocery',
            'is_open' => true,
            'is_verified' => true,
            'delivery_time' => 20,
        ]);
        MenuItem::create([
            'restaurant_id' => $restaurant->id,
            'master_menu_item_id' => $master->id,
            'name' => 'Aashirvaad Atta 5kg',
            'description' => 'Whole wheat atta',
            'price' => 266,
            'is_veg' => true,
            'food_type' => 'veg',
            'is_available' => true,
            'preparation_time' => 5,
        ]);

        $homeSection = HomeSection::create([
            'title' => 'Shop By Subcategory',
            'service_type' => 'grocery',
            'section_type' => 'custom_section',
            'data_source' => 'auto',
            'configuration' => [
                'limit' => 8,
                'content_target' => 'auto',
                'global_category_ids' => [$subcategory->id],
            ],
            'display_order' => 1,
            'is_active' => true,
        ]);

        $sections = app(HomeSectionService::class)->publicSections(17.9889288, 74.4360492, 100, false, 'grocery');
        $section = $sections->firstWhere('token', 'home_section:'.$homeSection->id);

        $this->assertSame('subcategory_product_sections', $section['type']);
        $this->assertSame('Atta', $section['items'][0]['title']);
        $this->assertSame('Aashirvaad Atta 5kg', $section['items'][0]['products'][0]['name']);
        $this->assertArrayHasKey('menu_item_id', $section['items'][0]['products'][0]);
        $this->assertArrayNotHasKey('logo_image', $section['items'][0]['products'][0]);
    }
}
