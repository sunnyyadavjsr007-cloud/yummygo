<?php

namespace Tests\Feature;

use App\Models\AttributeSet;
use App\Models\MenuItem;
use App\Models\ProductAttribute;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The Catalog menu: service-aware product wizard (create, show, edit), attributes and sets, product reviews. */
class CatalogProductPagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $u = User::factory()->create();
        $u->assignRole('super_admin');

        return $u;
    }

    private function store(string $service, string $name): Restaurant
    {
        return Restaurant::create([
            'owner_id' => User::factory()->create()->id, 'name' => $name, 'slug' => str($name)->slug() . '-' . uniqid(), 'address' => 'Main Road', 'city' => 'Pune', 'state' => 'MH',
            'pincode' => '411001', 'latitude' => 18.52, 'longitude' => 73.85, 'phone' => '9999999999', 'email' => uniqid() . '@example.com', 'is_open' => true,
            'restaurant_type' => 'delivery_takeaway', 'service_type' => $service, 'delivery_time' => 25, 'order_lead_time' => 15,
        ]);
    }

    public function test_the_catalog_menu_pages_render(): void
    {
        $admin = $this->actingAs($this->admin());
        $this->store('grocery', 'Fresh Mart');
        $admin->get('/admin/products')->assertOk()->assertSee('Manage Products');
        $admin->get('/admin/products/create?service_type=grocery')->assertOk()->assertSee('Service &amp; category', false)->assertSee('Barcode');
        $admin->get('/admin/products/create?service_type=food')->assertOk()->assertSee('Food type')->assertDontSee('Barcode');
        $admin->get('/admin/attributes')->assertOk();
        $admin->get('/admin/attributes/new')->assertOk();
        $admin->get('/admin/attribute-sets/new')->assertOk();
        $admin->get('/admin/reviews')->assertOk();
        $admin->get('/admin/master-menu-items')->assertOk();
        $admin->get('/admin/global-menu-categories')->assertOk()->assertSee('Attributes &amp; Sets', false);
    }

    public function test_a_grocery_product_is_created_with_pictures_attributes_and_seo_then_shown_and_edited(): void
    {
        Storage::fake('public');
        $admin = $this->actingAs($this->admin());
        $store = $this->store('grocery', 'Fresh Mart');
        $weight = ProductAttribute::create(['name' => 'Weight', 'slug' => 'weight', 'input_type' => 'number', 'unit' => 'kg', 'service_type' => 'grocery']);
        $diet = ProductAttribute::create(['name' => 'Diet', 'slug' => 'diet', 'input_type' => 'select', 'options' => ['Veg', 'Vegan'], 'service_type' => null]);
        $set = AttributeSet::create(['name' => 'Packaged food', 'service_type' => 'grocery', 'attribute_ids' => [$weight->id, $diet->id]]);

        $r = $admin->post('/admin/products', [
            'restaurant_id' => $store->id, 'name' => 'Aashirvaad Atta', 'sku' => 'ATTA-5', 'barcode' => '8901', 'unit' => '5 kg', 'description' => 'Whole wheat flour',
            'price' => 300, 'discounted_price' => 280, 'approval_status' => 'approved', 'is_available' => 1, 'track_inventory' => 1, 'stock_quantity' => 12,
            'attribute_set_id' => $set->id, 'attr' => [$weight->id => '5', $diet->id => 'Veg'],
            'seo_title' => 'Buy Atta', 'seo_description' => 'Fresh stone ground atta', 'tags_text' => 'staple, flour',
            'gallery' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')], 'gallery_urls_text' => "https://example.com/c.jpg\nnot a link",
        ]);
        $item = MenuItem::where('name', 'Aashirvaad Atta')->firstOrFail();
        $r->assertRedirect(route('admin.products.show', $item));

        $this->assertSame('aashirvaad-atta', $item->slug);
        $this->assertSame('5 kg', $item->unit);
        $this->assertSame(12, (int) $item->stock_quantity);
        $this->assertCount(3, $item->images);                       // two uploads + one valid link, the bad link dropped
        $this->assertSame('5', $item->custom_fields['Weight']);      // attributes land in the fields the app and web already read
        $this->assertSame('Veg', $item->custom_fields['Diet']);
        $this->assertSame($set->id, (int) $item->attribute_set_id);

        $admin->get(route('admin.products.show', $item))->assertOk()->assertSee('Aashirvaad Atta')->assertSee('Weight')->assertSee('Buy Atta');
        $admin->get(route('admin.products.edit', $item))->assertOk()->assertSee('Aashirvaad Atta');

        // edit: drop one kept picture, change the price and the attribute
        $keep = array_slice($item->images, 0, 2);
        $admin->put(route('admin.products.update', $item), [
            'name' => 'Aashirvaad Atta', 'price' => 310, 'approval_status' => 'approved', 'is_available' => 1, 'existing_images' => $keep,
            'attribute_set_id' => $set->id, 'attr' => [$weight->id => '10'],
        ])->assertRedirect(route('admin.products.show', $item));
        $item->refresh();
        $this->assertCount(2, $item->images);
        $this->assertEquals(310, (float) $item->price);
        $this->assertSame('10', $item->custom_fields['Weight']);
        $this->assertArrayNotHasKey('Diet', $item->custom_fields);

        $admin->delete(route('admin.products.destroy', $item))->assertRedirect();
        $this->assertNull(MenuItem::find($item->id));
    }

    public function test_a_food_item_is_created_without_grocery_fields(): void
    {
        $admin = $this->actingAs($this->admin());
        $store = $this->store('food', 'Spice Hub');
        $admin->post('/admin/products', [
            'restaurant_id' => $store->id, 'name' => 'Paneer Tikka', 'price' => 220, 'food_type' => 'veg', 'preparation_time' => 20, 'approval_status' => 'approved',
            'barcode' => 'IGNORED', 'track_inventory' => 1, 'stock_quantity' => 9, 'is_spicy' => 1,
        ])->assertRedirect();
        $item = MenuItem::where('name', 'Paneer Tikka')->firstOrFail();
        $this->assertFalse((bool) $item->track_inventory);   // stock tracking is a grocery option
        $this->assertNull($item->stock_quantity);
        $this->assertTrue((bool) $item->is_spicy);
        $this->assertSame(20, (int) $item->preparation_time);
    }

    public function test_attributes_and_sets_can_be_managed(): void
    {
        $admin = $this->actingAs($this->admin());
        $admin->post('/admin/attributes', ['name' => 'Colour', 'input_type' => 'select', 'options_text' => "Red\nBlue"])->assertRedirect();
        $attr = ProductAttribute::where('name', 'Colour')->firstOrFail();
        $this->assertSame(['Red', 'Blue'], $attr->options);
        $admin->post('/admin/attributes', ['name' => 'Size', 'input_type' => 'select'])->assertSessionHasErrors('options_text'); // a choice list needs choices

        $admin->post('/admin/attribute-sets', ['name' => 'Clothes', 'service_type' => 'grocery', 'attribute_ids' => [$attr->id], 'is_active' => 1])->assertRedirect();
        $set = AttributeSet::where('name', 'Clothes')->firstOrFail();
        $this->assertSame([$attr->id], $set->attribute_ids);
        $admin->get('/admin/attributes?tab=sets')->assertOk()->assertSee('Clothes')->assertSee('Colour');

        $admin->delete("/admin/attributes/{$attr->id}")->assertRedirect();
        $this->assertSame([], $set->fresh()->attribute_ids);   // the set forgets a removed attribute
        $this->actingAs(User::factory()->create())->get('/admin/attributes')->assertRedirect();
    }
}
