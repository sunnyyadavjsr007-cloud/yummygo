<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Cuisine;
use App\Models\GlobalMenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A store's own categories and products. A category is filed under an admin category (and optionally subcategory), can have
 * subcategories of its own, and for a restaurant is mapped to a cuisine. A product always sits in one of those categories.
 */
class StorePanelCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Service::syncCoreServices();
    }

    private function store(string $service, string $tag = ''): array
    {
        Role::findOrCreate('restaurant_owner', 'web');
        $owner = User::factory()->create();
        $owner->assignRole('restaurant_owner');
        $store = Restaurant::create([
            'owner_id' => $owner->id, 'name' => ucfirst($service) . ' Store', 'slug' => $service . '-store' . $tag, 'description' => 'x', 'address' => 'a', 'city' => 'Pune',
            'state' => 'MH', 'pincode' => '411001', 'phone' => '+919900000000', 'email' => $service . $tag . '@example.com', 'cuisine' => ['x'], 'restaurant_type' => 'delivery',
            'service_type' => $service, 'delivery_time' => 30, 'commission_rate' => 10, 'open_time' => '09:00:00', 'close_time' => '22:00:00',
            'latitude' => 18.5, 'longitude' => 73.8, 'delivery_radius' => 10, 'is_open' => true, 'is_verified' => true,
        ]);
        $owner->forceFill(['current_restaurant_id' => $store->id])->save();

        return [$owner, $store];
    }

    private function admin(string $service, string $name, ?int $parent = null, array $extra = []): GlobalMenuCategory
    {
        return GlobalMenuCategory::create($extra + ['name' => $name, 'slug' => str($name)->slug() . $service, 'service_type' => $service, 'parent_id' => $parent, 'is_active' => true, 'display_order' => 1]);
    }

    private function cuisine(string $name = 'North Indian'): Cuisine
    {
        return Cuisine::firstOrCreate(['slug' => str($name)->slug()], ['name' => $name, 'is_active' => true, 'display_order' => 1]);
    }

    public function test_a_restaurant_category_is_filed_under_an_admin_category_and_a_cuisine_and_can_have_subcategories(): void
    {
        [$owner, $store] = $this->store('food');
        $starters = $this->admin('food', 'Starters');
        $soups = $this->admin('food', 'Soups', $starters->id);
        $north = $this->cuisine();
        $this->actingAs($owner);

        $this->get('/restaurant/categories')->assertOk();
        $this->get('/restaurant/categories/create')->assertOk()->assertSee('Admin category')->assertSee('Cuisine')->assertSee('Starters');

        $this->post('/restaurant/categories', ['name' => 'My starters'])->assertSessionHasErrors(['global_category_id', 'cuisine_id']);

        $this->post('/restaurant/categories', ['name' => 'Chef starters', 'global_category_id' => $starters->id, 'cuisine_id' => $north->id, 'display_order' => 1, 'is_active' => 1, 'image' => UploadedFile::fake()->image('s.png')])->assertRedirect();
        $main = Category::where('name', 'Chef starters')->firstOrFail();
        $this->assertSame($store->id, $main->restaurant_id);
        $this->assertSame($starters->id, $main->global_category_id);
        $this->assertSame($north->id, $main->cuisine_id);
        $this->assertNull($main->parent_id);
        $this->assertNotNull($main->image);

        $this->get('/restaurant/categories/create?parent_id=' . $main->id)->assertOk()->assertSee('Chef starters');
        $this->post('/restaurant/categories', ['name' => 'Hot soups', 'parent_id' => $main->id, 'global_category_id' => $starters->id, 'global_subcategory_id' => $soups->id, 'cuisine_id' => $north->id, 'is_active' => 1])->assertRedirect();
        $sub = Category::where('name', 'Hot soups')->firstOrFail();
        $this->assertSame($main->id, $sub->parent_id);
        $this->assertSame($soups->id, $sub->global_subcategory_id);

        $this->get('/restaurant/categories')->assertOk()->assertSee('Hot soups')->assertSee('Under Chef starters');
        $this->get("/restaurant/categories/{$main->id}")->assertOk()->assertSee('Hot soups');

        $other = $this->admin('food', 'Desserts');
        $this->post('/restaurant/categories', ['name' => 'Wrong', 'parent_id' => $main->id, 'global_category_id' => $other->id, 'cuisine_id' => $north->id])->assertSessionHasErrors('global_category_id');
        $this->post('/restaurant/categories', ['name' => 'Too deep', 'parent_id' => $sub->id, 'global_category_id' => $starters->id, 'cuisine_id' => $north->id])->assertSessionHasErrors('parent_id');
        $this->post('/restaurant/categories', ['name' => 'chef STARTERS', 'global_category_id' => $starters->id, 'cuisine_id' => $north->id])->assertSessionHasErrors('name');
        $this->delete("/restaurant/categories/{$main->id}")->assertSessionHas('error');
        $this->assertNotNull(Category::find($main->id));

        $this->put("/restaurant/categories/{$sub->id}", ['name' => 'Hot soups', 'parent_id' => $main->id, 'global_category_id' => $starters->id, 'cuisine_id' => $north->id])->assertRedirect();
        $this->assertFalse($sub->fresh()->is_active, 'an unticked switch hides it');
    }

    public function test_a_quick_commerce_category_is_filed_under_an_admin_category_and_takes_its_rates(): void
    {
        [$owner, $store] = $this->store('grocery');
        $parent = $this->admin('grocery', 'Fruits & Vegetables', null, ['tax_rate' => 5, 'commission_rate' => 8]);
        $child = $this->admin('grocery', 'Fresh Fruits', $parent->id, ['tax_rate' => 0, 'commission_rate' => 6]);
        $this->actingAs($owner);

        $this->get('/restaurant/categories/create')->assertOk()->assertSee('Admin category')->assertSee('Fruits &amp; Vegetables', false)->assertDontSee('Cuisine');
        $this->post('/restaurant/categories', ['name' => 'Fruit shelf'])->assertSessionHasErrors('global_category_id');

        $this->post('/restaurant/categories', ['name' => 'Seasonal fruit', 'global_category_id' => $parent->id, 'global_subcategory_id' => $child->id, 'is_active' => 1])->assertRedirect();
        $cat = Category::where('restaurant_id', $store->id)->firstOrFail();
        $this->assertSame('Seasonal fruit', $cat->name, 'the store names its own category');
        $this->assertSame($child->id, $cat->global_subcategory_id);
        $this->assertSame('6.00', (string) $cat->commission_rate);
        $this->assertNull($cat->cuisine_id);

        $foreign = $this->admin('food', 'Food only');
        $this->post('/restaurant/categories', ['name' => 'x', 'global_category_id' => $foreign->id])->assertSessionHasErrors('global_category_id');
    }

    public function test_a_product_goes_into_one_of_the_stores_own_categories_and_a_restaurant_item_gets_its_cuisine(): void
    {
        [$owner, $store] = $this->store('food');
        $starters = $this->admin('food', 'Starters');
        $north = $this->cuisine();
        $cat = Category::create(['restaurant_id' => $store->id, 'name' => 'Chef starters', 'global_category_id' => $starters->id, 'cuisine_id' => $north->id, 'is_active' => true]);
        $this->actingAs($owner);

        $this->get('/restaurant/menu')->assertOk();
        $this->get('/restaurant/menu/create')->assertOk()->assertSee('Category &amp; type', false)->assertSee('My category')->assertSee('Chef starters')->assertDontSee('Barcode');

        $this->post('/restaurant/menu', ['name' => 'Paneer Tikka', 'price' => 220, 'food_type' => 'veg', 'is_available' => 1])->assertSessionHasErrors('category_id');
        $this->post('/restaurant/menu', ['name' => 'Paneer Tikka', 'price' => 220, 'category_id' => $cat->id, 'food_type' => 'veg', 'is_available' => 1])->assertRedirect();
        $item = MenuItem::where('name', 'Paneer Tikka')->firstOrFail();
        $this->assertSame($cat->id, $item->category_id);
        $this->assertSame($north->id, $item->cuisine_id, 'the cuisine follows the category');
        $this->assertSame('approved', $item->approval_status);

        $this->get("/restaurant/menu/{$item->id}")->assertOk()->assertSee('Paneer Tikka');
        $this->get("/restaurant/menu/{$item->id}/edit")->assertOk()->assertSee('Paneer Tikka');
        $this->put("/restaurant/menu/{$item->id}", ['name' => 'Paneer Tikka Masala', 'price' => 240, 'category_id' => $cat->id, 'food_type' => 'veg', 'is_available' => 1])->assertRedirect(route('restaurant.menu.show', $item->id));
        $this->assertSame('Paneer Tikka Masala', $item->fresh()->name);

        [, $elsewhere] = $this->store('food', '2');
        $theirs = Category::create(['restaurant_id' => $elsewhere->id, 'name' => 'Theirs', 'global_category_id' => $starters->id, 'cuisine_id' => $north->id, 'is_active' => true]);
        $this->post('/restaurant/menu', ['name' => 'Sneaky', 'price' => 1, 'category_id' => $theirs->id, 'food_type' => 'veg'])->assertSessionHasErrors('category_id');
    }

    public function test_a_quick_commerce_store_asks_product_questions_and_needs_admin_approval(): void
    {
        [$owner, $store] = $this->store('grocery');
        $parent = $this->admin('grocery', 'Staples');
        $cat = Category::create(['restaurant_id' => $store->id, 'name' => 'Atta & flour', 'global_category_id' => $parent->id, 'is_active' => true]);
        $this->actingAs($owner);

        $this->get('/restaurant/menu/create')->assertOk()->assertSee('Barcode')->assertSee('checked by admin')->assertDontSee('Cuisine');

        $this->post('/restaurant/menu', ['name' => 'Atta 5 kg', 'price' => 300, 'category_id' => $cat->id, 'unit' => '5 kg', 'barcode' => '8901', 'stock_quantity' => 12, 'track_inventory' => 1, 'is_available' => 1])->assertRedirect();
        $item = MenuItem::where('name', 'Atta 5 kg')->firstOrFail();
        $this->assertSame('pending', $item->approval_status, 'a quick-commerce product waits for admin');
        $this->assertSame(12, (int) $item->stock_quantity);

        $this->put("/restaurant/menu/{$item->id}", ['name' => 'Atta 5 kg', 'price' => 310, 'category_id' => $cat->id, 'is_available' => 1])->assertRedirect();
        $this->assertSame('pending', $item->fresh()->approval_status, 'editing never approves a product by itself');
        $this->get('/restaurant/menu')->assertOk()->assertSee('Waiting for admin');
    }

    public function test_the_store_panels_own_screens_have_translations_in_every_language(): void
    {
        foreach (['hi' => 'उत्पाद जोड़ें', 'ur' => 'پروڈکٹ شامل کریں', 'es' => 'Añadir producto'] as $lang => $expected) {
            $html = \App\Helpers\LanguageHelper::translateRenderedHtml('<a class="btn">Add Product</a><input placeholder="Search orders, products, SKU">', $lang);
            $this->assertStringContainsString($expected, $html, "Add Product in {$lang}");
            $this->assertStringNotContainsString('Search orders, products, SKU', $html, "the search placeholder in {$lang}");
        }
        // every language carries the same screens
        $keys = fn (string $l) => array_keys(json_decode(file_get_contents(resource_path("lang/{$l}/store.json")), true));
        foreach (['ur', 'es', 'fr', 'ar'] as $lang) {
            $this->assertSame($keys('hi'), $keys($lang), "{$lang} store.json matches hi");
        }
    }

    public function test_one_store_cannot_open_another_stores_product(): void
    {
        [$owner] = $this->store('food');
        [, $elsewhere] = $this->store('food', '2');
        $other = MenuItem::create(['restaurant_id' => $elsewhere->id, 'name' => 'x', 'price' => 1]);
        $this->actingAs($owner)->get("/restaurant/menu/{$other->id}")->assertNotFound();
    }

    public function test_the_store_page_api_lists_only_this_stores_visible_categories_with_their_mapping(): void
    {
        [, $store] = $this->store('food');
        $north = $this->cuisine();
        $g = $this->admin('food', 'Starters');
        $main = Category::create(['restaurant_id' => $store->id, 'name' => 'Chef starters', 'global_category_id' => $g->id, 'cuisine_id' => $north->id, 'is_active' => true]);
        $sub = Category::create(['restaurant_id' => $store->id, 'parent_id' => $main->id, 'name' => 'Hot soups', 'global_category_id' => $g->id, 'cuisine_id' => $north->id, 'is_active' => true]);
        MenuItem::create(['restaurant_id' => $store->id, 'category_id' => $sub->id, 'name' => 'Tomato soup', 'price' => 99, 'is_available' => true, 'approval_status' => 'approved']);
        Category::create(['restaurant_id' => $store->id, 'name' => 'Hidden one', 'global_category_id' => $g->id, 'cuisine_id' => $north->id, 'is_active' => false]);

        $names = collect($this->getJson("/api/restaurants/{$store->id}/menu")->assertOk()->json('data.categories'))->keyBy('name');
                $this->assertSame($main->id, $names['Hot soups']['parent_id']);
        $this->assertSame($north->id, $names['Chef starters']['cuisine_id']);
        $this->assertSame($g->id, $names['Chef starters']['global_category_id']);
        $this->assertSame(['Chef starters', 'Hot soups'], $names->keys()->values()->all(), 'a main category is followed by its subcategories');
        $this->assertSame('Chef starters', $names['Hot soups']['parent_name']);
        $items = collect($this->getJson("/api/restaurants/{$store->id}/menu")->json('data.menu_items'));
        $this->assertSame('Chef starters › Hot soups', $items->firstWhere('name', 'Tomato soup')['category_name'], 'apps group by the Main › Sub name');
    }
}
